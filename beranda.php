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

function berandaGagalDatabase(string $operasi, string $detail): void
{
    error_log('Beranda User - ' . $operasi . ': ' . $detail);
    http_response_code(500);
    exit('Data Beranda User tidak dapat dimuat saat ini. Silakan coba kembali nanti.');
}

function berandaJsonResponse(int $status, array $data): void
{
    $json = json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG
            | JSON_HEX_APOS
            | JSON_HEX_AMP
            | JSON_HEX_QUOT
            | JSON_INVALID_UTF8_SUBSTITUTE
    );
    if ($json === false) {
        error_log('Beranda User - Mengodekan respons peta: ' . json_last_error_msg());
        $status = 500;
        $json = '{"error":"Data laporan tidak dapat diproses saat ini."}';
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo $json;
    exit;
}

function escapeBeranda($nilai): string
{
    return htmlspecialchars((string) ($nilai ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$usernameSesi = (string) $_SESSION['username'];
$akunStatement = $koneksi->prepare('SELECT id, foto_profil FROM login WHERE username = ?');
if (!$akunStatement) {
    berandaGagalDatabase('Menyiapkan pencarian akun', $koneksi->error);
}
if (
    !$akunStatement->bind_param('s', $usernameSesi)
    || !$akunStatement->execute()
    || !$akunStatement->store_result()
) {
    berandaGagalDatabase('Mencari akun pengguna', $akunStatement->error);
}

if ($akunStatement->num_rows !== 1) {
    $akunStatement->close();
    http_response_code(403);
    exit('Akun pengguna tidak ditemukan. Silakan masuk kembali.');
}

if (!$akunStatement->bind_result($userId, $fotoProfil) || !$akunStatement->fetch()) {
    berandaGagalDatabase('Membaca ID akun pengguna', $akunStatement->error);
}
$userId = (int) $userId;
$fotoProfil = (string) ($fotoProfil ?? '');
$akunStatement->close();
$profilePhotoUrl = preg_match('/\Aprofile_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/', $fotoProfil) === 1
    ? 'uploads/profil/' . rawurlencode($fotoProfil)
    : '';

$ajaxRequest = $_GET['ajax'] ?? null;
if ($ajaxRequest !== null) {
    if (!is_string($ajaxRequest) || $ajaxRequest !== 'laporan_lokasi') {
        berandaJsonResponse(400, ['error' => 'Permintaan peta tidak valid.']);
    }

    $rawLocationId = $_GET['lokasi_id'] ?? null;
    if (
        !is_string($rawLocationId)
        || preg_match('/\A[1-9][0-9]*\z/', $rawLocationId) !== 1
        || ($locationId = filter_var(
            $rawLocationId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 2147483647]]
        )) === false
    ) {
        berandaJsonResponse(400, ['error' => 'Lokasi kampus tidak valid.']);
    }

    $locationStatement = $koneksi->prepare(
        "SELECT nama_lokasi
         FROM lokasi_kampus
         WHERE id = ? AND status = 'Aktif'"
    );
    if (!$locationStatement) {
        error_log('Beranda User - Menyiapkan lokasi peta: ' . $koneksi->error);
        berandaJsonResponse(500, ['error' => 'Lokasi kampus belum dapat dimuat.']);
    }
    if (
        !$locationStatement->bind_param('i', $locationId)
        || !$locationStatement->execute()
        || !$locationStatement->store_result()
    ) {
        $detailError = $locationStatement->error;
        $locationStatement->close();
        error_log('Beranda User - Memeriksa lokasi peta: ' . $detailError);
        berandaJsonResponse(500, ['error' => 'Lokasi kampus belum dapat dimuat.']);
    }
    if ($locationStatement->num_rows !== 1) {
        $locationStatement->close();
        berandaJsonResponse(404, ['error' => 'Lokasi kampus tidak aktif atau tidak ditemukan.']);
    }
    if (!$locationStatement->bind_result($activeLocationName) || !$locationStatement->fetch()) {
        $detailError = $locationStatement->error;
        $locationStatement->close();
        error_log('Beranda User - Membaca lokasi peta: ' . $detailError);
        berandaJsonResponse(500, ['error' => 'Lokasi kampus belum dapat dimuat.']);
    }
    $locationStatement->close();

    $mapReportsStatement = $koneksi->prepare(
        "SELECT lb.id, lb.jenis_laporan, lb.nama_barang, lb.kategori,
                lb.tanggal_kejadian, lb.lokasi_umum, lb.foto
         FROM laporan_barang AS lb
         INNER JOIN lokasi_kampus AS lk
             ON lk.id = lb.lokasi_kampus_id AND lk.status = 'Aktif'
         WHERE lb.lokasi_kampus_id = ? AND lb.status = 'Aktif'
         ORDER BY lb.created_at DESC, lb.id DESC"
    );
    if (!$mapReportsStatement) {
        error_log('Beranda User - Menyiapkan laporan peta: ' . $koneksi->error);
        berandaJsonResponse(500, ['error' => 'Laporan area belum dapat dimuat.']);
    }
    if (
        !$mapReportsStatement->bind_param('i', $locationId)
        || !$mapReportsStatement->execute()
        || !$mapReportsStatement->bind_result(
            $mapReportId,
            $mapReportType,
            $mapItemName,
            $mapCategory,
            $mapEventDate,
            $mapLocationDetail,
            $mapPhotoPath
        )
    ) {
        $detailError = $mapReportsStatement->error;
        $mapReportsStatement->close();
        error_log('Beranda User - Mengambil laporan peta: ' . $detailError);
        berandaJsonResponse(500, ['error' => 'Laporan area belum dapat dimuat.']);
    }

    $mapReports = [];
    while (($mapFetchResult = $mapReportsStatement->fetch()) === true) {
        $reportId = (int) $mapReportId;
        $mapReports[] = [
            'id' => $reportId,
            'jenis_laporan' => (string) $mapReportType,
            'nama_barang' => (string) $mapItemName,
            'kategori' => (string) $mapCategory,
            'tanggal_kejadian' => (string) $mapEventDate,
            'lokasi_kampus' => (string) $activeLocationName,
            'detail_lokasi' => (string) ($mapLocationDetail ?? ''),
            'foto_tersedia' => trim((string) ($mapPhotoPath ?? '')) !== '',
        ];
    }
    if ($mapFetchResult === false) {
        $detailError = $mapReportsStatement->error;
        $mapReportsStatement->close();
        error_log('Beranda User - Membaca hasil laporan peta: ' . $detailError);
        berandaJsonResponse(500, ['error' => 'Laporan area belum dapat dimuat.']);
    }
    $mapReportsStatement->close();

    berandaJsonResponse(200, [
        'lokasi' => (string) $activeLocationName,
        'laporan' => $mapReports,
    ]);
}

$activeUserNav = 'beranda';
$activeUserTopbar = '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Beranda User - Nekoora Find</title>
  <link rel="stylesheet" href="css/beranda-user.css?v=brand-identity-20261128-1">
  <link rel="stylesheet" href="css/buat-laporan.css">
  <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
  <link rel="stylesheet" href="css/peta-kampus.css?v=campus-map-layout-20261128-2">
</head>
<body class="user-home">
  <?php include __DIR__ . '/user_layout_sidebar.php'; ?>

  <main class="user-main" id="beranda">
    <?php include __DIR__ . '/user_layout_topbar.php'; ?>

    <section class="user-welcome" aria-labelledby="welcome-title">
      <div class="user-welcome-copy">
        <p class="user-eyebrow">BERANDA PENGGUNA</p>
        <h1 id="welcome-title">Halo, <?= escapeBeranda($usernameSesi) ?>!</h1>
        <p>Yuk, bantu barang menemukan jalan pulang. Perhatian kecilmu berarti besar.</p>
      </div>
      <div class="welcome-mark" aria-hidden="true">
        <svg class="welcome-butterfly" viewBox="0 0 64 64">
          <path class="butterfly-left-wing" d="M30 29C24 13 12 7 7 12c-6 7 2 18 18 19ZM29 34C17 32 9 38 12 45c3 7 12 7 19-4Z"></path>
          <path class="butterfly-right-wing" d="M34 29c6-16 18-22 23-17 6 7-2 18-18 19Zm1 5c12-2 20 4 17 11-3 7-12 7-19-4Z"></path>
          <path class="butterfly-body" d="M32 26v21m0-21c-3-5-6-7-9-8m9 8c3-5 6-7 9-8"></path>
        </svg>
        <svg class="welcome-paw" viewBox="0 0 32 32">
          <ellipse cx="16" cy="21" rx="8" ry="6"></ellipse>
          <ellipse cx="7.5" cy="13" rx="3" ry="4"></ellipse>
          <ellipse cx="14" cy="9" rx="3" ry="4"></ellipse>
          <ellipse cx="21" cy="9" rx="3" ry="4"></ellipse>
          <ellipse cx="26" cy="14" rx="3" ry="4"></ellipse>
        </svg>
        <span class="welcome-sparkle">✦</span>
      </div>
    </section>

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
      const terbuka = userNavToggle.getAttribute('aria-expanded') === 'true';
      aturSidebar(!terbuka);
    });

    userSidebarBackdrop.addEventListener('click', () => {
      aturSidebar(false);
    });

    userSidebar.querySelectorAll('a').forEach((tautan) => {
      tautan.addEventListener('click', () => {
        aturSidebar(false);
      });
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