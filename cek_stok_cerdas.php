<?php
session_start();
require 'config.php';

if (!isset($_SESSION['username'])) {
    header('Location: login.php');
    exit();
}

$collection = $database->selectCollection('produk');

// ============================================================
// FUNGSI HELPER - SISTEM PAKAR
// ============================================================

/**
 * Ekstrak ukuran dari deskripsi produk
 * Contoh: "Premium 1 liter" -> "1 liter"
 */
function extractUkuran($deskripsi) {
    if (preg_match('/(\d+\.?\d*)\s*(liter|ml|l|gram|kg|g|pcs|buah)/i', $deskripsi, $matches)) {
        return strtolower(trim($matches[0]));
    }
    return null;
}

/**
 * Hitung kemiripan ukuran antara dua produk
 * Return: 0.0 - 1.0
 */
function calculateSizeMatch($deskripsi1, $deskripsi2) {
    $ukuran1 = extractUkuran($deskripsi1);
    $ukuran2 = extractUkuran($deskripsi2);
    
    if (!$ukuran1 || !$ukuran2) {
        return 0.5; // Unknown, kasih nilai tengah
    }
    
    if ($ukuran1 === $ukuran2) {
        return 1.0; // Perfect match
    }
    
    // Cek apakah unit sama (liter vs liter, gram vs gram)
    if (preg_match('/(liter|ml|l)$/i', $ukuran1) && preg_match('/(liter|ml|l)$/i', $ukuran2)) {
        return 0.5; // Same category (volume), different size
    }
    if (preg_match('/(gram|kg|g)$/i', $ukuran1) && preg_match('/(gram|kg|g)$/i', $ukuran2)) {
        return 0.5; // Same category (weight), different size
    }
    
    return 0.0; // Completely different
}

/**
 * Hitung similarity harga
 * Return: 0.1 - 1.0
 */
function calculatePriceSimilarity($harga1, $harga2) {
    $selisih = abs($harga1 - $harga2);
    
    if ($selisih <= 2000) {
        return 1.0; // SANGAT TINGGI
    } elseif ($selisih <= 5000) {
        return 0.7; // TINGGI
    } elseif ($selisih <= 10000) {
        return 0.4; // SEDANG
    } else {
        return 0.1; // RENDAH
    }
}

/**
 * Get confidence level berdasarkan selisih harga
 */
function getConfidenceLevel($selisih) {
    if ($selisih <= 2000) {
        return ['level' => 'SANGAT TINGGI', 'color' => 'green'];
    } elseif ($selisih <= 5000) {
        return ['level' => 'TINGGI', 'color' => 'blue'];
    } elseif ($selisih <= 10000) {
        return ['level' => 'SEDANG', 'color' => 'yellow'];
    } else {
        return ['level' => 'RENDAH', 'color' => 'red'];
    }
}

/**
 * INFERENCE ENGINE - Forward Chaining
 * Main function untuk sistem pakar rekomendasi
 */
function getProductRecommendations($searchTerm, $collection) {
    // RULE 1: Cek produk yang dicari
    $searchedProduct = $collection->findOne([
        '$or' => [
            ['namabrg' => new MongoDB\BSON\Regex($searchTerm, 'i')],
            ['barcode' => $searchTerm],
            ['id_produk' => $searchTerm]
        ]
    ]);
    
    if (!$searchedProduct) {
        return [
            'status' => 'not_found',
            'message' => 'Produk tidak ditemukan dalam database.'
        ];
    }
    
    // Jika stok masih ada, tidak perlu rekomendasi
    if ($searchedProduct['stok'] > 0) {
        return [
            'status' => 'available',
            'product' => $searchedProduct,
            'message' => 'Produk tersedia!'
        ];
    }
    
    // RULE 2: Filter berdasarkan kategori yang sama
    $alternatives = $collection->find([
        'kategori' => $searchedProduct['kategori'],
        'stok' => ['$gt' => 0],
        '_id' => ['$ne' => $searchedProduct['_id']]
    ])->toArray();
    
    if (empty($alternatives)) {
        return [
            'status' => 'no_alternatives',
            'product' => $searchedProduct,
            'message' => 'Maaf, tidak ada produk alternatif yang tersedia.'
        ];
    }
    
    // RULE 3, 4, 5: Analisis ukuran, hitung similarity, ranking
    $recommendations = [];
    
    // Bobot untuk similarity score
    $w1 = 0.5; // Kategori (sudah sama semua)
    $w2 = 0.3; // Ukuran
    $w3 = 0.2; // Harga
    
    foreach ($alternatives as $product) {
        // Rule 3: Analisis ukuran
        $ukuranMatch = calculateSizeMatch(
            $searchedProduct['deskripsi'], 
            $product['deskripsi']
        );
        
        // Rule 4: Hitung kedekatan harga
        $hargaSimilarity = calculatePriceSimilarity(
            $searchedProduct['harga'], 
            $product['harga']
        );
        
        $selisihHarga = $product['harga'] - $searchedProduct['harga'];
        
        // Rule 5: Hitung similarity score total
        $kategoriMatch = 1.0; // Sudah pasti sama karena sudah difilter
        $similarityScore = ($w1 * $kategoriMatch) + ($w2 * $ukuranMatch) + ($w3 * $hargaSimilarity);
        
        $confidence = getConfidenceLevel(abs($selisihHarga));
        
        $recommendations[] = [
            'product' => $product,
            'similarity' => $similarityScore,
            'percentage' => round($similarityScore * 100, 1),
            'selisih_harga' => $selisihHarga,
            'confidence' => $confidence,
            'ukuran_match' => $ukuranMatch,
            'harga_similarity' => $hargaSimilarity
        ];
    }
    
    // Sort by similarity DESC (tertinggi dulu)
    usort($recommendations, function($a, $b) {
        return $b['similarity'] <=> $a['similarity'];
    });
    
    // Ambil top 5
    $topRecommendations = array_slice($recommendations, 0, 5);
    
    return [
        'status' => 'recommendations',
        'searched_product' => $searchedProduct,
        'items' => $topRecommendations,
        'total_alternatives' => count($recommendations),
        'message' => 'Produk habis. Sistem merekomendasikan alternatif berikut:'
    ];
}

