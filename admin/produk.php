<?php
session_start();
require_once '../conn.php';

// --- Proteksi: hanya admin ---
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header("Location: login.php");
  exit;
}

$admin_name = htmlspecialchars($_SESSION['nama'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

// Flash messages
$flashError = $_SESSION['error'] ?? '';
$flashSuccess = $_SESSION['success'] ?? '';
unset($_SESSION['error'], $_SESSION['success']);

// upload dir
$uploadDir = __DIR__ . '/../uploads/products';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

// --- Handle POST actions: add / edit / delete ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'add') {
    $nama_produk = trim($_POST['nama_produk'] ?? '');
    $sku = trim($_POST['sku'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $harga = trim($_POST['harga'] ?? '0');

    if ($nama_produk === '' || $harga === '') {
      $_SESSION['error'] = "Nama produk dan harga wajib diisi.";
      header("Location: produk.php"); exit;
    }

    // handle image (optional)
    $gambar_name = null;
    if (!empty($_FILES['gambar']['name'])) {
      $f = $_FILES['gambar'];
      if ($f['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($f['name'], PATHINFO_EXTENSION);
        $safe = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', pathinfo($f['name'], PATHINFO_FILENAME));
        $gambar_name = $safe . '-' . time() . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $uploadDir . '/' . $gambar_name)) {
          $_SESSION['error'] = "Gagal mengunggah gambar.";
          header("Location: produk.php"); exit;
        }
      }
    }

    $ins = $conn->prepare("INSERT INTO produk (nama_produk, sku, deskripsi, harga, gambar, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    if (!$ins) { $_SESSION['error'] = "Kesalahan DB: " . $conn->error; header("Location: produk.php"); exit; }
$ins->bind_param(
    "sssds",
    $nama_produk,
    $sku,
    $deskripsi,
    $harga,
    $gambar_name
);
    if ($ins->execute()) { $_SESSION['success'] = "Produk berhasil ditambahkan."; } else { $_SESSION['error'] = "Gagal menambahkan produk: " . $ins->error; }
    $ins->close(); header("Location: produk.php"); exit;
  }

  if ($action === 'edit') {
    $produk_id = (int)($_POST['produk_id'] ?? 0);
    $nama_produk = trim($_POST['nama_produk'] ?? '');
    $sku = trim($_POST['sku'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $harga = trim($_POST['harga'] ?? '0');

    if ($produk_id <= 0 || $nama_produk === '' || $harga === '') {
      $_SESSION['error'] = "Data tidak lengkap atau tidak valid.";
      header("Location: produk.php"); exit;
    }

    // optional new image
    $gambar_name = null;
    if (!empty($_FILES['gambar']['name'])) {
      $f = $_FILES['gambar'];
      if ($f['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($f['name'], PATHINFO_EXTENSION);
        $safe = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', pathinfo($f['name'], PATHINFO_FILENAME));
        $gambar_name = $safe . '-' . time() . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $uploadDir . '/' . $gambar_name)) {
          $_SESSION['error'] = "Gagal mengunggah gambar.";
          header("Location: produk.php"); exit;
        }
      }
    }

    if ($gambar_name !== null) {
      $up = $conn->prepare("UPDATE produk SET nama_produk = ?, sku = ?, deskripsi = ?, harga = ?, gambar = ?, updated_at = NOW() WHERE produk_id = ?");
$harga = (float)$harga;

$up->bind_param(
    "sssdsi",
    $nama_produk,
    $sku,
    $deskripsi,
    $harga,
    $gambar_name,
    $produk_id
);
    } else {
      $up = $conn->prepare("UPDATE produk SET nama_produk = ?, sku = ?, deskripsi = ?, harga = ?, updated_at = NOW() WHERE produk_id = ?");
$harga = (float)$harga;

$up->bind_param(
    "sssdi",
    $nama_produk,
    $sku,
    $deskripsi,
    $harga,
    $produk_id
);
    }

    if (!$up) { $_SESSION['error'] = "Query error: " . $conn->error; header("Location: produk.php"); exit; }
    if ($up->execute()) { $_SESSION['success'] = "Produk berhasil diperbarui."; } else { $_SESSION['error'] = "Gagal memperbarui produk: " . $up->error; }
    $up->close(); header("Location: produk.php"); exit;
  }

  if ($action === 'delete') {
    $produk_id = (int)($_POST['produk_id'] ?? 0);
    if ($produk_id <= 0) { $_SESSION['error'] = "Produk ID tidak valid."; header("Location: produk.php"); exit; }

    // hapus gambar file jika ada
    $q = $conn->prepare("SELECT gambar FROM produk WHERE produk_id = ? LIMIT 1");
    $q->bind_param("i", $produk_id); $q->execute(); $r = $q->get_result(); $row = $r->fetch_assoc() ?? null; $q->close();
    if ($row && $row['gambar']) {
      $p = $uploadDir . '/' . $row['gambar']; if (file_exists($p)) @unlink($p);
    }

    // hapus produk (produk_varian akan cascade)
    $d = $conn->prepare("DELETE FROM produk WHERE produk_id = ?"); $d->bind_param("i", $produk_id);
    if ($d->execute()) { $_SESSION['success'] = "Produk berhasil dihapus."; } else { $_SESSION['error'] = "Gagal menghapus produk: " . $d->error; }
    $d->close(); header("Location: produk.php"); exit;
  }
}

// --- Listing: search & pagination ---
$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

// count total
$countSql = "SELECT COUNT(*) AS cnt FROM produk";
$countParams = [];
if ($search !== '') {
  $countSql .= " WHERE (nama_produk LIKE ? OR sku LIKE ? OR deskripsi LIKE ?)";
  $like = "%$search%";
  $countParams = [$like, $like, $like];
}
$countStmt = $conn->prepare($countSql);
if ($countStmt) {
  if (!empty($countParams)) { $countStmt->bind_param(str_repeat('s', count($countParams)), ...$countParams); }
  $countStmt->execute(); $cr = $countStmt->get_result(); $totalRows = (int)($cr->fetch_assoc()['cnt'] ?? 0); $countStmt->close();
} else { $totalRows = 0; }
$totalPages = max(1, ceil($totalRows / $perPage));

// fetch rows
$sql = "SELECT produk_id, nama_produk, sku, deskripsi, harga, gambar, created_at, updated_at FROM produk";
$params = [];
if ($search !== '') { $sql .= " WHERE (nama_produk LIKE ? OR sku LIKE ? OR deskripsi LIKE ?)"; $like = "%$search%"; $params = [$like, $like, $like]; }
$sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
  $types = '';
  $bindVals = [];
  if (!empty($params)) { $types .= str_repeat('s', count($params)); foreach ($params as $p) $bindVals[] = $p; }
  $types .= 'ii'; $bindVals[] = $perPage; $bindVals[] = $offset;
  $refs = []; $refs[] = &$types; foreach ($bindVals as $k => $v) { $refs[] = &$bindVals[$k]; }
  call_user_func_array([$stmt, 'bind_param'], $refs);
  $stmt->execute(); $res = $stmt->get_result(); $produk = $res->fetch_all(MYSQLI_ASSOC); $stmt->close();
} else { $produk = []; }

// helper for escaping
function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Manajemen Produk - Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; }
    html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; }
    body.admin-has-sidebar { padding-left: 16rem; }
  </style>
