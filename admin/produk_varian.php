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

// get product context (optional)
$produk_id = isset($_GET['produk_id']) ? (int)$_GET['produk_id'] : 0;
$product = null;
if ($produk_id > 0) {
  $q = $conn->prepare("SELECT produk_id, nama_produk FROM produk WHERE produk_id = ? LIMIT 1");
  $q->bind_param('i', $produk_id);
  $q->execute();
  $r = $q->get_result();
  $product = $r->fetch_assoc();
  $q->close();
}

// --- Handle POST actions: add / edit / delete ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'add') {
    $produk_id_post = (int)($_POST['produk_id'] ?? 0);
    $ukuran = trim($_POST['ukuran'] ?? '');
    $warna = trim($_POST['warna'] ?? '');
    $stok = (int)($_POST['stok'] ?? 0);
    $harga_override = $_POST['harga_override'] ?? null;
    if ($harga_override === '') $harga_override = null;

    if ($produk_id_post <= 0 || $ukuran === '') {
      $_SESSION['error'] = "Produk dan ukuran wajib diisi.";
      header("Location: produk_varian.php?produk_id=" . $produk_id_post);
      exit;
    }

    $ins = $conn->prepare("INSERT INTO produk_varian (produk_id, ukuran, warna, stok, harga_override) VALUES (?, ?, ?, ?, ?)");
    if (!$ins) { $_SESSION['error'] = "Kesalahan DB: " . $conn->error; header("Location: produk_varian.php?produk_id=" . $produk_id_post); exit; }
    // harga_override dapat null -> gunakan 'd' dan pass null as string? bind_param doesn't accept null with 'd' directly; use s and cast
    // We'll bind harga_override as string and let MySQL convert
    $harga_param = $harga_override !== null ? (float)$harga_override : null;
    $ins->bind_param('issid', $produk_id_post, $ukuran, $warna, $stok, $harga_param);
    if ($ins->execute()) { $_SESSION['success'] = "Varian berhasil ditambahkan."; } else { $_SESSION['error'] = "Gagal menambahkan varian: " . $ins->error; }
    $ins->close(); header("Location: produk_varian.php?produk_id=" . $produk_id_post); exit;
  }

  if ($action === 'edit') {
    $varian_id = (int)($_POST['varian_id'] ?? 0);
    $ukuran = trim($_POST['ukuran'] ?? '');
    $warna = trim($_POST['warna'] ?? '');
    $stok = (int)($_POST['stok'] ?? 0);
    $harga_override = $_POST['harga_override'] ?? null;
    if ($harga_override === '') $harga_override = null;

    if ($varian_id <= 0 || $ukuran === '') { $_SESSION['error'] = "Data tidak lengkap atau tidak valid."; header("Location: produk_varian.php?produk_id=" . ($produk_id?:0)); exit; }

    if ($harga_override !== null) {
      $up = $conn->prepare("UPDATE produk_varian SET ukuran = ?, warna = ?, stok = ?, harga_override = ?, WHERE varian_id = ?");
      // Note: extra comma before WHERE would be a syntax error; fix below
    }

    // safer: handle with conditional statements
    if ($harga_override !== null) {
      $up = $conn->prepare("UPDATE produk_varian SET ukuran = ?, warna = ?, stok = ?, harga_override = ? WHERE varian_id = ?");
      $harga_param = (float)$harga_override;
      $up->bind_param('ssidi', $ukuran, $warna, $stok, $harga_param, $varian_id);
    } else {
      $up = $conn->prepare("UPDATE produk_varian SET ukuran = ?, warna = ?, stok = ?, harga_override = NULL WHERE varian_id = ?");
      $up->bind_param('ssii', $ukuran, $warna, $stok, $varian_id);
    }

    if (!$up) { $_SESSION['error'] = "Query error: " . $conn->error; header("Location: produk_varian.php?produk_id=" . ($produk_id?:0)); exit; }
    if ($up->execute()) { $_SESSION['success'] = "Varian berhasil diperbarui."; } else { $_SESSION['error'] = "Gagal memperbarui varian: " . $up->error; }
    $up->close(); header("Location: produk_varian.php?produk_id=" . ($produk_id?:0)); exit;
  }

  if ($action === 'delete') {
    $varian_id = (int)($_POST['varian_id'] ?? 0);
    if ($varian_id <= 0) { $_SESSION['error'] = "Varian ID tidak valid."; header("Location: produk_varian.php?produk_id=" . ($produk_id?:0)); exit; }
    $d = $conn->prepare("DELETE FROM produk_varian WHERE varian_id = ?"); $d->bind_param('i', $varian_id);
    if ($d->execute()) { $_SESSION['success'] = "Varian berhasil dihapus."; } else { $_SESSION['error'] = "Gagal menghapus varian: " . $d->error; }
    $d->close(); header("Location: produk_varian.php?produk_id=" . ($produk_id?:0)); exit;
  }
}

