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

// --- Handle POST actions: add / edit / delete / toggle_verify ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'add') {
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $phone = trim($_POST['phone'] ?? '');

    if ($nama === '' || $email === '' || $password === '') {
      $_SESSION['error'] = "Nama, email, dan password wajib diisi.";
      header("Location: admins.php"); exit;
    }

    // cek email unique
    $c = $conn->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
    $c->bind_param("s", $email);
    $c->execute();
    $cr = $c->get_result();
    if ($cr && $cr->num_rows > 0) {
      $_SESSION['error'] = "Email sudah terdaftar.";
      $c->close(); header("Location: admins.php"); exit;
    }
    $c->close();

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins = $conn->prepare("INSERT INTO users (nama, email, password, phone, role, is_verified, created_at) VALUES (?, ?, ?, ?, 'admin', 1, NOW())");
    if (!$ins) { $_SESSION['error'] = "Kesalahan DB: " . $conn->error; header("Location: admins.php"); exit; }
    $ins->bind_param("ssss", $nama, $email, $hash, $phone);
    if ($ins->execute()) {
      $_SESSION['success'] = "Admin baru berhasil ditambahkan.";
    } else {
      $_SESSION['error'] = "Gagal menambahkan admin: " . $ins->error;
    }
    $ins->close();
    header("Location: admins.php"); exit;
  }

  if ($action === 'edit') {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $is_verified = isset($_POST['is_verified']) && $_POST['is_verified'] == '1' ? 1 : 0;
    $new_password = $_POST['password'] ?? '';

    if ($user_id <= 0 || $nama === '' || $email === '') {
      $_SESSION['error'] = "Data tidak lengkap atau tidak valid.";
      header("Location: admins.php"); exit;
    }

    // pastikan email tidak conflict dengan user lain
    $c = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ? LIMIT 1");
    $c->bind_param("si", $email, $user_id);
    $c->execute();
    $cr = $c->get_result();
    if ($cr && $cr->num_rows > 0) {
      $_SESSION['error'] = "Email sudah digunakan oleh akun lain.";
      $c->close(); header("Location: admins.php"); exit;
    }
    $c->close();

    // build update query (optional password)
    if ($new_password !== '') {
      $hash = password_hash($new_password, PASSWORD_DEFAULT);
      $up = $conn->prepare("UPDATE users SET nama = ?, email = ?, phone = ?, password = ?, is_verified = ?, updated_at = NOW() WHERE user_id = ? AND role = 'admin'");
      $up->bind_param("ssssii", $nama, $email, $phone, $hash, $is_verified, $user_id);
    } else {
      $up = $conn->prepare("UPDATE users SET nama = ?, email = ?, phone = ?, is_verified = ?, updated_at = NOW() WHERE user_id = ? AND role = 'admin'");
      $up->bind_param("sssii", $nama, $email, $phone, $is_verified, $user_id);
    }

    if (!$up) { $_SESSION['error'] = "Query error: " . $conn->error; header("Location: admins.php"); exit; }
    if ($up->execute()) {
      $_SESSION['success'] = "Profil admin berhasil diperbarui.";
    } else {
      $_SESSION['error'] = "Gagal memperbarui: " . $up->error;
    }
    $up->close();
    header("Location: admins.php"); exit;
  }

  if ($action === 'delete') {
    $user_id = (int)($_POST['user_id'] ?? 0);
    if ($user_id <= 0) { $_SESSION['error'] = "User ID tidak valid."; header("Location: admins.php"); exit; }
    // jangan hapus diri sendiri
    if ($user_id === (int)$_SESSION['user_id']) { $_SESSION['error'] = "Tidak bisa menghapus akun admin yang sedang login."; header("Location: admins.php"); exit; }

    $d = $conn->prepare("DELETE FROM users WHERE user_id = ? AND role = 'admin'");
    $d->bind_param("i", $user_id);
    if ($d->execute()) { $_SESSION['success'] = "Akun admin berhasil dihapus."; } else { $_SESSION['error'] = "Gagal menghapus: " . $d->error; }
    $d->close(); header("Location: admins.php"); exit;
  }

  if ($action === 'toggle_verify') {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $val = isset($_POST['is_verified']) && $_POST['is_verified'] == '1' ? 1 : 0;
    if ($user_id <= 0) { $_SESSION['error'] = "User ID tidak valid."; header("Location: admins.php"); exit; }
    $u = $conn->prepare("UPDATE users SET is_verified = ?, updated_at = NOW() WHERE user_id = ? AND role = 'admin'");
    $u->bind_param("ii", $val, $user_id);
    if ($u->execute()) { $_SESSION['success'] = "Status verifikasi diperbarui."; } else { $_SESSION['error'] = "Gagal memperbarui verifikasi: " . $u->error; }
    $u->close(); header("Location: admins.php"); exit;
  }
}

