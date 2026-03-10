<?php
session_start();
require_once '../conn.php';

// proteksi
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: login.php'); exit;
}

// helper
function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// default date range: last 30 days
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to   = $_GET['to'] ?? date('Y-m-d');
$export = isset($_GET['export']) ? $_GET['export'] : '';

// validate dates (basic)
$from_ts = strtotime($from);
$to_ts = strtotime($to);
if ($from_ts === false) $from = date('Y-m-d', strtotime('-30 days'));
if ($to_ts === false) $to = date('Y-m-d');

// build main summary queries
// 1) total orders, total revenue (from pesanan.total), total pembayaran (sum of pembayaran.jumlah where status='Lunas')
$sqlSummary = "SELECT
  (SELECT COUNT(*) FROM pesanan WHERE DATE(tanggal_pesan) BETWEEN ? AND ?) AS total_orders,
  (SELECT IFNULL(SUM(total),0) FROM pesanan WHERE DATE(tanggal_pesan) BETWEEN ? AND ?) AS revenue_orders,
  (SELECT IFNULL(SUM(jumlah),0) FROM pembayaran WHERE DATE(tanggal_bayar) BETWEEN ? AND ? AND status = 'Lunas') AS revenue_paid
";
$stmt = $conn->prepare($sqlSummary);
$stmt->bind_param('ssssss', $from, $to, $from, $to, $from, $to);
$stmt->execute();
$res = $stmt->get_result();
$summary = $res->fetch_assoc() ?? ['total_orders'=>0,'revenue_orders'=>0,'revenue_paid'=>0];
$stmt->close();

// 2) daily sales (sum total per day from pesanan)
$sqlDaily = "SELECT DATE(tanggal_pesan) as day, COUNT(*) as orders, IFNULL(SUM(total),0) as revenue FROM pesanan WHERE DATE(tanggal_pesan) BETWEEN ? AND ? GROUP BY DATE(tanggal_pesan) ORDER BY DATE(tanggal_pesan) ASC";
$sd = $conn->prepare($sqlDaily);
$sd->bind_param('ss', $from, $to);
$sd->execute(); $rd = $sd->get_result(); $daily = $rd->fetch_all(MYSQLI_ASSOC); $sd->close();

// 3) top products by quantity sold (join detail_pesanan -> produk_varian -> produk)
$sqlTop = "SELECT pr.produk_id, pr.nama_produk, SUM(dp.jumlah) as qty_sold, SUM(dp.jumlah * dp.harga) as revenue FROM detail_pesanan dp JOIN produk_varian pv ON dp.varian_id = pv.varian_id JOIN produk pr ON pv.produk_id = pr.produk_id JOIN pesanan p ON dp.pesanan_id = p.pesanan_id WHERE DATE(p.tanggal_pesan) BETWEEN ? AND ? GROUP BY pr.produk_id ORDER BY qty_sold DESC LIMIT 10";
$st = $conn->prepare($sqlTop);
$st->bind_param('ss', $from, $to);
$st->execute(); $rt = $st->get_result(); $top_products = $rt->fetch_all(MYSQLI_ASSOC); $st->close();

// 4) orders list (for export or table)
$sqlOrders = "SELECT p.pesanan_id, p.user_id, u.nama as user_nama, u.email as user_email, p.tanggal_pesan, p.status, p.total FROM pesanan p LEFT JOIN users u ON p.user_id = u.user_id WHERE DATE(p.tanggal_pesan) BETWEEN ? AND ? ORDER BY p.tanggal_pesan DESC";
$so = $conn->prepare($sqlOrders);
$so->bind_param('ss', $from, $to);
$so->execute(); $ro = $so->get_result(); $orders = $ro->fetch_all(MYSQLI_ASSOC); $so->close();

// Export CSV support
if ($export === 'csv') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=laporan_penjualan_' . $from . '_to_' . $to . '.csv');
  $out = fopen('php://output', 'w');
  // header
  fputcsv($out, ['Tipe','ID','Tanggal','Pelanggan','Email','Status','Total']);
  foreach ($orders as $o) {
    fputcsv($out, ['order', $o['pesanan_id'], $o['tanggal_pesan'], $o['user_nama'], $o['user_email'], $o['status'], $o['total']]);
    // load items for each order
    $qi = $conn->prepare('SELECT pr.nama_produk, pv.ukuran, pv.warna, dp.jumlah, dp.harga FROM detail_pesanan dp JOIN produk_varian pv ON dp.varian_id = pv.varian_id JOIN produk pr ON pv.produk_id = pr.produk_id WHERE dp.pesanan_id = ?');
    $qi->bind_param('i', $o['pesanan_id']); $qi->execute(); $ri = $qi->get_result();
    while ($it = $ri->fetch_assoc()) {
      fputcsv($out, ['item', '', '', $it['nama_produk'] . ' (Uk:' . $it['ukuran'] . ', ' . ($it['warna']?:'-') . ')', '', '', $it['jumlah'] . ' x ' . $it['harga']]);
    }
    $qi->close();
  }
  fclose($out);
  exit;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Laporan Penjualan - Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
  <style> html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; } html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; } body.admin-has-sidebar { padding-left: 16rem; } </style>
