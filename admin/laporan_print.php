<?php
session_start();
require_once '../conn.php';

// proteksi
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  header('Location: login.php'); exit;
}

function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to   = $_GET['to'] ?? date('Y-m-d');

// validate dates
$from_ts = strtotime($from); $to_ts = strtotime($to);
if ($from_ts === false) $from = date('Y-m-d', strtotime('-30 days'));
if ($to_ts === false) $to = date('Y-m-d');

// summary
$sqlSummary = "SELECT
  (SELECT COUNT(*) FROM pesanan WHERE DATE(tanggal_pesan) BETWEEN ? AND ?) AS total_orders,
  (SELECT IFNULL(SUM(total),0) FROM pesanan WHERE DATE(tanggal_pesan) BETWEEN ? AND ?) AS revenue_orders,
  (SELECT IFNULL(SUM(jumlah),0) FROM pembayaran WHERE DATE(tanggal_bayar) BETWEEN ? AND ? AND status = 'Lunas') AS revenue_paid
";
$stmt = $conn->prepare($sqlSummary);
$stmt->bind_param('ssssss', $from, $to, $from, $to, $from, $to);
$stmt->execute(); $res = $stmt->get_result(); $summary = $res->fetch_assoc() ?? ['total_orders'=>0,'revenue_orders'=>0,'revenue_paid'=>0]; $stmt->close();

// orders list
$sqlOrders = "SELECT p.pesanan_id, p.user_id, u.nama as user_nama, u.email as user_email, p.tanggal_pesan, p.status, p.total FROM pesanan p LEFT JOIN users u ON p.user_id = u.user_id WHERE DATE(p.tanggal_pesan) BETWEEN ? AND ? ORDER BY p.tanggal_pesan DESC";
$so = $conn->prepare($sqlOrders);
$so->bind_param('ss', $from, $to);
$so->execute(); $ro = $so->get_result(); $orders = $ro->fetch_all(MYSQLI_ASSOC); $so->close();

// top products
$sqlTop = "SELECT pr.produk_id, pr.nama_produk, SUM(dp.jumlah) as qty_sold, SUM(dp.jumlah * dp.harga) as revenue FROM detail_pesanan dp JOIN produk_varian pv ON dp.varian_id = pv.varian_id JOIN produk pr ON pv.produk_id = pr.produk_id JOIN pesanan p ON dp.pesanan_id = p.pesanan_id WHERE DATE(p.tanggal_pesan) BETWEEN ? AND ? GROUP BY pr.produk_id ORDER BY qty_sold DESC LIMIT 10";
$st = $conn->prepare($sqlTop);
$st->bind_param('ss', $from, $to);
$st->execute(); $rt = $st->get_result(); $top_products = $rt->fetch_all(MYSQLI_ASSOC); $st->close();

// company info (hard-coded, can be changed)
$company = [
  'name' => 'Penjualan Kaos',
  'address' => "Jl. Contoh No.123, Jakarta",
  'phone' => '+62 812 3456 7890',
  'website' => 'www.penjualan-kaos.example'
];

