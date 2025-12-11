<?php
session_start();
require 'config.php';

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

$collection = $database->selectCollection('produk');

// CREATE - Menambahkan produk baru
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_product'])) {
    // Generate ID produk baru
    $lastProduct = $collection->findOne([], ['sort' => ['id_produk' => -1]]);
    $newId = 'PRD001';
    if ($lastProduct) {
        $lastId = (int)substr($lastProduct['id_produk'], 3);
        $newId = 'PRD' . str_pad($lastId + 1, 3, '0', STR_PAD_LEFT);
    }

    $collection->insertOne([
        'id_produk' => $newId,
        'namabrg' => $_POST['namabrg'],
        'barcode' => !empty($_POST['barcode']) ? $_POST['barcode'] : $newId, // Default ke ID produk jika kosong
        'harga' => (int)$_POST['harga'],
        'stok' => (int)$_POST['stok'],
        'kategori' => $_POST['kategori'],
        'deskripsi' => $_POST['deskripsi']
    ]);

    header('Location: manajemen_produk.php');
    exit();
}

// DELETE - Menghapus produk
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'delete') {
    $collection->deleteOne(['_id' => new MongoDB\BSON\ObjectId($_POST['id'])]);
    header('Location: manajemen_produk.php');
    exit();
}

// UPDATE - Memperbarui produk
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'edit') {
    $collection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($_POST['id'])],
        ['$set' => [
            'namabrg' => $_POST['namabrg'],
            'barcode' => !empty($_POST['barcode']) ? $_POST['barcode'] : $_POST['id_produk'], // Default ke ID produk jika kosong
            'harga' => (int)$_POST['harga'],
            'stok' => (int)$_POST['stok'],
            'kategori' => $_POST['kategori'],
            'deskripsi' => $_POST['deskripsi']
        ]]
    );
    header('Location: manajemen_produk.php');
    exit();
}

// READ - Mengambil semua data produk
$products = $collection->find()->toArray();

