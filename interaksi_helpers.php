<?php

function interaksiEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function interaksiDatabaseError(string $operation, string $detail): void
{
    error_log('Interaksi Pengguna - ' . $operation . ': ' . $detail);
    http_response_code(500);
    exit('Fitur interaksi belum dapat dimuat saat ini. Silakan coba kembali nanti.');
}

function interaksiUnreadNotificationCount(mysqli $koneksi, string $username): int
{
    $statement = $koneksi->prepare(
        "SELECT COUNT(*)
         FROM notifikasi AS n
         INNER JOIN login AS penerima ON penerima.id = n.penerima_user_id
         WHERE penerima.username = ?
           AND penerima.role = 'user'
           AND n.dibaca_pada IS NULL"
    );
    if (!$statement) {
        interaksiDatabaseError('Menyiapkan jumlah notifikasi belum dibaca', $koneksi->error);
    }
    if (
        !$statement->bind_param('s', $username)
        || !$statement->execute()
        || !$statement->bind_result($unreadCount)
        || !$statement->fetch()
    ) {
        interaksiDatabaseError('Menghitung notifikasi belum dibaca', $statement->error);
    }

    $statement->close();
    return (int) $unreadCount;
}

function interaksiRequireUser(mysqli $koneksi): int
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    if (!$koneksi->query("SET time_zone = '+08:00'")) {
        interaksiDatabaseError('Mengatur zona waktu interaksi', $koneksi->error);
    }

    if (!isset($_SESSION['username'], $_SESSION['role']) || $_SESSION['role'] !== 'user') {
        $tujuan = isset($_SESSION['role']) && $_SESSION['role'] === 'admin'
            ? 'dashboard.php'
            : 'belajar.html';
        header('Location: ' . $tujuan);
        exit;
    }

    $username = (string) $_SESSION['username'];
    $role = 'user';
    $statement = $koneksi->prepare('SELECT id FROM login WHERE username = ? AND role = ?');
    if (!$statement) {
        interaksiDatabaseError('Menyiapkan pencarian akun', $koneksi->error);
    }
    if (
        !$statement->bind_param('ss', $username, $role)
        || !$statement->execute()
        || !$statement->store_result()
    ) {
        interaksiDatabaseError('Mencari akun pengguna', $statement->error);
    }
    if ($statement->num_rows !== 1) {
        $statement->close();
        http_response_code(403);
        exit('Akun pengguna tidak ditemukan. Silakan masuk kembali.');
    }
    if (!$statement->bind_result($userId) || !$statement->fetch()) {
        interaksiDatabaseError('Membaca akun pengguna', $statement->error);
    }
    $statement->close();

    return (int) $userId;
}

