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

// upload dir for proof images
$uploadDirWeb = '/uploads/payments/';
$uploadDir = __DIR__ . '/../uploads/payments';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

// --- Handle POST actions: mark_lunas / mark_gagal / delete ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'mark_lunas') {
    $pembayaran_id = (int)($_POST['pembayaran_id'] ?? 0);
    if ($pembayaran_id <= 0) { $_SESSION['error'] = 'Pembayaran ID tidak valid.'; header('Location: pembayaran.php'); exit; }
    $u = $conn->prepare("UPDATE pembayaran SET status = 'Lunas', tanggal_bayar = NOW() WHERE pembayaran_id = ?");
    if (!$u) { $_SESSION['error'] = 'Query error: ' . $conn->error; header('Location: pembayaran.php'); exit; }
    $u->bind_param('i', $pembayaran_id);
    if ($u->execute()) { $_SESSION['success'] = 'Pembayaran ditandai Lunas.'; } else { $_SESSION['error'] = 'Gagal: ' . $u->error; }
    $u->close(); header('Location: pembayaran.php'); exit;
  }

  if ($action === 'mark_gagal') {
    $pembayaran_id = (int)($_POST['pembayaran_id'] ?? 0);
    if ($pembayaran_id <= 0) { $_SESSION['error'] = 'Pembayaran ID tidak valid.'; header('Location: pembayaran.php'); exit; }
    $u = $conn->prepare("UPDATE pembayaran SET status = 'Gagal' WHERE pembayaran_id = ?");
    if (!$u) { $_SESSION['error'] = 'Query error: ' . $conn->error; header('Location: pembayaran.php'); exit; }
    $u->bind_param('i', $pembayaran_id);
    if ($u->execute()) { $_SESSION['success'] = 'Pembayaran ditandai Gagal.'; } else { $_SESSION['error'] = 'Gagal: ' . $u->error; }
    $u->close(); header('Location: pembayaran.php'); exit;
  }

  if ($action === 'delete') {
    $pembayaran_id = (int)($_POST['pembayaran_id'] ?? 0);
    if ($pembayaran_id <= 0) { $_SESSION['error'] = 'Pembayaran ID tidak valid.'; header('Location: pembayaran.php'); exit; }

    // delete file bukti jika ada
    $q = $conn->prepare("SELECT bukti FROM pembayaran WHERE pembayaran_id = ? LIMIT 1");
    $q->bind_param('i', $pembayaran_id); $q->execute(); $r = $q->get_result(); $row = $r->fetch_assoc() ?? null; $q->close();
    if ($row && $row['bukti']) {
      $f = $uploadDir . '/' . $row['bukti']; if (file_exists($f)) @unlink($f);
    }

    $d = $conn->prepare("DELETE FROM pembayaran WHERE pembayaran_id = ?");
    $d->bind_param('i', $pembayaran_id);
    if ($d->execute()) { $_SESSION['success'] = 'Pembayaran berhasil dihapus.'; } else { $_SESSION['error'] = 'Gagal menghapus: ' . $d->error; }
    $d->close(); header('Location: pembayaran.php'); exit;
  }
}

// --- Listing: search & pagination ---
$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12; $offset = ($page - 1) * $perPage;

// count total
$countSql = "SELECT COUNT(*) AS cnt FROM pembayaran pa LEFT JOIN pesanan p ON pa.pesanan_id = p.pesanan_id LEFT JOIN users u ON p.user_id = u.user_id";
$countParams = [];
if ($search !== '') {
  $countSql .= " WHERE (pa.pembayaran_id = ? OR p.pesanan_id = ? OR u.email LIKE ? OR u.nama LIKE ?)";
  $countParams = [$search, $search, "%$search%", "%$search%"]; 
}
$countStmt = $conn->prepare($countSql);
if ($countStmt) {
  if (!empty($countParams)) {
    // determine types
    $types = is_numeric($countParams[0]) ? 'iiss' : 'ssss';
    $countStmt->bind_param($types, ...$countParams);
  }
  $countStmt->execute(); $cr = $countStmt->get_result(); $totalRows = (int)($cr->fetch_assoc()['cnt'] ?? 0); $countStmt->close();
} else { $totalRows = 0; }
$totalPages = max(1, ceil($totalRows / $perPage));

// fetch rows
$sql = "SELECT pa.pembayaran_id, pa.pesanan_id, pa.metode, pa.bank, pa.ewallet,
       pa.jumlah, pa.status, pa.bukti, pa.tanggal_bayar,
       u.nama AS user_nama, u.email AS user_email
