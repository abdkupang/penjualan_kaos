<?php
session_start();
require_once 'conn.php';
require 'vendor/autoload.php'; // PHPMailer

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$error = '';
$success = '';
$email = '';
$password = '';

// Base URL aplikasi (sesuaikan jika perlu)
$baseUrl = "http://localhost/penjualan_kaos";

/**
 * Helper: kirim email menggunakan PHPMailer.
 * - $to, $toName, $subject, $htmlBody
 * - returns [bool success, string errorMessage]
 */
function send_email($to, $toName, $subject, $htmlBody) {
    $mail = new PHPMailer(true);
    try {
        // SMTP config (sama seperti konfigurasi awal)
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'tugastes77@gmail.com'; // sesuaikan
        $mail->Password = 'eets wvuv cexb rtfy';   // app password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;

        $mail->setFrom('tugastes77@gmail.com', 'Penjualan Kaos');
        $mail->addAddress($to, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;

        $mail->send();
        return [true, ''];
    } catch (Exception $e) {
        return [false, $mail->ErrorInfo];
    }
}

/**
 * Helper: buat HTML email bertema login.php
 */
function build_email_template($title, $heading, $message, $ctaLabel = '', $ctaLink = '') {
    // sederhana, konsisten dengan tampilan login
    $html = "
    <div style='font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;color:#111'>
      <div style='background:#111827;padding:18px;border-top-left-radius:8px;border-top-right-radius:8px;text-align:center;color:#fff'>
        <img src='https://cdn-icons-png.flaticon.com/512/892/892781.png' alt='logo' style='width:56px;height:56px;margin-bottom:8px'>
        <h1 style='margin:0;font-size:20px'>Penjualan Kaos</h1>
        <p style='margin:6px 0 0;font-size:13px;color:#9ca3af'>{$title}</p>
      </div>

      <div style='background:#fff;padding:22px;border:1px solid #e6e6e6;border-bottom-left-radius:8px;border-bottom-right-radius:8px'>
        <h2 style='margin:0 0 10px;font-size:16px;color:#111'>{$heading}</h2>
        <div style='color:#333;font-size:14px;line-height:1.5'>{$message}</div>";

    if (!empty($ctaLabel) && !empty($ctaLink)) {
        $html .= "<p style='text-align:center;margin-top:18px'>
                    <a href='{$ctaLink}' style='display:inline-block;padding:12px 20px;border-radius:6px;background:#2563eb;color:#fff;text-decoration:none;font-weight:600'>{$ctaLabel}</a>
                  </p>";
    }

    $html .= "
        <hr style='margin:18px 0;border:none;border-top:1px solid #f3f4f6'>
        <p style='font-size:12px;color:#666;margin:0'>Jika Anda tidak mengenali permintaan ini, abaikan email ini.</p>
      </div>
    </div>
    ";

    return $html;
}

/**
 * POST handlers:
 * - login (default)
 * - resend_verify (mengirim ulang token verifikasi)
 * - send_reset (mengirim token reset password ke email)
 * - confirm_reset (mengganti password berdasarkan token yang dimasukkan di modal)
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'login';

    if ($action === 'login') {
        $email = trim($_POST['email'] ?? '');
        $password = trim($_POST['password'] ?? '');

        if (empty($email) || empty($password)) {
            $error = "Email dan password harus diisi!";
        } else {
            $query = "SELECT * FROM users WHERE email = ? LIMIT 1";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows > 0) {
                $user = $result->fetch_assoc();

                if ($user['is_verified'] == 0) {
                    // tampilkan pesan dan tawarkan resend
                    $error = "Akun Anda belum diverifikasi. Periksa email untuk tautan aktivasi atau kirim ulang kode verifikasi.";
                } else {
                    if (password_verify($password, $user['password'])) {
                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['nama'] = $user['nama'];
                        $_SESSION['role'] = $user['role'];

                        // redirect sesuai role
                        $stmt->close();
                        $conn->close();
                        if ($user['role'] === 'admin') {
                            header("Location: admin/dashboard.php");
                        } else {
                            header("Location: pelanggan/dashboard.php");
                        }
                        exit;
                    } else {
                        $error = "Password salah! Silakan coba lagi.";
                    }
                }
            } else {
                $error = "Email tidak ditemukan! <a href='register.php' class='text-blue-400 underline'>Daftar akun baru</a>";
            }

            if ($stmt) $stmt->close();
        }
    }

    elseif ($action === 'resend_verify') {
        // Kirim ulang token verifikasi (jika user terdaftar dan belum verified)
        $r_email = trim($_POST['resend_email'] ?? '');
        if (empty($r_email) || !filter_var($r_email, FILTER_VALIDATE_EMAIL)) {
            $error = "Masukkan email valid untuk mengirim ulang verifikasi.";
        } else {
            $q = $conn->prepare("SELECT user_id, nama, is_verified FROM users WHERE email = ? LIMIT 1");
            $q->bind_param("s", $r_email);
            $q->execute();
            $res = $q->get_result();

            if ($res && $res->num_rows > 0) {
                $u = $res->fetch_assoc();
                if ($u['is_verified'] == 1) {
                    $error = "Akun sudah diverifikasi. Silakan login.";
                } else {
                    // generate new token dan update
                    try {
                        $newToken = bin2hex(random_bytes(32));
                    } catch (Exception $e) {
                        $newToken = bin2hex(openssl_random_pseudo_bytes(32));
                    }
                    $upd = $conn->prepare("UPDATE users SET verify_token = ? WHERE user_id = ?");
                    $upd->bind_param("si", $newToken, $u['user_id']);
                    if ($upd->execute()) {
                        // kirim email verifikasi baru
                        $link = $baseUrl . "/aktivasi.php?token=" . urlencode($newToken);
                        $subject = "Verifikasi Ulang Akun - Penjualan Kaos";
                        $message = "<p>Hai <strong>" . htmlspecialchars($u['nama'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                                    <p>Anda meminta untuk mengirim ulang tautan aktivasi. Klik tombol di bawah untuk mengaktifkan akun Anda.</p>";
                        $html = build_email_template("Verifikasi Ulang Akun", "Aktivasi Akun Anda", $message, "Aktifkan Akun", $link);

                        list($ok, $errMsg) = send_email($r_email, $u['nama'], $subject, $html);
                        if ($ok) {
                            $success = "Tautan verifikasi baru telah dikirim ke email Anda.";
                        } else {
                            $error = "Gagal mengirim email verifikasi: " . htmlspecialchars($errMsg);
                            // Jika gagal mengirim, tetap biarkan token tersimpan agar bisa coba ulang nanti
                        }
                    } else {
                        $error = "Gagal membuat token verifikasi. Silakan coba lagi.";
                    }
                    $upd->close();
                }
                $q->close();
            } else {
                $error = "Email tidak ditemukan pada sistem.";
            }
        }
    }

    elseif ($action === 'send_reset') {
        // Kirim token reset password
        $s_email = trim($_POST['reset_email'] ?? '');
        if (empty($s_email) || !filter_var($s_email, FILTER_VALIDATE_EMAIL)) {
            $error = "Masukkan email valid untuk reset password.";
        } else {
            $q = $conn->prepare("SELECT user_id, nama, is_verified FROM users WHERE email = ? LIMIT 1");
            $q->bind_param("s", $s_email);
            $q->execute();
            $res = $q->get_result();

            if ($res && $res->num_rows > 0) {
                $u = $res->fetch_assoc();

                // Untuk reset, kita akan menaruh token ke kolom verify_token sementara
                // (catatan: ini overload kolom verify_token, lalu di confirm_reset kita hapus token tersebut)
                try {
                    $resetToken = bin2hex(random_bytes(32));
                } catch (Exception $e) {
                    $resetToken = bin2hex(openssl_random_pseudo_bytes(32));
                }

                $upd = $conn->prepare("UPDATE users SET verify_token = ? WHERE user_id = ?");
                $upd->bind_param("si", $resetToken, $u['user_id']);
                if ($upd->execute()) {
                    // Kirim email reset
                    $link = $baseUrl . "/login.php?reset_link=1&token=" . urlencode($resetToken);
                    $subject = "Permintaan Reset Password - Penjualan Kaos";
                    $message = "<p>Hai <strong>" . htmlspecialchars($u['nama'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                                <p>Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda. Klik tombol di bawah untuk membuka halaman reset. Anda juga dapat menyalin kode/token di bawah dan menempelkannya pada modal \"Konfirmasi Reset\" di halaman login.</p>
                                <p style='word-break:break-word'><strong>Kode reset:</strong><br><code>{$resetToken}</code></p>";

                    $html = build_email_template("Reset Password", "Instruksi Reset Password", $message, "Buka Halaman Reset", $link);
                    list($ok, $errMsg) = send_email($s_email, $u['nama'], $subject, $html);

                    if ($ok) {
                        $success = "Tautan & kode reset telah dikirim ke email Anda.";
                    } else {
                        $error = "Gagal mengirim email reset: " . htmlspecialchars($errMsg);
                    }
                } else {
                    $error = "Gagal membuat token reset. Silakan coba lagi.";
                }
                $upd->close();
            } else {
                $error = "Email tidak ditemukan.";
            }
            if ($q) $q->close();
        }
    }

    elseif ($action === 'confirm_reset') {
        // User memasukkan token + password baru via modal
        $token = trim($_POST['reset_token'] ?? '');
        $newPass = trim($_POST['new_password'] ?? '');

        if (empty($token) || empty($newPass) || strlen($newPass) < 6) {
            $error = "Token dan password (min 6 karakter) harus diisi.";
        } else {
            $q = $conn->prepare("SELECT user_id, nama FROM users WHERE verify_token = ? LIMIT 1");
            $q->bind_param("s", $token);
            $q->execute();
            $res = $q->get_result();

            if ($res && $res->num_rows > 0) {
                $u = $res->fetch_assoc();
                $hashed = password_hash($newPass, PASSWORD_DEFAULT);
                $upd = $conn->prepare("UPDATE users SET password = ?, verify_token = NULL WHERE user_id = ?");
                $upd->bind_param("si", $hashed, $u['user_id']);
                if ($upd->execute()) {
                    $success = "Password berhasil diubah. Silakan login dengan password baru.";
                } else {
                    $error = "Gagal memperbarui password. Silakan coba lagi.";
                }
                $upd->close();
            } else {
                $error = "Token tidak valid atau sudah digunakan.";
            }
            if ($q) $q->close();
        }
    }
}

// Tutup koneksi di akhir script (akan dibuka kembali saat perlu)
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    html, body { overflow-y: scroll; -ms-overflow-style: none; scrollbar-width: none; }
    html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; }
    /* Modal backdrop */
    .modal-backdrop { background: rgba(2,6,23,0.6); }
  </style>
</head>
<body class="bg-gradient-to-br from-gray-900 to-gray-800 flex items-center justify-center min-h-screen relative overflow-hidden">

  <!-- Background -->
  <div class="absolute inset-0 opacity-10 bg-[url('assets/tokobaju.jpeg')] bg-cover bg-center"></div>

  <!-- Card -->
  <div class="relative z-10 bg-gray-900/80 backdrop-blur-md shadow-xl rounded-2xl p-8 w-full max-w-md border border-gray-700">
      
      <!-- Logo -->
      <div class="flex flex-col items-center mb-6">
          <img src="https://cdn-icons-png.flaticon.com/512/892/892781.png" alt="Logo Kaos" class="w-16 h-16 mb-3">
          <h1 class="text-3xl font-bold text-white">Penjualan Kaos</h1>
          <p class="text-gray-400 text-sm mt-1">Sistem Manajemen & Pemesanan Online</p>
      </div>

      <h2 class="text-xl font-semibold text-center text-gray-200 mb-4">Login Akun</h2>

      <?php if (!empty($error)): ?>
          <p class="text-red-500 text-center mb-4 text-sm"><?= $error ?></p>
      <?php endif; ?>
      <?php if (!empty($success)): ?>
          <p class="text-green-400 text-center mb-4 text-sm"><?= $success ?></p>
      <?php endif; ?>

      <form action="" method="POST" class="space-y-5">
          <input type="hidden" name="action" value="login">
          <div>
              <label class="block text-gray-300 font-medium mb-1">Email</label>
              <input type="email" name="email" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                     class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
          </div>

          <div>
              <label class="block text-gray-300 font-medium mb-1">Password</label>
              <input type="password" name="password" required value="<?= htmlspecialchars($password, ENT_QUOTES, 'UTF-8') ?>"
                     class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
          </div>

          <button type="submit" 
                  class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 rounded-lg transition duration-200">
              Login
          </button>
      </form>

      <div class="flex items-center justify-between mt-4">
        <button onclick="openModal('resendModal')" class="text-sm text-gray-300 hover:underline">Kirim ulang verifikasi</button>
        <button onclick="openModal('resetModal')" class="text-sm text-gray-300 hover:underline">Lupa password?</button>
      </div>

      <p class="text-center text-sm text-gray-400 mt-6">
          Belum punya akun?
          <a href="register.php" class="text-blue-400 hover:underline font-medium">Daftar di sini</a>
      </p>

      <footer class="text-center text-gray-500 text-xs mt-8 border-t border-gray-700 pt-3">
          &copy; <?= date("Y") ?> Penjualan Kaos - Semua Hak Dilindungi
      </footer>
  </div>

  <!-- Modal: Resend Verification -->
  <div id="resendModal" class="fixed inset-0 hidden items-center justify-center modal-backdrop z-50">
    <div class="bg-gray-900/95 w-full max-w-md rounded-2xl p-6 border border-gray-700">
      <h3 class="text-lg font-semibold text-white mb-2">Kirim Ulang Verifikasi</h3>
      <p class="text-sm text-gray-400 mb-4">Masukkan email yang terdaftar untuk menerima tautan aktivasi baru.</p>
      <form method="POST" class="space-y-4">
        <input type="hidden" name="action" value="resend_verify">
        <input type="email" name="resend_email" required placeholder="email@domain.com"
               class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100">
        <div class="flex justify-end gap-2">
          <button type="button" onclick="closeModal('resendModal')" class="px-4 py-2 rounded-lg bg-gray-700 text-white">Batal</button>
          <button type="submit" class="px-4 py-2 rounded-lg bg-green-600 text-white hover:bg-green-700">Kirim Ulang</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal: Send Reset -->
  <div id="resetModal" class="fixed inset-0 hidden items-center justify-center modal-backdrop z-50">
    <div class="bg-gray-900/95 w-full max-w-md rounded-2xl p-6 border border-gray-700">
      <h3 class="text-lg font-semibold text-white mb-2">Reset Password</h3>
      <p class="text-sm text-gray-400 mb-4">Masukkan email untuk menerima instruksi reset password (kamu bisa gunakan kode/token yang dikirim).</p>
      <form method="POST" class="space-y-4">
        <input type="hidden" name="action" value="send_reset">
        <input type="email" name="reset_email" required placeholder="email@domain.com"
               class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100">
        <div class="flex justify-between items-center">
          <div class="text-xs text-gray-400">Setelah menerima email, Anda bisa langsung tempelkan kode pada modal konfirmasi reset.</div>
          <div class="flex gap-2">
            <button type="button" onclick="closeModal('resetModal')" class="px-4 py-2 rounded-lg bg-gray-700 text-white">Batal</button>
            <button type="submit" class="px-4 py-2 rounded-lg bg-yellow-600 text-white hover:bg-yellow-700">Kirim</button>
          </div>
        </div>
      </form>

      <hr class="my-4 border-gray-700">

      <h4 class="text-sm font-medium text-gray-200 mb-2">Konfirmasi Reset (gunakan kode dari email)</h4>
      <form method="POST" class="space-y-3">
        <input type="hidden" name="action" value="confirm_reset">
        <input type="text" name="reset_token" required placeholder="Masukkan kode/token" class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100">
        <input type="password" name="new_password" required placeholder="Password baru (min 6 karakter)" class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100">
        <div class="flex justify-end gap-2">
          <button type="button" onclick="closeModal('resetModal')" class="px-4 py-2 rounded-lg bg-gray-700 text-white">Batal</button>
          <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700">Simpan Password</button>
        </div>
      </form>
    </div>
  </div>

<script>
  function openModal(id) {
    document.getElementById(id).classList.remove('hidden');
    document.getElementById(id).classList.add('flex');
  }
  function closeModal(id) {
    document.getElementById(id).classList.remove('flex');
    document.getElementById(id).classList.add('hidden');
  }

  // Jika ada query reset_link (dari email klik), otomatis buka modal reset dan isi token
  (function() {
    const params = new URLSearchParams(window.location.search);
    if (params.get('reset_link') === '1' && params.get('token')) {
      openModal('resetModal');
      // isi token ke field pertama di modal (konfirmasi reset)
      const modal = document.getElementById('resetModal');
      const tokenField = modal.querySelector('input[name="reset_token"]');
      if (tokenField) tokenField.value = params.get('token');
      // hapus param setelah memproses agar tidak terbuka lagi saat refresh
      const url = new URL(window.location);
      url.searchParams.delete('reset_link');
      url.searchParams.delete('token');
      window.history.replaceState({}, document.title, url.toString());
    }
  })();
</script>

</body>
</html>
