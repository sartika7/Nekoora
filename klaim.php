<?php
include 'Koneksi/koneksi.php';
include __DIR__ . '/interaksi_helpers.php';

$userId = interaksiRequireUser($koneksi);
interaksiRequireReturnSchema($koneksi);
$applicationMode = interaksiApplicationMode($koneksi);
$csrfToken = interaksiCsrfToken();
$returnTo = interaksiNavigationContext('klaim.php');

$profileStatement = $koneksi->prepare(
    'SELECT foto_profil FROM login WHERE id = ?'
);

if (!$profileStatement) {
    interaksiDatabaseError('Menyiapkan foto profil', $koneksi->error);
}

if (
    !$profileStatement->bind_param('i', $userId)
    || !$profileStatement->execute()
    || !$profileStatement->bind_result($fotoProfil)
    || !$profileStatement->fetch()
) {
    interaksiDatabaseError('Mengambil foto profil', $profileStatement->error);
}

$profileStatement->close();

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
        interaksiSetFlash('error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.');
        interaksiRedirect('klaim.php');
    }

    $action = $_POST['action'] ?? '';
    if (!is_string($action)) {
        http_response_code(400);
        interaksiSetFlash('error', 'Tindakan klaim tidak valid.');
        interaksiRedirect('klaim.php');
    }

    if ($action === 'ajukan') {
        $reportId = interaksiPositiveId($_POST['laporan_id'] ?? null);
        $rawNote = $_POST['catatan_pengklaim'] ?? '';
        $rawFoundLocation = $_POST['lokasi_ditemukan'] ?? '';
        $rawFoundAt = $_POST['waktu_ditemukan'] ?? '';
        if (
            $reportId === false
            || !is_string($rawNote)
            || !is_string($rawFoundLocation)
            || !is_string($rawFoundAt)
        ) {
            http_response_code(400);
            interaksiSetFlash('error', 'Data pengajuan tidak valid.');
            interaksiRedirect('klaim.php');
        }

        $note = trim($rawNote);
        $noteLength = interaksiTextLength($note);
        if ($noteLength === null || $noteLength > 2000) {
            interaksiSetFlash('error', 'Keterangan maksimal 2.000 karakter.');
            interaksiRedirect('klaim.php?laporan_id=' . $reportId);
        }
        $noteToSave = $note !== '' ? $note : null;
        $foundLocation = trim($rawFoundLocation);
        $foundLocationLength = interaksiTextLength($foundLocation);
        if ($foundLocationLength === null || $foundLocationLength > 255) {
            interaksiSetFlash('error', 'Lokasi barang ditemukan maksimal 255 karakter.');
            interaksiRedirect('klaim.php?laporan_id=' . $reportId);
        }
        $foundLocationToSave = $foundLocation !== '' ? $foundLocation : null;

        $foundAtToSave = null;
        if ($rawFoundAt !== '') {
            $timezone = new DateTimeZone('Asia/Makassar');
            $foundAt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $rawFoundAt, $timezone);
            $dateErrors = DateTimeImmutable::getLastErrors();
            if (
                !$foundAt
                || $foundAt->format('Y-m-d\TH:i') !== $rawFoundAt
                || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            ) {
                interaksiSetFlash('error', 'Waktu barang ditemukan tidak valid.');
                interaksiRedirect('klaim.php?laporan_id=' . $reportId);
            }
            $foundAtToSave = $foundAt->format('Y-m-d H:i:s');
        }

        if (!$koneksi->begin_transaction()) {
            interaksiDatabaseError('Memulai penyimpanan klaim', $koneksi->error);
        }
        $reportStatement = $koneksi->prepare(
            "SELECT user_id, nama_barang, jenis_laporan
             FROM laporan_barang
             WHERE id = ? AND status = 'Aktif'
             FOR UPDATE"
        );
        if (!$reportStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan laporan klaim', $koneksi->error);
        }
        if (
            !$reportStatement->bind_param('i', $reportId)
            || !$reportStatement->execute()
            || !$reportStatement->store_result()
        ) {
            $detailError = $reportStatement->error;
            $reportStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Memeriksa laporan klaim', $detailError);
        }
        if ($reportStatement->num_rows !== 1) {
            $reportStatement->close();
            $koneksi->rollback();
            interaksiSetFlash('error', 'Laporan tidak tersedia untuk diklaim.');
            interaksiRedirect('klaim.php');
        }
        if (
            !$reportStatement->bind_result($ownerId, $itemName, $reportType)
            || !$reportStatement->fetch()
        ) {
            $detailError = $reportStatement->error;
            $reportStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Membaca laporan klaim', $detailError);
        }
        $reportStatement->close();
        $ownerId = (int) $ownerId;
        $reportType = (string) $reportType;
        if (
            !in_array($reportType, ['Temuan', 'Kehilangan'], true)
            || ($applicationMode === 'legacy' && $reportType !== 'Temuan')
        ) {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Jenis laporan ini belum dapat menerima pengajuan.');
            interaksiRedirect('klaim.php');
        }

        if ($ownerId === $userId) {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Anda tidak dapat mengajukan respons pada laporan milik sendiri.');
            interaksiRedirect('klaim.php?laporan_id=' . $reportId);
        }

        $existingStatement = $koneksi->prepare(
            "SELECT id
             FROM klaim_barang
             WHERE laporan_barang_id = ?
               AND pengklaim_user_id = ?
               AND status IN ('Menunggu', 'Diterima')"
        );
        if (!$existingStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan pemeriksaan klaim sebelumnya', $koneksi->error);
        }
        if (
            !$existingStatement->bind_param('ii', $reportId, $userId)
            || !$existingStatement->execute()
            || !$existingStatement->store_result()
        ) {
            $detailError = $existingStatement->error;
            $existingStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Memeriksa klaim sebelumnya', $detailError);
        }
        $hasPendingClaim = $existingStatement->num_rows > 0;
        $existingStatement->close();
        if ($hasPendingClaim) {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Anda sudah memiliki klaim yang menunggu atau diterima untuk laporan ini.');
            interaksiRedirect('klaim.php?laporan_id=' . $reportId);
        }

        $applicationType = $reportType === 'Kehilangan'
            ? 'respons_kehilangan'
            : 'klaim_temuan';
        $storedFoundLocation = $reportType === 'Kehilangan' ? $foundLocationToSave : null;
        $storedFoundAt = $reportType === 'Kehilangan' ? $foundAtToSave : null;
        $insertStatement = $applicationMode === 'dual'
            ? $koneksi->prepare(
                "INSERT INTO klaim_barang (
                    laporan_barang_id, pengklaim_user_id, pemilik_user_id, jenis_pengajuan,
                    status, catatan_pengklaim, lokasi_ditemukan, waktu_ditemukan
                 ) VALUES (?, ?, ?, ?, 'Menunggu', ?, ?, ?)"
            )
            : $koneksi->prepare(
                "INSERT INTO klaim_barang (
                    laporan_barang_id, pengklaim_user_id, pemilik_user_id, status, catatan_pengklaim
                 ) VALUES (?, ?, ?, 'Menunggu', ?)"
            );
        if (!$insertStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan penyimpanan klaim', $koneksi->error);
        }
        $insertReady = $applicationMode === 'dual'
            ? $insertStatement->bind_param(
                'iiissss',
                $reportId,
                $userId,
                $ownerId,
                $applicationType,
                $noteToSave,
                $storedFoundLocation,
                $storedFoundAt
            )
            : $insertStatement->bind_param('iiis', $reportId, $userId, $ownerId, $noteToSave);
        if (!$insertReady || !$insertStatement->execute()) {
            $detailError = $insertStatement->error;
            $insertStatement->close();
            $koneksi->rollback();
            error_log('Interaksi Pengguna - Menyimpan klaim: ' . $detailError);
            http_response_code(500);
            exit('Klaim belum dapat dikirim. Pastikan laporan masih aktif lalu coba kembali.');
        }
        $claimId = (int) $insertStatement->insert_id;
        $insertStatement->close();

        if (!interaksiAddNotification(
            $koneksi,
            $ownerId,
            $claimId,
            $reportType === 'Kehilangan' ? 'respons_baru' : 'klaim_baru',
            $reportType === 'Kehilangan' ? 'Respons penemuan barang baru' : 'Klaim baru',
            $reportType === 'Kehilangan'
                ? 'Seseorang melaporkan telah menemukan barang pada laporan "' . (string) $itemName . '".'
                : 'Seseorang mengajukan klaim untuk laporan temuan "' . (string) $itemName . '".'
        )) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan notifikasi pengajuan baru', 'Penyimpanan notifikasi gagal.');
        }
        if (!$koneksi->commit()) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyelesaikan penyimpanan klaim', $koneksi->error);
        }

        interaksiSetFlash(
            'success',
            $reportType === 'Kehilangan'
                ? 'Respons berhasil dikirim dan menunggu pemeriksaan pemilik laporan.'
                : 'Klaim berhasil dikirim dan menunggu pemeriksaan pemilik laporan.'
        );
        interaksiRedirect('klaim.php?laporan_id=' . $reportId);
    }

    if ($action === 'batalkan') {
        $claimId = interaksiPositiveId($_POST['klaim_id'] ?? null);
        if ($claimId === false) {
            http_response_code(400);
            interaksiSetFlash('error', 'Klaim yang akan dibatalkan tidak valid.');
            interaksiRedirect('klaim.php');
        }

        if (!$koneksi->begin_transaction()) {
            interaksiDatabaseError('Memulai pembatalan klaim', $koneksi->error);
        }
        $claimStatement = $koneksi->prepare(
            "SELECT k.laporan_barang_id, k.pemilik_user_id, lb.user_id, lb.nama_barang,
                    lb.jenis_laporan
             FROM klaim_barang AS k
             INNER JOIN laporan_barang AS lb ON lb.id = k.laporan_barang_id
             WHERE k.id = ? AND k.pengklaim_user_id = ? AND k.status = 'Menunggu'
             FOR UPDATE"
        );
        if (!$claimStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan pemeriksaan klaim yang dibatalkan', $koneksi->error);
        }
        if (
            !$claimStatement->bind_param('ii', $claimId, $userId)
            || !$claimStatement->execute()
            || !$claimStatement->store_result()
        ) {
            $detailError = $claimStatement->error;
            $claimStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Memeriksa klaim yang dibatalkan', $detailError);
        }
        if ($claimStatement->num_rows !== 1) {
            $claimStatement->close();
            $koneksi->rollback();
            interaksiSetFlash('error', 'Klaim tidak ditemukan, bukan milik Anda, atau tidak lagi berstatus Menunggu.');
            interaksiRedirect('klaim.php');
        }
        if (
            !$claimStatement->bind_result(
                $reportId,
                $claimOwnerId,
                $reportOwnerId,
                $itemName,
                $reportType
            )
            || !$claimStatement->fetch()
        ) {
            $detailError = $claimStatement->error;
            $claimStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Membaca pemilik klaim', $detailError);
        }
        $claimStatement->close();
        if ((int) $claimOwnerId !== (int) $reportOwnerId) {
            $koneksi->rollback();
            interaksiDatabaseError('Memverifikasi pemilik klaim', 'Pemilik klaim tidak sesuai dengan pemilik laporan.');
        }
        $reportId = (int) $reportId;
        $ownerId = (int) $reportOwnerId;
        $reportType = (string) $reportType;

        $cancelStatement = $koneksi->prepare(
            "UPDATE klaim_barang
             SET status = 'Dibatalkan'
             WHERE id = ? AND pengklaim_user_id = ? AND status = 'Menunggu'"
        );
        if (!$cancelStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan pembatalan klaim', $koneksi->error);
        }
        if (
            !$cancelStatement->bind_param('ii', $claimId, $userId)
            || !$cancelStatement->execute()
        ) {
            $detailError = $cancelStatement->error;
            $cancelStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Membatalkan klaim', $detailError);
        }
        $changedRows = $cancelStatement->affected_rows;
        $cancelStatement->close();
        if ($changedRows !== 1) {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Klaim tidak ditemukan, bukan milik Anda, atau tidak lagi berstatus Menunggu.');
            interaksiRedirect('klaim.php');
        }
        if (!interaksiAddNotification(
            $koneksi,
            $ownerId,
            $claimId,
            $reportType === 'Kehilangan' ? 'respons_dibatalkan' : 'klaim_dibatalkan',
            $reportType === 'Kehilangan' ? 'Respons dibatalkan' : 'Klaim dibatalkan',
            $reportType === 'Kehilangan'
                ? 'Pengaju membatalkan respons pada laporan "' . (string) $itemName . '".'
                : 'Pengaju membatalkan klaim untuk laporan "' . (string) $itemName . '".'
        )) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan notifikasi pembatalan klaim', 'Penyimpanan notifikasi gagal.');
        }
        if (!$koneksi->commit()) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyelesaikan pembatalan klaim', $koneksi->error);
        }

        interaksiSetFlash(
            'success',
            $reportType === 'Kehilangan'
                ? 'Respons berhasil dibatalkan.'
                : 'Klaim berhasil dibatalkan.'
        );
        interaksiRedirect('klaim.php?laporan_id=' . $reportId);
    }

    if ($action === 'keputusan') {
        $claimId = interaksiPositiveId($_POST['klaim_id'] ?? null);
        $decision = $_POST['keputusan'] ?? '';
        $newStatus = match ($decision) {
            'terima' => 'Diterima',
            'tolak' => 'Ditolak',
            default => '',
        };
        if ($claimId === false || $newStatus === '') {
            http_response_code(400);
            interaksiSetFlash('error', 'Keputusan klaim tidak valid.');
            interaksiRedirect('klaim.php');
        }

        $claimStatement = $koneksi->prepare(
            "SELECT k.laporan_barang_id, k.pengklaim_user_id, lb.nama_barang,
                    lb.jenis_laporan
             FROM klaim_barang AS k
             INNER JOIN laporan_barang AS lb ON lb.id = k.laporan_barang_id
             WHERE k.id = ? AND k.pemilik_user_id = ? AND k.status = 'Menunggu'"
        );
        if (!$claimStatement) {
            interaksiDatabaseError('Menyiapkan keputusan klaim', $koneksi->error);
        }
        if (
            !$claimStatement->bind_param('ii', $claimId, $userId)
            || !$claimStatement->execute()
            || !$claimStatement->store_result()
        ) {
            interaksiDatabaseError('Memeriksa hak keputusan klaim', $claimStatement->error);
        }
        if ($claimStatement->num_rows !== 1) {
            $claimStatement->close();
            interaksiSetFlash('error', 'Klaim tidak ditemukan, bukan milik laporan Anda, atau sudah diputuskan.');
            interaksiRedirect('klaim.php');
        }
        if (
            !$claimStatement->bind_result($reportId, $claimantId, $itemName, $reportType)
            || !$claimStatement->fetch()
        ) {
            interaksiDatabaseError('Membaca klaim', $claimStatement->error);
        }
        $claimStatement->close();
        $reportId = (int) $reportId;
        $claimantId = (int) $claimantId;
        $reportType = (string) $reportType;

        if (!$koneksi->begin_transaction()) {
            interaksiDatabaseError('Memulai keputusan klaim', $koneksi->error);
        }
        $updateStatement = $koneksi->prepare(
            "UPDATE klaim_barang
             SET status = ?
             WHERE id = ? AND pemilik_user_id = ? AND status = 'Menunggu'"
        );
        if (!$updateStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan pembaruan klaim', $koneksi->error);
        }
        if (
            !$updateStatement->bind_param('sii', $newStatus, $claimId, $userId)
            || !$updateStatement->execute()
        ) {
            $detailError = $updateStatement->error;
            $errorNumber = $updateStatement->errno;
            $updateStatement->close();
            $koneksi->rollback();
            if ($errorNumber === 1644 || $errorNumber === 1062) {
                interaksiSetFlash('error', 'Klaim tidak dapat diterima. Laporan mungkin tidak aktif atau klaim lain sudah diterima.');
                interaksiRedirect('klaim.php?laporan_id=' . $reportId);
            }
            interaksiDatabaseError('Memperbarui keputusan klaim', $detailError);
        }
        $changedRows = $updateStatement->affected_rows;
        $updateStatement->close();
        if ($changedRows !== 1) {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Klaim telah diputuskan oleh permintaan lain.');
            interaksiRedirect('klaim.php?laporan_id=' . $reportId);
        }

        if ($newStatus === 'Diterima') {
            $reportStatusStatement = $koneksi->prepare(
                "UPDATE laporan_barang
                 SET status = 'Diproses'
                 WHERE id = ? AND jenis_laporan = ? AND status = 'Aktif'"
            );
            if (!$reportStatusStatement) {
                $koneksi->rollback();
                interaksiDatabaseError('Menyiapkan status laporan yang diproses', $koneksi->error);
            }
            if (
                !$reportStatusStatement->bind_param('is', $reportId, $reportType)
                || !$reportStatusStatement->execute()
            ) {
                $detailError = $reportStatusStatement->error;
                $reportStatusStatement->close();
                $koneksi->rollback();
                interaksiDatabaseError('Memperbarui status laporan yang diproses', $detailError);
            }
            $reportStatusChanged = $reportStatusStatement->affected_rows === 1;
            $reportStatusStatement->close();
            if (!$reportStatusChanged) {
                $koneksi->rollback();
                interaksiSetFlash('error', 'Laporan tidak lagi Aktif sehingga klaim tidak dapat diterima.');
                interaksiRedirect('klaim.php?laporan_id=' . $reportId);
            }
        }

        $isLostResponse = $reportType === 'Kehilangan';
        $applicationLabel = $isLostResponse ? 'respons penemuan' : 'klaim';
        $decisionText = $newStatus === 'Diterima' ? 'diterima' : 'ditolak';
        if (!interaksiAddNotification(
            $koneksi,
            $claimantId,
            $claimId,
            $isLostResponse ? 'keputusan_respons' : 'keputusan_klaim',
            $isLostResponse ? 'Keputusan respons' : 'Keputusan klaim',
            'Pengajuan ' . $applicationLabel . ' Anda untuk laporan "' . (string) $itemName . '" telah ' . $decisionText . '.'
        )) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan notifikasi keputusan klaim', 'Penyimpanan notifikasi gagal.');
        }
        if ($newStatus === 'Diterima') {
            $otherClaimsStatement = $koneksi->prepare(
                "SELECT id, pengklaim_user_id
                 FROM klaim_barang
                 WHERE laporan_barang_id = ? AND id <> ? AND status = 'Menunggu'
                 ORDER BY id
                 FOR UPDATE"
            );
            if (!$otherClaimsStatement) {
                $koneksi->rollback();
                interaksiDatabaseError('Menyiapkan klaim lain yang menunggu', $koneksi->error);
            }
            if (
                !$otherClaimsStatement->bind_param('ii', $reportId, $claimId)
                || !$otherClaimsStatement->execute()
                || !$otherClaimsStatement->bind_result($otherClaimId, $otherClaimantId)
            ) {
                $koneksi->rollback();
                interaksiDatabaseError('Mengambil klaim lain yang menunggu', $otherClaimsStatement->error);
            }
            $otherClaims = [];
            while ($otherClaimsStatement->fetch()) {
                $otherClaims[] = [
                    'id' => (int) $otherClaimId,
                    'pengklaim_id' => (int) $otherClaimantId,
                ];
            }
            $otherClaimsStatement->close();

            if ($otherClaims !== []) {
                $rejectOthersStatement = $koneksi->prepare(
                    "UPDATE klaim_barang
                     SET status = 'Ditolak'
                     WHERE laporan_barang_id = ? AND id <> ? AND status = 'Menunggu'"
                );
                if (!$rejectOthersStatement) {
                    $koneksi->rollback();
                    interaksiDatabaseError('Menyiapkan penutupan klaim lain', $koneksi->error);
                }
                if (
                    !$rejectOthersStatement->bind_param('ii', $reportId, $claimId)
                    || !$rejectOthersStatement->execute()
                ) {
                    $detailError = $rejectOthersStatement->error;
                    $rejectOthersStatement->close();
                    $koneksi->rollback();
                    interaksiDatabaseError('Menutup klaim lain yang menunggu', $detailError);
                }
                $rejectOthersStatement->close();

                foreach ($otherClaims as $otherClaim) {
                    if (!interaksiAddNotification(
                        $koneksi,
                        $otherClaim['pengklaim_id'],
                        $otherClaim['id'],
                        $isLostResponse ? 'keputusan_respons' : 'keputusan_klaim',
                        $isLostResponse ? 'Keputusan respons' : 'Keputusan klaim',
                        'Pengajuan ' . $applicationLabel . ' Anda ditolak karena pengajuan lain untuk laporan "' . (string) $itemName . '" telah diterima.'
                    )) {
                        $koneksi->rollback();
                        interaksiDatabaseError('Menyimpan notifikasi penutupan klaim', 'Penyimpanan notifikasi gagal.');
                    }
                }
            }
        }
        if (!$koneksi->commit()) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyelesaikan keputusan klaim', $koneksi->error);
        }

        interaksiSetFlash(
            'success',
            $isLostResponse
                ? 'Keputusan respons berhasil disimpan.'
                : 'Keputusan klaim berhasil disimpan.'
        );
        interaksiRedirect('klaim.php?laporan_id=' . $reportId);
    }

    http_response_code(400);
    interaksiSetFlash('error', 'Tindakan klaim tidak dikenali.');
    interaksiRedirect('klaim.php');
}

