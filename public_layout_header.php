<?php
require_once __DIR__ . '/interaksi_helpers.php';

$publicHeaderEscape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$publicHeaderIsUser = isset($_SESSION['username'], $_SESSION['role'])
    && $_SESSION['role'] === 'user';
$publicHeaderIsAdmin = isset($_SESSION['username'], $_SESSION['role'])
    && $_SESSION['role'] === 'admin';
$publicHeaderProfilePhotoUrl = '';
$publicHeaderUnreadNotificationCount = 0;
$publicHeaderBrandHref = $publicBrandUrl ?? 'index.php';
$publicHeaderNavigationLinks = $publicHeaderLinks ?? [];
if ($publicHeaderIsUser) {
    $publicHeaderBrandHref = interaksiNavigationUrl($publicHeaderBrandHref);
    foreach ($publicHeaderNavigationLinks as &$publicHeaderLink) {
        if (
            isset($publicHeaderLink['href'])
            && is_string($publicHeaderLink['href'])
            && strpos($publicHeaderLink['href'], '#') !== 0
            && empty($publicHeaderLink['preserve_return'])
        ) {
            $publicHeaderLink['href'] = interaksiNavigationUrl($publicHeaderLink['href']);
        }
    }
    unset($publicHeaderLink);
    $publicHeaderUsername = (string) $_SESSION['username'];
    $publicHeaderUnreadNotificationCount = interaksiUnreadNotificationCount(
        $koneksi,
        $publicHeaderUsername
    );
    $publicHeaderProfileStatement = $koneksi->prepare(
        'SELECT foto_profil FROM login WHERE username = ?'
    );
    if (!$publicHeaderProfileStatement) {
        error_log('Header publik - Menyiapkan pencarian avatar: ' . $koneksi->error);
        http_response_code(500);
        exit('Header belum dapat dimuat saat ini.');
    }

    if (
        !$publicHeaderProfileStatement->bind_param('s', $publicHeaderUsername)
        || !$publicHeaderProfileStatement->execute()
        || !$publicHeaderProfileStatement->store_result()
    ) {
        $detailError = $publicHeaderProfileStatement->error;
        $publicHeaderProfileStatement->close();
        error_log('Header publik - Mengambil avatar: ' . $detailError);
        http_response_code(500);
        exit('Header belum dapat dimuat saat ini.');
    }

    if ($publicHeaderProfileStatement->num_rows !== 1) {
        $publicHeaderProfileStatement->close();
        http_response_code(403);
        exit('Akun pengguna tidak ditemukan. Silakan masuk kembali.');
    }

    if (
        !$publicHeaderProfileStatement->bind_result($publicHeaderProfilePhoto)
        || !$publicHeaderProfileStatement->fetch()
    ) {
        $detailError = $publicHeaderProfileStatement->error;
        $publicHeaderProfileStatement->close();
        error_log('Header publik - Membaca avatar: ' . $detailError);
        http_response_code(500);
        exit('Header belum dapat dimuat saat ini.');
    }
    $publicHeaderProfileStatement->close();

    $publicHeaderProfilePhoto = (string) ($publicHeaderProfilePhoto ?? '');
    $publicHeaderProfilePhotoUrl = preg_match(
        '/\Aprofile_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/',
        $publicHeaderProfilePhoto
    ) === 1
        ? 'uploads/profil/' . rawurlencode($publicHeaderProfilePhoto)
        : '';
}

$publicHeaderCurrentPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$publicHeaderIsAdminSearch = $publicHeaderIsAdmin
    && $publicHeaderCurrentPage === 'cari_barang.php';
$publicHeaderAdminSearchBackUrl = null;
if ($publicHeaderIsAdminSearch) {
    foreach ($publicHeaderNavigationLinks as $publicHeaderLink) {
        if (($publicHeaderLink['label'] ?? null) === 'Kembali ke Website') {
            $publicHeaderAdminSearchBackUrl = $publicHeaderLink['href'] ?? null;
            break;
        }
    }
}

