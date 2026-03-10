<?php
session_start();
include '../conn.php';

// Cek apakah user sudah login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Ambil data dari session
$user_id = $_SESSION['user_id'];
$nama_pengguna = $_SESSION['nama'] ?? 'Pelanggan';
$role = $_SESSION['role'] ?? 'User';

// Hitung jumlah item di keranjang
$cart_count = 0;
$kc = $conn->prepare("SELECT COUNT(*) AS cnt FROM keranjang WHERE user_id = ?");
if ($kc) {
    $kc->bind_param("i", $user_id);
    $kc->execute();
    $rc = $kc->get_result();
    if ($rc && $row = $rc->fetch_assoc()) {
        $cart_count = (int)$row['cnt'];
    }
    $kc->close();
}

// Ambil produk (opsional search)
$search = trim($_GET['q'] ?? '');
$products = [];

if ($search !== '') {
    // Search by nama_produk
    $like = '%' . $search . '%';
    $pstmt = $conn->prepare("
        SELECT p.produk_id, p.nama_produk, p.deskripsi, p.gambar, p.harga,
               (SELECT varian_id FROM produk_varian pv WHERE pv.produk_id = p.produk_id LIMIT 1) AS varian_id,
               (SELECT COALESCE(pv.harga_override, p.harga) FROM produk_varian pv WHERE pv.produk_id = p.produk_id LIMIT 1) AS display_price
        FROM produk p
        WHERE p.nama_produk LIKE ?
        ORDER BY p.created_at DESC
        LIMIT 24
    ");
    if ($pstmt) {
        $pstmt->bind_param("s", $like);
    }
} else {
    $pstmt = $conn->prepare("
        SELECT p.produk_id, p.nama_produk, p.deskripsi, p.gambar, p.harga,
               (SELECT varian_id FROM produk_varian pv WHERE pv.produk_id = p.produk_id LIMIT 1) AS varian_id,
               (SELECT COALESCE(pv.harga_override, p.harga) FROM produk_varian pv WHERE pv.produk_id = p.produk_id LIMIT 1) AS display_price
        FROM produk p
        ORDER BY p.created_at DESC
        LIMIT 24
    ");
}

if ($pstmt) {
    $pstmt->execute();
    $res = $pstmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $products[] = $r;
    }
    $pstmt->close();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Toko - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; }
    html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; }
    .glass { background: rgba(17,24,39,0.7); backdrop-filter: blur(6px); }
  </style>
