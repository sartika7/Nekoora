<?php
include 'Koneksi/koneksi.php';
include __DIR__ . '/interaksi_helpers.php';

$userId = interaksiRequireUser($koneksi);
interaksiRequireReturnSchema($koneksi);
$applicationMode = interaksiApplicationMode($koneksi);
$csrfToken = interaksiCsrfToken();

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

function interaksiLoadClaim(
    mysqli $koneksi,
    int $claimId,
    int $userId,
    bool $lock = false,
    string $applicationMode = 'legacy'
): ?array
{
    $lockClause = $lock ? ' FOR UPDATE' : '';
    $applicationTypeSelect = $applicationMode === 'dual'
        ? 'k.jenis_pengajuan'
        : "'klaim_temuan'";
    $reportTypeCondition = $applicationMode === 'dual'
        ? "((k.jenis_pengajuan = 'klaim_temuan' AND lb.jenis_laporan = 'Temuan')
            OR (k.jenis_pengajuan = 'respons_kehilangan' AND lb.jenis_laporan = 'Kehilangan'))"
        : "lb.jenis_laporan = 'Temuan'";
    $statement = $koneksi->prepare(
        'SELECT k.id, k.laporan_barang_id, k.pengklaim_user_id, k.pemilik_user_id,
                k.status, k.konfirmasi_pengklaim_pada, k.konfirmasi_pemilik_pada,
                lb.nama_barang, lb.jenis_laporan, ' . $applicationTypeSelect . '
         FROM klaim_barang AS k
         INNER JOIN laporan_barang AS lb ON lb.id = k.laporan_barang_id
         WHERE k.id = ? AND ' . $reportTypeCondition . '
           AND (k.pengklaim_user_id = ? OR k.pemilik_user_id = ?)'
        . $lockClause
    );
    if (!$statement) {
        interaksiDatabaseError('Menyiapkan akses klaim', $koneksi->error);
    }
    if (
        !$statement->bind_param('iii', $claimId, $userId, $userId)
        || !$statement->execute()
        || !$statement->store_result()
    ) {
        interaksiDatabaseError('Memeriksa akses klaim', $statement->error);
    }
    if ($statement->num_rows !== 1) {
        $statement->close();
        return null;
    }
    if (
        !$statement->bind_result(
            $id,
            $reportId,
            $claimantId,
            $ownerId,
            $status,
            $claimantConfirmedAt,
            $ownerConfirmedAt,
            $itemName,
            $reportType,
            $applicationType
        )
        || !$statement->fetch()
    ) {
        interaksiDatabaseError('Membaca akses klaim', $statement->error);
    }
    $statement->close();

    return [
        'id' => (int) $id,
        'laporan_id' => (int) $reportId,
        'pengklaim_id' => (int) $claimantId,
        'pemilik_id' => (int) $ownerId,
        'status' => (string) $status,
        'konfirmasi_pengklaim_pada' => $claimantConfirmedAt === null ? null : (string) $claimantConfirmedAt,
        'konfirmasi_pemilik_pada' => $ownerConfirmedAt === null ? null : (string) $ownerConfirmedAt,
        'nama_barang' => (string) $itemName,
        'jenis_laporan' => (string) $reportType,
        'jenis_pengajuan' => (string) $applicationType,
    ];
}

function interaksiLoadMeeting(
    mysqli $koneksi,
    int $meetingId,
    int $claimId,
    int $userId,
    string $applicationMode = 'legacy'
): ?array {
    $reportTypeCondition = $applicationMode === 'dual'
        ? "((k.jenis_pengajuan = 'klaim_temuan' AND lb.jenis_laporan = 'Temuan')
            OR (k.jenis_pengajuan = 'respons_kehilangan' AND lb.jenis_laporan = 'Kehilangan'))"
        : "lb.jenis_laporan = 'Temuan'";
    $statement = $koneksi->prepare(
        'SELECT m.id, m.klaim_barang_id, m.pengusul_user_id, m.lokasi_usulan,
                m.waktu_usulan, m.status, m.disetujui_pengklaim_pada,
                m.disetujui_pemilik_pada, k.pengklaim_user_id, k.pemilik_user_id,
                k.status
         FROM pertemuan AS m
         INNER JOIN klaim_barang AS k ON k.id = m.klaim_barang_id
         INNER JOIN laporan_barang AS lb
             ON lb.id = k.laporan_barang_id AND ' . $reportTypeCondition . '
         WHERE m.id = ? AND m.klaim_barang_id = ?
           AND (k.pengklaim_user_id = ? OR k.pemilik_user_id = ?)
         FOR UPDATE'
    );
    if (!$statement) {
        interaksiDatabaseError('Menyiapkan akses usulan pertemuan', $koneksi->error);
    }
    if (
        !$statement->bind_param('iiii', $meetingId, $claimId, $userId, $userId)
        || !$statement->execute()
        || !$statement->store_result()
    ) {
        interaksiDatabaseError('Memeriksa akses usulan pertemuan', $statement->error);
    }
    if ($statement->num_rows !== 1) {
        $statement->close();
        return null;
    }
    if (
        !$statement->bind_result(
            $id,
            $linkedClaimId,
            $proposerId,
            $location,
            $proposedAt,
            $meetingStatus,
            $claimantApprovedAt,
            $ownerApprovedAt,
            $claimantId,
            $ownerId,
            $claimStatus
        )
        || !$statement->fetch()
    ) {
        interaksiDatabaseError('Membaca usulan pertemuan', $statement->error);
    }
    $statement->close();

    return [
        'id' => (int) $id,
        'klaim_id' => (int) $linkedClaimId,
        'pengusul_id' => (int) $proposerId,
        'lokasi' => (string) $location,
        'waktu' => (string) $proposedAt,
        'status' => (string) $meetingStatus,
        'disetujui_pengklaim_pada' => $claimantApprovedAt === null ? null : (string) $claimantApprovedAt,
        'disetujui_pemilik_pada' => $ownerApprovedAt === null ? null : (string) $ownerApprovedAt,
        'pengklaim_id' => (int) $claimantId,
        'pemilik_id' => (int) $ownerId,
        'status_klaim' => (string) $claimStatus,
    ];
}

