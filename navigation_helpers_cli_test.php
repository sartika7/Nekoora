<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Tests ini hanya dapat dijalankan melalui PHP CLI.\n");
    exit(2);
}

$testSessionDirectory = sys_get_temp_dir()
    . DIRECTORY_SEPARATOR
    . 'nekoora-navigation-test-'
    . bin2hex(random_bytes(8));
if (!mkdir($testSessionDirectory, 0700)) {
    fwrite(STDERR, "Tidak dapat membuat direktori session test.\n");
    exit(2);
}

ini_set('session.save_path', $testSessionDirectory);
ini_set('session.use_cookies', '0');
session_cache_limiter('');
$testSessionIds = [];
$newSessionId = static function () use (&$testSessionIds): string {
    $id = 'navcli' . bin2hex(random_bytes(8));
    $testSessionIds[] = $id;
    return $id;
};

register_shutdown_function(static function () use (&$testSessionIds, $testSessionDirectory): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    foreach (array_unique($testSessionIds) as $sessionId) {
        $sessionFile = $testSessionDirectory . DIRECTORY_SEPARATOR . 'sess_' . $sessionId;
        if (is_file($sessionFile)) {
            unlink($sessionFile);
        }
    }
    if (is_dir($testSessionDirectory)) {
        rmdir($testSessionDirectory);
    }
});

$mainSessionId = $newSessionId();
session_id($mainSessionId);
if (!session_start()) {
    fwrite(STDERR, "Tidak dapat memulai session CLI terisolasi.\n");
    exit(2);
}
$_SESSION = ['role' => 'user'];

require_once __DIR__ . '/navigation_helpers.php';

$assert = static function (bool $condition, string $name): void {
    if (!$condition) {
        throw new RuntimeException('GAGAL: ' . $name);
    }
    echo 'LULUS: ' . $name . PHP_EOL;
};

$switchSession = static function (string $sessionId, string $role): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    session_id($sessionId);
    if (!session_start()) {
        throw new RuntimeException('Tidak dapat mengganti session CLI test.');
    }
    if (!isset($_SESSION['role'])) {
        $_SESSION['role'] = $role;
    }
};

