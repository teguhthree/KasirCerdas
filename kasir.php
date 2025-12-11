<?php
session_start();
require 'config.php';

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

$produkCollection = $database->selectCollection('produk');
$transaksiCollection = $database->selectCollection('transaksi');
$pelangganCollection = $database->selectCollection('pelanggan');

// Proses transaksi pembelian
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['proses_transaksi'])) {
    // Generate ID transaksi baru
    $lastTransaction = $transaksiCollection->findOne([], ['sort' => ['id_transaksi' => -1]]);
    $newId = 'TRX001';
    if ($lastTransaction) {
        $lastId = (int)substr($lastTransaction['id_transaksi'], 3);
        $newId = 'TRX' . str_pad($lastId + 1, 3, '0', STR_PAD_LEFT);
    }

    // Mengambil data barang dari form
    $barang = [];
    $totalHarga = 0;
    
    // Validasi stok sebelum melakukan transaksi
    $stokMencukupi = true;
    $pesanError = '';
    
    if (isset($_POST['id_produk']) && is_array($_POST['id_produk'])) {
        for ($i = 0; $i < count($_POST['id_produk']); $i++) {
            $produk = $produkCollection->findOne(['id_produk' => $_POST['id_produk'][$i]]);
            if ($produk && $produk['stok'] < $_POST['jumlah'][$i]) {
                $stokMencukupi = false;
                $pesanError .= "Stok {$produk['namabrg']} tidak mencukupi. Stok tersedia: {$produk['stok']}\n";
            }
        }
    }

    if (!$stokMencukupi) {
        echo "<script>alert('$pesanError'); window.history.back();</script>";
        exit();
    }

    // Jika stok mencukupi, lanjutkan dengan transaksi
    if (isset($_POST['id_produk']) && is_array($_POST['id_produk'])) {
        for ($i = 0; $i < count($_POST['id_produk']); $i++) {
            $produk = $produkCollection->findOne(['id_produk' => $_POST['id_produk'][$i]]);
            if ($produk) {
                $subtotal = (int)$_POST['jumlah'][$i] * (int)$_POST['harga'][$i];
                $barang[] = [
                    'id_produk' => $_POST['id_produk'][$i],
                    'nama_produk' => $produk['namabrg'],
                    'jumlah' => (int)$_POST['jumlah'][$i],
                    'harga' => (int)$_POST['harga'][$i],
                    'subtotal' => $subtotal
                ];
                $totalHarga += $subtotal;
                
                // Update stok produk
                $produkCollection->updateOne(
                    ['id_produk' => $_POST['id_produk'][$i]],
                    ['$inc' => ['stok' => -(int)$_POST['jumlah'][$i]]]
                );
            }
        }
    }

    // Simpan transaksi
    $idPelanggan = !empty($_POST['id_pelanggan']) ? $_POST['id_pelanggan'] : 'UMUM';
    
    $transaksiData = [
        'id_transaksi' => $newId,
        'tanggal' => new MongoDB\BSON\UTCDateTime(time() * 1000),
        'id_pelanggan' => $idPelanggan,
        'total_harga' => $totalHarga,
        'metode_pembayaran' => $_POST['metode_pembayaran'],
        'uang_diterima' => isset($_POST['uang_diterima']) ? (int)$_POST['uang_diterima'] : $totalHarga,
        'kembalian' => isset($_POST['uang_diterima']) ? (int)$_POST['uang_diterima'] - $totalHarga : 0,
        'barang' => $barang,
        'kasir' => $_SESSION['username']
    ];

    $result = $transaksiCollection->insertOne($transaksiData);
    
    // Redirect ke halaman cetak struk
    header('Location: cetak_struk.php?id=' . $newId);
    exit();
}

