<?php
require_once 'conn.php';

$message = "";
$type = ""; // success, warning, error
$redirect = "";
$redirectUrl = "";

if (isset($_GET['token'])) {
    $token = $_GET['token'];

    $stmt = $conn->prepare("SELECT * FROM users WHERE verify_token = ? LIMIT 1");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();

        if ($user['is_verified'] == 0) {
            // Update status verifikasi
            $update = $conn->prepare("UPDATE users SET is_verified = 1, verify_token = NULL WHERE user_id = ?");
            $update->bind_param("i", $user['user_id']);
            $update->execute();

            $type = "success";
            $message = "Akun Anda berhasil diverifikasi! Sekarang Anda dapat login.";
            $redirectUrl = "login.php";
        } else {
            $type = "warning";
            $message = "Akun ini sudah diverifikasi sebelumnya.";
            $redirectUrl = "login.php";
        }
    } else {
        $type = "error";
        $message = "Token tidak valid atau sudah digunakan.";
        $redirectUrl = "register.php";
    }
} else {
    $type = "error";
    $message = "Token tidak ditemukan!";
    $redirectUrl = "register.php";
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Aktivasi Akun</title>
<script src="https://cdn.tailwindcss.com"></script>

<style>
    .fade-in {
        animation: fadeIn 0.8s ease forwards;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }
</style>

</head>
<body class="bg-gradient-to-br from-gray-900 to-gray-800 min-h-screen flex items-center justify-center">

<div class="bg-gray-900/80 backdrop-blur-md border border-gray-700 shadow-2xl rounded-2xl p-8 w-full max-w-md fade-in">

    <?php if ($type === "success"): ?>
        <div class="text-green-400 text-center text-6xl mb-4">✔</div>
        <h2 class="text-green-400 text-center text-2xl font-bold mb-3">Verifikasi Berhasil</h2>
    <?php elseif ($type === "warning"): ?>
        <div class="text-yellow-400 text-center text-6xl mb-4">⚠</div>
        <h2 class="text-yellow-400 text-center text-2xl font-bold mb-3">Sudah Diverifikasi</h2>
    <?php else: ?>
        <div class="text-red-400 text-center text-6xl mb-4">✖</div>
        <h2 class="text-red-400 text-center text-2xl font-bold mb-3">Verifikasi Gagal</h2>
    <?php endif; ?>

    <p class="text-gray-300 text-center text-sm mb-6"><?= htmlspecialchars($message) ?></p>

    <p class="text-gray-400 text-center text-xs mb-3">
        Anda akan dialihkan dalam <span id="count">4</span> detik...
    </p>

    <a href="<?= $redirectUrl ?>"
       class="block text-center bg-blue-600 hover:bg-blue-700 text-white py-2 rounded-lg text-sm transition duration-200">
        Pergi Sekarang
    </a>
</div>

<script>
    let count = 4;
    const interval = setInterval(() => {
        count--;
        document.getElementById('count').innerText = count;
        if (count <= 0) {
            clearInterval(interval);
            window.location.href = "<?= $redirectUrl ?>";
        }
    }, 1000);
</script>

</body>
</html>
