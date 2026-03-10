<?php
session_start();
require_once '../conn.php';

// User harus login
if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = "Silakan login terlebih dahulu.";
    header("Location: ../login.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$nama_pengguna = $_SESSION['nama'] ?? 'Pelanggan';

// Ambil flash messages
$flashError = $_SESSION['error'] ?? '';
$flashSuccess = $_SESSION['success'] ?? '';
unset($_SESSION['error'], $_SESSION['success']);

// Handler untuk aksi POST: update, remove
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---- Update quantities (bulk) ----
    if ($action === 'update') {
        $qtys = $_POST['qty'] ?? [];
        $errors = [];
        foreach ($qtys as $kId => $q) {
            $kId = (int)$kId;
            $q = (int)$q;
            if ($q < 1) $q = 1;

            // ambil stok varian
            $vstmt = $conn->prepare("SELECT pv.stok FROM keranjang k JOIN produk_varian pv ON pv.varian_id = k.varian_id WHERE k.keranjang_id = ? AND k.user_id = ? LIMIT 1");
            if (!$vstmt) { $errors[] = "Query gagal (stok)."; continue; }
            $vstmt->bind_param("ii", $kId, $user_id);
            $vstmt->execute();
            $vres = $vstmt->get_result();
            if ($vres && $row = $vres->fetch_assoc()) {
                $stok = (int)$row['stok'];
                if ($q > $stok) $q = $stok; // batasi pada stok
                // update keranjang
                $ust = $conn->prepare("UPDATE keranjang SET jumlah = ? WHERE keranjang_id = ? AND user_id = ?");
                if ($ust) {
                    $ust->bind_param("iii", $q, $kId, $user_id);
                    $ust->execute();
                    $ust->close();
                } else {
                    $errors[] = "Gagal update keranjang (id={$kId}).";
                }
            } else {
                $errors[] = "Item keranjang tidak ditemukan (id={$kId}).";
            }
            $vstmt->close();
        }

        if (empty($errors)) {
            $_SESSION['success'] = "Keranjang berhasil diperbarui.";
        } else {
            $_SESSION['error'] = implode(' ', $errors);
        }
        header("Location: keranjang.php");
        exit;
    }

    // ---- Remove item ----
    if ($action === 'remove') {
        $keranjang_id = (int)($_POST['keranjang_id'] ?? 0);
        if ($keranjang_id <= 0) {
            $_SESSION['error'] = "Item tidak valid.";
            header("Location: keranjang.php");
            exit;
        }
        $d = $conn->prepare("DELETE FROM keranjang WHERE keranjang_id = ? AND user_id = ?");
        if ($d) {
            $d->bind_param("ii", $keranjang_id, $user_id);
            if ($d->execute()) {
                $_SESSION['success'] = "Item berhasil dihapus dari keranjang.";
            } else {
                $_SESSION['error'] = "Gagal menghapus item.";
            }
            $d->close();
        } else {
            $_SESSION['error'] = "Query error.";
        }
        header("Location: keranjang.php");
        exit;
    }
}

// Ambil isi keranjang untuk ditampilkan
$items = [];
$cartStmt = $conn->prepare("
    SELECT k.keranjang_id, k.varian_id, k.jumlah,
           p.produk_id, p.nama_produk, p.gambar, p.harga AS produk_harga,
           pv.ukuran, pv.warna, pv.harga_override, pv.stok
    FROM keranjang k
    JOIN produk_varian pv ON pv.varian_id = k.varian_id
    JOIN produk p ON p.produk_id = pv.produk_id
    WHERE k.user_id = ?
    ORDER BY k.created_at DESC
");
if ($cartStmt) {
    $cartStmt->bind_param("i", $user_id);
    $cartStmt->execute();
    $cres = $cartStmt->get_result();
    while ($row = $cres->fetch_assoc()) {
        $price = ($row['harga_override'] !== null) ? (float)$row['harga_override'] : (float)$row['produk_harga'];
        $subtotal = $price * (int)$row['jumlah'];
        $row['display_price'] = $price;
        $row['subtotal'] = $subtotal;
        $items[] = $row;
    }
    $cartStmt->close();
}

$total = 0;
foreach ($items as $it) $total += $it['subtotal'];

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Keranjang - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; }
    html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; }
    .glass { background: rgba(17,24,39,0.7); backdrop-filter: blur(6px); }
  </style>
