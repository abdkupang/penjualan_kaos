<?php
session_start();
require_once '../conn.php';

// Pastikan user login
if (!isset($_SESSION['user_id'])) {
    $_SESSION['error'] = "Silakan login terlebih dahulu.";
    header("Location: ../login.php");
    exit;
}

$user_id   = (int)$_SESSION['user_id'];
$catatan   = trim($_POST['catatan'] ?? '');
$alamat_id = isset($_POST['alamat_id']) && $_POST['alamat_id'] !== '' ? (int)$_POST['alamat_id'] : null;

// ===============================
// VALIDASI ITEM TERPILIH
// ===============================
$selectedItems = $_POST['checkout_items'] ?? [];

if (empty($selectedItems) || !is_array($selectedItems)) {
    $_SESSION['error'] = "Tidak ada item yang dipilih untuk checkout.";
    header("Location: keranjang.php");
    exit;
}

$selectedItems = array_map('intval', $selectedItems);

// ===============================
// AMBIL ITEM KERANJANG TERPILIH
// ===============================
$placeholders = implode(',', array_fill(0, count($selectedItems), '?'));
$types = str_repeat('i', count($selectedItems));

$sql = "
    SELECT k.keranjang_id, k.varian_id, k.jumlah
    FROM keranjang k
    WHERE k.user_id = ?
      AND k.keranjang_id IN ($placeholders)
";

$g = $conn->prepare($sql);
if (!$g) {
    $_SESSION['error'] = "Gagal menyiapkan data checkout.";
    header("Location: keranjang.php");
    exit;
}

$g->bind_param("i".$types, $user_id, ...$selectedItems);
$g->execute();
$res = $g->get_result();

$cartItems = [];
while ($r = $res->fetch_assoc()) {
    $cartItems[] = $r;
}
$g->close();

if (empty($cartItems)) {
    $_SESSION['error'] = "Item checkout tidak valid atau sudah dihapus.";
    header("Location: keranjang.php");
    exit;
}

// ===============================
// MULAI TRANSAKSI
// ===============================
$conn->begin_transaction();

try {
    // lock varian
    $lockVarianStmt = $conn->prepare("
        SELECT produk_id, stok, harga_override
        FROM produk_varian
        WHERE varian_id = ?
        FOR UPDATE
    ");
    if (!$lockVarianStmt) throw new Exception("Gagal lock varian.");

    $getProdukPriceStmt = $conn->prepare("
        SELECT harga FROM produk WHERE produk_id = ? LIMIT 1
    ");
    if (!$getProdukPriceStmt) throw new Exception("Gagal ambil harga produk.");

    $total = 0.0;
    $orderItems = [];

    foreach ($cartItems as $ci) {
        $varian_id = (int)$ci['varian_id'];
        $qty       = (int)$ci['jumlah'];

        $lockVarianStmt->bind_param("i", $varian_id);
        $lockVarianStmt->execute();
        $lr = $lockVarianStmt->get_result();

        if (!$lr || $lr->num_rows === 0) {
            throw new Exception("Varian tidak ditemukan (ID: {$varian_id}).");
        }

        $lrow = $lr->fetch_assoc();
        $stok_now       = (int)$lrow['stok'];
        $produk_id      = (int)$lrow['produk_id'];
        $harga_override = $lrow['harga_override'];

        if ($stok_now <= 0) {
            throw new Exception("Stok varian kosong (ID: {$varian_id}).");
        }

        if ($qty > $stok_now) {
            throw new Exception("Jumlah melebihi stok untuk varian {$varian_id}.");
        }

        $getProdukPriceStmt->bind_param("i", $produk_id);
        $getProdukPriceStmt->execute();
        $pr = $getProdukPriceStmt->get_result();

        if (!$pr || $pr->num_rows === 0) {
            throw new Exception("Produk tidak ditemukan (ID: {$produk_id}).");
        }

        $prow = $pr->fetch_assoc();
        $harga_produk = (float)$prow['harga'];

        $harga_final = ($harga_override !== null)
            ? (float)$harga_override
            : $harga_produk;

        $subtotal = $harga_final * $qty;
        $total += $subtotal;

        $orderItems[] = [
            'varian_id' => $varian_id,
            'qty'       => $qty,
            'harga'     => $harga_final
        ];
    }

    // ===============================
    // INSERT PESANAN
    // ===============================
    $status = 'Diproses';
    $total_str = (string)$total;

    if ($alamat_id === null) {
        $insertPesanan = $conn->prepare("
            INSERT INTO pesanan
            (user_id, alamat_id, tanggal_pesan, status, total, catatan, created_at)
            VALUES (?, NULL, NOW(), ?, ?, ?, NOW())
        ");
        $insertPesanan->bind_param("isss", $user_id, $status, $total_str, $catatan);
    } else {
        $insertPesanan = $conn->prepare("
            INSERT INTO pesanan
            (user_id, alamat_id, tanggal_pesan, status, total, catatan, created_at)
            VALUES (?, ?, NOW(), ?, ?, ?, NOW())
        ");
        $insertPesanan->bind_param("iisss", $user_id, $alamat_id, $status, $total_str, $catatan);
    }

    if (!$insertPesanan->execute()) {
        throw new Exception("Gagal membuat pesanan.");
    }

    $pesanan_id = $conn->insert_id;
    $insertPesanan->close();

    // ===============================
    // INSERT DETAIL + UPDATE STOK
    // ===============================
    $insertDetailStmt = $conn->prepare("
        INSERT INTO detail_pesanan
        (pesanan_id, varian_id, jumlah, harga)
        VALUES (?, ?, ?, ?)
    ");

    $updateStokStmt = $conn->prepare("
        UPDATE produk_varian
        SET stok = stok - ?
        WHERE varian_id = ?
    ");

    foreach ($orderItems as $oi) {
        $insertDetailStmt->bind_param(
            "iiid",
            $pesanan_id,
            $oi['varian_id'],
            $oi['qty'],
            $oi['harga']
        );
        $insertDetailStmt->execute();

        $updateStokStmt->bind_param(
            "ii",
            $oi['qty'],
            $oi['varian_id']
        );
        $updateStokStmt->execute();
    }

    // ===============================
    // HAPUS HANYA ITEM YANG DIBELI
    // ===============================
    $delPlaceholders = implode(',', array_fill(0, count($selectedItems), '?'));
    $delTypes = str_repeat('i', count($selectedItems));

    $delSql = "
        DELETE FROM keranjang
        WHERE user_id = ?
          AND keranjang_id IN ($delPlaceholders)
    ";

    $delCartStmt = $conn->prepare($delSql);
    $delCartStmt->bind_param("i".$delTypes, $user_id, ...$selectedItems);
    $delCartStmt->execute();

    // ===============================
    // COMMIT
    // ===============================
    $conn->commit();

    $_SESSION['success'] = "Checkout berhasil. Pesanan dibuat (ID: {$pesanan_id}).";
    header("Location: riwayat.php");
    exit;

} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['error'] = "Checkout gagal: " . $e->getMessage();
    header("Location: keranjang.php");
    exit;
}
