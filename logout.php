<?php
session_start();
$_SESSION = [];
session_unset();
session_destroy();
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Logout - Penjualan Kaos</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <meta http-equiv="refresh" content="2;url=login.php">
</head>
<body class="bg-gradient-to-br from-gray-900 to-gray-800 flex items-center justify-center min-h-screen relative overflow-hidden">

  <!-- Background -->
  <div class="absolute inset-0 opacity-10 bg-[url('assets/tokobaju.jpeg')] bg-cover bg-center"></div>

  <!-- Popup Logout -->
  <div class="relative z-10 bg-gray-900/80 backdrop-blur-md border border-gray-700 rounded-2xl p-8 shadow-xl text-center max-w-md w-full">
    <img src="https://cdn-icons-png.flaticon.com/512/1828/1828490.png" alt="Logout Icon" class="w-16 h-16 mx-auto mb-4">
    <h2 class="text-2xl font-bold text-white mb-2">Berhasil Logout</h2>
    <p class="text-gray-400 text-sm mb-4">Anda telah keluar dari akun. Mengarahkan kembali ke halaman login...</p>
    <div class="flex justify-center">
      <div class="w-32 h-2 bg-gray-700 rounded-full overflow-hidden">
        <div class="h-full bg-blue-600 animate-pulse"></div>
      </div>
    </div>
  </div>

</body>
</html>