function interaksiRequireReturnSchema(mysqli $koneksi): void
{
    $columnStatement = $koneksi->prepare(
        "SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'klaim_barang'
           AND COLUMN_NAME IN ('konfirmasi_pengklaim_pada', 'konfirmasi_pemilik_pada')"
    );
    if (!$columnStatement) {
        interaksiDatabaseError('Memeriksa skema konfirmasi pengembalian', $koneksi->error);
    }
    if (
        !$columnStatement->execute()
        || !$columnStatement->bind_result($confirmationColumnCount)
        || !$columnStatement->fetch()
    ) {
        interaksiDatabaseError('Memeriksa kolom konfirmasi pengembalian', $columnStatement->error);
    }
    $columnStatement->close();

    $statusStatement = $koneksi->prepare(
        "SELECT COLUMN_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'klaim_barang'
           AND COLUMN_NAME = 'status'"
    );
    if (!$statusStatement) {
        interaksiDatabaseError('Memeriksa status klaim', $koneksi->error);
    }
    if (
        !$statusStatement->execute()
        || !$statusStatement->bind_result($statusType)
        || !$statusStatement->fetch()
    ) {
        interaksiDatabaseError('Membaca status klaim', $statusStatement->error);
    }
    $statusStatement->close();

    if ((int) $confirmationColumnCount !== 2 || strpos((string) $statusType, "'Selesai'") === false) {
        http_response_code(503);
        exit('Fitur konfirmasi pengembalian belum tersedia. Terapkan database/migrations/003_konfirmasi_pengembalian.sql terlebih dahulu.');
    }

    $triggerStatement = $koneksi->prepare(
        "SELECT
            SUM(TRIGGER_NAME = 'trg_klaim_barang_before_update_v2'),
            SUM(TRIGGER_NAME = 'trg_klaim_barang_before_update_v3'),
            SUM(TRIGGER_NAME = 'trg_klaim_barang_before_update')
         FROM information_schema.TRIGGERS
         WHERE TRIGGER_SCHEMA = DATABASE()
           AND EVENT_OBJECT_TABLE = 'klaim_barang'"
    );
    if (!$triggerStatement) {
        interaksiDatabaseError('Memeriksa trigger klaim', $koneksi->error);
    }
    if (
        !$triggerStatement->execute()
        || !$triggerStatement->bind_result($versionTwoTriggerCount, $versionThreeTriggerCount, $oldTriggerCount)
        || !$triggerStatement->fetch()
    ) {
        interaksiDatabaseError('Memeriksa trigger klaim', $triggerStatement->error);
    }
    $triggerStatement->close();

    $hasValidReturnTrigger = (
        (int) $versionTwoTriggerCount === 1
        && (int) $versionThreeTriggerCount === 0
        && (int) $oldTriggerCount === 0
    ) || (
        (int) $versionTwoTriggerCount === 0
        && (int) $versionThreeTriggerCount === 1
        && (int) $oldTriggerCount === 0
    );
    if (!$hasValidReturnTrigger) {
        http_response_code(503);
        exit('Aturan trigger klaim belum siap. Pastikan hanya satu trigger versi yang didukung aktif.');
    }
}

function interaksiApplicationMode(mysqli $koneksi): string
{
    $columnStatement = $koneksi->prepare(
        "SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'klaim_barang'
           AND COLUMN_NAME IN ('jenis_pengajuan', 'lokasi_ditemukan', 'waktu_ditemukan')"
    );
    if (!$columnStatement) {
        interaksiDatabaseError('Menyiapkan pemeriksaan jenis pengajuan', $koneksi->error);
    }
    if (
        !$columnStatement->execute()
        || !$columnStatement->bind_result($applicationColumnCount)
        || !$columnStatement->fetch()
    ) {
        interaksiDatabaseError('Memeriksa kolom jenis pengajuan', $columnStatement->error);
    }
    $columnStatement->close();

    $triggerStatement = $koneksi->prepare(
        "SELECT
            SUM(TRIGGER_NAME = 'trg_klaim_barang_before_insert'),
            SUM(TRIGGER_NAME = 'trg_klaim_barang_before_insert_v2'),
            SUM(TRIGGER_NAME = 'trg_klaim_barang_before_update'),
            SUM(TRIGGER_NAME = 'trg_klaim_barang_before_update_v2'),
            SUM(TRIGGER_NAME = 'trg_klaim_barang_before_update_v3')
         FROM information_schema.TRIGGERS
         WHERE TRIGGER_SCHEMA = DATABASE()
           AND EVENT_OBJECT_TABLE = 'klaim_barang'"
    );
    if (!$triggerStatement) {
        interaksiDatabaseError('Menyiapkan pemeriksaan trigger jenis pengajuan', $koneksi->error);
    }
    if (
        !$triggerStatement->execute()
        || !$triggerStatement->bind_result(
            $legacyInsertTriggerCount,
            $dualInsertTriggerCount,
            $legacyUpdateTriggerCount,
            $versionTwoUpdateTriggerCount,
            $versionThreeUpdateTriggerCount
        )
        || !$triggerStatement->fetch()
    ) {
        interaksiDatabaseError('Memeriksa trigger jenis pengajuan', $triggerStatement->error);
    }
    $triggerStatement->close();

    $isLegacySchema = (int) $applicationColumnCount === 0
        && (int) $legacyInsertTriggerCount === 1
        && (int) $dualInsertTriggerCount === 0
        && (int) $legacyUpdateTriggerCount === 0
        && (int) $versionTwoUpdateTriggerCount === 1
        && (int) $versionThreeUpdateTriggerCount === 0;
    if ($isLegacySchema) {
        return 'legacy';
    }

    $isDualSchema = (int) $applicationColumnCount === 3
        && (int) $legacyInsertTriggerCount === 0
        && (int) $dualInsertTriggerCount === 1
        && (int) $legacyUpdateTriggerCount === 0
        && (int) $versionTwoUpdateTriggerCount === 0
        && (int) $versionThreeUpdateTriggerCount === 1;
    if ($isDualSchema) {
        return 'dual';
    }

    http_response_code(503);
    exit('Skema pengajuan belum konsisten. Periksa migrasi 004 dan trigger klaim sebelum melanjutkan.');
}

