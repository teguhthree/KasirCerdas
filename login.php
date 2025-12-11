<?php
session_start();
require 'config.php';

// Tambahkan error reporting untuk debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        $collection = $database->pengguna;

        $username = $_POST['username'];
        $password = $_POST['password'];
        
        $user = $collection->findOne(['username' => $username]);
        
        if ($user) {
            if ($password === $user['password']) {
                $_SESSION['username'] = $user['username'];
                $_SESSION['logged_in'] = true;
                $_SESSION['role'] = $user['role'];
                header('Location: index.php');
                exit();
            } else {
                $error = "Password salah!";
            }
        } else {
            $error = "Username tidak ditemukan!";
        }
    } catch (Exception $e) {
        $error = "Terjadi kesalahan: " . $e->getMessage();
        error_log("Login error: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login 3 PUTRA TOKO</title>
    <style>
        /* Mengatur gaya untuk seluruh body */
        body {
            font-family: 'Poppins', sans-serif; /* Font modern */
            background: #fff; /* Gradien warna biru ungu */
            display: flex; /* Mengatur body sebagai flex container */
            justify-content: center; /* Menempatkan konten di tengah horizontal */
            align-items: center; /* Menempatkan konten di tengah vertikal */
            height: 100vh; /* Tinggi layar penuh */
            margin: 0; /* Menghilangkan margin default */
            color: #fff; /* Warna teks putih */
        }

        /* Mengatur gaya untuk container login */
        .login-container {
            background-color: #2c3e50; /* Warna putih dengan transparansi */
            padding: 30px; /* Jarak dalam container */
            border-radius: 10px; /* Membuat sudut melengkung */
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3); /* Efek bayangan */
            text-align: center; /* Pusatkan teks */
            width: 300px; /* Lebar container */
            backdrop-filter: blur(10px); /* Efek blur di latar belakang */
            animation: slideDown 0.6s ease-in-out; /* Animasi saat halaman dimuat */
        }

        @keyframes slideDown {
            from { transform: translateY(-30px); opacity: 0; } /* Awal animasi: geser ke atas */
            to { transform: translateY(0); opacity: 1; } /* Akhir animasi */
        }

        /* Gaya untuk logo */
        .login-container img.logo {
            width: 100px; /* Lebar logo */
            height: 100px; /* Tinggi logo */
            margin-bottom: 15px; /* Jarak antara logo dan elemen lainnya */
            animation: bounce 1.5s infinite; /* Animasi memantul */
        }

        @keyframes bounce {
            0%, 100% { transform: translateY(0); } /* Titik awal dan akhir */
            50% { transform: translateY(-10px); } /* Titik tengah: naik ke atas */
        }

        /* Gaya teks judul */
        .login-container h2 {
            margin: 0 0 20px; /* Jarak bawah judul */
            font-size: 24px; /* Ukuran font */
            font-weight: bold; /* Teks tebal */
        }

        /* Gaya untuk input field */
        .login-container form input {
            display: block;
            margin: 0 auto 15px;
            padding: 10px;
            border: none;
            border-radius: 5px;
            font-size: 14px;
            width: 90%;
            background: rgba(255, 255, 255, 0.8);
            color: #333;
            box-sizing: border-box;
        }

        /* Gaya tombol submit */
        .login-container input[type="submit"] {
            width: 90%; /* Menyamakan lebar dengan input lainnya */
            background: #ff7f50; /* Warna tombol */
            color: #fff; /* Warna teks tombol */
            cursor: pointer; /* Gaya pointer saat di-hover */
            transition: background 0.3s ease; /* Transisi halus untuk hover */
            font-size: 16px; /* Ukuran font tombol */
            padding: 10px; /* Padding yang sama dengan input lainnya */
            box-sizing: border-box; /* Memastikan ukuran total termasuk padding */
        }

        /* Hover efek tombol */
        .login-container input[type="submit"]:hover {
            background: #ff4500; /* Warna tombol saat di-hover */
        }

        /* Gaya pesan error */
        .error-message {
            font-size: 14px; /* Ukuran font pesan */
            color: #ff6961; /* Warna merah untuk error */
            margin-bottom: 10px; /* Jarak bawah */
        }

        /* Gaya untuk container password */
        .password-container {
            position: relative;
            width: 90%;
            margin: 0 auto 15px;
            display: block;
        }

        .password-container input[type="password"],
        .password-container input[type="text"] {
            width: 100%;
            padding: 10px;
            padding-right: 35px;
            border: none;
            border-radius: 5px;
            font-size: 14px;
            color: #333;
            background: rgba(255, 255, 255, 0.8);
            margin: 0;
            box-sizing: border-box;
        }

        /* Gaya untuk tombol toggle password */
        .toggle-password {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            background: none;
            border: none;
            padding: 0;
            display: flex;
            align-items: center;
            z-index: 1;
        }

        .toggle-password:focus {
            outline: none;
        }

        /* Gaya untuk ikon show/hide password */
        .icon-password {
            width: 20px;
            height: 20px;
            object-fit: contain;
            opacity: 0.7;
        }

        .icon-password:hover {
            opacity: 1;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <img src="product-design.png" alt="Logo 3 PUTRA TOKO" class="logo">

        <h2>3 PUTRA TOKO</h2>
        <?php if (isset($error)) echo "<p class='error-message'>$error</p>"; ?>
        <form method="POST">
            <input type="text" name="username" placeholder="Username" required>
            <div class="password-container">
                <input type="password" name="password" id="password" placeholder="Password" required>
                <button type="button" class="toggle-password" onclick="togglePassword()">
                    <img src="show.png" alt="Toggle Password" id="toggleIcon" class="icon-password">
                </button>
            </div>
            <input type="submit" value="Login">
        </form>
    </div>

    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.src = 'hide.png';
            } else {
                passwordInput.type = 'password';
                toggleIcon.src = 'show.png';
            }
        }
    </script>
</body>
</html>