</head>
<body class="admin-has-sidebar bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen text-gray-100">
  <?php include 'sidebar.php'; ?>
  <main class="relative z-10 min-h-screen p-6">
    <div class="max-w-6xl mx-auto">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="text-2xl font-bold text-white">Laporan Penjualan</h1>
          <p class="text-sm text-gray-400">Ringkasan penjualan berdasarkan rentang tanggal.</p>
        </div>
<div class="flex items-center gap-2">
  <form method="GET" class="flex items-center gap-2">
    <label class="text-xs text-gray-300">Dari</label>
    <input type="date" name="from" value="<?= e($from) ?>" class="bg-gray-800 border border-gray-700 rounded px-2 py-1 text-gray-100">
    <label class="text-xs text-gray-300">Sampai</label>
    <input type="date" name="to" value="<?= e($to) ?>" class="bg-gray-800 border border-gray-700 rounded px-2 py-1 text-gray-100">
    <button type="submit" class="px-3 py-1 bg-blue-600 hover:bg-blue-700 rounded text-white text-sm">Terapkan</button>
  </form>

  <!-- Tombol Cetak Laporan -->
  <a href="laporan_print.php?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>"
     class="px-3 py-1 bg-green-600 hover:bg-green-700 rounded text-white text-sm"
     target="_blank">
     Cetak
  </a>

  <!-- Tombol Export CSV -->
  <a href="?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=csv"
     class="px-3 py-1 bg-gray-700 hover:bg-gray-600 rounded text-white text-sm">
     Export CSV
  </a>
</div>

      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-4">
          <div class="text-sm text-gray-400">Total Pesanan</div>
          <div class="text-2xl font-bold mt-2"><?= number_format($summary['total_orders']) ?></div>
        </div>
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-4">
          <div class="text-sm text-gray-400">Total (Pesanan)</div>
          <div class="text-2xl font-bold mt-2">Rp <?= number_format($summary['revenue_orders'],0,',','.') ?></div>
        </div>
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-4">
          <div class="text-sm text-gray-400">Total (Terbayar)</div>
          <div class="text-2xl font-bold mt-2">Rp <?= number_format($summary['revenue_paid'],0,',','.') ?></div>
        </div>
      </div>

      <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-4 mb-6">
        <canvas id="chartDaily" style="width:100%; height:220px;"></canvas>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-4">
          <h3 class="text-lg font-semibold text-white mb-3">Top Produk (by qty)</h3>
          <?php if (empty($top_products)): ?>
            <div class="text-gray-400">Tidak ada data produk dalam rentang ini.</div>
          <?php else: ?>
            <ol class="list-decimal list-inside space-y-2 text-sm text-gray-200">
              <?php foreach ($top_products as $tp): ?>
                <li>
                  <div class="flex justify-between items-center">
                    <div>
                      <div class="font-medium"><?= e($tp['nama_produk']) ?></div>
                      <div class="text-xs text-gray-400">Terjual: <?= number_format($tp['qty_sold']) ?> — Pendapatan: Rp <?= number_format($tp['revenue'],0,',','.') ?></div>
                    </div>
                    <div class="text-sm text-gray-300">€</div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ol>
          <?php endif; ?>
        </div>

        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-4">
          <h3 class="text-lg font-semibold text-white mb-3">Daftar Pesanan (<?= number_format(count($orders)) ?>)</h3>
          <div class="text-sm text-gray-300 overflow-auto" style="max-height:300px;">
            <table class="w-full text-sm">
              <thead class="text-gray-400"><tr><th class="text-left">#</th><th class="text-left">Tgl</th><th class="text-left">Pelanggan</th><th class="text-right">Total</th></tr></thead>
              <tbody>
                <?php foreach ($orders as $o): ?>
                  <tr class="border-t border-gray-800">
                    <td class="py-2"><?= e($o['pesanan_id']) ?></td>
                    <td class="py-2"><?= e(date('d M Y H:i', strtotime($o['tanggal_pesan']))) ?></td>
                    <td class="py-2"><?= e($o['user_nama'] ?: $o['user_email']) ?></td>
                    <td class="py-2 text-right">Rp <?= number_format($o['total'],0,',','.') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

    </div>
  </main>

<script>
  // prepare chart data from PHP
  const dailyLabels = <?= json_encode(array_map(fn($r)=>$r['day'],$daily)) ?>;
  const dailyData = <?= json_encode(array_map(fn($r)=>(float)$r['revenue'],$daily)) ?>;

  const ctx = document.getElementById('chartDaily');
  if (ctx) {
    new Chart(ctx, {
      type: 'bar',
      data: {
        labels: dailyLabels,
        datasets: [{ label: 'Pendapatan (Rp)', data: dailyData }]
      },
      options: { responsive: true, scales: { y: { ticks: { callback: function(v){ return v.toLocaleString('id-ID'); } } } } }
    });
  }
</script>

</body>
</html>