$flash = interaksiTakeFlash();
$claims = [];
$report = null;
$myClaim = null;
$isOwner = false;
$reportId = null;
$pageError = '';
$rawReportId = $_GET['laporan_id'] ?? null;

if ($rawReportId !== null) {
    $reportId = interaksiPositiveId($rawReportId);
    if ($reportId === false) {
        http_response_code(400);
        $pageError = 'ID laporan tidak valid.';
    } else {
        $reportStatement = $koneksi->prepare(
            'SELECT id, user_id, nama_barang, jenis_laporan, kategori, status
             FROM laporan_barang
             WHERE id = ?'
        );
        if (!$reportStatement) {
            interaksiDatabaseError('Menyiapkan detail laporan klaim', $koneksi->error);
        }
        if (
            !$reportStatement->bind_param('i', $reportId)
            || !$reportStatement->execute()
            || !$reportStatement->store_result()
        ) {
            interaksiDatabaseError('Mengambil detail laporan klaim', $reportStatement->error);
        }
        if ($reportStatement->num_rows !== 1) {
            $reportStatement->close();
            http_response_code(404);
            $pageError = 'Laporan tidak ditemukan.';
        } elseif (
            !$reportStatement->bind_result($foundReportId, $ownerId, $reportName, $reportType, $reportCategory, $reportStatus)
            || !$reportStatement->fetch()
        ) {
            interaksiDatabaseError('Membaca detail laporan klaim', $reportStatement->error);
        } else {
            $report = [
                'id' => (int) $foundReportId,
                'pemilik_id' => (int) $ownerId,
                'nama_barang' => (string) $reportName,
                'jenis_laporan' => (string) $reportType,
                'kategori' => (string) $reportCategory,
                'status' => (string) $reportStatus,
            ];
            $isOwner = $report['pemilik_id'] === $userId;
            $reportStatement->close();

            if ($isOwner) {
                $claimsQuery = $applicationMode === 'dual'
                    ? 'SELECT k.id, k.pengklaim_user_id, pengaju.username, k.status,
                              k.catatan_pengklaim, k.dibuat_pada,
                              k.lokasi_ditemukan, k.waktu_ditemukan
                       FROM klaim_barang AS k
                       INNER JOIN login AS pengaju ON pengaju.id = k.pengklaim_user_id
                       WHERE k.laporan_barang_id = ? AND k.pemilik_user_id = ?
                       ORDER BY k.dibuat_pada DESC, k.id DESC'
                    : 'SELECT k.id, k.pengklaim_user_id, pengaju.username, k.status,
                              k.catatan_pengklaim, k.dibuat_pada
                       FROM klaim_barang AS k
                       INNER JOIN login AS pengaju ON pengaju.id = k.pengklaim_user_id
                       WHERE k.laporan_barang_id = ? AND k.pemilik_user_id = ?
                       ORDER BY k.dibuat_pada DESC, k.id DESC';
                $claimsStatement = $koneksi->prepare($claimsQuery);
                if (!$claimsStatement) {
                    interaksiDatabaseError('Menyiapkan daftar klaim', $koneksi->error);
                }
                if (!$claimsStatement->bind_param('ii', $reportId, $userId) || !$claimsStatement->execute()) {
                    interaksiDatabaseError('Mengambil daftar klaim', $claimsStatement->error);
                }
                $claimsBound = $applicationMode === 'dual'
                    ? $claimsStatement->bind_result(
                        $claimId,
                        $claimantId,
                        $claimUsername,
                        $claimStatus,
                        $claimNote,
                        $claimDate,
                        $foundLocation,
                        $foundAt
                    )
                    : $claimsStatement->bind_result(
                        $claimId,
                        $claimantId,
                        $claimUsername,
                        $claimStatus,
                        $claimNote,
                        $claimDate
                    );
                if (!$claimsBound) {
                    interaksiDatabaseError('Mengambil daftar klaim', $claimsStatement->error);
                }
                while ($claimsStatement->fetch()) {
                    $claims[] = [
                        'id' => (int) $claimId,
                        'pengklaim_id' => (int) $claimantId,
                        'username_pengaju' => (string) $claimUsername,
                        'status' => (string) $claimStatus,
                        'catatan' => (string) ($claimNote ?? ''),
                        'dibuat_pada' => (string) $claimDate,
                        'lokasi_ditemukan' => $applicationMode === 'dual'
                            ? (string) ($foundLocation ?? '')
                            : '',
                        'waktu_ditemukan' => $applicationMode === 'dual'
                            ? (string) ($foundAt ?? '')
                            : '',
                    ];
                }
                $claimsStatement->close();
            } elseif ($report['status'] !== 'Aktif' || ($applicationMode === 'legacy' && $report['jenis_laporan'] !== 'Temuan')) {
                http_response_code(404);
                $pageError = 'Laporan tidak tersedia untuk menerima pengajuan.';
            } else {
                $myClaimQuery = $applicationMode === 'dual'
                    ? 'SELECT id, status, catatan_pengklaim, dibuat_pada,
                              lokasi_ditemukan, waktu_ditemukan
                       FROM klaim_barang
                       WHERE laporan_barang_id = ? AND pengklaim_user_id = ?
                       ORDER BY id DESC
                       LIMIT 1'
                    : 'SELECT id, status, catatan_pengklaim, dibuat_pada
                       FROM klaim_barang
                       WHERE laporan_barang_id = ? AND pengklaim_user_id = ?
                       ORDER BY id DESC
                       LIMIT 1';
                $myClaimStatement = $koneksi->prepare($myClaimQuery);
                if (!$myClaimStatement) {
                    interaksiDatabaseError('Menyiapkan status klaim Anda', $koneksi->error);
                }
                if (
                    !$myClaimStatement->bind_param('ii', $reportId, $userId)
                    || !$myClaimStatement->execute()
                    || !$myClaimStatement->store_result()
                ) {
                    interaksiDatabaseError('Mengambil status klaim Anda', $myClaimStatement->error);
                }
                if ($myClaimStatement->num_rows === 1) {
                    $myClaimBound = $applicationMode === 'dual'
                        ? $myClaimStatement->bind_result(
                            $myClaimId,
                            $myClaimStatus,
                            $myClaimNote,
                            $myClaimDate,
                            $myFoundLocation,
                            $myFoundAt
                        )
                        : $myClaimStatement->bind_result(
                            $myClaimId,
                            $myClaimStatus,
                            $myClaimNote,
                            $myClaimDate
                        );
                    if (!$myClaimBound || !$myClaimStatement->fetch()) {
                        interaksiDatabaseError('Membaca status klaim Anda', $myClaimStatement->error);
                    }
                    $myClaim = [
                        'id' => (int) $myClaimId,
                        'status' => (string) $myClaimStatus,
                        'catatan' => (string) ($myClaimNote ?? ''),
                        'dibuat_pada' => (string) $myClaimDate,
                        'lokasi_ditemukan' => $applicationMode === 'dual'
                            ? (string) ($myFoundLocation ?? '')
                            : '',
                        'waktu_ditemukan' => $applicationMode === 'dual'
                            ? (string) ($myFoundAt ?? '')
                            : '',
                    ];
                }
                $myClaimStatement->close();
            }
        }
    }
} else {
    $myClaimsQuery = $applicationMode === 'dual'
        ? 'SELECT k.id, k.status, k.dibuat_pada, k.catatan_pengklaim,
                  lb.id, lb.nama_barang, lb.kategori, lb.jenis_laporan,
                  k.lokasi_ditemukan, k.waktu_ditemukan
           FROM klaim_barang AS k
           INNER JOIN laporan_barang AS lb ON lb.id = k.laporan_barang_id
           WHERE k.pengklaim_user_id = ?
           ORDER BY k.dibuat_pada DESC, k.id DESC'
        : 'SELECT k.id, k.status, k.dibuat_pada, k.catatan_pengklaim,
                  lb.id, lb.nama_barang, lb.kategori, lb.jenis_laporan
           FROM klaim_barang AS k
           INNER JOIN laporan_barang AS lb ON lb.id = k.laporan_barang_id
           WHERE k.pengklaim_user_id = ?
           ORDER BY k.dibuat_pada DESC, k.id DESC';
    $myClaimsStatement = $koneksi->prepare($myClaimsQuery);
    if (!$myClaimsStatement) {
        interaksiDatabaseError('Menyiapkan klaim saya', $koneksi->error);
    }
    if (!$myClaimsStatement->bind_param('i', $userId) || !$myClaimsStatement->execute()) {
        interaksiDatabaseError('Mengambil klaim saya', $myClaimsStatement->error);
    }
    $myClaimsBound = $applicationMode === 'dual'
        ? $myClaimsStatement->bind_result(
            $claimId,
            $claimStatus,
            $claimDate,
            $claimNote,
            $linkedReportId,
            $itemName,
            $itemCategory,
            $linkedReportType,
            $foundLocation,
            $foundAt
        )
        : $myClaimsStatement->bind_result(
            $claimId,
            $claimStatus,
            $claimDate,
            $claimNote,
            $linkedReportId,
            $itemName,
            $itemCategory,
            $linkedReportType
        );
    if (!$myClaimsBound) {
        interaksiDatabaseError('Mengambil klaim saya', $myClaimsStatement->error);
    }
    while ($myClaimsStatement->fetch()) {
        $claims[] = [
            'id' => (int) $claimId,
            'status' => (string) $claimStatus,
            'dibuat_pada' => (string) $claimDate,
            'catatan' => (string) ($claimNote ?? ''),
            'laporan_id' => (int) $linkedReportId,
            'nama_barang' => (string) $itemName,
            'kategori' => (string) $itemCategory,
            'jenis_laporan' => (string) $linkedReportType,
            'lokasi_ditemukan' => $applicationMode === 'dual'
                ? (string) ($foundLocation ?? '')
                : '',
            'waktu_ditemukan' => $applicationMode === 'dual'
                ? (string) ($foundAt ?? '')
                : '',
        ];
    }
    $myClaimsStatement->close();
}

