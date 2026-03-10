<?php
session_start();
include '../conn.php';

// Cek login dan pastikan role admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$nama_admin = htmlspecialchars($_SESSION['nama']);

// --- Ambil statistik dari database ---
// Total pelanggan (role = 'pelanggan')
$total_pelanggan = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM users WHERE role = 'pelanggan'")) {
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $total_pelanggan = (int)($row['cnt'] ?? 0);
    $stmt->close();
}

// Total produk
$total_produk = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM produk")) {
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $total_produk = (int)($row['cnt'] ?? 0);
    $stmt->close();
}

// Total transaksi (pesanan) -- hitung semua pesanan kecuali yang dibatalkan
$total_transaksi = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM pesanan WHERE status != 'Dibatalkan'")) {
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $total_transaksi = (int)($row['cnt'] ?? 0);
    $stmt->close();
}

// Pendapatan: jumlah total pesanan yang bukan dibatalkan
$pendapatan = 0.0;
if ($stmt = $conn->prepare("SELECT SUM(total) AS s FROM pesanan WHERE status != 'Dibatalkan'")) {
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $pendapatan = (float)($row['s'] ?? 0.0);
    $stmt->close();
}

// Produk baru 30 hari terakhir (contoh metrik)
$produk_baru = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM produk WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")) {
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $produk_baru = (int)($row['cnt'] ?? 0);
    $stmt->close();
}

// Persentase / perubahan sederhana (placeholder: jika ingin kalkulasi real, butuh data historis)
// Untuk sekarang tampilkan '-' jika tidak ada perbandingan historis
$persen_pelanggan = '-';
$persen_transaksi = '-';
$selisih_pendapatan = '-';

// Ambil 5 transaksi terakhir (pesanan) beserta nama pelanggan
$recent_orders = [];
if ($stmt = $conn->prepare("
    SELECT ps.pesanan_id, ps.user_id, ps.total, ps.status, ps.tanggal_pesan, u.nama
    FROM pesanan ps
    LEFT JOIN users u ON u.user_id = ps.user_id
    ORDER BY ps.tanggal_pesan DESC, ps.pesanan_id DESC
    LIMIT 5
")) {
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $recent_orders[] = $r;
    }
    $stmt->close();
}

// Bila ingin memperkaya produk dalam transaksi (nama produk), kita bisa ambil detail pertama dari detail_pesanan per pesanan
// Ambil map pesanan_id => produk utama (nama_produk)
// Bila ingin memperkaya produk dalam transaksi (nama produk), kita ambil 1 produk contoh per pesanan
$orderProducts = [];
if (!empty($recent_orders)) {
    $ids = array_map(function($o){ return (int)$o['pesanan_id']; }, $recent_orders);
    // aman karena $ids sudah dipastikan integer (dari DB)
    $in = implode(',', $ids);

    $sql = "
        SELECT dp.pesanan_id, MIN(p.nama_produk) AS nama_produk
        FROM detail_pesanan dp
        JOIN produk_varian pv ON pv.varian_id = dp.varian_id
        JOIN produk p ON p.produk_id = pv.produk_id
        WHERE dp.pesanan_id IN ($in)
        GROUP BY dp.pesanan_id
    ";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $orderProducts[(int)$r['pesanan_id']] = $r['nama_produk'];
        }
        $stmt->close();
    } else {
        // fallback: kosongkan agar tidak memecah tampilan (dan log error jika perlu)
        error_log("Gagal prepare statement orderProducts: " . $conn->error);
    }
}
// --- Data Grafik Penjualan (12 bulan terakhir) ---
$chart_labels = [];
$chart_values = [];