function interaksiOptionalUserId(mysqli $koneksi): ?int
{
    if (
        !isset($_SESSION['username'], $_SESSION['role'])
        || $_SESSION['role'] !== 'user'
        || !is_string($_SESSION['username'])
    ) {
        return null;
    }

    $username = $_SESSION['username'];
    $role = 'user';
    $statement = $koneksi->prepare('SELECT id FROM login WHERE username = ? AND role = ?');
    if (!$statement) {
        interaksiDatabaseError('Menyiapkan identitas pengguna publik', $koneksi->error);
    }
    if (
        !$statement->bind_param('ss', $username, $role)
        || !$statement->execute()
        || !$statement->store_result()
    ) {
        interaksiDatabaseError('Memeriksa identitas pengguna publik', $statement->error);
    }
    if ($statement->num_rows !== 1) {
        $statement->close();
        http_response_code(403);
        exit('Akun pengguna tidak ditemukan. Silakan masuk kembali.');
    }
    if (!$statement->bind_result($userId) || !$statement->fetch()) {
        interaksiDatabaseError('Membaca identitas pengguna publik', $statement->error);
    }
    $statement->close();

    return (int) $userId;
}

function interaksiCsrfToken(): string
{
    if (!isset($_SESSION['csrf_interaksi']) || !is_string($_SESSION['csrf_interaksi'])) {
        $_SESSION['csrf_interaksi'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_interaksi'];
}

function interaksiCsrfValid(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token)
        && isset($_SESSION['csrf_interaksi'])
        && is_string($_SESSION['csrf_interaksi'])
        && hash_equals($_SESSION['csrf_interaksi'], $token);
}

function interaksiSafeReturnUrl($value, string $fallback): string
{
    if (!is_string($value) || $value === '' || strlen($value) > 2000) {
        return $fallback;
    }

    $parts = parse_url($value);
    if (
        $parts === false
        || isset($parts['scheme'])
        || isset($parts['host'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['port'])
        || isset($parts['fragment'])
        || !isset($parts['path'])
    ) {
        return $fallback;
    }

    $routeParameters = [
        'beranda.php' => [],
        'laporan.php' => ['status'],
        'detail_laporan.php' => ['id'],
        'buat_laporan.php' => ['jenis'],
        'klaim.php' => ['laporan_id'],
        'interaksi.php' => ['klaim_id', 'before_at', 'before_id'],
        'notifikasi.php' => ['page'],
        'profil.php' => [],
        'peta_kampus.php' => [],
        'cari_barang.php' => ['q', 'jenis', 'kategori', 'asal'],
        'detail_publik.php' => ['id', 'q', 'jenis', 'kategori', 'asal'],
        'index.php' => [],
    ];
    $path = $parts['path'];
    if (!array_key_exists($path, $routeParameters)) {
        return $fallback;
    }

    $query = $parts['query'] ?? '';
    $parameters = [];
    if ($query !== '') {
        $rawNames = [];
        foreach (explode('&', $query) as $pair) {
            $name = rawurldecode(explode('=', $pair, 2)[0]);
            if ($name === '' || in_array($name, $rawNames, true)) {
                return $fallback;
            }
            $rawNames[] = $name;
        }
        parse_str($query, $parameters);
    }

    if (!is_array($parameters)
        || array_diff(array_keys($parameters), $routeParameters[$path]) !== []
    ) {
        return $fallback;
    }

    foreach ($parameters as $key => $parameter) {
        if (!is_string($parameter) || strlen($parameter) > 400) {
            return $fallback;
        }

        if (in_array($key, ['id', 'klaim_id', 'laporan_id', 'page', 'before_id'], true)
            && preg_match('/\A[1-9][0-9]*\z/', $parameter) !== 1
        ) {
            return $fallback;
        }
        if ($key === 'jenis'
            && $parameter !== ''
            && !in_array($parameter, ['Kehilangan', 'Temuan'], true)
        ) {
            return $fallback;
        }
        if ($key === 'asal'
            && !in_array(
                $parameter,
                $path === 'cari_barang.php' ? ['klaim'] : ['klaim', 'pencarian', 'index'],
                true
            )
        ) {
            return $fallback;
        }
        if ($key === 'status'
            && ($parameter === '' || preg_match('/\A[\p{L}\p{N} _-]{1,40}\z/u', $parameter) !== 1)
        ) {
            return $fallback;
        }
        if (in_array($key, ['q', 'kategori'], true)
            && (preg_match('//u', $parameter) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $parameter) === 1)
        ) {
            return $fallback;
        }
        if ($key === 'before_at') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $parameter);
            if (!$date || $date->format('Y-m-d H:i:s') !== $parameter) {
                return $fallback;
            }
        }
    }

    if (array_key_exists('before_at', $parameters) !== array_key_exists('before_id', $parameters)) {
        return $fallback;
    }

    $safeQuery = $parameters !== []
        ? http_build_query($parameters, '', '&', PHP_QUERY_RFC3986)
        : '';
    return $path . ($safeQuery !== ''
        ? '?' . $safeQuery
        : '');
}

