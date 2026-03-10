<?php
// conn.php
// File koneksi ke database db_penjualan_kaos
// Salin file ini menjadi conn.php dan sesuaikan kredensial

$host = "localhost";      // Nama host
$user = "root";           // Username MySQL
$pass = "";               // Password MySQL
$db   = "db_penjualan_kaos"; // Nama database

// Membuat koneksi
$conn = new mysqli($host, $user, $pass, $db);

// Cek koneksi
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// Atur karakter agar mendukung UTF-8
$conn->set_charset("utf8mb4");
?>
