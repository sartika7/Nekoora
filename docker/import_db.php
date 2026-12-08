<?php
// Impor sekali jalan: hanya jika tabel `login` belum ada di database.
$h = getenv('MYSQLHOST'); $u = getenv('MYSQLUSER'); $p = getenv('MYSQLPASSWORD');
$d = getenv('MYSQLDATABASE'); $port = (int) (getenv('MYSQLPORT') ?: 3306);
$file = '/var/www/html/db_sartika (7).sql';
if (!$h || !$u || !$d || !is_file($file)) { fwrite(STDERR, "[import] dilewati: konfigurasi/file tidak ada\n"); exit(0); }
mysqli_report(MYSQLI_REPORT_OFF);
$db = null;
for ($i = 0; $i < 20; $i++) { $db = @mysqli_connect($h, $u, $p === false ? '' : $p, $d, $port); if ($db) break; sleep(3); }
if (!$db) { fwrite(STDERR, "[import] gagal konek: " . mysqli_connect_error() . "\n"); exit(0); }
$r = $db->query("SHOW TABLES LIKE 'login'");
if ($r && $r->num_rows > 0) { fwrite(STDERR, "[import] tabel sudah ada, dilewati\n"); exit(0); }
$db->set_charset('utf8mb4');
if ($db->multi_query(file_get_contents($file))) {
    do { if ($res = $db->store_result()) $res->free(); } while ($db->more_results() && $db->next_result());
}
fwrite(STDERR, $db->errno ? "[import] error: " . $db->error . "\n" : "[import] selesai\n");
