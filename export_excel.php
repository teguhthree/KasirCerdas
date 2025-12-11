<?php
session_start();
require 'config.php';
require 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

// Get filter parameters
$bulan = isset($_GET['bulan']) ? (int)$_GET['bulan'] : date('n');
$tahun = isset($_GET['tahun']) ? (int)$_GET['tahun'] : date('Y');
$kategori = isset($_GET['kategori']) ? $_GET['kategori'] : '';

// Create date range for the selected month
$startDate = new DateTime("$tahun-$bulan-01 00:00:00");
$endDate = clone $startDate;
$endDate->modify('last day of this month')->setTime(23, 59, 59);

// Convert to MongoDB UTCDateTime
$startTimestamp = new MongoDB\BSON\UTCDateTime($startDate->getTimestamp() * 1000);
$endTimestamp = new MongoDB\BSON\UTCDateTime($endDate->getTimestamp() * 1000);

// Build query
$query = [
    'tanggal' => [
        '$gte' => $startTimestamp,
        '$lte' => $endTimestamp
    ]
];

// Get transactions
$collection = $database->selectCollection('transaksi');
$transactions = $collection->find($query, ['sort' => ['tanggal' => 1]])->toArray();

// Get product collection for details
$produkCollection = $database->selectCollection('produk');

// Filter by category if specified
if (!empty($kategori)) {
    $filteredTransactions = [];
    foreach ($transactions as $transaction) {
        $hasCategory = false;
        foreach ($transaction['barang'] as $item) {
            $produk = $produkCollection->findOne(['id_produk' => $item['id_produk']]);
            if ($produk && $produk['kategori'] === $kategori) {
                $hasCategory = true;
                break;
            }
        }
        if ($hasCategory) {
            $filteredTransactions[] = $transaction;
        }
    }
    $transactions = $filteredTransactions;
}

// Create new Spreadsheet
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Set document properties
$spreadsheet->getProperties()
    ->setCreator("3 PUTRA TOKO")
    ->setTitle("Laporan Transaksi")
    ->setSubject("Laporan Transaksi Bulanan");

// Header styling
$headerStyle = [
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF'],
        'size' => 12
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => '4CAF50']
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => '000000']
        ]
    ]
];

// Set title
$namaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

$sheet->setCellValue('A1', 'LAPORAN TRANSAKSI 3 PUTRA TOKO');
$sheet->mergeCells('A1:D1');
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$periodeText = "Periode: {$namaBulan[$bulan]} $tahun";
if (!empty($kategori)) {
    $periodeText .= " - Kategori: $kategori";
}
$sheet->setCellValue('A2', $periodeText);
$sheet->mergeCells('A2:D2');
$sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Set column headers
$sheet->setCellValue('A4', 'ID Transaksi');
$sheet->setCellValue('B4', 'Tanggal');
$sheet->setCellValue('C4', 'Detail Barang');
$sheet->setCellValue('D4', 'Total Harga');

$sheet->getStyle('A4:D4')->applyFromArray($headerStyle);
$sheet->getRowDimension(4)->setRowHeight(25);

// Set column widths
$sheet->getColumnDimension('A')->setWidth(15);
$sheet->getColumnDimension('B')->setWidth(15);
$sheet->getColumnDimension('C')->setWidth(50);
$sheet->getColumnDimension('D')->setWidth(18);

// Fill data
$row = 5;
$totalKeseluruhan = 0;

foreach ($transactions as $transaction) {
    $sheet->setCellValue('A' . $row, $transaction['id_transaksi']);
    $sheet->setCellValue('B' . $row, date('d-m-Y', $transaction['tanggal']->toDateTime()->getTimestamp()));
    
    // Build detail barang
    $detailBarang = [];
    foreach ($transaction['barang'] as $item) {
        $produk = $produkCollection->findOne(['id_produk' => $item['id_produk']]);
        if ($produk) {
            $detailBarang[] = $produk['namabrg'] . ' (' . $item['jumlah'] . ' x Rp. ' . number_format($item['harga'], 0, ',', '.') . ')';
        }
    }
    $sheet->setCellValue('C' . $row, implode("\n", $detailBarang));
    $sheet->getStyle('C' . $row)->getAlignment()->setWrapText(true);
    
    $sheet->setCellValue('D' . $row, 'Rp. ' . number_format($transaction['total_harga'], 0, ',', '.'));
    $sheet->getStyle('D' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    
    // Add borders
    $sheet->getStyle('A' . $row . ':D' . $row)->applyFromArray([
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => 'CCCCCC']
            ]
        ]
    ]);
    
    $totalKeseluruhan += $transaction['total_harga'];
    $row++;
}

// Add total row
if (count($transactions) > 0) {
    $sheet->setCellValue('C' . $row, 'TOTAL KESELURUHAN');
    $sheet->setCellValue('D' . $row, 'Rp. ' . number_format($totalKeseluruhan, 0, ',', '.'));
    $sheet->getStyle('C' . $row . ':D' . $row)->applyFromArray([
        'font' => ['bold' => true],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => 'E8F5E9']
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => '000000']
            ]
        ]
    ]);
    $sheet->getStyle('D' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
}

// Set headers for download
$filename = "Laporan_Transaksi_{$namaBulan[$bulan]}_{$tahun}";
if (!empty($kategori)) {
    $filename .= "_" . str_replace(' ', '_', $kategori);
}
$filename .= ".xlsx";

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit();
?>
