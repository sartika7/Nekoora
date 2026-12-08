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
$publicNavigationRoute = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'cari_barang.php'));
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
            throw new RuntimeException('Tidak dapat membentuk URL navigasi pencarian.');
        }
        header('Location: ' . $navigationRedirect);
        exit;
    }
}

include 'Koneksi/koneksi.php';
include __DIR__ . '/interaksi_helpers.php';

function publicSearchDatabaseError(string $operation, string $detail): void
{
    error_log('Pencarian Publik - ' . $operation . ': ' . $detail);
    http_response_code(500);
    exit('Pencarian belum dapat dimuat saat ini. Silakan coba kembali nanti.');
}

function publicSearchEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$rawQuery = $_GET['q'] ?? '';
$rawType = $_GET['jenis'] ?? '';
$rawCategory = $_GET['kategori'] ?? '';

if (
    !is_string($rawQuery)
    || !is_string($rawType)
    || !is_string($rawCategory)
) {
    http_response_code(400);
    exit('Parameter pencarian tidak valid.');
}

$query = trim($rawQuery);
$type = trim($rawType);
$category = trim($rawCategory);
$rawOrigin = $_GET['asal'] ?? '';
if (!is_string($rawOrigin) || ($rawOrigin !== '' && $rawOrigin !== 'klaim')) {
    http_response_code(400);
    exit('Konteks navigasi tidak valid.');
}

$isUserLoggedIn = isset($_SESSION['username'], $_SESSION['role']) && $_SESSION['role'] === 'user';
$isAdminLoggedIn = isset($_SESSION['username'], $_SESSION['role']) && $_SESSION['role'] === 'admin';
$currentUserId = interaksiOptionalUserId($koneksi);
$applicationMode = interaksiApplicationMode($koneksi);
$cameFromClaims = $isUserLoggedIn && $rawOrigin === 'klaim';
$homeUrl = $isUserLoggedIn ? 'beranda.php' : 'index.php';
$homeLabel = $isAdminLoggedIn ? 'Kembali ke Website' : 'Kembali ke Beranda';
$headerBackUrl = $homeUrl;
$headerBackLabel = $homeLabel;
$preserveHeaderBackTarget = false;
$headerBackUsesTicket = false;

if (
    $isAdminLoggedIn
    && $publicNavigationToken !== null
    && navigationGetBackTarget($publicNavigationToken) === 'index.php'
) {
    $headerBackTicketUrl = navigationBackTicketUrl($publicNavigationToken);
    if ($headerBackTicketUrl !== null) {
        $headerBackUrl = $headerBackTicketUrl;
        $preserveHeaderBackTarget = true;
        $headerBackUsesTicket = true;
    }
}

if ($isUserLoggedIn) {
    $validatedReturnTo = $publicNavigationLegacyReturnTo ?? '';
    if ($validatedReturnTo !== '') {
        $headerBackUrl = $validatedReturnTo;
        $returnPath = parse_url($validatedReturnTo, PHP_URL_PATH);
        $headerBackLabel = $returnPath === 'klaim.php' ? 'Kembali ke Klaim' : 'Kembali';
        $preserveHeaderBackTarget = true;
    }
}

if (strlen($query) > 400 || preg_match('//u', $query) !== 1) {
    http_response_code(400);
    exit('Kata kunci pencarian tidak valid atau terlalu panjang.');
}

if ($type !== '' && !in_array($type, ['Kehilangan', 'Temuan'], true)) {
    http_response_code(400);
    exit('Filter jenis laporan tidak valid.');
}

$categories = [
    'Elektronik',
    'Tas',
    'Dompet',
    'Dokumen',
    'Aksesori',
    'Pakaian',
    'Perlengkapan',
    'Lainnya',
];

if ($category !== '' && !in_array($category, $categories, true)) {
    http_response_code(400);
    exit('Filter kategori tidak valid.');
}

