<?php
require 'vendor/autoload.php';

try {
    // Koneksi ke MongoDB
    $client = new MongoDB\Client("mongodb://localhost:27017");
    $database = $client->kasir_db;
    
    // Test koneksi
    $client->listDatabases();
} catch (Exception $e) {
    die("Error koneksi database: " . $e->getMessage());
}
?>
