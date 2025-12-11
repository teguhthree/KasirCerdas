<?php
session_start(); // Pastikan session dimulai

if (!isset($_SESSION['username'])) { // Periksa apakah username ada di session
    header('Location: login.php'); // Arahkan ke halaman login jika belum login
    exit();
}

$query = isset($_GET['query']) ? htmlspecialchars($_GET['query']) : '';

// Redirect berdasarkan kata kunci pencarian
switch (strtolower($query)) {
    case 'manajemen stok':
        header('Location: manajemen_stok.php');
        break;
    case 'manajemen pemasok':
        header('Location: manajemen_pemasok.php');
        break;
    case 'manajemen pembeli':
        header('Location: manajemen_pembeli.php');
        break;
    case 'manajemen penjualan':
        header('Location: manajemen_penjualan.php');
        break;
    default:
        echo "Halaman tidak ditemukan untuk pencarian: " . $query;
        break;
}
exit();
?> 