try {
    echo "Kelompok: kebijakan route dan parameter\n";
    $allowedSearchUrl = 'cari_barang.php?q=tas&jenis=Temuan&kategori=Elektronik&asal=klaim';
    $assert(
        navigationCanonicalUrl($allowedSearchUrl, 'user') === $allowedSearchUrl,
        'Parameter pencarian yang diizinkan dipertahankan'
    );
    $assert(
        navigationCanonicalUrl('detail_publik.php', 'guest') === null
            && navigationCanonicalUrl('detail_laporan.php', 'user') === null
            && navigationCanonicalUrl('interaksi.php', 'user') === null,
        'Parameter wajib detail dan percakapan harus tersedia'
    );
    foreach ([
        'detail_publik.php?id=0',
        'detail_publik.php?id=-1',
        'detail_publik.php?id=abc',
        'detail_laporan.php?id=0',
        'detail_laporan.php?id=-1',
        'detail_laporan.php?id=abc',
        'interaksi.php?klaim_id=0',
        'interaksi.php?klaim_id=-1',
        'interaksi.php?klaim_id=abc',
    ] as $invalidIdUrl) {
        $role = strpos($invalidIdUrl, 'detail_publik.php') === 0 ? 'guest' : 'user';
        $assert(
            navigationCanonicalUrl($invalidIdUrl, $role) === null,
            'ID nol, negatif, atau bukan angka ditolak: ' . $invalidIdUrl
        );
    }
    $assert(
        navigationCanonicalUrl('interaksi.php?klaim_id=1&before_at=2026-12-01%2010%3A30%3A00', 'user') === null
            && navigationCanonicalUrl('interaksi.php?klaim_id=1&before_id=2', 'user') === null
            && navigationCanonicalUrl('interaksi.php?klaim_id=1&before_at=2026-12-01%2010%3A30%3A00&before_id=2', 'user') !== null,
        'Cursor percakapan hanya diterima sebagai pasangan lengkap'
    );
    $assert(
        navigationCanonicalUrl('laporan.php?status=Menunggu', 'user') !== null
            && navigationCanonicalUrl('laporan.php?status=Ditolak', 'user') !== null
            && navigationCanonicalUrl('laporan.php?status=Arsip', 'user') === null,
        'Status laporan dibatasi ke nilai yang digunakan halaman'
    );
    $assert(
        navigationCanonicalUrl('cari_barang.php?asal=', 'user') === 'cari_barang.php'
            && navigationCanonicalUrl('detail_publik.php?id=5&asal=', 'guest') === 'detail_publik.php?id=5',
        'asal kosong dinormalisasi menjadi parameter yang dihilangkan'
    );
    $assert(
        navigationCanonicalUrl('https://example.invalid/path', 'user') === null
            && navigationCanonicalUrl('//example.invalid/path', 'user') === null
            && navigationCanonicalUrl('javascript:alert(1)', 'user') === null,
        'URL eksternal dan protocol-relative ditolak'
    );
    $assert(
        navigationCanonicalUrl('dashboard.php#akun', 'user') === null
            && navigationCanonicalUrl('hapus.php', 'admin') === null,
        'Route yang tidak diizinkan atau lintas role ditolak'
    );
    $assert(
        navigationCanonicalUrl('laporan.php?status=Selesai&status=Aktif', 'user') === null
            && navigationCanonicalUrl('laporan.php?status=Selesai&unknown=1', 'user') === null,
        'Parameter duplikat dan parameter di luar allowlist ditolak'
    );
    $assert(
        navigationCanonicalUrl(
            'detail_laporan.php?id=5&nav_token=' . str_repeat('a', NEKOORA_NAVIGATION_TOKEN_LENGTH)
                . '&return_to=laporan.php%3Fstatus%3DAktif',
            'user'
        ) === 'detail_laporan.php?id=5',
        'nav_token dan return_to dibersihkan dari URL kanonis'
    );
    echo "Kelompok: kompatibilitas return_to dan token\n";
    $_GET = ['return_to' => 'detail_publik.php?id=5&asal=index'];
    $_POST = [];
    $assert(
        navigationReadLegacyReturnTo('user') === 'detail_publik.php?id=5&asal=index',
        'return_to internal lama yang valid diterima'
    );
    $_GET = ['return_to' => 'https://example.invalid/detail_publik.php?id=5'];
    $assert(navigationReadLegacyReturnTo('user') === null, 'return_to eksternal ditolak');
    $_GET = ['return_to' => '//example.invalid/detail_publik.php?id=5'];
    $assert(navigationReadLegacyReturnTo('user') === null, 'return_to protocol-relative ditolak');
    $_GET = ['return_to' => 'javascript:alert(1)'];
    $assert(navigationReadLegacyReturnTo('user') === null, 'return_to dengan protokol berbahaya ditolak');
    $_GET = ['return_to' => 'index.php#laporan'];
    $assert(navigationReadLegacyReturnTo('user') === null, 'Fragment tidak valid untuk return_to lama');
    $_GET = ['return_to' => 'dashboard.php#verifikasi'];
    $assert(navigationReadLegacyReturnTo('admin') === null, 'Route baru di luar allowlist return_to lama ditolak');
    $_GET = ['return_to' => 'detail_publik.php?id=5'];
    $_POST = ['return_to' => 'detail_publik.php?id=6'];
    $assert(navigationReadLegacyReturnTo('user') === null, 'return_to GET dan POST yang berbeda ditolak');
    $_GET = [
        'return_to' => 'detail_publik.php?id=5',
        'nav_token' => str_repeat('b', NEKOORA_NAVIGATION_TOKEN_LENGTH),
    ];
    $assert(
        navigationConsumeRequestToken() === str_repeat('b', NEKOORA_NAVIGATION_TOKEN_LENGTH)
            && !array_key_exists('nav_token', $_GET)
            && isset($_GET['return_to']),
        'Token dapat dikonsumsi tanpa menghapus return_to untuk helper lama'
    );
    $_GET = [];
    $_POST = ['return_to' => 'detail_publik.php?id=5', 'nav_token' => str_repeat('d', NEKOORA_NAVIGATION_TOKEN_LENGTH)];
    $assert(
        navigationConsumeRequestToken() === str_repeat('d', NEKOORA_NAVIGATION_TOKEN_LENGTH)
            && !array_key_exists('nav_token', $_POST)
            && isset($_POST['return_to']),
        'Token POST dapat dikonsumsi sementara return_to tetap tersedia'
    );
    $_POST = [];

    echo "Kelompok: tiket kembali dan idempotensi\n";
    $backToken = navigationStartContext('beranda.php');
    $backA = 'beranda.php';
    $backB = 'laporan.php?status=Selesai';
    $backC = 'detail_laporan.php?id=5';
    $assert(
        navigationStartContext($backB, $backToken) === $backToken
            && navigationStartContext($backC, $backToken) === $backToken,
        'Navigasi normal tetap mendaftarkan perpindahan pada konteks aktif'
    );
    $stackAtC = navigationReadContext($backToken)['history'];
    $firstBackTicket = navigationCreateBackTicket($backToken);
    $assert(
        is_string($firstBackTicket)
            && navigationReadContext($backToken)['history'] === $stackAtC,
        'Penerbitan tiket tidak mengubah stack'
    );
    $firstRenderedBackUrl = navigationBackTicketUrl($backToken);
    $secondRenderedBackUrl = navigationBackTicketUrl($backToken);
    parse_str((string) parse_url((string) $firstRenderedBackUrl, PHP_URL_QUERY), $firstRenderedParameters);
    $assert(
        $firstRenderedBackUrl !== null
            && $secondRenderedBackUrl !== null
            && $firstRenderedBackUrl !== $secondRenderedBackUrl
            && isset($firstRenderedParameters['nav_back'])
            && navigationReadContext($backToken)['history'] === $stackAtC,
        'Render tombol Kembali berulang tidak mengubah riwayat'
    );
    $backResultB = navigationConsumeBackTicket($firstBackTicket, $backToken, $backB);
    $assert(
        $backResultB['status'] === 'consumed'
            && $backResultB['target'] === $backB
            && is_string($backResultB['redirect_url'])
            && strpos($backResultB['redirect_url'], 'nav_back=') === false
            && (navigationReadContext($backToken)['history'] ?? []) === [$backA, $backB],
        'A ke B ke C kembali ke B dan menghasilkan redirect bersih'
    );
    navigationStartContext($backB, $backToken);
    $stackAtB = navigationReadContext($backToken)['history'];
    $replayedBackResultB = navigationConsumeBackTicket($firstBackTicket, $backToken, $backB);
    $assert(
        $replayedBackResultB['status'] === 'replay'
            && $replayedBackResultB['redirect_url'] === $backResultB['redirect_url']
            && navigationReadContext($backToken)['history'] === $stackAtB,
        'Replay tiket dan refresh setelah kembali tidak mengubah stack'
    );
    $backResultA = navigationConsumeBackTicket(
        navigationCreateBackTicket($backToken),
        $backToken,
        $backA
    );
    $assert(
        $backResultA['status'] === 'consumed'
            && $backResultA['target'] === $backA
            && (navigationReadContext($backToken)['history'] ?? []) === [$backA],
        'Tiket berikutnya membawa kembali dari B ke A'
    );

    $staleToken = navigationStartContext('beranda.php');
    navigationRegisterTransition($staleToken, 'laporan.php?status=Aktif');
    navigationRegisterTransition($staleToken, 'detail_laporan.php?id=6');
    $staleTicket = navigationCreateBackTicket($staleToken);
    navigationRegisterTransition($staleToken, 'profil.php');
    $staleStack = navigationReadContext($staleToken)['history'];
    $staleResult = navigationConsumeBackTicket(
        $staleTicket,
        $staleToken,
        'laporan.php?status=Aktif'
    );
    $assert(
        $staleResult['status'] === 'stale'
            && navigationReadContext($staleToken)['history'] === $staleStack,
        'Tiket stale ditolak tanpa mutasi stack'
    );

    $expiryToken = navigationStartContext('beranda.php');
    navigationRegisterTransition($expiryToken, 'laporan.php?status=Aktif');
    $expiredTicket = navigationCreateBackTicket($expiryToken);
    $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY][$expiredTicket]['expires_at'] = time() - 1;
    $expiryStack = navigationReadContext($expiryToken)['history'];
    $expiredResult = navigationConsumeBackTicket(
        $expiredTicket,
        $expiryToken,
        'beranda.php'
    );
    $assert(
        $expiredResult['status'] === 'expired'
            && navigationReadContext($expiryToken)['history'] === $expiryStack,
        'Tiket kedaluwarsa ditolak tanpa mutasi stack'
    );

    $otherBackToken = navigationStartContext('profil.php');
    navigationRegisterTransition($otherBackToken, 'laporan.php?status=Menunggu');
    $wrongContextStack = navigationReadContext($otherBackToken)['history'];
    $wrongContextResult = navigationConsumeBackTicket(
        $staleTicket,
        $otherBackToken,
        'laporan.php?status=Aktif'
    );
    $corruptResult = navigationConsumeBackTicket(
        (($staleTicket[0] ?? '') === 'a' ? 'b' : 'a') . substr((string) $staleTicket, 1),
        $staleToken,
        'laporan.php?status=Aktif'
    );
    $assert(
        $wrongContextResult['status'] === 'wrong_context'
            && $corruptResult['status'] === 'invalid'
            && navigationReadContext($otherBackToken)['history'] === $wrongContextStack
            && navigationReadContext($staleToken)['history'] === $staleStack,
        'Tiket dari konteks lain atau tiket rusak ditolak tanpa mutasi'
    );

    $boundedTicketToken = navigationStartContext('beranda.php');
    navigationRegisterTransition($boundedTicketToken, 'laporan.php?status=Aktif');
    for ($ticketIndex = 0; $ticketIndex < NEKOORA_NAVIGATION_MAX_BACK_TICKETS + 5; $ticketIndex++) {
        navigationCreateBackTicket($boundedTicketToken);
    }
    $assert(
        count($_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY])
            <= NEKOORA_NAVIGATION_MAX_BACK_TICKETS,
        'Jumlah tiket kembali dibatasi'
    );
    $boundedTicket = array_key_first($_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY]);
    $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY][$boundedTicket]['expires_at']
        = time() - NEKOORA_NAVIGATION_BACK_TICKET_TTL - 1;
    navigationCreateBackTicket($boundedTicketToken);
    $assert(
        !array_key_exists($boundedTicket, $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY]),
        'Tiket expired dibersihkan sesuai TTL'
    );

    $tabA = navigationStartContext('index.php');
    $tabB = navigationStartContext('laporan.php?status=Selesai');
    $assert($tabA !== $tabB, 'Dua tab memperoleh token konteks berbeda');

    $pageB = $allowedSearchUrl;
    $pageC = 'detail_publik.php?id=5&q=tas&jenis=Temuan&kategori=Elektronik&asal=pencarian';
    $assert(navigationRegisterTransition($tabA, $pageB), 'Perpindahan A ke B dicatat');
    $assert(navigationRegisterTransition($tabA, $pageC), 'Perpindahan B ke C dicatat');
    $historyBeforeRefresh = navigationReadContext($tabA)['history'] ?? [];
    $assert(
        !navigationRegisterTransition($tabA, $pageC)
            && count(navigationReadContext($tabA)['history'] ?? []) === count($historyBeforeRefresh),
        'Refresh halaman aktif tidak menggandakan riwayat'
    );
    $assert(
        navigationGetBackTarget($tabA) === $pageB
            && navigationTakeBackTarget($tabA) === $pageB
            && navigationTakeBackTarget($tabA) === 'index.php',
        'Alur A ke B ke C kembali ke B lalu A'
    );
    $assert(
        (navigationReadContext($tabB)['history'] ?? []) === ['laporan.php?status=Selesai'],
        'Perubahan riwayat tab A tidak menimpa tab B'
    );

    $tokenizedUrl = navigationUrlWithToken('detail_laporan.php?id=5', $tabB);
    parse_str((string) parse_url((string) $tokenizedUrl, PHP_URL_QUERY), $tokenizedParameters);
    $assert(
        $tokenizedUrl !== null
            && ($tokenizedParameters['id'] ?? null) === '5'
            && ($tokenizedParameters['nav_token'] ?? null) === $tabB,
        'Token dapat dipertahankan pada URL internal dengan parameter halaman'
    );
    $legacyUrl = 'detail_laporan.php?id=5&return_to='
        . rawurlencode('laporan.php?status=Aktif');
    $redirectUrl = navigationRedirectUrl($legacyUrl, $tabB);
    parse_str((string) parse_url($redirectUrl, PHP_URL_QUERY), $redirectParameters);
    $assert(
        ($redirectParameters['return_to'] ?? null) === 'laporan.php?status=Aktif'
            && ($redirectParameters['nav_token'] ?? null) === $tabB,
        'Adapter redirect mempertahankan return_to valid dan nav_token'
    );
    $assert(
        navigationReadContext(str_repeat('a', NEKOORA_NAVIGATION_TOKEN_LENGTH)) === null
            && navigationUrlWithToken('https://example.invalid', $tabB) === null
            && navigationUrlWithToken(
                'detail_laporan.php?id=5&return_to=https%3A%2F%2Fexample.invalid',
                $tabB
            ) === null
            && navigationUrlWithToken(
                'detail_laporan.php?id=5&nav_token=' . str_repeat('c', NEKOORA_NAVIGATION_TOKEN_LENGTH),
                $tabB
            ) === null,
        'Token asing dan tujuan eksternal tidak dapat digunakan'
    );
    $assert(
        navigationCanonicalUrl(
            'laporan.php?status=Selesai&nav_back=' . str_repeat('e', NEKOORA_NAVIGATION_TOKEN_LENGTH),
            'user'
        ) === 'laporan.php?status=Selesai',
        'Tiket kembali dibersihkan dari URL kanonis'
    );
    $_GET = ['nav_back' => str_repeat('f', NEKOORA_NAVIGATION_TOKEN_LENGTH)];
    $assert(
        navigationConsumeRequestBackTicket() === str_repeat('f', NEKOORA_NAVIGATION_TOKEN_LENGTH)
            && !array_key_exists('nav_back', $_GET),
        'Tiket request dapat dikonsumsi tanpa meninggalkan metadata di GET'
    );
    $_GET = [];

    echo "Kelompok: pengecualian request non-navigasi\n";
    $assert(
        navigationIsNonNavigationalRequest(
            'detail_publik.php',
            ['id' => '5', 'foto' => '1']
        )
            && navigationIsNonNavigationalRequest(
                'beranda.php',
                ['ajax' => 'laporan_lokasi', 'lokasi_id' => '5']
            ),
        'Request foto dan AJAX tidak didaftarkan sebagai halaman'
    );
    foreach (['wilayah.php', 'cek_login.php', 'proses_daftar.php', 'hapus.php', 'logout.php'] as $endpoint) {
        $assert(
            navigationIsNonNavigationalRequest($endpoint, []),
            'Endpoint non-navigasi dikecualikan: ' . $endpoint
        );
    }
    $assert(
        navigationIsNonNavigationalRequest('user_campus_map.php', []),
        'Include peta kampus tidak didaftarkan sebagai halaman'
    );

    echo "Kelompok: isolasi konteks dan perubahan role\n";
    $sourceContexts = $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY];
    $otherSessionId = $newSessionId();
    $switchSession($otherSessionId, 'user');
    $otherBinding = bin2hex(random_bytes(32));
    $_SESSION[NEKOORA_NAVIGATION_BINDING_KEY] = $otherBinding;
    $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = $sourceContexts;
    $assert(
        navigationReadContext($tabB) === null,
        'Token dan data konteks dari session lain ditolak'
    );

    $switchSession($mainSessionId, 'admin');
    $_SESSION['role'] = 'admin';
    $assert(
        navigationReadContext($tabB) === null
            && navigationCanonicalUrl('dashboard.php#verifikasi', 'admin') === 'dashboard.php#verifikasi'
            && navigationCanonicalUrl(navigationFallbackUrl('admin'), 'admin') === 'dashboard.php#ringkasan',
        'Konteks user ditolak setelah role berubah, route admin tervalidasi'
    );

    $switchSession($mainSessionId, 'user');
    $_SESSION['role'] = 'user';
    $sessionBoundToken = navigationStartContext('profil.php');
    $copiedSessionState = $_SESSION;
    $rotatedSessionId = $newSessionId();
    $switchSession($rotatedSessionId, 'user');
    $_SESSION = $copiedSessionState;
    $assert(
        navigationReadContext($sessionBoundToken) === null
            && ($_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] ?? []) === [],
        'Token lama ditolak setelah session ID berubah'
    );
    $rotatedSessionToken = navigationStartContext('profil.php');
    $assert(
        $rotatedSessionToken !== $sessionBoundToken
            && (navigationReadContext($rotatedSessionToken)['role'] ?? null) === 'user',
        'Konteks baru dibuat dengan binding session aktif'
    );
    $switchSession($mainSessionId, 'user');
    $_SESSION['role'] = 'user';

    $expiredToken = navigationStartContext('profil.php');
    $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY][$expiredToken]['updated_at']
        = time() - NEKOORA_NAVIGATION_CONTEXT_TTL - 1;
    $assert(
        navigationReadContext($expiredToken) === null
            && navigationReturnTarget($expiredToken) === 'beranda.php',
        'Konteks kedaluwarsa dihapus dan kembali memakai fallback aman'
    );
    $freshToken = navigationStartContext('profil.php', $expiredToken);
    $assert(
        $freshToken !== $expiredToken
            && (navigationReadContext($freshToken)['history'] ?? []) === ['profil.php'],
        'Halaman tanpa konteks aktif memulai riwayat baru'
    );
    navigationRegisterTransition($freshToken, 'laporan.php?status=Aktif');
    navigationRegisterTransition($freshToken, 'detail_laporan.php?id=5');
    $assert(
        navigationRegisterTransition($freshToken, 'laporan.php?status=Aktif', 'back')
            && (navigationReadContext($freshToken)['history'] ?? [])
                === ['profil.php', 'laporan.php?status=Aktif'],
        'Perpindahan kembali memangkas riwayat setelah tujuan'
    );

    $boundedHistoryToken = navigationStartContext('beranda.php');
    for ($index = 1; $index <= 25; $index++) {
        navigationRegisterTransition($boundedHistoryToken, 'detail_laporan.php?id=' . $index);
    }
    $boundedHistoryCount = count(navigationReadContext($boundedHistoryToken)['history'] ?? []);
    for ($index = 0; $index < 10; $index++) {
        navigationStartContext('beranda.php');
    }
    $assert(
        $boundedHistoryCount === NEKOORA_NAVIGATION_MAX_HISTORY
            && count($_SESSION[NEKOORA_NAVIGATION_SESSION_KEY]) <= NEKOORA_NAVIGATION_MAX_CONTEXTS,
        'Panjang riwayat dan jumlah konteks per session dibatasi'
    );

    $guestSessionId = $newSessionId();
    $switchSession($guestSessionId, 'guest');
    $guestToken = navigationStartContext('index.php');
    $assert(
        navigationReturnTarget($guestToken) === 'index.php',
        'Konteks langsung pengunjung memakai fallback publik'
    );
    $_SESSION['role'] = 'user';
    $userTokenAfterLogin = navigationStartContextAfterRoleChange('beranda.php');
    $assert(
        $userTokenAfterLogin !== $guestToken
            && navigationReadContext($guestToken) === null
            && (navigationReadContext($userTokenAfterLogin)['role'] ?? null) === 'user',
        'Token guest tidak dipindahkan ke konteks user setelah perubahan role'
    );

    echo "Semua pengujian navigasi CLI lulus.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