FROM pembayaran pa
LEFT JOIN pesanan p ON pa.pesanan_id = p.pesanan_id
LEFT JOIN users u ON p.user_id = u.user_id
";
$params = [];
if ($search !== '') { $sql .= " WHERE (pa.pembayaran_id = ? OR p.pesanan_id = ? OR u.email LIKE ? OR u.nama LIKE ?)"; $params = [$search, $search, "%$search%", "%$search%"]; }
$sql .= " ORDER BY pa.pembayaran_id DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
  $types = '';
  $bindVals = [];
  if (!empty($params)) {
    $types .= is_numeric($params[0]) ? 'iiss' : 'ssss';
    foreach ($params as $p) $bindVals[] = $p;
  }
  $types .= 'ii'; $bindVals[] = $perPage; $bindVals[] = $offset;
  $refs = []; $refs[] = &$types; foreach ($bindVals as $k => $v) { $refs[] = &$bindVals[$k]; }
  call_user_func_array([$stmt, 'bind_param'], $refs);
  $stmt->execute(); $res = $stmt->get_result(); $payments = $res->fetch_all(MYSQLI_ASSOC); $stmt->close();
} else { $payments = []; }

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Manajemen Pembayaran - Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style> html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; } html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; } body.admin-has-sidebar { padding-left: 16rem; } </style>
</head>
<body class="admin-has-sidebar bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">

  <?php include 'sidebar.php'; ?>

  <main class="relative z-10 min-h-screen p-6">
    <div class="max-w-6xl mx-auto">

      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="text-2xl font-bold text-white">Manajemen Pembayaran</h1>
          <p class="text-sm text-gray-400">Tinjau bukti pembayaran — verifikasi, tandai Lunas, atau tolak.</p>
        </div>
      </div>

      <?php if ($flashError): ?><div class="mb-4 p-3 rounded bg-red-700 text-white"><?= e($flashError) ?></div><?php endif; ?>
      <?php if ($flashSuccess): ?><div class="mb-4 p-3 rounded bg-green-600 text-white"><?= e($flashSuccess) ?></div><?php endif; ?>

      <!-- Search -->
      <form method="GET" class="mb-4">
        <div class="flex gap-2">
          <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari ID pembayaran, ID pesanan, email, atau nama..." class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          <button type="submit" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded text-white">Cari</button>
        </div>
      </form>

      <!-- Table -->
      <div class="bg-gray-900/80 border border-gray-700 rounded-lg overflow-hidden">
        <table class="w-full text-sm">
          <thead class="text-gray-400 bg-gray-900/70">
            <tr>
              <th class="text-left px-4 py-3">#</th>
              <th class="text-left px-4 py-3">Pesanan</th>
              <th class="text-left px-4 py-3">Pelanggan</th>
              <th class="text-left px-4 py-3">Jumlah</th>
              <th class="text-left px-4 py-3">Status</th>
              <th class="text-right px-4 py-3">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($payments)): ?>
              <tr><td colspan="6" class="py-8 text-center text-gray-400">Tidak ada pembayaran ditemukan.</td></tr>
            <?php else: ?>
              <?php foreach ($payments as $p): ?>
                <tr class="border-t border-gray-800 hover:bg-gray-800/50 transition">
                  <td class="px-4 py-3 align-top"><?= e($p['pembayaran_id']) ?></td>
                  <td class="px-4 py-3 align-top">#<?= e($p['pesanan_id']) ?></td>
                  <td class="px-4 py-3 align-top"><div class="font-medium text-white"><?= e($p['user_nama'] ?: '-') ?></div><div class="text-xs text-gray-400"><?= e($p['user_email'] ?: '-') ?></div></td>
<td class="px-4 py-3 align-top">
  <div>Rp <?= number_format($p['jumlah'],0,',','.') ?></div>
  <div class="text-xs text-gray-400 mt-1">
    <?= e($p['metode']) ?>
    <?php if ($p['metode'] === 'Transfer Bank' && !empty($p['bank'])): ?>
      (<?= e($p['bank']) ?>)
    <?php elseif ($p['metode'] === 'E-Wallet' && !empty($p['ewallet'])): ?>
      (<?= e($p['ewallet']) ?>)
    <?php elseif ($p['metode'] === 'QRIS'): ?>
      (QRIS)
    <?php endif; ?>
  </div>