// --- Listing: search & pagination ---
$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

// count total
$countSql = "SELECT COUNT(*) AS cnt FROM users WHERE role = 'admin'";
$countParams = [];
if ($search !== '') {
  $countSql .= " AND (nama LIKE ? OR email LIKE ? OR phone LIKE ?)";
  $like = "%$search%";
  $countParams = [$like, $like, $like];
}
$countStmt = $conn->prepare($countSql);
if ($countStmt) {
  if (!empty($countParams)) { $countStmt->bind_param(str_repeat('s', count($countParams)), ...$countParams); }
  $countStmt->execute();
  $cr = $countStmt->get_result();
  $totalRows = (int)($cr->fetch_assoc()['cnt'] ?? 0);
  $countStmt->close();
} else { $totalRows = 0; }
$totalPages = max(1, ceil($totalRows / $perPage));

// fetch rows
$sql = "SELECT user_id, nama, email, phone, role, is_verified, created_at, updated_at FROM users WHERE role = 'admin'";
$params = [];
if ($search !== '') {
  $sql .= " AND (nama LIKE ? OR email LIKE ? OR phone LIKE ? )";
  $like = "%$search%";
  $params = [$like, $like, $like];
}
$sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
  // build types
  $types = '';
  $bindVals = [];
  if (!empty($params)) { $types .= str_repeat('s', count($params)); foreach ($params as $p) $bindVals[] = $p; }
  $types .= 'ii'; $bindVals[] = $perPage; $bindVals[] = $offset;

  // bind dynamically
  $refs = [];
  $refs[] = &$types;
  foreach ($bindVals as $k => $v) { $refs[] = &$bindVals[$k]; }
  call_user_func_array([$stmt, 'bind_param'], $refs);

  $stmt->execute();
  $res = $stmt->get_result();
  $admins = $res->fetch_all(MYSQLI_ASSOC);
  $stmt->close();
} else { $admins = []; }

