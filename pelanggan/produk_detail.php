<?php
session_start();
include '../conn.php';

// cek login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$nama_pengguna = $_SESSION['nama'] ?? 'Pelanggan';

// ambil cart count untuk navbar
$cart_count = 0;
$kc = $conn->prepare("SELECT COUNT(*) AS cnt FROM keranjang WHERE user_id = ?");
if ($kc) {
    $kc->bind_param("i", $user_id);
    $kc->execute();
    $rc = $kc->get_result();
    if ($rc && $row = $rc->fetch_assoc()) $cart_count = (int)$row['cnt'];
    $kc->close();
}

// ambil produk_id dari GET
$produk_id = isset($_GET['produk_id']) ? (int)$_GET['produk_id'] : 0;
if ($produk_id <= 0) {
    header("Location: produk.php");
    exit;
}

// Ambil data produk
$product = null;
$pstmt = $conn->prepare("SELECT produk_id, nama_produk, deskripsi, gambar, harga FROM produk WHERE produk_id = ? LIMIT 1");
if ($pstmt) {
    $pstmt->bind_param("i", $produk_id);
    $pstmt->execute();
    $pres = $pstmt->get_result();
    if ($pres && $pres->num_rows > 0) {
        $product = $pres->fetch_assoc();
    }
    $pstmt->close();
}

if (!$product) {
    // produk tidak ditemukan
    header("Location: produk.php");
    exit;
}

// Ambil varian untuk produk ini (ukuran, warna, stok, harga_override, varian_id)
$variants = [];
$vstmt = $conn->prepare("SELECT varian_id, ukuran, warna, stok, harga_override FROM produk_varian WHERE produk_id = ? ORDER BY varian_id ASC");
if ($vstmt) {
    $vstmt->bind_param("i", $produk_id);
    $vstmt->execute();
    $vres = $vstmt->get_result();
    while ($v = $vres->fetch_assoc()) {
        $variants[] = $v;
    }
    $vstmt->close();
}

// Ambil gallery images: jika kolom produk.gambar mengandung satu path, kita bisa dukung multiple dengan separator (opsional).
// Untuk saat ini, jika hanya satu gambar, buat array dengan 1 elemen.
$gallery = [];
$mainImage = trim($product['gambar'] ?? '');
if ($mainImage !== '') {
    // jika kamu menggunakan format "img1.jpg;img2.jpg" bisa explode(';')
    if (strpos($mainImage, ';') !== false) {
        $parts = explode(';', $mainImage);
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '') $gallery[] = $p;
        }
    } else {
        $gallery[] = $mainImage;
    }
}
// fallback placeholder jika kosong
if (empty($gallery)) {
    $gallery[] = 'https://via.placeholder.com/800x600?text=No+Image';
}

// Produk terkait (ambil beberapa produk lain)
$related = [];
$rstmt = $conn->prepare("SELECT produk_id, nama_produk, gambar, harga FROM produk WHERE produk_id != ? ORDER BY created_at DESC LIMIT 4");
if ($rstmt) {
    $rstmt->bind_param("i", $produk_id);
    $rstmt->execute();
    $rres = $rstmt->get_result();
    while ($r = $rres->fetch_assoc()) $related[] = $r;
    $rstmt->close();
}

// Tutup koneksi (akan digunakan lagi oleh add_to_cart jika dipanggil)
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= htmlspecialchars($product['nama_produk'], ENT_QUOTES, 'UTF-8') ?> - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; }
    html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; }
    .glass { background: rgba(17,24,39,0.7); backdrop-filter: blur(6px); }
    .thumb { cursor: pointer; transition: transform .12s; }
    .thumb:hover { transform: scale(1.03); }
  </style>
</head>
<body class="bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">

  <!-- Navbar (sama style) -->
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
        <form action="produk.php" method="GET" class="w-full">
          <div class="relative">
            <input type="text" name="q" placeholder="Cari produk..." class="w-full rounded-full py-2 px-4 pl-10 bg-gray-800 border border-gray-700 text-gray-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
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

  <!-- Main -->
  <main class="pt-28 pb-16">
    <div class="max-w-6xl mx-auto px-4">

      <!-- Breadcrumb -->
      <nav class="text-sm text-gray-400 mb-4" aria-label="Breadcrumb">
        <a href="dashboard.php" class="hover:underline">Beranda</a> &raquo;
        <a href="produk.php" class="hover:underline">Produk</a> &raquo;
        <span class="text-gray-200"><?= htmlspecialchars($product['nama_produk'], ENT_QUOTES, 'UTF-8') ?></span>
      </nav>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-start">
        <!-- Galeri -->
        <div>
          <div class="bg-gray-900/80 border border-gray-700 rounded-xl overflow-hidden">
            <div id="mainImageWrap" class="aspect-[4/3] bg-gray-800 flex items-center justify-center overflow-hidden">