</head>
<body class="bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">

  <!-- Navbar -->
  <nav class="fixed top-0 left-0 right-0 z-40">
    <div class="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <a href="dashboard.php" class="flex items-center gap-3">
          <img src="../assets/logo_small.png" onerror="this.src='https://cdn-icons-png.flaticon.com/512/892/892781.png'" alt="Logo" class="w-10 h-10 rounded">
          <div>
            <div class="text-xl font-bold">Penjualan Kaos</div>
            <div class="text-xs text-gray-400">Toko Kaos Online</div>
          </div>
        </a>
      </div>

      <div class="flex-1 mx-6">
        <form action="dashboard.php" method="GET" class="w-full">
          <div class="relative">
            <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari produk, mis. kaos polos, sablon..."
                   class="w-full rounded-full py-2 px-4 pl-10 bg-gray-800 border border-gray-700 text-gray-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
            <svg class="w-5 h-5 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"/></svg>
          </div>
        </form>
      </div>

      <div class="flex items-center gap-4">
        <a href="keranjang.php" class="relative inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-gray-800 border border-gray-700 hover:bg-gray-700">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M3 3h2l.4 2M7 13h10l4-8H5.4"></path><circle cx="9" cy="20" r="1"></circle><circle cx="20" cy="20" r="1"></circle></svg>
          <span class="text-sm">Keranjang</span>
          <span class="ml-2 inline-flex items-center justify-center px-2 py-0.5 text-xs font-medium rounded-full bg-green-600 text-white"><?= $cart_count ?></span>
        </a>

        <div class="relative">
          <button onclick="document.getElementById('profileMenu').classList.toggle('hidden')" class="flex items-center gap-2 px-3 py-2 rounded-lg bg-gray-800 border border-gray-700 hover:bg-gray-700">
            <span class="text-sm"><?= htmlspecialchars($nama_pengguna, ENT_QUOTES, 'UTF-8') ?></span>
            <svg class="w-4 h-4 text-gray-300" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M19 9l-7 7-7-7"/></svg>
          </button>
          <div id="profileMenu" class="hidden absolute right-0 mt-2 w-44 bg-gray-900 border border-gray-700 rounded-lg shadow-lg py-2">
            <a href="profil.php" class="block px-4 py-2 text-sm hover:bg-gray-800">Profil Saya</a>
            <a href="riwayat.php" class="block px-4 py-2 text-sm hover:bg-gray-800">Riwayat Pesanan</a>
            <a href="alamat.php" class="block px-4 py-2 text-sm hover:bg-gray-800">Alamat Pengiriman</a>
            <div class="border-t border-gray-800"></div>
            <a href="../logout.php" class="block px-4 py-2 text-sm text-red-400 hover:bg-gray-800">Logout</a>
          </div>
        </div>
      </div>
    </div>
  </nav>

  <!-- Main content wrapper -->
  <main class="pt-28 pb-16">
    <div class="max-w-6xl mx-auto px-4">

      <!-- Banner -->
      <section class="mb-8">
        <div class="relative rounded-xl overflow-hidden glass border border-gray-700 p-6 md:p-10">
          <div class="md:flex md:items-center md:justify-between gap-6">
            <div class="md:w-2/3">
              <h1 class="text-3xl md:text-4xl font-bold text-white mb-2">Kaos Keren, Bahan Nyaman</h1>
              <p class="text-gray-300 mb-4">Pilihan desain modern dan kualitas cetak terbaik. Gratis ongkir untuk pesanan di atas Rp 300.000 (simulasi).</p>
              <div class="flex gap-3">
                <a href="#produk" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold">Belanja Sekarang</a>
                <a href="#about" class="px-4 py-2 rounded-lg bg-gray-800 hover:bg-gray-700 text-gray-200">Tentang Toko</a>
              </div>
            </div>
            <div class="md:w-1/3 mt-6 md:mt-0">
              <img src="../assets/banner_kaos.png" onerror="this.src='https://via.placeholder.com/320x200?text=Banner'" alt="Banner Kaos" class="w-full rounded-lg shadow-lg">
            </div>
          </div>
        </div>
      </section>

      <!-- Produk -->
      <section id="produk" class="mb-10">
        <div class="flex items-center justify-between mb-4">
          <h2 class="text-2xl font-semibold">Produk Terbaru</h2>
          <a href="produk.php" class="text-sm text-blue-400 hover:underline">Lihat semua produk</a>
        </div>

        <?php if (empty($products)): ?>
          <div class="text-center py-12 bg-gray-900/70 border border-gray-700 rounded-lg">Belum ada produk yang ditemukan.</div>
        <?php else: ?>
          <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
            <?php foreach ($products as $p): ?>
              <?php
                $produk_id = (int)$p['produk_id'];
                $nama_produk = htmlspecialchars($p['nama_produk'], ENT_QUOTES, 'UTF-8');
                $deskripsi = htmlspecialchars(substr($p['deskripsi'] ?? '', 0, 120), ENT_QUOTES, 'UTF-8');
                $gambar = htmlspecialchars($p['gambar'] ?? '', ENT_QUOTES, 'UTF-8');
                $display_price = $p['display_price'] !== null ? $p['display_price'] : $p['harga'];
                $varian_id = $p['varian_id'] ? (int)$p['varian_id'] : 0;
              ?>
              <div class="bg-gray-900/80 border border-gray-700 rounded-xl overflow-hidden">
                <div class="aspect-[4/3] bg-gray-800 flex items-center justify-center overflow-hidden">
