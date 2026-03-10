<?php
session_start();
require_once '../conn.php';

// PHPMailer autoload (jika mau dipakai nanti)
if (file_exists('../vendor/autoload.php')) {
    require_once '../vendor/autoload.php';
}

if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = "Silakan login terlebih dahulu.";
    header("Location: ../login.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$nama_pengguna = $_SESSION['nama'] ?? 'Pelanggan';

// navbar variables
$search = $_GET['q'] ?? '';
$cart_count = 0;
$kc = $conn->prepare("SELECT COUNT(*) AS cnt FROM keranjang WHERE user_id = ?");
if ($kc) {
    $kc->bind_param("i", $user_id);
    $kc->execute();
    $rkc = $kc->get_result();
    if ($rkc && $rk = $rkc->fetch_assoc()) $cart_count = (int)$rk['cnt'];
    $kc->close();
}

// Flash
$flashError = $_SESSION['error'] ?? '';
$flashSuccess = $_SESSION['success'] ?? '';
unset($_SESSION['error'], $_SESSION['success']);
$BANK_LIST = ['BCA','BRI','BNI','Mandiri','CIMB','Danamon'];
$EWALLET_LIST = ['OVO','GoPay','DANA','ShopeePay','LinkAja'];

// Ambil pesanan_id dari query
$pesanan_id = isset($_GET['pesanan_id']) ? (int)$_GET['pesanan_id'] : 0;
if ($pesanan_id <= 0) {
    $_SESSION['error'] = "Pesanan tidak ditemukan.";
    header("Location: riwayat.php");
    exit;
}

// Ambil detail pesanan (header + total) dan pastikan milik user
$pes = $conn->prepare("SELECT pesanan_id, user_id, total, status FROM pesanan WHERE pesanan_id = ? LIMIT 1");
if (!$pes) {
    $_SESSION['error'] = "Query gagal (pesanan).";
    header("Location: riwayat.php");
    exit;
}
$pes->bind_param("i", $pesanan_id);
$pes->execute();
$pres = $pes->get_result();
if (!$pres || $pres->num_rows === 0) {
    $_SESSION['error'] = "Pesanan tidak ditemukan.";
    header("Location: riwayat.php");
    exit;
}
$pesanan = $pres->fetch_assoc();
$pes->close();

if ((int)$pesanan['user_id'] !== $user_id) {
    $_SESSION['error'] = "Akses ditolak untuk pesanan ini.";
    header("Location: riwayat.php");
    exit;
}

// Ambil data pembayaran jika sudah ada
$payment = null;
$payStmt = $conn->prepare("SELECT pembayaran_id, metode, jumlah, status, bukti, tanggal_bayar FROM pembayaran WHERE pesanan_id = ? LIMIT 1");
if ($payStmt) {
    $payStmt->bind_param("i", $pesanan_id);
    $payStmt->execute();
    $pRes = $payStmt->get_result();
    if ($pRes && $pRes->num_rows > 0) $payment = $pRes->fetch_assoc();
    $payStmt->close();
}

// Handle POST (submit/ubah pembayaran)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action !== 'submit_payment') {
        $_SESSION['error'] = "Aksi tidak valid.";
        header("Location: payment.php?pesanan_id={$pesanan_id}");
        exit;
    }

    $metode = $_POST['metode'] ?? '';
    $jumlah_raw = trim($_POST['jumlah'] ?? '');
    // Normalisasi jumlah: hapus semua karakter bukan digit (v.s. memudahkan input dengan titik/ribuan)
    $jumlah_digits = preg_replace('/[^\d]/', '', $jumlah_raw);
    $jumlah = ($jumlah_digits !== '') ? (float)$jumlah_digits : (float)$pesanan['total'];

    // Validasi metode
$allowed_methods = ['Transfer Bank','COD','E-Wallet','QRIS'];

$bank = null;
$ewallet = null;

if ($metode === 'Transfer Bank') {
    $bank = $_POST['bank'] ?? '';
    if (!in_array($bank, $BANK_LIST)) {
        $_SESSION['error'] = "Jenis bank tidak valid.";
        header("Location: payment.php?pesanan_id={$pesanan_id}");
        exit;
    }
}

