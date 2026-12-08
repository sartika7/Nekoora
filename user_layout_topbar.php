<?php
require_once __DIR__ . '/interaksi_helpers.php';
$userTopbarNotificationUrl = interaksiNavigationUrl('notifikasi.php');
$userTopbarProfileUrl = interaksiNavigationUrl('profil.php');

$userTopbarUnreadCount = 0;
if (
    isset($_SESSION['username'], $_SESSION['role'])
    && $_SESSION['role'] === 'user'
    && is_string($_SESSION['username'])
) {
    $userTopbarUnreadCount = isset($unreadCount) && is_int($unreadCount)
        ? $unreadCount
        : interaksiUnreadNotificationCount($koneksi, $_SESSION['username']);
}
$userTopbarNotificationLabel = $userTopbarUnreadCount > 0
    ? 'Notifikasi, ' . $userTopbarUnreadCount . ' belum dibaca'
    : 'Notifikasi';
?>
<div class="user-topbar">
  <div class="user-topbar-context">
    <span class="user-topbar-dot"></span>
    <span class="user-topbar-identity">
      <strong>NEKOORA FIND</strong>
      <span>Pusat Barang Hilang &amp; Temuan · Kampus 4 UNG</span>
    </span>
  </div>

  <div class="user-topbar-actions">
    <a
      href="<?= htmlspecialchars($userTopbarNotificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
      class="topbar-action topbar-icon-action"
      <?= $activeUserTopbar === 'notifikasi' ? 'aria-current="page"' : '' ?>
      aria-label="<?= htmlspecialchars($userTopbarNotificationLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
      title="Notifikasi"
    >
      <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Zm-8 12h4"></path>
      </svg>
      <?php if ($userTopbarUnreadCount > 0): ?>
        <span class="topbar-notification-badge" aria-hidden="true"><?= $userTopbarUnreadCount ?></span>
      <?php endif; ?>
    </a>

    <a
      href="<?= htmlspecialchars($userTopbarProfileUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
      class="topbar-profile"
      <?= $activeUserTopbar === 'profil' ? 'aria-current="page"' : '' ?>
    >
      <?php if ($profilePhotoUrl !== ''): ?>
        <img
          class="user-nav-avatar"
          src="<?= htmlspecialchars($profilePhotoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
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
  </div>
</div>