function interaksiCurrentPageUrl(): string
{
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    if (!is_string($scriptName)) {
        return 'beranda.php';
    }

    $path = basename($scriptName);
    $parameters = $_GET;
    unset($parameters['return_to'], $parameters['foto']);
    $query = $parameters !== []
        ? http_build_query($parameters, '', '&', PHP_QUERY_RFC3986)
        : '';
    return interaksiSafeReturnUrl($path . ($query !== '' ? '?' . $query : ''), 'beranda.php');
}

function interaksiNavigationContext(string $fallback): string
{
    $fromGet = array_key_exists('return_to', $_GET) ? $_GET['return_to'] : null;
    $fromPost = array_key_exists('return_to', $_POST) ? $_POST['return_to'] : null;

    if ($fromGet !== null && $fromPost !== null) {
        $safeGet = interaksiSafeReturnUrl($fromGet, '');
        $safePost = interaksiSafeReturnUrl($fromPost, '');
        return $safeGet !== '' && $safeGet === $safePost
            ? $safeGet
            : $fallback;
    }

    return interaksiSafeReturnUrl(
        $fromPost ?? $fromGet,
        $fallback
    );
}

function interaksiNavigationUrl(string $target): string
{
    $safeTarget = interaksiSafeReturnUrl($target, '');
    if ($safeTarget === '') {
        return 'beranda.php';
    }

    $separator = strpos($safeTarget, '?') === false ? '?' : '&';
    return $safeTarget . $separator . 'return_to=' . rawurlencode(interaksiCurrentPageUrl());
}

function interaksiCreateMessageIdempotencyToken(int $claimId, int $userId): string
{
    $now = time();
    $tokens = $_SESSION['interaksi_message_tokens'] ?? [];
    if (!is_array($tokens)) {
        $tokens = [];
    }

    foreach ($tokens as $token => $entry) {
        if (
            !is_string($token)
            || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1
            || !is_array($entry)
            || !isset($entry['claim_id'], $entry['user_id'], $entry['created_at'])
            || !is_int($entry['claim_id'])
            || !is_int($entry['user_id'])
            || !is_int($entry['created_at'])
            || $entry['created_at'] > $now
            || $entry['created_at'] < $now - 3600
        ) {
            unset($tokens[$token]);
        }
    }

    if (count($tokens) >= 20) {
        $tokens = array_slice($tokens, -19, null, true);
    }

    $token = bin2hex(random_bytes(32));
    $tokens[$token] = [
        'claim_id' => $claimId,
        'user_id' => $userId,
        'created_at' => $now,
    ];
    $_SESSION['interaksi_message_tokens'] = $tokens;

    return $token;
}

