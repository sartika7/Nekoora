<?php
include 'Koneksi/koneksi.php';
include __DIR__ . '/interaksi_helpers.php';

$userId = interaksiRequireUser($koneksi);
$csrfToken = interaksiCsrfToken();
$pageSize = 20;
$currentPage = interaksiPositiveId($_GET['page'] ?? '1');
if ($currentPage === false) {
    http_response_code(400);
    exit('Nomor halaman notifikasi tidak valid.');
}
$notificationReturnContext = interaksiNavigationContext('beranda.php');

$photoStatement = $koneksi->prepare('SELECT foto_profil FROM login WHERE id = ?');
if (!$photoStatement) {
    interaksiDatabaseError('Menyiapkan foto profil', $koneksi->error);
}
if (
    !$photoStatement->bind_param('i', $userId)
    || !$photoStatement->execute()
    || !$photoStatement->bind_result($fotoProfil)
    || !$photoStatement->fetch()
) {
    interaksiDatabaseError('Mengambil foto profil', $photoStatement->error);
}
$photoStatement->close();

$fotoProfil = (string) ($fotoProfil ?? '');
$profilePhotoUrl = preg_match(
    '/\Aprofile_[0-9]+_[a-f0-9]{32}\.(jpg|png|webp)\z/',
    $fotoProfil
) === 1
    ? 'uploads/profil/' . rawurlencode($fotoProfil)
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!interaksiCsrfValid()) {
        http_response_code(400);
        exit('Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.');
    }

    $action = $_POST['action'] ?? '';
    if (!is_string($action)) {
        http_response_code(400);
        exit('Tindakan notifikasi tidak valid.');
    }

    if ($action === 'buka') {
        $notificationId = interaksiPositiveId($_POST['notifikasi_id'] ?? null);
        if ($notificationId === false) {
            http_response_code(400);
            interaksiSetFlash('error', 'ID notifikasi tidak valid.');
            interaksiRedirect('notifikasi.php');
        }

        $statement = $koneksi->prepare(
            'SELECT n.id, n.klaim_barang_id, n.jenis, k.laporan_barang_id,
                    k.pengklaim_user_id, k.pemilik_user_id, k.status
             FROM notifikasi AS n
             LEFT JOIN klaim_barang AS k ON k.id = n.klaim_barang_id
             WHERE n.id = ? AND n.penerima_user_id = ?'
        );
        if (!$statement) {
            interaksiDatabaseError('Menyiapkan notifikasi untuk dibuka', $koneksi->error);
        }
        if (
            !$statement->bind_param('ii', $notificationId, $userId)
            || !$statement->execute()
            || !$statement->bind_result(
                $foundNotificationId,
                $claimId,
                $type,
                $reportId,
                $claimantId,
                $ownerId,
                $claimStatus
            )
            || !$statement->fetch()
        ) {
            $statement->close();
            http_response_code(404);
            interaksiSetFlash('error', 'Notifikasi tidak ditemukan.');
            interaksiRedirect('notifikasi.php?page=' . $currentPage);
        }
        $statement->close();

        $updateStatement = $koneksi->prepare(
            'UPDATE notifikasi
             SET dibaca_pada = CURRENT_TIMESTAMP
             WHERE id = ? AND penerima_user_id = ? AND dibaca_pada IS NULL'
        );
        if (!$updateStatement) {
            interaksiDatabaseError('Menyiapkan status notifikasi', $koneksi->error);
        }
        if (
            !$updateStatement->bind_param('ii', $notificationId, $userId)
            || !$updateStatement->execute()
        ) {
            interaksiDatabaseError('Memperbarui status notifikasi', $updateStatement->error);
        }
        $updateStatement->close();

        $notificationUrl = '';
        $claimId = $claimId === null ? null : (int) $claimId;
        $reportId = $reportId === null ? null : (int) $reportId;
        $claimantId = $claimantId === null ? null : (int) $claimantId;
        $ownerId = $ownerId === null ? null : (int) $ownerId;
        $type = (string) $type;

        if ($claimId !== null) {
            if (
                in_array($type, ['klaim_baru', 'klaim_dibatalkan', 'respons_baru', 'respons_dibatalkan'], true)
                && $ownerId === $userId
                && $reportId !== null
            ) {
                $notificationUrl = 'klaim.php?laporan_id=' . $reportId;
            } elseif (
                in_array($type, ['keputusan_klaim', 'keputusan_respons'], true)
                && $claimantId === $userId
            ) {
                $notificationUrl = in_array((string) $claimStatus, ['Diterima', 'Selesai'], true)
                    ? 'interaksi.php?klaim_id=' . $claimId
                    : ($reportId !== null ? 'klaim.php?laporan_id=' . $reportId : 'klaim.php');
            } elseif (
                in_array(
                    $type,
                    ['pesan_baru', 'pertemuan_diusulkan', 'persetujuan_pertemuan',
                     'pertemuan_disetujui', 'konfirmasi_pengembalian', 'pengembalian_selesai'],
                    true
                )
                && ($claimantId === $userId || $ownerId === $userId)
            ) {
                $notificationUrl = 'interaksi.php?klaim_id=' . $claimId;
            }
        }

        if ($notificationUrl === '') {
            interaksiSetFlash('success', 'Status notifikasi diperbarui.');
            interaksiRedirect('notifikasi.php?page=' . $currentPage);
        }

        $returnTo = 'notifikasi.php?page=' . $currentPage;
        $separator = strpos($notificationUrl, '?') === false ? '?' : '&';
        interaksiRedirect($notificationUrl . $separator . 'return_to=' . rawurlencode($returnTo));
    }

    if ($action === 'tandai_dibaca') {
        $notificationId = interaksiPositiveId($_POST['notifikasi_id'] ?? null);
        if ($notificationId === false) {
            http_response_code(400);
            interaksiSetFlash('error', 'ID notifikasi tidak valid.');
            interaksiRedirect('notifikasi.php');
        }
        $statement = $koneksi->prepare(
            'UPDATE notifikasi
             SET dibaca_pada = CURRENT_TIMESTAMP
             WHERE id = ? AND penerima_user_id = ? AND dibaca_pada IS NULL'
        );
        if (!$statement) {
            interaksiDatabaseError('Menyiapkan status notifikasi', $koneksi->error);
        }
        if (!$statement->bind_param('ii', $notificationId, $userId) || !$statement->execute()) {
            interaksiDatabaseError('Memperbarui status notifikasi', $statement->error);
        }
        $affectedRows = $statement->affected_rows;
        $statement->close();
        if ($affectedRows !== 1) {
            interaksiSetFlash('error', 'Notifikasi tidak ditemukan atau sudah dibaca.');
            interaksiRedirect('notifikasi.php?page=' . $currentPage);
        }

        interaksiSetFlash('success', 'Status notifikasi diperbarui.');
        interaksiRedirect('notifikasi.php?page=' . $currentPage);
    }

    if ($action === 'tandai_semua_dibaca') {
        $statement = $koneksi->prepare(
            'UPDATE notifikasi
             SET dibaca_pada = CURRENT_TIMESTAMP
             WHERE penerima_user_id = ? AND dibaca_pada IS NULL'
        );
        if (!$statement) {
            interaksiDatabaseError('Menyiapkan pembaruan notifikasi', $koneksi->error);
        }
        if (!$statement->bind_param('i', $userId) || !$statement->execute()) {
            interaksiDatabaseError('Memperbarui notifikasi', $statement->error);
        }
        $statement->close();
        interaksiSetFlash('success', 'Semua notifikasi ditandai telah dibaca.');
        interaksiRedirect('notifikasi.php?page=' . $currentPage);
    }

    http_response_code(400);
    exit('Tindakan notifikasi tidak dikenali.');
}