?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Cetak Laporan Penjualan <?= e($from) ?> sampai <?= e($to) ?></title>
  <style>
    /* A4 print styling */
    @page { size: A4 portrait; margin: 20mm; }
    @media print {
      body { -webkit-print-color-adjust: exact; }
      .no-print { display: none !important; }
    }

    body { font-family: Arial, Helvetica, sans-serif; color:#111; background: #fff; }
    .sheet { width: 210mm; margin: 0 auto; }
    header { display:flex; justify-content:space-between; align-items:center; margin-bottom:8mm; }
    .brand { display:flex; gap:12px; align-items:center; }
    .brand img { width:64px; height:64px; object-fit:cover; border-radius:6px; }
    h1 { margin:0; font-size:18pt; }
    .meta { text-align:right; font-size:10pt; }

    .summary { display:flex; gap:12px; margin-bottom:8mm; }
    .card { border:1px solid #333; padding:8px 10px; flex:1; border-radius:6px; }
    .card .label { font-size:9pt; color:#444; }
    .card .value { font-size:14pt; font-weight:700; margin-top:6px; }

    table { width:100%; border-collapse:collapse; font-size:10pt; }
    th, td { border:1px solid #ddd; padding:6px 8px; }
    th { background:#f3f3f3; }

    .small { font-size:9pt; color:#333; }
    footer { margin-top:10mm; font-size:9pt; }

    .right { text-align:right; }
  </style>
</head>
<body>
  <div class="sheet">
    <header>
      <div class="brand">
        <img src="/assets/logo_small.png" onerror="this.onerror=null;this.src='https://cdn-icons-png.flaticon.com/512/892/892781.png'" alt="logo">
        <div>
          <h1><?= e($company['name']) ?></h1>
          <div class="small"><?= e($company['address']) ?> · <?= e($company['phone']) ?> · <?= e($company['website']) ?></div>
        </div>
      </div>
      <div class="meta">
        <div>Laporan Penjualan</div>
        <div><?= date('d M Y', strtotime($from)) ?> &mdash; <?= date('d M Y', strtotime($to)) ?></div>
        <div class="small">Dicetak: <?= date('d M Y H:i') ?></div>
      </div>
    </header>

    <section class="summary">
      <div class="card">
        <div class="label">Total Pesanan</div>
        <div class="value"><?= number_format($summary['total_orders']) ?></div>
      </div>
      <div class="card">
        <div class="label">Total Nilai Pesanan</div>
        <div class="value">Rp <?= number_format($summary['revenue_orders'],0,',','.') ?></div>
      </div>
      <div class="card">
        <div class="label">Total Terbayar (Lunas)</div>
        <div class="value">Rp <?= number_format($summary['revenue_paid'],0,',','.') ?></div>
      </div>
    </section>

    <section>
      <h2 style="font-size:12pt; margin:0 0 6px 0;">Daftar Pesanan</h2>
      <table>
        <thead>
          <tr>
            <th style="width:10mm;">#</th>
            <th>Pelanggan</th>
            <th style="width:30mm;">Tanggal</th>
            <th style="width:30mm;">Status</th>
            <th style="width:30mm;" class="right">Total</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td><?= e($o['pesanan_id']) ?></td>
              <td><?= e($o['user_nama'] ?: $o['user_email']) ?></td>
              <td><?= e(date('d M Y H:i', strtotime($o['tanggal_pesan']))) ?></td>
              <td><?= e($o['status']) ?></td>
              <td class="right">Rp <?= number_format($o['total'],0,',','.') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <section style="margin-top:8mm;">
      <h2 style="font-size:12pt; margin:0 0 6px 0;">Top Produk (<?= count($top_products) ?>)</h2>
      <table>
        <thead>
          <tr><th style="width:10mm;">#</th><th>Produk</th><th style="width:30mm;" class="right">Qty Terjual</th><th style="width:40mm;" class="right">Pendapatan</th></tr>
        </thead>
        <tbody>
          <?php $i=1; foreach($top_products as $tp): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= e($tp['nama_produk']) ?></td>
              <td class="right"><?= number_format($tp['qty_sold']) ?></td>
              <td class="right">Rp <?= number_format($tp['revenue'],0,',','.') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <footer>
      <div class="small">Catatan: Laporan ini dihasilkan berdasarkan data dalam sistem. Pastikan backup sebelum melakukan perubahan data.</div>
      <div style="margin-top:8mm;">&nbsp;</div>
      <div style="display:flex; justify-content:space-between; margin-top:12mm;">
        <div class="small">Diperiksa oleh</div>
        <div class="small">Dibuat oleh Admin</div>
      </div>
    </footer>

  </div>

  <div style="position:fixed; right:16px; top:16px;" class="no-print">
    <button onclick="window.print()" style="padding:8px 12px; background:#2563eb; color:#fff; border:none; border-radius:6px; cursor:pointer;">Cetak (A4)</button>
    <a href="laporan.php?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>" style="margin-left:8px; color:#444; text-decoration:none;">Kembali</a>
  </div>

</body>
</html>
