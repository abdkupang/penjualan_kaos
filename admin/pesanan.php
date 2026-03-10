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

// Handle POST actions: update_status / delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'update_status') {
    $pesanan_id = (int)($_POST['pesanan_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $allowed = ['Diproses','Dikonfirmasi','Dikirim','Selesai','Dibatalkan'];
    if ($pesanan_id <= 0 || !in_array($status, $allowed)) {
      $_SESSION['error'] = "Data status tidak valid.";
      header("Location: pesanan.php"); exit;
    }
    $u = $conn->prepare("UPDATE pesanan SET status = ?, updated_at = NOW() WHERE pesanan_id = ?");
    if (!$u) { $_SESSION['error'] = "Query error: " . $conn->error; header("Location: pesanan.php"); exit; }
    $u->bind_param('si', $status, $pesanan_id);
    if ($u->execute()) { $_SESSION['success'] = "Status pesanan diperbarui."; } else { $_SESSION['error'] = "Gagal memperbarui status: " . $u->error; }
    $u->close(); header("Location: pesanan.php"); exit;
  }

  if ($action === 'delete') {
    $pesanan_id = (int)($_POST['pesanan_id'] ?? 0);
    if ($pesanan_id <= 0) { $_SESSION['error'] = "Pesanan ID tidak valid."; header("Location: pesanan.php"); exit; }
    // delete pembayaran first not necessary due to FK cascade but safe
    $d = $conn->prepare("DELETE FROM pesanan WHERE pesanan_id = ?"); $d->bind_param('i', $pesanan_id);
    if ($d->execute()) { $_SESSION['success'] = "Pesanan berhasil dihapus."; } else { $_SESSION['error'] = "Gagal menghapus pesanan: " . $d->error; }
    $d->close(); header("Location: pesanan.php"); exit;
  }
}

// Listing: search & pagination
$search = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12; $offset = ($page - 1) * $perPage;

// count total
$countSql = "SELECT COUNT(*) AS cnt FROM pesanan p LEFT JOIN users u ON p.user_id = u.user_id";
$countParams = [];
if ($search !== '') {
  $countSql .= " WHERE (p.pesanan_id = ? OR u.email LIKE ? OR u.nama LIKE ? )";
  $countParams = [$search, "%$search%", "%$search%"];
}
$countStmt = $conn->prepare($countSql);
if ($countStmt) {
  if (!empty($countParams)) {
    // bind types: if first param is numeric use i otherwise s
    $types = is_numeric($countParams[0]) ? 'iss' : 'sss';
    $countStmt->bind_param($types, ...$countParams);
  }
  $countStmt->execute(); $cr = $countStmt->get_result(); $totalRows = (int)($cr->fetch_assoc()['cnt'] ?? 0); $countStmt->close();
} else { $totalRows = 0; }
$totalPages = max(1, ceil($totalRows / $perPage));

