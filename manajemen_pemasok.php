<?php
session_start();
require 'config.php'; // Memuat konfigurasi koneksi

if (!isset($_SESSION['username'])) {
    header('Location: login.php'); // Arahkan ke halaman login jika belum login
    exit();
}

$collection = $database->selectCollection('pemasok'); // Ganti dengan nama koleksi pemasok

// CRUD Operations untuk Pemasok
// CREATE - Menambahkan pemasok baru ke koleksi pemasok
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_supplier'])) {
    $nama = $_POST['nama'];
    $alamat = $_POST['alamat'];
    $telepon = $_POST['telepon'];
    $deskripsi = $_POST['deskripsi'];

    $collection->insertOne([
        'nama' => $nama,
        'alamat' => $alamat,
        'telepon' => $telepon,
        'deskripsi' => $deskripsi
    ]);
}

// DELETE - Menghapus data pemasok
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'delete') {
    $collection = $database->selectCollection('pemasok');
    
    $id = new MongoDB\BSON\ObjectId($_POST['id']);
    $collection->deleteOne(['_id' => $id]);
    
    // Redirect setelah hapus untuk refresh halaman
    header('Location: manajemen_pemasok.php');
    exit();
}

// UPDATE - Memperbarui data pemasok
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
    $id = new MongoDB\BSON\ObjectId($_POST['id']);
    
    $collection->updateOne(
        ['_id' => $id],
        ['$set' => [
            'nama' => $_POST['nama'],
            'alamat' => $_POST['alamat'],
            'telepon' => $_POST['telepon'],
            'deskripsi' => $_POST['deskripsi']
        ]]
    );
    
    // Redirect setelah update untuk refresh halaman
    header('Location: manajemen_pemasok.php');
    exit();
}

// READ - Mengambil data pemasok
$suppliers = $database->selectCollection('pemasok')->find()->toArray();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pemasok</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>3 PUTRA TOKO</h1>
        <div class="search-container">
            <input type="text" id="search-input" placeholder="Cari barang, pemasok, atau pembeli...">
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
            <h2>Daftar Pemasok</h2>
            <p>Berikut adalah daftar pemasok yang terdaftar di 3 PUTRA TOKO.</p>
            <button class="add-button" onclick="openAddSupplierModal()">+ Tambah Pemasok</button>
            <table>
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Alamat</th>
                        <th>Telepon</th>
                        <th>Deskripsi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($suppliers as $supplier): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($supplier['nama']); ?></td>
                            <td><?php echo htmlspecialchars($supplier['alamat']); ?></td>
                            <td><?php echo htmlspecialchars($supplier['telepon']); ?></td>
                            <td><?php echo htmlspecialchars($supplier['deskripsi'] ?? '-'); ?></td>
                            <td>
                                <div class="action-icons" style="display: flex; justify-content: center; align-items: center;">
                                    <button class="icon-button" onclick="openEditModal('<?php echo $supplier['_id']; ?>', '<?php echo htmlspecialchars(addslashes($supplier['nama'])); ?>', '<?php echo htmlspecialchars(addslashes($supplier['alamat'])); ?>', '<?php echo htmlspecialchars(addslashes($supplier['telepon'])); ?>', '<?php echo htmlspecialchars(addslashes($supplier['deskripsi'] ?? '')); ?>')">
                                        <img src="pensil.png" alt="Edit" class="edit-icon">
                                    </button>
                                    <form method="POST" action="" style="display:inline;">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo $supplier['_id']; ?>">
                                        <button type="submit" class="icon-button" onclick="return confirm('Apakah Anda yakin ingin menghapus pemasok ini?');">
                                            <img src="hapus.png" alt="Hapus" class="delete-icon">
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Modal Tambah Pemasok -->
            <div id="addSupplierModal" class="modal">
                <div class="modal-content">
                    <span class="close" onclick="closeAddModal()">&times;</span>
                    <h2>Tambah Pemasok Baru</h2>
                    <form method="POST" action="">
                        <input type="hidden" name="add_supplier" value="1">
                        <div class="form-group">
                            <label for="nama">Nama:</label>
                            <input type="text" id="nama" name="nama" required>
                        </div>
                        <div class="form-group">
                            <label for="alamat">Alamat:</label>
                            <textarea id="alamat" name="alamat" required></textarea>
                        </div>
                        <div class="form-group">
                            <label for="telepon">Telepon:</label>
                            <input type="text" id="telepon" name="telepon" required>
                        </div>
                        <div class="form-group">
                            <label for="deskripsi">Deskripsi/Keterangan:</label>
                            <textarea id="deskripsi" name="deskripsi" placeholder="Contoh: Memasok beras, minyak goreng, gula" rows="3"></textarea>
                            <small style="color: #666; font-size: 12px;">Opsional - Keterangan produk yang dipasok atau informasi lainnya</small>
                        </div>
                        <button type="submit">Simpan</button>
                    </form>
                </div>
            </div>

            <!-- Modal Edit Pemasok -->
            <div id="editSupplierModal" class="modal">
                <div class="modal-content">
                    <span class="close" onclick="closeEditModal()">&times;</span>
                    <h2>Edit Pemasok</h2>
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" id="editSupplierId">
                        <div class="form-group">
                            <label for="edit_nama">Nama:</label>
                            <input type="text" id="edit_nama" name="nama" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_alamat">Alamat:</label>
                            <textarea id="edit_alamat" name="alamat" required></textarea>
                        </div>
                        <div class="form-group">
                            <label for="edit_telepon">Telepon:</label>
                            <input type="text" id="edit_telepon" name="telepon" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_deskripsi">Deskripsi/Keterangan:</label>
                            <textarea id="edit_deskripsi" name="deskripsi" placeholder="Contoh: Memasok beras, minyak goreng, gula" rows="3"></textarea>
                            <small style="color: #666; font-size: 12px;">Opsional - Keterangan produk yang dipasok atau informasi lainnya</small>
                        </div>
                        <button type="submit">Simpan Perubahan</button>
                    </form>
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

        function openAddSupplierModal() {
            document.getElementById('addSupplierModal').style.display = 'block';
        }

        function closeAddModal() {
            document.getElementById('addSupplierModal').style.display = 'none';
        }

        function openEditModal(id, nama, alamat, telepon, deskripsi) {
            document.getElementById('editSupplierId').value = id;
            document.getElementById('edit_nama').value = nama;
            document.getElementById('edit_alamat').value = alamat;
            document.getElementById('edit_telepon').value = telepon;
            document.getElementById('edit_deskripsi').value = deskripsi || '';
            document.getElementById('editSupplierModal').style.display = 'block';
        }

        function closeEditModal() {
            document.getElementById('editSupplierModal').style.display = 'none';
        }

        // Menutup modal ketika mengklik di luar modal
        window.onclick = function(event) {
            var addModal = document.getElementById('addSupplierModal');
            var editModal = document.getElementById('editSupplierModal');
            if (event.target == addModal) {
                addModal.style.display = 'none';
            }
            if (event.target == editModal) {
                editModal.style.display = 'none';
            }
        }
    </script>
    <script src="sidebar.js"></script>
</body>
</html>