function interaksiConsumeMessageIdempotencyToken($token, int $claimId, int $userId): bool
{
    if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
        return false;
    }

    $tokens = $_SESSION['interaksi_message_tokens'] ?? [];
    if (!is_array($tokens) || !isset($tokens[$token]) || !is_array($tokens[$token])) {
        return false;
    }

    $entry = $tokens[$token];
    if (
        !isset($entry['claim_id'], $entry['user_id'], $entry['created_at'])
        || !is_int($entry['claim_id'])
        || !is_int($entry['user_id'])
        || !is_int($entry['created_at'])
        || $entry['claim_id'] !== $claimId
        || $entry['user_id'] !== $userId
    ) {
        return false;
    }

    unset($tokens[$token]);
    $_SESSION['interaksi_message_tokens'] = $tokens;

    return $entry['created_at'] <= time()
        && $entry['created_at'] >= time() - 3600;
}

function interaksiParseMessageCursor($createdAt, $messageId)
{
    if ($createdAt === null && $messageId === null) {
        return null;
    }
    if (!is_string($createdAt)) {
        return false;
    }

    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $createdAt);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (
        !$parsedDate
        || $parsedDate->format('Y-m-d H:i:s') !== $createdAt
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
    ) {
        return false;
    }

    $parsedId = interaksiPositiveId($messageId);
    if ($parsedId === false) {
        return false;
    }

    return [
        'created_at' => $createdAt,
        'id' => $parsedId,
    ];
}

function interaksiPositiveId($value)
{
    if (!is_string($value) || preg_match('/\A[1-9][0-9]*\z/', $value) !== 1) {
        return false;
    }

    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

function interaksiTextLength(string $value)
{
    $length = preg_match_all('/./us', $value, $characters);
    return $length === false ? null : $length;
}

function interaksiAddNotification(
    mysqli $koneksi,
    int $recipientId,
    int $claimId,
    string $type,
    string $title,
    string $body
): bool {
    $statement = $koneksi->prepare(
        'INSERT INTO notifikasi (penerima_user_id, klaim_barang_id, jenis, judul, isi)
         VALUES (?, ?, ?, ?, ?)'
    );
    if (!$statement) {
        error_log('Interaksi Pengguna - Menyiapkan notifikasi: ' . $koneksi->error);
        return false;
    }

    $success = $statement->bind_param(
        'iisss',
        $recipientId,
        $claimId,
        $type,
        $title,
        $body
    ) && $statement->execute();

    if (!$success) {
        error_log('Interaksi Pengguna - Menyimpan notifikasi: ' . $statement->error);
    }
    $statement->close();

    return $success;
}

function interaksiSetFlash(string $type, string $message): void
{
    $_SESSION['flash_interaksi'] = ['type' => $type, 'message' => $message];
}

function interaksiTakeFlash(): ?array
{
    $flash = $_SESSION['flash_interaksi'] ?? null;
    unset($_SESSION['flash_interaksi']);

    return is_array($flash) && isset($flash['type'], $flash['message'])
        ? $flash
        : null;
}

function interaksiRedirect(string $url): void
{
    $parts = parse_url($url);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || !isset($parts['path'])) {
        interaksiRedirect('beranda.php');
    }

    $parameters = [];
    parse_str($parts['query'] ?? '', $parameters);
    $targetReturnTo = null;
    if (array_key_exists('return_to', $parameters)) {
        $targetReturnTo = $parameters['return_to'];
        unset($parameters['return_to']);
    }

    $targetQuery = $parameters !== []
        ? http_build_query($parameters, '', '&', PHP_QUERY_RFC3986)
        : '';
    $safeTarget = interaksiSafeReturnUrl(
        $parts['path'] . ($targetQuery !== '' ? '?' . $targetQuery : ''),
        ''
    );
    if ($safeTarget === '') {
        $safeTarget = 'beranda.php';
        $targetReturnTo = null;
    }

    $returnTo = interaksiSafeReturnUrl($targetReturnTo, '');
    if ($returnTo === '') {
        $returnTo = interaksiNavigationContext('');
    }
    if ($returnTo !== '') {
        $separator = strpos($safeTarget, '?') === false ? '?' : '&';
        $safeTarget .= $separator . 'return_to=' . rawurlencode($returnTo);
    }

    header('Location: ' . $safeTarget);
    exit;
}