// fetch rows
$sql = "SELECT p.pesanan_id, p.user_id, p.alamat_id, p.tanggal_pesan, p.status, p.total, p.catatan, u.nama AS user_nama, u.email AS user_email FROM pesanan p LEFT JOIN users u ON p.user_id = u.user_id";
$params = [];
if ($search !== '') {
  $sql .= " WHERE (p.pesanan_id = ? OR u.email LIKE ? OR u.nama LIKE ? )";
  $params = [$search, "%$search%", "%$search%"];
}
$sql .= " ORDER BY p.tanggal_pesan DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
  // build types/bind
  $types = '';
  $bindVals = [];
  if (!empty($params)) {
    $types .= is_numeric($params[0]) ? 'iss' : 'sss';
    foreach ($params as $p) $bindVals[] = $p;
  }
  $types .= 'ii'; $bindVals[] = $perPage; $bindVals[] = $offset;
  $refs = []; $refs[] = &$types; foreach ($bindVals as $k => $v) { $refs[] = &$bindVals[$k]; }
  call_user_func_array([$stmt, 'bind_param'], $refs);
  $stmt->execute(); $res = $stmt->get_result(); $orders = $res->fetch_all(MYSQLI_ASSOC); $stmt->close();
} else { $orders = []; }

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Manajemen Pesanan - Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style> html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; } html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; } body.admin-has-sidebar { padding-left: 16rem; } </style>
</head>
<body class="admin-has-sidebar bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">

  <?php include 'sidebar.php'; ?>

  <main class="relative z-10 min-h-screen p-6">
    <div class="max-w-6xl mx-auto">

      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="text-2xl font-bold text-white">Daftar Pesanan</h1>
          <p class="text-sm text-gray-400">Kelola pesanan pelanggan — lihat detail, ubah status, atau hapus.</p>
        </div>
      </div>

      <?php if ($flashError): ?><div class="mb-4 p-3 rounded bg-red-700 text-white"><?= e($flashError) ?></div><?php endif; ?>
      <?php if ($flashSuccess): ?><div class="mb-4 p-3 rounded bg-green-600 text-white"><?= e($flashSuccess) ?></div><?php endif; ?>

      <!-- Search -->
      <form method="GET" class="mb-4">
        <div class="flex gap-2">
          <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari ID pesanan, email pengguna, atau nama..." class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
          <button type="submit" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded text-white">Cari</button>
        </div>
      </form>

      <!-- Table -->
      <div class="bg-gray-900/80 border border-gray-700 rounded-lg overflow-hidden">
        <table class="w-full text-sm">
          <thead class="text-gray-400 bg-gray-900/70">
            <tr>
              <th class="text-left px-4 py-3">#</th>
              <th class="text-left px-4 py-3">Pelanggan</th>
              <th class="text-left px-4 py-3">Tanggal</th>
              <th class="text-left px-4 py-3">Total</th>
              <th class="text-left px-4 py-3">Status</th>
              <th class="text-right px-4 py-3">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($orders)): ?>
              <tr><td colspan="6" class="py-8 text-center text-gray-400">Tidak ada pesanan ditemukan.</td></tr>
            <?php else: ?>
              <?php foreach ($orders as $o): ?>
                <tr class="border-t border-gray-800 hover:bg-gray-800/50 transition">
                  <td class="px-4 py-3 align-top"><?= e($o['pesanan_id']) ?></td>
                  <td class="px-4 py-3 align-top">
                    <div class="font-medium text-white"><?= e($o['user_nama'] ?: '-') ?></div>
                    <div class="text-xs text-gray-400"><?= e($o['user_email'] ?: '-') ?></div>
                  </td>
                  <td class="px-4 py-3 align-top"><?= e(date('d M Y H:i', strtotime($o['tanggal_pesan']))) ?></td>
                  <td class="px-4 py-3 align-top">Rp <?= number_format($o['total'],0,',','.') ?></td>
                  <td class="px-4 py-3 align-top">
                    <div class="inline-block px-3 py-1 rounded text-sm <?= $o['status'] === 'Selesai' ? 'bg-green-600' : ($o['status'] === 'Dibatalkan' ? 'bg-red-600' : 'bg-yellow-500 text-black') ?>"><?= e($o['status']) ?></div>
                  </td>
                  <td class="px-4 py-3 align-top text-right space-x-2">
                    <button onclick="openDetailModal(<?= (int)$o['pesanan_id'] ?>)" class="px-3 py-1 bg-gray-800 hover:bg-gray-700 rounded text-sm">Lihat</button>

                    <form method="POST" class="inline-block" onsubmit="return confirm('Hapus pesanan ini? Semua data terkait akan dihapus.');">
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="pesanan_id" value="<?= (int)$o['pesanan_id'] ?>">
                      <button type="submit" class="px-3 py-1 bg-red-600 hover:bg-red-700 rounded text-sm">Hapus</button>
                    </form>

                    <button onclick="openStatusModal(<?= (int)$o['pesanan_id'] ?>, '<?= e($o['status']) ?>')" class="px-3 py-1 bg-blue-600 hover:bg-blue-700 rounded text-sm">Ubah Status</button>
                  </td>
                </tr>

                <script type="application/json" id="order-data-<?= (int)$o['pesanan_id'] ?>">
                  <?php
                  // prepare details: items and address and payment summary
                  $items = [];
                  $qi = $conn->prepare("SELECT dp.detail_id, dp.jumlah, dp.harga, pv.ukuran, pv.warna, pr.nama_produk FROM detail_pesanan dp JOIN produk_varian pv ON dp.varian_id = pv.varian_id JOIN produk pr ON pv.produk_id = pr.produk_id WHERE dp.pesanan_id = ?");
                  $qi->bind_param('i', $o['pesanan_id']); $qi->execute(); $ri = $qi->get_result(); while ($row = $ri->fetch_assoc()) { $items[] = $row; } $qi->close();

                  $addr = null;
                  if ($o['alamat_id']) {
                    $qa = $conn->prepare("SELECT nama_penerima, phone, alamat, kota, provinsi, kode_pos FROM alamat_pengiriman WHERE alamat_id = ? LIMIT 1");
                    $qa->bind_param('i', $o['alamat_id']); $qa->execute(); $ra = $qa->get_result(); $addr = $ra->fetch_assoc(); $qa->close();
                  }

                  $pay = null;
