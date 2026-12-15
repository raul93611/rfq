<?php
require_once 'vendor/autoload.php';
require_once 'app/Service/ServiceImporter.inc.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Column order is what ServiceImporter::readRows() reads by position.
$spreadsheet = new Spreadsheet();
$spreadsheet->getActiveSheet()->fromArray(ServiceImporter::TEMPLATE_HEADERS, null, 'A1');

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="Service_Import_Template.xlsx"');
header('Cache-Control: max-age=0');

(new Xlsx($spreadsheet))->save('php://output');
