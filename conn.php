<?php
// conn.php
// File koneksi ke database db_penjualan_kaos

$host = "localhost";      // Nama host, biasanya 'localhost'
$user = "root";           // Username MySQL (default: root di localhost)
$pass = "";               // Password MySQL (kosong di localhost XAMPP)
$db   = "db_penjualan_kaos"; // Nama database

// Membuat koneksi
$conn = new mysqli($host, $user, $pass, $db);

// Cek koneksi
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
} else {
    // echo "Koneksi berhasil"; // Aktifkan jika ingin tes koneksi
}

// Atur karakter agar mendukung UTF-8
$conn->set_charset("utf8mb4");
?>