<img src="<?= ($gambar !== '') 
    ? '../uploads/products/' . $gambar 
    : 'https://via.placeholder.com/320x240?text=No+Image' ?>" 
     alt="<?= $nama_produk ?>" 
     class="object-cover w-full h-full">
                </div>
                <div class="p-4">
                  <h3 class="font-semibold text-lg"><?= $nama_produk ?></h3>
                  <p class="text-sm text-gray-400 mt-1 mb-3"><?= $deskripsi ?><?= strlen($p['deskripsi'] ?? '') > 120 ? '...' : '' ?></p>
                  <div class="flex items-center justify-between">
                    <div>
                      <div class="text-sm text-gray-400">Mulai dari</div>
                      <div class="text-lg font-bold">Rp <?= number_format($display_price, 0, ',', '.') ?></div>
                    </div>
                    <div class="flex flex-col gap-2">
                      <a href="produk_detail.php?produk_id=<?= $produk_id ?>" class="px-3 py-1 rounded-lg bg-gray-800 hover:bg-gray-700 text-sm text-white">Lihat</a>
                      <?php if ($varian_id > 0): ?>
                        <a href="add_to_cart.php?varian_id=<?= $varian_id ?>" class="px-3 py-1 rounded-lg bg-green-600 hover:bg-green-700 text-sm text-white">Tambah</a>
                      <?php else: ?>
                        <a href="produk_detail.php?produk_id=<?= $produk_id ?>" class="px-3 py-1 rounded-lg bg-yellow-600 hover:bg-yellow-700 text-sm text-white">Pilih Varian</a>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <!-- Tentang Toko -->
      <section id="about" class="mb-10">
        <div class="glass border border-gray-700 rounded-xl p-6 md:p-8">
          <h2 class="text-2xl font-semibold mb-2">Tentang Penjualan Kaos</h2>
          <p class="text-gray-300 mb-4">Penjualan Kaos menyediakan berbagai pilihan kaos berkualitas dengan desain modern, bahan nyaman, dan layanan pemesanan yang mudah. Kami fokus pada kualitas cetak dan kepuasan pelanggan. Untuk pertanyaan, silakan kunjungi halaman <a href="profil.php" class="text-blue-400 hover:underline">Kontak & Profil</a>.</p>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="p-4 bg-gray-800 rounded-lg border border-gray-700 text-center">
              <div class="text-lg font-bold">Desain Unik</div>
              <div class="text-sm text-gray-400">Koleksi desain eksklusif</div>
            </div>
            <div class="p-4 bg-gray-800 rounded-lg border border-gray-700 text-center">
              <div class="text-lg font-bold">Bahan Nyaman</div>
              <div class="text-sm text-gray-400">Katun berkualitas & lembut</div>
            </div>
            <div class="p-4 bg-gray-800 rounded-lg border border-gray-700 text-center">
              <div class="text-lg font-bold">Pengiriman Cepat</div>
              <div class="text-sm text-gray-400">Proses logistik terpercaya</div>
            </div>
          </div>
        </div>
      </section>

    </div>
  </main>

  <!-- Footer -->
  <footer class="mt-12 border-t border-gray-800">
    <div class="max-w-6xl mx-auto px-4 py-8 grid grid-cols-1 md:grid-cols-3 gap-6">
      <div>
        <h3 class="font-bold text-lg">Penjualan Kaos</h3>
        <p class="text-sm text-gray-400 mt-2">Tempat terbaik untuk kaos berkualitas. &copy; <?= date("Y") ?></p>
      </div>
      <div>
        <h4 class="font-semibold">Navigasi</h4>
        <ul class="mt-2 text-sm text-gray-400 space-y-1">
          <li><a href="dashboard.php" class="hover:underline">Beranda</a></li>
          <li><a href="produk.php" class="hover:underline">Produk</a></li>
          <li><a href="keranjang.php" class="hover:underline">Keranjang</a></li>
          <li><a href="riwayat.php" class="hover:underline">Riwayat Pesanan</a></li>
        </ul>
      </div>
      <div>
        <h4 class="font-semibold">Kontak</h4>
        <p class="text-sm text-gray-400 mt-2">Email: support@penjualan-kaos.local<br>Telepon: 0812-3456-7890</p>
      </div>
    </div>
  </footer>

  <script>
    // Tutup profile menu bila klik di luar
    document.addEventListener('click', function(e) {
      const menu = document.getElementById('profileMenu');
      const btn = menu ? menu.previousElementSibling : null;
      if (!menu || !btn) return;
      if (!menu.contains(e.target) && !btn.contains(e.target)) {
        menu.classList.add('hidden');
      }
    });
  </script>
</body>
</html>