function interaksiFormatDateTime(string $value): string
{
    $timezone = new DateTimeZone('Asia/Makassar');
    $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, $timezone);
    return $parsed ? $parsed->format('d/m/Y H:i') : $value;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!interaksiCsrfValid()) {
        http_response_code(400);
        exit('Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.');
    }

    $claimId = interaksiPositiveId($_POST['klaim_id'] ?? null);
    $action = $_POST['action'] ?? '';
    if ($claimId === false || !is_string($action)) {
        http_response_code(400);
        exit('Permintaan interaksi tidak valid.');
    }

    $redirectUrl = 'interaksi.php?klaim_id=' . $claimId;
    $returnTo = interaksiNavigationContext('klaim.php');
    $redirectUrl .= '&return_to=' . rawurlencode($returnTo);

    if ($action === 'tandai_pesan_dibaca') {
        $returnCursor = interaksiParseMessageCursor(
            $_GET['before_at'] ?? null,
            $_GET['before_id'] ?? null
        );
        if ($returnCursor === false) {
            http_response_code(400);
            exit('Penanda riwayat pesan tidak valid.');
        }
        if ($returnCursor !== null) {
            $redirectUrl .= '&before_at=' . rawurlencode($returnCursor['created_at'])
                . '&before_id=' . $returnCursor['id'];
        }

        if (!$koneksi->begin_transaction()) {
            interaksiDatabaseError('Memulai penandaan pesan dibaca', $koneksi->error);
        }
        $claim = interaksiLoadClaim($koneksi, $claimId, $userId, true, $applicationMode);
        if ($claim === null) {
            $koneksi->rollback();
            http_response_code(404);
            exit('Klaim tidak ditemukan.');
        }
        if ($claim['status'] !== 'Diterima') {
            $koneksi->rollback();
            interaksiRedirect($redirectUrl);
        }

        $senderId = $claim['pengklaim_id'] === $userId
            ? $claim['pemilik_id']
            : $claim['pengklaim_id'];
        $readStatement = $koneksi->prepare(
            'UPDATE pesan
             SET dibaca_pada = CURRENT_TIMESTAMP
             WHERE klaim_barang_id = ?
               AND penerima_user_id = ?
               AND pengirim_user_id = ?
               AND dibaca_pada IS NULL'
        );
        if (!$readStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan status baca pesan', $koneksi->error);
        }
        if (
            !$readStatement->bind_param('iii', $claimId, $userId, $senderId)
            || !$readStatement->execute()
        ) {
            $detailError = $readStatement->error;
            $readStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Menandai pesan sebagai dibaca', $detailError);
        }
        $readStatement->close();
        if (!$koneksi->commit()) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyelesaikan penandaan pesan dibaca', $koneksi->error);
        }
        interaksiRedirect($redirectUrl);
    }

    if ($action === 'kirim_pesan') {
        $rawMessage = $_POST['isi'] ?? '';
        if (!is_string($rawMessage)) {
            http_response_code(400);
            interaksiSetFlash('error', 'Isi pesan tidak valid.');
            interaksiRedirect($redirectUrl);
        }
        $message = trim($rawMessage);
        $messageLength = interaksiTextLength($message);
        if ($message === '' || $messageLength === null || $messageLength > 4000) {
            interaksiSetFlash('error', 'Pesan wajib diisi dan maksimal 4.000 karakter.');
            interaksiRedirect($redirectUrl);
        }
        if (!$koneksi->begin_transaction()) {
            interaksiDatabaseError('Memulai pengiriman pesan', $koneksi->error);
        }
        $claim = interaksiLoadClaim($koneksi, $claimId, $userId, true, $applicationMode);
        if ($claim === null) {
            $koneksi->rollback();
            http_response_code(404);
            exit('Klaim tidak ditemukan.');
        }
        if ($claim['status'] !== 'Diterima') {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Pesan hanya dapat dikirim pada klaim yang diterima dan belum selesai.');
            interaksiRedirect($redirectUrl);
        }
        if (!interaksiConsumeMessageIdempotencyToken(
            $_POST['idempotency_token'] ?? null,
            $claimId,
            $userId
        )) {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Formulir pesan sudah digunakan atau kedaluwarsa. Muat ulang percakapan sebelum mengirim kembali.');
            interaksiRedirect($redirectUrl);
        }

        $recipientId = $claim['pengklaim_id'] === $userId
            ? $claim['pemilik_id']
            : $claim['pengklaim_id'];
        $messageStatement = $koneksi->prepare(
            'INSERT INTO pesan (klaim_barang_id, pengirim_user_id, penerima_user_id, isi)
             VALUES (?, ?, ?, ?)'
        );
        if (!$messageStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan pesan', $koneksi->error);
        }
        if (
            !$messageStatement->bind_param('iiis', $claimId, $userId, $recipientId, $message)
            || !$messageStatement->execute()
        ) {
            $detailError = $messageStatement->error;
            $messageStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan pesan', $detailError);
        }
        $messageStatement->close();

        if (!interaksiAddNotification(
            $koneksi,
            $recipientId,
            $claimId,
            'pesan_baru',
            'Pesan baru',
            'Ada pesan baru terkait laporan "' . $claim['nama_barang'] . '".'
        )) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan notifikasi pesan', 'Penyimpanan notifikasi gagal.');
        }
        if (!$koneksi->commit()) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyelesaikan pengiriman pesan', $koneksi->error);
        }
        interaksiSetFlash('success', 'Pesan berhasil dikirim.');
        interaksiRedirect($redirectUrl);
    }

    if ($action === 'usulkan_pertemuan') {
        $locationId = interaksiPositiveId($_POST['lokasi_kampus_id'] ?? null);
        $rawDateTime = $_POST['waktu_usulan'] ?? '';
        if ($locationId === false || !is_string($rawDateTime)) {
            http_response_code(400);
            interaksiSetFlash('error', 'Lokasi atau waktu usulan tidak valid.');
            interaksiRedirect($redirectUrl);
        }
        $timezone = new DateTimeZone('Asia/Makassar');
        $proposedAt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $rawDateTime, $timezone);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            !$proposedAt
            || $proposedAt->format('Y-m-d\TH:i') !== $rawDateTime
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $proposedAt <= new DateTimeImmutable('now', $timezone)
        ) {
            interaksiSetFlash('error', 'Pilih waktu pertemuan yang valid dan akan datang.');
            interaksiRedirect($redirectUrl);
        }
        if (!$koneksi->begin_transaction()) {
            interaksiDatabaseError('Memulai usulan pertemuan', $koneksi->error);
        }
        $claim = interaksiLoadClaim($koneksi, $claimId, $userId, true, $applicationMode);
        if ($claim === null) {
            $koneksi->rollback();
            http_response_code(404);
            exit('Klaim tidak ditemukan.');
        }
        if ($claim['status'] !== 'Diterima') {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Pertemuan hanya dapat diusulkan untuk klaim yang diterima.');
            interaksiRedirect($redirectUrl);
        }

        $locationStatement = $koneksi->prepare(
            "SELECT nama_lokasi
             FROM lokasi_kampus
             WHERE id = ? AND status = 'Aktif'"
        );
        if (!$locationStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan lokasi pertemuan', $koneksi->error);
        }
        if (
            !$locationStatement->bind_param('i', $locationId)
            || !$locationStatement->execute()
            || !$locationStatement->store_result()
        ) {
            $detailError = $locationStatement->error;
            $locationStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Memeriksa lokasi pertemuan', $detailError);
        }
        if ($locationStatement->num_rows !== 1) {
            $locationStatement->close();
            $koneksi->rollback();
            interaksiSetFlash('error', 'Pilih lokasi kampus yang masih aktif.');
            interaksiRedirect($redirectUrl);
        }
        if (!$locationStatement->bind_result($locationName) || !$locationStatement->fetch()) {
            $detailError = $locationStatement->error;
            $locationStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Membaca lokasi pertemuan', $detailError);
        }
        $locationStatement->close();
        $dateTimeToSave = $proposedAt->format('Y-m-d H:i:s');

        $meetingStatement = $koneksi->prepare(
            "INSERT INTO pertemuan (klaim_barang_id, pengusul_user_id, lokasi_usulan, waktu_usulan, status)
             VALUES (?, ?, ?, ?, 'Menunggu')"
        );
        if (!$meetingStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan usulan pertemuan', $koneksi->error);
        }
        if (
            !$meetingStatement->bind_param('iiss', $claimId, $userId, $locationName, $dateTimeToSave)
            || !$meetingStatement->execute()
        ) {
            $detailError = $meetingStatement->error;
            $meetingStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan usulan pertemuan', $detailError);
        }
        $meetingStatement->close();

        $recipientId = $claim['pengklaim_id'] === $userId
            ? $claim['pemilik_id']
            : $claim['pengklaim_id'];
        if (!interaksiAddNotification(
            $koneksi,
            $recipientId,
            $claimId,
            'pertemuan_diusulkan',
            'Usulan pertemuan baru',
            'Ada usulan pertemuan di ' . (string) $locationName . ' untuk laporan "' . $claim['nama_barang'] . '".'
        )) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan notifikasi pertemuan', 'Penyimpanan notifikasi gagal.');
        }
        if (!$koneksi->commit()) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyelesaikan usulan pertemuan', $koneksi->error);
        }
        interaksiSetFlash('success', 'Usulan pertemuan berhasil dikirim. Persetujuan kedua pihak diperlukan.');
        interaksiRedirect($redirectUrl);
    }

    if ($action === 'keputusan_pertemuan') {
        $meetingId = interaksiPositiveId($_POST['pertemuan_id'] ?? null);
        $decision = $_POST['keputusan'] ?? '';
        if ($meetingId === false || !is_string($decision) || !in_array($decision, ['setujui', 'tolak'], true)) {
            http_response_code(400);
            interaksiSetFlash('error', 'Keputusan pertemuan tidak valid.');
            interaksiRedirect($redirectUrl);
        }
        if (!$koneksi->begin_transaction()) {
            interaksiDatabaseError('Memulai keputusan pertemuan', $koneksi->error);
        }
        $meeting = interaksiLoadMeeting($koneksi, $meetingId, $claimId, $userId, $applicationMode);
        if ($meeting === null) {
            $koneksi->rollback();
            http_response_code(404);
            exit('Usulan pertemuan tidak ditemukan.');
        }
        if ($meeting['status_klaim'] !== 'Diterima' || $meeting['status'] !== 'Menunggu') {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Usulan ini tidak lagi menunggu keputusan.');
            interaksiRedirect($redirectUrl);
        }

        $otherUserId = $meeting['pengklaim_id'] === $userId
            ? $meeting['pemilik_id']
            : $meeting['pengklaim_id'];
        if ($decision === 'tolak') {
            if ($meeting['pengusul_id'] === $userId) {
                $koneksi->rollback();
                interaksiSetFlash('error', 'Hanya pihak lainnya yang dapat menolak usulan ini.');
                interaksiRedirect($redirectUrl);
            }
            $decisionStatement = $koneksi->prepare(
                "UPDATE pertemuan
                 SET status = 'Ditolak'
                 WHERE id = ? AND klaim_barang_id = ? AND status = 'Menunggu'"
            );
            if (!$decisionStatement) {
                $koneksi->rollback();
                interaksiDatabaseError('Menyiapkan penolakan pertemuan', $koneksi->error);
            }
            if (
                !$decisionStatement->bind_param('ii', $meetingId, $claimId)
                || !$decisionStatement->execute()
            ) {
                $detailError = $decisionStatement->error;
                $decisionStatement->close();
                $koneksi->rollback();
                interaksiDatabaseError('Menolak usulan pertemuan', $detailError);
            }
            $changedRows = $decisionStatement->affected_rows;
            $decisionStatement->close();
            if ($changedRows !== 1) {
                $koneksi->rollback();
                interaksiSetFlash('error', 'Usulan pertemuan telah diproses oleh permintaan lain.');
                interaksiRedirect($redirectUrl);
            }
            $notificationType = 'pertemuan_ditolak';
            $notificationTitle = 'Usulan pertemuan ditolak';
            $notificationBody = 'Usulan pertemuan untuk laporan "' . $meeting['nama_barang'] . '" ditolak.';
            $successMessage = 'Usulan pertemuan ditolak.';
        } else {
            $isClaimant = $meeting['pengklaim_id'] === $userId;
            $approvalColumn = $isClaimant
                ? 'disetujui_pengklaim_pada'
                : 'disetujui_pemilik_pada';
            $ownApproval = $isClaimant
                ? $meeting['disetujui_pengklaim_pada']
                : $meeting['disetujui_pemilik_pada'];
            $otherApproval = $isClaimant
                ? $meeting['disetujui_pemilik_pada']
                : $meeting['disetujui_pengklaim_pada'];
            if ($ownApproval !== null) {
                $koneksi->rollback();
                interaksiSetFlash('error', 'Anda sudah memberikan persetujuan untuk usulan ini.');
                interaksiRedirect($redirectUrl);
            }
            $newMeetingStatus = $otherApproval !== null ? 'Disetujui' : 'Menunggu';
            $decisionStatement = $koneksi->prepare(
                "UPDATE pertemuan
                 SET {$approvalColumn} = NOW(), status = ?
                 WHERE id = ? AND klaim_barang_id = ? AND status = 'Menunggu'
                   AND {$approvalColumn} IS NULL"
            );
            if (!$decisionStatement) {
                $koneksi->rollback();
                interaksiDatabaseError('Menyiapkan persetujuan pertemuan', $koneksi->error);
            }
            if (
                !$decisionStatement->bind_param('sii', $newMeetingStatus, $meetingId, $claimId)
                || !$decisionStatement->execute()
            ) {
                $detailError = $decisionStatement->error;
                $decisionStatement->close();
                $koneksi->rollback();
                interaksiDatabaseError('Menyetujui usulan pertemuan', $detailError);
            }
            $changedRows = $decisionStatement->affected_rows;
            $decisionStatement->close();
            if ($changedRows !== 1) {
                $koneksi->rollback();
                interaksiSetFlash('error', 'Persetujuan pertemuan telah diproses oleh permintaan lain.');
                interaksiRedirect($redirectUrl);
            }
            $notificationType = $newMeetingStatus === 'Disetujui'
                ? 'pertemuan_disetujui'
                : 'persetujuan_pertemuan';
            $notificationTitle = $newMeetingStatus === 'Disetujui'
                ? 'Pertemuan disetujui kedua pihak'
                : 'Persetujuan pertemuan tercatat';
            $notificationBody = $newMeetingStatus === 'Disetujui'
                ? 'Kedua pihak menyetujui pertemuan untuk laporan "' . $meeting['nama_barang'] . '".'
                : 'Satu pihak telah menyetujui usulan pertemuan untuk laporan "' . $meeting['nama_barang'] . '". Persetujuan pihak lainnya masih diperlukan.';
            $successMessage = $newMeetingStatus === 'Disetujui'
                ? 'Pertemuan disetujui oleh kedua pihak.'
                : 'Persetujuan Anda tercatat; menunggu persetujuan pihak lainnya.';
        }

        if (!interaksiAddNotification(
            $koneksi,
            $otherUserId,
            $claimId,
            $notificationType,
            $notificationTitle,
            $notificationBody
        )) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan notifikasi keputusan pertemuan', 'Penyimpanan notifikasi gagal.');
        }
        if ($decision === 'setujui' && $newMeetingStatus === 'Disetujui'
            && !interaksiAddNotification(
                $koneksi,
                $userId,
                $claimId,
                'pertemuan_disetujui',
                'Pertemuan disetujui kedua pihak',
                'Kedua pihak menyetujui pertemuan untuk laporan "' . $meeting['nama_barang'] . '".'
            )
        ) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan notifikasi persetujuan pertemuan', 'Penyimpanan notifikasi gagal.');
        }
        if (!$koneksi->commit()) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyelesaikan keputusan pertemuan', $koneksi->error);
        }
        interaksiSetFlash('success', $successMessage);
        interaksiRedirect($redirectUrl);
    }

    if ($action === 'konfirmasi_pengembalian') {
        if (!$koneksi->begin_transaction()) {
            interaksiDatabaseError('Memulai konfirmasi pengembalian', $koneksi->error);
        }
        $claim = interaksiLoadClaim($koneksi, $claimId, $userId, true, $applicationMode);
        if ($claim === null) {
            $koneksi->rollback();
            http_response_code(404);
            exit('Klaim tidak ditemukan.');
        }
        if ($claim['status'] !== 'Diterima') {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Konfirmasi hanya tersedia untuk klaim yang diterima dan belum selesai.');
            interaksiRedirect($redirectUrl);
        }

        $isClaimant = $claim['pengklaim_id'] === $userId;
        if (!$isClaimant && $claim['pemilik_id'] !== $userId) {
            $koneksi->rollback();
            http_response_code(403);
            exit('Hanya pengklaim atau pemilik laporan yang dapat mengonfirmasi pengembalian.');
        }
        $confirmationColumn = $isClaimant
            ? 'konfirmasi_pengklaim_pada'
            : 'konfirmasi_pemilik_pada';
        $identityColumn = $isClaimant ? 'pengklaim_user_id' : 'pemilik_user_id';
        $otherConfirmation = $isClaimant
            ? $claim['konfirmasi_pemilik_pada']
            : $claim['konfirmasi_pengklaim_pada'];
        if ($claim[$confirmationColumn] !== null) {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Konfirmasi Anda sudah tercatat.');
            interaksiRedirect($redirectUrl);
        }
        $newClaimStatus = $otherConfirmation !== null ? 'Selesai' : 'Diterima';
        $confirmationStatement = $koneksi->prepare(
            "UPDATE klaim_barang
             SET {$confirmationColumn} = NOW(), status = ?
             WHERE id = ? AND status = 'Diterima'
               AND {$confirmationColumn} IS NULL AND {$identityColumn} = ?"
        );
        if (!$confirmationStatement) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyiapkan konfirmasi pengembalian', $koneksi->error);
        }
        if (
            !$confirmationStatement->bind_param('sii', $newClaimStatus, $claimId, $userId)
            || !$confirmationStatement->execute()
        ) {
            $detailError = $confirmationStatement->error;
            $confirmationStatement->close();
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan konfirmasi pengembalian', $detailError);
        }
        $changedRows = $confirmationStatement->affected_rows;
        $confirmationStatement->close();
        if ($changedRows !== 1) {
            $koneksi->rollback();
            interaksiSetFlash('error', 'Konfirmasi pengembalian telah diproses oleh permintaan lain.');
            interaksiRedirect($redirectUrl);
        }

        if ($newClaimStatus === 'Selesai') {
            $reportUpdateStatement = $koneksi->prepare(
                "UPDATE laporan_barang
                 SET status = 'Selesai'
                 WHERE id = ? AND status IN ('Aktif', 'Diproses')"
            );
            if (!$reportUpdateStatement) {
                $koneksi->rollback();
                interaksiDatabaseError('Menyiapkan penyelesaian laporan', $koneksi->error);
            }
            if (
                !$reportUpdateStatement->bind_param('i', $claim['laporan_id'])
                || !$reportUpdateStatement->execute()
            ) {
                $detailError = $reportUpdateStatement->error;
                $reportUpdateStatement->close();
                $koneksi->rollback();
                interaksiDatabaseError('Menyelesaikan laporan barang', $detailError);
            }
            $reportWasCompleted = $reportUpdateStatement->affected_rows === 1;
            $reportUpdateStatement->close();
            if (!$reportWasCompleted) {
                $reportStatusStatement = $koneksi->prepare(
                    "SELECT status FROM laporan_barang WHERE id = ?"
                );
                if (!$reportStatusStatement) {
                    $koneksi->rollback();
                    interaksiDatabaseError('Memeriksa status laporan selesai', $koneksi->error);
                }
                if (
                    !$reportStatusStatement->bind_param('i', $claim['laporan_id'])
                    || !$reportStatusStatement->execute()
                    || !$reportStatusStatement->bind_result($currentReportStatus)
                    || !$reportStatusStatement->fetch()
                ) {
                    $detailError = $reportStatusStatement->error;
                    $reportStatusStatement->close();
                    $koneksi->rollback();
                    interaksiDatabaseError('Memeriksa status laporan selesai', $detailError);
                }
                $reportStatusStatement->close();
                if ($currentReportStatus !== 'Selesai') {
                    $koneksi->rollback();
                    interaksiSetFlash('error', 'Konfirmasi tidak dapat diselesaikan karena status laporan telah berubah.');
                    interaksiRedirect($redirectUrl);
                }
            }
        }

        $otherUserId = $isClaimant ? $claim['pemilik_id'] : $claim['pengklaim_id'];
        if ($newClaimStatus === 'Selesai') {
            $notificationSaved = interaksiAddNotification(
                $koneksi,
                $otherUserId,
                $claimId,
                'pengembalian_selesai',
                'Pengembalian dikonfirmasi',
                'Kedua pihak telah mengonfirmasi pengembalian "' . $claim['nama_barang'] . '".'
            ) && interaksiAddNotification(
                $koneksi,
                $userId,
                $claimId,
                'pengembalian_selesai',
                'Pengembalian selesai',
                'Kedua pihak telah mengonfirmasi pengembalian "' . $claim['nama_barang'] . '".'
            );
        } else {
            $notificationSaved = interaksiAddNotification(
                $koneksi,
                $otherUserId,
                $claimId,
                'konfirmasi_pengembalian',
                'Konfirmasi pengembalian',
                'Pihak lainnya telah mengonfirmasi pengembalian "' . $claim['nama_barang'] . '".'
            );
        }
        if (!$notificationSaved) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyimpan notifikasi pengembalian', 'Penyimpanan notifikasi gagal.');
        }
        if (!$koneksi->commit()) {
            $koneksi->rollback();
            interaksiDatabaseError('Menyelesaikan konfirmasi pengembalian', $koneksi->error);
        }
        interaksiSetFlash(
            'success',
            $newClaimStatus === 'Selesai'
                ? 'Pengembalian dinyatakan selesai setelah konfirmasi kedua pihak.'
                : 'Konfirmasi Anda tercatat. Menunggu konfirmasi pihak lainnya.'
        );
        interaksiRedirect($redirectUrl);
    }

    http_response_code(400);
    interaksiSetFlash('error', 'Tindakan interaksi tidak dikenali.');
    interaksiRedirect($redirectUrl);
}

