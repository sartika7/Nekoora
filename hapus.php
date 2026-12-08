<?php
session_start();

if (!isset($_SESSION['username'], $_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: belajar.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode permintaan tidak diizinkan.');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (
    !isset($_SESSION['csrf_admin'])
    || !is_string($_SESSION['csrf_admin'])
    || !is_string($csrfToken)
    || !hash_equals($_SESSION['csrf_admin'], $csrfToken)
) {
    $_SESSION['dashboard_flash'] = [
        'type' => 'error',
        'message' => 'Permintaan hapus akun tidak valid. Muat ulang dashboard lalu coba kembali.',
    ];
    header('Location: dashboard.php#akun');
    exit;
}

$usernameTarget = $_POST['username'] ?? '';
if (!is_string($usernameTarget) || trim($usernameTarget) === '') {
    $_SESSION['dashboard_flash'] = [
        'type' => 'error',
        'message' => 'Akun yang dipilih tidak valid.',
    ];
    header('Location: dashboard.php#akun');
    exit;
}

if (strcasecmp($usernameTarget, (string) $_SESSION['username']) === 0) {
    $_SESSION['dashboard_flash'] = [
        'type' => 'error',
        'message' => 'Anda tidak dapat menghapus akun admin yang sedang digunakan.',
    ];
    header('Location: dashboard.php#akun');
    exit;
}

include 'Koneksi/koneksi.php';
mysqli_report(MYSQLI_REPORT_OFF);

$deleteStatement = mysqli_prepare(
    $koneksi,
    "DELETE FROM login WHERE username = ? AND role = 'user'"
);
if (!$deleteStatement) {
    error_log('Hapus akun admin - Gagal menyiapkan query: ' . mysqli_error($koneksi));
    $_SESSION['dashboard_flash'] = [
        'type' => 'error',
        'message' => 'Akun tidak dapat dihapus saat ini. Silakan coba kembali.',
    ];
    header('Location: dashboard.php#akun');
    exit;
}

if (
    !mysqli_stmt_bind_param($deleteStatement, 's', $usernameTarget)
    || !mysqli_stmt_execute($deleteStatement)
) {
    error_log('Hapus akun admin - Gagal menghapus akun: ' . mysqli_stmt_error($deleteStatement));
    mysqli_stmt_close($deleteStatement);
    $_SESSION['dashboard_flash'] = [
        'type' => 'error',
        'message' => 'Akun tidak dapat dihapus. Data akun mungkin masih digunakan oleh laporan terkait.',
    ];
    header('Location: dashboard.php#akun');
    exit;
}

$deletedRows = mysqli_stmt_affected_rows($deleteStatement);
mysqli_stmt_close($deleteStatement);

if ($deletedRows === 1) {
    $_SESSION['dashboard_flash'] = [
        'type' => 'success',
        'message' => 'Akun pengguna berhasil dihapus.',
    ];
} else {
    $_SESSION['dashboard_flash'] = [
        'type' => 'error',
        'message' => 'Akun tidak ditemukan atau bukan akun pengguna.',
    ];
}

header('Location: dashboard.php#akun');
exit;