$searchContextParameters = array_filter(
    [
        'q' => $query !== '' ? $query : null,
        'jenis' => $type !== '' ? $type : null,
        'kategori' => $category !== '' ? $category : null,
        'asal' => $cameFromClaims ? 'klaim' : 'pencarian',
    ],
    static function ($value): bool {
        return $value !== null;
    }
);
$detailSearchContext = http_build_query($searchContextParameters, '', '&', PHP_QUERY_RFC3986);
$searchReturnUrl = interaksiCurrentPageUrl();
$searchNavigationUrl = navigationUrlWithToken($searchReturnUrl, $publicNavigationToken);
if ($searchNavigationUrl === null) {
    throw new RuntimeException('Tidak dapat mempertahankan konteks pencarian publik.');
}

$searchStatement = $koneksi->prepare(
    "SELECT lb.id, lb.jenis_laporan, lb.nama_barang, lb.kategori, lb.tanggal_kejadian,
            lb.foto, lk.nama_lokasi, lb.user_id
     FROM laporan_barang AS lb
     LEFT JOIN lokasi_kampus AS lk ON lk.id = lb.lokasi_kampus_id
     WHERE lb.status = 'Aktif'
       AND (? = '' OR lb.jenis_laporan = ?)
       AND (? = '' OR lb.kategori = ?)
       AND (? = '' OR lb.nama_barang LIKE CONCAT('%', ?, '%'))
     ORDER BY lb.created_at DESC, lb.id DESC"
);
if (!$searchStatement) {
    publicSearchDatabaseError('Menyiapkan pencarian laporan', $koneksi->error);
}
if (
    !$searchStatement->bind_param(
        'ssssss',
        $type,
        $type,
        $category,
        $category,
        $query,
        $query
    )
    || !$searchStatement->execute()
) {
    publicSearchDatabaseError('Menjalankan pencarian laporan', $searchStatement->error);
}

$reports = [];
if (
    !$searchStatement->bind_result(
        $reportId,
        $reportType,
        $itemName,
        $itemCategory,
        $eventDate,
        $photo,
        $campusLocation,
        $reportOwnerId
    )
) {
    publicSearchDatabaseError('Membaca hasil pencarian', $searchStatement->error);
}
while ($searchStatement->fetch()) {
    $reports[] = [
        'id' => (int) $reportId,
        'jenis_laporan' => (string) $reportType,
        'nama_barang' => (string) $itemName,
        'kategori' => (string) $itemCategory,
        'tanggal_kejadian' => (string) $eventDate,
        'foto' => (string) ($photo ?? ''),
        'lokasi_kampus' => trim((string) ($campusLocation ?? '')),
        'pemilik_id' => (int) $reportOwnerId,
    ];
}
$searchStatement->close();

$headerBackPath = parse_url($headerBackUrl, PHP_URL_PATH);
if (
    !$headerBackUsesTicket
    && in_array($headerBackPath, ['index.php', 'cari_barang.php', 'detail_publik.php'], true)
) {
    $tokenizedHeaderBackUrl = navigationUrlWithToken($headerBackUrl, $publicNavigationToken);
    if ($tokenizedHeaderBackUrl !== null) {
        $headerBackUrl = $tokenizedHeaderBackUrl;
        $preserveHeaderBackTarget = true;
    }
}
$publicBrandUrl = $homeUrl;
if ($homeUrl === 'index.php') {
    $publicBrandUrl = navigationUrlWithToken('index.php', $publicNavigationToken);
    if ($publicBrandUrl === null) {
        throw new RuntimeException('Tidak dapat mempertahankan konteks Beranda publik.');
    }
}
$footerBrandUrl = $publicBrandUrl;
$publicHeaderLinks = [
    [
        'href' => $headerBackUrl,
        'label' => $headerBackLabel,
        'active' => false,
        'preserve_return' => $preserveHeaderBackTarget,
    ],
    [
        'href' => $searchNavigationUrl,
        'label' => 'Cari Barang',
        'active' => true,
        'preserve_return' => true,
    ],
];