<img id="mainImage" 
     src="<?= htmlspecialchars('../uploads/products/' . $gallery[0], ENT_QUOTES, 'UTF-8') ?>" 
     alt="Gambar <?= htmlspecialchars($product['nama_produk'], ENT_QUOTES, 'UTF-8') ?>" 
     class="object-contain w-full h-full">
            </div>
            <?php if (count($gallery) > 1): ?>
              <div class="p-3 flex gap-3 overflow-x-auto">
                <?php foreach ($gallery as $g): ?>
                  <div class="w-20 h-20 flex-shrink-0 rounded overflow-hidden border border-gray-700 thumb" onclick="changeImage('<?= htmlspecialchars('../' . $g, ENT_QUOTES, 'UTF-8') ?>')">
onclick="changeImage('<?= htmlspecialchars('../uploads/products/' . $g, ENT_QUOTES, 'UTF-8') ?>')"
<img src="<?= htmlspecialchars('../uploads/products/' . $g, ENT_QUOTES, 'UTF-8') ?>" alt="thumb">
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Detail & aksi -->
        <div>
          <div class="bg-gray-900/80 border border-gray-700 rounded-xl p-6">
            <h1 class="text-2xl font-bold mb-2"><?= htmlspecialchars($product['nama_produk'], ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="text-gray-400 mb-4"><?= nl2br(htmlspecialchars($product['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8')) ?></p>

            <!-- Variants -->
            <?php if (empty($variants)): ?>
              <div class="text-sm text-yellow-300 mb-4">Produk ini belum memiliki varian. Silakan hubungi admin.</div>
            <?php else: ?>
              <div class="mb-4">
                <label class="block text-sm text-gray-300 mb-2 font-medium">Pilih Varian</label>
                <div class="grid grid-cols-2 gap-2" id="variantList">
                  <?php foreach ($variants as $idx => $v): 
                    // tentukan harga tampil
                    $display_price = $v['harga_override'] !== null ? $v['harga_override'] : $product['harga'];
                    $v_id = (int)$v['varian_id'];
                    $ukuran = htmlspecialchars($v['ukuran'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $warna = htmlspecialchars($v['warna'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $stok = (int)$v['stok'];
                  ?>
                    <label class="cursor-pointer">
                      <input type="radio" name="varian" value="<?= $v_id ?>" <?= $idx === 0 ? 'checked' : '' ?> class="sr-only variant-radio" data-price="<?= $display_price ?>" data-stock="<?= $stok ?>">
                      <div class="p-3 rounded-lg border border-gray-700 bg-gray-800 hover:bg-gray-700">
                        <div class="text-sm font-medium"><?= $ukuran ?> · <?= $warna ?></div>
                        <div class="text-xs text-gray-400 mt-1">Stok: <span class="variant-stock"><?= $stok ?></span></div>
                        <div class="text-sm font-semibold mt-2">Rp <?= number_format($display_price, 0, ',', '.') ?></div>
                      </div>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>

            <!-- Price & qty -->
            <div class="flex items-center gap-4 mb-4">
              <div>
                <div class="text-sm text-gray-400">Harga</div>
                <div id="displayPrice" class="text-2xl font-bold">Rp <?= number_format(($variants[0]['harga_override'] ?? null) !== null ? $variants[0]['harga_override'] : $product['harga'], 0, ',', '.') ?></div>
              </div>

              <div class="ml-auto">
                <label class="text-sm text-gray-300 block mb-1">Jumlah</label>
                <div class="flex items-center gap-2">
                  <button type="button" onclick="decrementQty()" class="px-3 py-1 rounded bg-gray-800">-</button>
                  <input id="qtyInput" type="number" value="1" min="1" class="w-16 text-center bg-gray-800 border border-gray-700 rounded px-2 py-1">
                  <button type="button" onclick="incrementQty()" class="px-3 py-1 rounded bg-gray-800">+</button>
                </div>
                <div class="text-xs text-gray-400 mt-1">Stok tersedia: <span id="stokNow"><?= (int)($variants[0]['stok'] ?? 0) ?></span></div>
              </div>
            </div>

            <!-- Add to cart -->
            <form id="addToCartForm" action="add_to_cart.php" method="POST" class="flex gap-3">
              <input type="hidden" name="varian_id" id="formVarianId" value="<?= (int)($variants[0]['varian_id'] ?? 0) ?>">
              <input type="hidden" name="jumlah" id="formJumlah" value="1">
              <button type="submit" class="px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white font-semibold">Tambah ke Keranjang</button>
              <!-- <a href="checkout.php?buy_now=1" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold">Beli Sekarang</a> -->
            </form>

          </div>

          <!-- About & Ulasan (placeholder) -->
          <!-- <div class="mt-6 grid grid-cols-1 gap-4">
            <div class="bg-gray-900/80 border border-gray-700 rounded-xl p-4">
              <h4 class="font-semibold mb-2">Tentang Produk</h4>
              <p class="text-sm text-gray-300">Informasi detail tentang produk, perawatan kain, dan ukuran dapat ditampilkan di sini. Jika ingin menambahkan spesifikasi lebih lengkap (bahan, berat, ukuran), beri tahu saya — aku tambahkan field di DB.</p>
            </div>

            <div class="bg-gray-900/80 border border-gray-700 rounded-xl p-4">
              <h4 class="font-semibold mb-2">Ulasan Pelanggan</h4>
              <p class="text-sm text-gray-400 mb-3">Belum ada ulasan untuk produk ini.</p>
              <p class="text-xs text-gray-500">Fitur ulasan dapat ditambahkan dengan tabel `reviews` berisi (review_id, produk_id, user_id, rating, komentar, created_at).</p>
            </div>
          </div> -->

        </div>
      </div>

      <!-- Produk Terkait -->
      <?php if (!empty($related)): ?>
      <section class="mt-10">
        <h3 class="text-xl font-semibold mb-4">Produk Terkait</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
          <?php foreach ($related as $r): 
            $r_id = (int)$r['produk_id'];
            $r_name = htmlspecialchars($r['nama_produk'], ENT_QUOTES, 'UTF-8');
            $r_img = htmlspecialchars($r['gambar'] ?? '', ENT_QUOTES, 'UTF-8');
            $r_price = (int)$r['harga'];
          ?>
            <div class="bg-gray-900/80 border border-gray-700 rounded-lg overflow-hidden">
              <div class="aspect-[4/3] bg-gray-800">
<img src="<?= ($r_img !== '') 
    ? '../uploads/products/' . $r_img 
    : 'https://via.placeholder.com/320x240?text=No+Image' ?>" 
     alt="<?= $r_name ?>" 
     class="object-cover w-full h-full">
              </div>
              <div class="p-3">
                <div class="font-semibold"><?= $r_name ?></div>
                <div class="text-sm text-gray-400 mt-1">Rp <?= number_format($r_price,0,',','.') ?></div>
                <div class="mt-3 flex gap-2">
                  <a href="produk_detail.php?produk_id=<?= $r_id ?>" class="px-3 py-1 rounded bg-gray-800 hover:bg-gray-700 text-sm">Lihat</a>
                  <a href="produk_detail.php?produk_id=<?= $r_id ?>" class="px-3 py-1 rounded bg-yellow-600 hover:bg-yellow-700 text-sm">Pilih Varian</a>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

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
  // image change
  function changeImage(src) {
    const main = document.getElementById('mainImage');
    main.src = src;
  }

  // variant selection -> update price and stock and hidden input varian_id
  function updateVariantInfo() {
    const radios = document.querySelectorAll('.variant-radio');
    let selected = null;
    radios.forEach(r => {
      if (r.checked) selected = r;
    });
    if (!selected) return;
    const price = selected.dataset.price;
    const stock = selected.dataset.stock;
    const parent = selected.closest('label');
    // update price display (format number with thousands)
    const priceEl = document.getElementById('displayPrice');
    priceEl.innerText = 'Rp ' + Number(price).toLocaleString('id-ID');

    // update stock
    document.getElementById('stokNow').innerText = stock;
    // update hidden form varian id
    // find value by traversing to radio value
    let varianId = selected.value;
    document.getElementById('formVarianId').value = varianId;
  }

  // bind radio change
  document.querySelectorAll('.variant-radio').forEach(r => r.addEventListener('change', updateVariantInfo));

  // init
  updateVariantInfo();

  // qty helpers
  function incrementQty() {
    const q = document.getElementById('qtyInput');
    const stock = parseInt(document.getElementById('stokNow').innerText || '0', 10);
    let val = parseInt(q.value || '1', 10);
    if (val < stock) {
      q.value = val + 1;
    }
    document.getElementById('formJumlah').value = q.value;
  }
  function decrementQty() {
    const q = document.getElementById('qtyInput');
    let val = parseInt(q.value || '1', 10);
    if (val > 1) q.value = val - 1;
    document.getElementById('formJumlah').value = q.value;
  }

  // sync qty input on manual change
  document.getElementById('qtyInput').addEventListener('input', function(){
    let v = parseInt(this.value || '1', 10);
    if (isNaN(v) || v < 1) v = 1;
    const stock = parseInt(document.getElementById('stokNow').innerText || '0', 10);
    if (v > stock) v = stock;
    this.value = v;
    document.getElementById('formJumlah').value = v;
  });

  // close profile menu if click outside
  document.addEventListener('click', function(e) {
    const menu = document.getElementById('profileMenu');
    const btn = menu ? menu.previousElementSibling : null;
    if (!menu || !btn) return;
    if (!menu.contains(e.target) && !btn.contains(e.target)) {
      menu.classList.add('hidden');
    }
  });

  // prevent add to cart if stok 0
  document.getElementById('addToCartForm').addEventListener('submit', function(e) {
    const stok = parseInt(document.getElementById('stokNow').innerText || '0', 10);
    const qty = parseInt(document.getElementById('qtyInput').value || '1', 10);
    if (stok <= 0) {
      e.preventDefault();
      alert('Stok varian ini kosong. Silakan pilih varian lain atau hubungi admin.');
    } else if (qty > stok) {
      e.preventDefault();
      alert('Jumlah melebihi stok yang tersedia.');
    } else {
      // form will submit to add_to_cart.php
    }
  });
</script>

</body>
</html>