if (
    $publicHeaderCurrentPage === 'cari_barang.php'
    && isset($publicNavigationRequestUrl, $publicNavigationToken)
    && is_string($publicNavigationRequestUrl)
    && is_string($publicNavigationToken)
) {
    $publicHeaderCurrentSearchUrl = navigationUrlWithToken(
        $publicNavigationRequestUrl,
        $publicNavigationToken
    );
    if (
        $publicHeaderCurrentSearchUrl !== null
        && isset($publicNavigationLegacyReturnTo)
        && is_string($publicNavigationLegacyReturnTo)
        && $publicNavigationLegacyReturnTo !== ''
    ) {
        $publicHeaderCurrentSearchUrl .= '&return_to='
            . rawurlencode($publicNavigationLegacyReturnTo);
    }

    if ($publicHeaderCurrentSearchUrl !== null) {
        foreach ($publicHeaderNavigationLinks as &$publicHeaderLink) {
            if (($publicHeaderLink['label'] ?? null) === 'Cari Barang') {
                $publicHeaderLink['href'] = $publicHeaderCurrentSearchUrl;
                $publicHeaderLink['preserve_return'] = true;
            }
        }
        unset($publicHeaderLink);
    }
}
?>
<header class="site-header<?= $publicHeaderIsUser ? ' site-header-user' : '' ?><?= $publicHeaderIsAdmin ? ' site-header-admin' : '' ?><?= $publicHeaderIsAdminSearch ? ' site-header-admin-search' : '' ?>">
  <div class="site-header-inner">
    <a class="site-brand" href="<?= $publicHeaderEscape($publicHeaderBrandHref) ?>" aria-label="NEKOORA FIND, beranda">
      <img src="logoNekoora.png" alt="">
      <span class="site-brand-copy">
        <strong>Nekoora Find</strong>
        <span>Pusat Barang Hilang &amp; Temuan · Kampus 4 UNG</span>
      </span>
    </a>

    <nav class="site-nav-menu" id="site-nav-menu" aria-label="Navigasi utama">
      <?php foreach ($publicHeaderNavigationLinks as $headerLink): ?>
        <a
          class="site-nav-link <?= !empty($headerLink['active']) ? 'is-active' : '' ?><?= $publicHeaderIsAdminSearch && ($headerLink['label'] ?? null) === 'Kembali ke Website' ? ' site-admin-back-desktop' : '' ?>"
          href="<?= $publicHeaderEscape($headerLink['href']) ?>"
          <?= !empty($headerLink['active']) ? 'aria-current="page"' : '' ?>
        ><?= $publicHeaderEscape($headerLink['label']) ?></a>
      <?php endforeach; ?>
        <?php if ($publicHeaderIsAdminSearch): ?>
          <a class="site-nav-link site-admin-panel-menu" href="dashboard.php">Panel Admin</a>
        <?php endif; ?>
    </nav>

    <div class="site-header-actions">
      <?php if ($publicHeaderIsUser): ?>
        <a
          class="site-account-link topbar-action topbar-icon-action"
          href="<?= $publicHeaderEscape(interaksiNavigationUrl('notifikasi.php')) ?>"
          aria-label="<?= $publicHeaderEscape($publicHeaderUnreadNotificationCount > 0
              ? 'Notifikasi, ' . $publicHeaderUnreadNotificationCount . ' belum dibaca'
              : 'Notifikasi') ?>"
          title="Notifikasi"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Zm-8 12h4"></path>
          </svg>
          <?php if ($publicHeaderUnreadNotificationCount > 0): ?>
            <span class="topbar-notification-badge" aria-hidden="true"><?= $publicHeaderUnreadNotificationCount ?></span>
          <?php endif; ?>
        </a>
        <a
          class="site-account-link topbar-profile"
          href="<?= $publicHeaderEscape(interaksiNavigationUrl('profil.php')) ?>"
          aria-label="Profil"
        >
          <?php if ($publicHeaderProfilePhotoUrl !== ''): ?>
            <img
              class="user-nav-avatar"
              src="<?= $publicHeaderEscape($publicHeaderProfilePhotoUrl) ?>"
              alt=""
            >
          <?php else: ?>
            <span class="user-nav-avatar user-nav-avatar-default" aria-hidden="true">
              <svg viewBox="0 0 48 48">
                <circle cx="24" cy="17" r="8"></circle>
                <path d="M9 41c1.4-8 6.7-12 15-12s13.6 4 15 12"></path>
              </svg>
            </span>
          <?php endif; ?>
          <span>Profil</span>
        </a>
      <?php elseif ($publicHeaderIsAdmin): ?>
        <a class="site-account-link site-account-primary<?= $publicHeaderIsAdminSearch ? ' site-admin-panel-action' : '' ?>" href="dashboard.php">Panel Admin</a>
        <?php if ($publicHeaderIsAdminSearch && is_string($publicHeaderAdminSearchBackUrl)): ?>
          <a
            class="site-account-link site-admin-back-action"
            href="<?= $publicHeaderEscape($publicHeaderAdminSearchBackUrl) ?>"
            aria-label="Kembali ke Website"
          ><span>Kembali ke Website</span></a>
        <?php endif; ?>
      <?php else: ?>
        <a class="site-account-link site-account-guest" href="belajar.html#form-login">Masuk</a>
        <a class="site-account-link site-account-primary" href="belajar.html#form-daftar">Daftar</a>
      <?php endif; ?>
    </div>

    <button
      class="site-nav-toggle"
      type="button"
      aria-expanded="false"
      aria-controls="site-nav-menu"
      aria-label="Buka menu navigasi"
    >
      <span></span>
      <span></span>
      <span></span>
    </button>
  </div>
</header>
<script src="js/public-header.js?v=scroll-close-20261204-3" defer></script>