function klaimFormatDate(string $date): string
{
    $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date);
    return $parsedDate ? $parsedDate->format('d/m/Y H:i') : $date;
}
$activeUserNav = 'klaim';
$activeUserTopbar = '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Pengajuan Barang - Nekoora Find</title>
  <link rel="stylesheet" href="css/beranda-user.css?v=brand-identity-20261128-1">
  <link rel="stylesheet" href="css/interaksi.css?v=interaksi-20261126-1">
  <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
</head>

<body class="user-home interaction-page">
  <?php include __DIR__ . '/user_layout_sidebar.php'; ?>

  <main class="user-main interaction-main">

    <?php include __DIR__ . '/user_layout_topbar.php'; ?>

    <?php if ($rawReportId !== null): ?>
      <a class="interaction-back" href="<?= interaksiEscape($returnTo) ?>">&larr; Kembali</a>
    <?php endif; ?>

    <header class="interaction-heading">
      <p class="user-eyebrow">NEKOORA FIND</p>
      <h1>
        <?php if ($report !== null && $isOwner): ?>
          Pengajuan atas laporan Anda
        <?php elseif ($report !== null && $report['jenis_laporan'] === 'Kehilangan'): ?>
          Saya Menemukan Barang Ini
        <?php elseif ($report !== null): ?>
          Ajukan Klaim
        <?php else: ?>
          Pengajuan Saya
        <?php endif; ?>
      </h1>
      <p>Gunakan informasi yang aman dan jaga kerahasiaan data pribadi.</p>
    </header>

    <?php if ($flash !== null): ?>
      <p class="interaction-alert interaction-alert-<?= interaksiEscape($flash['type']) ?>" role="status"><?= interaksiEscape($flash['message']) ?></p>
    <?php endif; ?>
    <?php if ($pageError !== ''): ?>
      <p class="interaction-alert interaction-alert-error" role="alert"><?= interaksiEscape($pageError) ?></p>
    <?php elseif ($report !== null): ?>
      <section class="interaction-card">
        <div class="interaction-card-heading">
          <div>
            <p class="interaction-kicker">
              <?= $report['jenis_laporan'] === 'Kehilangan' ? 'RESPONS ATAS LAPORAN' : 'KLAIM ATAS LAPORAN' ?>
              <?= interaksiEscape($report['jenis_laporan']) ?>
            </p>
            <h2><?= interaksiEscape($report['nama_barang']) ?></h2>
          </div>
          <span class="interaction-status"><?= interaksiEscape($report['status']) ?></span>
        </div>
        <p class="interaction-muted">Kategori: <?= interaksiEscape($report['kategori']) ?></p>

        <?php if ($isOwner): ?>
          <?php if ($claims === []): ?>
            <p>Belum ada pengajuan untuk laporan ini.</p>
          <?php else: ?>
            <div class="interaction-list">
              <?php foreach ($claims as $claim): ?>
                <article class="interaction-list-item">
                  <div class="interaction-card-heading">
                    <h3><?= $report['jenis_laporan'] === 'Kehilangan' ? 'Respons' : 'Klaim' ?> #<?= $claim['id'] ?></h3>
                    <span class="interaction-status"><?= interaksiEscape($claim['status']) ?></span>
                  </div>
                  <p class="interaction-muted">Diajukan <?= interaksiEscape(klaimFormatDate($claim['dibuat_pada'])) ?></p>
                  <p class="interaction-muted">Username pengaju: <?= interaksiEscape($claim['username_pengaju']) ?></p>
                  <?php if ($report['jenis_laporan'] === 'Kehilangan'): ?>
                    <?php if ($claim['lokasi_ditemukan'] !== ''): ?>
                      <p><strong>Lokasi ditemukan:</strong> <?= interaksiEscape($claim['lokasi_ditemukan']) ?></p>
                    <?php endif; ?>
                    <?php if ($claim['waktu_ditemukan'] !== ''): ?>
                      <p><strong>Waktu ditemukan:</strong> <?= interaksiEscape(klaimFormatDate($claim['waktu_ditemukan'])) ?></p>
                    <?php endif; ?>
                  <?php endif; ?>
                  <?php if ($claim['catatan'] !== ''): ?>
                    <p class="interaction-note"><?= nl2br(interaksiEscape($claim['catatan'])) ?></p>
                  <?php endif; ?>
                  <?php if ($claim['status'] === 'Menunggu'): ?>
                    <div class="interaction-actions">
                      <?php if ($report['status'] === 'Aktif'): ?>
                        <form method="post" action="klaim.php?laporan_id=<?= $report['id'] ?>&amp;return_to=<?= rawurlencode($returnTo) ?>">
                          <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
                          <input type="hidden" name="action" value="keputusan">
                          <input type="hidden" name="klaim_id" value="<?= $claim['id'] ?>">
                          <input type="hidden" name="keputusan" value="terima">
                          <button class="interaction-button" type="submit">
                            <?= $report['jenis_laporan'] === 'Kehilangan' ? 'Terima respons' : 'Terima klaim' ?>
                          </button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="klaim.php?laporan_id=<?= $report['id'] ?>&amp;return_to=<?= rawurlencode($returnTo) ?>">
                        <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
                        <input type="hidden" name="action" value="keputusan">
                        <input type="hidden" name="klaim_id" value="<?= $claim['id'] ?>">
                        <input type="hidden" name="keputusan" value="tolak">
                        <button class="interaction-button interaction-button-secondary" type="submit">
                          <?= $report['jenis_laporan'] === 'Kehilangan' ? 'Tolak respons' : 'Tolak klaim' ?>
                        </button>
                      </form>
                    </div>
                  <?php elseif (in_array($claim['status'], ['Diterima', 'Selesai'], true)): ?>
                    <a class="interaction-button interaction-button-link" href="<?= interaksiEscape('interaksi.php?klaim_id=' . (int) $claim['id'] . '&return_to=' . rawurlencode($returnTo)) ?>">Buka percakapan</a>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php elseif ($myClaim !== null && in_array($myClaim['status'], ['Menunggu', 'Diterima', 'Selesai'], true)): ?>
          <p class="interaction-status-message">
            <?= $report['jenis_laporan'] === 'Kehilangan' ? 'Respons Anda' : 'Klaim Anda' ?>
            berstatus <strong><?= interaksiEscape($myClaim['status']) ?></strong>.
          </p>
          <?php if ($myClaim['status'] === 'Menunggu'): ?>
            <p>Pemilik laporan akan memeriksa pengajuan Anda. Anda akan menerima notifikasi setelah ada keputusan.</p>
            <div class="interaction-actions">
              <form method="post" action="klaim.php?laporan_id=<?= $report['id'] ?>&amp;return_to=<?= rawurlencode($returnTo) ?>" onsubmit="return confirm('Batalkan pengajuan ini? Pembatalan tidak dapat dibatalkan.');">
                <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
                <input type="hidden" name="action" value="batalkan">
                <input type="hidden" name="klaim_id" value="<?= $myClaim['id'] ?>">
                <button class="interaction-button interaction-button-secondary" type="submit">
                  <?= $report['jenis_laporan'] === 'Kehilangan' ? 'Batalkan Respons' : 'Batalkan Klaim' ?>
                </button>
              </form>
            </div>
          <?php else: ?>
            <a class="interaction-button interaction-button-link" href="<?= interaksiEscape('interaksi.php?klaim_id=' . (int) $myClaim['id'] . '&return_to=' . rawurlencode($returnTo)) ?>">Buka percakapan dan pengaturan pengembalian</a>
          <?php endif; ?>
          <p class="interaction-muted">
            <?= $report['jenis_laporan'] === 'Kehilangan' ? 'Respons' : 'Klaim' ?> #<?= $myClaim['id'] ?>
            &middot; Diajukan <?= interaksiEscape(klaimFormatDate($myClaim['dibuat_pada'])) ?>
          </p>
          <?php if ($report['jenis_laporan'] === 'Kehilangan' && ($myClaim['lokasi_ditemukan'] ?? '') !== ''): ?>
            <p><strong>Lokasi ditemukan:</strong> <?= interaksiEscape($myClaim['lokasi_ditemukan']) ?></p>
          <?php endif; ?>
          <?php if ($report['jenis_laporan'] === 'Kehilangan' && ($myClaim['waktu_ditemukan'] ?? '') !== ''): ?>
            <p><strong>Waktu ditemukan:</strong> <?= interaksiEscape(klaimFormatDate($myClaim['waktu_ditemukan'])) ?></p>
          <?php endif; ?>
          <?php if ($myClaim['catatan'] !== ''): ?>
            <p class="interaction-note"><?= nl2br(interaksiEscape($myClaim['catatan'])) ?></p>
          <?php endif; ?>
        <?php else: ?>
          <?php if ($myClaim !== null): ?>
            <p class="interaction-status-message">
              <?= $report['jenis_laporan'] === 'Kehilangan' ? 'Respons' : 'Klaim' ?> terakhir #<?= $myClaim['id'] ?>
              berstatus <strong><?= interaksiEscape($myClaim['status']) ?></strong>.
            </p>
            <p>Pengajuan berstatus Ditolak atau Dibatalkan dapat diajukan kembali selama laporan masih Aktif.</p>
            <p class="interaction-muted">Diajukan <?= interaksiEscape(klaimFormatDate($myClaim['dibuat_pada'])) ?></p>
            <?php if ($myClaim['catatan'] !== ''): ?>
              <p class="interaction-note"><?= nl2br(interaksiEscape($myClaim['catatan'])) ?></p>
            <?php endif; ?>
          <?php endif; ?>
          <?php if (
              $report['status'] !== 'Aktif'
              || ($applicationMode === 'legacy' && $report['jenis_laporan'] !== 'Temuan')
          ): ?>
            <p class="interaction-alert interaction-alert-error">Laporan ini tidak tersedia untuk pengajuan.</p>
          <?php elseif ($report['pemilik_id'] === $userId): ?>
            <p>Anda tidak dapat mengajukan respons pada laporan sendiri.</p>
          <?php else: ?>
            <form class="interaction-form" method="post" action="klaim.php?laporan_id=<?= $report['id'] ?>&amp;return_to=<?= rawurlencode($returnTo) ?>">
              <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
              <input type="hidden" name="action" value="ajukan">
              <input type="hidden" name="laporan_id" value="<?= $report['id'] ?>">
              <?php if ($report['jenis_laporan'] === 'Kehilangan'): ?>
                <label for="lokasi_ditemukan">Lokasi barang ditemukan <span class="interaction-optional">(opsional)</span></label>
                <input id="lokasi_ditemukan" name="lokasi_ditemukan" type="text" maxlength="255">
                <label for="waktu_ditemukan">Waktu/tanggal barang ditemukan <span class="interaction-optional">(opsional)</span></label>
                <input id="waktu_ditemukan" name="waktu_ditemukan" type="datetime-local">
                <button class="interaction-button" type="submit">Kirim respons</button>
              <?php else: ?>
                <label for="catatan_pengklaim">Informasi pendukung <span class="interaction-optional">(opsional)</span></label>
                <textarea id="catatan_pengklaim" name="catatan_pengklaim" rows="4" maxlength="2000" placeholder="Jelaskan secara umum mengapa barang ini mungkin milik Anda. Hindari mengungkapkan data pribadi atau ciri rahasia."></textarea>
                <button class="interaction-button" type="submit">Kirim klaim</button>
              <?php endif; ?>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    <?php else: ?>
      <section class="interaction-card">
        <h2>Pengajuan yang Anda ajukan</h2>
        <?php if ($claims === []): ?>
          <p>Anda belum memiliki pengajuan. Buka detail laporan Aktif untuk merespons atau mengajukan klaim.</p>
          <a class="interaction-button interaction-button-link" href="<?= interaksiEscape(interaksiNavigationUrl('cari_barang.php?asal=klaim')) ?>">Cari laporan</a>
        <?php else: ?>
          <div class="interaction-list">
            <?php foreach ($claims as $claim): ?>
              <article class="interaction-list-item">
                <div class="interaction-card-heading">
                  <h3>
                    <?= $claim['jenis_laporan'] === 'Kehilangan' ? 'Respons: ' : 'Klaim: ' ?>
                    <?= interaksiEscape($claim['nama_barang']) ?>
                  </h3>
                  <span class="interaction-status"><?= interaksiEscape($claim['status']) ?></span>
                </div>
                <p class="interaction-muted">
                  <?= $claim['jenis_laporan'] === 'Kehilangan' ? 'Respons' : 'Klaim' ?> #<?= $claim['id'] ?>
                  &middot; <?= interaksiEscape($claim['kategori']) ?>
                  &middot; Diajukan <?= interaksiEscape(klaimFormatDate($claim['dibuat_pada'])) ?>
                </p>
                <?php if ($claim['catatan'] !== ''): ?>
                <p class="interaction-note"><?= nl2br(interaksiEscape($claim['catatan'])) ?></p>
                <?php endif; ?>
                <?php if ($claim['jenis_laporan'] === 'Kehilangan' && ($claim['lokasi_ditemukan'] ?? '') !== ''): ?>
                  <p><strong>Lokasi ditemukan:</strong> <?= interaksiEscape($claim['lokasi_ditemukan']) ?></p>
                <?php endif; ?>
                <?php if ($claim['jenis_laporan'] === 'Kehilangan' && ($claim['waktu_ditemukan'] ?? '') !== ''): ?>
                  <p><strong>Waktu ditemukan:</strong> <?= interaksiEscape(klaimFormatDate($claim['waktu_ditemukan'])) ?></p>
                <?php endif; ?>
                <?php if (in_array($claim['status'], ['Diterima', 'Selesai'], true)): ?>
                  <a class="interaction-button interaction-button-link" href="<?= interaksiEscape('interaksi.php?klaim_id=' . (int) $claim['id'] . '&return_to=' . rawurlencode($returnTo)) ?>">Buka percakapan</a>
                <?php else: ?>
                  <a class="interaction-text-link" href="<?= interaksiEscape(interaksiNavigationUrl('detail_publik.php?id=' . (int) $claim['laporan_id'] . '&asal=klaim')) ?>">Lihat laporan</a>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>

  <footer class="user-footer">
    <p>&copy; <?= date('Y') ?> Nekoora Find</p>
    <p>Membantu barang hilang menemukan jalan pulang.</p>
  </footer>