</head>
<body class="bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">

  <!-- Navbar (sama tema sebelumnya) -->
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
          <span class="ml-2 inline-flex items-center justify-center px-2 py-0.5 text-xs font-medium rounded-full bg-green-600 text-white"><?= count($items) ?></span>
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
      <h1 class="text-2xl font-bold mb-4">Keranjang Belanja</h1>

      <?php if ($flashError): ?>
        <div class="mb-4 p-3 rounded-lg bg-red-700 text-white"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if ($flashSuccess): ?>
        <div class="mb-4 p-3 rounded-lg bg-green-600 text-white"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <?php if (empty($items)): ?>
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-8 text-center">
          <p class="text-gray-300 mb-3">Keranjang Anda kosong.</p>
          <a href="produk.php" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">Belanja Sekarang</a>
        </div>
      <?php else: ?>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- list items -->
        <div class="lg:col-span-2 space-y-4">
          <form method="POST" action="keranjang.php" id="updateCartForm">
            <input type="hidden" name="action" value="update">
            <?php foreach ($items as $it):
              $keranjang_id = (int)$it['keranjang_id'];
              $nama_produk = htmlspecialchars($it['nama_produk'], ENT_QUOTES, 'UTF-8');
              $gambar = htmlspecialchars($it['gambar'] ?? '', ENT_QUOTES, 'UTF-8');
              $ukuran = htmlspecialchars($it['ukuran'] ?? '-', ENT_QUOTES, 'UTF-8');
              $warna = htmlspecialchars($it['warna'] ?? '-', ENT_QUOTES, 'UTF-8');
              $stok = (int)$it['stok'];
              $jumlah = (int)$it['jumlah'];
              $price = (float)$it['display_price'];
              $subtotal = (float)$it['subtotal'];
            ?>
<div class="bg-gray-900/80 border border-gray-700 rounded-lg p-4 flex gap-4 items-center">
  
  <!-- checkbox pilih item -->
  <input 
    type="checkbox"
    name="checkout_items[]"
    value="<?= $keranjang_id ?>"
    class="w-5 h-5 accent-green-600"
    form="checkoutForm"
  >
<img src="<?= ($gambar !== '') 
    ? '../uploads/products/' . $gambar 
    : 'https://via.placeholder.com/150x120?text=No+Image' ?>" 
     alt="<?= $nama_produk ?>" 
     class="w-28 h-20 object-cover rounded">
              <div class="flex-1">
                <div class="flex items-start justify-between gap-4">
                  <div>
                    <div class="font-semibold"><?= $nama_produk ?></div>
                    <div class="text-sm text-gray-400"><?= $ukuran ?> · <?= $warna ?></div>
                    <div class="text-sm text-gray-400 mt-1">Rp <?= number_format($price,0,',','.') ?></div>
                  </div>
                  <div class="text-right">
                    <div class="text-sm text-gray-400">Subtotal</div>
                    <div class="font-semibold">Rp <?= number_format($subtotal,0,',','.') ?></div>
                  </div>
                </div>

                <div class="mt-3 flex items-center gap-3">
                  <div class="flex items-center gap-2">
                    <button type="button" onclick="changeQty(<?= $keranjang_id ?>, -1, <?= $stok ?>)" class="px-3 py-1 rounded bg-gray-800">-</button>
                    <input id="qty_<?= $keranjang_id ?>" type="number" name="qty[<?= $keranjang_id ?>]" value="<?= $jumlah ?>" min="1" max="<?= $stok ?>" class="w-20 text-center bg-gray-800 border border-gray-700 rounded px-2 py-1">
                    <button type="button" onclick="changeQty(<?= $keranjang_id ?>, 1, <?= $stok ?>)" class="px-3 py-1 rounded bg-gray-800">+</button>
                    <div class="text-xs text-gray-400 ml-2">Stok: <?= $stok ?></div>
                  </div>

                  <div class="ml-auto flex items-center gap-2">
                    <!-- remove button: tidak menggunakan nested form; pakai JS untuk submit POST -->
                    <button type="button" onclick="removeItem(<?= $keranjang_id ?>)" class="px-3 py-1 rounded bg-red-600 hover:bg-red-700 text-white text-sm">Hapus</button>
                  </div>
                </div>
              </div>
            </div>
            <?php endforeach; ?>

            <div class="mt-4 flex justify-end">
              <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">Perbarui Keranjang</button>
            </div>
          </form>
        </div>

        <!-- ringkasan & checkout -->
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-6">
          <h3 class="font-semibold text-lg mb-4">Ringkasan Pesanan</h3>
          <div class="flex justify-between text-sm text-gray-400 mb-2">
            <div>Sub total</div>
            <div>Rp <?= number_format($total,0,',','.') ?></div>
          </div>
          <div class="flex justify-between text-sm text-gray-400 mb-4">
            <div>Estimasi Ongkir</div>
            <div>Rp 0</div>
          </div>
          <div class="flex justify-between font-bold text-lg mb-4">
            <div>Total</div>
            <div>Rp <?= number_format($total,0,',','.') ?></div>
          </div>

          <!-- Checkout diarahkan ke halaman checkout.php -->