$claimId = interaksiPositiveId($_GET['klaim_id'] ?? null);
if ($claimId === false) {
    http_response_code(400);
    exit('ID klaim tidak valid.');
}
$returnTo = interaksiNavigationContext('klaim.php');
$claim = interaksiLoadClaim($koneksi, $claimId, $userId, false, $applicationMode);
if ($claim === null) {
    http_response_code(404);
    exit('Klaim tidak ditemukan.');
}
$beforeCursor = interaksiParseMessageCursor(
    $_GET['before_at'] ?? null,
    $_GET['before_id'] ?? null
);
if ($beforeCursor === false) {
    http_response_code(400);
    exit('Penanda riwayat pesan tidak valid.');
}
$isChatHistoryFetch = ($_SERVER['HTTP_X_CHAT_HISTORY_REQUEST'] ?? '') === '1';

$flash = $isChatHistoryFetch ? null : interaksiTakeFlash();
$messages = [];
$meetings = [];
$publicCampusNames = [];
$activeCampusLocations = [];
$unreadMessagesCount = 0;
$currentConversationUnreadCount = 0;
$messageIdempotencyToken = null;
$messageBatchSize = 50;
$messageFetchLimit = $messageBatchSize + 1;
$hasOlderMessages = false;

if (in_array($claim['status'], ['Diterima', 'Selesai'], true)) {
    $unreadCountStatement = $koneksi->prepare(
        'SELECT COUNT(*)
         FROM pesan
         WHERE penerima_user_id = ? AND dibaca_pada IS NULL'
    );
    if (!$unreadCountStatement) {
        interaksiDatabaseError('Menyiapkan jumlah pesan belum dibaca', $koneksi->error);
    }
    if (
        !$unreadCountStatement->bind_param('i', $userId)
        || !$unreadCountStatement->execute()
        || !$unreadCountStatement->bind_result($unreadMessagesCount)
        || !$unreadCountStatement->fetch()
    ) {
        interaksiDatabaseError('Menghitung pesan belum dibaca', $unreadCountStatement->error);
    }
    $unreadCountStatement->close();
    $unreadMessagesCount = (int) $unreadMessagesCount;

    if ($claim['status'] === 'Diterima') {
        $otherParticipantId = $claim['pengklaim_id'] === $userId
            ? $claim['pemilik_id']
            : $claim['pengklaim_id'];
        $conversationUnreadStatement = $koneksi->prepare(
            'SELECT COUNT(*)
             FROM pesan
             WHERE klaim_barang_id = ?
               AND penerima_user_id = ?
               AND pengirim_user_id = ?
               AND dibaca_pada IS NULL'
        );
        if (!$conversationUnreadStatement) {
            interaksiDatabaseError('Menyiapkan jumlah pesan pada percakapan', $koneksi->error);
        }
        if (
            !$conversationUnreadStatement->bind_param('iii', $claimId, $userId, $otherParticipantId)
            || !$conversationUnreadStatement->execute()
            || !$conversationUnreadStatement->bind_result($currentConversationUnreadCount)
            || !$conversationUnreadStatement->fetch()
        ) {
            interaksiDatabaseError('Menghitung pesan pada percakapan', $conversationUnreadStatement->error);
        }
        $conversationUnreadStatement->close();
        $currentConversationUnreadCount = (int) $currentConversationUnreadCount;
    }

    $otherParticipantId = $claim['pengklaim_id'] === $userId
        ? $claim['pemilik_id']
        : $claim['pengklaim_id'];
    $messageQuery = 'SELECT id, pengirim_user_id, isi, dibuat_pada
        FROM pesan
        WHERE klaim_barang_id = ?
          AND (
              (pengirim_user_id = ? AND penerima_user_id = ?)
              OR (pengirim_user_id = ? AND penerima_user_id = ?)
          )';
    if ($beforeCursor !== null) {
        $messageQuery .= '
          AND (dibuat_pada < ? OR (dibuat_pada = ? AND id < ?))';
    }
    $messageQuery .= '
        ORDER BY dibuat_pada DESC, id DESC
        LIMIT ?';
    $messagesStatement = $koneksi->prepare($messageQuery);
    if (!$messagesStatement) {
        interaksiDatabaseError('Menyiapkan riwayat pesan', $koneksi->error);
    }
    if ($beforeCursor === null) {
        $queryReady = $messagesStatement->bind_param(
            'iiiiii',
            $claimId,
            $userId,
            $otherParticipantId,
            $otherParticipantId,
            $userId,
            $messageFetchLimit
        );
    } else {
        $cursorForLessThan = $beforeCursor['created_at'];
        $cursorForEquality = $beforeCursor['created_at'];
        $cursorMessageId = $beforeCursor['id'];
        $queryReady = $messagesStatement->bind_param(
            'iiiiissii',
            $claimId,
            $userId,
            $otherParticipantId,
            $otherParticipantId,
            $userId,
            $cursorForLessThan,
            $cursorForEquality,
            $cursorMessageId,
            $messageFetchLimit
        );
    }
    if (
        !$queryReady
        || !$messagesStatement->execute()
        || !$messagesStatement->bind_result($messageId, $senderId, $messageText, $messageDate)
    ) {
        interaksiDatabaseError('Mengambil riwayat pesan', $messagesStatement->error);
    }
    while ($messagesStatement->fetch()) {
        $messages[] = [
            'id' => (int) $messageId,
            'pengirim_id' => (int) $senderId,
            'isi' => (string) $messageText,
            'dibuat_pada' => (string) $messageDate,
        ];
    }
    $messagesStatement->close();
    $hasOlderMessages = count($messages) > $messageBatchSize;
    if ($hasOlderMessages) {
        array_pop($messages);
    }
    $messages = array_reverse($messages);

    if ($claim['status'] === 'Diterima' && !$isChatHistoryFetch) {
        $messageIdempotencyToken = interaksiCreateMessageIdempotencyToken($claimId, $userId);
    }

    $meetingsStatement = $koneksi->prepare(
        'SELECT id, pengusul_user_id, lokasi_usulan, waktu_usulan, status,
                disetujui_pengklaim_pada, disetujui_pemilik_pada
         FROM pertemuan
         WHERE klaim_barang_id = ?
         ORDER BY dibuat_pada DESC, id DESC'
    );
    if (!$meetingsStatement) {
        interaksiDatabaseError('Menyiapkan daftar pertemuan', $koneksi->error);
    }
    if (
        !$meetingsStatement->bind_param('i', $claimId)
        || !$meetingsStatement->execute()
        || !$meetingsStatement->bind_result(
            $meetingId,
            $proposerId,
            $meetingLocation,
            $meetingTime,
            $meetingStatus,
            $claimantApproval,
            $ownerApproval
        )
    ) {
        interaksiDatabaseError('Mengambil daftar pertemuan', $meetingsStatement->error);
    }
    while ($meetingsStatement->fetch()) {
        $meetings[] = [
            'id' => (int) $meetingId,
            'pengusul_id' => (int) $proposerId,
            'lokasi' => (string) $meetingLocation,
            'waktu' => (string) $meetingTime,
            'status' => (string) $meetingStatus,
            'disetujui_pengklaim_pada' => $claimantApproval === null ? null : (string) $claimantApproval,
            'disetujui_pemilik_pada' => $ownerApproval === null ? null : (string) $ownerApproval,
        ];
    }
    $meetingsStatement->close();

    $campusNamesStatement = $koneksi->prepare('SELECT nama_lokasi FROM lokasi_kampus');
    if (!$campusNamesStatement) {
        interaksiDatabaseError('Menyiapkan daftar lokasi aman', $koneksi->error);
    }
    if (
        !$campusNamesStatement->execute()
        || !$campusNamesStatement->bind_result($campusName)
    ) {
        interaksiDatabaseError('Mengambil daftar lokasi aman', $campusNamesStatement->error);
    }
    while ($campusNamesStatement->fetch()) {
        $publicCampusNames[] = (string) $campusName;
    }
    $campusNamesStatement->close();

    if ($claim['status'] === 'Diterima') {
        $activeLocationsStatement = $koneksi->prepare(
            "SELECT id, nama_lokasi FROM lokasi_kampus WHERE status = 'Aktif' ORDER BY nama_lokasi"
        );
        if (!$activeLocationsStatement) {
            interaksiDatabaseError('Menyiapkan pilihan lokasi pertemuan', $koneksi->error);
        }
        if (
            !$activeLocationsStatement->execute()
            || !$activeLocationsStatement->bind_result($campusId, $campusLocationName)
        ) {
            interaksiDatabaseError('Mengambil pilihan lokasi pertemuan', $activeLocationsStatement->error);
        }
        while ($activeLocationsStatement->fetch()) {
            $activeCampusLocations[] = [
                'id' => (int) $campusId,
                'nama_lokasi' => (string) $campusLocationName,
            ];
        }
        $activeLocationsStatement->close();
    }
}
$conversationUrl = 'interaksi.php?klaim_id=' . $claimId
    . '&return_to=' . rawurlencode($returnTo);