<script>
  const userNavToggle = document.querySelector('.user-nav-toggle');
  const userSidebar = document.getElementById('user-sidebar');
  const userSidebarBackdrop = document.querySelector('[data-sidebar-backdrop]');

  const aturSidebar = (terbuka) => {
    userSidebar.classList.toggle('is-open', terbuka);
    document.body.classList.toggle('sidebar-open', terbuka);

    userNavToggle.setAttribute(
      'aria-expanded',
      terbuka ? 'true' : 'false'
    );

    userNavToggle.setAttribute(
      'aria-label',
      terbuka ? 'Tutup navigasi' : 'Buka navigasi'
    );
  };

  userNavToggle.addEventListener('click', () => {
    const terbuka =
      userNavToggle.getAttribute('aria-expanded') === 'true';

    aturSidebar(!terbuka);
  });

  userSidebarBackdrop.addEventListener('click', () => {
    aturSidebar(false);
  });

  userSidebar.querySelectorAll('a').forEach((tautan) => {
    tautan.addEventListener('click', () => {
      aturSidebar(false);
    });
  });

  document.addEventListener('keydown', (event) => {
    if (
      event.key === 'Escape' &&
      userNavToggle.getAttribute('aria-expanded') === 'true'
    ) {
      aturSidebar(false);
      userNavToggle.focus();
    }
  });
</script>

</body>
</html>