<form method="POST" action="checkout.php" id="checkoutForm">
            <label class="text-sm text-gray-300">Catatan (opsional)</label>
            <textarea name="catatan" rows="3" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-sm text-gray-100 mb-4" placeholder="Contoh: Kirim sebelum jam 12..."></textarea>

            <!-- Option: pilih alamat jika ingin, else checkout tanpa alamat (NULL) -->
            <div class="mb-3">
              <label class="text-sm text-gray-300">Pilih Alamat Pengiriman (opsional)</label>
              <select name="alamat_id" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-sm text-gray-100">
                <option value="">-- Gunakan Nanti / Tidak Ditetapkan --</option>
                <?php
                // load alamat user
                $aStmt = $conn->prepare("SELECT alamat_id, nama_penerima, alamat FROM alamat_pengiriman WHERE user_id = ? ORDER BY is_default DESC, created_at DESC");
                if ($aStmt) {
                    $aStmt->bind_param("i", $user_id);
                    $aStmt->execute();
                    $ares = $aStmt->get_result();
                    while ($ar = $ares->fetch_assoc()) {
                        echo '<option value="' . (int)$ar['alamat_id'] . '">' . htmlspecialchars($ar['nama_penerima'] . ' — ' . substr($ar['alamat'],0,50), ENT_QUOTES, 'UTF-8') . '</option>';
                    }
                    $aStmt->close();
                }
                ?>
              </select>
            </div>

            <button type="submit" class="w-full px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white font-semibold">Checkout</button>
            <a href="produk.php" class="block text-center mt-3 text-sm text-gray-300 hover:underline">Tambahkan lebih banyak produk</a>
          </form>
        </div>

      </div>

      <?php endif; ?>

    </div>
  </main>

  <!-- Footer (sama seperti tema) -->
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
  // change qty buttons
  function changeQty(id, delta, stok) {
    const input = document.getElementById('qty_' + id);
    if (!input) return;
    let val = parseInt(input.value || '1', 10);
    val += delta;
    if (val < 1) val = 1;
    if (val > stok) val = stok;
    input.value = val;
  }

  // Remove item via dynamic form submit (avoids nested forms)
  function removeItem(keranjangId) {
    if (!confirm('Hapus item dari keranjang?')) return;
    // create form
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'keranjang.php';
    // action field
    const a = document.createElement('input');
    a.type = 'hidden';
    a.name = 'action';
    a.value = 'remove';
    form.appendChild(a);
    // keranjang_id field
    const k = document.createElement('input');
    k.type = 'hidden';
    k.name = 'keranjang_id';
    k.value = String(keranjangId);
    form.appendChild(k);
    document.body.appendChild(form);
    form.submit();
  }

  // close profile menu bila klik di luar
  document.addEventListener('click', function(e) {
    const menu = document.getElementById('profileMenu');
    const btn = menu ? menu.previousElementSibling : null;
    if (!menu || !btn) return;
    if (!menu.contains(e.target) && !btn.contains(e.target)) {
      menu.classList.add('hidden');
    }
  });
    document.getElementById('checkoutForm').addEventListener('submit', function (e) {
    const checked = document.querySelectorAll('input[name="checkout_items[]"]:checked');
    if (checked.length === 0) {
      e.preventDefault();
      alert('Silakan pilih minimal 1 item untuk checkout.');
    }
  });
</script>
</body>
</html>
