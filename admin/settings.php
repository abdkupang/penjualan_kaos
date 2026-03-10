<?php
session_start();
require_once '../conn.php';

// proteksi
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: login.php'); exit;
}

// helper
function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// create simple key/value settings table if not exists
$conn->query("CREATE TABLE IF NOT EXISTS `settings` (
  `k` VARCHAR(191) NOT NULL,
  `v` TEXT DEFAULT NULL,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

// upload directory for site assets
$uploadDirWeb = '/uploads/site/';
$uploadDir = __DIR__ . '/../uploads/site';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

// flash
$flashError = '';
$flashSuccess = '';

// helper get/set
function setting_get($conn, $key, $default = '') {
  $st = $conn->prepare('SELECT v FROM settings WHERE k = ? LIMIT 1');
  $st->bind_param('s', $key); $st->execute(); $r = $st->get_result(); $row = $r->fetch_assoc(); $st->close();
  return $row ? $row['v'] : $default;
}

function setting_set($conn, $key, $val) {
  $ins = $conn->prepare("INSERT INTO settings (k,v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
  $ins->bind_param('ss', $key, $val);
  $ok = $ins->execute(); $ins->close();
  return $ok;
}

// handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';
  if ($action === 'save') {
    $site_name = trim($_POST['site_name'] ?? 'Penjualan Kaos');
    $company_name = trim($_POST['company_name'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email_from = trim($_POST['email_from'] ?? 'no-reply@example.com');
    $currency = trim($_POST['currency'] ?? 'IDR');
    $items_per_page = (int)($_POST['items_per_page'] ?? 12);
    $tax_rate = trim($_POST['tax_rate'] ?? '0');
    $shipping_flat = trim($_POST['shipping_flat'] ?? '0');

    // basic validation
    if ($site_name === '') { $_SESSION['error'] = 'Site name tidak boleh kosong.'; header('Location: settings.php'); exit; }

    // logo upload
    if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
      $f = $_FILES['logo'];
      $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
      $allowed = ['png','jpg','jpeg','webp','svg'];
      if (!in_array($ext, $allowed)) { $_SESSION['error'] = 'Format logo tidak didukung. Gunakan png/jpg/webp/svg.'; header('Location: settings.php'); exit; }
      $safe = preg_replace('/[^a-z0-9_\-\.]/i', '_', pathinfo($f['name'], PATHINFO_FILENAME));
      $fname = $safe . '-' . time() . '.' . $ext;
      if (!move_uploaded_file($f['tmp_name'], $uploadDir . '/' . $fname)) { $_SESSION['error'] = 'Gagal mengunggah logo.'; header('Location: settings.php'); exit; }
      // delete old logo if exists
      $old = setting_get($conn, 'site_logo'); if ($old && file_exists($uploadDir . '/' . $old)) @unlink($uploadDir . '/' . $old);
      setting_set($conn, 'site_logo', $fname);
    }

    // save other settings
    setting_set($conn, 'site_name', $site_name);
    setting_set($conn, 'company_name', $company_name);
    setting_set($conn, 'company_address', $address);
    setting_set($conn, 'company_phone', $phone);
    setting_set($conn, 'email_from', $email_from);
    setting_set($conn, 'currency', $currency);
    setting_set($conn, 'items_per_page', (string)$items_per_page);
    setting_set($conn, 'tax_rate', (string)$tax_rate);
    setting_set($conn, 'shipping_flat', (string)$shipping_flat);

    $_SESSION['success'] = 'Pengaturan disimpan.';
    header('Location: settings.php'); exit;
  }

  if ($action === 'reset_logo') {
    $old = setting_get($conn, 'site_logo');
    if ($old && file_exists($uploadDir . '/' . $old)) @unlink($uploadDir . '/' . $old);
    setting_set($conn, 'site_logo', '');
    $_SESSION['success'] = 'Logo berhasil dihapus.';
    header('Location: settings.php'); exit;
  }
}

// load current settings
$site_name = setting_get($conn, 'site_name', 'Penjualan Kaos');
$company_name = setting_get($conn, 'company_name', '');
$company_address = setting_get($conn, 'company_address', '');
$company_phone = setting_get($conn, 'company_phone', '');
$email_from = setting_get($conn, 'email_from', 'no-reply@example.com');
$currency = setting_get($conn, 'currency', 'IDR');
$items_per_page = (int)setting_get($conn, 'items_per_page', '12');
$tax_rate = setting_get($conn, 'tax_rate', '0');
$shipping_flat = setting_get($conn, 'shipping_flat', '0');
$site_logo = setting_get($conn, 'site_logo', '');

$flashError = $_SESSION['error'] ?? '';
$flashSuccess = $_SESSION['success'] ?? '';
unset($_SESSION['error'], $_SESSION['success']);

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Pengaturan Sistem - Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style> html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; } html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; } body.admin-has-sidebar { padding-left: 16rem; } </style>
</head>
<body class="admin-has-sidebar bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">

  <?php include 'sidebar.php'; ?>

  <main class="relative z-10 min-h-screen p-6">
    <div class="max-w-4xl mx-auto">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="text-2xl font-bold text-white">Pengaturan Sistem</h1>
          <p class="text-sm text-gray-400">Konfigurasi umum aplikasi dan informasi perusahaan.</p>
        </div>
      </div>

      <?php if ($flashError): ?><div class="mb-4 p-3 rounded bg-red-700 text-white"><?= e($flashError) ?></div><?php endif; ?>
      <?php if ($flashSuccess): ?><div class="mb-4 p-3 rounded bg-green-600 text-white"><?= e($flashSuccess) ?></div><?php endif; ?>

      <form method="POST" action="settings.php" enctype="multipart/form-data" class="bg-gray-900/80 border border-gray-700 rounded-lg p-6 space-y-4">
        <input type="hidden" name="action" value="save">

        <div>
          <label class="block text-sm text-gray-300 mb-1">Nama Situs</label>
          <input name="site_name" value="<?= e($site_name) ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Nama Perusahaan</label>
            <input name="company_name" value="<?= e($company_name) ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Telepon Perusahaan</label>
            <input name="phone" value="<?= e($company_phone) ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
        </div>

        <div>
          <label class="block text-sm text-gray-300 mb-1">Alamat Perusahaan</label>
          <textarea name="address" rows="3" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100"><?= e($company_address) ?></textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Email Pengirim (From)</label>
            <input name="email_from" value="<?= e($email_from) ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Mata Uang</label>
            <input name="currency" value="<?= e($currency) ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Items per page</label>
            <input name="items_per_page" type="number" min="1" value="<?= e($items_per_page) ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Tax rate (%)</label>
            <input name="tax_rate" type="number" step="0.01" value="<?= e($tax_rate) ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
          <div>
            <label class="block text-sm text-gray-300 mb-1">Shipping flat (nominal)</label>
            <input name="shipping_flat" type="number" step="0.01" value="<?= e($shipping_flat) ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          </div>
        </div>

        <div>
          <label class="block text-sm text-gray-300 mb-1">Logo Situs (unggah untuk mengganti)</label>
          <?php if ($site_logo): ?>
            <div class="mb-2 flex items-center gap-3">
              <img src="<?= e($uploadDirWeb . $site_logo) ?>" alt="logo" class="w-20 h-20 object-contain rounded border border-gray-700">
              <form method="POST" action="settings.php" onsubmit="return confirm('Hapus logo?');">
                <input type="hidden" name="action" value="reset_logo">
                <button type="submit" class="px-3 py-1 bg-red-600 hover:bg-red-700 rounded text-white text-sm">Hapus Logo</button>
              </form>
            </div>
          <?php endif; ?>
          <input name="logo" type="file" accept="image/*" class="w-full text-sm text-gray-300">
        </div>

        <div class="flex justify-end gap-2">
          <a href="dashboard.php" class="px-4 py-2 rounded bg-gray-700 hover:bg-gray-600 text-white">Batal</a>
          <button type="submit" class="px-4 py-2 rounded bg-green-600 hover:bg-green-700 text-white">Simpan Pengaturan</button>
        </div>
      </form>

    </div>
  </main>

</body>
</html>
