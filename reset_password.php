<?php
require 'config.php';

// UPDATE - Reset password user
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset'])) {
    try {
        $collection = $database->pengguna;
        
        $username = $_POST['username'];
        $newPassword = $_POST['new_password'];
        
        // Cek apakah username ada
        $user = $collection->findOne(['username' => $username]);
        
        if ($user) {
            // Update password
            $collection->updateOne(
                ['username' => $username],
                ['$set' => ['password' => $newPassword]]
            );
            
            $success = "Password berhasil direset! Username: $username, Password baru: $newPassword";
        } else {
            $error = "Username tidak ditemukan!";
        }
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 500px;
            margin: 50px auto;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h2 {
            color: #333;
            margin-bottom: 20px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            color: #555;
            font-weight: bold;
        }
        input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 14px;
        }
        button {
            background-color: #ff9800;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
        }
        button:hover {
            background-color: #e68900;
        }
        .error {
            color: red;
            margin-bottom: 15px;
            padding: 10px;
            background-color: #ffebee;
            border-radius: 4px;
        }
        .success {
            color: green;
            margin-bottom: 15px;
            padding: 10px;
            background-color: #e8f5e9;
            border-radius: 4px;
        }
        .back-link {
            display: block;
            margin-top: 20px;
            text-align: center;
            color: #007bff;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Reset Password</h2>
        
        <?php if (isset($error)): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if (isset($success)): ?>
            <div class="success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <input type="hidden" name="reset" value="1">
            
            <div class="form-group">
                <label for="username">Username:</label>
                <input type="text" id="username" name="username" required>
            </div>
            
            <div class="form-group">
                <label for="new_password">Password Baru:</label>
                <input type="text" id="new_password" name="new_password" required>
            </div>
            
            <button type="submit">Reset Password</button>
        </form>
        
        <a href="lihat_user.php" class="back-link">← Lihat Daftar User</a>
        <a href="login.php" class="back-link">← Kembali ke Login</a>
    </div>
</body>
</html>




