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
include __DIR__ . '/interaksi_helpers.php';
$returnTo = interaksiNavigationContext('laporan.php');

function detailGagalDatabase(string $operasi, string $detail): void
{
    error_log('Detail Laporan - ' . $operasi . ': ' . $detail);
    http_response_code(500);
    exit('Detail laporan tidak dapat dimuat saat ini. Silakan coba kembali nanti.');
}

function escapeDetail($nilai): string
{
    return htmlspecialchars((string) ($nilai ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$usernameSesi = (string) $_SESSION['username'];
$roleSesi = (string) $_SESSION['role'];
$akunStatement = $koneksi->prepare(
    'SELECT id, foto_profil FROM login WHERE username = ? AND role = ?'
);
if (!$akunStatement) {
    detailGagalDatabase('Menyiapkan pencarian akun', $koneksi->error);
}
if (
    !$akunStatement->bind_param('ss', $usernameSesi, $roleSesi)
    || !$akunStatement->execute()
    || !$akunStatement->store_result()
) {
    detailGagalDatabase('Mencari akun pengguna', $akunStatement->error);
}
if ($akunStatement->num_rows !== 1) {
    $akunStatement->close();
    http_response_code(403);
    exit('Akun pengguna tidak ditemukan. Silakan masuk kembali.');
}
if (!$akunStatement->bind_result($userId, $fotoProfil) || !$akunStatement->fetch()) {
    detailGagalDatabase('Membaca akun pengguna', $akunStatement->error);
}
$akunStatement->close();
$userId = (int) $userId;
$fotoProfil = (string) ($fotoProfil ?? '');
$profilePhotoUrl = preg_match('/\Aprofile_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/', $fotoProfil) === 1
    ? 'uploads/profil/' . rawurlencode($fotoProfil)
    : '';

$pesanHalaman = '';
$laporan = null;
$parameterId = $_GET['id'] ?? '';
$idLaporan = is_string($parameterId) && preg_match('/\A[1-9][0-9]*\z/', $parameterId) === 1
    ? filter_var($parameterId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($idLaporan === false) {
    http_response_code(400);
    $pesanHalaman = 'ID laporan tidak valid.';
} else {
    $detailStatement = $koneksi->prepare(
        'SELECT lb.id, lb.nama_barang, lb.jenis_laporan, lb.kategori, lb.deskripsi,
                lb.tanggal_kejadian, lb.lokasi_umum, lb.foto, lb.created_at, lb.status,
                lk.nama_lokasi
         FROM laporan_barang AS lb
         LEFT JOIN lokasi_kampus AS lk ON lk.id = lb.lokasi_kampus_id
         WHERE lb.id = ? AND lb.user_id = ?
         LIMIT 1'
    );
    if (!$detailStatement) {
        detailGagalDatabase('Menyiapkan pencarian laporan', $koneksi->error);
    }
    if (
        !$detailStatement->bind_param('ii', $idLaporan, $userId)
        || !$detailStatement->execute()
        || !$detailStatement->store_result()
    ) {
        detailGagalDatabase('Mengambil detail laporan', $detailStatement->error);
    }
    if ($detailStatement->num_rows !== 1) {
        $detailStatement->close();
        http_response_code(404);
        $pesanHalaman = 'Laporan tidak ditemukan atau tidak dapat diakses.';
    } elseif (
        !$detailStatement->bind_result(
            $idLaporanData,
            $namaBarang,
            $jenisLaporan,
            $kategori,
            $deskripsi,
            $tanggalKejadian,
            $lokasiUmum,
            $foto,
            $tanggalDibuat,
            $statusLaporan,
            $namaLokasi
        )
        || !$detailStatement->fetch()
    ) {
        detailGagalDatabase('Membaca detail laporan', $detailStatement->error);
    } else {
        $laporan = [
            'id' => (int) $idLaporanData,
            'nama_barang' => $namaBarang,
            'jenis_laporan' => $jenisLaporan,
            'kategori' => $kategori,
            'deskripsi' => $deskripsi,
            'tanggal_kejadian' => $tanggalKejadian,
            'lokasi_umum' => $lokasiUmum,
            'foto' => $foto,
            'created_at' => $tanggalDibuat,
            'status' => $statusLaporan,
            'lokasi_kampus' => $namaLokasi,
        ];
        $detailStatement->close();
    }
}

$fotoLaporanUrl = '';
if ($laporan !== null && is_string($laporan['foto']) && preg_match(
    '/\Auploads\/barang\/barang_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/',
    $laporan['foto']
) === 1) {
    $jalurFoto = __DIR__ . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $laporan['foto']);
    if (is_file($jalurFoto)) {
        $fotoLaporanUrl = $laporan['foto'];
    }
}

$kelasJenis = $laporan !== null && $laporan['jenis_laporan'] === 'Kehilangan'
    ? 'report-type-lost'
    : 'report-type-found';
$kelasStatus = $laporan === null ? '' : match ($laporan['status']) {
    'Diproses' => 'status-progress',
    'Selesai' => 'status-complete',
    'Aktif' => 'status-active',
    'Ditolak' => 'status-rejected',
    default => 'status-pending',
};

$tanggalKejadianTampil = '';
$tanggalDibuatTampil = '';
if ($laporan !== null) {
    $tanggalKejadianParsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $laporan['tanggal_kejadian']);
    $tanggalDibuatParsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $laporan['created_at']);
    $tanggalKejadianTampil = $tanggalKejadianParsed
        ? $tanggalKejadianParsed->format('d/m/Y')
        : (string) $laporan['tanggal_kejadian'];
    $tanggalDibuatTampil = $tanggalDibuatParsed
        ? $tanggalDibuatParsed->format('d/m/Y H:i')
        : (string) $laporan['created_at'];
}
$activeUserNav = 'laporan';
$activeUserTopbar = '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Detail Laporan - Nekoora Find</title>
  <link rel="stylesheet" href="css/beranda-user.css?v=brand-identity-20261128-1">
  <link rel="stylesheet" href="css/detail-laporan.css?v=detail-responsive-20261124-1">
  <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
</head>
<body class="user-home report-detail-page">
  <?php include __DIR__ . '/user_layout_sidebar.php'; ?>

  <main class="user-main report-detail-main">
    <?php include __DIR__ . '/user_layout_topbar.php'; ?>
    <a class="report-detail-back" href="<?= htmlspecialchars($returnTo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">&larr; Kembali ke Laporan Saya</a>

    <?php if ($pesanHalaman !== ''): ?>
      <section class="report-detail-message" role="status">
        <span class="report-detail-message-icon" aria-hidden="true">!</span>
        <h1><?= escapeDetail($pesanHalaman) ?></h1>
        <p>Periksa tautan laporan atau kembali ke daftar laporan Anda.</p>
        <a class="report-detail-back-button" href="<?= htmlspecialchars($returnTo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Kembali ke Laporan Saya</a>
      </section>
    <?php else: ?>
      <article class="report-detail-card">
        <div class="report-detail-heading">
          <div>
            <p class="user-eyebrow">DETAIL LAPORAN</p>
            <h1><?= escapeDetail($laporan['nama_barang']) ?></h1>
            <div class="report-detail-badges">
              <span class="report-type <?= $kelasJenis ?>"><?= escapeDetail($laporan['jenis_laporan']) ?></span>
              <span class="report-status <?= $kelasStatus ?>"><?= escapeDetail($laporan['status']) ?></span>
            </div>
          </div>
          <span class="report-detail-category"><?= escapeDetail($laporan['kategori']) ?></span>
        </div>

        <div class="report-detail-photo">
          <?php if ($fotoLaporanUrl !== ''): ?>
            <img src="<?= escapeDetail($fotoLaporanUrl) ?>" alt="Foto barang: <?= escapeDetail($laporan['nama_barang']) ?>">
          <?php else: ?>
            <div class="report-detail-photo-placeholder" role="img" aria-label="Tidak ada foto barang">
              <svg viewBox="0 0 64 64" aria-hidden="true">
                <path d="m10 22 22-11 22 11v27L32 60 10 49V22Z"></path>
                <path d="m10 22 22 11 22-11M32 33v27M22 16l22 11"></path>
              </svg>
              <span>Foto barang tidak tersedia</span>
            </div>
          <?php endif; ?>
        </div>

        <div class="report-detail-body">
          <section class="report-detail-description" aria-labelledby="description-title">
            <h2 id="description-title">Deskripsi barang</h2>
            <p><?= escapeDetail($laporan['deskripsi']) ?></p>
          </section>

          <section class="report-detail-info" aria-labelledby="event-info-title">
            <h2 id="event-info-title">Informasi kejadian</h2>
            <dl class="report-detail-grid">
              <div>
                <dt>Tanggal kejadian</dt>
                <dd><?= escapeDetail($tanggalKejadianTampil) ?></dd>
              </div>
              <div>
                <dt>Lokasi kampus</dt>
                <dd><?= escapeDetail($laporan['lokasi_kampus']) ?></dd>
              </div>
              <div class="report-detail-location">
                <dt>Detail lokasi</dt>
                <dd><?= escapeDetail(ucwords((string) $laporan['lokasi_umum'])) ?></dd>
              </div>
              <div>
                <dt>Tanggal laporan dibuat</dt>
                <dd><?= escapeDetail($tanggalDibuatTampil) ?></dd>
              </div>
            </dl>
          </section>
        </div>
        <?php if (in_array($laporan['jenis_laporan'], ['Temuan', 'Kehilangan'], true)): ?>
          <div class="report-detail-actions">
            <a class="report-detail-back-button" href="<?= escapeDetail('klaim.php?laporan_id=' . (int) $laporan['id'] . '&return_to=' . rawurlencode($returnTo)) ?>"><?= $laporan['jenis_laporan'] === 'Kehilangan' ? 'Lihat dan kelola respons untuk laporan ini' : 'Lihat klaim untuk laporan ini' ?></a>
          </div>
        <?php endif; ?>
      </article>
    <?php endif; ?>
  </main>

  <footer class="user-footer">
    <p>&copy; <?= date('Y') ?> Nekoora Find</p>
    <p>Membantu barang hilang menemukan jalan pulang.</p>
  </footer>

  <script>
    const toggle = document.getElementById('user-nav-toggle');
    const sidebar = document.getElementById('user-sidebar');
    const backdrop = document.querySelector('[data-sidebar-backdrop]');

    function setSidebar(open) {
      sidebar.classList.toggle('is-open', open);
      document.body.classList.toggle('sidebar-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.setAttribute('aria-label', open ? 'Tutup navigasi' : 'Buka navigasi');
    }

    toggle.addEventListener('click', () => {
      setSidebar(toggle.getAttribute('aria-expanded') !== 'true');
    });
    backdrop.addEventListener('click', () => setSidebar(false));
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') setSidebar(false);
    });
  </script>
</body>
</html>