$totalStatement = $koneksi->prepare(
    'SELECT COUNT(*)
     FROM notifikasi
     WHERE penerima_user_id = ?'
);
if (!$totalStatement) {
    interaksiDatabaseError('Menyiapkan jumlah notifikasi', $koneksi->error);
}
if (
    !$totalStatement->bind_param('i', $userId)
    || !$totalStatement->execute()
    || !$totalStatement->bind_result($totalCount)
    || !$totalStatement->fetch()
) {
    interaksiDatabaseError('Menghitung jumlah notifikasi', $totalStatement->error);
}
$totalStatement->close();
$totalCount = (int) $totalCount;

$unreadStatement = $koneksi->prepare(
    'SELECT COUNT(*)
     FROM notifikasi
     WHERE penerima_user_id = ? AND dibaca_pada IS NULL'
);
if (!$unreadStatement) {
    interaksiDatabaseError('Menyiapkan jumlah notifikasi belum dibaca', $koneksi->error);
}
if (
    !$unreadStatement->bind_param('i', $userId)
    || !$unreadStatement->execute()
    || !$unreadStatement->bind_result($unreadCount)
    || !$unreadStatement->fetch()
) {
    interaksiDatabaseError('Menghitung notifikasi belum dibaca', $unreadStatement->error);
}
$unreadStatement->close();
$unreadCount = (int) $unreadCount;

$totalPages = max(1, (int) ceil($totalCount / $pageSize));
if ($currentPage > $totalPages) {
    interaksiRedirect('notifikasi.php?page=' . $totalPages);
}
$offset = ($currentPage - 1) * $pageSize;
$flash = interaksiTakeFlash();