$gStmt = $conn->prepare("
    SELECT 
        DATE_FORMAT(ps.tanggal_pesan, '%Y-%m') AS bulan,
        SUM(dp.jumlah * dp.harga) AS total_bulanan
    FROM pesanan ps
    JOIN detail_pesanan dp ON dp.pesanan_id = ps.pesanan_id
    WHERE ps.status != 'Dibatalkan'
    GROUP BY DATE_FORMAT(ps.tanggal_pesan, '%Y-%m')
    ORDER BY bulan ASC
");
if ($gStmt) {
    $gStmt->execute();
    $gRes = $gStmt->get_result();
    while ($row = $gRes->fetch_assoc()) {
        $chart_labels[] = $row['bulan'];
        $chart_values[] = (float)$row['total_bulanan'];
    }
    $gStmt->close();
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Admin - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

  <style>
    html, body {
      overflow-y: scroll;
      -ms-overflow-style: none;
      scrollbar-width: none;
    }
    html::-webkit-scrollbar, body::-webkit-scrollbar {
      display: none;
    }

    /* Safety: jika sidebar tersedia, beri padding kiri agar konten tidak tertutup */
    body.admin-has-sidebar {
      padding-left: 16rem; /* 64 = 16rem sesuai lebar sidebar */
    }
  </style>
</head>
<body class="admin-has-sidebar bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen relative overflow-hidden text-white">

  <!-- Background -->
  <div class="absolute inset-0 opacity-10 bg-[url('assets/tokobaju.jpeg')] bg-cover bg-center"></div>

  <!-- Include Sidebar (pastikan file sidebar.php menghasilkan #adminSidebar) -->
  <?php include 'sidebar.php'; ?>

  <!-- Layout Utama -->
  <div class="relative z-10 flex min-h-screen w-full">

    <!-- Konten Utama -->
    <main class="flex-1 p-6">

      <!-- Header kecil untuk mobile (toggle sidebar) -->
      <header class="sm:hidden flex items-center justify-between mb-6 bg-gray-900/70 border border-gray-700 rounded-lg p-3">
        <h1 class="font-bold text-lg">Dashboard Admin</h1>
        <button id="menuBtn" aria-controls="adminSidebar" aria-expanded="false" class="text-gray-300 hover:text-white px-2 py-1 rounded bg-gray-800/60">☰</button>
      </header>

      <!-- Judul Dashboard -->
      <div class="mb-8">
        <h2 class="text-3xl font-bold mb-1 text-white">Dashboard</h2>
        <p class="text-gray-400">Selamat datang kembali, <strong><?= $nama_admin ?></strong> 👋</p>
      </div>

      <!-- Ringkasan Data (Stat Cards) -->
      <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <div class="bg-gray-900/80 border border-gray-700 rounded-2xl p-6 shadow-md">
          <p class="text-gray-400 text-sm mb-2">Total Pelanggan</p>
          <h3 class="text-3xl font-bold text-white mb-1"><?= number_format($total_pelanggan, 0, ',', '.') ?></h3>
          <p class="text-green-400 text-xs"><?= $persen_pelanggan ?></p>
        </div>

        <div class="bg-gray-900/80 border border-gray-700 rounded-2xl p-6 shadow-md">
          <p class="text-gray-400 text-sm mb-2">Total Produk</p>
          <h3 class="text-3xl font-bold text-white mb-1"><?= number_format($total_produk,0,',','.') ?></h3>
          <p class="text-blue-400 text-xs"><?= $produk_baru ?> produk baru (30 hari)</p>
        </div>

        <div class="bg-gray-900/80 border border-gray-700 rounded-2xl p-6 shadow-md">
          <p class="text-gray-400 text-sm mb-2">Total Transaksi</p>
          <h3 class="text-3xl font-bold text-white mb-1"><?= number_format($total_transaksi,0,',','.') ?></h3>
          <p class="text-green-400 text-xs"><?= $persen_transaksi ?></p>
        </div>

        <div class="bg-gray-900/80 border border-gray-700 rounded-2xl p-6 shadow-md">
          <p class="text-gray-400 text-sm mb-2">Pendapatan</p>
          <h3 class="text-3xl font-bold text-white mb-1">Rp <?= number_format($pendapatan,0,',','.') ?></h3>
          <p class="text-yellow-400 text-xs"><?= $selisih_pendapatan ?></p>
        </div>
      </section>

      <!-- Grafik & Aktivitas -->
      <section class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">

        <!-- Grafik Penjualan (placeholder) -->
        <div class="lg:col-span-2 bg-gray-900/80 border border-gray-700 rounded-2xl shadow-md p-6">
          <h3 class="text-xl font-semibold text-white mb-4">Grafik Penjualan Bulanan</h3>
<div class="bg-gray-800/60 h-64 rounded-lg p-4">
  <canvas id="salesChart"></canvas>
</div>

        </div>

        <!-- Aktivitas Terbaru (dari pesanan & pengguna) -->
        <div class="bg-gray-900/80 border border-gray-700 rounded-2xl shadow-md p-6">
          <h3 class="text-xl font-semibold text-white mb-4">Aktivitas Terbaru</h3>
          <ul class="space-y-3 text-gray-300 text-sm">
            <?php
            // Tampilkan beberapa aktivitas: produk baru & pesanan terakhir (gabungan sederhana)
            // Produk baru (3)
            $pStmt = $conn->prepare("SELECT nama_produk, created_at FROM produk ORDER BY created_at DESC LIMIT 3");
            if ($pStmt) {
                $pStmt->execute();
                $pR = $pStmt->get_result();
                while ($pr = $pR->fetch_assoc()) {
                    echo '<li class="border-b border-gray-700 pb-2">👕 Produk baru <strong>' . htmlspecialchars($pr['nama_produk'], ENT_QUOTES, 'UTF-8') . '</strong> ditambahkan.</li>';
                }
                $pStmt->close();
            }
            // Pesanan terbaru (2)
            $oStmt = $conn->prepare("SELECT ps.pesanan_id, u.nama, ps.status FROM pesanan ps LEFT JOIN users u ON u.user_id = ps.user_id ORDER BY ps.tanggal_pesan DESC LIMIT 2");
            if ($oStmt) {
                $oStmt->execute();
                $oR = $oStmt->get_result();
                while ($orow = $oR->fetch_assoc()) {
                    echo '<li class="border-b border-gray-700 pb-2">💳 Transaksi dari <strong>' . htmlspecialchars($orow['nama'] ?? '—', ENT_QUOTES, 'UTF-8') . '</strong> status <strong>' . htmlspecialchars($orow['status'], ENT_QUOTES, 'UTF-8') . '</strong>.</li>';
                }
                $oStmt->close();
            }
            ?>
          </ul>
        </div>

      </section>

      <!-- Tabel Ringkasan Transaksi (5 terakhir) -->
      <section class="bg-gray-900/80 border border-gray-700 rounded-2xl shadow-md p-6 mb-8">
        <h3 class="text-xl font-semibold text-white mb-4">Transaksi Terbaru</h3>
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-gray-300">
            <thead class="border-b border-gray-700 text-gray-400">
              <tr>
                <th class="text-left py-2 px-3">ID</th>
                <th class="text-left py-2 px-3">Pelanggan</th>
                <th class="text-left py-2 px-3">Produk (sampel)</th>
                <th class="text-left py-2 px-3">Total</th>
                <th class="text-left py-2 px-3">Status</th>
                <th class="text-left py-2 px-3">Tanggal</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($recent_orders)): ?>
                <tr><td colspan="6" class="py-4 text-center text-gray-400">Belum ada transaksi.</td></tr>
              <?php else: ?>
                <?php foreach ($recent_orders as $r): 
                  $pid = (int)$r['pesanan_id'];
                  $pname = htmlspecialchars($r['nama'] ?? '—', ENT_QUOTES, 'UTF-8');
                  $product_sample = htmlspecialchars($orderProducts[$pid] ?? '—', ENT_QUOTES, 'UTF-8');
                  $totalDisplay = 'Rp ' . number_format((float)$r['total'],0,',','.');
                  $status = htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8');
                  $tgl = htmlspecialchars(date('d M Y', strtotime($r['tanggal_pesan'])), ENT_QUOTES, 'UTF-8');
                ?>
                <tr class="border-b border-gray-800 hover:bg-gray-800/60 transition">
                  <td class="py-2 px-3">#<?= $pid ?></td>
                  <td class="py-2 px-3"><?= $pname ?></td>
                  <td class="py-2 px-3"><?= $product_sample ?></td>
                  <td class="py-2 px-3"><?= $totalDisplay ?></td>
                  <td class="py-2 px-3"><?= $status ?></td>
                  <td class="py-2 px-3"><?= $tgl ?></td>
                </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Footer -->
      <footer class="text-center text-gray-500 text-xs mt-10 border-t border-gray-700 pt-4">
        &copy; <?= date("Y") ?> Penjualan Kaos - Dashboard Admin
      </footer>

    </main>

  </div>

  <!-- JS Sidebar Mobile: toggle #adminSidebar -->
  <script>
    (function(){
      const btn = document.getElementById("menuBtn");
      const sidebar = document.getElementById("adminSidebar"); // target specific sidebar id
      if (!sidebar) return;

      if (btn) {
        btn.addEventListener("click", () => {
          // mobile: toggle hidden/visible
          if (sidebar.classList.contains('hidden')) {
            sidebar.classList.remove('hidden');
            sidebar.style.display = 'flex';
            btn.setAttribute('aria-expanded', 'true');
          } else {
            sidebar.classList.add('hidden');
            sidebar.style.display = 'none';
            btn.setAttribute('aria-expanded', 'false');
          }
        });
      }

      // ensure when viewport resizes to desktop, sidebar visible and body class applied
      window.addEventListener('resize', () => {
        if (window.innerWidth >= 640) {
          sidebar.classList.remove('hidden');
          sidebar.style.display = 'flex';
          document.body.classList.add('admin-has-sidebar');
        }
      });
    })();
    document.addEventListener("DOMContentLoaded", function () {
    const ctx = document.getElementById('salesChart').getContext('2d');

    const chartLabels = <?= json_encode($chart_labels) ?>;
    const chartData = <?= json_encode($chart_values) ?>;

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: chartLabels,
            datasets: [{
                label: 'Pendapatan Bulanan',
                data: chartData,
                borderWidth: 2,
                tension: 0.3,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59,130,246,0.3)',
                fill: true,
                pointRadius: 4,
                pointBackgroundColor: '#60a5fa',
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { labels: { color: '#ddd' }},
            },
            scales: {
                x: { ticks: { color: '#ccc' }},
                y: { ticks: { color: '#ccc' }},
            }
        }
    });
});
  </script>

</body>
</html>
