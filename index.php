<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/navigation_helpers.php';
navigationEnsureSession();
$publicNavigationRole = navigationCurrentRole();
$publicNavigationHadBackTicket = array_key_exists('nav_back', $_GET)
    || array_key_exists('nav_back', $_POST);
$publicNavigationLegacyReturnTo = navigationReadLegacyReturnTo($publicNavigationRole);
$publicNavigationToken = navigationConsumeRequestToken();
$publicNavigationBackTicket = navigationConsumeRequestBackTicket();
$publicNavigationIsNonNavigational = navigationIsNonNavigationalRequest();
$publicNavigationRoute = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
$publicNavigationParameters = $_GET;
unset(
    $publicNavigationParameters['nav_token'],
    $publicNavigationParameters['nav_back'],
    $publicNavigationParameters['return_to'],
    $publicNavigationParameters['foto']
);
$publicNavigationPolicy = navigationRoutePolicies()[$publicNavigationRoute] ?? null;
$publicNavigationAllowedParameters = is_array($publicNavigationPolicy)
    ? array_merge(
        $publicNavigationPolicy['parameters']['required'],
        $publicNavigationPolicy['parameters']['optional']
    )
    : [];
$publicNavigationUnknownParameters = array_diff(
    array_keys($publicNavigationParameters),
    $publicNavigationAllowedParameters
);
foreach ($publicNavigationUnknownParameters as $unknownParameter) {
    unset($publicNavigationParameters[$unknownParameter], $_GET[$unknownParameter]);
}
$publicNavigationRequestUrl = $publicNavigationRoute
    . ($publicNavigationParameters !== []
        ? '?' . http_build_query($publicNavigationParameters, '', '&', PHP_QUERY_RFC3986)
        : '');
$publicNavigationCurrentUrl = $publicNavigationIsNonNavigational
    ? null
    : navigationCanonicalUrl($publicNavigationRequestUrl, $publicNavigationRole);

if ($publicNavigationCurrentUrl !== null) {
    if ($publicNavigationHadBackTicket) {
        $backResult = navigationConsumeBackTicket(
            $publicNavigationBackTicket,
            $publicNavigationToken,
            $publicNavigationCurrentUrl
        );
        if (in_array($backResult['status'], ['consumed', 'replay'], true)) {
            header('Location: ' . navigationRedirectUrl(
                $backResult['redirect_url'],
                $publicNavigationToken
            ));
            exit;
        }

        $publicNavigationToken = navigationStartContext($publicNavigationCurrentUrl);
        $publicNavigationNeedsRedirect = true;
    } elseif (
        $publicNavigationToken !== null
        && navigationReadContext($publicNavigationToken) !== null
    ) {
        $publicNavigationToken = navigationStartContext(
            $publicNavigationCurrentUrl,
            $publicNavigationToken
        );
        $publicNavigationNeedsRedirect = $publicNavigationUnknownParameters !== [];
    } else {
        $publicNavigationToken = navigationStartContext($publicNavigationCurrentUrl);
        $publicNavigationNeedsRedirect = true;
    }

    if ($publicNavigationNeedsRedirect) {
        $navigationRedirectSource = $publicNavigationCurrentUrl;
        if ($publicNavigationLegacyReturnTo !== null) {
            $navigationRedirectSource .= (strpos($navigationRedirectSource, '?') === false ? '?' : '&')
                . 'return_to='
                . rawurlencode($publicNavigationLegacyReturnTo);
        }
        $navigationRedirect = navigationUrlWithToken(
            $navigationRedirectSource,
            $publicNavigationToken
        );
        if ($navigationRedirect === null) {
            throw new RuntimeException('Tidak dapat membentuk URL navigasi Beranda.');
        }
        header('Location: ' . $navigationRedirect);
        exit;
    }
}

include 'Koneksi/koneksi.php';

function landingDatabaseError(string $operation, string $detail): void
{
    error_log('Landing Page - ' . $operation . ': ' . $detail);
    http_response_code(500);
    exit('Informasi laporan belum dapat dimuat saat ini. Silakan coba kembali nanti.');
}

function landingEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function landingPhotoAvailable(string $storedPath): bool
{
    if (preg_match(
        '/\Auploads\/barang\/barang_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/',
        $storedPath,
        $matches
    ) !== 1) {
        return false;
    }

    $directory = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'barang');
    $file = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $storedPath));
    if (
        $directory === false
        || $file === false
        || strpos($file, $directory . DIRECTORY_SEPARATOR) !== 0
        || !is_file($file)
        || !function_exists('finfo_open')
    ) {
        return false;
    }

    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($fileInfo === false) {
        return false;
    }
    $mimeType = finfo_file($fileInfo, $file);
    finfo_close($fileInfo);

    $expectedTypes = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];
    return $mimeType === ($expectedTypes[$matches[1]] ?? '');
}

function landingFormatDate(string $date): string
{
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsedDate ? $parsedDate->format('d/m/Y') : $date;
}

$statusPublik = 'Aktif';
$latestStatement = $koneksi->prepare(
    'SELECT lb.id, lb.nama_barang, lb.jenis_laporan, lb.kategori, lb.tanggal_kejadian,
            lb.foto, lb.kabupaten, lb.provinsi, lk.nama_lokasi
     FROM laporan_barang AS lb
     LEFT JOIN lokasi_kampus AS lk ON lk.id = lb.lokasi_kampus_id
     WHERE lb.status = ?
     ORDER BY lb.created_at DESC, lb.id DESC
     LIMIT 4'
);
if (!$latestStatement) {
    landingDatabaseError('Menyiapkan laporan terbaru', $koneksi->error);
}
if (
    !$latestStatement->bind_param('s', $statusPublik)
    || !$latestStatement->execute()
) {
    landingDatabaseError('Mengambil laporan terbaru', $latestStatement->error);
}

$laporanTerbaru = [];
if (
    !$latestStatement->bind_result(
        $reportId,
        $itemName,
        $reportType,
        $itemCategory,
        $eventDate,
        $photoPath,
        $regency,
        $province,
        $campusLocation
    )
) {
    landingDatabaseError('Membaca laporan terbaru', $latestStatement->error);
}
while ($latestStatement->fetch()) {
    $laporanTerbaru[] = [
        'id' => (int) $reportId,
        'nama_barang' => (string) $itemName,
        'jenis_laporan' => (string) $reportType,
        'kategori' => (string) $itemCategory,
        'tanggal_kejadian' => (string) $eventDate,
        'foto' => (string) ($photoPath ?? ''),
        'kabupaten' => (string) ($regency ?? ''),
        'provinsi' => (string) ($province ?? ''),
        'lokasi_kampus' => (string) ($campusLocation ?? ''),
    ];
}
$latestStatement->close();
$publicIsUser = isset($_SESSION['username'], $_SESSION['role']) && $_SESSION['role'] === 'user';
$publicIsAdmin = isset($_SESSION['username'], $_SESSION['role']) && $_SESSION['role'] === 'admin';
$publicHomeUrl = $publicIsUser
    ? 'beranda.php'
    : 'index.php';