// ============================================================
// HANDLE AJAX REQUEST
// ============================================================

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'search') {
    header('Content-Type: application/json');
    
    $searchTerm = trim($_POST['search_term']);
    
    if (empty($searchTerm)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Silakan masukkan nama produk atau scan barcode.'
        ]);
        exit();
    }
    
    $result = getProductRecommendations($searchTerm, $collection);
    echo json_encode($result);
    exit();
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cek Stok Cerdas - Sistem Pakar</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        /* Styling khusus untuk Cek Stok Cerdas */
        .search-box {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .search-box h3 {
            margin-top: 0;
            color: #2c3e50;
            margin-bottom: 20px;
        }
        
        .search-input-group {
            display: flex;
            gap: 10px;
            margin-bottom: 10px;
        }
        
        .search-input-group input[type="text"] {
            flex: 1;
            padding: 12px 15px;
            border: 2px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }
        
        .search-input-group input[type="text"]:focus {
            outline: none;
            border-color: #3498db;
        }
        
        .btn-search {
            padding: 12px 30px;
            background: #3498db;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
        }
        
        .btn-search:hover {
            background: #2980b9;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 5px;
            margin-bottom: 20px;
            display: none;
        }
        
        .alert.success {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }
        
        .alert.error {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }
        
        .alert.warning {
            background: #fff3cd;
            border: 1px solid #ffeeba;
            color: #856404;
        }
        
        .alert.info {
            background: #d1ecf1;
            border: 1px solid #bee5eb;
            color: #0c5460;
        }
        
        .product-info-box {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            display: none;
        }
        
        .product-info-box h4 {
            margin-top: 0;
            color: #27ae60;
        }
        
        .product-detail {
            display: grid;
            grid-template-columns: 150px 1fr;
            gap: 10px;
            margin-top: 15px;
        }
        
        .product-detail-label {
            font-weight: bold;
            color: #555;
        }
        
        .recommendation-box {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: none;
        }
        
        .recommendation-box h4 {
            margin-top: 0;
            color: #e74c3c;
            margin-bottom: 10px;
        }
        
        .recommendation-subtitle {
            color: #27ae60;
            font-weight: bold;
            margin-top: 20px;
            margin-bottom: 15px;
        }
        
        .recommendation-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        
        .recommendation-table th {
            background: #34495e;
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: bold;
        }
        
        .recommendation-table td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
        }
        
        .recommendation-table tr:hover {
            background: #f8f9fa;
        }
        
        .badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            color: white;
        }
        
        .badge.green {
            background: #27ae60;
        }
        
        .badge.blue {
            background: #3498db;
        }
        
        .badge.yellow {
            background: #f39c12;
        }
        
        .badge.red {
            background: #e74c3c;
        }
        
        .similarity-bar {
            width: 100%;
            height: 20px;
            background: #ecf0f1;
            border-radius: 10px;
            overflow: hidden;
        }
        
        .similarity-fill {
            height: 100%;
            background: linear-gradient(90deg, #27ae60, #3498db);
            transition: width 0.3s ease;
        }
        
        .price-diff {
            font-weight: bold;
        }
        
        .price-diff.positive {
            color: #e74c3c;
        }
        
        .price-diff.negative {
            color: #27ae60;
        }
        
        .loading {
            text-align: center;
            padding: 20px;
            display: none;
        }
        
        .loading-spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #3498db;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .info-box {
            background: #e8f4f8;
            border-left: 4px solid #3498db;
            padding: 15px;
            margin-top: 20px;
            border-radius: 4px;
        }
        
        .info-box h5 {
            margin-top: 0;
            color: #2c3e50;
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
            <a href="cek_stok_cerdas.php" class="active">Cek Stok Cerdas</a>
            <a href="kasir.php">Kasir</a>
            <a href="index.php">Beranda</a>
            <a href="logout.php">Logout</a>
        </div>

        <div class="content">
            <h2>🤖 Cek Stok Cerdas - Sistem Pakar Rekomendasi</h2>
            <p>Cari produk untuk mengecek stok. Jika produk habis, sistem akan merekomendasikan alternatif terbaik.</p>

            <!-- Search Box -->
            <div class="search-box">
                <h3>🔍 Pencarian Produk</h3>
                <div class="search-input-group">
                    <input type="text" id="productSearch" placeholder="Masukkan nama produk atau scan barcode..." autofocus>
                    <button class="btn-search" onclick="searchProduct()">Cek Stok</button>
                </div>
                <small style="color: #666;">Tip: Ketik nama produk atau scan barcode untuk pencarian cepat</small>
            </div>

            <!-- Loading -->
            <div class="loading" id="loading">
                <div class="loading-spinner"></div>
                <p>Mencari produk...</p>
            </div>

            <!-- Alert Messages -->
            <div class="alert success" id="alertSuccess"></div>
            <div class="alert error" id="alertError"></div>
            <div class="alert warning" id="alertWarning"></div>
            <div class="alert info" id="alertInfo"></div>

            <!-- Product Info (jika tersedia) -->
            <div class="product-info-box" id="productInfoBox">
                <h4>✅ Produk Tersedia!</h4>
                <div class="product-detail" id="productDetail"></div>
            </div>

            <!-- Recommendation Box (jika habis) -->
            <div class="recommendation-box" id="recommendationBox">
                <h4>❌ Produk Sedang Habis</h4>
                <div id="searchedProductInfo"></div>
                
                <div class="recommendation-subtitle">✨ Rekomendasi Produk Alternatif (Sistem Pakar):</div>
                
                <table class="recommendation-table" id="recommendationTable">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Nama Produk</th>
                            <th>Harga</th>
                            <th>Selisih Harga</th>
                            <th>Stok</th>
                            <th>Kemiripan</th>
                            <th>Confidence</th>
                        </tr>
                    </thead>
                    <tbody id="recommendationTableBody">
                    </tbody>
                </table>
                
                <div class="info-box">
                    <h5>💡 Cara Membaca Rekomendasi:</h5>
                    <ul style="margin: 10px 0;">
                        <li><strong>Kemiripan</strong>: Semakin tinggi persentase, semakin mirip dengan produk yang dicari</li>
                        <li><strong>Confidence Level</strong>: Menunjukkan kedekatan harga (Hijau = Sangat Dekat, Merah = Jauh)</li>
                        <li><strong>Selisih Harga</strong>: (+) = Lebih mahal, (-) = Lebih murah</li>
                    </ul>
                </div>
            </div>

            <!-- Info Sistem Pakar -->
            <div class="info-box" style="margin-top: 30px;">
                <h5>🧠 Tentang Sistem Pakar Rekomendasi</h5>
                <p>Sistem ini menggunakan metode <strong>Forward Chaining</strong> untuk memberikan rekomendasi produk alternatif berdasarkan:</p>
                <ul>
                    <li>✅ <strong>Kategori yang sama</strong> (50% bobot)</li>
                    <li>✅ <strong>Ukuran/volume yang serupa</strong> (30% bobot)</li>
                    <li>✅ <strong>Harga yang mendekati</strong> (20% bobot)</li>
                </ul>
                <p>Rekomendasi diurutkan berdasarkan <em>Similarity Score</em> tertinggi untuk membantu Anda menemukan produk pengganti terbaik.</p>
            </div>
        </div>
    </main>

    <footer>
        <div class="blog">
            <p>Cek Stok Cerdas - Sistem Pakar</p>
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
                alert('Silakan masukkan kata pencarian sesuai dengan nama halaman.');
            }
        }

        // Enable search on Enter key
        document.getElementById('productSearch').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                searchProduct();
            }
        });

        function hideAllResults() {
            document.getElementById('alertSuccess').style.display = 'none';
            document.getElementById('alertError').style.display = 'none';
            document.getElementById('alertWarning').style.display = 'none';
            document.getElementById('alertInfo').style.display = 'none';
            document.getElementById('productInfoBox').style.display = 'none';
            document.getElementById('recommendationBox').style.display = 'none';
        }

        function showLoading() {
            hideAllResults();
            document.getElementById('loading').style.display = 'block';
        }

        function hideLoading() {
            document.getElementById('loading').style.display = 'none';
        }

        function searchProduct() {
            const searchTerm = document.getElementById('productSearch').value.trim();
            
            if (searchTerm === '') {
                alert('Silakan masukkan nama produk atau scan barcode');
                return;
            }

            showLoading();

            // AJAX Request
            fetch('cek_stok_cerdas.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=search&search_term=' + encodeURIComponent(searchTerm)
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                handleSearchResult(data);
            })
            .catch(error => {
                hideLoading();
                console.error('Error:', error);
                showAlert('error', 'Terjadi kesalahan saat mencari produk. Silakan coba lagi.');
            });
        }

        function handleSearchResult(data) {
            hideAllResults();

            if (data.status === 'not_found') {
                showAlert('error', data.message);
            } 
            else if (data.status === 'available') {
                // Produk tersedia
                showProductInfo(data.product);
                showAlert('success', data.message);
            } 
            else if (data.status === 'no_alternatives') {
                showAlert('warning', 'Produk "' + data.product.namabrg + '" sedang habis dan tidak ada alternatif.');
            } 
            else if (data.status === 'recommendations') {
                // Tampilkan rekomendasi
                showRecommendations(data);
            }
        }

        function showAlert(type, message) {
            const alertElement = document.getElementById('alert' + type.charAt(0).toUpperCase() + type.slice(1));
            alertElement.textContent = message;
            alertElement.style.display = 'block';
        }

        function showProductInfo(product) {
            const detailHTML = `
                <div class="product-detail-label">ID Produk:</div>
                <div>${product.id_produk}</div>
                
                <div class="product-detail-label">Nama:</div>
                <div><strong>${product.namabrg}</strong></div>
                
                <div class="product-detail-label">Harga:</div>
                <div>Rp ${formatNumber(product.harga)}</div>
                
                <div class="product-detail-label">Stok:</div>
                <div><strong style="color: #27ae60;">${product.stok} unit</strong></div>
                
                <div class="product-detail-label">Kategori:</div>
                <div>${product.kategori}</div>
                
                <div class="product-detail-label">Deskripsi:</div>
                <div>${product.deskripsi}</div>
            `;
            
            document.getElementById('productDetail').innerHTML = detailHTML;
            document.getElementById('productInfoBox').style.display = 'block';
        }

        function showRecommendations(data) {
            const searchedProduct = data.searched_product;
            
            // Info produk yang dicari
            const infoHTML = `
                <p><strong>Produk yang dicari:</strong> ${searchedProduct.namabrg} (Rp ${formatNumber(searchedProduct.harga)})</p>
                <p><strong>Kategori:</strong> ${searchedProduct.kategori}</p>
            `;
            document.getElementById('searchedProductInfo').innerHTML = infoHTML;
            
            // Tabel rekomendasi
            let tableHTML = '';
            data.items.forEach((item, index) => {
                const product = item.product;
                const selisih = item.selisih_harga;
                const selisihClass = selisih >= 0 ? 'positive' : 'negative';
                const selisihSymbol = selisih >= 0 ? '+' : '';
                
                tableHTML += `
                    <tr>
                        <td><strong>#${index + 1}</strong></td>
                        <td><strong>${product.namabrg}</strong><br><small style="color: #666;">${product.deskripsi}</small></td>
                        <td>Rp ${formatNumber(product.harga)}</td>
                        <td class="price-diff ${selisihClass}">${selisihSymbol}Rp ${formatNumber(Math.abs(selisih))}</td>
                        <td>${product.stok} unit</td>
                        <td>
                            <div class="similarity-bar">
                                <div class="similarity-fill" style="width: ${item.percentage}%"></div>
                            </div>
                            <strong>${item.percentage}%</strong>
                        </td>
                        <td><span class="badge ${item.confidence.color}">${item.confidence.level}</span></td>
                    </tr>
                `;
            });
            
            document.getElementById('recommendationTableBody').innerHTML = tableHTML;
            document.getElementById('recommendationBox').style.display = 'block';
        }

        function formatNumber(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }
    </script>
    <script src="sidebar.js"></script>
</body>
</html>
