<?php
session_start();
require_once '../conn.php';
require_once '../vendor/autoload.php'; // PHPMailer

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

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

// Ambil flash messages
$flashError = $_SESSION['error'] ?? '';
$flashSuccess = $_SESSION['success'] ?? '';
unset($_SESSION['error'], $_SESSION['success']);

// Ambil data user sekarang
$user = null;
$stmt = $conn->prepare("SELECT user_id, nama, email, phone, role, is_verified, verify_token, created_at FROM users WHERE user_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) {
        $user = $res->fetch_assoc();
    }
    $stmt->close();
}

if (!$user) {
    $_SESSION['error'] = "User tidak ditemukan.";
    header("Location: ../login.php");
    exit;
}

// POST handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---- Resend verification ----
    if ($action === 'resend_verification') {
        if ((int)$user['is_verified'] === 1) {
            $_SESSION['error'] = "Akun sudah terverifikasi.";
            header("Location: profil.php");
            exit;
        }

        // gunakan token yang ada atau buat baru
        $verify_token = $user['verify_token'] ?? null;
        if (empty($verify_token)) {
            $verify_token = bin2hex(random_bytes(32));
            $u = $conn->prepare("UPDATE users SET verify_token = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?");
            $u->bind_param("si", $verify_token, $user_id);
            $u->execute();
            $u->close();
        }

        // kirim email verifikasi
        try {
            $mail = new PHPMailer(true);
            // SMTP config (sama seperti register.php, ubah jika perlu)
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'tugastes77@gmail.com'; // ganti jika perlu
            $mail->Password = 'eets wvuv cexb rtfy'; // app password
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = 587;

            $mail->setFrom('tugastes77@gmail.com', 'Penjualan Kaos');
            $mail->addAddress($user['email'], $user['nama']);

            $verifyLink = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://{$_SERVER['HTTP_HOST']}/penjualan_kaos/aktivasi.php?token={$verify_token}";

            $mail->isHTML(true);
            $mail->Subject = "Email Verifikasi — Penjualan Kaos";
            $mail->Body = "
              <div style='font-family: sans-serif; color:#111827'>
                <h2 style='color:#0ea5a3'>Verifikasi Email Anda</h2>
                <p>Hai <strong>" . htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                <p>Silakan klik tombol di bawah ini untuk memverifikasi alamat email Anda di <strong>Penjualan Kaos</strong>:</p>
                <p style='text-align:center; margin:20px 0;'>
                  <a href='{$verifyLink}' style='background:#10b981;color:white;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block'>Verifikasi Email</a>
                </p>
                <p>Atau salin tautan ini ke browser Anda:</p>
                <p><a href='{$verifyLink}'>{$verifyLink}</a></p>
                <p style='color:#6b7280; font-size:13px'>Jika Anda tidak melakukan perubahan ini, abaikan pesan ini.</p>
              </div>
            ";

            $mail->send();
            $_SESSION['success'] = "Email verifikasi telah dikirim ulang ke {$user['email']}. Periksa kotak masuk atau folder spam.";
        } catch (Exception $e) {
            $_SESSION['error'] = "Gagal mengirim email verifikasi: " . $mail->ErrorInfo;
        }

        header("Location: profil.php");
        exit;
    }

    // ---- Profil update ----
    if ($action === 'update_profile') {
        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if ($nama === '' || $email === '') {
            $_SESSION['error'] = "Nama dan email wajib diisi.";
            header("Location: profil.php");
            exit;
        }

        // Cek apakah email berubah dan apakah sudah dipakai user lain
        $email_changed = ($email !== $user['email']);
        if ($email_changed) {
            $cek = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ? LIMIT 1");
            $cek->bind_param("si", $email, $user_id);
            $cek->execute();
            $cres = $cek->get_result();
            if ($cres && $cres->num_rows > 0) {
                $_SESSION['error'] = "Email sudah dipakai oleh akun lain.";
                $cek->close();
                header("Location: profil.php");
                exit;
            }
            $cek->close();
        }

        // Update DB
        if ($email_changed) {
            // generate verify token and set is_verified = 0
            $verify_token = bin2hex(random_bytes(32));
            $u = $conn->prepare("UPDATE users SET nama = ?, email = ?, phone = ?, is_verified = 0, verify_token = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?");
            $u->bind_param("ssssi", $nama, $email, $phone, $verify_token, $user_id);
        } else {
            $u = $conn->prepare("UPDATE users SET nama = ?, phone = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?");
            $u->bind_param("ssi", $nama, $phone, $user_id);
        }

        if ($u->execute()) {
            $u->close();
            // jika email berubah, kirim email verifikasi
            if ($email_changed) {
                try {
                    $mail = new PHPMailer(true);
                    // SMTP config (sama seperti register.php, ubah jika perlu)
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';
                    $mail->SMTPAuth = true;
                    $mail->Username = 'tugastes77@gmail.com'; // ganti jika berbeda
                    $mail->Password = 'eets wvuv cexb rtfy'; // app password
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port = 587;

                    $mail->setFrom('tugastes77@gmail.com', 'Penjualan Kaos');
                    $mail->addAddress($email, $nama);

                    $verifyLink = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://{$_SERVER['HTTP_HOST']}/penjualan_kaos/aktivasi.php?token={$verify_token}";

                    $mail->isHTML(true);
                    $mail->Subject = "Verifikasi Email Baru — Penjualan Kaos";
                    $mail->Body = "
                      <div style='font-family: sans-serif; color:#111827'>
                        <h2 style='color:#0ea5a3'>Verifikasi Email Anda</h2>
                        <p>Hai <strong>" . htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                        <p>Kami menerima permintaan untuk memperbarui email akun Anda di <strong>Penjualan Kaos</strong>. Klik tombol di bawah untuk memverifikasi alamat email baru:</p>
                        <p style='text-align:center; margin:20px 0;'>
                          <a href='{$verifyLink}' style='background:#10b981;color:white;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block'>Verifikasi Email</a>
                        </p>
                        <p>Atau salin tautan ini ke browser Anda:</p>
                        <p><a href='{$verifyLink}'>{$verifyLink}</a></p>
                        <p style='color:#6b7280; font-size:13px'>Jika Anda tidak melakukan perubahan ini, abaikan pesan ini.</p>
                      </div>
                    ";

                    $mail->send();
                    $_SESSION['success'] = "Profil berhasil diperbarui. Email baru dikirim untuk verifikasi.";
                } catch (Exception $e) {
                    // meskipun gagal kirim email, profil sudah ter-update; informasikan user
                    $_SESSION['success'] = "Profil berhasil diperbarui. Namun pengiriman email verifikasi gagal: " . $mail->ErrorInfo;
                }
            } else {
                $_SESSION['success'] = "Profil berhasil diperbarui.";
            }

            // refresh data di session dan local $user
            $stmt2 = $conn->prepare("SELECT user_id, nama, email, phone, role, is_verified, verify_token, created_at FROM users WHERE user_id = ? LIMIT 1");
            $stmt2->bind_param("i", $user_id);
            $stmt2->execute();
            $res2 = $stmt2->get_result();
            if ($res2 && $res2->num_rows > 0) {
                $user = $res2->fetch_assoc();
                $_SESSION['nama'] = $user['nama'];
            }
            $stmt2->close();

            header("Location: profil.php");
            exit;
        } else {
            $_SESSION['error'] = "Gagal memperbarui profil.";
            $u->close();
            header("Location: profil.php");
            exit;
        }
    }

    // ---- Password change ----
    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($current === '' || $new === '' || $confirm === '') {
            $_SESSION['error'] = "Semua kolom password harus diisi.";
            header("Location: profil.php");
            exit;
        }

        if ($new !== $confirm) {
            $_SESSION['error'] = "Password baru dan konfirmasi tidak cocok.";
            header("Location: profil.php");
            exit;
        }

        // ambil password hash sekarang
        $pstmt = $conn->prepare("SELECT password FROM users WHERE user_id = ? LIMIT 1");
        $pstmt->bind_param("i", $user_id);
        $pstmt->execute();
        $pres = $pstmt->get_result();
        if (!$pres || $pres->num_rows === 0) {
            $_SESSION['error'] = "User tidak ditemukan.";
            $pstmt->close();
            header("Location: profil.php");
            exit;
        }
        $prow = $pres->fetch_assoc();
        $hashed = $prow['password'];
        $pstmt->close();

        if (!password_verify($current, $hashed)) {
            $_SESSION['error'] = "Password lama salah.";
            header("Location: profil.php");
            exit;
        }

        // hash dan update
        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $up = $conn->prepare("UPDATE users SET password = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?");
        $up->bind_param("si", $newHash, $user_id);
        if ($up->execute()) {
            $_SESSION['success'] = "Password berhasil diubah.";
            $up->close();
            header("Location: profil.php");
            exit;
        } else {
            $_SESSION['error'] = "Gagal mengubah password.";
            $up->close();
            header("Location: profil.php");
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
  <title>Profil Saya - Penjualan Kaos</title>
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
    <div class="max-w-4xl mx-auto px-4">
      <h1 class="text-2xl font-bold mb-4">Profil Saya</h1>

      <?php if ($flashError): ?>
        <div class="mb-4 p-3 rounded-lg bg-red-700 text-white"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if ($flashSuccess): ?>
        <div class="mb-4 p-3 rounded-lg bg-green-600 text-white"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Info Ringkas -->
        <div class="glass border border-gray-700 rounded-lg p-5">
          <h2 class="font-semibold text-lg mb-3">Informasi Akun</h2>
          <div class="text-sm text-gray-300 mb-2"><strong>Nama:</strong> <?= htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="text-sm text-gray-300 mb-2"><strong>Email:</strong> <?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>
            <?php if ((int)$user['is_verified'] === 1): ?>
              <span class="ml-2 inline-block px-2 py-0.5 text-xs bg-green-600 rounded text-white">Terverifikasi</span>
            <?php else: ?>
              <span class="ml-2 inline-block px-2 py-0.5 text-xs bg-yellow-500 rounded text-black">Belum Verifikasi</span>
            <?php endif; ?>
          </div>
          <div class="text-sm text-gray-300 mb-2"><strong>Telepon:</strong> <?= htmlspecialchars($user['phone'] ?? '-', ENT_QUOTES, 'UTF-8') ?></div>
          <div class="text-sm text-gray-300"><strong>Terdaftar:</strong> <?= htmlspecialchars(date('d M Y H:i', strtotime($user['created_at'])), ENT_QUOTES, 'UTF-8') ?></div>

          <hr class="my-4 border-gray-700">

          <div class="text-sm text-gray-400">
            <p>Ingin mengganti email? Setelah mengganti email, kamu akan menerima email verifikasi ke alamat baru. Akun akan ditandai <em>Belum Verifikasi</em> sampai tautan verifikasi diklik.</p>
          </div>

        </div>

        <!-- Form Update Profil -->
        <div class="glass border border-gray-700 rounded-lg p-5">
          <h2 class="font-semibold text-lg mb-3">Ubah Profil</h2>
          <form method="POST" action="profil.php" class="space-y-3">
            <input type="hidden" name="action" value="update_profile">
            <div>
              <label class="block text-sm text-gray-300 mb-1">Nama Lengkap</label>
              <input type="text" name="nama" required value="<?= htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8') ?>"
                     class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            </div>

            <div>
              <label class="block text-sm text-gray-300 mb-1">Email</label>
              <input type="email" name="email" required value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>"
                     class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            </div>

            <div>
              <label class="block text-sm text-gray-300 mb-1">Telepon</label>
              <input type="text" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                     class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100" placeholder="0812xxxx">
            </div>

            <div class="flex justify-end">
              <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">Simpan Perubahan</button>
            </div>
          </form>

          <!-- Button resend verification jika belum terverifikasi -->
          <?php if ((int)$user['is_verified'] === 0): ?>
            <form method="POST" action="profil.php" class="mt-3" onsubmit="return confirm('Kirim ulang email verifikasi?');">
              <input type="hidden" name="action" value="resend_verification">
              <button type="submit" class="w-full px-4 py-2 rounded-lg bg-yellow-500 hover:bg-yellow-600 text-black">Kirim Ulang Email Verifikasi</button>
            </form>
          <?php endif; ?>
        </div>

        <!-- Form Change Password -->
        <div class="md:col-span-2 glass border border-gray-700 rounded-lg p-5">
          <h2 class="font-semibold text-lg mb-3">Ubah Password</h2>
          <form method="POST" action="profil.php" class="space-y-3">
            <input type="hidden" name="action" value="change_password">
            <div>
              <label class="block text-sm text-gray-300 mb-1">Password Lama</label>
              <input type="password" name="current_password" required class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            </div>

            <div>
              <label class="block text-sm text-gray-300 mb-1">Password Baru</label>
              <input type="password" name="new_password" required minlength="6" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            </div>

            <div>
              <label class="block text-sm text-gray-300 mb-1">Konfirmasi Password Baru</label>
              <input type="password" name="confirm_password" required minlength="6" class="w-full bg-gray-800 border border-gray-700 rounded px-3 py-2 text-gray-100">
            </div>

            <div class="flex justify-end">
              <button type="submit" class="px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white">Ganti Password</button>
            </div>
          </form>
        </div>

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
</script>
</body>
</html>