$qp = $conn->prepare("
  SELECT metode, bank, ewallet, jumlah, status, bukti, tanggal_bayar
  FROM pembayaran
  WHERE pesanan_id = ?
  LIMIT 1
");
                  $qp->bind_param('i', $o['pesanan_id']); $qp->execute(); $rp = $qp->get_result(); $pay = $rp->fetch_assoc(); $qp->close();

                  echo json_encode(['order'=> $o, 'items' => $items, 'alamat' => $addr, 'pembayaran' => $pay], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT);
                  ?>
                </script>

              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="mt-4 flex items-center justify-between text-sm text-gray-300">
        <div>Menampilkan <?= number_format(count($orders)) ?> dari <?= number_format($totalRows) ?> pesanan</div>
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

  <!-- Detail Modal -->
  <div id="modal_detail" class="fixed inset-0 z-50 hidden items-center justify-center">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeDetailModal()"></div>
    <div class="relative max-w-3xl w-full mx-4">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Detail Pesanan</div>
          <button onclick="closeDetailModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <div id="detail_body" class="p-4 text-sm text-gray-200" style="max-height:60vh; overflow:auto;"></div>
      </div>
    </div>
  </div>

  <!-- Status Modal -->
  <div id="modal_status" class="fixed inset-0 z-50 hidden items-center justify-center">
    <div class="absolute inset-0 bg-black opacity-50" onclick="closeStatusModal()"></div>
    <div class="relative max-w-md w-full mx-4">
      <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
          <div class="text-sm font-semibold">Ubah Status Pesanan</div>
          <button onclick="closeStatusModal()" class="text-gray-300 hover:text-white">&times;</button>
        </div>
        <form id="form_status" method="POST" action="pesanan.php" class="p-4 space-y-3">
          <input type="hidden" name="action" value="update_status">
          <input type="hidden" name="pesanan_id" id="status_pesanan_id" value="">
          <div>
            <label class="block text-sm text-gray-300 mb-1">Status</label>
            <select name="status" id="status_select" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
              <option>Diproses</option>
              <option>Dikonfirmasi</option>
              <option>Dikirim</option>
              <option>Selesai</option>
              <option>Dibatalkan</option>
            </select>
          </div>
          <div class="flex justify-end gap-2">
            <button type="button" onclick="closeStatusModal()" class="px-4 py-2 rounded bg-gray-700 hover:bg-gray-600 text-white">Batal</button>
            <button type="submit" class="px-4 py-2 rounded bg-blue-600 hover:bg-blue-700 text-white">Simpan</button>
          </div>
        </form>
      </div>
    </div>
  </div>

<script>
  function openDetailModal(id) {
    const el = document.getElementById('order-data-' + id);
    if (!el) return;
    let data; try { data = JSON.parse(el.textContent); } catch (e) { console.error(e); return; }

    const body = document.getElementById('detail_body'); body.innerHTML = '';

    const hdr = document.createElement('div'); hdr.className = 'mb-3';
    hdr.innerHTML = `<div class="text-sm text-gray-400">Pesanan #${data.order.pesanan_id} — ${data.order.user_nama || '-'} (${data.order.user_email || '-'})</div>`;
    body.appendChild(hdr);

    if (data.alamat) {
      const a = data.alamat;
      const addr = document.createElement('div'); addr.className = 'mb-3 text-sm text-gray-200';
      addr.innerHTML = `<div class="font-medium">Alamat Pengiriman</div><div>${e(a.nama_penerima)} - ${e(a.phone)}</div><div>${e(a.alamat)}</div><div>${e(a.kota)} - ${e(a.provinsi)} ${e(a.kode_pos)}</div>`;
      body.appendChild(addr);
    }

    const itemsWrap = document.createElement('div'); itemsWrap.className = 'mb-3';
    itemsWrap.innerHTML = '<div class="font-medium mb-2">Items</div>';
    const ul = document.createElement('div'); ul.className = 'space-y-2';
    data.items.forEach(it => {
      const dv = document.createElement('div'); dv.className = 'p-2 bg-gray-800 border border-gray-700 rounded';
      dv.innerHTML = `<div class="text-sm font-medium">${e(it.nama_produk)}</div><div class="text-xs text-gray-400">Ukuran: ${e(it.ukuran)} ${it.warna ? ' • Warna: ' + e(it.warna) : ''}</div><div class="text-sm">Jumlah: ${e(it.jumlah)} — Harga: Rp ${Number(it.harga).toLocaleString('id-ID')}</div>`;
      ul.appendChild(dv);
    });
    itemsWrap.appendChild(ul); body.appendChild(itemsWrap);

    const note = document.createElement('div'); note.className = 'mb-3 text-sm text-gray-300';
    note.innerHTML = `<div class="font-medium">Catatan</div><div>${e(data.order.catatan || '-')}</div>`;
    body.appendChild(note);

    const payWrap = document.createElement('div'); payWrap.className = 'text-sm';
    if (data.pembayaran) {
let metodeInfo = e(data.pembayaran.metode);

if (data.pembayaran.metode === 'Transfer Bank' && data.pembayaran.bank) {
  metodeInfo += ' (' + e(data.pembayaran.bank) + ')';
}
else if (data.pembayaran.metode === 'E-Wallet' && data.pembayaran.ewallet) {
  metodeInfo += ' (' + e(data.pembayaran.ewallet) + ')';
}
else if (data.pembayaran.metode === 'QRIS') {
  metodeInfo += ' (QRIS)';
}

payWrap.innerHTML = `
  <div class="font-medium">Pembayaran</div>
  <div>Metode: ${metodeInfo}</div>
  <div>Jumlah: Rp ${Number(data.pembayaran.jumlah).toLocaleString('id-ID')}</div>
  <div>Status: ${e(data.pembayaran.status)}</div>
`;
    } else {
      payWrap.innerHTML = '<div class="font-medium">Pembayaran</div><div class="text-gray-400">Belum ada bukti pembayaran.</div>';
    }
    body.appendChild(payWrap);

    const m = document.getElementById('modal_detail'); m.classList.remove('hidden'); m.style.display = 'flex';
  }

  function closeDetailModal() { const m = document.getElementById('modal_detail'); m.classList.add('hidden'); m.style.display = 'none'; document.getElementById('detail_body').innerHTML = ''; }

  function openStatusModal(id, current) { document.getElementById('status_pesanan_id').value = id; document.getElementById('status_select').value = current; const m = document.getElementById('modal_status'); m.classList.remove('hidden'); m.style.display = 'flex'; }
  function closeStatusModal() { const m = document.getElementById('modal_status'); m.classList.add('hidden'); m.style.display = 'none'; document.getElementById('form_status').reset(); }

  // helper e() in client for safe text insertion
  function e(s) { return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }

  // esc to close
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { closeDetailModal(); closeStatusModal(); } });
</script>

</body>
</html>
