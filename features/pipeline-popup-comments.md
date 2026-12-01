# Pipeline Popup Comments

The Pipeline Metrics quote popup shows the quote's comments as a chat-style thread above the comment box, and each table row shows a comment count.

**Status:** planned

## Where it fits

- **Popup:** `openModal()` in [js/pipeline_table.js](../js/pipeline_table.js) builds the Quote Summary modal (`qs-*`) entirely in JS: header → Total amount → `#qs-docs-host` (Attached documents, fetched on open by `loadModalDocs()`) → Details → footer comment box. `postComment()` already posts to `GUARDAR_COMMENT` (`scripts/utilities/guardar_comment.php`) and then flashes `#qs-confirm` "Comment posted".
- **Comments data:** the `comments` table (`id, id_rfq, id_usuario, comment, fecha_comment`). Use `RepositorioComment::obtener_comments_de_un_rfq()` (returns newest first; reverse for display) and `RepositorioComment::render_comment_text()` (escape + `nl2br` + `@mention` → `<span class="cm-mention">`). Date format: `RepositorioComment::mysql_datetime_to_english_format()`, the same one the quote page timeline (`escribir_comments()`) uses.
- **Endpoint pattern:** copy `get_quote_files` — a `case` under `QUOTE_SC` in [index.php](../index.php) (`$id_rfq = $partes_ruta[3]`) plus a script in `scripts/utilities/`, and a URL in the `CFG` block in [plantillas/utilities/pipeline_metrics.inc.php](../plantillas/utilities/pipeline_metrics.inc.php) (next to `filesUrl` / `commentUrl`).
- **Table rows:** `PipelineTableRepository::getPage()` ([app/Report/PipelineTableRepository.inc.php](../app/Report/PipelineTableRepository.inc.php)) builds the rows SQL; `rowHtml()` in `js/pipeline_table.js` renders the Quote ID cell (`.pt-td-id` → `button.pt-idlink[data-open]`).
- **Patterns to reuse:** the fetch, `st.openId` guard and empty/hide handling in `loadModalDocs()`; `esc()` for any value in the markup; the existing `qs-section` / `qs-section-title` / `qs-count` styles in `css/estilos.css`.

## User flow

1. The user opens Pipeline Metrics → Table view and sees a 💬 count next to the Quote ID on every quote that has comments.
2. The user clicks the Quote ID or the 💬 badge, and the popup opens.
3. The Comments section shows "Loading comments…" and then the thread, oldest at the top and newest at the bottom, scrolled to the bottom so the latest ~5 are visible.
4. The user scrolls up inside the thread to read older comments.
5. The user types a comment (with @mention autocomplete, as today) and presses Enter or Send.
6. The comment posts through the existing endpoint (notifications unchanged). The thread reloads from the server and scrolls to the new comment, and that row's 💬 badge updates to the new count.

One role: any logged-in user who can see Pipeline Metrics.

## UI changes

**Quote Summary popup (`qs-*`)**
- New section **"Comments" + `qs-count` badge with the total**, the last section in `.qs-body` after Details, directly above the footer comment box.
- Thread body: a scroll area with a max height of about 5 comments that opens scrolled to the bottom. Each comment shows the author's username, the date and time (quote page format), and the rendered text (mentions highlighted, line breaks kept).
- States:
  - Loading: one line, "Loading comments…".
  - Empty: "No comments yet — start the conversation below." (the section is shown, not hidden).
  - Error: "Couldn't load comments" + a **Retry** link that refetches. Posting still works.
- Remove the `#qs-confirm` "Comment posted" message and its markup and logic; the new comment appearing in the thread is the confirmation.

**Pipeline table rows**
- Quote ID cell: after the ID button, a small 💬 icon (inline SVG, like the other `qs`/`pt` icons) with the count. Nothing is rendered when the count is 0. Clicking it opens the popup (same `data-open` behavior as the ID). No new column, and the 18-column `<thead>` is unchanged.

