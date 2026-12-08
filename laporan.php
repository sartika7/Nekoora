
<?php
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!isset($_SESSION['username'], $_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header('Location: belajar.html');
    exit;
}

include 'Koneksi/koneksi.php';
include __DIR__ . '/interaksi_helpers.php';

function escapeLaporan($nilai): string
{
    return htmlspecialchars(
        (string) ($nilai ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function laporanDaftarGagalDatabase(string $operasi, string $detail): void
{
    error_log('Laporan Pengguna - ' . $operasi . ': ' . $detail);
    http_response_code(500);
    exit('Daftar laporan belum dapat dimuat. Silakan coba kembali nanti.');
}

$username = (string) $_SESSION['username'];

$akun = $koneksi->prepare(
    'SELECT id, foto_profil FROM login WHERE username = ?'
);

if (!$akun) {
    http_response_code(500);
    exit('Data akun tidak dapat dimuat.');
}

$akun->bind_param('s', $username);
$akun->execute();
$akun->store_result();

if ($akun->num_rows !== 1) {
    $akun->close();
    http_response_code(403);
    exit('Akun tidak ditemukan.');
}

$akun->bind_result($userId, $fotoProfil);
$akun->fetch();
$akun->close();

$userId = (int) $userId;
$fotoProfil = (string) ($fotoProfil ?? '');

$profilePhotoUrl = preg_match(
    '/\Aprofile_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/',
    $fotoProfil
) === 1
    ? 'uploads/profil/' . rawurlencode($fotoProfil)
    : '';

$statusCounts = [
    'Menunggu' => 0,
    'Aktif' => 0,
    'Ditolak' => 0,
];
$statusCountsStatement = $koneksi->prepare(
    'SELECT status, COUNT(*) FROM laporan_barang WHERE user_id = ? GROUP BY status'
);
if (!$statusCountsStatement) {
    laporanDaftarGagalDatabase('Menyiapkan jumlah status laporan', $koneksi->error);
}
if (
    !$statusCountsStatement->bind_param('i', $userId)
    || !$statusCountsStatement->execute()
    || !$statusCountsStatement->bind_result($statusTersimpan, $jumlahStatus)
) {
    laporanDaftarGagalDatabase('Mengambil jumlah status laporan', $statusCountsStatement->error);
}
while ($statusCountsStatement->fetch()) {
    $statusTersimpan = (string) $statusTersimpan;
    if (!array_key_exists($statusTersimpan, $statusCounts)) {
        $statusCounts[$statusTersimpan] = 0;
    }
    $statusCounts[$statusTersimpan] = (int) $jumlahStatus;
}
$statusCountsStatement->close();
$statusTabs = array_keys($statusCounts);

$activeReportStatus = $_GET['status'] ?? 'Menunggu';
if (!is_string($activeReportStatus) || !in_array($activeReportStatus, $statusTabs, true)) {
    http_response_code(400);
    exit('Filter status laporan tidak valid.');
}

$stmt = $koneksi->prepare(
    'SELECT
        lb.id,
        lb.jenis_laporan,
        lb.nama_barang,
        lb.kategori,
        lb.tanggal_kejadian,
        lb.lokasi_umum,
        lb.deskripsi,
        lb.foto,
        lb.status,
        lk.nama_lokasi
     FROM laporan_barang AS lb
     LEFT JOIN lokasi_kampus AS lk
        ON lk.id = lb.lokasi_kampus_id
     WHERE lb.user_id = ? AND lb.status = ?
     ORDER BY lb.created_at DESC, lb.id DESC
     LIMIT 30'
);

if (!$stmt) {
    laporanDaftarGagalDatabase('Menyiapkan daftar laporan', $koneksi->error);
}

$statusFilter = $activeReportStatus;
if (!$stmt->bind_param('is', $userId, $statusFilter) || !$stmt->execute()) {
    laporanDaftarGagalDatabase('Mengambil laporan berdasarkan status', $stmt->error);
}

$bindResult = $stmt->bind_result(
    $laporanId,
    $jenisLaporan,
    $namaBarang,
    $kategori,
    $tanggalKejadian,
    $lokasiUmum,
    $deskripsiLaporan,
    $fotoLaporan,
    $statusLaporan,
    $namaLokasi
);
if (!$bindResult) {
    laporanDaftarGagalDatabase('Membaca kolom daftar laporan', $stmt->error);
}

$laporanTerbaru = [];

while ($stmt->fetch()) {
    $fotoPath = (string) ($fotoLaporan ?? '');
    $fotoUrl = '';
    if (
        preg_match('/\Auploads\/barang\/barang_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/', $fotoPath) === 1
        && is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $fotoPath))
    ) {
        $fotoUrl = $fotoPath;
    }

    $laporanTerbaru[] = [
        'id' => (int) $laporanId,
        'jenis' => (string) $jenisLaporan,
        'nama' => (string) $namaBarang,
        'kategori' => (string) $kategori,
        'tanggal' => (string) $tanggalKejadian,
        'lokasi_kampus' => (string) ($namaLokasi ?? ''),
        'lokasi_umum' => (string) ($lokasiUmum ?? ''),
        'deskripsi' => (string) ($deskripsiLaporan ?? ''),
        'foto' => $fotoUrl,
        'status' => (string) $statusLaporan
    ];
}

$stmt->close();
$activeUserNav = 'laporan';
$activeUserTopbar = '';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Saya - Nekoora Find</title>

    <link rel="stylesheet" href="css/beranda-user.css?v=brand-identity-20261128-1">
    <link rel="stylesheet" href="css/laporan-user.css?v=user-layout-20261126-3">
    <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
</head>

<body class="user-home">
<?php include __DIR__ . '/user_layout_sidebar.php'; ?>

<main class="user-main reports-main">

    <?php include __DIR__ . '/user_layout_topbar.php'; ?>

    <header class="reports-page-heading">

        <p class="user-eyebrow">PENGELOLAAN LAPORAN</p>

        <h1>Laporan Saya</h1>

        <p>
            Buat laporan kehilangan atau temuan dan pantau
            perkembangan laporan barang Anda.
        </p>

    </header>

    <section class="report-create-grid">

        <article class="report-create-card report-create-lost">

            <div class="report-create-icon">−</div>

            <div>
                <h2>Kehilangan Barang</h2>
                <p>
                    Laporkan barang milik Anda yang hilang
                    di area Kampus 4 UNG.
                </p>
            </div>

            <a href="<?= escapeLaporan(interaksiNavigationUrl('buat_laporan.php?jenis=Kehilangan')) ?>">
                Buat laporan →
            </a>

        </article>

        <article class="report-create-card report-create-found">

            <div class="report-create-icon">+</div>

            <div>
                <h2>Menemukan Barang</h2>
                <p>
                    Laporkan barang yang Anda temukan
                    agar dapat kembali kepada pemiliknya.
                </p>
            </div>

            <a href="<?= escapeLaporan(interaksiNavigationUrl('buat_laporan.php?jenis=Temuan')) ?>">
                Buat laporan →
            </a>

        </article>

    </section>

    <section class="reports-list-section">

        <div class="reports-list-heading">

            <div>
                <p class="user-eyebrow">PEMBARUAN TERBARU</p>
                <h2>Riwayat laporan Anda</h2>
            </div>

            <span><?= count($laporanTerbaru) ?> laporan</span>

        </div>

        <nav class="report-status-tabs" aria-label="Filter status laporan">
            <?php foreach ($statusTabs as $statusTab): ?>
                <a
                    class="report-status-tab <?= $statusTab === $activeReportStatus ? 'is-active' : '' ?>"
                    href="<?= escapeLaporan(interaksiNavigationUrl('laporan.php?status=' . rawurlencode($statusTab))) ?>"
                    <?= $statusTab === $activeReportStatus ? 'aria-current="page"' : '' ?>
                >
                    <span><?= escapeLaporan($statusTab) ?></span>
                    <span class="report-status-tab-count"><?= $statusCounts[$statusTab] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if (empty($laporanTerbaru)): ?>

            <div class="empty-state">
                <h3>Belum ada laporan berstatus <?= escapeLaporan($activeReportStatus) ?></h3>
                <p>
                    Laporan dengan status ini akan muncul di bagian ini.
                </p>
            </div>

        <?php else: ?>

            <div class="report-list">

                <?php foreach ($laporanTerbaru as $laporan): ?>

                    <?php
                    $kelasJenis = $laporan['jenis'] === 'Kehilangan'
                        ? 'report-type-lost'
                        : 'report-type-found';

                    $kelasStatus = match ($laporan['status']) {
                        'Diproses' => 'status-progress',
                        'Selesai' => 'status-complete',
                        'Aktif' => 'status-active',
                        'Ditolak' => 'status-rejected',
                        default => 'status-pending'
                    };
                    ?>

                    <a
                        class="report-item report-item-link"
                        href="<?= escapeLaporan(interaksiNavigationUrl('detail_laporan.php?id=' . (int) $laporan['id'])) ?>"
                    >

                        <div class="report-kind <?= $kelasJenis ?>">
                            <?= $laporan['jenis'] === 'Kehilangan' ? '−' : '+' ?>
                        </div>

                        <div class="report-item-photo">
                            <?php if ($laporan['foto'] !== ''): ?>
                                <img src="<?= escapeLaporan($laporan['foto']) ?>" alt="Foto barang: <?= escapeLaporan($laporan['nama']) ?>">
                            <?php else: ?>
                                <span>Foto tidak tersedia</span>
                            <?php endif; ?>
                        </div>

                        <div class="report-main">

                            <div class="report-title-row">
                                <h3><?= escapeLaporan($laporan['nama']) ?></h3>

                                <span class="report-type <?= $kelasJenis ?>">
                                    <?= escapeLaporan($laporan['jenis']) ?>
                                </span>
                            </div>

                            <p class="report-meta">Kategori: <?= escapeLaporan($laporan['kategori']) ?></p>

                            <p class="report-date">Tanggal kejadian: <?= escapeLaporan($laporan['tanggal']) ?></p>
                            <?php if ($laporan['lokasi_kampus'] !== ''): ?>
                                <p class="report-date">Lokasi kampus: <?= escapeLaporan($laporan['lokasi_kampus']) ?></p>
                            <?php endif; ?>
                            <?php if ($laporan['lokasi_umum'] !== ''): ?>
                                <p class="report-date">Lokasi umum: <?= escapeLaporan($laporan['lokasi_umum']) ?></p>
                            <?php endif; ?>
                            <p class="report-description"><?= nl2br(escapeLaporan($laporan['deskripsi'])) ?></p>

                        </div>

                        <span class="report-status <?= $kelasStatus ?>">
                            <?= escapeLaporan($laporan['status']) ?>
                        </span>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

<script>
const toggle = document.getElementById('user-nav-toggle');
const sidebar = document.getElementById('user-sidebar');
const backdrop = document.querySelector('[data-sidebar-backdrop]');

function setSidebar(open) {
    sidebar.classList.toggle('is-open', open);
    document.body.classList.toggle('sidebar-open', open);

    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute(
        'aria-label',
        open ? 'Tutup navigasi' : 'Buka navigasi'
    );
}

toggle.addEventListener('click', () => {
    setSidebar(toggle.getAttribute('aria-expanded') !== 'true');
});

backdrop.addEventListener('click', () => setSidebar(false));

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        setSidebar(false);
    }
});
</script>

</body>
</html>
