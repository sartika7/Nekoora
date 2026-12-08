<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['username'], $_SESSION['role']) || $_SESSION['role'] !== 'user') {
    $tujuan = isset($_SESSION['role']) && $_SESSION['role'] === 'admin'
        ? 'dashboard.php'
        : 'belajar.html';
    header('Location: ' . $tujuan);
    exit;
}

include 'Koneksi/koneksi.php';

function petaKampusGagalDatabase(string $operasi, string $detail): void
{
    error_log('Peta Kampus - ' . $operasi . ': ' . $detail);
    http_response_code(500);
    exit('Peta kampus tidak dapat dimuat saat ini. Silakan coba kembali nanti.');
}

$usernameSesi = (string) $_SESSION['username'];
$akunStatement = $koneksi->prepare('SELECT foto_profil FROM login WHERE username = ?');
if (!$akunStatement) {
    petaKampusGagalDatabase('Menyiapkan data akun', $koneksi->error);
}
if (
    !$akunStatement->bind_param('s', $usernameSesi)
    || !$akunStatement->execute()
    || !$akunStatement->store_result()
) {
    petaKampusGagalDatabase('Mengambil data akun', $akunStatement->error);
}
if ($akunStatement->num_rows !== 1) {
    $akunStatement->close();
    http_response_code(403);
    exit('Akun pengguna tidak ditemukan. Silakan masuk kembali.');
}
if (!$akunStatement->bind_result($fotoProfil) || !$akunStatement->fetch()) {
    petaKampusGagalDatabase('Membaca data akun', $akunStatement->error);
}
$akunStatement->close();
$fotoProfil = (string) ($fotoProfil ?? '');
$profilePhotoUrl = preg_match('/\Aprofile_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/', $fotoProfil) === 1
    ? 'uploads/profil/' . rawurlencode($fotoProfil)
    : '';

$activeUserNav = '';
$activeUserTopbar = '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Peta Kampus - Nekoora Find</title>
  <link rel="stylesheet" href="css/beranda-user.css?v=campus-map-20261128-1">
  <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
  <link rel="stylesheet" href="css/peta-kampus.css?v=campus-map-layout-20261128-2">
</head>
<body class="user-home">
  <?php include __DIR__ . '/user_layout_sidebar.php'; ?>

  <main class="user-main campus-map-page">
    <?php include __DIR__ . '/user_layout_topbar.php'; ?>
    <?php include __DIR__ . '/user_campus_map.php'; ?>
  </main>

  <footer class="user-footer">
    <p>&copy; <?= date('Y') ?> Nekoora Find</p>
    <p>Membantu barang hilang menemukan jalan pulang.</p>
  </footer>

  <script>
    const userNavToggle = document.querySelector('.user-nav-toggle');
    const userSidebar = document.getElementById('user-sidebar');
    const userSidebarBackdrop = document.querySelector('[data-sidebar-backdrop]');

    const aturSidebar = (terbuka) => {
      userSidebar.classList.toggle('is-open', terbuka);
      document.body.classList.toggle('sidebar-open', terbuka);
      userNavToggle.setAttribute('aria-expanded', terbuka ? 'true' : 'false');
      userNavToggle.setAttribute('aria-label', terbuka ? 'Tutup navigasi' : 'Buka navigasi');
    };

    userNavToggle.addEventListener('click', () => {
      aturSidebar(userNavToggle.getAttribute('aria-expanded') !== 'true');
    });

    userSidebarBackdrop.addEventListener('click', () => {
      aturSidebar(false);
    });

    userSidebar.querySelectorAll('a').forEach((tautan) => {
      tautan.addEventListener('click', () => aturSidebar(false));
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && userNavToggle.getAttribute('aria-expanded') === 'true') {
        aturSidebar(false);
        userNavToggle.focus();
      }
    });
  </script>
  <script src="js/peta-kampus.js?v=campus-map-layout-20261128-2" defer></script>
</body>
</html>
