<?php
session_start();
require_once '../conn.php';

// Pastikan user login
if (!isset($_SESSION['user_id'])) {
    // arahkan ke login dengan pesan
    $_SESSION['error'] = "Silakan login untuk menambahkan produk ke keranjang.";
    header("Location: ../login.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Ambil data dari request (POST). Jika dipanggil via GET (link tambah cepat), juga support.
$varian_id = isset($_REQUEST['varian_id']) ? (int)$_REQUEST['varian_id'] : 0;
$jumlah = isset($_REQUEST['jumlah']) ? (int)$_REQUEST['jumlah'] : 1;

// fallback jumlah minimal 1
if ($jumlah < 1) $jumlah = 1;

// default redirect: kembali ke product detail jika ada referer, else ke keranjang
$referer = $_SERVER['HTTP_REFERER'] ?? null;
$defaultRedirect = 'keranjang.php';
$redirectTo = $referer ? $referer : $defaultRedirect;

// pesan flash
$_SESSION['success'] = null;
$_SESSION['error'] = null;

if ($varian_id <= 0) {
    $_SESSION['error'] = "Varian produk tidak valid.";
    header("Location: " . $redirectTo);
    exit;
}

try {
    // mulai transaksi
    $conn->begin_transaction();

    // 1) Ambil info varian: stok dan produk_id (opsional)
    $vStmt = $conn->prepare("SELECT produk_id, stok FROM produk_varian WHERE varian_id = ? LIMIT 1");
    if (!$vStmt) throw new Exception("Query error (varian).");
    $vStmt->bind_param("i", $varian_id);
    $vStmt->execute();
    $vRes = $vStmt->get_result();
    if (!$vRes || $vRes->num_rows === 0) {
        $vStmt->close();
        $conn->rollback();
        $_SESSION['error'] = "Varian tidak ditemukan.";
        header("Location: " . $redirectTo);
        exit;
    }
    $vRow = $vRes->fetch_assoc();
    $stok = (int)$vRow['stok'];
    $produk_id = (int)$vRow['produk_id'];
    $vStmt->close();

    if ($stok <= 0) {
        $conn->rollback();
        $_SESSION['error'] = "Maaf, stok varian ini kosong.";
        header("Location: " . $redirectTo);
        exit;
    }

    // 2) Cek apakah user sudah punya entry keranjang untuk varian ini
    $cStmt = $conn->prepare("SELECT keranjang_id, jumlah FROM keranjang WHERE user_id = ? AND varian_id = ? LIMIT 1");
    if (!$cStmt) throw new Exception("Query error (cek keranjang).");
    $cStmt->bind_param("ii", $user_id, $varian_id);
    $cStmt->execute();
    $cRes = $cStmt->get_result();

    if ($cRes && $cRes->num_rows > 0) {
        // update jumlah (tambah)
        $cRow = $cRes->fetch_assoc();
        $existing_id = (int)$cRow['keranjang_id'];
        $existing_qty = (int)$cRow['jumlah'];
        $new_qty = $existing_qty + $jumlah;

        if ($new_qty > $stok) {
            // batasi pada stok maksimum
            $new_qty = $stok;
        }

        // Jika jumlah tidak berubah (misal sudah penuh), sampaikan pesan
        if ($new_qty == $existing_qty) {
            $conn->rollback();
            $_SESSION['error'] = "Jumlah di keranjang sudah mencapai batas stok (maks {$stok}).";
            header("Location: " . $redirectTo);
            exit;
        }

        $uStmt = $conn->prepare("UPDATE keranjang SET jumlah = ?, created_at = CURRENT_TIMESTAMP WHERE keranjang_id = ?");
        if (!$uStmt) throw new Exception("Query error (update keranjang).");
        $uStmt->bind_param("ii", $new_qty, $existing_id);
        if (!$uStmt->execute()) {
            $uStmt->close();
            $conn->rollback();
            $_SESSION['error'] = "Gagal memperbarui keranjang. Silakan coba lagi.";
            header("Location: " . $redirectTo);
            exit;
        }
        $uStmt->close();

        $conn->commit();
        $_SESSION['success'] = "Jumlah produk berhasil diperbarui di keranjang (saat ini: {$new_qty}).";
        header("Location: " . $redirectTo);
        exit;

    } else {
        // insert baru, pastikan jumlah tidak melebihi stok
        if ($jumlah > $stok) $jumlah = $stok;

        $iStmt = $conn->prepare("INSERT INTO keranjang (user_id, varian_id, jumlah, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)");
        if (!$iStmt) throw new Exception("Query error (insert keranjang).");
        $iStmt->bind_param("iii", $user_id, $varian_id, $jumlah);
        if (!$iStmt->execute()) {
            $iStmt->close();
            $conn->rollback();
            $_SESSION['error'] = "Gagal menambahkan ke keranjang. Silakan coba lagi.";
            header("Location: " . $redirectTo);
            exit;
        }
        $iStmt->close();

        $conn->commit();
        $_SESSION['success'] = "Produk berhasil ditambahkan ke keranjang (jumlah: {$jumlah}).";
        header("Location: " . $redirectTo);
        exit;
    }

} catch (Exception $e) {
    // rollback on error
    if ($conn->errno) $conn->rollback();
    $_SESSION['error'] = "Terjadi kesalahan: " . ($e->getMessage());
    header("Location: " . $redirectTo);
    exit;
} finally {
    // best-effort close connection
    if (isset($vStmt) && $vStmt) @$vStmt->close();
    if (isset($cStmt) && $cStmt) @$cStmt->close();
    if (isset($iStmt) && $iStmt) @$iStmt->close();
    if (isset($uStmt) && $uStmt) @$uStmt->close();
    // NOTE: jangan menutup koneksi global jika file lain masih gunakan setelah include
    if ($conn) $conn->close();
}
?>