</td>
                  <td class="px-4 py-3 align-top"><div class="inline-block px-3 py-1 rounded text-sm <?= $p['status'] === 'Lunas' ? 'bg-green-600' : ($p['status'] === 'Gagal' ? 'bg-red-600' : 'bg-yellow-500 text-black') ?>"><?= e($p['status']) ?></div></td>
                  <td class="px-4 py-3 align-top text-right space-x-2">
                    <button onclick="openViewModal(<?= (int)$p['pembayaran_id'] ?>)" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded text-sm">Lihat</button>

                    <?php if ($p['status'] !== 'Lunas'): ?>
                      <form method="POST" class="inline-block" onsubmit="return confirm('Tandai pembayaran ini sebagai Lunas?');">
                        <input type="hidden" name="action" value="mark_lunas">
                        <input type="hidden" name="pembayaran_id" value="<?= (int)$p['pembayaran_id'] ?>">
                        <button type="submit" class="px-3 py-1 bg-green-600 hover:bg-green-700 rounded text-sm">Tandai Lunas</button>
                      </form>
                    <?php endif; ?>

                    <?php if ($p['status'] !== 'Gagal'): ?>
                      <form method="POST" class="inline-block" onsubmit="return confirm('Tandai pembayaran ini sebagai Gagal?');">
                        <input type="hidden" name="action" value="mark_gagal">
                        <input type="hidden" name="pembayaran_id" value="<?= (int)$p['pembayaran_id'] ?>">
                        <button type="submit" class="px-3 py-1 bg-red-600 hover:bg-red-700 rounded text-sm">Tolak</button>
                      </form>
                    <?php endif; ?>

                    <form method="POST" class="inline-block" onsubmit="return confirm('Hapus bukti pembayaran & catatan ini?');">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="pembayaran_id" value="<?= (int)$p['pembayaran_id'] ?>">
                      <button type="submit" class="px-3 py-1 bg-gray-700 hover:bg-gray-600 rounded text-sm">Hapus</button>
                    </form>
                  </td>
                </tr>

                <script type="application/json" id="payment-data-<?= (int)$p['pembayaran_id'] ?>">
                  <?= json_encode($p, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>
                </script>

              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="mt-4 flex items-center justify-between text-sm text-gray-300">
        <div>Menampilkan <?= number_format(count($payments)) ?> dari <?= number_format($totalRows) ?> pembayaran</div>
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

  <!-- View Modal -->
  <div id="modal_view" class="fixed inset-0 z-50 hidden items-center justify-center">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeViewModal()"></div>
    <div class="relative max-w-3xl w-full mx-4">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Bukti Pembayaran</div>
          <button onclick="closeViewModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <div id="view_body" class="p-4 text-sm text-gray-200" style="max-height:70vh; overflow:auto;"></div>
      </div>
    </div>
  </div>

<script>
  function openViewModal(id) {
    const el = document.getElementById('payment-data-' + id); if (!el) return; let data;
    try { data = JSON.parse(el.textContent); } catch (e) { console.error(e); return; }
    const body = document.getElementById('view_body'); body.innerHTML = '';

    const hdr = document.createElement('div'); hdr.className = 'mb-3'; hdr.innerHTML = `<div class="text-sm text-gray-400">Pembayaran #${data.pembayaran_id} — Pesanan #${data.pesanan_id}</div>`;
    body.appendChild(hdr);

    const info = document.createElement('div'); info.className = 'mb-3';
let metodeInfo = e(data.metode);

if (data.metode === 'Transfer Bank' && data.bank) {
  metodeInfo += ' (' + e(data.bank) + ')';
}
if (data.metode === 'E-Wallet' && data.ewallet) {
  metodeInfo += ' (' + e(data.ewallet) + ')';
}
if (data.metode === 'QRIS') {
  metodeInfo += ' (QRIS)';
}

info.innerHTML = `
  <div class="font-medium">Detail</div>
  <div>Metode: ${metodeInfo}</div>
  <div>Jumlah: Rp ${Number(data.jumlah).toLocaleString('id-ID')}</div>
  <div>Status: ${e(data.status)}</div>
  <div>Tanggal Bayar: ${data.tanggal_bayar ? e(data.tanggal_bayar) : '-'}</div>
`;
    body.appendChild(info);

    if (data.bukti) {
      const img = document.createElement('img'); img.src = '<?= $uploadDirWeb ?>' + data.bukti; img.className = 'w-full max-h-80 object-contain rounded-md border border-gray-700'; img.alt = 'Bukti Pembayaran';
      const wrap = document.createElement('div'); wrap.className = 'mb-3'; wrap.appendChild(img); body.appendChild(wrap);
    } else {
      const no = document.createElement('div'); no.className = 'text-gray-400'; no.textContent = 'Tidak ada bukti terlampir.'; body.appendChild(no);
    }

    const m = document.getElementById('modal_view'); m.classList.remove('hidden'); m.style.display = 'flex';
  }
  function closeViewModal() { const m = document.getElementById('modal_view'); m.classList.add('hidden'); m.style.display = 'none'; document.getElementById('view_body').innerHTML = ''; }

  function e(s) { return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }

  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { closeViewModal(); } });
</script>

</body>
</html>