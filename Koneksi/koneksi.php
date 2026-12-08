<?php
// Membaca konfigurasi dari environment (Railway), dengan fallback ke XAMPP lokal.
$host     = getenv('MYSQLHOST') ?: "localhost";
$username = getenv('MYSQLUSER') ?: "root";
$password = getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : "";
$database = getenv('MYSQLDATABASE') ?: "db_sartika";
$port     = (int) (getenv('MYSQLPORT') ?: 3306);

$koneksi = mysqli_connect($host, $username, $password, $database, $port);
if (!$koneksi) {
    die("Koneksi gagal: " . mysqli_connect_error());
}
?>
