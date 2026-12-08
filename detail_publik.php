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
$publicNavigationRoute = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'detail_publik.php'));
$publicNavigationIsNonNavigational = navigationIsNonNavigationalRequest();
if (
    $publicNavigationRoute === 'detail_publik.php'
    && array_key_exists('foto', $_GET)
    && $_GET['foto'] === ''
) {
    $publicNavigationIsNonNavigational = false;
}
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
            throw new RuntimeException('Tidak dapat membentuk URL navigasi detail publik.');
        }
        header('Location: ' . $navigationRedirect);
        exit;
    }
}

include 'Koneksi/koneksi.php';
include __DIR__ . '/interaksi_helpers.php';

function publicDetailDatabaseError(string $operation, string $detail): void
{
    error_log('Detail Publik - ' . $operation . ': ' . $detail);
    http_response_code(500);
    exit('Detail laporan belum dapat dimuat saat ini. Silakan coba kembali nanti.');
}

function publicDetailEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function publicDetailPhoto(string $storedPath): ?array
{
    if (preg_match(
        '/\Auploads\/barang\/barang_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/',
        $storedPath,
        $matches
    ) !== 1) {
        return null;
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
        return null;
    }

    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($fileInfo === false) {
        return null;
    }
    $mimeType = finfo_file($fileInfo, $file);
    finfo_close($fileInfo);

    $expectedTypes = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];
    if ($mimeType !== ($expectedTypes[$matches[1]] ?? '')) {
        return null;
    }

    return ['path' => $file, 'mime' => $mimeType];
}

function publicDetailFormatDate(string $date): string
{
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsedDate ? $parsedDate->format('d/m/Y') : $date;
}

$rawOrigin = $_GET['asal'] ?? '';
$allowedOrigins = ['', 'index', 'pencarian', 'klaim'];
if (!is_string($rawOrigin) || !in_array($rawOrigin, $allowedOrigins, true)) {
    http_response_code(400);
    exit('Konteks navigasi tidak valid.');
}

$isUserLoggedIn = isset($_SESSION['username'], $_SESSION['role']) && $_SESSION['role'] === 'user';
$isAdminLoggedIn = isset($_SESSION['username'], $_SESSION['role']) && $_SESSION['role'] === 'admin';
$currentUserId = interaksiOptionalUserId($koneksi);
$applicationMode = interaksiApplicationMode($koneksi);
$cameFromClaims = $isUserLoggedIn && $rawOrigin === 'klaim';
$returnUrl = $isUserLoggedIn
    ? 'beranda.php'
    : 'index.php';
$returnLabel = $isAdminLoggedIn ? 'Kembali ke Website' : 'Kembali ke Beranda';

$searchReturnParameters = [];
foreach (['q', 'jenis', 'kategori'] as $searchParameter) {
    if (!isset($_GET[$searchParameter])) {
        continue;
    }
    $searchValue = $_GET[$searchParameter];
    if (
        !is_string($searchValue)
        || strlen($searchValue) > 400
        || preg_match('//u', $searchValue) !== 1
        || ($searchParameter === 'jenis'
            && $searchValue !== ''
            && !in_array($searchValue, ['Kehilangan', 'Temuan'], true))
    ) {
        http_response_code(400);
        exit('Konteks pencarian tidak valid.');
    }
    if ($searchValue !== '') {
        $searchReturnParameters[$searchParameter] = $searchValue;
    }
}
if ($cameFromClaims) {
    $searchReturnParameters['asal'] = 'klaim';
}
$publicSearchUrl = 'cari_barang.php'
    . ($searchReturnParameters !== []
        ? '?' . http_build_query($searchReturnParameters, '', '&', PHP_QUERY_RFC3986)
        : '');

$rawId = $_GET['id'] ?? '';
$reportId = is_string($rawId) && preg_match('/\A[1-9][0-9]*\z/', $rawId) === 1
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

if ($reportId === false) {
    http_response_code(404);
    exit('Laporan tidak ditemukan.');
}