// helper for escaping
function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Manajemen Admin - Admin</title>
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
          <h1 class="text-2xl font-bold text-white">Manajemen Admin</h1>
          <p class="text-sm text-gray-400">Kelola akun admin — tambahkan, edit, atau hapus.</p>
        </div>
        <div class="flex items-center gap-3">
          <!-- Tambah Admin -->
          <button onclick="openAddModal()" class="px-4 py-2 bg-green-600 hover:bg-green-700 rounded text-white">Tambah Admin</button>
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
          <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari nama, email, atau telepon..." class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          <button type="submit" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded text-white">Cari</button>
        </div>
      </form>

      <!-- Table -->
      <div class="bg-gray-900/80 border border-gray-700 rounded-lg overflow-hidden">
        <table class="w-full text-sm">
          <thead class="text-gray-400 bg-gray-900/70">
            <tr>
              <th class="text-left px-4 py-3">#</th>
              <th class="text-left px-4 py-3">Nama</th>
              <th class="text-left px-4 py-3">Email</th>
              <th class="text-left px-4 py-3">Phone</th>
              <th class="text-left px-4 py-3">Terdaftar</th>
              <th class="text-left px-4 py-3">Verifikasi</th>
              <th class="text-right px-4 py-3">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($admins)): ?>
              <tr><td colspan="7" class="py-8 text-center text-gray-400">Tidak ada admin ditemukan.</td></tr>
            <?php else: ?>
              <?php foreach ($admins as $u): ?>
                <tr class="border-t border-gray-800 hover:bg-gray-800/50 transition">
                  <td class="px-4 py-3 align-top"><?= e($u['user_id']) ?></td>
                  <td class="px-4 py-3 align-top"><?= e($u['nama']) ?></td>
                  <td class="px-4 py-3 align-top"><?= e($u['email']) ?></td>
                  <td class="px-4 py-3 align-top"><?= e($u['phone'] ?: '-') ?></td>
                  <td class="px-4 py-3 align-top"><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
                  <td class="px-4 py-3 align-top">
                    <form method="POST" onsubmit="return confirm('Ubah status verifikasi?')">
                      <input type="hidden" name="action" value="toggle_verify">
                      <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                      <input type="hidden" name="is_verified" value="<?= $u['is_verified'] ? 0 : 1 ?>">
                      <button type="submit" class="px-3 py-1 rounded <?= $u['is_verified'] ? 'bg-green-600' : 'bg-yellow-500 text-black' ?> text-sm">
                        <?= $u['is_verified'] ? 'Terverifikasi' : 'Belum' ?>
                      </button>
                    </form>
                  </td>
                  <td class="px-4 py-3 align-top text-right space-x-2">
                    <button onclick="openEditModal(<?= (int)$u['user_id'] ?>)" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded text-sm">Edit</button>

                    <form method="POST" class="inline-block" onsubmit="return confirm('Hapus akun admin ini? Semua data terkait akan dihapus.');">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                      <button type="submit" class="px-3 py-1 bg-red-600 hover:bg-red-700 rounded text-sm">Hapus</button>
                    </form>
                  </td>
                </tr>

                <!-- JSON data for modal -->
                <script type="application/json" id="user-data-<?= (int)$u['user_id'] ?>">
                  <?= json_encode([
                    'user_id' => (int)$u['user_id'],
                    'nama' => $u['nama'],
                    'email' => $u['email'],
                    'phone' => $u['phone'],
                    'is_verified' => (int)$u['is_verified']
                  ], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>
                </script>

              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="mt-4 flex items-center justify-between text-sm text-gray-300">
        <div>Menampilkan <?= number_format(count($admins)) ?> dari <?= number_format($totalRows) ?> admin</div>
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
          <div class="text-sm font-semibold">Tambah Admin</div>
          <button onclick="closeAddModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form method="POST" action="admins.php" class="p-4 space-y-3">
          <input type="hidden" name="action" value="add">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Nama</label>
            <input name="nama" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Email</label>
            <input name="email" type="email" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Password</label>
            <input name="password" type="password" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Telepon</label>
            <input name="phone" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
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
          <div class="text-sm font-semibold">Edit Admin</div>
          <button onclick="closeEditModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form id="form_edit" method="POST" action="admins.php" class="p-4 space-y-3">
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="user_id" id="edit_user_id" value="">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Nama</label>
            <input name="nama" id="edit_nama" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Email</label>
            <input name="email" id="edit_email" type="email" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Password (kosongkan bila tidak ingin mengubah)</label>
            <input name="password" id="edit_password" type="password" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Telepon</label>
            <input name="phone" id="edit_phone" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div class="flex items-center gap-2">
            <input type="checkbox" id="edit_is_verified" name="is_verified" value="1" class="h-4 w-4">
            <label for="edit_is_verified" class="text-sm text-gray-300">Tandai sebagai terverifikasi</label>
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
  function openAddModal() {
    const m = document.getElementById('modal_add'); m.classList.remove('hidden'); m.style.display = 'flex';
  }
  function closeAddModal() { const m = document.getElementById('modal_add'); m.classList.add('hidden'); m.style.display = 'none'; m.querySelector('form').reset(); }

  function openEditModal(id) {
    const dataEl = document.getElementById('user-data-' + id);
    if (!dataEl) return; let data;
    try { data = JSON.parse(dataEl.textContent); } catch (e) { console.error(e); return; }

    document.getElementById('edit_user_id').value = data.user_id;
    document.getElementById('edit_nama').value = data.nama || '';
    document.getElementById('edit_email').value = data.email || '';
    document.getElementById('edit_phone').value = data.phone || '';
    document.getElementById('edit_is_verified').checked = data.is_verified == 1;

    const m = document.getElementById('modal_edit'); m.classList.remove('hidden'); m.style.display = 'flex';
  }
  function closeEditModal() { const m = document.getElementById('modal_edit'); m.classList.add('hidden'); m.style.display = 'none'; document.getElementById('form_edit').reset(); }

  // close profile menu bila klik di luar
  document.addEventListener('click', function(e) {
    const menu = document.getElementById('profileMenu');
    const btn = menu ? menu.previousElementSibling : null; if (!menu || !btn) return; if (!menu.contains(e.target) && !btn.contains(e.target)) { menu.classList.add('hidden'); }
  });

  // tutup modal dengan ESC
  document.addEventListener('keydown', function(e) { if (e.key === 'Escape') { closeAddModal(); closeEditModal(); } });
</script>

</body>
</html>
