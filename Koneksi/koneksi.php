<?php
$mysqlEnvironment = [
    'MYSQLHOST' => getenv('MYSQLHOST'),
    'MYSQLPORT' => getenv('MYSQLPORT'),
    'MYSQLUSER' => getenv('MYSQLUSER'),
    'MYSQLPASSWORD' => getenv('MYSQLPASSWORD'),
    'MYSQLDATABASE' => getenv('MYSQLDATABASE'),
];

$usesRailwayConfig = false;
foreach ($mysqlEnvironment as $value) {
    if ($value !== false) {
        $usesRailwayConfig = true;
        break;
    }
}

if ($usesRailwayConfig) {
    $missingVariables = [];
    foreach ($mysqlEnvironment as $name => $value) {
        if ($value === false || trim($value) === '') {
            $missingVariables[] = $name;
        }
    }

    if ($missingVariables !== []) {
        die('Variabel koneksi database belum lengkap: ' . implode(', ', $missingVariables));
    }

    $port = filter_var(
        $mysqlEnvironment['MYSQLPORT'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 65535]]
    );
    if ($port === false) {
        die('MYSQLPORT harus berupa nomor port yang valid.');
    }

    $host = $mysqlEnvironment['MYSQLHOST'];
    $username = $mysqlEnvironment['MYSQLUSER'];
    $password = $mysqlEnvironment['MYSQLPASSWORD'];
    $database = $mysqlEnvironment['MYSQLDATABASE'];
} else {
    $host = 'localhost';
    $port = 3307;
    $username = 'root';
    $password = '';
    $database = 'db_sartika';
}

$koneksi = mysqli_connect($host, $username, $password, $database, $port);
if (!$koneksi) {
    die("Koneksi gagal: " . mysqli_connect_error());
}
?>