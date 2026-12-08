<?php
require_once __DIR__ . '/interaksi_helpers.php';

$userSidebarHomeUrl = interaksiNavigationUrl('beranda.php');
$userSidebarReportsUrl = interaksiNavigationUrl('laporan.php');
$userSidebarClaimsUrl = interaksiNavigationUrl('klaim.php');
?>
<button
  class="user-nav-toggle"
  id="user-nav-toggle"
  type="button"
  aria-expanded="false"
  aria-controls="user-sidebar"
  aria-label="Buka navigasi"
>
  <span></span>
  <span></span>
  <span></span>
</button>

<button
  class="user-sidebar-backdrop"
  type="button"
  data-sidebar-backdrop
  aria-label="Tutup navigasi"
></button>

<aside class="user-header" id="user-sidebar">
  <nav class="user-navbar" aria-label="Navigasi utama">
    <a class="user-brand" href="<?= interaksiEscape($userSidebarHomeUrl) ?>" aria-label="Nekoora Find, beranda">
      <img src="logoNekoora.png" alt="" class="user-brand-logo">
      <span>Nekoora <strong>Find</strong></span>
    </a>

    <div class="user-nav-links" id="user-nav-links">
      <a class="user-nav-link" href="<?= interaksiEscape($userSidebarHomeUrl) ?>" <?= $activeUserNav === 'beranda' ? 'aria-current="page"' : '' ?>>
        <svg class="user-nav-icon" viewBox="0 0 24 24" aria-hidden="true">
          <path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-6v-7h-4v7H4a1 1 0 0 1-1-1Z"></path>
        </svg>
        <span>Beranda</span>
      </a>

      <a class="user-nav-link" href="<?= interaksiEscape($userSidebarReportsUrl) ?>" <?= $activeUserNav === 'laporan' ? 'aria-current="page"' : '' ?>>
        <svg class="user-nav-icon" viewBox="0 0 24 24" aria-hidden="true">
          <path d="M7 4h10a2 2 0 0 1 2 2v14H5V6a2 2 0 0 1 2-2Z"></path>
          <path d="M9 4.5h6M8.5 10h7m-7 4h7m-7 4h4"></path>
        </svg>
        <span>Laporan</span>
      </a>

      <a class="user-nav-link" href="<?= interaksiEscape($userSidebarClaimsUrl) ?>" <?= $activeUserNav === 'klaim' ? 'aria-current="page"' : '' ?>>
        <svg class="user-nav-icon" viewBox="0 0 24 24" aria-hidden="true">
          <path d="M12 3 20 7v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4Z"></path>
          <path d="m8.5 12 2.3 2.3 4.7-4.7"></path>
        </svg>
        <span>Klaim</span>
      </a>

      <a class="user-nav-link user-logout" href="logout.php">
        <svg class="user-nav-icon" viewBox="0 0 24 24" aria-hidden="true">
          <path d="M10 4H5v16h5m4-4 4-4-4-4m4 4H9"></path>
        </svg>
        <span>Keluar</span>
      </a>
    </div>
  </nav>
</aside>