if ($metode === 'E-Wallet') {
    $ewallet = $_POST['ewallet'] ?? '';
    if (!in_array($ewallet, $EWALLET_LIST)) {
        $_SESSION['error'] = "Jenis e-wallet tidak valid.";
        header("Location: payment.php?pesanan_id={$pesanan_id}");
        exit;
    }
}


    // File upload handling
    $uploadedPath = null;
    $maxFileSize = 3 * 1024 * 1024; // 3MB
    if (isset($_FILES['bukti']) && $_FILES['bukti']['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['bukti'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['error'] = "Gagal mengunggah file. Error code: " . $f['error'];
            header("Location: payment.php?pesanan_id={$pesanan_id}");
            exit;
        }
        if ($f['size'] > $maxFileSize) {
            $_SESSION['error'] = "File terlalu besar. Maksimum 3MB.";
            header("Location: payment.php?pesanan_id={$pesanan_id}");
            exit;
        }

        // cek mime/type ekstensi
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $f['tmp_name']);
        finfo_close($finfo);

        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf', 'image/jpg' => 'jpg'];
        if (!array_key_exists($mime, $allowed)) {
            $_SESSION['error'] = "Tipe file tidak didukung. Hanya JPG/PNG/PDF.";
            header("Location: payment.php?pesanan_id={$pesanan_id}");
            exit;
        }

        // Buat folder upload jika belum ada
        $uploadDir = __DIR__ . '/../uploads/pembayaran/';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                $_SESSION['error'] = "Gagal membuat direktori upload.";
                header("Location: payment.php?pesanan_id={$pesanan_id}");
                exit;
            }
        }

        $ext = $allowed[$mime];
        $filename = 'bukti_' . $pesanan_id . '_' . time() . '.' . $ext;
        $dest = $uploadDir . $filename;

        if (!move_uploaded_file($f['tmp_name'], $dest)) {
            $_SESSION['error'] = "Gagal menyimpan file bukti.";
            header("Location: payment.php?pesanan_id={$pesanan_id}");
            exit;
        }

        // path relatif untuk DB
        $uploadedPath = 'uploads/pembayaran/' . $filename;
    }

    // Jika sudah ada pembayaran: update; jika belum: insert
    if ($payment) {
        // Hanya boleh update jika status Pending atau Gagal
        if ($payment['status'] !== 'Pending' && $payment['status'] !== 'Gagal') {
            $_SESSION['error'] = "Pembayaran untuk pesanan ini tidak dapat diubah (status: {$payment['status']}).";
            header("Location: payment.php?pesanan_id={$pesanan_id}");
            exit;
        }

        if ($uploadedPath !== null) {
            $u = $conn->prepare("UPDATE pembayaran
SET metode = ?, bank = ?, ewallet = ?, jumlah = ?, status = 'Pending',
    bukti = ?, tanggal_bayar = NOW()
WHERE pesanan_id = ?
");
            if (!$u) {
                $_SESSION['error'] = "Gagal menyiapkan query update pembayaran: " . $conn->error;
                header("Location: payment.php?pesanan_id={$pesanan_id}");
                exit;
            }
$u->bind_param(
    "sssds i",
    $metode,
    $bank,
    $ewallet,
    $jumlah,
    $uploadedPath,
    $pesanan_id
);
        } else {
            $u = $conn->prepare("UPDATE pembayaran
SET metode = ?, bank = ?, ewallet = ?, jumlah = ?, status = 'Pending', tanggal_bayar = NOW()
WHERE pesanan_id = ?
");
            if (!$u) {
                $_SESSION['error'] = "Gagal menyiapkan query update pembayaran: " . $conn->error;
                header("Location: payment.php?pesanan_id={$pesanan_id}");
                exit;
            }
$u->bind_param(
    "sssd i",
    $metode,
    $bank,
    $ewallet,
    $jumlah,
    $pesanan_id
);        }

        if ($u->execute()) {
            $_SESSION['success'] = "Konfirmasi pembayaran berhasil diperbarui. Status: Pending.";
            $u->close();
            header("Location: riwayat.php");
            exit;
        } else {
            $_SESSION['error'] = "Gagal memperbarui data pembayaran: " . $u->error;
            $u->close();
            header("Location: payment.php?pesanan_id={$pesanan_id}");
            exit;
        }

    } else {
        // Insert new pembayaran
        if ($uploadedPath !== null) {
            $ins = $conn->prepare("INSERT INTO pembayaran
(pesanan_id, metode, bank, ewallet, jumlah, status, bukti, tanggal_bayar)
VALUES (?, ?, ?, ?, ?, 'Pending', ?, NOW())
");
            if (!$ins) {
                $_SESSION['error'] = "Gagal menyiapkan query insert pembayaran: " . $conn->error;
                header("Location: payment.php?pesanan_id={$pesanan_id}");
                exit;
            }
$ins->bind_param(
    "isssds",
    $pesanan_id,
    $metode,
    $bank,
    $ewallet,
    $jumlah,
    $uploadedPath
);
        } else {
            // insert tanpa bukti
            $ins = $conn->prepare("INSERT INTO pembayaran
(pesanan_id, metode, bank, ewallet, jumlah, status, tanggal_bayar)
VALUES (?, ?, ?, ?, ?, 'Pending', NOW())
");
            if (!$ins) {
                $_SESSION['error'] = "Gagal menyiapkan query insert pembayaran: " . $conn->error;
                header("Location: payment.php?pesanan_id={$pesanan_id}");
                exit;
            }
$ins->bind_param(
    "isssd",
    $pesanan_id,
    $metode,
    $bank,
    $ewallet,
    $jumlah,
);
        }

        if ($ins->execute()) {
            $_SESSION['success'] = "Konfirmasi pembayaran berhasil dikirim. Status: Pending.";
            $ins->close();
            header("Location: riwayat.php");
            exit;
        } else {
            // special handling duplicate (unique key)
            if ($conn->errno === 1062) {
                $_SESSION['error'] = "Pembayaran untuk pesanan ini sudah ada. Jika ingin memperbarui, buka form edit di halaman riwayat.";
            } else {
                $_SESSION['error'] = "Gagal menyimpan pembayaran: " . $ins->error;
            }
            $ins->close();
            header("Location: payment.php?pesanan_id={$pesanan_id}");
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Konfirmasi Pembayaran - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; }
    html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; }
    .glass { background: rgba(17,24,39,0.7); backdrop-filter: blur(6px); }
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
    <div class="max-w-3xl mx-auto px-4">
      <h1 class="text-2xl font-bold mb-4">Konfirmasi Pembayaran — Pesanan #<?= htmlspecialchars($pesanan_id, ENT_QUOTES, 'UTF-8') ?></h1>

      <?php if ($flashError): ?>
        <div class="mb-4 p-3 rounded-lg bg-red-700 text-white"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if ($flashSuccess): ?>
        <div class="mb-4 p-3 rounded-lg bg-green-600 text-white"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div class="glass border border-gray-700 rounded-lg p-6">
        <div class="mb-4 text-sm text-gray-300">Total pesanan: <strong>Rp <?= number_format((float)$pesanan['total'],0,',','.') ?></strong></div>

        <?php if ($payment):
            $pstatus = htmlspecialchars($payment['status'], ENT_QUOTES, 'UTF-8');
            $pbukti = htmlspecialchars($payment['bukti'] ?? '', ENT_QUOTES, 'UTF-8');
            $pjumlah = number_format((float)$payment['jumlah'],0,',','.');
            $pmetode = htmlspecialchars($payment['metode'], ENT_QUOTES, 'UTF-8');
        ?>
          <div class="mb-4 p-4 rounded border border-gray-700 bg-gray-900">
            <div class="text-sm text-gray-300"><strong>Status:</strong> <span class="inline-block ml-2 px-2 py-0.5 text-xs rounded <?= ($pstatus === 'Pending' ? 'bg-yellow-500 text-black' : ($pstatus === 'Lunas' ? 'bg-green-600' : 'bg-red-600')) ?>"><?= $pstatus ?></span></div>
            <div class="text-sm text-gray-300 mt-1"><strong>Metode:</strong> <?= $pmetode ?></div>
            <div class="text-sm text-gray-300 mt-1"><strong>Jumlah:</strong> Rp <?= $pjumlah ?></div>
            <?php if (!empty($pbukti)): ?>
              <div class="text-sm text-gray-300 mt-2"><strong>Bukti:</strong>
                <a href="../<?= $pbukti ?>" target="_blank" class="ml-2 text-blue-400 underline">Lihat Bukti</a>
              </div>
            <?php endif; ?>
            <?php if ($pstatus === 'Pending' || $pstatus === 'Gagal'): ?>
              <div class="text-sm text-gray-400 mt-3">Kamu dapat memperbarui bukti pembayaran atau jumlah jika diperlukan.</div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="payment.php?pesanan_id=<?= $pesanan_id ?>" enctype="multipart/form-data" class="space-y-4">
          <input type="hidden" name="action" value="submit_payment">

          <div>
            <label class="block text-sm text-gray-300 mb-1">Metode Pembayaran</label>
<select name="metode" id="metode" required
  class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
  <option value="">-- Pilih Metode --</option>
  <option value="Transfer Bank">Transfer Bank</option>
  <option value="E-Wallet">E-Wallet</option>
  <option value="QRIS">QRIS</option>
  <option value="COD">COD</option>
</select>


          </div>
          <div id="bankBox" class="hidden">
  <label class="block text-sm text-gray-300 mb-1">Pilih Bank</label>
  <select name="bank" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2">
    <option value="">-- Pilih Bank --</option>
    <?php foreach ($BANK_LIST as $b): ?>
      <option value="<?= $b ?>"><?= $b ?></option>
    <?php endforeach; ?>
  </select>
</div>
<div id="ewalletBox" class="hidden">
  <label class="block text-sm text-gray-300 mb-1">Pilih E-Wallet</label>
  <select name="ewallet" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2">
    <option value="">-- Pilih E-Wallet --</option>
    <?php foreach ($EWALLET_LIST as $e): ?>
      <option value="<?= $e ?>"><?= $e ?></option>
    <?php endforeach; ?>
  </select>
</div>
<div id="qrisBox" class="hidden text-center">
  <p class="text-sm text-gray-300 mb-2">Scan QRIS berikut untuk pembayaran</p>
  <img src="../uploads/contoh.png"
       alt="QRIS"
       class="mx-auto w-48 h-48 rounded border border-gray-700">
  <p class="text-xs text-gray-400 mt-2">
    Mendukung semua e-wallet & mobile banking
  </p>
</div>

          <div>
            <label class="block text-sm text-gray-300 mb-1">Jumlah Yang Dibayarkan (Rp)</label>
            <input type="text" name="jumlah" required value="<?= htmlspecialchars($payment ? number_format((float)$payment['jumlah'],0,',','.') : number_format((float)$pesanan['total'],0,',','.'), ENT_QUOTES, 'UTF-8') ?>" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            <p class="text-xs text-gray-400 mt-1">Isikan jumlah pembayaran sesuai bukti transfer. Gunakan tanpa simbol (contoh: 150000).</p>
          </div>

          <div>
            <label class="block text-sm text-gray-300 mb-1">Upload Bukti (JPG / PNG / PDF, max 3MB)</label>
            <input type="file" name="bukti" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-sm text-gray-100">
            <p class="text-xs text-gray-400 mt-1">Jika tidak ada bukti (mis. COD), kamu bisa kosongkan field ini.</p>
          </div>

          <div class="flex gap-3">
            <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">Kirim Konfirmasi</button>
            <a href="riwayat.php" class="px-4 py-2 rounded-lg bg-gray-700 hover:bg-gray-600 text-white">Batal / Kembali</a>
          </div>
        </form>
      </div>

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
  // close profile menu bila klik di luar
  document.addEventListener('click', function(e) {
    const menu = document.getElementById('profileMenu');
    const btn = menu ? menu.previousElementSibling : null;
    if (!menu || !btn) return;
    if (!menu.contains(e.target) && !btn.contains(e.target)) {
      menu.classList.add('hidden');
    }
  });

    const metode = document.getElementById('metode');
  const bankBox = document.getElementById('bankBox');
  const ewalletBox = document.getElementById('ewalletBox');
  const qrisBox = document.getElementById('qrisBox');

  metode.addEventListener('change', function () {
    bankBox.classList.add('hidden');
    ewalletBox.classList.add('hidden');
    qrisBox.classList.add('hidden');

    if (this.value === 'Transfer Bank') bankBox.classList.remove('hidden');
    if (this.value === 'E-Wallet') ewalletBox.classList.remove('hidden');
    if (this.value === 'QRIS') qrisBox.classList.remove('hidden');
  });
</script>
</body>
</html>
