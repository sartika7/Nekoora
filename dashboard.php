<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if (!isset($_SESSION['username'], $_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'user'], true)) {
    header('Location: belajar.html');
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    header('Location: beranda.php');
    exit;
}

include 'Koneksi/koneksi.php';
mysqli_report(MYSQLI_REPORT_OFF);

function dashboardEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dashboardDatabaseError(string $operation, string $detail): void
{
    error_log('Dashboard Admin - ' . $operation . ': ' . $detail);
    http_response_code(500);
    exit('Dashboard tidak dapat memuat data saat ini. Silakan coba kembali nanti.');
}

function dashboardQuery(mysqli $connection, string $sql): mysqli_result
{
    $result = mysqli_query($connection, $sql);
    if (!$result instanceof mysqli_result) {
        dashboardDatabaseError('Menjalankan query', mysqli_error($connection));
    }
    return $result;
}

function dashboardCount(mysqli $connection, string $sql): int
{
    $result = dashboardQuery($connection, $sql);
    $row = mysqli_fetch_row($result);
    mysqli_free_result($result);
    return (int) ($row[0] ?? 0);
}

function dashboardFormatPercent(float $percentage): string
{
    return number_format($percentage, 1, ',', '.') . '%';
}

function dashboardBuildDonut(array $rows): array
{
    $palette = [
        '#315B89', '#6E9BD8', '#D996B1', '#83B2C4', '#9279B5', '#D3A54F',
        '#6FA58E', '#CE7A88', '#6789B8', '#A48670', '#4E9D9A', '#B66E9E',
    ];
    usort($rows, static function (array $first, array $second): int {
        $countOrder = $second['jml'] <=> $first['jml'];
        return $countOrder !== 0
            ? $countOrder
            : strcasecmp($first['nama'], $second['nama']);
    });

    $total = array_sum(array_column($rows, 'jml'));
    if ($total <= 0) {
        return [
            'gradient' => '#E5EAF2 0% 100%',
            'items' => [],
            'largest' => null,
        ];
    }

    $items = [];
    $gradientStops = [];
    $start = 0.0;
    $lastIndex = count($rows) - 1;
    foreach ($rows as $index => $row) {
        $percentage = ((int) $row['jml'] / $total) * 100;
        $end = $index === $lastIndex ? 100.0 : $start + $percentage;
        if ($index < count($palette)) {
            $color = $palette[$index];
        } else {
            $hue = fmod(208 + ($index - count($palette) + 1) * 137.508, 360);
            $color = 'hsl(' . number_format($hue, 1, '.', '') . ' 52% 43%)';
        }

        $gradientStops[] = $color . ' ' . number_format($start, 4, '.', '') . '% '
            . number_format($end, 4, '.', '') . '%';
        $items[] = [
            'nama' => $row['nama'],
            'jml' => (int) $row['jml'],
            'persentase' => $percentage,
            'warna' => $color,
        ];
        $start = $end;
    }

    return [
        'gradient' => implode(', ', $gradientStops),
        'items' => $items,
        'largest' => $items[0],
    ];
}