</head>
<body class="admin-has-sidebar bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">

  <?php include 'sidebar.php'; ?>

  <main class="relative z-10 min-h-screen p-6">
    <div class="max-w-6xl mx-auto">

      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="text-2xl font-bold text-white">Manajemen Produk</h1>
          <p class="text-sm text-gray-400">Kelola katalog produk — tambahkan, edit, atau hapus produk.</p>
        </div>
        <div class="flex items-center gap-3">
          <button onclick="openAddModal()" class="px-4 py-2 bg-green-600 hover:bg-green-700 rounded text-white">Tambah Produk</button>
        </div>
      </div>

      <?php if ($flashError): ?>
        <div class="mb-4 p-3 rounded bg-red-700 text-white"><?= e($flashError) ?></div>
      <?php endif; ?>
      <?php if ($flashSuccess): ?>
        <div class="mb-4 p-3 rounded bg-green-600 text-white"><?= e($flashSuccess) ?></div>
      <?php endif; ?>

      <!-- Search -->
      <form method="GET" class="mb-4">
        <div class="flex gap-2">
          <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari nama produk, SKU, atau deskripsi..." class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          <button type="submit" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded text-white">Cari</button>
        </div>
      </form>

      <!-- Table -->
      <div class="bg-gray-900/80 border border-gray-700 rounded-lg overflow-hidden">
        <table class="w-full text-sm">
          <thead class="text-gray-400 bg-gray-900/70">
            <tr>
              <th class="text-left px-4 py-3">#</th>
              <th class="text-left px-4 py-3">Nama Produk</th>
              <th class="text-left px-4 py-3">SKU</th>
              <th class="text-left px-4 py-3">Harga</th>
              <th class="text-left px-4 py-3">Terdaftar</th>
              <th class="text-right px-4 py-3">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($produk)): ?>
              <tr><td colspan="6" class="py-8 text-center text-gray-400">Tidak ada produk ditemukan.</td></tr>
            <?php else: ?>
              <?php foreach ($produk as $p): ?>
                <tr class="border-t border-gray-800 hover:bg-gray-800/50 transition">
                  <td class="px-4 py-3 align-top"><?= e($p['produk_id']) ?></td>
                  <td class="px-4 py-3 align-top">
                    <div class="flex items-center gap-3">
                      <?php if ($p['gambar']): ?>
                        <img src="<?= e('../uploads/products/' . $p['gambar']) ?>" alt="" class="w-12 h-12 object-cover rounded-md border border-gray-700">
                      <?php else: ?>
                        <div class="w-12 h-12 rounded-md bg-gray-800 border border-gray-700 flex items-center justify-center text-gray-500">—</div>
                      <?php endif; ?>
                      <div>
                        <div class="font-medium text-white"><?= e($p['nama_produk']) ?></div>
                        <div class="text-xs text-gray-400 truncate" style="max-width:380px;"><?= e(substr($p['deskripsi'],0,120)) ?></div>
                      </div>
                    </div>
                  </td>
                  <td class="px-4 py-3 align-top"><?= e($p['sku'] ?: '-') ?></td>
                  <td class="px-4 py-3 align-top">Rp <?= number_format($p['harga'],0,',','.') ?></td>
                  <td class="px-4 py-3 align-top"><?= e(date('d M Y', strtotime($p['created_at']))) ?></td>
                  <td class="px-4 py-3 align-top text-right space-x-2">
                    <button onclick="openEditModal(<?= (int)$p['produk_id'] ?>)" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded text-sm">Edit</button>

                    <form method="POST" class="inline-block" onsubmit="return confirm('Hapus produk ini? Semua varian akan dihapus.');">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="produk_id" value="<?= (int)$p['produk_id'] ?>">
                      <button type="submit" class="px-3 py-1 bg-red-600 hover:bg-red-700 rounded text-sm">Hapus</button>
                    </form>

                    <a href="produk_varian.php?produk_id=<?= (int)$p['produk_id'] ?>" class="px-3 py-1 bg-blue-600 hover:bg-blue-700 rounded text-sm">Varian</a>
                  </td>
                </tr>

                <!-- JSON data for modal -->
                <script type="application/json" id="produk-data-<?= (int)$p['produk_id'] ?>">
                  <?= json_encode([
                    'produk_id' => (int)$p['produk_id'],
                    'nama_produk' => $p['nama_produk'],
                    'sku' => $p['sku'],
                    'deskripsi' => $p['deskripsi'],
                    'harga' => (float)$p['harga'],
                    'gambar' => $p['gambar']
                  ], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>
                </script>

              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="mt-4 flex items-center justify-between text-sm text-gray-300">
        <div>Menampilkan <?= number_format(count($produk)) ?> dari <?= number_format($totalRows) ?> produk</div>
        <div class="space-x-2">
          <?php if ($page > 1): ?>
            <a href="?q=<?= urlencode($search) ?>&page=<?= $page-1 ?>" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded">Prev</a>
          <?php endif; ?>
          <span class="px-3 py-1 bg-gray-800 rounded">Hal <?= $page ?> / <?= $totalPages ?></span>
          <?php if ($page < $totalPages): ?>
            <a href="?q=<?= urlencode($search) ?>&page=<?= $page+1 ?>" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded">Next</a>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </main>

  <!-- Add Modal -->
  <div id="modal_add" class="fixed inset-0 z-50 hidden items-center justify-center">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeAddModal()"></div>
    <div class="relative max-w-2xl w-full mx-4">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Tambah Produk</div>
          <button onclick="closeAddModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form method="POST" action="produk.php" enctype="multipart/form-data" class="p-4 space-y-3">
          <input type="hidden" name="action" value="add">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Nama Produk</label>
            <input name="nama_produk" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">SKU</label>
            <input name="sku" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Harga (angka)</label>
            <input name="harga" type="number" step="0.01" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Deskripsi</label>
            <textarea name="deskripsi" rows="4" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100"></textarea>
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Gambar (opsional)</label>
            <input name="gambar" type="file" accept="image/*" class="w-full text-sm text-gray-300">
          </div>

          <div class="flex justify-end gap-2">
            <button type="button" onclick="closeAddModal()" class="px-4 py-2 rounded bg-gray-700 hover:bg-gray-600 text-white">Batal</button>
            <button type="submit" class="px-4 py-2 rounded bg-green-600 hover:bg-green-700 text-white">Simpan</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Edit Modal -->
<div id="modal_edit" class="fixed inset-0 z-50 hidden flex items-center justify-center overflow-y-auto">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeEditModal()"></div>
<div class="relative max-w-2xl w-full mx-4 max-h-[90vh] overflow-y-auto">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Edit Produk</div>
          <button onclick="closeEditModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form id="form_edit" method="POST" action="produk.php" enctype="multipart/form-data" class="p-4 space-y-3">
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="produk_id" id="edit_produk_id" value="">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Nama Produk</label>
            <input name="nama_produk" id="edit_nama_produk" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">SKU</label>
            <input name="sku" id="edit_sku" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Harga (angka)</label>
            <input name="harga" id="edit_harga" type="number" step="0.01" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Deskripsi</label>
            <textarea name="deskripsi" id="edit_deskripsi" rows="4" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100"></textarea>
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Gambar (unggah untuk mengganti)</label>
            <input name="gambar" type="file" accept="image/*" class="w-full text-sm text-gray-300">
            <div id="current_image" class="mt-2"></div>
          </div>

          <div class="flex justify-end gap-2">
            <button type="button" onclick="closeEditModal()" class="px-4 py-2 rounded bg-gray-700 hover:bg-gray-600 text-white">Batal</button>
            <button type="submit" class="px-4 py-2 rounded bg-blue-600 hover:bg-blue-700 text-white">Simpan Perubahan</button>
          </div>
        </form>
      </div>
    </div>
  </div>

<script>
  // Modal control
  function openAddModal() { const m = document.getElementById('modal_add'); m.classList.remove('hidden'); m.style.display = 'flex'; }
  function closeAddModal() { const m = document.getElementById('modal_add'); m.classList.add('hidden'); m.style.display = 'none'; m.querySelector('form').reset(); }

  function openEditModal(id) {
    const dataEl = document.getElementById('produk-data-' + id);
    if (!dataEl) return; let data;
    try { data = JSON.parse(dataEl.textContent); } catch (e) { console.error(e); return; }

    document.getElementById('edit_produk_id').value = data.produk_id;
    document.getElementById('edit_nama_produk').value = data.nama_produk || '';
    document.getElementById('edit_sku').value = data.sku || '';
    document.getElementById('edit_harga').value = data.harga || '';
    document.getElementById('edit_deskripsi').value = data.deskripsi || '';
    const imgWrap = document.getElementById('current_image');
    imgWrap.innerHTML = '';
    if (data.gambar) {
      const img = document.createElement('img'); img.src = '../uploads/products/' + data.gambar; img.className = 'w-24 h-24 object-cover rounded-md border border-gray-700'; img.alt = '';
      imgWrap.appendChild(img);
    }

    const m = document.getElementById('modal_edit'); m.classList.remove('hidden'); m.style.display = 'flex';
  }
  function closeEditModal() { const m = document.getElementById('modal_edit'); m.classList.add('hidden'); m.style.display = 'none'; document.getElementById('form_edit').reset(); document.getElementById('current_image').innerHTML = ''; }

  // close profile menu bila klik di luar
  document.addEventListener('click', function(e) { const menu = document.getElementById('profileMenu'); const btn = menu ? menu.previousElementSibling : null; if (!menu || !btn) return; if (!menu.contains(e.target) && !btn.contains(e.target)) { menu.classList.add('hidden'); } });

  // tutup modal dengan ESC
  document.addEventListener('keydown', function(e) { if (e.key === 'Escape') { closeAddModal(); closeEditModal(); } });
</script>

</body>
</html>