$detailStatement = $koneksi->prepare(
    "SELECT lb.id, lb.jenis_laporan, lb.nama_barang, lb.kategori, lb.tanggal_kejadian,
            lb.foto, lk.nama_lokasi, lb.user_id
     FROM laporan_barang AS lb
     LEFT JOIN lokasi_kampus AS lk ON lk.id = lb.lokasi_kampus_id
     WHERE lb.id = ? AND lb.status = 'Aktif'
     LIMIT 1"
);
if (!$detailStatement) {
    publicDetailDatabaseError('Menyiapkan detail laporan', $koneksi->error);
}
if (
    !$detailStatement->bind_param('i', $reportId)
    || !$detailStatement->execute()
    || !$detailStatement->store_result()
) {
    publicDetailDatabaseError('Mengambil detail laporan', $detailStatement->error);
}

if ($detailStatement->num_rows !== 1) {
    $detailStatement->close();
    http_response_code(404);
    exit('Laporan tidak ditemukan.');
}

if (
    !$detailStatement->bind_result(
        $id,
        $reportType,
        $itemName,
        $itemCategory,
        $eventDate,
        $storedPhoto,
        $campusLocation,
        $reportOwnerId
    )
    || !$detailStatement->fetch()
) {
    publicDetailDatabaseError('Membaca detail laporan', $detailStatement->error);
}
$detailStatement->close();
$campusLocation = trim((string) ($campusLocation ?? ''));
$locationDisplay = $campusLocation !== '' ? $campusLocation : 'Lokasi kampus belum ditentukan';

$photo = publicDetailPhoto((string) ($storedPhoto ?? ''));
$photoRequest = $_GET['foto'] ?? '';
if (!is_string($photoRequest) || ($photoRequest !== '' && $photoRequest !== '1')) {
    http_response_code(400);
    exit('Permintaan foto tidak valid.');
}