$publicHomeLabel = $publicIsUser ? 'Kembali ke Beranda' : 'Beranda';
$publicBrandUrl = $publicHomeUrl;
if ($publicHomeUrl === 'index.php') {
    $publicBrandUrl = navigationUrlWithToken('index.php', $publicNavigationToken)
        ?? 'index.php';
}
$publicSearchUrl = navigationUrlWithToken('cari_barang.php', $publicNavigationToken);
if ($publicSearchUrl === null) {
    throw new RuntimeException('Tidak dapat membentuk tautan pencarian publik.');
}
$publicHeaderLinks = [];
if (!$publicIsAdmin) {
    $publicHeaderLinks[] = [
        'href' => $publicIsUser ? $publicHomeUrl : '#beranda',
        'label' => $publicHomeLabel,
        'active' => true,
    ];
}
$publicHeaderLinks[] = [
    'href' => $publicSearchUrl,
    'label' => 'Cari Barang',
    'active' => false,
    'preserve_return' => true,
];
$publicHeaderLinks[] = [
    'href' => '#cara-kerja',
    'label' => 'Cara Kerja',
    'active' => false,
];
$publicHeaderLinks[] = [
    'href' => '#tentang',
    'label' => 'Tentang',
    'active' => false,
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Nekoora Find - bantu temukan barang hilang dan laporkan barang yang ditemukan.">
    <title>Nekoora Find</title>
    <link rel="stylesheet" href="css/design-tokens.css">
    <link rel="stylesheet" href="css/landing.css?v=public-interaction-20261207-1">
    <link rel="stylesheet" href="css/public-header.css?v=public-interaction-20261207-1">
</head>
<body>
    <?php include __DIR__ . '/public_layout_header.php'; ?>

    <main id="beranda">
        <section class="hero">
            <div class="hero-orb hero-orb-one"></div>
            <div class="hero-orb hero-orb-two"></div>
            <div class="hero-content">
                <div class="hero-copy">
                    <span class="eyebrow">Temukan. Laporkan. Pulangkan.</span>
                    <h1>Barang Hilang?<br><span>Temukan Kembali di Nekoora.</span></h1>
                    <p>Temukan kembali barang berharga Anda melalui komunitas Nekoora yang saling membantu.</p>

                    <form class="search-box" id="pencarian" action="cari_barang.php" method="get" role="search">
                        <input type="hidden" name="nav_token" value="<?= landingEscape($publicNavigationToken) ?>">
                        <label class="search-field" for="q">
                            <span class="search-icon" aria-hidden="true"></span>
                            <input id="q" name="q" type="search" maxlength="100" placeholder="Cari nama barang...">
                        </label>
                        <button class="btn btn-search" type="submit">Cari Barang</button>
                    </form>

                    <a class="report-link" href="belajar.html#form-daftar">
                        <span aria-hidden="true">+</span> Laporkan Barang
                    </a>
                </div>

                <div class="hero-visual" aria-label="Ilustrasi pencarian barang">
                    <div class="visual-ring ring-one"></div>
                    <div class="visual-ring ring-two"></div>
                    <div class="visual-card card-back">
                        <span>Kunci</span>
                        <strong>Ditemukan</strong>
                    </div>
                    <div class="visual-card card-main">
                        <div class="bag-icon" aria-hidden="true">
                            <div class="bag-handle"></div>
                            <div class="bag-body"></div>
                        </div>
                        <div>
                            <span>Tas Ransel</span>
                            <strong>Area Kampus</strong>
                        </div>
                    </div>
                    <div class="visual-card card-small">
                        <span class="check" aria-hidden="true">✓</span>
                        <div><strong>Berhasil</strong><small>Barang diklaim</small></div>
                    </div>
                </div>
            </div>
        </section>

        <section class="how-section" id="cara-kerja">
            <div class="section-heading">
                <span class="section-kicker">CARA KERJA</span>
                <h2>Satu Proses, Mudah Dilakukan</h2>
                <p>Bantu barang kembali ke pemiliknya hanya dalam tiga langkah.</p>
            </div>
            <div class="steps">
                <article class="step-card">
                    <span class="step-number" aria-hidden="true">01</span>
                    <div class="step-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M7 3.75h7l4 4v12.5H7a2 2 0 0 1-2-2v-12.5a2 2 0 0 1 2-2Z" />
                            <path d="M14 3.75v4h4M9 12h5M9 15h3" />
                            <path d="M18.5 14.5v5M16 17h5" />
                        </svg>
                    </div>
                    <h3>Laporkan</h3>
                    <p>Unggah detail dan foto barang hilang atau yang Anda temukan.</p>
                </article>
                <article class="step-card">
                    <span class="step-number" aria-hidden="true">02</span>
                    <div class="step-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none">
                            <circle cx="10.8" cy="10.8" r="6.3" />
                            <path d="m15.4 15.4 4.1 4.1" />
                        </svg>
                    </div>
                    <h3>Cari</h3>
                    <p>Gunakan pencarian berdasarkan nama barang atau lokasi kejadian.</p>
                </article>
                <article class="step-card">
                    <span class="step-number" aria-hidden="true">03</span>
                    <div class="step-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M12 3.25 19 6v5.3c0 4.35-2.85 7.65-7 9.45-4.15-1.8-7-5.1-7-9.45V6l7-2.75Z" />
                            <path d="m8.8 11.9 2.1 2.1 4.4-4.5" />
                        </svg>
                    </div>
                    <h3>Klaim</h3>
                    <p>Verifikasi kepemilikan dan atur pengambilan dengan aman.</p>
                </article>
            </div>
        </section>

        <section class="reports-section" id="laporan">
            <div class="reports-heading-row">
                <div class="section-heading left">
                    <span class="section-kicker">UPDATE TERBARU</span>
                    <h2>Laporan Terbaru</h2>
                </div>
                <a class="reports-all-link" href="<?= landingEscape($publicSearchUrl) ?>">Lihat semua laporan <span aria-hidden="true">→</span></a>
            </div>

            <?php if ($laporanTerbaru === []): ?>
                <div class="empty-state">
                    <span class="landing-empty-icon" aria-hidden="true">
                        <svg viewBox="0 0 48 48" fill="none">
                            <circle cx="20" cy="20" r="11"></circle>
                            <path d="m28 28 10 10M15 20h10M20 15v10"></path>
                        </svg>
                    </span>
                    <strong>Belum ada laporan aktif terbaru</strong>
                    <p>Laporan yang telah disetujui admin akan muncul di sini. Anda juga dapat mencari laporan aktif yang tersedia.</p>
                    <a class="reports-all-link" href="<?= landingEscape($publicSearchUrl) ?>">Cari laporan barang <span aria-hidden="true">→</span></a>
                </div>
            <?php else: ?>
                <div class="report-grid">
                    <?php foreach ($laporanTerbaru as $laporan): ?>
                        <?php
                          $lokasiTampil = $laporan['lokasi_kampus'] !== ''
                              ? $laporan['lokasi_kampus']
                              : implode(', ', array_filter([$laporan['kabupaten'], $laporan['provinsi']]));
                          $detailPublicUrl = navigationUrlWithToken(
                              'detail_publik.php?id=' . $laporan['id']
                                  . '&asal=index&return_to=index.php',
                              $publicNavigationToken
                          );
                          if ($detailPublicUrl === null) {
                              throw new RuntimeException('Tidak dapat membentuk tautan detail laporan.');
                          }
                        ?>
                        <a class="report-card landing-report-card" href="<?= landingEscape($detailPublicUrl) ?>" aria-label="Lihat detail laporan <?= landingEscape($laporan['nama_barang']) ?>">
                            <div class="item-preview">
                                <?php if (landingPhotoAvailable($laporan['foto'])): ?>
                                    <img
                                        src="detail_publik.php?id=<?= $laporan['id'] ?>&amp;foto=1"
                                        alt="Foto barang: <?= landingEscape($laporan['nama_barang']) ?>"
                                        loading="lazy"
                                    >
                                <?php else: ?>
                                    <span class="landing-photo-fallback" aria-hidden="true">
                                        <svg viewBox="0 0 48 48" fill="none">
                                            <path d="M7 11.5A3.5 3.5 0 0 1 10.5 8h27a3.5 3.5 0 0 1 3.5 3.5v25a3.5 3.5 0 0 1-3.5 3.5h-27A3.5 3.5 0 0 1 7 36.5v-25Z"></path>
                                            <circle cx="17" cy="18" r="3.5"></circle>
                                            <path d="m9 34 10-10 6 6 5-5 9 9"></path>
                                        </svg>
                                        <span>Foto belum tersedia</span>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="report-info">
                                <span class="status <?= $laporan['jenis_laporan'] === 'Temuan' ? 'found' : '' ?>">
                                    <?= landingEscape($laporan['jenis_laporan']) ?>
                                </span>
                                <h3><?= landingEscape($laporan['nama_barang']) ?></h3>
                                <p class="landing-report-category"><?= landingEscape($laporan['kategori']) ?></p>
                                <small>Lokasi: <?= landingEscape($lokasiTampil !== '' ? $lokasiTampil : 'Informasi lokasi tidak tersedia') ?></small>
                                <small>Tanggal kejadian: <?= landingEscape(landingFormatDate($laporan['tanggal_kejadian'])) ?></small>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="about-section" id="tentang">
            <div>
                <span class="section-kicker">TENTANG NEKOORA FIND</span>
                <h2>Membantu menemukan apa yang berarti bagi Anda.</h2>
            </div>
            <p>Nekoora Find adalah ruang untuk melaporkan, mencari, dan mengklaim barang hilang secara lebih tertata dan aman.</p>
        </section>
    </main>

    <footer>
        <div class="footer-brand">
            <img src="logoNekoora.png" alt="">
            <span>Nekoora Find</span>
        </div>
        <p>&copy; <?= date('Y') ?> Nekoora Find. Semua hak dilindungi.</p>
    </footer>

</body>
</html>
