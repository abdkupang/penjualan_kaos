<?php
session_start();
require_once '../conn.php';

// Pastikan user login
if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = "Silakan login terlebih dahulu.";
    header("Location: ../login.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$nama_pengguna = $_SESSION['nama'] ?? 'Pelanggan';

// navbar variables
$search = $_GET['q'] ?? '';
$cart_count = 0;
$kc = $conn->prepare("SELECT COUNT(*) AS cnt FROM keranjang WHERE user_id = ?");
if ($kc) {
    $kc->bind_param("i", $user_id);
    $kc->execute();
    $rkc = $kc->get_result();
    if ($rkc && $rk = $rkc->fetch_assoc()) $cart_count = (int)$rk['cnt'];
    $kc->close();
}

// Flash messages
$flashError = $_SESSION['error'] ?? '';
$flashSuccess = $_SESSION['success'] ?? '';
unset($_SESSION['error'], $_SESSION['success']);

// HANDLE POST actions: add, edit, delete, set_default
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // common sanitize
    $nama_penerima = trim($_POST['nama_penerima'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $kota = trim($_POST['kota'] ?? '');
    $provinsi = trim($_POST['provinsi'] ?? '');
    $kode_pos = trim($_POST['kode_pos'] ?? '');
    $is_default = isset($_POST['is_default']) && ($_POST['is_default'] == '1') ? 1 : 0;

    if ($action === 'add') {
        if ($nama_penerima === '' || $alamat === '') {
            $_SESSION['error'] = "Nama penerima dan alamat wajib diisi.";
            header("Location: alamat.php");
            exit;
        }

        // if new address is default, reset others
        if ($is_default) {
            $u0 = $conn->prepare("UPDATE alamat_pengiriman SET is_default = 0 WHERE user_id = ?");
            if ($u0) { $u0->bind_param("i", $user_id); $u0->execute(); $u0->close(); }
        }

        $ins = $conn->prepare("INSERT INTO alamat_pengiriman (user_id, nama_penerima, phone, alamat, kota, provinsi, kode_pos, is_default, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        if (!$ins) {
            $_SESSION['error'] = "Gagal menyiapkan query: " . $conn->error;
            header("Location: alamat.php");
            exit;
        }
        $ins->bind_param("isssssis", $user_id, $nama_penerima, $phone, $alamat, $kota, $provinsi, $kode_pos, $is_default);
        if ($ins->execute()) {
            $_SESSION['success'] = "Alamat berhasil ditambahkan.";
        } else {
            $_SESSION['error'] = "Gagal menambahkan alamat: " . $ins->error;
        }
        $ins->close();
        header("Location: alamat.php");
        exit;
    }

    if ($action === 'edit') {
        $alamat_id = (int)($_POST['alamat_id'] ?? 0);
        if ($alamat_id <= 0) {
            $_SESSION['error'] = "Alamat tidak valid.";
            header("Location: alamat.php");
            exit;
        }
        if ($nama_penerima === '' || $alamat === '') {
            $_SESSION['error'] = "Nama penerima dan alamat wajib diisi.";
            header("Location: alamat.php");
            exit;
        }

        // pastikan alamat milik user
        $chk = $conn->prepare("SELECT alamat_id FROM alamat_pengiriman WHERE alamat_id = ? AND user_id = ? LIMIT 1");
        $chk->bind_param("ii", $alamat_id, $user_id);
        $chk->execute();
        $cres = $chk->get_result();
        if (!$cres || $cres->num_rows === 0) {
            $_SESSION['error'] = "Alamat tidak ditemukan atau bukan milik Anda.";
            $chk->close();
            header("Location: alamat.php");
            exit;
        }
        $chk->close();

        if ($is_default) {
            $u0 = $conn->prepare("UPDATE alamat_pengiriman SET is_default = 0 WHERE user_id = ?");
            if ($u0) { $u0->bind_param("i", $user_id); $u0->execute(); $u0->close(); }
        }

        $up = $conn->prepare("UPDATE alamat_pengiriman SET nama_penerima = ?, phone = ?, alamat = ?, kota = ?, provinsi = ?, kode_pos = ?, is_default = ?, created_at = created_at WHERE alamat_id = ? AND user_id = ?");
        if (!$up) {
            $_SESSION['error'] = "Gagal menyiapkan query update: " . $conn->error;
            header("Location: alamat.php");
            exit;
        }
        $up->bind_param("sssssisii", $nama_penerima, $phone, $alamat, $kota, $provinsi, $kode_pos, $is_default, $alamat_id, $user_id);
        if ($up->execute()) {
            $_SESSION['success'] = "Alamat berhasil diperbarui.";
        } else {
            $_SESSION['error'] = "Gagal memperbarui alamat: " . $up->error;
        }
        $up->close();
        header("Location: alamat.php");
        exit;
    }

    if ($action === 'delete') {
        $alamat_id = (int)($_POST['alamat_id'] ?? 0);
        if ($alamat_id <= 0) {
            $_SESSION['error'] = "Alamat tidak valid.";
            header("Location: alamat.php");
            exit;
        }
        // pastikan milik user
        $chk = $conn->prepare("SELECT is_default FROM alamat_pengiriman WHERE alamat_id = ? AND user_id = ? LIMIT 1");
        $chk->bind_param("ii", $alamat_id, $user_id);
        $chk->execute();
        $cres = $chk->get_result();
        if (!$cres || $cres->num_rows === 0) {
            $_SESSION['error'] = "Alamat tidak ditemukan atau bukan milik Anda.";
            $chk->close();
            header("Location: alamat.php");
            exit;
        }
        $row = $cres->fetch_assoc();
        $was_default = (int)$row['is_default'];
        $chk->close();

        $del = $conn->prepare("DELETE FROM alamat_pengiriman WHERE alamat_id = ? AND user_id = ?");
        $del->bind_param("ii", $alamat_id, $user_id);
        if ($del->execute()) {
            // jika alamat yang dihapus adalah default, tidak otomatis set default lain (biarkan kosong)
            $_SESSION['success'] = "Alamat berhasil dihapus.";
        } else {
            $_SESSION['error'] = "Gagal menghapus alamat: " . $del->error;
        }
        $del->close();
        header("Location: alamat.php");
        exit;
    }

    if ($action === 'set_default') {
        $alamat_id = (int)($_POST['alamat_id'] ?? 0);
        if ($alamat_id <= 0) {
            $_SESSION['error'] = "Alamat tidak valid.";
            header("Location: alamat.php");
            exit;
        }
        // pastikan milik user
        $chk = $conn->prepare("SELECT alamat_id FROM alamat_pengiriman WHERE alamat_id = ? AND user_id = ? LIMIT 1");
        $chk->bind_param("ii", $alamat_id, $user_id);
        $chk->execute();
        $cres = $chk->get_result();
        if (!$cres || $cres->num_rows === 0) {
            $_SESSION['error'] = "Alamat tidak ditemukan atau bukan milik Anda.";
            $chk->close();
            header("Location: alamat.php");
            exit;
        }
        $chk->close();

        // Reset semua dan set satu alamat ke default
        $u0 = $conn->prepare("UPDATE alamat_pengiriman SET is_default = 0 WHERE user_id = ?");
        if ($u0) { $u0->bind_param("i", $user_id); $u0->execute(); $u0->close(); }

        $u1 = $conn->prepare("UPDATE alamat_pengiriman SET is_default = 1 WHERE alamat_id = ? AND user_id = ?");
        $u1->bind_param("ii", $alamat_id, $user_id);
        if ($u1->execute()) {
            $_SESSION['success'] = "Berhasil menjadikan alamat sebagai default.";
        } else {
            $_SESSION['error'] = "Gagal set default: " . $u1->error;
        }
        $u1->close();
        header("Location: alamat.php");
        exit;
    }

    // jika unknown action
    $_SESSION['error'] = "Aksi tidak dikenal.";
    header("Location: alamat.php");
    exit;
}

// Ambil semua alamat user
$addresses = [];
$s = $conn->prepare("SELECT alamat_id, nama_penerima, phone, alamat, kota, provinsi, kode_pos, is_default, created_at FROM alamat_pengiriman WHERE user_id = ? ORDER BY is_default DESC, created_at DESC");
if ($s) {
    $s->bind_param("i", $user_id);
    $s->execute();
    $res = $s->get_result();
    while ($r = $res->fetch_assoc()) {
        $addresses[] = $r;
    }
    $s->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Alamat Pengiriman - Penjualan Kaos</title>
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

  <main class="pt-28 pb-16">
    <div class="max-w-4xl mx-auto px-4">
      <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold">Alamat Pengiriman</h1>
        <button onclick="openAddModal()" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">Tambah Alamat Baru</button>
      </div>

      <?php if ($flashError): ?>
        <div class="mb-4 p-3 rounded-lg bg-red-700 text-white"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if ($flashSuccess): ?>
        <div class="mb-4 p-3 rounded-lg bg-green-600 text-white"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <?php if (empty($addresses)): ?>
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-6 text-center">
          <p class="text-gray-300 mb-3">Belum ada alamat pengiriman.</p>
          <button onclick="openAddModal()" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">Tambah Sekarang</button>
        </div>
      <?php else: ?>
        <div class="space-y-4">
          <?php foreach ($addresses as $addr): 
            $aid = (int)$addr['alamat_id'];
            $name = htmlspecialchars($addr['nama_penerima'], ENT_QUOTES, 'UTF-8');
            $phone = htmlspecialchars($addr['phone'] ?? '-', ENT_QUOTES, 'UTF-8');
            $alamat_txt = nl2br(htmlspecialchars($addr['alamat'], ENT_QUOTES, 'UTF-8'));
            $kota = htmlspecialchars($addr['kota'] ?? '-', ENT_QUOTES, 'UTF-8');
            $prov = htmlspecialchars($addr['provinsi'] ?? '-', ENT_QUOTES, 'UTF-8');
            $kodepos = htmlspecialchars($addr['kode_pos'] ?? '-', ENT_QUOTES, 'UTF-8');
            $is_def = (int)$addr['is_default'];
          ?>
          <div class="glass border border-gray-700 rounded-lg p-4">
            <div class="flex items-start justify-between gap-4">
              <div>
                <div class="font-semibold text-white"><?= $name ?> <?php if ($is_def): ?><span class="ml-2 inline-block px-2 py-0.5 text-xs rounded bg-green-600 text-white">Default</span><?php endif; ?></div>
                <div class="text-sm text-gray-300 mt-1"><?= $alamat_txt ?></div>
                <div class="text-sm text-gray-300 mt-1"><?= $kota ?>, <?= $prov ?> — <?= $kodepos ?></div>
                <div class="text-sm text-gray-300 mt-1">Tel: <?= $phone ?></div>
              </div>

              <div class="text-right flex flex-col items-end gap-2">
                <?php if (!$is_def): ?>
                  <form method="POST" action="alamat.php" onsubmit="return confirm('Jadikan alamat ini sebagai default?')">
                    <input type="hidden" name="action" value="set_default">
                    <input type="hidden" name="alamat_id" value="<?= $aid ?>">
                    <button type="submit" class="px-3 py-1 rounded bg-green-600 hover:bg-green-700 text-white text-sm">Jadikan Default</button>
                  </form>
                <?php endif; ?>

                <div class="flex gap-2">
                  <button onclick="openEditModal(<?= $aid ?>)" class="px-3 py-1 rounded bg-gray-800 hover:bg-gray-700 text-white text-sm">Edit</button>

                  <form method="POST" action="alamat.php" onsubmit="return confirm('Hapus alamat ini?')">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="alamat_id" value="<?= $aid ?>">
                    <button type="submit" class="px-3 py-1 rounded bg-red-600 hover:bg-red-700 text-white text-sm">Hapus</button>
                  </form>
                </div>
              </div>
            </div>
          </div>

          <!-- Data untuk JS edit modal (disembunyikan) -->
          <script type="application/json" id="addr-data-<?= $aid ?>">
            <?= json_encode([
              'alamat_id' => $aid,
              'nama_penerima' => $addr['nama_penerima'],
              'phone' => $addr['phone'],
              'alamat' => $addr['alamat'],
              'kota' => $addr['kota'],
              'provinsi' => $addr['provinsi'],
              'kode_pos' => $addr['kode_pos'],
              'is_default' => $addr['is_default']
            ], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>
          </script>

          <?php endforeach; ?>
        </div>
      <?php endif; ?>

    </div>
  </main>

  <!-- Add Modal -->
  <div id="modal_add" class="fixed inset-0 z-50 hidden items-center justify-center">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeAddModal()"></div>
    <div class="relative max-w-2xl w-full mx-4">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Tambah Alamat Baru</div>
          <button onclick="closeAddModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form method="POST" action="alamat.php" class="p-4 space-y-3">
          <input type="hidden" name="action" value="add">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Nama Penerima</label>
            <input name="nama_penerima" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Telepon</label>
            <input name="phone" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100" placeholder="0812xxxx">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Alamat</label>
            <textarea name="alamat" required rows="3" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100"></textarea>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
            <input name="kota" placeholder="Kota" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            <input name="provinsi" placeholder="Provinsi" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            <input name="kode_pos" placeholder="Kode Pos" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div class="flex items-center gap-2">
            <input type="checkbox" id="add_is_default" name="is_default" value="1" class="h-4 w-4">
            <label for="add_is_default" class="text-sm text-gray-300">Jadikan alamat default</label>
          </div>

          <div class="flex justify-end gap-2">
            <button type="button" onclick="closeAddModal()" class="px-4 py-2 rounded bg-gray-700 hover:bg-gray-600 text-white">Batal</button>
            <button type="submit" class="px-4 py-2 rounded bg-blue-600 hover:bg-blue-700 text-white">Simpan</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Edit Modal -->
  <div id="modal_edit" class="fixed inset-0 z-50 hidden items-center justify-center">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeEditModal()"></div>
    <div class="relative max-w-2xl w-full mx-4">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Edit Alamat</div>
          <button onclick="closeEditModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form id="form_edit" method="POST" action="alamat.php" class="p-4 space-y-3">
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="alamat_id" id="edit_alamat_id" value="">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Nama Penerima</label>
            <input name="nama_penerima" id="edit_nama" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Telepon</label>
            <input name="phone" id="edit_phone" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100" placeholder="0812xxxx">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Alamat</label>
            <textarea name="alamat" id="edit_alamat" required rows="3" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100"></textarea>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
            <input name="kota" id="edit_kota" placeholder="Kota" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            <input name="provinsi" id="edit_provinsi" placeholder="Provinsi" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            <input name="kode_pos" id="edit_kodepos" placeholder="Kode Pos" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div class="flex items-center gap-2">
            <input type="checkbox" id="edit_is_default" name="is_default" value="1" class="h-4 w-4">
            <label for="edit_is_default" class="text-sm text-gray-300">Jadikan alamat default</label>
          </div>

          <div class="flex justify-end gap-2">
            <button type="button" onclick="closeEditModal()" class="px-4 py-2 rounded bg-gray-700 hover:bg-gray-600 text-white">Batal</button>
            <button type="submit" class="px-4 py-2 rounded bg-blue-600 hover:bg-blue-700 text-white">Simpan Perubahan</button>
          </div>
        </form>
      </div>
    </div>
  </div>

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
  // Modal controls
  function openAddModal() {
    const m = document.getElementById('modal_add');
    if (!m) return;
    m.classList.remove('hidden'); m.style.display = 'flex';
  }
  function closeAddModal() {
    const m = document.getElementById('modal_add');
    if (!m) return;
    m.classList.add('hidden'); m.style.display = 'none';
    // reset form
    m.querySelector('form').reset();
  }

  function openEditModal(id) {
    const dataEl = document.getElementById('addr-data-' + id);
    if (!dataEl) return;
    let data;
    try { data = JSON.parse(dataEl.textContent); } catch (e) { console.error(e); return; }
    document.getElementById('edit_alamat_id').value = data.alamat_id;
    document.getElementById('edit_nama').value = data.nama_penerima || '';
    document.getElementById('edit_phone').value = data.phone || '';
    document.getElementById('edit_alamat').value = data.alamat || '';
    document.getElementById('edit_kota').value = data.kota || '';
    document.getElementById('edit_provinsi').value = data.provinsi || '';
    document.getElementById('edit_kodepos').value = data.kode_pos || '';
    document.getElementById('edit_is_default').checked = data.is_default == 1;

    const m = document.getElementById('modal_edit');
    m.classList.remove('hidden'); m.style.display = 'flex';
  }
  function closeEditModal() {
    const m = document.getElementById('modal_edit');
    if (!m) return;
    m.classList.add('hidden'); m.style.display = 'none';
    // reset form
    document.getElementById('form_edit').reset();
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

  // tutup modal dengan ESC
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeAddModal();
      closeEditModal();
    }
  });
</script>
</body>
</html>