$statement = $koneksi->prepare(
    'SELECT n.id, n.klaim_barang_id, n.jenis, n.judul, n.isi,
            n.dibaca_pada, n.dibuat_pada, k.laporan_barang_id,
            k.pengklaim_user_id, k.pemilik_user_id, k.status
     FROM notifikasi AS n
     LEFT JOIN klaim_barang AS k ON k.id = n.klaim_barang_id
     WHERE n.penerima_user_id = ?
     ORDER BY n.dibuat_pada DESC, n.id DESC
     LIMIT ? OFFSET ?'
);
if (!$statement) {
    interaksiDatabaseError('Menyiapkan daftar notifikasi', $koneksi->error);
}
if (
    !$statement->bind_param('iii', $userId, $pageSize, $offset)
    || !$statement->execute()
    || !$statement->bind_result(
        $notificationId,
        $claimId,
        $type,
        $title,
        $body,
        $readAt,
        $createdAt,
        $reportId,
        $claimantId,
        $ownerId,
        $claimStatus
    )
) {
    interaksiDatabaseError('Mengambil daftar notifikasi', $statement->error);
}
$notifications = [];
while ($statement->fetch()) {
    $notification = [
        'id' => (int) $notificationId,
        'klaim_id' => $claimId === null ? null : (int) $claimId,
        'jenis' => (string) $type,
        'judul' => (string) $title,
        'isi' => (string) $body,
        'dibaca_pada' => $readAt === null ? null : (string) $readAt,
        'dibuat_pada' => (string) $createdAt,
        'laporan_id' => $reportId === null ? null : (int) $reportId,
        'pengklaim_id' => $claimantId === null ? null : (int) $claimantId,
        'pemilik_id' => $ownerId === null ? null : (int) $ownerId,
        'status_klaim' => $claimStatus === null ? null : (string) $claimStatus,
    ];
    $notifications[] = $notification;
}
$statement->close();
$firstItem = $totalCount === 0 ? 0 : $offset + 1;
$lastItem = min($offset + count($notifications), $totalCount);

function notifikasiFormatDate(string $value): string
{
    $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);
    return $parsed ? $parsed->format('d/m/Y H:i') : $value;
}
$activeUserNav = '';
$activeUserTopbar = 'notifikasi';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Notifikasi - Nekoora Find</title>
  <link rel="stylesheet" href="css/beranda-user.css?v=brand-identity-20261128-1">
  <link rel="stylesheet" href="css/interaksi.css?v=interaksi-20261126-1">
  <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