// Mengambil semua produk untuk autocomplete
$produkList = $produkCollection->find(['stok' => ['$gt' => 0]])->toArray();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kasir 3 PUTRA TOKO</title>
    <link rel="stylesheet" href="styles.css">
    <!-- QuaggaJS untuk scan barcode -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/quagga/0.12.1/quagga.min.js"></script>
    <style>
        .kasir-container {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
            margin-top: 20px;
        }

        .scan-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }

        .scan-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #ff7f50;
        }

        .scan-header h3 {
            margin: 0;
            color: #2c3e50;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .scan-header h3::before {
            content: "📷";
            font-size: 24px;
        }

        .scan-menu-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }

        .btn-scan-menu {
            flex: 1;
            padding: 12px;
            background-color: #f8f9fa;
            border: 2px solid #ddd;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
            color: #2c3e50;
            transition: all 0.3s;
            text-align: center;
        }

        .btn-scan-menu:hover {
            background-color: #ff7f50;
            color: white;
            border-color: #ff7f50;
        }

        .btn-scan-menu.active {
            background-color: #ff7f50;
            color: white;
            border-color: #ff7f50;
        }

        .scan-input-group {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .scan-input-group input {
            flex: 1;
            padding: 12px;
            font-size: 16px;
            border: 2px solid #ddd;
            border-radius: 4px;
        }

        .scan-input-group input:focus {
            border-color: #ff7f50;
            outline: none;
        }

        .btn-scan {
            background-color: #ff7f50;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
        }

        .btn-scan:hover {
            background-color: #ff6347;
        }

        .cart-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            max-height: 500px;
            overflow-y: auto;
        }

        .cart-item {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 10px;
            padding: 15px;
            border-bottom: 1px solid #eee;
            align-items: center;
        }

        .cart-item:last-child {
            border-bottom: none;
        }

        .cart-item-header {
            font-weight: bold;
            background-color: #f8f9fa;
            padding: 10px 15px;
            border-radius: 4px;
        }

        .cart-item input[type="number"] {
            width: 60px;
            padding: 5px;
            text-align: center;
        }

        .btn-remove {
            background-color: #dc3545;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
        }

        .btn-remove:hover {
            background-color: #c82333;
        }

        .payment-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .total-display {
            background: linear-gradient(135deg, #ff7f50, #ff6347);
            color: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
        }

        .total-display h3 {
            margin: 0 0 10px 0;
            font-size: 18px;
        }

        .total-display .amount {
            font-size: 32px;
            font-weight: bold;
        }

        .payment-method {
            margin-bottom: 20px;
        }

        .payment-method label {
            display: block;
            margin-bottom: 10px;
            font-weight: bold;
            color: #2c3e50;
        }

        .payment-options {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
        }

        .payment-option {
            padding: 15px;
            border: 2px solid #ddd;
            border-radius: 8px;
            cursor: pointer;
            text-align: center;
            transition: all 0.3s;
        }

        .payment-option:hover {
            border-color: #ff7f50;
            background-color: #fff5f2;
        }

        .payment-option input[type="radio"] {
            display: none;
        }

        .payment-option input[type="radio"]:checked + label {
            color: #ff7f50;
            font-weight: bold;
        }

        .payment-option label {
            cursor: pointer;
            display: block;
            margin: 0;
        }

        .payment-option input[type="radio"]:checked ~ .payment-option {
            border-color: #ff7f50;
            background-color: #fff5f2;
        }

        input[type="radio"]:checked + label {
            color: #ff7f50;
            font-weight: bold;
        }

        .cash-input {
            margin-top: 15px;
            display: none;
        }

        .cash-input.show {
            display: block;
        }

        .cash-input input {
            width: 100%;
            padding: 12px;
            font-size: 16px;
            border: 2px solid #ddd;
            border-radius: 4px;
        }

        .kembalian-display {
            margin-top: 10px;
            padding: 10px;
            background-color: #d4edda;
            border-radius: 4px;
            color: #155724;
            font-weight: bold;
            display: none;
        }

        .kembalian-display.show {
            display: block;
        }

        .btn-checkout {
            width: 100%;
            padding: 15px;
            background-color: #28a745;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 20px;
        }

        .btn-checkout:hover {
            background-color: #218838;
        }

        .btn-checkout:disabled {
            background-color: #6c757d;
            cursor: not-allowed;
        }

        .empty-cart {
            text-align: center;
            padding: 40px;
            color: #999;
        }

        .produk-suggestion {
            position: absolute;
            background: white;
            border: 1px solid #ddd;
            border-radius: 4px;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            width: 100%;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            display: none;
        }

        .produk-suggestion-item {
            padding: 10px;
            cursor: pointer;
            border-bottom: 1px solid #eee;
        }

        .produk-suggestion-item:hover {
            background-color: #f8f9fa;
        }

        .produk-suggestion-item:last-child {
            border-bottom: none;
        }

        .scan-wrapper {
            position: relative;
        }

        .scan-mode {
            animation: fadeIn 0.3s ease-in;
        }

        /* Camera Scan Styles */
        .camera-scan-container {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .camera-controls {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }

        .btn-camera {
            flex: 1;
            padding: 12px 20px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: all 0.3s;
        }

        .btn-camera:hover {
            background-color: #0056b3;
            transform: scale(1.05);
        }

        .btn-camera.btn-stop {
            background-color: #dc3545;
        }

        .btn-camera.btn-stop:hover {
            background-color: #c82333;
        }

        #camera-preview {
            position: relative;
            width: 100%;
            max-width: 640px;
            margin: 0 auto;
            background: #000;
            border-radius: 8px;
            overflow: hidden;
        }

        #interactive {
            width: 100%;
            height: 400px;
            position: relative;
        }

        .camera-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            pointer-events: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }

        .scan-line {
            width: 80%;
            height: 3px;
            background: linear-gradient(90deg, transparent, #00ff00, transparent);
            animation: scanAnimation 2s linear infinite;
            margin-bottom: 20px;
        }

        @keyframes scanAnimation {
            0% {
                transform: translateY(-50%);
            }
            100% {
                transform: translateY(350px);
            }
        }

        .scan-hint {
            color: white;
            font-size: 16px;
            text-align: center;
            background: rgba(0, 0, 0, 0.7);
            padding: 10px 20px;
            border-radius: 4px;
            margin-top: 20px;
        }

        .scan-result {
            background: #d4edda;
            border: 2px solid #28a745;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
            text-align: center;
        }

        .scan-result p {
            margin-bottom: 15px;
            font-size: 16px;
            color: #155724;
        }

        .btn-confirm-scan {
            background-color: #28a745;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            margin-right: 10px;
        }

        .btn-confirm-scan:hover {
            background-color: #218838;
        }

        .btn-cancel-scan {
            background-color: #6c757d;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
        }

        .btn-cancel-scan:hover {
            background-color: #5a6268;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .produk-list-item {
            transition: all 0.2s;
        }

        .produk-list-item:hover {
            background-color: #f8f9fa !important;
            border-color: #ff7f50 !important;
            transform: translateX(5px);
        }

        .produk-list-item button:hover {
            background-color: #218838 !important;
            transform: scale(1.05);
        }

        @media (max-width: 768px) {
            .kasir-container {
                grid-template-columns: 1fr;
            }

            .scan-menu-buttons {
                flex-direction: column;
            }

            .scan-header h3 {
                font-size: 16px;
            }
        }
    </style>
</head>
<body>
    <header>
        <h1>3 PUTRA TOKO</h1>
        <div class="search-container">
            <input type="text" id="search-input" placeholder="Cari menu...">
            <input type="submit" value="Cari" onclick="searchPage()">
        </div>
        <div class="user-info">
            <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
        </div>
    </header>

    <main>
        <div class="sidebar">
            <h2>Manajemen</h2>
            <a href="manajemen_produk.php">Produk</a>
            <a href="manajemen_pemasok.php">Pemasok</a>
            <a href="manajemen_transaksi.php">Transaksi</a>
            <h2>Menu</h2>
            <a href="cek_stok_cerdas.php">Cek Stok Cerdas</a>
            <a href="kasir.php" class="active">Kasir</a>
            <a href="index.php">Beranda</a>
            <a href="logout.php">Logout</a>
        </div>

        <div class="content">
            <h2>Sistem Kasir - Transaksi Pembelian</h2>
            <p>Pindai atau masukkan kode produk untuk memulai transaksi</p>

            <div class="kasir-container">
                <!-- Bagian Kiri: Scan dan Keranjang -->
                <div>
                    <div class="scan-section">
                        <div class="scan-header">
                            <h3>Menu Pindai Barang</h3>
                        </div>
                        
                        <div class="scan-menu-buttons">
                            <button class="btn-scan-menu active" onclick="setScanMode('barcode')" id="btn-barcode">
                                📷 Scan Barcode
                            </button>
                            <button class="btn-scan-menu" onclick="setScanMode('manual')" id="btn-manual">
                                ⌨️ Input Manual
                            </button>
                            <button class="btn-scan-menu" onclick="setScanMode('list')" id="btn-list">
                                📋 Daftar Produk
                            </button>
                        </div>

                        <!-- Mode Scan Barcode dengan Kamera -->
                        <div id="scan-mode-barcode" class="scan-mode">
                            <div class="camera-scan-container">
                                <div class="camera-controls">
                                    <button class="btn-camera" id="btn-start-camera" onclick="startCameraScan()">
                                        📹 Buka Kamera
                                    </button>
                                    <button class="btn-camera btn-stop" id="btn-stop-camera" onclick="stopCameraScan()" style="display: none;">
                                        ⏹️ Tutup Kamera
                                    </button>
                                </div>
                                <div id="camera-preview" style="display: none;">
                                    <div id="interactive" class="viewport"></div>
                                    <div class="camera-overlay">
                                        <div class="scan-line"></div>
                                        <p class="scan-hint">Arahkan kamera ke barcode produk</p>
                                    </div>
                                </div>
                                <div class="scan-result" id="scan-result" style="display: none;">
                                    <p>Barcode terdeteksi: <strong id="detected-barcode"></strong></p>
                                    <button class="btn-confirm-scan" onclick="confirmScannedBarcode()">Konfirmasi & Tambah</button>
                                    <button class="btn-cancel-scan" onclick="cancelScannedBarcode()">Batal</button>
                                </div>
                            </div>
                        </div>

                        <!-- Mode Input Manual -->
                        <div id="scan-mode-input" class="scan-mode" style="display: none;">
                            <div class="scan-wrapper">
                                <div class="scan-input-group">
                                    <input type="text" id="barcode-input" placeholder="Masukkan ID Produk / Nama Produk" autofocus>
                                    <button class="btn-scan" onclick="scanProduk()">Tambah</button>
                                </div>
                                <div id="produk-suggestion" class="produk-suggestion"></div>
                            </div>
                        </div>

                        <!-- Mode Daftar Produk -->
                        <div id="scan-mode-list" class="scan-mode" style="display: none;">
                            <div class="produk-list-container">
                                <input type="text" id="search-produk" placeholder="Cari produk..." oninput="filterProdukList()" style="width: 100%; padding: 10px; margin-bottom: 10px; border: 2px solid #ddd; border-radius: 4px;">
                                <div id="produk-list" style="max-height: 300px; overflow-y: auto; border: 1px solid #ddd; border-radius: 4px; padding: 10px;">
                                    <!-- Daftar produk akan diisi oleh JavaScript -->
                                </div>
                            </div>
                        </div>

                        <div class="cart-section">
                            <h3>Keranjang Belanja</h3>
                            <div id="cart-items">
                                <div class="empty-cart" id="empty-cart">
                                    <p>Keranjang masih kosong</p>
                                    <p>Mulai dengan memindai atau memasukkan produk</p>
                                </div>
                                <div id="cart-content" style="display: none;">
                                    <div class="cart-item cart-item-header">
                                        <div>Produk</div>
                                        <div>Harga</div>
                                        <div>Jumlah</div>
                                        <div>Subtotal</div>
                                        <div>Aksi</div>
                                    </div>
                                    <div id="cart-list"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bagian Kanan: Pembayaran -->
                <div>
                    <div class="payment-section">
                        <div class="total-display">
                            <h3>Total Belanja</h3>
                            <div class="amount" id="total-amount">Rp. 0</div>
                        </div>

                        <form method="POST" action="" id="checkout-form">
                            <div class="payment-method">
                                <label>Metode Pembayaran:</label>
                                <div class="payment-options">
                                    <div class="payment-option">
                                        <input type="radio" id="tunai" name="metode_pembayaran" value="Tunai" checked onchange="toggleCashInput()">
                                        <label for="tunai">💵 Tunai</label>
                                    </div>
                                    <div class="payment-option">
                                        <input type="radio" id="kartu" name="metode_pembayaran" value="Kartu Debit/Kredit" onchange="toggleCashInput()">
                                        <label for="kartu">💳 Kartu</label>
                                    </div>
                                    <div class="payment-option">
                                        <input type="radio" id="ewallet" name="metode_pembayaran" value="E-Wallet" onchange="toggleCashInput()">
                                        <label for="ewallet">📱 E-Wallet</label>
                                    </div>
                                </div>
                            </div>

                            <div class="cash-input show" id="cash-input">
                                <label>Uang Diterima:</label>
                                <input type="number" id="uang-diterima" name="uang_diterima" placeholder="Masukkan jumlah uang" oninput="calculateChange()">
                                <div class="kembalian-display" id="kembalian-display">
                                    Kembalian: <span id="kembalian-amount">Rp. 0</span>
                                </div>
                            </div>

                            <input type="hidden" name="proses_transaksi" value="1">
                            <input type="hidden" name="id_pelanggan" id="id_pelanggan" value="UMUM">
                            <div id="hidden-inputs"></div>

                            <button type="submit" class="btn-checkout" id="btn-checkout" disabled>
                                Proses Transaksi & Cetak Struk
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div class="blog">
            <p>Sistem Kasir 3 PUTRA TOKO</p>
            <p>By: @teguhthree_</p>
        </div>
    </footer>

    <script>
        let cart = [];
        const produkList = <?php echo json_encode($produkList); ?>;
        let currentScanMode = 'barcode';
        let cameraActive = false;
        let detectedBarcodeValue = null;

        // Fungsi untuk mengatur mode pemindaian
        function setScanMode(mode) {
            currentScanMode = mode;
            
            // Stop camera jika sedang aktif
            if (cameraActive) {
                stopCameraScan();
            }
            
            // Update tombol aktif
            document.querySelectorAll('.btn-scan-menu').forEach(btn => {
                btn.classList.remove('active');
            });
            
            if (mode === 'barcode') {
                document.getElementById('btn-barcode').classList.add('active');
                document.getElementById('scan-mode-barcode').style.display = 'block';
                document.getElementById('scan-mode-input').style.display = 'none';
                document.getElementById('scan-mode-list').style.display = 'none';
            } else if (mode === 'manual') {
                document.getElementById('btn-manual').classList.add('active');
                document.getElementById('scan-mode-barcode').style.display = 'none';
                document.getElementById('scan-mode-input').style.display = 'block';
                document.getElementById('scan-mode-list').style.display = 'none';
                document.getElementById('barcode-input').placeholder = 'Masukkan ID Produk atau Nama Produk';
                document.getElementById('barcode-input').focus();
            } else if (mode === 'list') {
                document.getElementById('btn-list').classList.add('active');
                document.getElementById('scan-mode-barcode').style.display = 'none';
                document.getElementById('scan-mode-input').style.display = 'none';
                document.getElementById('scan-mode-list').style.display = 'block';
                loadProdukList();
            }
        }

        // Fungsi untuk memulai scan kamera
        function startCameraScan() {
            if (cameraActive) {
                return;
            }

            // Cek apakah browser mendukung getUserMedia
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                alert('Browser Anda tidak mendukung akses kamera. Silakan gunakan mode Input Manual.');
                return;
            }

            // Tampilkan preview kamera
            document.getElementById('camera-preview').style.display = 'block';
            document.getElementById('btn-start-camera').style.display = 'none';
            document.getElementById('btn-stop-camera').style.display = 'inline-block';
            document.getElementById('scan-result').style.display = 'none';

            // Konfigurasi QuaggaJS dengan pengaturan yang lebih sensitif
            Quagga.init({
                inputStream: {
                    name: "Live",
                    type: "LiveStream",
                    target: document.querySelector('#interactive'),
                    constraints: {
                        width: 640,
                        height: 400,
                        facingMode: "environment" // Gunakan kamera belakang jika tersedia
                    },
                    area: { // Area scanning yang lebih besar
                        top: "0%",
                        right: "0%",
                        left: "0%",
                        bottom: "0%"
                    }
                },
                decoder: {
                    readers: [
                        "code_128_reader",
                        "ean_reader",
                        "ean_8_reader",
                        "code_39_reader",
                        "code_39_vin_reader",
                        "codabar_reader",
                        "upc_reader",
                        "upc_e_reader",
                        "i2of5_reader"
                    ],
                    debug: {
                        drawBoundingBox: true,
                        showFrequency: false,
                        drawScanline: true,
                        showPattern: false
                    },
                    multiple: false
                },
                locator: {
                    patchSize: "medium",
                    halfSample: false // Nonaktifkan halfSample untuk akurasi lebih baik
                },
                locate: true,
                numOfWorkers: 4, // Tambah workers untuk performa lebih baik
                frequency: 10 // Frekuensi scanning lebih tinggi
            }, function(err) {
                if (err) {
                    console.error('Error initializing Quagga:', err);
                    alert('Gagal mengakses kamera. Pastikan Anda memberikan izin akses kamera.\n\nError: ' + err.message);
                    stopCameraScan();
                    return;
                }
                console.log("QuaggaJS initialized successfully");
                Quagga.start();
                cameraActive = true;
                
                // Tampilkan pesan bahwa scanner siap
                showNotification('Kamera siap! Arahkan ke barcode produk.');
            });

            // Event listener untuk mendeteksi barcode
            let lastCode = '';
            let codeTimeout = null;
            
            Quagga.onDetected(function(result) {
                const code = result.codeResult.code;
                const format = result.codeResult.format;
                
                console.log('Barcode detected:', code, 'Format:', format);
                
                // Hindari deteksi ganda dengan delay
                if (code === lastCode) {
                    return;
                }
                
                lastCode = code;
                
                // Clear timeout sebelumnya
                if (codeTimeout) {
                    clearTimeout(codeTimeout);
                }
                
                // Set timeout untuk memastikan deteksi stabil
                codeTimeout = setTimeout(function() {
                    detectedBarcodeValue = code;
                    
                    // Stop kamera setelah deteksi
                    stopCameraScan();
                    
                    // Tampilkan hasil scan
                    document.getElementById('detected-barcode').textContent = code + ' (Format: ' + format + ')';
                    document.getElementById('scan-result').style.display = 'block';
                    
                    console.log('Mencari produk dengan barcode:', code);
                    console.log('Daftar produk:', produkList.map(p => ({id: p.id_produk, barcode: p.barcode || p.id_produk, nama: p.namabrg})));
                    
                    // Cari produk berdasarkan barcode atau ID produk (case insensitive)
                    const produk = produkList.find(p => {
                        const pBarcode = (p.barcode || p.id_produk || '').toString().toLowerCase().trim();
                        const pId = (p.id_produk || '').toString().toLowerCase().trim();
                        const scannedCode = code.toString().toLowerCase().trim();
                        
                        console.log('Membandingkan:', {
                            scanned: scannedCode,
                            produkBarcode: pBarcode,
                            produkId: pId,
                            match: pBarcode === scannedCode || pId === scannedCode
                        });
                        
                        return pBarcode === scannedCode || pId === scannedCode;
                    });

                    if (produk) {
                        console.log('Produk ditemukan:', produk);
                        // Otomatis tambahkan ke keranjang jika produk ditemukan
                        addProdukToCart(produk);
                    } else {
                        console.log('Produk tidak ditemukan untuk barcode:', code);
                        // Jika tidak ditemukan, tampilkan konfirmasi manual
                        showNotification('Barcode terdeteksi: ' + code + '. Produk tidak ditemukan. Silakan cek apakah barcode sudah terdaftar di sistem.');
                    }
                    
                    lastCode = '';
                }, 500); // Delay 500ms untuk memastikan deteksi stabil
            });
        }

        // Fungsi untuk menghentikan scan kamera
        function stopCameraScan() {
            if (cameraActive) {
                try {
                    Quagga.stop();
                } catch(e) {
                    console.error('Error stopping Quagga:', e);
                }
                cameraActive = false;
            }
            
            // Hapus semua event listener untuk menghindari memory leak
            try {
                Quagga.offDetected();
            } catch(e) {
                // Ignore jika belum ada listener
            }
            
            document.getElementById('camera-preview').style.display = 'none';
            document.getElementById('btn-start-camera').style.display = 'inline-block';
            document.getElementById('btn-stop-camera').style.display = 'none';
            document.getElementById('scan-result').style.display = 'none';
            detectedBarcodeValue = null;
        }

        // Fungsi untuk konfirmasi barcode yang terdeteksi
        function confirmScannedBarcode() {
            if (detectedBarcodeValue) {
                const scannedCode = detectedBarcodeValue.toString().toLowerCase().trim();
                
                console.log('Konfirmasi scan barcode:', scannedCode);
                console.log('Daftar produk:', produkList.map(p => ({
                    id: p.id_produk, 
                    barcode: (p.barcode || p.id_produk || '').toString().toLowerCase().trim(), 
                    nama: p.namabrg
                })));
                
                // Cari produk berdasarkan barcode atau ID produk (case insensitive, trimmed)
                const produk = produkList.find(p => {
                    const pBarcode = (p.barcode || p.id_produk || '').toString().toLowerCase().trim();
                    const pId = (p.id_produk || '').toString().toLowerCase().trim();
                    
                    return pBarcode === scannedCode || pId === scannedCode;
                });

                if (produk) {
                    console.log('Produk ditemukan:', produk);
                    addProdukToCart(produk);
                } else {
                    // Jika tidak ditemukan, coba sebagai nama produk
                    const produkByName = produkList.find(p => 
                        p.namabrg.toLowerCase().trim() === scannedCode
                    );

                    if (produkByName) {
                        addProdukToCart(produkByName);
                    } else {
                        alert('Produk dengan barcode "' + detectedBarcodeValue + '" tidak ditemukan!\n\nPastikan:\n1. Barcode sudah terdaftar di sistem\n2. Format barcode sesuai dengan yang terdaftar\n3. Cek di Manajemen Produk apakah barcode sudah benar');
                    }
                }
            }
            
            stopCameraScan();
        }

        // Fungsi untuk membatalkan scan
        function cancelScannedBarcode() {
            detectedBarcodeValue = null;
            document.getElementById('scan-result').style.display = 'none';
        }

        // Fungsi untuk menambahkan produk ke keranjang
        function addProdukToCart(produk) {
            if (!produk) return;

            if (produk.stok <= 0) {
                alert('Stok produk habis!');
                return;
            }

            // Cek apakah produk sudah ada di cart
            const existingIndex = cart.findIndex(item => item.id_produk === produk.id_produk);
            
            if (existingIndex >= 0) {
                // Jika sudah ada, tambah jumlah
                if (cart[existingIndex].jumlah < produk.stok) {
                    cart[existingIndex].jumlah++;
                    cart[existingIndex].subtotal = cart[existingIndex].jumlah * cart[existingIndex].harga;
                    showNotification(`${produk.namabrg} ditambahkan! (Total: ${cart[existingIndex].jumlah})`);
                } else {
                    alert(`Stok tidak mencukupi! Stok tersedia: ${produk.stok}`);
                    return;
                }
            } else {
                // Jika belum ada, tambah ke cart
                cart.push({
                    id_produk: produk.id_produk,
                    nama_produk: produk.namabrg,
                    harga: produk.harga,
                    jumlah: 1,
                    subtotal: produk.harga,
                    stok: produk.stok
                });
                showNotification(`${produk.namabrg} berhasil ditambahkan ke keranjang!`);
            }

            updateCart();
            stopCameraScan();
            
            // Scroll ke keranjang
            document.getElementById('cart-items').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        // Fungsi untuk memuat daftar produk
        function loadProdukList() {
            const produkListDiv = document.getElementById('produk-list');
            if (produkList.length === 0) {
                produkListDiv.innerHTML = '<p style="text-align: center; color: #999; padding: 20px;">Tidak ada produk tersedia</p>';
                return;
            }

            produkListDiv.innerHTML = produkList.map(produk => `
                <div class="produk-list-item" style="display: flex; justify-content: space-between; align-items: center; padding: 10px; margin-bottom: 8px; border: 1px solid #eee; border-radius: 4px; background: white;">
                    <div style="flex: 1;">
                        <div style="font-weight: bold; color: #2c3e50;">${produk.namabrg}</div>
                        <div style="font-size: 12px; color: #666;">Barcode: ${produk.barcode || produk.id_produk} | ID: ${produk.id_produk} | Stok: ${produk.stok}</div>
                        <div style="font-size: 14px; color: #ff7f50; font-weight: bold; margin-top: 5px;">Rp. ${formatRupiah(produk.harga)}</div>
                    </div>
                    <button onclick="addProdukFromList('${produk.id_produk}')" style="background-color: #28a745; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-weight: bold; margin-left: 10px;">
                        + Tambah
                    </button>
                </div>
            `).join('');
        }

        // Fungsi untuk filter daftar produk
        function filterProdukList() {
            const searchQuery = document.getElementById('search-produk').value.toLowerCase();
            const produkListDiv = document.getElementById('produk-list');
            
            const filtered = produkList.filter(p => 
                (p.barcode && p.barcode.toLowerCase().includes(searchQuery)) ||
                p.id_produk.toLowerCase().includes(searchQuery) || 
                p.namabrg.toLowerCase().includes(searchQuery) ||
                p.kategori.toLowerCase().includes(searchQuery)
            );

            if (filtered.length === 0) {
                produkListDiv.innerHTML = '<p style="text-align: center; color: #999; padding: 20px;">Produk tidak ditemukan</p>';
                return;
            }

            produkListDiv.innerHTML = filtered.map(produk => `
                <div class="produk-list-item" style="display: flex; justify-content: space-between; align-items: center; padding: 10px; margin-bottom: 8px; border: 1px solid #eee; border-radius: 4px; background: white;">
                    <div style="flex: 1;">
                        <div style="font-weight: bold; color: #2c3e50;">${produk.namabrg}</div>
                        <div style="font-size: 12px; color: #666;">Barcode: ${produk.barcode || produk.id_produk} | ID: ${produk.id_produk} | Stok: ${produk.stok}</div>
                        <div style="font-size: 14px; color: #ff7f50; font-weight: bold; margin-top: 5px;">Rp. ${formatRupiah(produk.harga)}</div>
                    </div>
                    <button onclick="addProdukFromList('${produk.id_produk}')" style="background-color: #28a745; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-weight: bold; margin-left: 10px;">
                        + Tambah
                    </button>
                </div>
            `).join('');
        }

        // Fungsi untuk menambah produk dari daftar
        function addProdukFromList(idProduk) {
            const produk = produkList.find(p => p.id_produk === idProduk);
            if (!produk) return;

            if (produk.stok <= 0) {
                alert('Stok produk habis!');
                return;
            }

            // Cek apakah produk sudah ada di cart
            const existingIndex = cart.findIndex(item => item.id_produk === produk.id_produk);
            
            if (existingIndex >= 0) {
                // Jika sudah ada, tambah jumlah
                if (cart[existingIndex].jumlah < produk.stok) {
                    cart[existingIndex].jumlah++;
                    cart[existingIndex].subtotal = cart[existingIndex].jumlah * cart[existingIndex].harga;
                } else {
                    alert('Stok tidak mencukupi!');
                    return;
                }
            } else {
                // Jika belum ada, tambah ke cart
                cart.push({
                    id_produk: produk.id_produk,
                    nama_produk: produk.namabrg,
                    harga: produk.harga,
                    jumlah: 1,
                    subtotal: produk.harga,
                    stok: produk.stok
                });
            }

            updateCart();
            
            // Tampilkan notifikasi sukses
            showNotification('Produk berhasil ditambahkan!');
        }

        // Fungsi untuk menampilkan notifikasi
        function showNotification(message) {
            const notification = document.createElement('div');
            notification.style.cssText = 'position: fixed; top: 20px; right: 20px; background: #28a745; color: white; padding: 15px 20px; border-radius: 4px; box-shadow: 0 2px 10px rgba(0,0,0,0.2); z-index: 10000; font-weight: bold;';
            notification.textContent = message;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transition = 'opacity 0.3s';
                setTimeout(() => notification.remove(), 300);
            }, 2000);
        }

        // Event listener untuk input barcode
        document.getElementById('barcode-input').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                scanProduk();
            }
        });

        // Autocomplete untuk input produk
        document.getElementById('barcode-input').addEventListener('input', function() {
            const query = this.value.toLowerCase();
            const suggestionDiv = document.getElementById('produk-suggestion');
            
            if (query.length < 1) {
                suggestionDiv.style.display = 'none';
                return;
            }

            const filtered = produkList.filter(p => 
                (p.barcode && p.barcode.toLowerCase().includes(query)) ||
                p.id_produk.toLowerCase().includes(query) || 
                p.namabrg.toLowerCase().includes(query)
            ).slice(0, 5);

            if (filtered.length > 0) {
                suggestionDiv.innerHTML = filtered.map(p => 
                    `<div class="produk-suggestion-item" onclick="selectProduk('${p.id_produk}')">
                        ${p.namabrg} - Barcode: ${p.barcode || p.id_produk} - Rp. ${formatRupiah(p.harga)} (Stok: ${p.stok})
                    </div>`
                ).join('');
                suggestionDiv.style.display = 'block';
            } else {
                suggestionDiv.style.display = 'none';
            }
        });

        // Tutup suggestion saat klik di luar
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.scan-wrapper')) {
                document.getElementById('produk-suggestion').style.display = 'none';
            }
        });

        function selectProduk(idProduk) {
            document.getElementById('barcode-input').value = idProduk;
            document.getElementById('produk-suggestion').style.display = 'none';
            scanProduk();
        }

        function scanProduk() {
            const input = document.getElementById('barcode-input').value.trim();
            if (!input) {
                alert('Masukkan ID Produk atau Nama Produk');
                document.getElementById('barcode-input').focus();
                return;
            }

            // Cari produk berdasarkan ID atau nama (case insensitive)
            const produk = produkList.find(p => 
                p.id_produk.toLowerCase() === input.toLowerCase() || 
                p.namabrg.toLowerCase() === input.toLowerCase()
            );

            if (!produk) {
                alert('Produk tidak ditemukan! Silakan coba lagi.');
                document.getElementById('barcode-input').focus();
                document.getElementById('barcode-input').select();
                return;
            }

            if (produk.stok <= 0) {
                alert('Stok produk habis!');
                document.getElementById('barcode-input').focus();
                document.getElementById('barcode-input').select();
                return;
            }

            // Cek apakah produk sudah ada di cart
            const existingIndex = cart.findIndex(item => item.id_produk === produk.id_produk);
            
            if (existingIndex >= 0) {
                // Jika sudah ada, tambah jumlah
                if (cart[existingIndex].jumlah < produk.stok) {
                    cart[existingIndex].jumlah++;
                    cart[existingIndex].subtotal = cart[existingIndex].jumlah * cart[existingIndex].harga;
                    showNotification(`${produk.namabrg} ditambahkan! (Total: ${cart[existingIndex].jumlah})`);
                } else {
                    alert(`Stok tidak mencukupi! Stok tersedia: ${produk.stok}`);
                    document.getElementById('barcode-input').focus();
                    document.getElementById('barcode-input').select();
                    return;
                }
            } else {
                // Jika belum ada, tambah ke cart
                cart.push({
                    id_produk: produk.id_produk,
                    nama_produk: produk.namabrg,
                    harga: produk.harga,
                    jumlah: 1,
                    subtotal: produk.harga,
                    stok: produk.stok
                });
                showNotification(`${produk.namabrg} berhasil ditambahkan ke keranjang!`);
            }

            // Update keranjang dan reset input
            updateCart();
            document.getElementById('barcode-input').value = '';
            document.getElementById('barcode-input').focus();
            
            // Scroll ke keranjang untuk melihat produk yang baru ditambahkan
            document.getElementById('cart-items').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        function updateCart() {
            const cartList = document.getElementById('cart-list');
            const emptyCart = document.getElementById('empty-cart');
            const cartContent = document.getElementById('cart-content');
            const hiddenInputs = document.getElementById('hidden-inputs');

            if (cart.length === 0) {
                emptyCart.style.display = 'block';
                cartContent.style.display = 'none';
                document.getElementById('btn-checkout').disabled = true;
            } else {
                emptyCart.style.display = 'none';
                cartContent.style.display = 'block';
                document.getElementById('btn-checkout').disabled = false;

                cartList.innerHTML = cart.map((item, index) => `
                    <div class="cart-item">
                        <div>${item.nama_produk}</div>
                        <div>Rp. ${formatRupiah(item.harga)}</div>
                        <div>
                            <input type="number" value="${item.jumlah}" min="1" max="${item.stok}" 
                                   onchange="updateQuantity(${index}, this.value)">
                        </div>
                        <div>Rp. ${formatRupiah(item.subtotal)}</div>
                        <div>
                            <button type="button" class="btn-remove" onclick="removeItem(${index})">Hapus</button>
                        </div>
                    </div>
                `).join('');

                // Update hidden inputs untuk form
                hiddenInputs.innerHTML = cart.map((item, index) => `
                    <input type="hidden" name="id_produk[${index}]" value="${item.id_produk}">
                    <input type="hidden" name="jumlah[${index}]" value="${item.jumlah}">
                    <input type="hidden" name="harga[${index}]" value="${item.harga}">
                `).join('');
            }

            updateTotal();
        }

        function updateQuantity(index, newQuantity) {
            const qty = parseInt(newQuantity);
            if (qty < 1) {
                removeItem(index);
                return;
            }
            if (qty > cart[index].stok) {
                alert('Stok tidak mencukupi!');
                cart[index].jumlah = cart[index].stok;
                updateCart();
                return;
            }
            cart[index].jumlah = qty;
            cart[index].subtotal = cart[index].jumlah * cart[index].harga;
            updateCart();
        }

        function removeItem(index) {
            cart.splice(index, 1);
            updateCart();
        }

        function updateTotal() {
            const total = cart.reduce((sum, item) => sum + item.subtotal, 0);
            document.getElementById('total-amount').textContent = 'Rp. ' + formatRupiah(total);
            calculateChange();
        }

        function toggleCashInput() {
            const tunaiRadio = document.getElementById('tunai');
            const cashInput = document.getElementById('cash-input');
            
            if (tunaiRadio.checked) {
                cashInput.classList.add('show');
            } else {
                cashInput.classList.remove('show');
                document.getElementById('uang-diterima').value = '';
                document.getElementById('kembalian-display').classList.remove('show');
            }
        }

        function calculateChange() {
            const tunaiRadio = document.getElementById('tunai');
            const uangDiterima = parseFloat(document.getElementById('uang-diterima').value) || 0;
            const total = cart.reduce((sum, item) => sum + item.subtotal, 0);
            const kembalian = uangDiterima - total;

            if (tunaiRadio.checked && uangDiterima > 0) {
                if (kembalian >= 0) {
                    document.getElementById('kembalian-amount').textContent = 'Rp. ' + formatRupiah(kembalian);
                    document.getElementById('kembalian-display').classList.add('show');
                } else {
                    document.getElementById('kembalian-display').classList.remove('show');
                }
            }
        }

        function formatRupiah(angka) {
            return angka.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }

        function searchPage() {
            const input = document.getElementById('search-input').value.toLowerCase();
            const pages = {
                'manajemen produk': 'manajemen_produk.php',
                'manajemen pemasok': 'manajemen_pemasok.php',
                'manajemen transaksi': 'manajemen_transaksi.php',
                'kasir': 'kasir.php',
                'cek stok': 'cek_stok_cerdas.php',
                'cek stok cerdas': 'cek_stok_cerdas.php'
            };

            if (pages[input]) {
                window.location.href = pages[input];
            } else {
                alert('Silakan masukkan kata pencarian sesuai dengan nama halaman: Manajemen Produk, Manajemen Pemasok, Manajemen Transaksi, Kasir. Selain kata itu tidak dapat dicari.');
            }
        }

        // Validasi form sebelum submit
        document.getElementById('checkout-form').addEventListener('submit', function(e) {
            // Stop camera jika masih aktif
            if (cameraActive) {
                stopCameraScan();
            }

            if (cart.length === 0) {
                e.preventDefault();
                alert('Keranjang masih kosong!');
                return false;
            }

            const metodePembayaran = document.querySelector('input[name="metode_pembayaran"]:checked').value;
            const tunaiRadio = document.getElementById('tunai');
            
            if (tunaiRadio.checked) {
                const uangDiterima = parseFloat(document.getElementById('uang-diterima').value) || 0;
                const total = cart.reduce((sum, item) => sum + item.subtotal, 0);
                
                if (uangDiterima < total) {
                    e.preventDefault();
                    alert('Uang yang diterima kurang dari total belanja!');
                    return false;
                }
            }
        });

        // Stop camera saat halaman ditutup atau di-refresh
        window.addEventListener('beforeunload', function() {
            if (cameraActive) {
                stopCameraScan();
            }
        });
    </script>
    <script src="sidebar.js"></script>
</body>
</html>