if ($photoRequest === '1') {
    if ($photo === null) {
        http_response_code(404);
        exit('Foto tidak tersedia.');
    }

    header('Content-Type: ' . $photo['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    header('Content-Length: ' . (string) filesize($photo['path']));
    readfile($photo['path']);
    exit;
}

$validatedBackFallback = navigationCanonicalUrl(
    $publicNavigationLegacyReturnTo ?? $publicSearchUrl,
    $publicNavigationRole
) ?? navigationFallbackUrl($publicNavigationRole);
$returnTo = navigationReturnTarget(
    $publicNavigationToken,
    $validatedBackFallback
);
if (navigationGetBackTarget($publicNavigationToken) !== null) {
    $ticketBackUrl = navigationBackTicketUrl($publicNavigationToken);
    if ($ticketBackUrl !== null) {
        $returnTo = $ticketBackUrl;
    } else {
        $returnTo = $validatedBackFallback;
    }
}

$publicBrandUrl = $returnUrl;
if ($returnUrl === 'index.php') {
    $publicBrandUrl = navigationUrlWithToken('index.php', $publicNavigationToken);
    if ($publicBrandUrl === null) {
        throw new RuntimeException('Tidak dapat mempertahankan konteks Beranda publik.');
    }
}
$publicSearchNavigationUrl = navigationUrlWithToken($publicSearchUrl, $publicNavigationToken);
if ($publicSearchNavigationUrl === null) {
    throw new RuntimeException('Tidak dapat mempertahankan konteks pencarian dari detail.');
}
$publicHeaderLinks = [
    [
        'href' => $publicBrandUrl,
        'label' => $returnLabel,
        'active' => false,
        'preserve_return' => $publicBrandUrl !== $returnUrl,
    ],
    [
        'href' => $publicSearchNavigationUrl,
        'label' => 'Cari Barang',
        'active' => true,
        'preserve_return' => true,
    ],
];

$returnDetailParameters = ['id' => (int) $id] + $searchReturnParameters;
if ($rawOrigin === 'klaim') {
    $returnDetailParameters['asal'] = 'klaim';
}
$applicationReturnTo = 'detail_publik.php?'
    . http_build_query($returnDetailParameters, '', '&', PHP_QUERY_RFC3986);
$applicationUrl = $isUserLoggedIn
    ? 'klaim.php?laporan_id=' . (int) $id
        . '&return_to=' . rawurlencode(interaksiCurrentPageUrl())
    : 'belajar.html?' . http_build_query(
        ['return_to' => $applicationReturnTo],
        '',
        '&',
        PHP_QUERY_RFC3986
    ) . '#form-login';
$canShowApplication = !$isAdminLoggedIn
    && ($currentUserId === null || $currentUserId !== (int) $reportOwnerId)
    && ($reportType === 'Temuan' || $applicationMode === 'dual');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <meta name="description" content="Informasi publik laporan barang aktif di Nekoora Find.">
  <title><?= publicDetailEscape($itemName) ?> - Nekoora Find</title>
  <link rel="stylesheet" href="css/design-tokens.css">
  <link rel="stylesheet" href="css/publik-laporan.css?v=public-interaction-20261207-1">
  <link rel="stylesheet" href="css/public-header.css?v=public-interaction-20261207-1">
</head>
<body class="public-page">
  <?php include __DIR__ . '/public_layout_header.php'; ?>

  <main class="public-main public-detail-main">
    <a class="public-back-link" href="<?= publicDetailEscape($returnTo) ?>">Kembali</a>
    <article class="public-detail-card">
      <div class="public-detail-heading">
        <div>
          <p class="public-eyebrow">LAPORAN BARANG AKTIF</p>
          <h1><?= publicDetailEscape($itemName) ?></h1>
          <div class="public-report-labels">
            <span class="public-type-badge <?= $reportType === 'Temuan' ? 'is-found' : 'is-lost' ?>">
              <?= publicDetailEscape($reportType) ?>
            </span>
            <span class="public-category"><?= publicDetailEscape($itemCategory) ?></span>
          </div>
        </div>
        <span class="public-active-badge">Aktif</span>
      </div>

      <div class="public-detail-photo">
        <?php if ($photo !== null): ?>
          <img
            src="detail_publik.php?id=<?= (int) $id ?>&amp;foto=1"
            alt="Foto barang: <?= publicDetailEscape($itemName) ?>"
          >
        <?php else: ?>
          <div class="public-photo-fallback public-photo-fallback-large" role="img" aria-label="Foto barang tidak tersedia">
            <svg viewBox="0 0 48 48" fill="none" aria-hidden="true">
              <path d="M7 11.5A3.5 3.5 0 0 1 10.5 8h27a3.5 3.5 0 0 1 3.5 3.5v25a3.5 3.5 0 0 1-3.5 3.5h-27A3.5 3.5 0 0 1 7 36.5v-25Z" />
              <circle cx="17" cy="18" r="3.5" />
              <path d="m9 34 10-10 6 6 5-5 9 9" />
            </svg>
            <span>Foto tidak tersedia</span>
          </div>
        <?php endif; ?>
      </div>

      <section class="public-detail-information" aria-labelledby="public-information-title">
        <div>
          <p class="public-eyebrow">INFORMASI PUBLIK</p>
          <h2 id="public-information-title">Ringkasan laporan</h2>
        </div>
        <dl class="public-information-list">
          <div>
            <dt>Kategori</dt>
            <dd><?= publicDetailEscape($itemCategory) ?></dd>
          </div>
          <div>
            <dt>Tanggal kejadian</dt>
            <dd><?= publicDetailEscape(publicDetailFormatDate((string) $eventDate)) ?></dd>
          </div>
          <div>
            <dt>Lokasi kampus</dt>
            <dd><?= publicDetailEscape($locationDisplay) ?></dd>
          </div>
        </dl>
        <p class="public-privacy-note">Deskripsi umum belum tersedia terpisah dari ciri verifikasi. Demi keamanan, ciri khusus, detail lokasi spesifik, dan informasi pribadi pelapor tidak ditampilkan.</p>
        <?php if ($canShowApplication): ?>
          <a class="public-response-link" href="<?= publicDetailEscape($applicationUrl) ?>">
            <?= $reportType === 'Kehilangan' ? 'Saya Menemukan Barang Ini' : 'Ajukan Klaim' ?>
          </a>
        <?php endif; ?>
      </section>
    </article>
  </main>

  <footer class="public-footer">
    <a class="public-brand" href="<?= publicDetailEscape($publicBrandUrl) ?>">
      <img src="logoNekoora.png" alt="">
      <span>Nekoora <strong>Find</strong></span>
    </a>
    <p>&copy; <?= date('Y') ?> Nekoora Find. Membantu barang menemukan jalan pulang.</p>
  </footer>
</body>
</html>
