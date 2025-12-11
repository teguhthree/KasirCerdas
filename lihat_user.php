<?php
require 'config.php';

try {
    $collection = $database->pengguna;
    
    // Ambil semua user dari database
    $users = $collection->find([]);
    
    echo "<h2>Daftar User yang Terdaftar:</h2>";
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr><th>Username</th><th>Password</th><th>Role</th></tr>";
    
    foreach ($users as $user) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($user['username']) . "</td>";
        echo "<td>" . htmlspecialchars($user['password']) . "</td>";
        echo "<td>" . htmlspecialchars($user['role'] ?? 'N/A') . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<br><br>";
    echo "<h3>Jika tidak ada user, silakan buat user baru dengan menjalankan script di bawah ini:</h3>";
    echo "<a href='buat_user.php'>Buat User Baru</a>";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>