// Get unique categories for filter
$categories = [];
foreach ($products as $product) {
    if (!in_array($product['kategori'], $categories)) {
        $categories[] = $product['kategori'];
    }
}
sort($categories);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Produk</title>
    <link rel="stylesheet" href="styles.css">
    <!-- JsBarcode untuk generate barcode -->
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <script>
        // Cek apakah JsBarcode ter-load
        window.addEventListener('load', function() {
            if (typeof JsBarcode === 'undefined') {
                console.error('JsBarcode library gagal dimuat! Menggunakan CDN alternatif...');
                // Fallback ke CDN alternatif
                const script = document.createElement('script');
                script.src = 'https://unpkg.com/jsbarcode@3.11.5/dist/JsBarcode.all.min.js';
                script.onload = function() {
                    console.log('JsBarcode berhasil dimuat dari CDN alternatif');
                    // Trigger generate barcode setelah library ter-load
                    document.dispatchEvent(new Event('barcodeLibraryLoaded'));
                };
                script.onerror = function() {
                    console.error('JsBarcode gagal dimuat dari semua CDN');
                    alert('Gagal memuat library barcode. Beberapa fitur mungkin tidak berfungsi.');
                };
                document.head.appendChild(script);
            } else {
                console.log('JsBarcode berhasil dimuat');
                document.dispatchEvent(new Event('barcodeLibraryLoaded'));
            }
        });
    </script>
    <style>
        .barcode-display {
            margin-top: 10px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 4px;
            text-align: center;
        }
        .barcode-display svg {
            max-width: 100%;
            height: auto;
        }
        .barcode-label {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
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
            <h2>Daftar Produk</h2>
            <p>Berikut adalah daftar produk yang tersedia di 3 PUTRA TOKO.</p>
            <div style="display: flex; gap: 10px; margin-bottom: 20px;">
                <div style="position: relative;">
                    <button class="add-button" onclick="toggleFilterDropdown()" style="background-color: #17a2b8;">
                        🔍 Filter Kategori
                    </button>
                    <div id="filterDropdown" style="display: none; position: absolute; background: white; border: 1px solid #ddd; border-radius: 4px; margin-top: 5px; min-width: 200px; box-shadow: 0 2px 5px rgba(0,0,0,0.2); z-index: 1000;">
                        <div style="padding: 10px; border-bottom: 1px solid #eee; font-weight: bold; background-color: #f8f9fa;">Pilih Kategori</div>
                        <div onclick="filterByCategory('')" style="padding: 10px; cursor: pointer; border-bottom: 1px solid #eee;" onmouseover="this.style.backgroundColor='#f8f9fa'" onmouseout="this.style.backgroundColor='white'">
                            ✓ Semua Kategori
                        </div>
                        <?php foreach ($categories as $cat): ?>
                        <div onclick="filterByCategory('<?php echo htmlspecialchars($cat); ?>')" style="padding: 10px; cursor: pointer; border-bottom: 1px solid #eee;" onmouseover="this.style.backgroundColor='#f8f9fa'" onmouseout="this.style.backgroundColor='white'">
                            <?php echo htmlspecialchars($cat); ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button class="add-button" onclick="openAddModal()">+ Tambah Produk</button>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>ID Produk</th>
                        <th>Barcode</th>
                        <th>Nama Barang</th>
                        <th>Harga</th>
                        <th>Stok</th>
                        <th>Kategori</th>
                        <th>Deskripsi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): 
                        $barcodeValue = $product['barcode'] ?? $product['id_produk'];
                    ?>
                    <tr>
                        <td class="center"><?php echo htmlspecialchars($product['id_produk']); ?></td>
                        <td class="center">
                            <strong><?php echo htmlspecialchars($barcodeValue); ?></strong>
                            <div class="barcode-display" style="margin-top: 5px;">
                                <svg id="barcode-<?php echo htmlspecialchars($product['id_produk']); ?>"></svg>
                                <div class="barcode-label"><?php echo htmlspecialchars($barcodeValue); ?></div>
                            </div>
                        </td>
                        <td><?php echo htmlspecialchars($product['namabrg']); ?></td>
                        <td>Rp. <?php echo number_format($product['harga'], 0, ',', '.'); ?></td>
                        <td class="center"><?php echo htmlspecialchars($product['stok']); ?></td>
                        <td><?php echo htmlspecialchars($product['kategori']); ?></td>
                        <td><?php echo htmlspecialchars($product['deskripsi']); ?></td>
                        <td>
                            <div class="action-icons">
                                <button class="icon-button" onclick="openEditModal('<?php echo $product['_id']; ?>', '<?php echo $product['id_produk']; ?>', '<?php echo htmlspecialchars(addslashes($product['namabrg'])); ?>', '<?php echo htmlspecialchars(addslashes($product['barcode'] ?? $product['id_produk'])); ?>', <?php echo $product['harga']; ?>, <?php echo $product['stok']; ?>, '<?php echo htmlspecialchars(addslashes($product['kategori'])); ?>', '<?php echo htmlspecialchars(addslashes($product['deskripsi'])); ?>')">
                                    <img src="pensil.png" alt="Edit" class="edit-icon">
                                </button>
                                <form method="POST" action="" style="display:inline;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $product['_id']; ?>">
                                    <button type="submit" class="icon-button" onclick="return confirm('Apakah Anda yakin ingin menghapus produk ini?');">
                                        <img src="hapus.png" alt="Hapus" class="delete-icon">
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Modal Tambah Produk -->
            <div id="addProductModal" class="modal">
                <div class="modal-content">
                    <span class="close" onclick="closeAddModal()">&times;</span>
                    <h2>Tambah Produk Baru</h2>
                    <form method="POST" action="">
                        <input type="hidden" name="add_product" value="1">
                        <div class="form-group">
                            <label for="namabrg">Nama Barang:</label>
                            <input type="text" id="namabrg" name="namabrg" required>
                        </div>
                        <div class="form-group">
                            <label for="barcode">Barcode:</label>
                            <input type="text" id="barcode" name="barcode" placeholder="Masukkan barcode produk (opsional)" oninput="generateBarcodePreview()">
                            <small style="color: #666; font-size: 12px;">Jika kosong, akan menggunakan ID Produk sebagai barcode</small>
                            <div id="barcode-preview-add" class="barcode-display" style="display: none; margin-top: 10px;">
                                <p style="font-size: 12px; margin-bottom: 5px;">Preview Barcode:</p>
                                <svg id="barcode-preview-svg-add"></svg>
                                <div class="barcode-label" id="barcode-preview-label-add"></div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="harga">Harga:</label>
                            <input type="number" id="harga" name="harga" required>
                        </div>
                        <div class="form-group">
                            <label for="stok">Stok:</label>
                            <input type="number" id="stok" name="stok" required>
                        </div>
                        <div class="form-group">
                            <label for="kategori">Kategori:</label>
                            <input type="text" id="kategori" name="kategori" required>
                        </div>
                        <div class="form-group">
                            <label for="deskripsi">Deskripsi:</label>
                            <textarea id="deskripsi" name="deskripsi" required></textarea>
                        </div>
                        <button type="submit">Simpan</button>
                    </form>
                </div>
            </div>

            <!-- Modal Edit Produk -->
            <div id="editProductModal" class="modal">
                <div class="modal-content">
                    <span class="close" onclick="closeEditModal()">&times;</span>
                    <h2>Edit Produk</h2>
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" id="editProductId">
                        <div class="form-group">
                            <label for="edit_namabrg">Nama Barang:</label>
                            <input type="text" id="edit_namabrg" name="namabrg" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_barcode">Barcode:</label>
                            <input type="text" id="edit_barcode" name="barcode" placeholder="Masukkan barcode produk" oninput="generateBarcodePreviewEdit()">
                            <input type="hidden" id="edit_id_produk" name="id_produk">
                            <small style="color: #666; font-size: 12px;">Jika kosong, akan menggunakan ID Produk sebagai barcode</small>
                            <div id="barcode-preview-edit" class="barcode-display" style="display: none; margin-top: 10px;">
                                <p style="font-size: 12px; margin-bottom: 5px;">Preview Barcode:</p>
                                <svg id="barcode-preview-svg-edit"></svg>
                                <div class="barcode-label" id="barcode-preview-label-edit"></div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="edit_harga">Harga:</label>
                            <input type="number" id="edit_harga" name="harga" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_stok">Stok:</label>
                            <input type="number" id="edit_stok" name="stok" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_kategori">Kategori:</label>
                            <input type="text" id="edit_kategori" name="kategori" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_deskripsi">Deskripsi:</label>
                            <textarea id="edit_deskripsi" name="deskripsi" required></textarea>
                        </div>
                        <button type="submit">Simpan Perubahan</button>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div class="blog">
            <p>Manajemen Produk</p>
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

        function toggleFilterDropdown() {
            const dropdown = document.getElementById('filterDropdown');
            dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
        }

        function filterByCategory(category) {
            const table = document.querySelector('table tbody');
            const rows = table.getElementsByTagName('tr');
            
            for (let i = 0; i < rows.length; i++) {
                const categoryCell = rows[i].getElementsByTagName('td')[5]; // Kolom kategori adalah index 5
                if (categoryCell) {
                    const categoryText = categoryCell.textContent || categoryCell.innerText;
                    if (category === '' || categoryText === category) {
                        rows[i].style.display = '';
                    } else {
                        rows[i].style.display = 'none';
                    }
                }
            }
            
            // Close dropdown after selection
            document.getElementById('filterDropdown').style.display = 'none';
        }

        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const dropdown = document.getElementById('filterDropdown');
            const filterButton = event.target.closest('button');
            
            if (dropdown && !event.target.closest('#filterDropdown') && (!filterButton || filterButton.textContent.indexOf('Filter') === -1)) {
                dropdown.style.display = 'none';
            }
        });

        function openAddModal() {
            document.getElementById('addProductModal').style.display = 'block';
        }

        function closeAddModal() {
            document.getElementById('addProductModal').style.display = 'none';
        }

        function openEditModal(id, id_produk, namabrg, barcode, harga, stok, kategori, deskripsi) {
            document.getElementById('editProductId').value = id;
            document.getElementById('edit_id_produk').value = id_produk;
            document.getElementById('edit_namabrg').value = namabrg;
            document.getElementById('edit_barcode').value = barcode;
            document.getElementById('edit_harga').value = harga;
            document.getElementById('edit_stok').value = stok;
            document.getElementById('edit_kategori').value = kategori;
            document.getElementById('edit_deskripsi').value = deskripsi;
            document.getElementById('editProductModal').style.display = 'block';
            
            // Generate preview barcode saat edit modal dibuka
            generateBarcodePreviewEdit();
        }

        // Fungsi untuk generate preview barcode saat tambah produk
        function generateBarcodePreview() {
            const barcodeInput = document.getElementById('barcode');
            const previewDiv = document.getElementById('barcode-preview-add');
            const previewSvg = document.getElementById('barcode-preview-svg-add');
            const previewLabel = document.getElementById('barcode-preview-label-add');
            
            const barcodeValue = barcodeInput.value.trim();
            
            if (barcodeValue) {
                try {
                    // Clear previous barcode
                    previewSvg.innerHTML = '';
                    JsBarcode(previewSvg, barcodeValue, {
                        format: "CODE128",
                        width: 2,
                        height: 50,
                        displayValue: true,
                        background: "#ffffff",
                        lineColor: "#000000"
                    });
                    previewLabel.textContent = barcodeValue;
                    previewDiv.style.display = 'block';
                } catch(e) {
                    console.error('Error generating barcode preview:', e);
                    previewDiv.style.display = 'none';
                }
            } else {
                previewDiv.style.display = 'none';
            }
        }

        // Fungsi untuk generate preview barcode saat edit produk
        function generateBarcodePreviewEdit() {
            const barcodeInput = document.getElementById('edit_barcode');
            const idProdukInput = document.getElementById('edit_id_produk');
            const previewDiv = document.getElementById('barcode-preview-edit');
            const previewSvg = document.getElementById('barcode-preview-svg-edit');
            const previewLabel = document.getElementById('barcode-preview-label-edit');
            
            const barcodeValue = barcodeInput.value.trim() || idProdukInput.value;
            
            if (barcodeValue) {
                try {
                    // Clear previous barcode
                    previewSvg.innerHTML = '';
                    JsBarcode(previewSvg, barcodeValue, {
                        format: "CODE128",
                        width: 2,
                        height: 50,
                        displayValue: true,
                        background: "#ffffff",
                        lineColor: "#000000"
                    });
                    previewLabel.textContent = barcodeValue;
                    previewDiv.style.display = 'block';
                } catch(e) {
                    console.error('Error generating barcode preview:', e);
                    previewDiv.style.display = 'none';
                }
            } else {
                previewDiv.style.display = 'none';
            }
        }

        function closeEditModal() {
            document.getElementById('editProductModal').style.display = 'none';
        }

        // Fungsi untuk generate barcode semua produk
        function generateAllBarcodes() {
            // Pastikan JsBarcode sudah ter-load
            if (typeof JsBarcode === 'undefined') {
                console.warn('JsBarcode belum ter-load, menunggu...');
                setTimeout(generateAllBarcodes, 100);
                return;
            }

            const productsData = <?php echo json_encode(array_map(function($p) {
                return [
                    'id' => $p['id_produk'],
                    'barcode' => $p['barcode'] ?? $p['id_produk']
                ];
            }, $products)); ?>;

            let successCount = 0;
            productsData.forEach(function(product) {
                try {
                    const barcodeElement = document.getElementById('barcode-' + product.id);
                    if (barcodeElement) {
                        // Clear element terlebih dahulu
                        barcodeElement.innerHTML = '';
                        JsBarcode(barcodeElement, product.barcode, {
                            format: "CODE128",
                            width: 2,
                            height: 50,
                            displayValue: false,
                            background: "#ffffff",
                            lineColor: "#000000",
                            margin: 5
                        });
                        successCount++;
                    } else {
                        console.warn('Element barcode-' + product.id + ' tidak ditemukan');
                    }
                } catch(e) {
                    console.error('Error generating barcode for ' + product.id + ':', e);
                }
            });
            
            console.log('Barcode generation completed:', successCount + '/' + productsData.length, 'products');
        }

        // Generate barcode saat halaman dimuat
        document.addEventListener('DOMContentLoaded', function() {
            generateAllBarcodes();
        });

        // Generate barcode saat library ter-load (jika menggunakan fallback)
        document.addEventListener('barcodeLibraryLoaded', function() {
            generateAllBarcodes();
        });

        window.onclick = function(event) {
            var addModal = document.getElementById('addProductModal');
            var editModal = document.getElementById('editProductModal');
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