$currentBatchUrl = $conversationUrl;
$loadOlderMessagesUrl = '';
$activeUserNav = 'klaim';
$activeUserTopbar = '';
if ($beforeCursor !== null) {
    $currentBatchUrl .= '&before_at=' . rawurlencode($beforeCursor['created_at'])
        . '&before_id=' . $beforeCursor['id'];
}
if ($hasOlderMessages && $messages !== []) {
    $oldestMessage = $messages[0];
    $loadOlderMessagesUrl = $conversationUrl
        . '&before_at=' . rawurlencode($oldestMessage['dibuat_pada'])
        . '&before_id=' . $oldestMessage['id'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F8FAFD">
  <title>Interaksi Klaim - Nekoora Find</title>
  <link rel="stylesheet" href="css/beranda-user.css?v=brand-identity-20261128-1">
  <link rel="stylesheet" href="css/interaksi.css?v=interaksi-20261130-1">
  <link rel="stylesheet" href="css/user-layout.css?v=user-layout-20261204-2">
</head>
<body class="user-home interaction-page interaction-conversation-page">
  <?php include __DIR__ . '/user_layout_sidebar.php'; ?>

  <main class="user-main interaction-main">
    <?php include __DIR__ . '/user_layout_topbar.php'; ?>

    <a class="interaction-back" href="<?= interaksiEscape($returnTo) ?>">&larr; Kembali</a>
    <header class="interaction-heading interaction-summary">
      <p class="user-eyebrow">PENGAJUAN #<?= $claim['id'] ?></p>
      <h1><?= interaksiEscape($claim['nama_barang']) ?></h1>
      <p>Status pengajuan: <strong class="interaction-status"><?= interaksiEscape($claim['status']) ?></strong></p>
    </header>

    <?php if ($flash !== null): ?>
      <p class="interaction-alert interaction-alert-<?= interaksiEscape($flash['type']) ?>" role="status"><?= interaksiEscape($flash['message']) ?></p>
    <?php endif; ?>

    <?php if (!in_array($claim['status'], ['Diterima', 'Selesai'], true)): ?>
      <section class="interaction-card">
        <h2>Interaksi belum tersedia</h2>
        <p>Chat, usulan pertemuan, dan konfirmasi pengembalian hanya tersedia setelah pengajuan diterima.</p>
        <a class="interaction-button interaction-button-link" href="<?= interaksiEscape($returnTo) ?>">Kembali</a>
      </section>
    <?php else: ?>
      <section class="interaction-card" aria-labelledby="chat-title">
        <div class="interaction-card-heading">
          <div>
            <p class="interaction-kicker">PERCAKAPAN PRIVAT</p>
            <h2 id="chat-title">Chat terkait pengajuan</h2>
          </div>
        </div>
        <p class="interaction-muted">Pesan belum dibaca di semua percakapan: <?= $unreadMessagesCount ?></p>
        <?php if ($claim['status'] === 'Diterima' && $currentConversationUnreadCount > 0): ?>
          <form id="mark-chat-messages-read" class="interaction-actions" method="post" action="<?= interaksiEscape($currentBatchUrl) ?>">
            <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
            <input type="hidden" name="klaim_id" value="<?= $claim['id'] ?>">
            <input type="hidden" name="action" value="tandai_pesan_dibaca">
            <button class="interaction-button interaction-button-secondary" type="submit">Tandai pesan masuk dibaca</button>
          </form>
        <?php endif; ?>
        <?php if ($messages === []): ?>
          <?php if ($beforeCursor !== null): ?>
            <p class="interaction-muted">Tidak ada pesan pada batch ini.</p>
            <a class="interaction-button interaction-button-secondary" href="<?= interaksiEscape($conversationUrl) ?>">Kembali ke pesan terbaru</a>
          <?php else: ?>
            <p>Belum ada pesan. Mulai percakapan untuk mengatur pengembalian dengan aman.</p>
          <?php endif; ?>
        <?php else: ?>
          <nav id="chat-history-navigation" class="interaction-actions" aria-label="Navigasi riwayat chat">
            <?php if ($loadOlderMessagesUrl !== ''): ?>
              <a id="chat-load-older" class="interaction-button interaction-button-secondary" href="<?= interaksiEscape($loadOlderMessagesUrl) ?>">Muat pesan lebih lama</a>
            <?php elseif ($beforeCursor !== null): ?>
              <span id="chat-no-older" class="interaction-muted">Tidak ada pesan lebih lama.</span>
            <?php endif; ?>
            <?php if ($beforeCursor !== null || $hasOlderMessages): ?>
              <a class="interaction-button interaction-button-secondary" href="<?= interaksiEscape($conversationUrl) ?>"><?= $beforeCursor !== null ? 'Ke pesan terbaru' : 'Perbarui pesan terbaru' ?></a>
            <?php endif; ?>
          </nav>
          <div id="chat-messages" class="interaction-messages" aria-live="polite">
            <?php foreach ($messages as $message): ?>
              <article id="chat-message-<?= $message['id'] ?>" data-message-id="<?= $message['id'] ?>" class="interaction-message <?= $message['pengirim_id'] === $userId ? 'is-mine' : 'is-theirs' ?>">
                <p class="interaction-message-author"><?= $message['pengirim_id'] === $userId ? 'Anda' : 'Pihak lainnya' ?></p>
                <p><?= nl2br(interaksiEscape($message['isi'])) ?></p>
                <time><?= interaksiEscape(interaksiFormatDateTime($message['dibuat_pada'])) ?></time>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($claim['status'] === 'Diterima'): ?>
          <form class="interaction-form interaction-chat-composer" method="post" action="<?= interaksiEscape($conversationUrl) ?>">
            <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
            <input type="hidden" name="klaim_id" value="<?= $claim['id'] ?>">
            <input type="hidden" name="action" value="kirim_pesan">
            <input type="hidden" name="idempotency_token" value="<?= interaksiEscape($messageIdempotencyToken) ?>">
            <label for="isi">Pesan</label>
            <textarea id="isi" name="isi" rows="3" maxlength="4000" required placeholder="Jangan kirim alamat rumah, nomor identitas, atau informasi sensitif."></textarea>
            <button class="interaction-button" type="submit">Kirim pesan</button>
          </form>
        <?php else: ?>
          <p class="interaction-muted">Pengajuan telah selesai. Riwayat percakapan tersedia untuk dibaca; status baca pesan tidak diubah setelah pengajuan selesai.</p>
        <?php endif; ?>
      </section>

      <section class="interaction-card" aria-labelledby="meeting-title">
        <p class="interaction-kicker">PENGATURAN AMAN</p>
        <h2 id="meeting-title">Pertemuan di lokasi kampus</h2>
        <p class="interaction-muted">Gunakan lokasi kampus publik. Alamat rumah tidak diminta atau ditampilkan.</p>
        <?php if ($meetings === []): ?>
          <p>Belum ada usulan pertemuan.</p>
        <?php else: ?>
          <div class="interaction-list">
            <?php foreach ($meetings as $meeting): ?>
              <?php
                $meetingLocationDisplay = in_array($meeting['lokasi'], $publicCampusNames, true)
                    ? $meeting['lokasi']
                    : 'Lokasi tidak ditampilkan karena bukan lokasi kampus terdaftar.';
                $ownMeetingApproval = $claim['pengklaim_id'] === $userId
                    ? $meeting['disetujui_pengklaim_pada']
                    : $meeting['disetujui_pemilik_pada'];
              ?>
              <article class="interaction-list-item">
                <div class="interaction-card-heading">
                  <h3>Usulan pertemuan</h3>
                  <span class="interaction-status"><?= interaksiEscape($meeting['status']) ?></span>
                </div>
                <p><strong>Lokasi:</strong> <?= interaksiEscape($meetingLocationDisplay) ?></p>
                <p><strong>Waktu:</strong> <?= interaksiEscape(interaksiFormatDateTime($meeting['waktu'])) ?></p>
                <p class="interaction-muted">
                  Persetujuan pengaju: <?= $meeting['disetujui_pengklaim_pada'] !== null ? 'Sudah' : 'Menunggu' ?>
                  &middot;
                  Persetujuan pemilik laporan: <?= $meeting['disetujui_pemilik_pada'] !== null ? 'Sudah' : 'Menunggu' ?>
                </p>
                <?php if ($meeting['status'] === 'Menunggu' && $claim['status'] === 'Diterima'): ?>
                  <div class="interaction-actions">
                    <?php if ($ownMeetingApproval === null): ?>
                      <form method="post" action="<?= interaksiEscape($conversationUrl) ?>">
                        <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
                        <input type="hidden" name="klaim_id" value="<?= $claim['id'] ?>">
                        <input type="hidden" name="pertemuan_id" value="<?= $meeting['id'] ?>">
                        <input type="hidden" name="action" value="keputusan_pertemuan">
                        <input type="hidden" name="keputusan" value="setujui">
                        <button class="interaction-button" type="submit">Setujui usulan</button>
                      </form>
                    <?php endif; ?>
                    <?php if ($meeting['pengusul_id'] !== $userId): ?>
                      <form method="post" action="<?= interaksiEscape($conversationUrl) ?>">
                        <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
                        <input type="hidden" name="klaim_id" value="<?= $claim['id'] ?>">
                        <input type="hidden" name="pertemuan_id" value="<?= $meeting['id'] ?>">
                        <input type="hidden" name="action" value="keputusan_pertemuan">
                        <input type="hidden" name="keputusan" value="tolak">
                        <button class="interaction-button interaction-button-secondary" type="submit">Tolak usulan</button>
                      </form>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($claim['status'] === 'Diterima'): ?>
          <?php if ($activeCampusLocations === []): ?>
            <p class="interaction-alert interaction-alert-error">Belum ada lokasi kampus aktif untuk usulan pertemuan.</p>
          <?php else: ?>
            <form class="interaction-form interaction-meeting-form" method="post" action="<?= interaksiEscape($conversationUrl) ?>">
              <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
              <input type="hidden" name="klaim_id" value="<?= $claim['id'] ?>">
              <input type="hidden" name="action" value="usulkan_pertemuan">
              <div class="interaction-meeting-fields">
                <div class="interaction-field">
                  <label for="lokasi_kampus_id">Lokasi kampus publik</label>
                  <select id="lokasi_kampus_id" name="lokasi_kampus_id" required>
                    <option value="">Pilih lokasi kampus</option>
                    <?php foreach ($activeCampusLocations as $location): ?>
                      <option value="<?= $location['id'] ?>"><?= interaksiEscape($location['nama_lokasi']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="interaction-field">
                  <label for="waktu_usulan">Waktu pertemuan</label>
                  <input id="waktu_usulan" name="waktu_usulan" type="datetime-local" required>
                  <small>Waktu menggunakan zona WITA (Gorontalo).</small>
                </div>
              </div>
              <button class="interaction-button" type="submit">Kirim usulan pertemuan</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <section class="interaction-card" aria-labelledby="return-title">
        <?php
          $isLossResponse = $claim['jenis_pengajuan'] === 'respons_kehilangan';
          $claimantConfirmationLabel = $isLossResponse
              ? 'Penemu (pengaju respons)'
              : 'Pemilik barang (pengklaim)';
          $ownerConfirmationLabel = $isLossResponse
              ? 'Pemilik barang (pemilik laporan)'
              : 'Penemu (pemilik laporan)';
        ?>
        <p class="interaction-kicker">KONFIRMASI PENGEMBALIAN</p>
        <h2 id="return-title">Konfirmasi barang telah dikembalikan</h2>
        <div class="interaction-confirmations">
          <p class="interaction-confirmation-party"><?= interaksiEscape($claimantConfirmationLabel) ?>: <strong><?= $claim['konfirmasi_pengklaim_pada'] !== null ? 'Sudah mengonfirmasi' : 'Menunggu konfirmasi' ?></strong></p>
          <p class="interaction-confirmation-party"><?= interaksiEscape($ownerConfirmationLabel) ?>: <strong><?= $claim['konfirmasi_pemilik_pada'] !== null ? 'Sudah mengonfirmasi' : 'Menunggu konfirmasi' ?></strong></p>
        </div>
        <?php if ($claim['status'] === 'Selesai'): ?>
          <p class="interaction-alert" role="status">Pengembalian selesai setelah kedua pihak mengonfirmasi.</p>
        <?php elseif ($claim['status'] === 'Diterima'): ?>
          <?php
            $ownReturnConfirmation = $claim['pengklaim_id'] === $userId
                ? $claim['konfirmasi_pengklaim_pada']
                : $claim['konfirmasi_pemilik_pada'];
          ?>
          <?php if ($ownReturnConfirmation === null): ?>
            <form method="post" action="<?= interaksiEscape($conversationUrl) ?>">
              <input type="hidden" name="csrf_token" value="<?= interaksiEscape($csrfToken) ?>">
              <input type="hidden" name="klaim_id" value="<?= $claim['id'] ?>">
              <input type="hidden" name="action" value="konfirmasi_pengembalian">
              <button class="interaction-button" type="submit">Konfirmasi barang sudah dikembalikan</button>
            </form>
          <?php else: ?>
            <p class="interaction-muted">Konfirmasi Anda tercatat; status selesai menunggu konfirmasi pihak lainnya.</p>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>

  <footer class="user-footer">
    <p>&copy; <?= date('Y') ?> Nekoora Find</p>
    <p>Membantu barang hilang menemukan jalan pulang.</p>
  </footer>

  <script>
    (() => {
      const messages = document.getElementById('chat-messages');
      const readForm = document.getElementById('mark-chat-messages-read');
      const olderLink = document.getElementById('chat-load-older');
      const historyNavigation = document.getElementById('chat-history-navigation');

      if (messages) {
        messages.scrollTop = messages.scrollHeight;
      }
      if (readForm) {
        readForm.submit();
      }
      if (!messages || !olderLink || !historyNavigation || typeof window.fetch !== 'function') {
        return;
      }

      function showNoOlderMessages() {
        olderLink.remove();
        if (!historyNavigation.querySelector('#chat-no-older')) {
          const status = document.createElement('span');
          status.id = 'chat-no-older';
          status.className = 'interaction-muted';
          status.textContent = 'Tidak ada pesan lebih lama.';
          historyNavigation.prepend(status);
        }
      }

      olderLink.addEventListener('click', async (event) => {
        event.preventDefault();
        if (olderLink.dataset.loading === 'true') {
          return;
        }

        const requestUrl = olderLink.href;
        olderLink.dataset.loading = 'true';
        olderLink.setAttribute('aria-busy', 'true');
        olderLink.textContent = 'Memuat pesan...';

        try {
          const response = await window.fetch(requestUrl, {
            credentials: 'same-origin',
            headers: { 'X-Chat-History-Request': '1' }
          });
          if (!response.ok) {
            throw new Error('Memuat pesan lama gagal.');
          }
          const responseHtml = await response.text();
          const loadedDocument = new DOMParser().parseFromString(responseHtml, 'text/html');
          const loadedMessages = loadedDocument.getElementById('chat-messages');
          if (!loadedMessages) {
            window.location.assign(requestUrl);
            return;
          }

          const existingIds = new Set(
            Array.from(messages.querySelectorAll('[data-message-id]'))
              .map((message) => message.dataset.messageId)
          );
          const incomingMessages = Array.from(
            loadedMessages.querySelectorAll('.interaction-message')
          ).filter((message) => !existingIds.has(message.dataset.messageId));
          if (incomingMessages.length === 0) {
            showNoOlderMessages();
            return;
          }

          const previousHeight = messages.scrollHeight;
          const previousScrollTop = messages.scrollTop;
          const olderMessages = document.createDocumentFragment();
          incomingMessages.forEach((message) => olderMessages.appendChild(message));
          messages.prepend(olderMessages);
          messages.scrollTop = previousScrollTop + messages.scrollHeight - previousHeight;

          const nextOlderLink = loadedDocument.getElementById('chat-load-older');
          if (nextOlderLink) {
            olderLink.href = new URL(nextOlderLink.getAttribute('href'), response.url).href;
          } else {
            showNoOlderMessages();
          }
        } catch (error) {
          window.location.assign(requestUrl);
        } finally {
          if (olderLink.isConnected) {
            delete olderLink.dataset.loading;
            olderLink.removeAttribute('aria-busy');
            if (olderLink.textContent === 'Memuat pesan...') {
              olderLink.textContent = 'Muat pesan lebih lama';
            }
          }
        }
      });
    })();
  </script>
  <script>
    (() => {
      const toggle = document.getElementById('user-nav-toggle');
      const sidebar = document.getElementById('user-sidebar');
      const backdrop = document.querySelector('[data-sidebar-backdrop]');
      if (!toggle || !sidebar || !backdrop) {
        return;
      }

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
        if (event.key === 'Escape') {
          setSidebar(false);
        }
      });
    })();
  </script>
</body>
</html>
