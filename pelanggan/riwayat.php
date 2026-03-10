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

// search default untuk navbar
$search = $_GET['q'] ?? '';

// cart count untuk navbar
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

// Ambil daftar pesanan user (header)
$orders = [];
$hStmt = $conn->prepare("SELECT pesanan_id, tanggal_pesan, status, total, catatan, created_at FROM pesanan WHERE user_id = ? ORDER BY tanggal_pesan DESC, pesanan_id DESC");
if ($hStmt) {
    $hStmt->bind_param("i", $user_id);
    $hStmt->execute();
    $hRes = $hStmt->get_result();
    while ($row = $hRes->fetch_assoc()) {
        $orders[] = $row;
    }
    $hStmt->close();
}

// Untuk mengurangi jumlah query: ambil semua detail_pesanan dan pembayaran untuk pesanan yang ada
$orderIds = array_map(function($o){ return (int)$o['pesanan_id']; }, $orders);
$detailsByOrder = [];
$paymentsByOrder = [];

if (!empty($orderIds)) {
    // ambil detail_pesanan dengan join ke produk & varian
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $types = str_repeat('i', count($orderIds));
    $sql = "
        SELECT dp.pesanan_id, dp.varian_id, dp.jumlah, dp.harga,
               p.nama_produk, p.gambar,
               pv.ukuran, pv.warna
        FROM detail_pesanan dp
        JOIN produk_varian pv ON pv.varian_id = dp.varian_id
        JOIN produk p ON p.produk_id = pv.produk_id
        WHERE dp.pesanan_id IN ($placeholders)
        ORDER BY dp.detail_id ASC
    ";
    $dStmt = $conn->prepare($sql);
    if ($dStmt) {
        // bind params dynamically
        $dStmt->bind_param($types, ...$orderIds);
        $dStmt->execute();
        $dRes = $dStmt->get_result();
        while ($d = $dRes->fetch_assoc()) {
            $pid = $d['pesanan_id'];
            $detailsByOrder[$pid][] = $d;
        }
        $dStmt->close();
    }

    // ambil pembayaran terkait (jika ada)
    $pSql = "SELECT pembayaran_id, pesanan_id, metode, bank, ewallet, jumlah, status, bukti, tanggal_bayar
FROM pembayaran
WHERE pesanan_id IN ($placeholders)
";
    $pStmt = $conn->prepare($pSql);
    if ($pStmt) {
        $pStmt->bind_param($types, ...$orderIds);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        while ($p = $pRes->fetch_assoc()) {
            $paymentsByOrder[$p['pesanan_id']] = $p;
        }
        $pStmt->close();
    }
}

/**
 * Helper untuk detect tipe file (image/pdf) dari nama file path relatif (uploads/...)
 * returns: 'image' | 'pdf' | 'other'
 */
