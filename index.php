<?php
session_start();
require 'config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beranda</title>
    <link rel="stylesheet" href="styles.css">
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
            <a href="kasir.php">Kasir</a>
            <a href="index.php">Beranda</a>
            <a href="logout.php">Logout</a>
        </div>
        <div class="content">
            <div class="welcome-section">
                <h2>Selamat datang di Sistem Kasir 3 PUTRA TOKO</h2>
                <p>Sistem yang digunakan untuk memproses transaksi pembelian di kasir 3 PUTRA TOKO. Prosesnya meliputi pemindaian barang, perhitungan total belanja, pemilihan metode pembayaran, dan penyelesaian transaksi dengan mencetak struk.</p>
            </div>

            <h2 class="features-title">Fitur Utama</h2>
            <div class="features-grid">
                <div class="feature-card">
                    <h3>Manajemen Produk</h3>
                    <p>Sistem pengelolaan data produk yang memungkinkan pengguna untuk mencatat, memperbarui, dan memantau informasi produk termasuk nama, harga, stok, dan kategori secara efisien.</p>
                </div>
                <div class="feature-card">
                    <h3>Manajemen Pemasok</h3>
                    <p>Sistem pengelolaan data pemasok yang memungkinkan pengguna untuk mencatat informasi pemasok, mengatur hubungan dengan pemasok, dan memantau riwayat pengadaan barang.</p>
                </div>
                <div class="feature-card">
                    <h3>Manajemen Transaksi</h3>
                    <p>Sistem pencatatan transaksi yang memungkinkan pengguna untuk mencatat penjualan, memantau status pembayaran, dan menghasilkan laporan penjualan secara periodik.</p>
                </div>
                <div class="feature-card">
                    <h3>Sistem Kasir</h3>
                    <p>Sistem kasir untuk memproses transaksi pembelian dengan fitur pemindaian barang, perhitungan total belanja otomatis, pemilihan metode pembayaran (tunai, kartu, e-wallet), dan cetak struk transaksi.</p>
                </div>
                <div class="feature-card" style="border-left: 4px solid #3498db;">
                    <h3>🤖 Cek Stok Cerdas (AI)</h3>
                    <p>Sistem Pakar berbasis AI untuk rekomendasi produk alternatif. Menggunakan Forward Chaining untuk menemukan produk sejenis ketika stok habis, dengan analisis kategori, ukuran, dan harga.</p>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div class="blog">
            <p>Manajemen Stok Barang</p>
            <p>By: @teguhthree_</p>
        </div>
    </footer>
    <script>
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
    </script>
    <script src="sidebar.js"></script>
</body>
</html>