</head>
<body class="user-home interaction-page">
  <?php include __DIR__ . '/user_layout_sidebar.php'; ?>

  <main class="user-main interaction-main">
    <?php include __DIR__ . '/user_layout_topbar.php'; ?>

    <header class="interaction-heading">
      <p class="user-eyebrow">PEMBARUAN AKUN</p>
      <h1>Notifikasi</h1>
      <p><?= $unreadCount ?> notifikasi belum dibaca dari <?= $totalCount ?> notifikasi.</p>
    </header>

    <?php if ($flash !== null): ?>
      <p class="interaction-alert interaction-alert-<?= interaksiEscape($flash['type']) ?>" role="status"><?= interaksiEscape($flash['message']) ?></p>
    <?php endif; ?>

    <?php if ($unreadCount > 0): ?>
      <form class="interaction-mark-all" method="post" action="notifikasi.php?page=<?= $currentPage ?>&amp;return_to=<?= rawurlencode($notificationReturnContext) ?>">
        <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
        <input type="hidden" name="action" value="tandai_semua_dibaca">
        <button class="interaction-button interaction-button-secondary" type="submit">Tandai semua dibaca</button>
      </form>
    <?php endif; ?>

    <section class="interaction-card" aria-label="Daftar notifikasi">
      <?php if ($notifications === []): ?>
        <div class="interaction-empty">
          <h2>Belum ada notifikasi</h2>
          <p>Notifikasi klaim, pesan, pertemuan, dan konfirmasi pengembalian akan muncul di sini.</p>
        </div>
      <?php else: ?>
        <div class="interaction-list">
          <?php foreach ($notifications as $notification): ?>
            <?php
              $notificationUrl = '';
              $notificationClaimantId = $notification['pengklaim_id'] === null
                  ? null
                  : (int) $notification['pengklaim_id'];
              $notificationOwnerId = $notification['pemilik_id'] === null
                  ? null
                  : (int) $notification['pemilik_id'];
              if ($notification['klaim_id'] !== null) {
                  if (
                      in_array(
                          $notification['jenis'],
                          ['klaim_baru', 'klaim_dibatalkan', 'respons_baru', 'respons_dibatalkan'],
                          true
                      )
                      && $notificationOwnerId === $userId
                      && $notification['laporan_id'] !== null
                  ) {
                      $notificationUrl = 'klaim.php?laporan_id=' . $notification['laporan_id'];
                  } elseif (
                      in_array($notification['jenis'], ['keputusan_klaim', 'keputusan_respons'], true)
                      && $notificationClaimantId === $userId
                  ) {
                      $notificationUrl = in_array($notification['status_klaim'], ['Diterima', 'Selesai'], true)
                          ? 'interaksi.php?klaim_id=' . $notification['klaim_id']
                          : (
                              $notification['laporan_id'] !== null
                                  ? 'klaim.php?laporan_id=' . $notification['laporan_id']
                                  : 'klaim.php'
                          );
                  } elseif (
                      in_array(
                          $notification['jenis'],
                          ['pesan_baru', 'pertemuan_diusulkan', 'persetujuan_pertemuan',
                           'pertemuan_disetujui', 'konfirmasi_pengembalian', 'pengembalian_selesai'],
                          true
                      )
                      && (
                          $notificationClaimantId === $userId
                          || $notificationOwnerId === $userId
                      )
                  ) {
                      $notificationUrl = 'interaksi.php?klaim_id=' . $notification['klaim_id'];
                  }
              }
            ?>
            <article
              class="interaction-list-item notification-card <?= $notification['dibaca_pada'] === null ? 'is-unread' : '' ?>"
              <?= $notificationUrl !== '' ? 'role="link" tabindex="0" data-notification-card data-notification-id="' . (int) $notification['id'] . '"' : '' ?>
            >
              <div class="interaction-card-heading">
                <h2><?= interaksiEscape($notification['judul']) ?></h2>
                <?php if ($notification['dibaca_pada'] === null): ?>
                  <span class="interaction-status">Baru</span>
                <?php endif; ?>
              </div>
              <p><?= nl2br(interaksiEscape($notification['isi'])) ?></p>
              <p class="interaction-muted"><?= interaksiEscape(notifikasiFormatDate($notification['dibuat_pada'])) ?></p>
              <div class="interaction-actions">
                <?php if ($notification['dibaca_pada'] === null): ?>
                  <form method="post" action="notifikasi.php?page=<?= $currentPage ?>&amp;return_to=<?= rawurlencode($notificationReturnContext) ?>">
                    <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
                    <input type="hidden" name="action" value="tandai_dibaca">
                    <input type="hidden" name="notifikasi_id" value="<?= $notification['id'] ?>">
                    <button class="interaction-button interaction-button-secondary" type="submit">Tandai dibaca</button>
                  </form>
                <?php endif; ?>
                <?php if ($notificationUrl !== ''): ?>
                  <form
                    id="notification-open-<?= (int) $notification['id'] ?>"
                    class="notification-open-form"
                    method="post"
                    action="notifikasi.php?page=<?= $currentPage ?>&amp;return_to=<?= rawurlencode($notificationReturnContext) ?>"
                  >
                    <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
                    <input type="hidden" name="action" value="buka">
                    <input type="hidden" name="notifikasi_id" value="<?= (int) $notification['id'] ?>">
                  </form>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <p class="interaction-muted">
        Menampilkan <?= $firstItem ?> sampai <?= $lastItem ?> dari <?= $totalCount ?> notifikasi.
      </p>
      <nav class="interaction-actions" aria-label="Navigasi halaman notifikasi">
        <?php if ($currentPage > 1): ?>
          <a class="interaction-button interaction-button-secondary" href="notifikasi.php?page=<?= $currentPage - 1 ?>&amp;return_to=<?= rawurlencode($notificationReturnContext) ?>" rel="prev">Sebelumnya</a>
        <?php endif; ?>
        <span class="interaction-status" aria-current="page">Halaman <?= $currentPage ?> dari <?= $totalPages ?></span>
        <?php if ($currentPage < $totalPages): ?>
          <a class="interaction-button interaction-button-secondary" href="notifikasi.php?page=<?= $currentPage + 1 ?>&amp;return_to=<?= rawurlencode($notificationReturnContext) ?>" rel="next">Berikutnya</a>
        <?php endif; ?>
      </nav>
    </section>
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

    document.querySelectorAll('[data-notification-card]').forEach((card) => {
      const openNotification = (event) => {
        if (event.target.closest('button, form, a')) {
          return;
        }
        const form = document.getElementById('notification-open-' + card.dataset.notificationId);
        if (form) {
          form.submit();
        }
      };

      card.addEventListener('click', openNotification);
      card.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          openNotification(event);
        }
      });
    });
  </script>
</body>
</html>
