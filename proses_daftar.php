<?php
session_start();
include 'Koneksi/koneksi.php';   // menyambung ke database db_sartika

$username  = mysqli_real_escape_string($koneksi, trim($_POST['username'] ?? ''));
$raw_pass  = $_POST['password'] ?? '';
$provinsi  = mysqli_real_escape_string($koneksi, trim($_POST['provinsi'] ?? ''));
$kabupaten = mysqli_real_escape_string($koneksi, trim($_POST['kabupaten'] ?? ''));
$kecamatan = mysqli_real_escape_string($koneksi, trim($_POST['kecamatan'] ?? ''));
$desa      = mysqli_real_escape_string($koneksi, trim($_POST['desa'] ?? ''));

if ($username == '' || $provinsi == '' || $kabupaten == '' || $kecamatan == '' || $desa == '') {
    die("Semua kolom harus diisi");
}

if (!is_string($raw_pass) || $raw_pass === '') {
    die("Password wajib diisi.");
}

if (preg_match('//u', $raw_pass) !== 1) {
    die("Password harus menggunakan karakter UTF-8 yang valid.");
}

if (preg_match('/\A[\p{Z}\t\n\r\f\v]*\z/u', $raw_pass) === 1) {
    die("Password tidak boleh hanya berisi spasi.");
}

$passwordLength = preg_match_all('/./us', $raw_pass);
if ($passwordLength === false) {
    die("Password harus menggunakan karakter UTF-8 yang valid.");
}
if ($passwordLength < 8) {
    die("Password minimal 8 karakter.");
}
if (strlen($raw_pass) > 72) {
    die("Password maksimal 72 byte.");
}

$password = password_hash($raw_pass, PASSWORD_DEFAULT);

// Cek dulu: apakah username ini sudah ada di tabel?
$cek = mysqli_query($koneksi, "SELECT id FROM login WHERE username = '$username'");

if (mysqli_num_rows($cek) > 0) {
    echo "Username sudah terdaftar! <a href='belajar.html'>Kembali</a>";
} else {
    $sql = "INSERT INTO login (username, password, provinsi, kabupaten, kecamatan, desa, role, status)
            VALUES ('$username', '$password', '$provinsi', '$kabupaten', '$kecamatan', '$desa', 'user', 'aktif')";
    $query = mysqli_query($koneksi, $sql);

    if ($query) {
        session_regenerate_id(true);
        $_SESSION['username'] = $username;
        $_SESSION['role']     = 'user';
        header("Location: beranda.php");
        exit;
    } else {
        echo "Gagal menyimpan data: " . mysqli_error($koneksi);
    }
}