<?php
session_start();
require 'config.php';

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

$transaksiCollection = $database->selectCollection('transaksi');
$produkCollection = $database->selectCollection('produk');

// Ambil data transaksi
$idTransaksi = $_GET['id'] ?? '';
$transaksi = $transaksiCollection->findOne(['id_transaksi' => $idTransaksi]);

if (!$transaksi) {
    die('Transaksi tidak ditemukan!');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Transaksi - <?php echo htmlspecialchars($transaksi['id_transaksi']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Courier New', monospace;
            background-color: #f5f5f5;
            padding: 20px;
        }

        .struk-container {
            max-width: 300px;
            margin: 0 auto;
            background: white;
            padding: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }

        .struk-header {
            text-align: center;
            border-bottom: 2px dashed #000;
            padding-bottom: 15px;
            margin-bottom: 15px;
        }

        .struk-header h1 {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .struk-header p {
            font-size: 11px;
            margin: 2px 0;
        }

        .struk-info {
            margin-bottom: 15px;
            font-size: 11px;
        }

        .struk-info p {
            margin: 3px 0;
        }

        .struk-items {
            border-top: 1px dashed #000;
            border-bottom: 1px dashed #000;
            padding: 10px 0;
            margin: 15px 0;
        }

        .struk-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 11px;
        }

        .struk-item-name {
            flex: 1;
            margin-right: 10px;
        }

        .struk-item-detail {
            text-align: right;
            white-space: nowrap;
        }

        .struk-total {
            margin-top: 15px;
            padding-top: 10px;
            border-top: 2px dashed #000;
        }

        .struk-total-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            font-size: 12px;
        }

        .struk-total-row.grand-total {
            font-weight: bold;
            font-size: 14px;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 2px solid #000;
        }

        .struk-payment {
            margin-top: 15px;
            padding-top: 10px;
            border-top: 1px dashed #000;
            font-size: 11px;
        }

        .struk-payment p {
            margin: 3px 0;
        }

        .struk-footer {
            text-align: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 2px dashed #000;
            font-size: 10px;
        }

        .struk-footer p {
            margin: 5px 0;
        }

        .print-buttons {
            text-align: center;
            margin-top: 20px;
        }

        .btn {
            padding: 10px 20px;
            margin: 0 10px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
        }

        .btn-print {
            background-color: #007bff;
            color: white;
        }

        .btn-print:hover {
            background-color: #0056b3;
        }

        .btn-back {
            background-color: #6c757d;
            color: white;
        }

        .btn-back:hover {
            background-color: #545b62;
        }

        @media print {
            body {
                background-color: white;
                padding: 0;
            }

            .print-buttons {
                display: none;
            }

            .struk-container {
                box-shadow: none;
                max-width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="struk-container">
        <div class="struk-header">
            <h1>3 PUTR TOKO</h1>
            <p>Jl. Ngasem Sukodono RT.23 RW.03</p>
            <p>Telp: (62) 895-3234-49220</p>
            <p>================================</p>
        </div>

        <div class="struk-info">
            <p><strong>ID Transaksi:</strong> <?php echo htmlspecialchars($transaksi['id_transaksi']); ?></p>
            <p><strong>Tanggal:</strong> <?php echo date('d/m/Y H:i:s', $transaksi['tanggal']->toDateTime()->getTimestamp()); ?></p>
            <p><strong>Kasir:</strong> <?php echo htmlspecialchars($transaksi['kasir'] ?? $_SESSION['username']); ?></p>
        </div>

        <div class="struk-items">
            <?php foreach ($transaksi['barang'] as $item): ?>
            <div class="struk-item">
                <div class="struk-item-name">
                    <?php echo htmlspecialchars($item['nama_produk'] ?? $item['id_produk']); ?>
                </div>
                <div class="struk-item-detail">
                    <?php echo $item['jumlah']; ?> x <?php echo number_format($item['harga'], 0, ',', '.'); ?>
                </div>
            </div>
            <div class="struk-item">
                <div class="struk-item-name"></div>
                <div class="struk-item-detail">
                    Rp. <?php echo number_format($item['subtotal'] ?? ($item['jumlah'] * $item['harga']), 0, ',', '.'); ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="struk-total">
            <div class="struk-total-row">
                <span>Subtotal:</span>
                <span>Rp. <?php echo number_format($transaksi['total_harga'], 0, ',', '.'); ?></span>
            </div>
            <?php if (isset($transaksi['metode_pembayaran'])): ?>
            <div class="struk-total-row">
                <span>Metode:</span>
                <span><?php echo htmlspecialchars($transaksi['metode_pembayaran']); ?></span>
            </div>
            <?php endif; ?>
            <?php if (isset($transaksi['uang_diterima']) && $transaksi['metode_pembayaran'] === 'Tunai'): ?>
            <div class="struk-total-row">
                <span>Bayar:</span>
                <span>Rp. <?php echo number_format($transaksi['uang_diterima'], 0, ',', '.'); ?></span>
            </div>
            <div class="struk-total-row">
                <span>Kembalian:</span>
                <span>Rp. <?php echo number_format($transaksi['kembalian'] ?? 0, 0, ',', '.'); ?></span>
            </div>
            <?php endif; ?>
            <div class="struk-total-row grand-total">
                <span>TOTAL:</span>
                <span>Rp. <?php echo number_format($transaksi['total_harga'], 0, ',', '.'); ?></span>
            </div>
        </div>

        <div class="struk-footer">
            <p>================================</p>
            <p><strong>Terima Kasih</strong></p>
            <p>Barang yang sudah dibeli</p>
            <p>tidak dapat ditukar/dikembalikan</p>
            <p>================================</p>
            <p style="margin-top: 10px;">Sistem Kasir 3 PUTRA TOKO</p>
            <p>By: @teguhthree_</p>
        </div>
    </div>

    <div class="print-buttons">
        <button class="btn btn-print" onclick="window.print()">Cetak Struk</button>
        <button class="btn btn-back" onclick="window.location.href='kasir.php'">Kembali ke Kasir</button>
        <button class="btn btn-back" onclick="window.location.href='manajemen_transaksi.php'">Lihat Transaksi</button>
    </div>

    <script>
        // Auto print saat halaman dimuat (opsional, bisa diaktifkan jika diperlukan)
        // window.onload = function() {
        //     window.print();
        // }
    </script>
</body>
</html>