// If no produk_id provided, show product selector with link to manage variants per product
if (!$produk_id) {
  $pstmt = $conn->prepare("SELECT produk_id, nama_produk, sku FROM produk ORDER BY created_at DESC");
  $pstmt->execute(); $res = $pstmt->get_result(); $products = $res->fetch_all(MYSQLI_ASSOC); $pstmt->close();
}

// If produk_id provided, fetch its variants with pagination/search
$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12; $offset = ($page - 1) * $perPage;
$totalRows = 0; $totalPages = 1; $variants = [];
if ($produk_id) {
  $countSql = "SELECT COUNT(*) AS cnt FROM produk_varian WHERE produk_id = ?";
  $countParams = [];
  if ($search !== '') { $countSql .= " AND (ukuran LIKE ? OR warna LIKE ?)"; $like = "%$search%"; $countParams = [$like, $like]; }
  $countStmt = $conn->prepare($countSql);
  if ($countStmt) {
    if (!empty($countParams)) { $countStmt->bind_param('iss', $produk_id, ...$countParams); }
    else { $countStmt->bind_param('i', $produk_id); }
    $countStmt->execute(); $cr = $countStmt->get_result(); $totalRows = (int)($cr->fetch_assoc()['cnt'] ?? 0); $countStmt->close();
  }
  $totalPages = max(1, ceil($totalRows / $perPage));

  $sql = "SELECT varian_id, produk_id, ukuran, warna, stok, harga_override FROM produk_varian WHERE produk_id = ?";
  $params = [];
  if ($search !== '') { $sql .= " AND (ukuran LIKE ? OR warna LIKE ?)"; $like = "%$search%"; $params = [$like, $like]; }
  $sql .= " ORDER BY varian_id DESC LIMIT ? OFFSET ?";
  $stmt = $conn->prepare($sql);
  if ($stmt) {
    // bind dynamically
    $types = 'i'; $bindVals = [$produk_id];
    if (!empty($params)) { $types .= str_repeat('s', count($params)); foreach ($params as $p) $bindVals[] = $p; }
    $types .= 'ii'; $bindVals[] = $perPage; $bindVals[] = $offset;
    $refs = []; $refs[] = &$types; foreach ($bindVals as $k => $v) { $refs[] = &$bindVals[$k]; }
    call_user_func_array([$stmt, 'bind_param'], $refs);
    $stmt->execute(); $res = $stmt->get_result(); $variants = $res->fetch_all(MYSQLI_ASSOC); $stmt->close();
  }
}

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Manajemen Varian Produk - Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style> html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; } html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; } body.admin-has-sidebar { padding-left: 16rem; } </style>
</head>
<body class="admin-has-sidebar bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">

  <?php include 'sidebar.php'; ?>

  <main class="relative z-10 min-h-screen p-6">
    <div class="max-w-6xl mx-auto">

      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="text-2xl font-bold text-white">Manajemen Varian</h1>
          <p class="text-sm text-gray-400">Kelola varian (ukuran, warna, stok, harga override) untuk setiap produk.</p>
        </div>
        <div class="flex items-center gap-3">
          <?php if ($product): ?>
            <a href="produk.php" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded text-white">Kembali ke Produk</a>
            <button onclick="openAddModal()" class="px-4 py-2 bg-green-600 hover:bg-green-700 rounded text-white">Tambah Varian</button>
          <?php else: ?>
            <a href="produk.php" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded text-white">Kelola Produk</a>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($flashError): ?><div class="mb-4 p-3 rounded bg-red-700 text-white"><?= e($flashError) ?></div><?php endif; ?>
      <?php if ($flashSuccess): ?><div class="mb-4 p-3 rounded bg-green-600 text-white"><?= e($flashSuccess) ?></div><?php endif; ?>

      <?php if (!$product): ?>
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-4">
          <div class="text-sm text-gray-300 mb-3">Pilih produk untuk mengelola varian:</div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <?php if (empty($products)): ?>
              <div class="text-gray-400">Belum ada produk.</div>
            <?php else: ?>
              <?php foreach ($products as $pr): ?>
                <a href="produk_varian.php?produk_id=<?= (int)$pr['produk_id'] ?>" class="p-3 bg-gray-800 border border-gray-700 rounded hover:bg-gray-800/60 flex items-center justify-between">
                  <div>
                    <div class="font-medium text-white"><?= e($pr['nama_produk']) ?></div>
                    <div class="text-xs text-gray-400">SKU: <?= e($pr['sku'] ?: '-') ?></div>
                  </div>
                  <div class="text-sm text-gray-300">Kelola →</div>
                </a>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      <?php else: ?>

        <div class="mb-4">
          <div class="text-sm text-gray-300">Produk: <span class="font-medium text-white"><?= e($product['nama_produk']) ?></span></div>
        </div>

        <!-- Search -->
        <form method="GET" class="mb-4">
          <input type="hidden" name="produk_id" value="<?= (int)$produk_id ?>">
          <div class="flex gap-2">
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari ukuran atau warna..." class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            <button type="submit" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded text-white">Cari</button>
          </div>
        </form>

        <!-- Table -->
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg overflow-hidden">
          <table class="w-full text-sm">
            <thead class="text-gray-400 bg-gray-900/70">
              <tr>
                <th class="text-left px-4 py-3">#</th>
                <th class="text-left px-4 py-3">Ukuran</th>
                <th class="text-left px-4 py-3">Warna</th>
                <th class="text-left px-4 py-3">Stok</th>
                <th class="text-left px-4 py-3">Harga Override</th>
                <th class="text-right px-4 py-3">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($variants)): ?>
                <tr><td colspan="6" class="py-8 text-center text-gray-400">Tidak ada varian ditemukan.</td></tr>
              <?php else: ?>
                <?php foreach ($variants as $v): ?>
                  <tr class="border-t border-gray-800 hover:bg-gray-800/50 transition">
                    <td class="px-4 py-3 align-top"><?= e($v['varian_id']) ?></td>
                    <td class="px-4 py-3 align-top"><?= e($v['ukuran']) ?></td>
                    <td class="px-4 py-3 align-top"><?= e($v['warna'] ?: '-') ?></td>
                    <td class="px-4 py-3 align-top"><?= e(number_format((int)$v['stok'])) ?></td>
                    <td class="px-4 py-3 align-top"><?= $v['harga_override'] !== null ? 'Rp ' . number_format($v['harga_override'],0,',','.') : '-' ?></td>
                    <td class="px-4 py-3 align-top text-right space-x-2">
                      <button onclick="openEditModal(<?= (int)$v['varian_id'] ?>)" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded text-sm">Edit</button>

                      <form method="POST" class="inline-block" onsubmit="return confirm('Hapus varian ini?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="varian_id" value="<?= (int)$v['varian_id'] ?>">
                        <button type="submit" class="px-3 py-1 bg-red-600 hover:bg-red-700 rounded text-sm">Hapus</button>
                      </form>
                    </td>
                  </tr>

                  <script type="application/json" id="varian-data-<?= (int)$v['varian_id'] ?>">
                    <?= json_encode([
                      'varian_id' => (int)$v['varian_id'],
                      'produk_id' => (int)$v['produk_id'],
                      'ukuran' => $v['ukuran'],
                      'warna' => $v['warna'],
                      'stok' => (int)$v['stok'],
                      'harga_override' => $v['harga_override'] !== null ? (float)$v['harga_override'] : null
                    ], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>
                  </script>

                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div class="mt-4 flex items-center justify-between text-sm text-gray-300">
          <div>Menampilkan <?= number_format(count($variants)) ?> dari <?= number_format($totalRows) ?> varian</div>
          <div class="space-x-2">
            <?php if ($page > 1): ?>
              <a href="?produk_id=<?= (int)$produk_id ?>&q=<?= urlencode($search) ?>&page=<?= $page-1 ?>" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded">Prev</a>
            <?php endif; ?>
            <span class="px-3 py-1 bg-gray-800 rounded">Hal <?= $page ?> / <?= $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
              <a href="?produk_id=<?= (int)$produk_id ?>&q=<?= urlencode($search) ?>&page=<?= $page+1 ?>" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded">Next</a>
            <?php endif; ?>
          </div>
        </div>

      <?php endif; ?>

    </div>
  </main>

  <!-- Add Modal (requires produk_id) -->
  <div id="modal_add" class="fixed inset-0 z-50 hidden items-center justify-center">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeAddModal()"></div>
    <div class="relative max-w-2xl w-full mx-4">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Tambah Varian</div>
          <button onclick="closeAddModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form method="POST" action="produk_varian.php" class="p-4 space-y-3">
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="produk_id" value="<?= (int)$produk_id ?>">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Ukuran</label>
            <input name="ukuran" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Warna</label>
            <input name="warna" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Stok</label>
            <input name="stok" type="number" min="0" value="1" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Harga Override (opsional)</label>
            <input name="harga_override" type="number" step="0.01" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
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
  <div id="modal_edit" class="fixed inset-0 z-50 hidden items-center justify-center">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeEditModal()"></div>
    <div class="relative max-w-2xl w-full mx-4">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Edit Varian</div>
          <button onclick="closeEditModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form id="form_edit" method="POST" action="produk_varian.php" class="p-4 space-y-3">
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="varian_id" id="edit_varian_id" value="">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Ukuran</label>
            <input name="ukuran" id="edit_ukuran" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Warna</label>
            <input name="warna" id="edit_warna" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Stok</label>
            <input name="stok" id="edit_stok" type="number" min="0" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Harga Override (kosongkan untuk NULL)</label>
            <input name="harga_override" id="edit_harga_override" type="number" step="0.01" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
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
  function openAddModal() { const m = document.getElementById('modal_add'); m.classList.remove('hidden'); m.style.display = 'flex'; }
  function closeAddModal() { const m = document.getElementById('modal_add'); m.classList.add('hidden'); m.style.display = 'none'; m.querySelector('form').reset(); }

  function openEditModal(id) {
    const dataEl = document.getElementById('varian-data-' + id); if (!dataEl) return; let data;
    try { data = JSON.parse(dataEl.textContent); } catch (e) { console.error(e); return; }
    document.getElementById('edit_varian_id').value = data.varian_id;
    document.getElementById('edit_ukuran').value = data.ukuran || '';
    document.getElementById('edit_warna').value = data.warna || '';
    document.getElementById('edit_stok').value = data.stok || 0;
    document.getElementById('edit_harga_override').value = data.harga_override !== null ? data.harga_override : '';
    const m = document.getElementById('modal_edit'); m.classList.remove('hidden'); m.style.display = 'flex';
  }
  function closeEditModal() { const m = document.getElementById('modal_edit'); m.classList.add('hidden'); m.style.display = 'none'; document.getElementById('form_edit').reset(); }

  document.addEventListener('keydown', function(e) { if (e.key === 'Escape') { closeAddModal(); closeEditModal(); } });
</script>

</body>
</html>