if (!isset($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin'])) {
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}
$csrfAdmin = $_SESSION['csrf_admin'];
$flashAdmin = $_SESSION['dashboard_flash'] ?? null;
unset($_SESSION['dashboard_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (
        $action !== 'verify_report'
        || !is_string($csrfToken)
        || !hash_equals($csrfAdmin, $csrfToken)
    ) {
        http_response_code(400);
        $flashAdmin = [
            'type' => 'error',
            'message' => 'Permintaan verifikasi tidak valid. Muat ulang dashboard lalu coba kembali.',
        ];
    } else {
        $rawId = $_POST['report_id'] ?? '';
        $reportId = is_string($rawId)
            ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $decision = $_POST['decision'] ?? '';
        $newStatus = match ($decision) {
            'approve' => 'Aktif',
            'reject' => 'Ditolak',
            default => '',
        };

        if ($reportId === false || $newStatus === '') {
            http_response_code(400);
            $flashAdmin = [
                'type' => 'error',
                'message' => 'ID atau tindakan verifikasi tidak valid.',
            ];
        } else {
            $verificationStatement = mysqli_prepare(
                $koneksi,
                "UPDATE laporan_barang SET status = ? WHERE id = ? AND status = 'Menunggu'"
            );
            if (!$verificationStatement) {
                dashboardDatabaseError('Menyiapkan verifikasi laporan', mysqli_error($koneksi));
            }
            if (
                !mysqli_stmt_bind_param($verificationStatement, 'si', $newStatus, $reportId)
                || !mysqli_stmt_execute($verificationStatement)
            ) {
                $detailError = mysqli_stmt_error($verificationStatement);
                mysqli_stmt_close($verificationStatement);
                dashboardDatabaseError('Memproses verifikasi laporan', $detailError);
            }

            $updatedRows = mysqli_stmt_affected_rows($verificationStatement);
            mysqli_stmt_close($verificationStatement);
            if ($updatedRows === 1) {
                $_SESSION['dashboard_flash'] = [
                    'type' => 'success',
                    'message' => 'Laporan berhasil diperbarui menjadi ' . $newStatus . '.',
                ];
            } else {
                $_SESSION['dashboard_flash'] = [
                    'type' => 'error',
                    'message' => 'Laporan tidak ditemukan atau sudah tidak berstatus Menunggu.',
                ];
            }
            header('Location: dashboard.php#verifikasi');
            exit;
        }
    }
}

$totalUser = dashboardCount($koneksi, "SELECT COUNT(*) FROM login WHERE role = 'user'");
$totalLaporanAktif = dashboardCount($koneksi, "SELECT COUNT(*) FROM laporan_barang WHERE status = 'Aktif'");
$totalLaporanBarang = dashboardCount(
    $koneksi,
    "SELECT COUNT(*) FROM laporan_barang
     WHERE status IN ('Menunggu', 'Aktif', 'Diproses', 'Selesai')"
);
$laporanMenunggu = dashboardCount($koneksi, "SELECT COUNT(*) FROM laporan_barang WHERE status = 'Menunggu'");

$placeResult = dashboardQuery(
    $koneksi,
    "SELECT provinsi AS nama, COUNT(*) AS jml
     FROM login
     WHERE role = 'user' AND provinsi IS NOT NULL AND TRIM(provinsi) <> ''
     GROUP BY provinsi"
);
$placeRows = [];
while ($row = mysqli_fetch_assoc($placeResult)) {
    $placeRows[] = ['nama' => (string) $row['nama'], 'jml' => (int) $row['jml']];
}
mysqli_free_result($placeResult);

$categoryResult = dashboardQuery(
    $koneksi,
    "SELECT kategori AS nama, COUNT(*) AS jml
     FROM laporan_barang
     WHERE status IN ('Menunggu', 'Aktif', 'Diproses', 'Selesai')
       AND kategori IS NOT NULL AND TRIM(kategori) <> ''
     GROUP BY kategori"
);
$categoryRows = [];
while ($row = mysqli_fetch_assoc($categoryResult)) {
    $categoryRows[] = ['nama' => (string) $row['nama'], 'jml' => (int) $row['jml']];
}
mysqli_free_result($categoryResult);

$donuts = [
    'Dominasi Tempat' => dashboardBuildDonut($placeRows),
    'Dominasi Kategori' => dashboardBuildDonut($categoryRows),
];

$adminUsername = (string) $_SESSION['username'];
$adminAccountStatement = $koneksi->prepare(
    "SELECT id, foto_profil FROM login WHERE username = ? AND role = 'admin'"
);
if (!$adminAccountStatement) {
    dashboardDatabaseError('Menyiapkan profil administrator', $koneksi->error);
}
if (
    !$adminAccountStatement->bind_param('s', $adminUsername)
    || !$adminAccountStatement->execute()
    || !$adminAccountStatement->store_result()
) {
    dashboardDatabaseError('Mengambil profil administrator', $adminAccountStatement->error);
}
if ($adminAccountStatement->num_rows !== 1) {
    $adminAccountStatement->close();
    http_response_code(403);
    exit('Akun administrator tidak ditemukan. Silakan masuk kembali.');
}
if (
    !$adminAccountStatement->bind_result($adminUserId, $adminProfilePhoto)
    || !$adminAccountStatement->fetch()
) {
    dashboardDatabaseError('Membaca profil administrator', $adminAccountStatement->error);
}
$adminAccountStatement->close();
$adminUserId = (int) $adminUserId;
$adminProfilePhoto = (string) ($adminProfilePhoto ?? '');
$adminProfilePhotoUrl = '';
if (preg_match(
    '/\Aprofile_([0-9]+)_[a-f0-9]{32}\.(jpg|png|webp)\z/',
    $adminProfilePhoto,
    $adminPhotoMatches
) === 1 && (int) $adminPhotoMatches[1] === $adminUserId) {
    $adminPhotoPath = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR
        . 'profil' . DIRECTORY_SEPARATOR . $adminProfilePhoto;
    if (is_file($adminPhotoPath)) {
        $adminProfilePhotoUrl = 'uploads/profil/' . rawurlencode($adminProfilePhoto);
    }
}
$adminAvatarInitial = preg_match('/\A./us', $adminUsername, $adminInitialMatch) === 1
    ? $adminInitialMatch[0]
    : 'A';

$pendingResult = dashboardQuery(
    $koneksi,
    "SELECT lb.id, lb.user_id, lb.jenis_laporan, lb.nama_barang, lb.kategori, lb.deskripsi,
            lb.tanggal_kejadian, lb.lokasi_umum, lb.foto, lb.created_at, lk.nama_lokasi
     FROM laporan_barang AS lb
     LEFT JOIN lokasi_kampus AS lk ON lk.id = lb.lokasi_kampus_id
     WHERE lb.status = 'Menunggu'
     ORDER BY lb.created_at ASC, lb.id ASC"
);
$pendingReports = [];
while ($row = mysqli_fetch_assoc($pendingResult)) {
    $pendingReports[] = $row;
}
mysqli_free_result($pendingResult);

$accountsResult = dashboardQuery($koneksi, "SELECT * FROM login WHERE role = 'user' ORDER BY username");
$accounts = [];
while ($row = mysqli_fetch_assoc($accountsResult)) {
    $accounts[] = $row;
}
mysqli_free_result($accountsResult);

$provincesResult = dashboardQuery(
    $koneksi,
    "SELECT DISTINCT provinsi FROM login
     WHERE role = 'user' AND provinsi IS NOT NULL AND TRIM(provinsi) <> ''
     ORDER BY provinsi"
);
$provinces = [];
while ($row = mysqli_fetch_assoc($provincesResult)) {
    $provinces[] = $row['provinsi'];
}
mysqli_free_result($provincesResult);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Dashboard Admin - Nekoora Find</title>
  <link rel="stylesheet" href="css/design-tokens.css">
  <link rel="stylesheet" href="belajar.css">
  <link rel="stylesheet" href="css/dashboard.css?v=responsive-dashboard-20261204-1">
</head>
<body class="dashboard-admin">
  <button class="admin-sidebar-overlay" type="button" aria-label="Tutup menu navigasi"></button>
  <aside class="admin-sidebar" id="admin-sidebar" aria-label="Navigasi dashboard">
    <a class="admin-brand" href="index.php" aria-label="Nekoora Find">
      <img src="logoNekoora.png" alt="" class="admin-brand-logo">
      <span>Nekoora <strong>Find</strong></span>
    </a>

    <p class="admin-nav-label">MENU UTAMA</p>
    <nav class="admin-side-nav">
      <a class="admin-side-link" href="#ringkasan" aria-current="page">
        <span class="admin-nav-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" focusable="false"><path d="m3 10 9-7 9 7"></path><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6a2 2 0 0 1 4 0v6h4a1 1 0 0 0 1-1V9.5"></path></svg>
        </span>
        <span>Ringkasan</span>
      </a>
      <a class="admin-side-link" href="#verifikasi">
        <span class="admin-nav-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" focusable="false"><rect x="8" y="2" width="8" height="4" rx="1"></rect><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><path d="m9 14 2 2 4-4"></path></svg>
        </span>
        <span>Verifikasi Laporan</span>
        <?php if ($laporanMenunggu > 0): ?>
          <span class="admin-nav-count"><?= $laporanMenunggu ?></span>
        <?php endif; ?>
      </a>
      <a class="admin-side-link" href="#statistik">
        <span class="admin-nav-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" focusable="false"><path d="M4 18v3"></path><path d="M8 14v7"></path><path d="M12 16v5"></path><path d="M16 14v7"></path><path d="M20 10v11"></path><path d="m22 3-8.646 8.646a.5.5 0 0 1-.708 0L9.354 8.354a.5.5 0 0 0-.708 0L2 15"></path></svg>
        </span>
        <span>Statistik</span>
      </a>
      <a class="admin-side-link" href="#akun">
        <span class="admin-nav-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" focusable="false"><circle cx="10" cy="8" r="5"></circle><path d="M2 21a8 8 0 0 1 16 0"></path><path d="M16 3.13a5 5 0 0 1 0 9.75"></path><path d="M22 21a8 8 0 0 0-6-7.75"></path></svg>
        </span>
        <span>Data Akun</span>
      </a>
    </nav>

    <div class="admin-sidebar-bottom">
      <a class="admin-account-chip" href="profil_admin.php" aria-label="Pengaturan profil administrator <?= dashboardEscape($adminUsername) ?>">
        <?php if ($adminProfilePhotoUrl !== ''): ?>
          <img class="admin-account-avatar admin-account-avatar-photo" src="<?= dashboardEscape($adminProfilePhotoUrl) ?>" alt="">
        <?php else: ?>
          <span class="admin-account-avatar" aria-hidden="true"><?= dashboardEscape($adminAvatarInitial) ?></span>
        <?php endif; ?>
        <span class="admin-account-name">
          <strong><?= dashboardEscape($adminUsername) ?></strong>
          <small>Administrator</small>
        </span>
      </a>
      <a class="admin-logout" href="logout.php">Keluar</a>
    </div>
  </aside>

  <div class="admin-main">
    <header class="admin-topbar">
      <button class="admin-nav-toggle" type="button" aria-expanded="false" aria-controls="admin-sidebar" aria-label="Buka menu navigasi">
        <span></span><span></span><span></span>
      </button>
      <div class="admin-topbar-title">
        <p>NEKOORA FIND / ADMIN</p>
        <h1>Dashboard</h1>
      </div>
      <a class="admin-topbar-link" href="index.php">Lihat Website <span aria-hidden="true">↗</span></a>
    </header>

    <main class="admin-content">
      <?php if (is_array($flashAdmin)): ?>
        <div class="admin-flash <?= ($flashAdmin['type'] ?? '') === 'success' ? 'is-success' : 'is-error' ?>" role="<?= ($flashAdmin['type'] ?? '') === 'success' ? 'status' : 'alert' ?>">
          <?= dashboardEscape($flashAdmin['message'] ?? '') ?>
        </div>
      <?php endif; ?>

      <section class="admin-welcome-banner" aria-labelledby="admin-welcome-title">
        <div class="admin-welcome-copy">
          <p class="admin-eyebrow">RUANG ADMIN NEKOORA FIND</p>
          <h2 id="admin-welcome-title">Halo, <?= dashboardEscape($_SESSION['username']) ?>!</h2>
          <p>Terima kasih sudah membantu menjaga perjalanan setiap laporan tetap tertata.</p>
        </div>
        <div class="admin-welcome-art" aria-hidden="true">
          <svg class="admin-butterfly" viewBox="0 0 64 64">
            <path class="butterfly-left-wing" d="M30 29C24 13 12 7 7 12c-6 7 2 18 18 19ZM29 34C17 32 9 38 12 45c3 7 12 7 19-4Z"></path>
            <path class="butterfly-right-wing" d="M34 29c6-16 18-22 23-17 6 7-2 18-18 19Zm1 5c12-2 20 4 17 11-3 7-12 7-19-4Z"></path>
            <path class="butterfly-body" d="M32 26v21m0-21c-3-5-6-7-9-8m9 8c3-5 6-7 9-8"></path>
          </svg>
          <svg class="admin-paw" viewBox="0 0 32 32">
            <ellipse cx="16" cy="21" rx="8" ry="6"></ellipse>
            <ellipse cx="7.5" cy="13" rx="3" ry="4"></ellipse>
            <ellipse cx="14" cy="9" rx="3" ry="4"></ellipse>
            <ellipse cx="21" cy="9" rx="3" ry="4"></ellipse>
            <ellipse cx="26" cy="14" rx="3" ry="4"></ellipse>
          </svg>
          <span class="admin-welcome-sparkle">✦</span>
        </div>
      </section>

      <section class="admin-section" id="ringkasan" aria-labelledby="summary-title">
        <div class="admin-section-heading">
          <div>
            <p class="admin-eyebrow">OVERVIEW</p>
            <h2 id="summary-title">Ringkasan sistem</h2>
          </div>
          <p>Ringkasan aktivitas Nekoora Find</p>
        </div>
        <div class="admin-stats-grid">
          <article class="admin-stat-card stat-users">
            <span class="admin-stat-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.5"></circle><path d="M5 20c.7-3.5 3-5.3 7-5.3s6.3 1.8 7 5.3"></path></svg>
            </span>
            <p>Total Pengguna</p>
            <strong><?= $totalUser ?></strong>
            <small>Akun user terdaftar</small>
          </article>
          <article class="admin-stat-card stat-active">
            <span class="admin-stat-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"></circle><path d="m8.5 12 2.3 2.3 4.8-5"></path></svg>
            </span>
            <p>Total Laporan Aktif</p>
            <strong><?= $totalLaporanAktif ?></strong>
            <small>Laporan yang telah disetujui</small>
          </article>
          <article class="admin-stat-card stat-items">
            <span class="admin-stat-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24"><path d="m12 3 8 4.2v9.6L12 21l-8-4.2V7.2L12 3Z"></path><path d="m4 7.2 8 4.3 8-4.3M12 11.5V21"></path></svg>
            </span>
            <p>Total Laporan Barang</p>
            <strong><?= $totalLaporanBarang ?></strong>
            <small>Kehilangan dan temuan</small>
          </article>
          <article class="admin-stat-card stat-pending">
            <span class="admin-stat-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"></circle><path d="M12 7.5v5l3.2 1.8"></path></svg>
            </span>
            <p>Menunggu Verifikasi</p>
            <strong><?= $laporanMenunggu ?></strong>
            <small>Perlu ditinjau admin</small>
          </article>
        </div>
      </section>

      <section class="admin-section verification-section" id="verifikasi" aria-labelledby="verification-title">
        <div class="admin-section-heading">
          <div>
            <p class="admin-eyebrow">TINDAKAN ADMIN</p>
            <h2 id="verification-title">Verifikasi Laporan Barang</h2>
          </div>
          <span class="admin-section-count"><?= count($pendingReports) ?> menunggu</span>
        </div>

        <?php if ($pendingReports === []): ?>
          <div class="admin-empty-state">
            <span class="admin-empty-art" aria-hidden="true">
              <svg class="admin-empty-butterfly" viewBox="0 0 64 64">
                <path class="butterfly-left-wing" d="M30 29C24 13 12 7 7 12c-6 7 2 18 18 19ZM29 34C17 32 9 38 12 45c3 7 12 7 19-4Z"></path>
                <path class="butterfly-right-wing" d="M34 29c6-16 18-22 23-17 6 7-2 18-18 19Zm1 5c12-2 20 4 17 11-3 7-12 7-19-4Z"></path>
                <path class="butterfly-body" d="M32 26v21m0-21c-3-5-6-7-9-8m9 8c3-5 6-7 9-8"></path>
              </svg>
              <svg class="admin-empty-paw" viewBox="0 0 32 32">
                <ellipse cx="16" cy="21" rx="8" ry="6"></ellipse>
                <ellipse cx="7.5" cy="13" rx="3" ry="4"></ellipse>
                <ellipse cx="14" cy="9" rx="3" ry="4"></ellipse>
                <ellipse cx="21" cy="9" rx="3" ry="4"></ellipse>
                <ellipse cx="26" cy="14" rx="3" ry="4"></ellipse>
              </svg>
            </span>
            <h3>Yeay, antrean sudah kosong!</h3>
            <p>Laporan baru berstatus Menunggu akan muncul di bagian ini.</p>
          </div>
        <?php else: ?>
          <div class="verification-list">
            <?php foreach ($pendingReports as $pending): ?>
              <?php
                $jenisClass = $pending['jenis_laporan'] === 'Kehilangan' ? 'is-lost' : 'is-found';
                $fotoUrl = '';
                $namaFoto = is_string($pending['foto'] ?? null) ? $pending['foto'] : '';
                if (preg_match('/\Auploads\/barang\/barang_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/', $namaFoto) === 1) {
                    $jalurFoto = __DIR__ . DIRECTORY_SEPARATOR
                        . str_replace('/', DIRECTORY_SEPARATOR, $namaFoto);
                    if (is_file($jalurFoto)) {
                        $fotoUrl = $namaFoto;
                    }
                }
              ?>
              <article class="verification-card">
                <div class="verification-summary">
                  <?php if ($fotoUrl !== ''): ?>
                    <img class="verification-thumb" src="<?= dashboardEscape($fotoUrl) ?>" alt="Foto <?= dashboardEscape($pending['nama_barang']) ?>">
                  <?php else: ?>
                    <span class="verification-thumb verification-thumb-empty" aria-hidden="true">
                      <svg viewBox="0 0 48 48">
                        <path d="m6 16 18-9 18 9v22l-18 9L6 38V16Z"></path>
                        <path d="m6 16 18 9 18-9M24 25v22"></path>
                      </svg>
                    </span>
                  <?php endif; ?>
                  <div class="verification-item-copy">
                    <div class="verification-title-row">
                      <h3><?= dashboardEscape($pending['nama_barang']) ?></h3>
                      <span class="verification-type <?= $jenisClass ?>"><?= dashboardEscape($pending['jenis_laporan']) ?></span>
                    </div>
                    <p><?= dashboardEscape($pending['kategori']) ?> <span aria-hidden="true">·</span> <?= dashboardEscape($pending['tanggal_kejadian']) ?></p>
                    <small>ID laporan #<?= (int) $pending['id'] ?></small>
                  </div>
                  <span class="verification-pending-badge">Menunggu</span>
                </div>

                <details class="verification-details">
                  <summary>Lihat detail laporan</summary>
                  <div class="verification-detail-grid">
                    <div class="verification-description">
                      <span>Deskripsi</span>
                      <p><?= dashboardEscape($pending['deskripsi']) ?></p>
                    </div>
                    <div>
                      <span>Lokasi kampus</span>
                      <p><?= dashboardEscape($pending['nama_lokasi'] ?? 'Lokasi kampus tidak tersedia') ?></p>
                    </div>
                    <div>
                      <span>Detail lokasi</span>
                      <p><?= dashboardEscape(ucwords((string) ($pending['lokasi_umum'] ?? ''))) ?></p>
                    </div>
                    <div>
                      <span>Tanggal laporan</span>
                      <p><?= dashboardEscape($pending['created_at']) ?></p>
                    </div>
                    <div>
                      <span>ID pengguna pelapor</span>
                      <p><?= (int) $pending['user_id'] ?></p>
                    </div>
                  </div>
                </details>

                <div class="verification-actions">
                  <form method="post" action="dashboard.php#verifikasi">
                    <input type="hidden" name="action" value="verify_report">
                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($csrfAdmin) ?>">
                    <input type="hidden" name="report_id" value="<?= (int) $pending['id'] ?>">
                    <input type="hidden" name="decision" value="approve">
                    <button class="verification-approve" type="submit">Setujui</button>
                  </form>
                  <form method="post" action="dashboard.php#verifikasi" onsubmit="return confirm('Tolak laporan ini?')">
                    <input type="hidden" name="action" value="verify_report">
                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($csrfAdmin) ?>">
                    <input type="hidden" name="report_id" value="<?= (int) $pending['id'] ?>">
                    <input type="hidden" name="decision" value="reject">
                    <button class="verification-reject" type="submit">Tolak</button>
                  </form>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <section class="admin-section" id="statistik" aria-labelledby="statistics-title">
        <div class="admin-section-heading">
          <div>
            <p class="admin-eyebrow">DATA TERKINI</p>
            <h2 id="statistics-title">Distribusi Laporan dan Pengguna</h2>
          </div>
          <p>Tepat dua visualisasi distribusi data</p>
        </div>
        <div class="admin-donut-grid">
          <?php foreach ($donuts as $title => $donut): ?>
            <?php
              $largest = $donut['largest'];
              $centerValue = $largest === null ? '0,0%' : dashboardFormatPercent($largest['persentase']);
              $centerLabel = $largest === null ? 'Belum ada data' : $largest['nama'];
            ?>
            <article class="admin-chart-card">
              <h3><?= dashboardEscape($title) ?></h3>
              <div class="admin-donut" style="background: conic-gradient(<?= dashboardEscape($donut['gradient']) ?>)">
                <div class="admin-donut-center">
                  <strong><?= dashboardEscape($centerValue) ?></strong>
                  <span><?= dashboardEscape($centerLabel) ?></span>
                </div>
              </div>
              <?php if ($donut['items'] === []): ?>
                <p class="admin-chart-empty">Belum ada data untuk ditampilkan.</p>
              <?php else: ?>
                <ul class="admin-chart-legend">
                  <?php foreach ($donut['items'] as $item): ?>
                    <li>
                      <span class="admin-legend-color" style="--legend-color: <?= dashboardEscape($item['warna']) ?>"></span>
                      <span class="admin-legend-name"><?= dashboardEscape($item['nama']) ?></span>
                      <strong><?= dashboardEscape(dashboardFormatPercent($item['persentase'])) ?></strong>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="admin-section" id="akun" aria-labelledby="accounts-title">
        <article class="admin-panel">
          <div class="admin-section-heading">
            <div>
              <p class="admin-eyebrow">MANAJEMEN PENGGUNA</p>
              <h2 id="accounts-title">Data Akun Terdaftar</h2>
            </div>
            <span class="admin-section-count"><?= count($accounts) ?> akun</span>
          </div>

          <div class="filter admin-account-filter">
            <input type="search" id="cari" placeholder="Cari username" aria-label="Cari username">
            <select id="provinsi" aria-label="Filter provinsi">
              <option value="">Semua Provinsi</option>
              <?php foreach ($provinces as $province): ?>
                <option value="<?= dashboardEscape($province) ?>"><?= dashboardEscape($province) ?></option>
              <?php endforeach; ?>
            </select>
            <select id="status" aria-label="Filter status">
              <option value="">Semua Status</option>
              <option value="aktif">Aktif</option>
              <option value="nonaktif">Nonaktif</option>
            </select>
            <button type="button" class="btn-reset" id="reset-filter">Reset</button>
          </div>

          <div class="table-wrap">
            <table id="tabel-akun">
              <thead>
                <tr>
                  <th>USERNAME</th><th>PROVINSI</th><th>KABUPATEN/KOTA</th>
                  <th>KECAMATAN</th><th>DESA</th><th>STATUS</th><th>AKSI</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($accounts as $account): ?>
                  <tr class="data">
                    <td><strong><?= dashboardEscape($account['username']) ?></strong></td>
                    <td><?= dashboardEscape($account['provinsi']) ?></td>
                    <td><?= dashboardEscape($account['kabupaten']) ?></td>
                    <td><?= dashboardEscape($account['kecamatan']) ?></td>
                    <td><?= dashboardEscape($account['desa']) ?></td>
                    <td>
                      <span class="account-status <?= strtolower((string) $account['status']) === 'aktif'
                          ? 'account-status--active'
                          : 'account-status--inactive' ?>"><?= dashboardEscape($account['status']) ?></span>
                    </td>
                    <td>
                      <form class="account-delete-form" method="post" action="hapus.php" onsubmit="return confirm('Yakin ingin menghapus akun ini?')">
                        <input type="hidden" name="csrf_token" value="<?= dashboardEscape($csrfAdmin) ?>">
                        <input type="hidden" name="username" value="<?= dashboardEscape($account['username']) ?>">
                        <button class="btn-hapus" type="submit">Hapus</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p class="admin-inline-empty" id="no-account-match" hidden>Tidak ada akun yang cocok dengan filter.</p>
        </article>
      </section>
    </main>
  </div>

  <script>
    const sidebar = document.getElementById('admin-sidebar');
    const navToggle = document.querySelector('.admin-nav-toggle');
    const navOverlay = document.querySelector('.admin-sidebar-overlay');

    function setSidebarOpen(open) {
      sidebar.classList.toggle('is-open', open);
      navOverlay.classList.toggle('is-visible', open);
      navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      navToggle.setAttribute('aria-label', open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
    }

    navToggle.addEventListener('click', () => {
      setSidebarOpen(!sidebar.classList.contains('is-open'));
    });
    navOverlay.addEventListener('click', () => setSidebarOpen(false));
    sidebar.querySelectorAll('a[href^="#"]').forEach((link) => {
      link.addEventListener('click', () => setSidebarOpen(false));
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') setSidebarOpen(false);
    });

    function saringAkun() {
      const cari = document.getElementById('cari').value.trim().toLowerCase();
      const provinsi = document.getElementById('provinsi').value;
      const status = document.getElementById('status').value;
      let jumlahCocok = 0;

      document.querySelectorAll('#tabel-akun tbody tr.data').forEach((row) => {
        const username = row.cells[0].textContent.trim().toLowerCase();
        const provinsiAkun = row.cells[1].textContent.trim();
        const statusAkun = row.cells[5].textContent.trim().toLowerCase();
        const cocok = username.includes(cari)
          && (provinsi === '' || provinsiAkun === provinsi)
          && (status === '' || statusAkun === status);
        row.hidden = !cocok;
        if (cocok) jumlahCocok++;
      });

      document.getElementById('no-account-match').hidden = jumlahCocok !== 0;
    }

    document.getElementById('cari').addEventListener('input', saringAkun);
    document.getElementById('provinsi').addEventListener('change', saringAkun);
    document.getElementById('status').addEventListener('change', saringAkun);
    document.getElementById('reset-filter').addEventListener('click', () => {
      document.getElementById('cari').value = '';
      document.getElementById('provinsi').value = '';
      document.getElementById('status').value = '';
      saringAkun();
    });
  </script>
</body>
</html>
