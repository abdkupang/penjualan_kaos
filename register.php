<?php
require_once 'conn.php';
require 'vendor/autoload.php'; // PHPMailer via Composer

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$showPopup = false;
$error = '';
$nama = '';
$email = '';
$password = '';
$phone = '';

// Jika ingin mengganti base URL sesuaikan di sini (tanpa slash terakhir)
$baseUrl = "http://localhost/penjualan_kaos";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ambil dan trim input
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $phone = trim($_POST['phone'] ?? '');

    // Validasi dasar
    if (empty($nama) || empty($email) || empty($password)) {
        $error = "Semua kolom bertanda wajib harus diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } elseif (strlen($password) < 6) {
        $error = "Password minimal 6 karakter.";
    } else {
        // Cek apakah email sudah terdaftar
        $cek = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        if (!$cek) {
            $error = "Query error (cek email).";
        } else {
            $cek->bind_param("s", $email);
            $cek->execute();
            $result = $cek->get_result();

            if ($result && $result->num_rows > 0) {
                $error = "Email sudah digunakan! Silakan gunakan email lain.";
            } else {
                // Hash password dan generate token verifikasi
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $role = 'pelanggan';
                try {
                    $verifyToken = bin2hex(random_bytes(32)); // 64 hex chars
                } catch (Exception $e) {
                    // fallback token jika random_bytes gagal
                    $verifyToken = bin2hex(openssl_random_pseudo_bytes(32));
                }

                // Simpan user ke DB (phone opsional)
                $stmt = $conn->prepare("INSERT INTO users (nama, email, password, phone, role, verify_token) VALUES (?, ?, ?, ?, ?, ?)");
                if (!$stmt) {
                    $error = "Query error (insert user).";
                } else {
                    $stmt->bind_param("ssssss", $nama, $email, $hashedPassword, $phone, $role, $verifyToken);

                    if ($stmt->execute()) {
                        // Siapkan email verifikasi
                        $mail = new PHPMailer(true);
                        try {
                            // Konfigurasi SMTP (tetap gunakan konfigurasi awal)
                            $mail->isSMTP();
                            $mail->Host = 'smtp.gmail.com';
                            $mail->SMTPAuth = true;
                            $mail->Username = 'tugastes77@gmail.com'; // ubah sesuai akunmu
                            $mail->Password = 'eets wvuv cexb rtfy';   // App Password
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port = 587;

                            // Pengirim dan penerima
                            $mail->setFrom('tugastes77@gmail.com', 'Penjualan Kaos');
                            $mail->addAddress($email, $nama);

                            // Konten email (HTML) - tema disesuaikan dengan halaman register
                            $verifyLink = $baseUrl . "/aktivasi.php?token=" . urlencode($verifyToken);
                            $mail->isHTML(true);
                            $mail->Subject = "Aktivasi Akun - Penjualan Kaos";
                            $mail->Body = "
                                <div style='font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;color:#111'>
                                  <div style='background:#10b981;padding:20px;border-top-left-radius:8px;border-top-right-radius:8px;text-align:center;color:#fff'>
                                    <h1 style='margin:0;font-size:22px'>Penjualan Kaos</h1>
                                    <p style='margin:6px 0 0;font-size:13px'>Aktivasi Akun Anda</p>
                                  </div>

                                  <div style='background:#fff;padding:24px;border-bottom-left-radius:8px;border-bottom-right-radius:8px;border:1px solid #e6e6e6'>
                                    <p style='margin:0 0 12px'>Halo <strong>" . htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') . "</strong>,</p>

                                    <p style='margin:0 0 12px'>Terima kasih sudah mendaftar di <strong>Penjualan Kaos</strong>. Untuk mulai berbelanja dan menikmati fitur kami, silakan aktifkan akun Anda dengan menekan tombol di bawah ini:</p>

                                    <p style='text-align:center;margin:18px 0'>
                                      <a href='" . $verifyLink . "' style='display:inline-block;padding:12px 22px;border-radius:6px;background:#10b981;color:#fff;text-decoration:none;font-weight:600'>Aktifkan Akun Saya</a>
                                    </p>

                                    <p style='margin:0 0 8px;font-size:13px;color:#444'>Jika tombol tidak bekerja, salin tautan ini ke browser Anda:</p>
                                    <p style='word-wrap:break-word;font-size:13px;color:#0066cc'><a href='" . $verifyLink . "'>" . $verifyLink . "</a></p>

                                    <hr style='margin:18px 0;border:none;border-top:1px solid #f0f0f0'>

                                    <p style='font-size:12px;color:#666;margin:0'>Jika Anda tidak mendaftar di situs kami, abaikan email ini. Tautan aktivasi akan kedaluwarsa dalam 24 jam.</p>

                                    <p style='margin-top:12px;font-size:12px;color:#999'>Salam,<br>Tim Penjualan Kaos</p>
                                  </div>
                                </div>
                            ";

                            // Kirim email
                            $mail->send();
                            $showPopup = true;

                            // Kosongkan input agar form bersih setelah submit
                            $nama = $email = $password = $phone = '';

                        } catch (Exception $e) {
                            // Hapus user yang baru dibuat agar tidak ada user tanpa verifikasi yang tertinggal jika email gagal dikirim
                            $deleteStmt = $conn->prepare("DELETE FROM users WHERE verify_token = ?");
                            if ($deleteStmt) {
                                $deleteStmt->bind_param("s", $verifyToken);
                                $deleteStmt->execute();
                                $deleteStmt->close();
                            }
                            $error = "Gagal mengirim email verifikasi. Silakan coba lagi nanti.";
                        }
                    } else {
                        $error = "Terjadi kesalahan saat menyimpan data. Silakan coba lagi.";
                    }

                    $stmt->close();
                }
            }
            $cek->close();
        }
    }
}

