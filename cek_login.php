<?php
session_start();                              // wajib paling atas
header('Content-Type: application/json');     // beritahu browser bahwa balasannya JSON
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
include 'Koneksi/koneksi.php';

function loginSafeDetailReturnTo($requestedReturnTo): ?string
{
    if (!is_string($requestedReturnTo) || strlen($requestedReturnTo) > 4000) {
        return null;
    }

    $returnParts = parse_url($requestedReturnTo);
    if (
        $returnParts === false
        || ($returnParts['path'] ?? '') !== 'detail_publik.php'
        || !isset($returnParts['query'])
        || isset($returnParts['scheme'])
        || isset($returnParts['host'])
        || isset($returnParts['user'])
        || isset($returnParts['pass'])
        || isset($returnParts['port'])
        || isset($returnParts['fragment'])
    ) {
        return null;
    }

    parse_str($returnParts['query'], $returnParameters);
    if (array_diff(array_keys($returnParameters), ['id', 'q', 'jenis', 'kategori', 'asal']) !== []) {
        return null;
    }

    $rawReportId = $returnParameters['id'] ?? null;
    if (!is_string($rawReportId) || preg_match('/\A[1-9][0-9]*\z/', $rawReportId) !== 1) {
        return null;
    }
    $reportId = filter_var(
        $rawReportId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($reportId === false) {
        return null;
    }

    $safeParameters = ['id' => $reportId];
    foreach (['q', 'jenis', 'kategori', 'asal'] as $parameter) {
        if (!array_key_exists($parameter, $returnParameters)) {
            continue;
        }

        $value = $returnParameters[$parameter];
        if (
            !is_string($value)
            || $value === ''
            || strlen($value) > 400
            || preg_match('//u', $value) !== 1
            || ($parameter === 'jenis' && !in_array($value, ['Kehilangan', 'Temuan'], true))
            || ($parameter === 'asal' && !in_array($value, ['index', 'pencarian', 'klaim'], true))
        ) {
            return null;
        }
        $safeParameters[$parameter] = $value;
    }

    $safeReturnTo = 'detail_publik.php?'
        . http_build_query($safeParameters, '', '&', PHP_QUERY_RFC3986);
    return $safeReturnTo === $requestedReturnTo ? $safeReturnTo : null;
}

$username = mysqli_real_escape_string($koneksi, trim($_POST['username'] ?? ''));
$password = $_POST['password'] ?? '';         // password asli, belum diacak

$query = mysqli_query($koneksi, "SELECT * FROM login WHERE username = '$username'");
$data  = mysqli_fetch_assoc($query);

// Berhasil kalau akunnya ada DAN password cocok dengan hash di database
if ($data && password_verify($password, $data['password']) && in_array($data['role'], ['admin', 'user'], true)) {
    session_regenerate_id(true);
    $_SESSION['username'] = $data['username'];   // catat bahwa pengguna sudah login
    $_SESSION['role'] = $data['role'];           // catat role (admin/user)

    $tujuan = ($data['role'] === 'admin') ? 'dashboard.php' : 'beranda.php';
    $requestedReturnTo = $_POST['return_to'] ?? '';
    $safeReturnTo = $data['role'] === 'user'
        ? loginSafeDetailReturnTo($requestedReturnTo)
        : null;
    if ($safeReturnTo !== null) {
        $tujuan = $safeReturnTo;
    }

    echo json_encode(['status' => true,  'pesan' => 'Login berhasil', 'tujuan' => $tujuan]);
} else {
    echo json_encode(['status' => false, 'pesan' => 'Username atau password salah. Silakan coba lagi.']);
}
?>