## Data model changes

None. Read-only use of the existing `comments` table.

- `PipelineTableRepository::getPage()`: add `(SELECT COUNT(*) FROM comments c WHERE c.id_rfq = rfq.id) AS comment_count` to the inner SELECT, list it in the outer SELECT, and expose it on each row (e.g. `commentCount`, an int).
- New endpoint `QUOTE_SC . 'get_quote_comments/{id}'` → `scripts/utilities/get_quote_comments.php`, JSON:
  `{ "comments": [ { "id", "user", "date", "html" } ] }`, oldest first, where `html` = `render_comment_text()` output. It must check the session itself (`ControlSesion::sesion_iniciada()`) and return `401 {error}` without one. Errors → `{error}` JSON with a generic message, never the raw SQL. Resolve usernames with a JOIN on `usuarios` (`nombre_usuario`), not a lookup per comment; a deleted user shows as "Unknown user".

## External dependencies

None.

## Acceptance criteria

- [ ] Opening the popup for a quote with comments shows them oldest → newest, scrolled to the newest, with the count in the section title matching the table badge.
- [ ] With more than ~5 comments the thread scrolls internally; the popup itself does not grow beyond its current max height.
- [ ] Comment text is escaped (`<script>` shows as text), @mentions are highlighted and line breaks are kept.
- [ ] A quote with no comments shows "No comments yet — start the conversation below." and no 💬 badge in its row.
- [ ] When the endpoint fails, "Couldn't load comments" + Retry appears, Retry refetches, and posting still works.
- [ ] Opening quote A, then quickly quote B, never shows A's comments in B's popup (`st.openId` guard).
- [ ] Posting adds the comment to the bottom of the thread, scrolls to it, updates the row's badge (it appears if it was 0), and notifications fire exactly as before. The "Comment posted" message is gone.
- [ ] `get_quote_comments` without a session returns 401 and no comment data.
- [ ] The table still has 18 columns per row, and sorting, filters and paging are unchanged.

## Out of scope

- Editing or deleting comments from the popup (stays on the quote page)
- Server-side paging or loading on scroll
- Live updates when other users comment while the popup is open
- Any change to the quote page's own comments timeline
- Sorting or filtering the table by comment count

## Decisions

- **Thread order: chat-style, oldest top / newest bottom.** Chosen over newest-first (quote page order) because the thread sits directly above the comment box, so replying reads naturally.
- **Long threads: fetch all, scroll area about 5 comments tall, opened at the bottom.** The user proposed loading on scroll; we agreed comment volume per quote is small, so one fetch gives the same experience without the scroll-jump, loading and end-of-list complexity of upward paging.
- **After posting: reload the thread and drop the "Comment posted" message.** Seeing the comment appear is the confirmation, and reloading from the server gives the real author and time.
- **States: "Loading comments…", "No comments yet — start the conversation below.", and "Couldn't load comments" + Retry.** The empty section stays visible (unlike documents) so users know the popup checked.
- **Comment count in the table: in scope.** The user judged it small and useful for picking which quote to open.
- **Count placement: 💬 + number inside the Quote ID cell, hidden at 0, clickable.** Chosen over a new Comments column to keep the wide 18-column table and its `<thead>` unchanged.
- **(You decide) Section placement: last in `.qs-body`, after Details.** Puts the thread right above the comment box.
- **(You decide) Comment display: username, date/time in the quote page format, `render_comment_text()` output.** Matches the quote page and reuses its escaping and mention highlighting.
- **(You decide) Badge sync after posting: update that row's count in place.** Avoids a table reload while keeping the row consistent with the thread.
- **(You decide) New endpoint `get_quote_comments`, session-checked, generic error JSON.** Follows the `get_quote_files` pattern without repeating the known unauthenticated-endpoint bug.
- **(You decide) Count via a correlated subquery in `getPage()`.** One query per page instead of one per row.