// Tutup koneksi
$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Register - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    html, body {
      overflow-y: scroll;
      -ms-overflow-style: none;
      scrollbar-width: none;
    }
    html::-webkit-scrollbar, body::-webkit-scrollbar { display: none; }

    .popup {
      position: fixed;
      top: 30%;
      left: 50%;
      transform: translate(-50%, -50%);
      background-color: #10b981;
      color: white;
      padding: 1rem 2rem;
      border-radius: 0.75rem;
      box-shadow: 0 4px 20px rgba(0,0,0,0.3);
      font-weight: 600;
      text-align: center;
      z-index: 9999;
      opacity: 0;
      animation: fadeInOut 3s ease forwards;
    }
    @keyframes fadeInOut {
      0% { opacity: 0; transform: translate(-50%, -50%) scale(0.9); }
      10% { opacity: 1; transform: translate(-50%, -50%) scale(1); }
      90% { opacity: 1; }
      100% { opacity: 0; transform: translate(-50%, -50%) scale(0.9); }
    }
  </style>
</head>
<body class="bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen relative overflow-y-auto">

  <!-- Background Gambar -->
  <div class="absolute inset-0 opacity-10 bg-[url('assets/tokobaju.jpeg')] bg-cover bg-center"></div>

<?php if ($showPopup): ?>
  <div class="popup">Pendaftaran berhasil — email verifikasi telah dikirim. Periksa kotak masuk Anda.</div>
  <script>
    setTimeout(() => {
      window.location.href = "login.php";
    }, 3500);
  </script>
<?php endif; ?>

  <div class="relative z-10 flex justify-center py-10 px-4">
    <div class="bg-gray-900/80 backdrop-blur-md border border-gray-700 shadow-2xl rounded-2xl p-6 sm:p-8 w-full max-w-md md:max-w-lg lg:max-w-md">
      <div class="flex flex-col items-center mb-6">
        <img src="https://cdn-icons-png.flaticon.com/512/892/892781.png" alt="Logo Kaos" class="w-14 h-14 sm:w-16 sm:h-16 mb-3">
        <h1 class="text-2xl sm:text-3xl font-bold text-white text-center">Penjualan Kaos</h1>
        <p class="text-gray-400 text-xs sm:text-sm text-center mt-1">Buat akun baru untuk mulai berbelanja</p>
      </div>

      <h2 class="text-lg sm:text-xl font-semibold text-center text-gray-200 mb-6">Form Registrasi</h2>

      <?php if (!empty($error)): ?>
        <p class="text-red-500 text-center mb-4 text-sm"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>

      <form action="" method="POST" class="space-y-5">
        <div>
          <label class="block text-gray-300 font-medium mb-1 text-sm sm:text-base">Nama Lengkap</label>
          <input type="text" name="nama" required value="<?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100 text-sm sm:text-base focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>

        <div>
          <label class="block text-gray-300 font-medium mb-1 text-sm sm:text-base">Email</label>
          <input type="email" name="email" required value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100 text-sm sm:text-base focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>

        <div>
          <label class="block text-gray-300 font-medium mb-1 text-sm sm:text-base">Nomor Telepon (opsional)</label>
          <input type="text" name="phone" value="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100 text-sm sm:text-base focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>

        <div>
          <label class="block text-gray-300 font-medium mb-1 text-sm sm:text-base">Password</label>
          <input type="password" name="password" required value="<?= htmlspecialchars($password, ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full bg-gray-800 border border-gray-600 rounded-lg px-4 py-2 text-gray-100 text-sm sm:text-base focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>

        <button type="submit"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 rounded-lg text-sm sm:text-base transition duration-200">
          Daftar Akun
        </button>
      </form>

      <p class="text-center text-xs sm:text-sm text-gray-400 mt-6">
        Sudah punya akun?
        <a href="login.php" class="text-blue-400 hover:underline font-medium">Login di sini</a>
      </p>

      <footer class="text-center text-gray-500 text-[10px] sm:text-xs mt-8 border-t border-gray-700 pt-3">
        &copy; <?= date("Y") ?> Penjualan Kaos - Semua Hak Dilindungi
      </footer>

    </div>
  </div>

</body>
</html>
