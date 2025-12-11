<?php
session_start();
require 'config.php';

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

$collection = $database->selectCollection('transaksi');

// CREATE - Menambahkan transaksi baru
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_transaction'])) {
    // Generate ID transaksi baru
    $lastTransaction = $collection->findOne([], ['sort' => ['id_transaksi' => -1]]);
    $newId = 'TRX001';
    if ($lastTransaction) {
        $lastId = (int)substr($lastTransaction['id_transaksi'], 3);
        $newId = 'TRX' . str_pad($lastId + 1, 3, '0', STR_PAD_LEFT);
    }

    // Mengambil data barang dari form
    $barang = [];
    $produkCollection = $database->selectCollection('produk');
    
    // Validasi stok sebelum melakukan transaksi
    $stokMencukupi = true;
    $pesanError = '';
    
    for ($i = 0; $i < count($_POST['id_produk']); $i++) {
        $produk = $produkCollection->findOne(['id_produk' => $_POST['id_produk'][$i]]);
        if ($produk['stok'] < $_POST['jumlah'][$i]) {
            $stokMencukupi = false;
            $pesanError .= "Stok {$produk['namabrg']} tidak mencukupi. Stok tersedia: {$produk['stok']}\n";
        }
    }

    if (!$stokMencukupi) {
        echo "<script>alert('$pesanError'); window.history.back();</script>";
        exit();
    }

    // Jika stok mencukupi, lanjutkan dengan transaksi
    for ($i = 0; $i < count($_POST['id_produk']); $i++) {
        $barang[] = [
            'id_produk' => $_POST['id_produk'][$i],
            'jumlah' => (int)$_POST['jumlah'][$i],
            'harga' => (int)$_POST['harga'][$i]
        ];
        
        // Update stok produk
        $produkCollection->updateOne(
            ['id_produk' => $_POST['id_produk'][$i]],
            ['$inc' => ['stok' => -$_POST['jumlah'][$i]]]
        );
    }

    // Simpan transaksi
    $collection->insertOne([
        'id_transaksi' => $newId,
        'tanggal' => new MongoDB\BSON\UTCDateTime(strtotime($_POST['tanggal']) * 1000),
        'id_pelanggan' => 'UMUM',
        'total_harga' => (int)$_POST['total_harga'],
        'barang' => $barang
    ]);

    header('Location: manajemen_transaksi.php');
    exit();
}

// DELETE - Menghapus transaksi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'delete') {
    $collection->deleteOne(['_id' => new MongoDB\BSON\ObjectId($_POST['id'])]);
    header('Location: manajemen_transaksi.php');
    exit();
}

// UPDATE - Memperbarui transaksi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
    $id = new MongoDB\BSON\ObjectId($_POST['id']);
    
    // Mengambil data barang dari form
    $barang = [];
    $produkCollection = $database->selectCollection('produk');
    
    // Validasi stok sebelum melakukan update
    $stokMencukupi = true;
    $pesanError = '';
    
    for ($i = 0; $i < count($_POST['edit_id_produk']); $i++) {
        $produk = $produkCollection->findOne(['id_produk' => $_POST['edit_id_produk'][$i]]);
        if ($produk['stok'] < $_POST['edit_jumlah'][$i]) {
            $stokMencukupi = false;
            $pesanError .= "Stok {$produk['namabrg']} tidak mencukupi. Stok tersedia: {$produk['stok']}\n";
        }
    }

    if (!$stokMencukupi) {
        echo "<script>alert('$pesanError'); window.history.back();</script>";
        exit();
    }

    // Jika stok mencukupi, lanjutkan dengan update
    for ($i = 0; $i < count($_POST['edit_id_produk']); $i++) {
        $barang[] = [
            'id_produk' => $_POST['edit_id_produk'][$i],
            'jumlah' => (int)$_POST['edit_jumlah'][$i],
            'harga' => (int)$_POST['edit_harga'][$i]
        ];
    }

    // Update transaksi
    $collection->updateOne(
        ['_id' => $id],
        ['$set' => [
            'tanggal' => new MongoDB\BSON\UTCDateTime(strtotime($_POST['tanggal']) * 1000),
            'id_pelanggan' => 'UMUM',
            'total_harga' => (int)$_POST['edit_total_harga'],
            'barang' => $barang
        ]]
    );

    header('Location: manajemen_transaksi.php');
    exit();
}