function detect_bukti_type($path) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) return 'image';
    if ($ext === 'pdf') return 'pdf';
    return 'other';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Riwayat Pesanan - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; }
    html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; }
    .glass { background: rgba(17,24,39,0.7); backdrop-filter: blur(6px); }
    /* modal backdrop */
    .modal-backdrop { background: rgba(2,6,23,0.6); }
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
    <div class="max-w-6xl mx-auto px-4">
      <h1 class="text-2xl font-bold mb-4">Riwayat Pesanan</h1>

      <?php if ($flashError): ?>
        <div class="mb-4 p-3 rounded-lg bg-red-700 text-white"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if ($flashSuccess): ?>
        <div class="mb-4 p-3 rounded-lg bg-green-600 text-white"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <?php if (empty($orders)): ?>
        <div class="bg-gray-900/80 border border-gray-700 rounded-lg p-8 text-center">
          <p class="text-gray-300 mb-3">Belum ada pesanan.</p>
          <a href="produk.php" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">Belanja Sekarang</a>
        </div>
      <?php else: ?>
        <div class="space-y-4">
          <?php foreach ($orders as $o): 
            $pid = (int)$o['pesanan_id'];
            $status = htmlspecialchars($o['status'], ENT_QUOTES, 'UTF-8');
            $tanggal = htmlspecialchars(date('d M Y H:i', strtotime($o['tanggal_pesan'])), ENT_QUOTES, 'UTF-8');
            $totalDisplay = number_format((float)$o['total'],0,',','.');
            $catatan = htmlspecialchars($o['catatan'] ?? '', ENT_QUOTES, 'UTF-8');
            $createdAt = htmlspecialchars(date('d M Y H:i', strtotime($o['created_at'])), ENT_QUOTES, 'UTF-8');
            $payment = $paymentsByOrder[$pid] ?? null;
            
            $details = $detailsByOrder[$pid] ?? [];
          ?>
          <div class="glass border border-gray-700 rounded-lg p-4">
            <div class="flex items-start justify-between gap-4">
              <div>
                <div class="text-sm text-gray-400">Pesanan #<?= $pid ?> — <?= $tanggal ?></div>
                <div class="mt-1 font-semibold text-white">Status: 
                  <span class="inline-block ml-2 px-2 py-0.5 text-xs rounded <?= ($status === 'Diproses' ? 'bg-blue-600' : ($status === 'Dikonfirmasi' ? 'bg-indigo-600' : ($status === 'Dikirim' ? 'bg-yellow-500 text-black' : ($status === 'Selesai' ? 'bg-green-600' : 'bg-red-600')))) ?>">
                    <?= $status ?>
                  </span>
                </div>
                <div class="text-sm text-gray-400 mt-2">Total: Rp <?= $totalDisplay ?></div>
                <?php if ($catatan): ?>
                  <div class="text-sm text-gray-400 mt-1">Catatan: <?= $catatan ?></div>
                <?php endif; ?>
              </div>

              <div class="text-right">
                <div class="text-xs text-gray-400">Dibuat: <?= $createdAt ?></div>
                <button onclick="toggleDetails('detail_<?= $pid ?>')" class="mt-3 px-3 py-1 rounded-lg bg-gray-800 hover:bg-gray-700 text-sm">Lihat Detail</button>
              </div>
            </div>

            <!-- Detail collapsible -->
            <div id="detail_<?= $pid ?>" class="mt-4 hidden">
              <div class="border-t border-gray-800 pt-4 space-y-3">
                <?php if (empty($details)): ?>
                  <div class="text-sm text-gray-400">Tidak ada detail untuk pesanan ini.</div>
                <?php else: ?>
                  <?php foreach ($details as $d): 
                    $d_name = htmlspecialchars($d['nama_produk'], ENT_QUOTES, 'UTF-8');
                    $d_gambar = htmlspecialchars($d['gambar'] ?? '', ENT_QUOTES, 'UTF-8');
                    $d_ukuran = htmlspecialchars($d['ukuran'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $d_warna = htmlspecialchars($d['warna'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $d_qty = (int)$d['jumlah'];
                    $d_price = (float)$d['harga'];
                    $d_sub = $d_qty * $d_price;
                  ?>
                  <div class="flex items-center gap-3">
<img src="<?= ($d_gambar !== '') 
    ? '../uploads/products/' . $d_gambar 
    : 'https://via.placeholder.com/80x60?text=No+Image' ?>" 
     alt="<?= $d_name ?>" 
     class="w-20 h-16 object-cover rounded">
                    <div class="flex-1">
                      <div class="font-semibold"><?= $d_name ?></div>
                      <div class="text-sm text-gray-400"><?= $d_ukuran ?> · <?= $d_warna ?></div>
                      <div class="text-sm text-gray-400 mt-1">Rp <?= number_format($d_price,0,',','.') ?> &times; <?= $d_qty ?> = <strong>Rp <?= number_format($d_sub,0,',','.') ?></strong></div>
                    </div>
                  </div>
                  <?php endforeach; ?>
                <?php endif; ?>

                                <!-- pembayaran -->
                <div class="mt-3">
                  <h4 class="font-semibold text-sm mb-2">Informasi Pembayaran</h4>

                  <?php if ($payment): 
                    $metode = htmlspecialchars($payment['metode'], ENT_QUOTES, 'UTF-8');
                    $bank = htmlspecialchars($payment['bank'] ?? '', ENT_QUOTES, 'UTF-8');
$ewallet = htmlspecialchars($payment['ewallet'] ?? '', ENT_QUOTES, 'UTF-8');

                    $pjumlah = number_format((float)$payment['jumlah'],0,',','.');
                    $pstatus = htmlspecialchars($payment['status'], ENT_QUOTES, 'UTF-8');
                    $pbukti = htmlspecialchars($payment['bukti'] ?? '', ENT_QUOTES, 'UTF-8');
                    $ptanggal = $payment['tanggal_bayar'] ? htmlspecialchars(date('d M Y H:i', strtotime($payment['tanggal_bayar'])), ENT_QUOTES, 'UTF-8') : '-';
                    $bukti_type = $pbukti ? detect_bukti_type($pbukti) : '';
                  ?>
<div class="text-sm text-gray-300">
  Metode:
  <strong><?= $metode ?></strong>

  <?php if ($metode === 'Transfer Bank' && $bank): ?>
    <span class="ml-1 text-gray-400">(<?= $bank ?>)</span>

  <?php elseif ($metode === 'E-Wallet' && $ewallet): ?>
    <span class="ml-1 text-gray-400">(<?= $ewallet ?>)</span>

  <?php elseif ($metode === 'QRIS'): ?>
    <span class="ml-1 text-gray-400">(QRIS All Payment)</span>

  <?php endif; ?>
</div>
                    
                    <div class="text-sm text-gray-300">Jumlah: Rp <?= $pjumlah ?></div>
                    <div class="text-sm text-gray-300">Status: 
                      <span class="inline-block ml-2 px-2 py-0.5 text-xs rounded <?= ($pstatus === 'Pending' ? 'bg-yellow-500 text-black' : ($pstatus === 'Lunas' ? 'bg-green-600' : 'bg-red-600')) ?>">
                        <?= $pstatus ?>
                      </span>
                    </div>
                    <div class="text-sm text-gray-300">Tanggal Bayar: <?= $ptanggal ?></div>

                    <?php if (!empty($pbukti)): ?>
                      <div class="mt-2">
                        <div class="text-sm text-gray-300">Bukti Pembayaran:</div>
                        <button onclick="openBuktiModal(<?= $pid ?>)" class="inline-block mt-1 px-3 py-1 rounded bg-gray-800 hover:bg-gray-700 text-sm">Lihat Bukti</button>

                        <!-- Modal markup -->
                        <div id="modal_bukti_<?= $pid ?>" class="fixed inset-0 z-50 hidden items-center justify-center">
                          <div class="absolute inset-0 modal-backdrop" onclick="closeBuktiModal(<?= $pid ?>)"></div>
                          <div class="relative max-w-3xl w-full mx-4">
                            <div class="bg-gray-900 rounded-lg overflow-hidden border border-gray-700">
                              <div class="flex items-center justify-between px-4 py-2 border-b border-gray-800">
                                <div class="text-sm font-semibold">Bukti Pembayaran — Pesanan #<?= $pid ?></div>
                                <button onclick="closeBuktiModal(<?= $pid ?>)" class="text-gray-300 hover:text-white">&times;</button>
                              </div>
                              <div class="p-4">
                                <?php if ($bukti_type === 'image'): ?>
                                  <img src="../<?= $pbukti ?>" alt="Bukti Pembayaran" class="w-full h-auto rounded">
                                <?php elseif ($bukti_type === 'pdf'): ?>
                                  <div class="w-full h-[70vh]">
                                    <iframe src="../<?= $pbukti ?>" class="w-full h-full" frameborder="0"></iframe>
                                  </div>
                                <?php else: ?>
                                  <div class="text-sm text-gray-300">Tipe berkas tidak didukung untuk preview. <a href="../<?= $pbukti ?>" target="_blank" class="text-blue-400 underline">Unduh / Buka di tab baru</a></div>
                                <?php endif; ?>
                              </div>
                              <div class="px-4 py-3 border-t border-gray-800 text-right">
                                <a href="../<?= $pbukti ?>" download class="inline-block mr-2 px-3 py-1 rounded bg-gray-800 hover:bg-gray-700 text-sm">Unduh</a>
                                <button onclick="closeBuktiModal(<?= $pid ?>)" class="px-3 py-1 rounded bg-blue-600 hover:bg-blue-700 text-white text-sm">Tutup</button>
                              </div>
                            </div>
                          </div>
                        </div>
                      </div>
                    <?php endif; ?>

                    <!-- Opsi tindakan berdasarkan status pembayaran -->
                    <div class="mt-3">
                      <?php if ($pstatus === 'Lunas'): ?>
                        <div class="text-sm text-gray-400">Pembayaran telah <span class="font-semibold text-green-300">Lunas</span>. Tidak diperlukan tindakan lebih lanjut.</div>

                      <?php elseif ($pstatus === 'Pending'): ?>
                        <a href="payment.php?pesanan_id=<?= $pid ?>" class="inline-block px-3 py-1 rounded bg-blue-600 hover:bg-blue-700 text-sm">Lihat / Perbarui Konfirmasi</a>

                      <?php else: /* Gagal atau status lain */ ?>
                        <a href="payment.php?pesanan_id=<?= $pid ?>" class="inline-block px-3 py-1 rounded bg-yellow-500 hover:bg-yellow-600 text-black text-sm">Perbarui / Kirim Ulang Konfirmasi</a>
                      <?php endif; ?>
                    </div>

                  <?php else: /* tidak ada record pembayaran */ ?>
                    <div class="text-sm text-gray-400">Belum ada data pembayaran untuk pesanan ini.</div>
                    <div class="mt-2">
                      <a href="payment.php?pesanan_id=<?= $pid ?>" class="inline-block px-3 py-1 rounded bg-blue-600 hover:bg-blue-700 text-sm">Lakukan Pembayaran / Konfirmasi</a>
                    </div>
                  <?php endif; ?>
                </div>


              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

    </div>
  </main>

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
  function toggleDetails(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.toggle('hidden');
    if (!el.classList.contains('hidden')) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  function openBuktiModal(pesananId) {
    const el = document.getElementById('modal_bukti_' + pesananId);
    if (!el) return;
    el.classList.remove('hidden');
    // center modal content vertically using flex
    el.style.display = 'flex';
  }
  function closeBuktiModal(pesananId) {
    const el = document.getElementById('modal_bukti_' + pesananId);
    if (!el) return;
    el.classList.add('hidden');
    el.style.display = 'none';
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

  // juga tambahkan ESC untuk menutup modal bukti jika terbuka
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      // tutup semua modal bukti yang terbuka
      document.querySelectorAll('[id^="modal_bukti_"]').forEach(m => {
        m.classList.add('hidden');
        m.style.display = 'none';
      });
    }
  });
</script>
</body>
</html>