function publicSearchPhotoAvailable(string $storedPath): bool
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
    ) {
        return false;
    }

    if (!function_exists('finfo_open')) {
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

function publicSearchFormatDate(string $date): string
{
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsedDate ? $parsedDate->format('d/m/Y') : $date;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <meta name="description" content="Cari laporan barang hilang dan temuan yang telah diverifikasi di Nekoora Find.">
  <title>Cari Barang - Nekoora Find</title>
  <link rel="stylesheet" href="css/design-tokens.css">
  <link rel="stylesheet" href="css/publik-laporan.css?v=public-interaction-20261207-1">
  <link rel="stylesheet" href="css/public-header.css?v=public-interaction-20261207-1">
</head>
<body class="public-page">
  <?php include __DIR__ . '/public_layout_header.php'; ?>

  <main class="public-main">
    <section class="public-intro">
      <p class="public-eyebrow">PENCARIAN LAPORAN PUBLIK</p>
      <h1>Semoga barang yang dicari segera ditemukan.</h1>
      <p>Jelajahi laporan yang telah disetujui. Informasi pribadi pelapor tidak ditampilkan.</p>
    </section>

    <section class="public-search-panel" aria-label="Filter pencarian laporan">
      <form class="public-search-form" action="cari_barang.php" method="get" role="search">
        <input type="hidden" name="nav_token" value="<?= publicSearchEscape($publicNavigationToken) ?>">
        <?php if ($cameFromClaims): ?>
          <input type="hidden" name="asal" value="klaim">
        <?php endif; ?>
        <label class="public-field public-keyword-field">
          <span>Nama barang</span>
          <input
            type="search"
            name="q"
            maxlength="100"
            value="<?= publicSearchEscape($query) ?>"
            placeholder="Contoh: tas, dompet, kunci"
          >
        </label>
        <label class="public-field">
          <span>Jenis laporan</span>
          <select name="jenis">
            <option value="" <?= $type === '' ? 'selected' : '' ?>>Semua jenis</option>
            <option value="Kehilangan" <?= $type === 'Kehilangan' ? 'selected' : '' ?>>Kehilangan</option>
            <option value="Temuan" <?= $type === 'Temuan' ? 'selected' : '' ?>>Temuan</option>
          </select>
        </label>
        <label class="public-field">
          <span>Kategori</span>
          <select name="kategori">
            <option value="" <?= $category === '' ? 'selected' : '' ?>>Semua kategori</option>
            <?php foreach ($categories as $availableCategory): ?>
              <option value="<?= publicSearchEscape($availableCategory) ?>" <?= $category === $availableCategory ? 'selected' : '' ?>>
                <?= publicSearchEscape($availableCategory) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <button class="public-button" type="submit">Cari Barang</button>
      </form>
    </section>

    <section class="public-results" aria-labelledby="public-results-title">
      <div class="public-results-heading">
        <div>
          <p class="public-eyebrow">LAPORAN TERSEDIA</p>
          <h2 id="public-results-title">Hasil pencarian</h2>
        </div>
        <span class="public-result-count"><?= count($reports) ?> laporan</span>
      </div>

      <?php if ($reports === []): ?>
        <div class="public-empty-state">
          <span class="public-empty-icon" aria-hidden="true">⌕</span>
          <h3>Belum ada laporan yang cocok</h3>
          <p>Coba kata kunci, jenis, atau kategori lain. Hasil hanya mencakup laporan aktif yang telah disetujui.</p>
        </div>
      <?php else: ?>
        <div class="public-report-grid">
          <?php foreach ($reports as $report): ?>
            <?php
            $detailUrl = 'detail_publik.php?id=' . $report['id']
                . ($detailSearchContext !== '' ? '&' . $detailSearchContext : '')
                . '&return_to=' . rawurlencode($searchReturnUrl);
            $detailUrl = navigationUrlWithToken($detailUrl, $publicNavigationToken);
            if ($detailUrl === null) {
                throw new RuntimeException('Tidak dapat membentuk tautan detail pencarian.');
            }
            $detailLoginReturnUrl = 'detail_publik.php?id=' . $report['id']
                . ($detailSearchContext !== '' ? '&' . $detailSearchContext : '');
            $applicationUrl = $isUserLoggedIn
                ? 'klaim.php?laporan_id=' . $report['id']
                    . '&return_to=' . rawurlencode($searchReturnUrl)
                : 'belajar.html?' . http_build_query(
                    ['return_to' => $detailLoginReturnUrl],
                    '',
                    '&',
                    PHP_QUERY_RFC3986
                ) . '#form-login';
            $canShowApplication = !$isAdminLoggedIn
                && ($currentUserId === null || $currentUserId !== $report['pemilik_id'])
                && ($report['jenis_laporan'] === 'Temuan' || $applicationMode === 'dual');
            ?>
            <article class="public-report-card">
              <a class="public-report-photo" href="<?= publicSearchEscape($detailUrl) ?>" aria-label="Lihat detail <?= publicSearchEscape($report['nama_barang']) ?>">
                <?php if (publicSearchPhotoAvailable($report['foto'])): ?>
                  <img
                    src="detail_publik.php?id=<?= $report['id'] ?>&amp;foto=1"
                    alt="Foto barang: <?= publicSearchEscape($report['nama_barang']) ?>"
                    loading="lazy"
                  >
                <?php else: ?>
                  <span class="public-photo-fallback" aria-hidden="true">
                    <svg viewBox="0 0 48 48" fill="none">
                      <path d="M7 11.5A3.5 3.5 0 0 1 10.5 8h27a3.5 3.5 0 0 1 3.5 3.5v25a3.5 3.5 0 0 1-3.5 3.5h-27A3.5 3.5 0 0 1 7 36.5v-25Z" />
                      <circle cx="17" cy="18" r="3.5" />
                      <path d="m9 34 10-10 6 6 5-5 9 9" />
                    </svg>
                    <span>Foto tidak tersedia</span>
                  </span>
                <?php endif; ?>
              </a>
              <div class="public-report-copy">
                <div class="public-report-labels">
                  <span class="public-type-badge <?= $report['jenis_laporan'] === 'Temuan' ? 'is-found' : 'is-lost' ?>">
                    <?= publicSearchEscape($report['jenis_laporan']) ?>
                  </span>
                  <span class="public-category"><?= publicSearchEscape($report['kategori']) ?></span>
                </div>
                <h3><a href="<?= publicSearchEscape($detailUrl) ?>"><?= publicSearchEscape($report['nama_barang']) ?></a></h3>
                <p class="public-location">
                  <?= publicSearchEscape($report['lokasi_kampus'] !== '' ? $report['lokasi_kampus'] : 'Lokasi kampus belum ditentukan') ?>
                </p>
                <p class="public-date">Tanggal kejadian: <?= publicSearchEscape(publicSearchFormatDate($report['tanggal_kejadian'])) ?></p>
                <div class="public-report-actions">
                  <a class="public-detail-link" href="<?= publicSearchEscape($detailUrl) ?>">Lihat detail <span aria-hidden="true">→</span></a>
                  <?php if ($canShowApplication): ?>
                    <a class="public-response-link" href="<?= publicSearchEscape($applicationUrl) ?>">
                      <?= $report['jenis_laporan'] === 'Kehilangan' ? 'Saya Menemukan Barang Ini' : 'Ajukan Klaim' ?>
                    </a>
                  <?php endif; ?>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </main>

  <footer class="public-footer">
    <a class="public-brand" href="<?= publicSearchEscape($footerBrandUrl) ?>">
      <img src="logoNekoora.png" alt="">
      <span>Nekoora <strong>Find</strong></span>
    </a>
    <p>&copy; <?= date('Y') ?> Nekoora Find. Membantu barang menemukan jalan pulang.</p>
  </footer>
</body>
</html>