$transactions = $collection->aggregate([
    [
        '$sort' => ['tanggal' => -1]
    ]
])->toArray();

// Mengambil daftar produk untuk dropdown
$produkCollection = $database->selectCollection('produk');
$produkList = $produkCollection->find()->toArray();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Transaksi</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        .modal {
            display: none;
            position: fixed;
            z-index: 1;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.4);
        }

        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 20px;
            border: 1px solid #888;
            width: 80%;
            max-width: 700px;
            max-height: 80vh;
            overflow-y: auto;
            border-radius: 8px;
        }

        .barang-container {
            max-height: 300px;
            overflow-y: auto;
            margin: 10px 0;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }

        .barang-item {
            display: grid;
            grid-template-columns: 3fr 1fr 1fr auto;
            gap: 10px;
            align-items: center;
            padding: 10px;
            border-bottom: 1px solid #eee;
        }

        .barang-item:last-child {
            border-bottom: none;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }

        .modal-footer {
            margin-top: 20px;
            text-align: right;
            padding-top: 15px;
            border-top: 1px solid #ddd;
        }

        .btn {
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
            margin-left: 10px;
        }

        .btn-primary {
            background-color: #4CAF50;
            color: white;
            border: none;
        }

        .btn-danger {
            background-color: #f44336;
            color: white;
            border: none;
        }

        .close {
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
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
            <a href="kasir.php">Kasir</a>
            <a href="index.php">Beranda</a>
            <a href="logout.php">Logout</a>
        </div>

        <div class="content">
            <h2>Daftar Transaksi</h2>
            <p>Berikut adalah daftar transaksi di 3 PUTRA TOKO.</p>
            
            <div style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; align-items: flex-end;">
                <button class="add-button" onclick="openAddModal()">+ Tambah Transaksi</button>
                
                <!-- Filter Section -->
                <div style="flex: 1; display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
                    <div style="min-width: 150px;">
                        <label for="filterBulan" style="display: block; margin-bottom: 5px; font-size: 14px;">Bulan:</label>
                        <select id="filterBulan" style="padding: 8px; border-radius: 4px; border: 1px solid #ddd; width: 100%;">
                            <?php
                            $namaBulan = [
                                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
                            ];
                            $currentMonth = date('n');
                            foreach ($namaBulan as $num => $nama) {
                                $selected = ($num == $currentMonth) ? 'selected' : '';
                                echo "<option value='$num' $selected>$nama</option>";
                            }
                            ?>
                        </select>
                    </div>
                    
                    <div style="min-width: 120px;">
                        <label for="filterTahun" style="display: block; margin-bottom: 5px; font-size: 14px;">Tahun:</label>
                        <select id="filterTahun" style="padding: 8px; border-radius: 4px; border: 1px solid #ddd; width: 100%;">
                            <?php
                            $currentYear = date('Y');
                            for ($year = $currentYear; $year >= $currentYear - 5; $year--) {
                                echo "<option value='$year'>$year</option>";
                            }
                            ?>
                        </select>
                    </div>
                    
                    <div style="min-width: 180px;">
                        <label for="filterKategori" style="display: block; margin-bottom: 5px; font-size: 14px;">Kategori (Opsional):</label>
                        <select id="filterKategori" style="padding: 8px; border-radius: 4px; border: 1px solid #ddd; width: 100%;">
                            <option value="">Semua Kategori</option>
                            <?php
                            // Get unique categories from products
                            $categories = [];
                            foreach ($produkList as $produk) {
                                if (!in_array($produk['kategori'], $categories)) {
                                    $categories[] = $produk['kategori'];
                                }
                            }
                            sort($categories);
                            foreach ($categories as $cat) {
                                echo "<option value='" . htmlspecialchars($cat) . "'>" . htmlspecialchars($cat) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                    
                    <button onclick="downloadExcel()" class="add-button" style="background-color: #17a2b8; margin-bottom: 0;">
                        📥 Unduh Laporan Excel
                    </button>
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>ID Transaksi</th>
                        <th>Tanggal</th>
                        <th>Detail Barang</th>
                        <th>Total Harga</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $transaction): ?>
                    <tr data-id="<?php echo $transaction['_id']; ?>">
                        <td class="center"><?php echo htmlspecialchars($transaction['id_transaksi']); ?></td>
                        <td class="center"><?php echo date('d-m-Y', $transaction['tanggal']->toDateTime()->getTimestamp()); ?></td>
                        <td class="barang-detail">
                            <ul style="list-style: none; padding: 0;">
                            <?php foreach ($transaction['barang'] as $item): 
                                $produk = $produkCollection->findOne(['id_produk' => $item['id_produk']]);
                                if ($produk):
                            ?>
                                <li>
                                    <?php echo htmlspecialchars($produk['namabrg']); ?> 
                                    (<?php echo $item['jumlah']; ?> x Rp. <?php echo number_format($item['harga'], 0, ',', '.'); ?>)
                                </li>
                            <?php endif; endforeach; ?>
                            </ul>
                        </td>
                        <td>Rp. <?php echo number_format($transaction['total_harga'], 0, ',', '.'); ?></td>
                        <td>
                            <div class="action-icons">
                                <button type="button" class="icon-button" onclick="openEditModal(
                                    '<?php echo $transaction['_id']; ?>', 
                                    '<?php echo date('Y-m-d', $transaction['tanggal']->toDateTime()->getTimestamp()); ?>',
                                    <?php echo htmlspecialchars(json_encode($transaction['barang'])); ?>
                                )">
                                    <img src="pensil.png" alt="Edit" class="edit-icon">
                                </button>
                                <form method="POST" action="" style="display:inline;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $transaction['_id']; ?>">
                                    <button type="submit" class="icon-button" onclick="return confirm('Apakah Anda yakin ingin menghapus transaksi ini?');">
                                        <img src="hapus.png" alt="Hapus" class="delete-icon">
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Modal Tambah Transaksi -->
            <div id="addTransactionModal" class="modal">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title">Tambah Transaksi Baru</h2>
                        <span class="close" onclick="closeAddModal()">&times;</span>
                    </div>
                    
                    <div class="modal-body">
                        <form method="POST" action="" id="transactionForm">
                            <input type="hidden" name="add_transaction" value="1">
                            
                            <div class="form-group">
                                <label for="tanggal">Tanggal:</label>
                                <input type="date" id="tanggal" name="tanggal" class="form-control" 
                                       required value="<?php echo date('Y-m-d'); ?>">
                            </div>
                            
                            <div id="barangContainer">
                                <!-- Daftar barang akan ditambahkan di sini -->
                            </div>
                            
                            <button type="button" class="btn btn-success" onclick="tambahBarang()">
                                + Tambah Barang
                            </button>
                            
                            <div class="total-section">
                                <div class="form-group">
                                    <label for="total_harga">Total Harga:</label>
                                    <input type="number" id="total_harga" name="total_harga" 
                                           required readonly class="form-control">
                                </div>
                            </div>
                            
                            <div class="modal-footer">
                                <button type="button" class="btn btn-danger" onclick="closeAddModal()">Batal</button>
                                <button type="submit" class="btn btn-primary">Simpan Transaksi</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Modal Edit Transaksi -->
            <div id="editTransactionModal" class="modal">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2>Edit Transaksi</h2>
                        <span class="close" onclick="closeEditModal()">&times;</span>
                    </div>
                    <form method="POST" action="" id="editTransactionForm">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" id="editTransactionId">
                        
                        <div class="form-group">
                            <label for="edit_tanggal">Tanggal:</label>
                            <input type="date" id="edit_tanggal" name="tanggal" required>
                        </div>
                        
                        <div class="barang-container" id="editBarangContainer">
                            <!-- Barang akan ditambahkan secara dinamis -->
                        </div>
                        
                        <button type="button" class="btn btn-success" onclick="tambahBarangEdit()">
                            + Tambah Barang
                        </button>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="edit_total_harga">Total Harga:</label>
                                <input type="number" id="edit_total_harga" name="edit_total_harga" required readonly>
                            </div>
                        </div>
                        
                        <div class="modal-footer">
                            <button type="button" class="btn btn-danger" onclick="closeEditModal()">Batal</button>
                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div class="blog">
            <p>Manajemen Transaksi</p>
            <p>By: @teguhthree_</p>
        </div>
    </footer>

    <script>
        let barangCount = 1;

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

        function openAddModal() {
            document.getElementById('addTransactionModal').style.display = 'block';
        }

        function closeAddModal() {
            document.getElementById('addTransactionModal').style.display = 'none';
            // Reset form
            document.getElementById('transactionForm').reset();
            // Reset barang container
            const container = document.getElementById('barangContainer');
            container.innerHTML = '';
            tambahBarang(); // Tambah satu barang kosong
            barangCount = 1;
        }

        function tambahBarang() {
            barangCount++;
            const container = document.getElementById('barangContainer');
            const div = document.createElement('div');
            div.className = 'barang-item';
            div.innerHTML = `
                <h3>Barang ${barangCount}</h3>
                <div class="form-group">
                    <label>Produk:</label>
                    <select name="id_produk[]" required onchange="updateHarga(this)">
                        <option value="">Pilih Produk</option>
                        <?php foreach ($produkList as $produk): ?>
                            <option value="<?php echo $produk['id_produk']; ?>" 
                                    data-harga="<?php echo $produk['harga']; ?>">
                                <?php echo htmlspecialchars($produk['namabrg']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Jumlah:</label>
                    <input type="number" name="jumlah[]" required min="1" onchange="updateSubtotal(this)">
                </div>
                <div class="form-group">
                    <label>Harga Satuan:</label>
                    <input type="number" name="harga[]" required readonly>
                </div>
                <button type="button" onclick="hapusBarang(this)">Hapus</button>
            `;
            container.appendChild(div);
        }

        function hapusBarang(button) {
            button.parentElement.remove();
            updateTotal();
        }

        function updateHarga(select) {
            const harga = select.options[select.selectedIndex].dataset.harga;
            const container = select.closest('.barang-item');
            container.querySelector('input[name="harga[]"]').value = harga;
            updateSubtotal(select);
        }

        function updateSubtotal(element) {
            const container = element.closest('.barang-item');
            const jumlah = container.querySelector('input[name="jumlah[]"]').value;
            const harga = container.querySelector('input[name="harga[]"]').value;
            updateTotal();
        }

        function updateTotal() {
            let total = 0;
            const items = document.getElementsByClassName('barang-item');
            for (let item of items) {
                const jumlah = item.querySelector('input[name="jumlah[]"]').value;
                const harga = item.querySelector('input[name="harga[]"]').value;
                if (jumlah && harga) {
                    total += jumlah * harga;
                }
            }
            document.getElementById('total_harga').value = total;
        }

        window.onclick = function(event) {
            const modal = document.getElementById('addTransactionModal');
            if (event.target == modal) {
                closeAddModal();
            }
        }

        // Inisialisasi form dengan satu barang
        document.addEventListener('DOMContentLoaded', function() {
            tambahBarang();
            barangCount = 1;
        });

        function openEditModal(id, tanggal, barangList) {
            try {
                console.log("Opening edit modal with:", { id, tanggal, barangList });
                
                document.getElementById('editTransactionId').value = id;
                document.getElementById('edit_tanggal').value = tanggal;
                
                const container = document.getElementById('editBarangContainer');
                container.innerHTML = ''; // Bersihkan container
                
                // Pastikan barangList adalah array
                if (Array.isArray(barangList)) {
                    barangList.forEach(item => {
                        const produk = getProdukById(item.id_produk);
                        if (produk) {
                            tambahBarangEdit({
                                id_produk: item.id_produk,
                                nama: produk.namabrg,
                                jumlah: item.jumlah,
                                harga: item.harga
                            });
                        }
                    });
                }
                
                updateTotalEdit();
                document.getElementById('editTransactionModal').style.display = 'block';
            } catch (error) {
                console.error("Error in openEditModal:", error);
                alert("Terjadi kesalahan saat membuka modal edit");
            }
        }

        function getProdukById(id_produk) {
            const produkList = <?php echo json_encode($produkList); ?>;
            return produkList.find(p => p.id_produk === id_produk);
        }

        function tambahBarangEdit(item = null) {
            const container = document.getElementById('editBarangContainer');
            const div = document.createElement('div');
            div.className = 'barang-item';
            
            div.innerHTML = `
                <select name="edit_id_produk[]" required onchange="updateHargaEdit(this)">
                    <option value="">Pilih Produk</option>
                    <?php foreach ($produkList as $produk): ?>
                        <option value="<?php echo $produk['id_produk']; ?>" 
                                data-harga="<?php echo $produk['harga']; ?>">
                            <?php echo htmlspecialchars($produk['namabrg']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="number" name="edit_jumlah[]" required min="1" 
                       value="${item ? item.jumlah : ''}" onchange="updateSubtotalEdit(this)"
                       placeholder="Jumlah">
                <input type="number" name="edit_harga[]" required readonly 
                       value="${item ? item.harga : ''}" placeholder="Harga">
                <button type="button" class="btn btn-danger" onclick="hapusBarangEdit(this)">×</button>
            `;
            
            container.appendChild(div);
            
            if (item && item.id_produk) {
                const select = div.querySelector('select');
                select.value = item.id_produk;
                updateHargaEdit(select);
            }
        }

        function updateTotalEdit() {
            let total = 0;
            const items = document.getElementById('editBarangContainer').getElementsByClassName('barang-item');
            for (let item of items) {
                const jumlah = item.querySelector('input[name="edit_jumlah[]"]').value;
                const harga = item.querySelector('input[name="edit_harga[]"]').value;
                if (jumlah && harga) {
                    total += jumlah * harga;
                }
            }
            document.getElementById('edit_total_harga').value = total;
        }

        function updateHargaEdit(select) {
            const harga = select.options[select.selectedIndex].dataset.harga;
            const container = select.closest('.barang-item');
            container.querySelector('input[name="edit_harga[]"]').value = harga;
            updateTotalEdit();
        }

        function updateSubtotalEdit(element) {
            updateTotalEdit();
        }

        function closeEditModal() {
            document.getElementById('editTransactionModal').style.display = 'none';
        }

        function hapusBarangEdit(button) {
            button.parentElement.remove();
            updateTotalEdit();
        }

        function downloadExcel() {
            const bulan = document.getElementById('filterBulan').value;
            const tahun = document.getElementById('filterTahun').value;
            const kategori = document.getElementById('filterKategori').value;
            
            const url = `export_excel.php?bulan=${bulan}&tahun=${tahun}&kategori=${encodeURIComponent(kategori)}`;
            window.location.href = url;
        }
    </script>
    <script src="sidebar.js"></script>
</body>
</html> 