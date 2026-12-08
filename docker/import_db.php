<?php
// Impor sekali jalan: hanya jika penanda _import_done belum ada di database.
$h = getenv('MYSQLHOST'); $u = getenv('MYSQLUSER'); $p = getenv('MYSQLPASSWORD');
$d = getenv('MYSQLDATABASE'); $port = (int) (getenv('MYSQLPORT') ?: 3306);
$files = glob('/var/www/html/db_sartika*.sql'); rsort($files); $file = $files[0] ?? '';
if (!$h || !$u || !$d || !is_file($file)) { fwrite(STDERR, "[import] dilewati: konfigurasi/file tidak ada\n"); exit(0); }
mysqli_report(MYSQLI_REPORT_OFF);
$db = null;
for ($i = 0; $i < 20; $i++) { $db = @mysqli_connect($h, $u, $p === false ? '' : $p, $d, $port); if ($db) break; sleep(3); }
if (!$db) { fwrite(STDERR, "[import] gagal konek: " . mysqli_connect_error() . "\n"); exit(0); }
$r = $db->query("SHOW TABLES LIKE '_import_done'");
if ($r && $r->num_rows > 0) { fwrite(STDERR, "[import] tabel sudah ada, dilewati\n"); exit(0); }
$db->set_charset('utf8mb4');
$delim = ';'; $buf = ''; $err = null;
foreach (file($file) as $line) {
    $t = trim($line);
    if ($buf === '' && preg_match('/^DELIMITER\s+(\S+)/i', $t, $m)) { $delim = $m[1]; continue; }
    if ($buf === '' && ($t === '' || strncmp($t, '--', 2) === 0)) continue;
    $buf .= $line;
    if (substr(rtrim($buf), -strlen($delim)) === $delim) {
        $sql = substr(rtrim($buf), 0, -strlen($delim));
        $buf = '';
        if (trim($sql) === '') continue;
        // MySQL 8 menolak ON UPDATE CASCADE pada kolom dasar generated column (MariaDB mengizinkan).
        $sql = preg_replace('/(`fk_klaim_laporan_pemilik`.*?)\s+ON UPDATE CASCADE/s', '$1', $sql);
        if (!$db->query($sql)) { $err = $db->error . ' | ' . substr(trim($sql), 0, 80); break; }
    }
}
if ($err === null) $db->query("CREATE TABLE IF NOT EXISTS _import_done (id INT PRIMARY KEY)");
fwrite(STDERR, $err !== null ? "[import] error: $err\n" : "[import] selesai\n");
