<?php

if (!defined('NEKOORA_NAVIGATION_SESSION_KEY')) {
    define('NEKOORA_NAVIGATION_SESSION_KEY', '__nekoora_navigation_v1');
}
if (!defined('NEKOORA_NAVIGATION_BINDING_KEY')) {
    define('NEKOORA_NAVIGATION_BINDING_KEY', '__nekoora_navigation_binding_v1');
}
if (!defined('NEKOORA_NAVIGATION_IDENTITY_KEY')) {
    define('NEKOORA_NAVIGATION_IDENTITY_KEY', '__nekoora_navigation_identity_v1');
}
if (!defined('NEKOORA_NAVIGATION_BACK_TICKETS_KEY')) {
    define('NEKOORA_NAVIGATION_BACK_TICKETS_KEY', '__nekoora_navigation_back_tickets_v1');
}
if (!defined('NEKOORA_NAVIGATION_TOKEN_LENGTH')) {
    define('NEKOORA_NAVIGATION_TOKEN_LENGTH', 64);
}
if (!defined('NEKOORA_NAVIGATION_CONTEXT_TTL')) {
    define('NEKOORA_NAVIGATION_CONTEXT_TTL', 1800);
}
if (!defined('NEKOORA_NAVIGATION_MAX_HISTORY')) {
    define('NEKOORA_NAVIGATION_MAX_HISTORY', 20);
}
if (!defined('NEKOORA_NAVIGATION_MAX_CONTEXTS')) {
    define('NEKOORA_NAVIGATION_MAX_CONTEXTS', 8);
}
if (!defined('NEKOORA_NAVIGATION_BACK_TICKET_TTL')) {
    define('NEKOORA_NAVIGATION_BACK_TICKET_TTL', 120);
}
if (!defined('NEKOORA_NAVIGATION_MAX_BACK_TICKETS')) {
    define('NEKOORA_NAVIGATION_MAX_BACK_TICKETS', 32);
}

function navigationEnsureSession(): void
{
    if (session_status() === PHP_SESSION_NONE && !session_start()) {
        throw new RuntimeException('Tidak dapat memulai session navigasi.');
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session navigasi tidak aktif.');
    }
}

function navigationCurrentRole(): string
{
    navigationEnsureSession();
    $role = $_SESSION['role'] ?? 'guest';
    if (!is_string($role) || !in_array($role, ['guest', 'user', 'admin'], true)) {
        throw new UnexpectedValueException('Role session tidak valid untuk navigasi.');
    }

    return $role;
}

function navigationRoutePolicies(): array
{
    $publicRoles = ['guest', 'user', 'admin'];

    return [
        'index.php' => [
            'roles' => $publicRoles,
            'parameters' => ['required' => [], 'optional' => []],
            'fragments' => ['beranda', 'cara-kerja', 'laporan', 'pencarian'],
        ],
        'cari_barang.php' => [
            'roles' => $publicRoles,
            'parameters' => ['required' => [], 'optional' => ['q', 'jenis', 'kategori', 'asal']],
            'fragments' => [],
        ],
        'detail_publik.php' => [
            'roles' => $publicRoles,
            'parameters' => [
                'required' => ['id'],
                'optional' => ['q', 'jenis', 'kategori', 'asal'],
            ],
            'fragments' => [],
        ],
        'belajar.html' => [
            'roles' => ['guest'],
            'parameters' => ['required' => [], 'optional' => []],
            'fragments' => ['form-login', 'form-daftar'],
        ],
        'beranda.php' => [
            'roles' => ['user'],
            'parameters' => ['required' => [], 'optional' => []],
            'fragments' => ['beranda', 'peta-kampus'],
        ],
        'laporan.php' => [
            'roles' => ['user'],
            'parameters' => ['required' => [], 'optional' => ['status']],
            'fragments' => [],
        ],
        'detail_laporan.php' => [
            'roles' => ['user'],
            'parameters' => ['required' => ['id'], 'optional' => []],
            'fragments' => [],
        ],
        'buat_laporan.php' => [
            'roles' => ['user'],
            'parameters' => ['required' => [], 'optional' => ['jenis']],
            'fragments' => [],
        ],
        'klaim.php' => [
            'roles' => ['user'],
            'parameters' => ['required' => [], 'optional' => ['laporan_id']],
            'fragments' => [],
        ],
        'interaksi.php' => [
            'roles' => ['user'],
            'parameters' => [
                'required' => ['klaim_id'],
                'optional' => ['before_at', 'before_id'],
            ],
            'fragments' => [],
        ],
        'notifikasi.php' => [
            'roles' => ['user'],
            'parameters' => ['required' => [], 'optional' => ['page']],
            'fragments' => [],
        ],
        'profil.php' => [
            'roles' => ['user'],
            'parameters' => ['required' => [], 'optional' => []],
            'fragments' => [],
        ],
        'peta_kampus.php' => [
            'roles' => ['user'],
            'parameters' => ['required' => [], 'optional' => []],
            'fragments' => [],
        ],
        'dashboard.php' => [
            'roles' => ['admin'],
            'parameters' => ['required' => [], 'optional' => []],
            'fragments' => ['ringkasan', 'verifikasi', 'statistik', 'akun'],
        ],
    ];
}

function navigationExtractUrlMetadata($url): ?array
{
    if (
        !is_string($url)
        || $url === ''
        || strlen($url) > 2000
        || strpos($url, '\\') !== false
        || preg_match('/[\x00-\x1F\x7F]/', $url) === 1
        || preg_match('/%(?![0-9A-Fa-f]{2})/', $url) === 1
    ) {
        return null;
    }

    $parts = parse_url($url);
    if (
        $parts === false
        || isset($parts['scheme'])
        || isset($parts['host'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['port'])
        || !isset($parts['path'])
    ) {
        return null;
    }

    $remainingPairs = [];
    $metadata = ['nav_token' => null, 'return_to' => null, 'nav_back' => null];
    $seenMetadata = [];
    $query = $parts['query'] ?? '';
    if ($query !== '') {
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                return null;
            }

            $pairParts = explode('=', $pair, 2);
            $name = urldecode($pairParts[0]);
            if (array_key_exists($name, $metadata)) {
                if (isset($seenMetadata[$name])) {
                    return null;
                }
                $seenMetadata[$name] = true;
                $value = urldecode($pairParts[1] ?? '');
                if (
                    in_array($name, ['nav_token', 'nav_back'], true)
                    && preg_match('/\A[a-f0-9]{64}\z/', $value) !== 1
                ) {
                    return null;
                }
                $metadata[$name] = $value;
                continue;
            }

            $remainingPairs[] = $pair;
        }
    }

    $cleanUrl = $parts['path']
        . ($remainingPairs !== [] ? '?' . implode('&', $remainingPairs) : '')
        . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');

    return [
        'url' => $cleanUrl,
        'nav_token' => $metadata['nav_token'],
        'return_to' => $metadata['return_to'],
        'nav_back' => $metadata['nav_back'],
    ];
}

function navigationCanonicalUrl($url, ?string $role = null): ?string
{
    if ($role === null) {
        $role = navigationCurrentRole();
    }
    if (!in_array($role, ['guest', 'user', 'admin'], true)) {
        return null;
    }
    $metadata = navigationExtractUrlMetadata($url);
    if ($metadata === null) {
        return null;
    }
    $parts = parse_url($metadata['url']);

    $policies = navigationRoutePolicies();
    $path = $parts['path'];
    if (
        !isset($policies[$path])
        || !in_array($role, $policies[$path]['roles'], true)
    ) {
        return null;
    }

    $requiredParameters = $policies[$path]['parameters']['required'];
    $optionalParameters = $policies[$path]['parameters']['optional'];
    $allowedParameters = array_merge($requiredParameters, $optionalParameters);
    $parameters = [];
    $query = $parts['query'] ?? '';
    if ($query !== '') {
        $seenNames = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                return null;
            }

            $name = urldecode(explode('=', $pair, 2)[0]);
            if (
                $name === ''
                || in_array($name, $seenNames, true)
                || !in_array($name, $allowedParameters, true)
            ) {
                return null;
            }
            $seenNames[] = $name;
        }

        parse_str($query, $parameters);
        if (
            !is_array($parameters)
            || array_diff(array_keys($parameters), $allowedParameters) !== []
        ) {
            return null;
        }
    }

    foreach ($requiredParameters as $requiredParameter) {
        if (!array_key_exists($requiredParameter, $parameters)) {
            return null;
        }
    }

    if (array_key_exists('asal', $parameters) && $parameters['asal'] === '') {
        unset($parameters['asal']);
    }

    foreach ($parameters as $key => $value) {
        if (!is_string($value) || strlen($value) > 400) {
            return null;
        }

        if (in_array($key, ['id', 'klaim_id', 'laporan_id', 'page', 'before_id'], true)) {
            if (
                preg_match('/\A[1-9][0-9]*\z/', $value) !== 1
                || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            ) {
                return null;
            }
        } elseif ($key === 'jenis' && $value !== '' && !in_array($value, ['Kehilangan', 'Temuan'], true)) {
            return null;
        } elseif ($key === 'asal') {
            $allowedOrigins = $path === 'cari_barang.php'
                ? ['klaim']
                : ['klaim', 'pencarian', 'index'];
            if (!in_array($value, $allowedOrigins, true)) {
                return null;
            }
        } elseif ($key === 'status') {
            if (!in_array($value, ['Menunggu', 'Aktif', 'Diproses', 'Selesai', 'Ditolak'], true)) {
                return null;
            }
        } elseif (in_array($key, ['q', 'kategori'], true)) {
            if (
                preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x1F\x7F]/', $value) === 1
            ) {
                return null;
            }
        } elseif ($key === 'before_at') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
            if (!$date || $date->format('Y-m-d H:i:s') !== $value) {
                return null;
            }
        }
    }

    if (
        array_key_exists('before_at', $parameters)
        !== array_key_exists('before_id', $parameters)
    ) {
        return null;
    }

    $fragment = $parts['fragment'] ?? '';
    if (
        $fragment !== ''
        && !in_array(rawurldecode($fragment), $policies[$path]['fragments'], true)
    ) {
        return null;
    }

    $canonicalQuery = $parameters !== []
        ? http_build_query($parameters, '', '&', PHP_QUERY_RFC3986)
        : '';
    $canonicalUrl = $path
        . ($canonicalQuery !== '' ? '?' . $canonicalQuery : '')
        . ($fragment !== '' ? '#' . rawurldecode($fragment) : '');

    return strlen($canonicalUrl) <= 2000 ? $canonicalUrl : null;
}

function navigationValidateLegacyReturnTarget($value, string $role): ?string
{
    $metadata = navigationExtractUrlMetadata($value);
    if (
        $metadata === null
        || $metadata['nav_token'] !== null
        || $metadata['return_to'] !== null
        || $metadata['nav_back'] !== null
    ) {
        return null;
    }

    $parts = parse_url($metadata['url']);
    $legacyRoutes = [
        'beranda.php',
        'laporan.php',
        'detail_laporan.php',
        'buat_laporan.php',
        'klaim.php',
        'interaksi.php',
        'notifikasi.php',
        'profil.php',
        'peta_kampus.php',
        'cari_barang.php',
        'detail_publik.php',
        'index.php',
    ];
    if (
        $parts === false
        || isset($parts['fragment'])
        || !in_array($parts['path'] ?? '', $legacyRoutes, true)
    ) {
        return null;
    }

    return navigationCanonicalUrl($metadata['url'], $role);
}

function navigationReadLegacyReturnTo(?string $role = null): ?string
{
    $role = $role ?? navigationCurrentRole();
    if (!in_array($role, ['guest', 'user', 'admin'], true)) {
        return null;
    }

    $hasGet = array_key_exists('return_to', $_GET);
    $hasPost = array_key_exists('return_to', $_POST);
    if (!$hasGet && !$hasPost) {
        return null;
    }

    $getTarget = $hasGet
        ? navigationValidateLegacyReturnTarget($_GET['return_to'], $role)
        : null;
    $postTarget = $hasPost
        ? navigationValidateLegacyReturnTarget($_POST['return_to'], $role)
        : null;

    if (($hasGet && $getTarget === null) || ($hasPost && $postTarget === null)) {
        return null;
    }
    if ($hasGet && $hasPost && $getTarget !== $postTarget) {
        return null;
    }

    return $hasPost ? $postTarget : $getTarget;
}

function navigationIsNonNavigationalRequest(
    ?string $scriptName = null,
    ?array $query = null
): bool {
    $scriptName = $scriptName ?? ($_SERVER['SCRIPT_NAME'] ?? '');
    $query = $query ?? (isset($_GET) && is_array($_GET) ? $_GET : []);
    if (!is_string($scriptName)) {
        return false;
    }

    $route = basename(str_replace('\\', '/', $scriptName));
    $nonNavigationalRoutes = [
        'wilayah.php',
        'cek_login.php',
        'proses_daftar.php',
        'hapus.php',
        'logout.php',
        'user_campus_map.php',
        'public_layout_header.php',
        'user_layout_sidebar.php',
        'user_layout_topbar.php',
        'interaksi_helpers.php',
        'navigation_helpers.php',
        'navigation_helpers_cli_test.php',
        'koneksi.php',
        'cek_koneksi.php',
    ];
    if (in_array($route, $nonNavigationalRoutes, true)) {
        return true;
    }

    if ($route === 'detail_publik.php' && array_key_exists('foto', $query)) {
        return true;
    }

    return $route === 'beranda.php'
        && (array_key_exists('ajax', $query) || array_key_exists('lokasi_id', $query));
}

function navigationSessionBinding(): string
{
    navigationEnsureSession();
    $role = navigationCurrentRole();
    $identity = hash('sha256', session_id() . "\0" . $role);
    $binding = $_SESSION[NEKOORA_NAVIGATION_BINDING_KEY] ?? null;
    $boundIdentity = $_SESSION[NEKOORA_NAVIGATION_IDENTITY_KEY] ?? null;
    if (
        !is_string($binding)
        || preg_match('/\A[a-f0-9]{64}\z/', $binding) !== 1
        || !is_string($boundIdentity)
        || !hash_equals($identity, $boundIdentity)
    ) {
        $_SESSION[NEKOORA_NAVIGATION_BINDING_KEY] = bin2hex(random_bytes(32));
        $_SESSION[NEKOORA_NAVIGATION_IDENTITY_KEY] = $identity;
        $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = [];
        $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY] = [];
    }

    return $_SESSION[NEKOORA_NAVIGATION_BINDING_KEY];
}

function navigationPurgeBackTickets(): void
{
    $tickets = $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY] ?? [];
    if (!is_array($tickets)) {
        $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY] = [];
        return;
    }

    $now = time();
    foreach ($tickets as $ticket => $record) {
        if (
            !is_string($ticket)
            || preg_match('/\A[a-f0-9]{64}\z/', $ticket) !== 1
            || !is_array($record)
            || !isset($record['created_at'], $record['expires_at'])
            || !is_int($record['created_at'])
            || !is_int($record['expires_at'])
            || $record['expires_at'] < $now
        ) {
            unset($tickets[$ticket]);
        }
    }

    while (count($tickets) > NEKOORA_NAVIGATION_MAX_BACK_TICKETS) {
        $oldestTicket = null;
        $oldestCreatedAt = PHP_INT_MAX;
        foreach ($tickets as $ticket => $record) {
            $createdAt = $record['created_at'] ?? 0;
            if ($createdAt < $oldestCreatedAt) {
                $oldestCreatedAt = $createdAt;
                $oldestTicket = $ticket;
            }
        }

        if ($oldestTicket === null) {
            break;
        }
        unset($tickets[$oldestTicket]);
    }

    $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY] = $tickets;
}

function navigationPurgeContexts(): void
{
    $role = navigationCurrentRole();
    $binding = navigationSessionBinding();
    $contexts = $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] ?? [];
    if (!is_array($contexts)) {
        $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = [];
        return;
    }

    $now = time();
    foreach ($contexts as $token => $context) {
        if (
            !is_string($token)
            || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1
            || !is_array($context)
            || ($context['binding'] ?? null) !== $binding
            || ($context['role'] ?? null) !== $role
            || !isset($context['updated_at'])
            || !is_int($context['updated_at'])
            || !isset($context['revision'])
            || !is_int($context['revision'])
            || $context['revision'] < 1
            || $context['updated_at'] > $now
            || $context['updated_at'] < $now - NEKOORA_NAVIGATION_CONTEXT_TTL
            || !isset($context['history'])
            || !is_array($context['history'])
            || count($context['history']) < 1
            || count($context['history']) > NEKOORA_NAVIGATION_MAX_HISTORY
        ) {
            unset($contexts[$token]);
            continue;
        }

        $validHistory = true;
        foreach ($context['history'] as $entry) {
            if (navigationCanonicalUrl($entry, $role) !== $entry) {
                $validHistory = false;
                break;
            }
        }
        if (!$validHistory) {
            unset($contexts[$token]);
        }
    }

    $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = $contexts;
}

function navigationRequestToken(): ?string
{
    $getToken = array_key_exists('nav_token', $_GET) ? $_GET['nav_token'] : null;
    $postToken = array_key_exists('nav_token', $_POST) ? $_POST['nav_token'] : null;

    if ($getToken !== null && $postToken !== null) {
        if (
            !is_string($getToken)
            || !is_string($postToken)
            || !hash_equals($getToken, $postToken)
        ) {
            return null;
        }
    }

    $token = $postToken ?? $getToken;
    return is_string($token)
        && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1
        ? $token
        : null;
}

function navigationConsumeRequestToken(): ?string
{
    $token = navigationRequestToken();
    unset($_GET['nav_token'], $_POST['nav_token']);
    return $token;
}

function navigationConsumeRequestBackTicket(): ?string
{
    $getTicket = array_key_exists('nav_back', $_GET) ? $_GET['nav_back'] : null;
    $postTicket = array_key_exists('nav_back', $_POST) ? $_POST['nav_back'] : null;
    unset($_GET['nav_back'], $_POST['nav_back']);

    if ($getTicket !== null && $postTicket !== null) {
        if (
            !is_string($getTicket)
            || !is_string($postTicket)
            || !hash_equals($getTicket, $postTicket)
        ) {
            return null;
        }
    }

    $ticket = $postTicket ?? $getTicket;
    return is_string($ticket)
        && preg_match('/\A[a-f0-9]{64}\z/', $ticket) === 1
        ? $ticket
        : null;
}

function navigationReadContext(?string $token = null): ?array
{
    navigationEnsureSession();
    navigationPurgeContexts();
    $token = $token ?? navigationRequestToken();
    if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
        return null;
    }

    $context = $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY][$token] ?? null;
    if (!is_array($context)) {
        return null;
    }

    return [
        'token' => $token,
        'role' => $context['role'],
        'history' => array_values($context['history']),
        'current' => end($context['history']),
        'revision' => $context['revision'],
        'updated_at' => $context['updated_at'],
        'expires_at' => $context['updated_at'] + NEKOORA_NAVIGATION_CONTEXT_TTL,
    ];
}

function navigationCreateContext(string $canonicalUrl, string $role): string
{
    $binding = navigationSessionBinding();
    $contexts = $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] ?? [];
    if (!is_array($contexts)) {
        $contexts = [];
    }

    while (count($contexts) >= NEKOORA_NAVIGATION_MAX_CONTEXTS) {
        $oldestToken = null;
        $oldestUpdatedAt = PHP_INT_MAX;
        foreach ($contexts as $token => $context) {
            $updatedAt = is_array($context) && isset($context['updated_at'])
                ? (int) $context['updated_at']
                : 0;
            if ($updatedAt < $oldestUpdatedAt) {
                $oldestUpdatedAt = $updatedAt;
                $oldestToken = $token;
            }
        }

        if ($oldestToken === null) {
            break;
        }
        unset($contexts[$oldestToken]);
    }

    do {
        $token = bin2hex(random_bytes(32));
    } while (array_key_exists($token, $contexts));

    $contexts[$token] = [
        'binding' => $binding,
        'role' => $role,
        'history' => [$canonicalUrl],
        'revision' => 1,
        'updated_at' => time(),
    ];
    $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = $contexts;

    return $token;
}

function navigationStartContext(string $currentUrl, ?string $token = null): string
{
    navigationEnsureSession();
    $role = navigationCurrentRole();
    $canonicalUrl = navigationCanonicalUrl($currentUrl, $role);
    if ($canonicalUrl === null) {
        throw new InvalidArgumentException('URL halaman navigasi tidak diizinkan.');
    }

    $token = $token ?? navigationRequestToken();
    if ($token !== null) {
        $context = navigationReadContext($token);
        if ($context !== null && $context['role'] === $role) {
            navigationRegisterTransition($token, $canonicalUrl);
            return $token;
        }
    }

    navigationPurgeContexts();
    return navigationCreateContext($canonicalUrl, $role);
}

function navigationStartContextAfterRoleChange(string $currentUrl): string
{
    navigationEnsureSession();
    $role = navigationCurrentRole();
    $canonicalUrl = navigationCanonicalUrl($currentUrl, $role);
    if ($canonicalUrl === null) {
        throw new InvalidArgumentException('URL awal navigasi setelah perubahan role tidak diizinkan.');
    }

    navigationPurgeContexts();
    return navigationCreateContext($canonicalUrl, $role);
}

function navigationRegisterTransition(
    string $token,
    string $targetUrl,
    string $direction = 'navigate'
): bool {
    if (!in_array($direction, ['navigate', 'back', 'replace'], true)) {
        return false;
    }

    $context = navigationReadContext($token);
    if ($context === null) {
        return false;
    }
    $canonicalUrl = navigationCanonicalUrl($targetUrl, $context['role']);
    if ($canonicalUrl === null) {
        return false;
    }

    $contexts = $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY];
    $entry = $contexts[$token];
    $history = array_values($entry['history']);
    $lastIndex = count($history) - 1;
    if ($history[$lastIndex] === $canonicalUrl) {
        $entry['updated_at'] = time();
        $contexts[$token] = $entry;
        $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = $contexts;
        return false;
    }

    if ($direction === 'back') {
        $targetIndex = null;
        for ($index = $lastIndex - 1; $index >= 0; $index--) {
            if ($history[$index] === $canonicalUrl) {
                $targetIndex = $index;
                break;
            }
        }
        if ($targetIndex === null) {
            return false;
        }
        $history = array_slice($history, 0, $targetIndex + 1);
    } elseif ($direction === 'replace') {
        $history[$lastIndex] = $canonicalUrl;
    } else {
        $history[] = $canonicalUrl;
        if (count($history) > NEKOORA_NAVIGATION_MAX_HISTORY) {
            $history = array_slice($history, -NEKOORA_NAVIGATION_MAX_HISTORY);
        }
    }

    $entry['history'] = $history;
    $entry['revision']++;
    $entry['updated_at'] = time();
    $contexts[$token] = $entry;
    $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = $contexts;

    return true;
}

function navigationGetBackTarget(string $token): ?string
{
    $context = navigationReadContext($token);
    if ($context === null || count($context['history']) < 2) {
        return null;
    }

    return $context['history'][count($context['history']) - 2];
}

function navigationCreateBackTicket(string $token): ?string
{
    $context = navigationReadContext($token);
    if ($context === null || count($context['history']) < 2) {
        return null;
    }

    navigationPurgeBackTickets();
    $tickets = $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY];
    while (count($tickets) >= NEKOORA_NAVIGATION_MAX_BACK_TICKETS) {
        $oldestTicket = null;
        $oldestCreatedAt = PHP_INT_MAX;
        foreach ($tickets as $ticket => $record) {
            $createdAt = $record['created_at'] ?? 0;
            if ($createdAt < $oldestCreatedAt) {
                $oldestCreatedAt = $createdAt;
                $oldestTicket = $ticket;
            }
        }
        if ($oldestTicket === null) {
            break;
        }
        unset($tickets[$oldestTicket]);
    }

    $ticket = bin2hex(random_bytes(32));
    $tickets[$ticket] = [
        'context_token' => $token,
        'binding' => navigationSessionBinding(),
        'role' => $context['role'],
        'revision' => $context['revision'],
        'source' => $context['current'],
        'target' => $context['history'][count($context['history']) - 2],
        'created_at' => time(),
        'expires_at' => time() + NEKOORA_NAVIGATION_BACK_TICKET_TTL,
        'consumed' => false,
        'redirect_url' => null,
    ];
    $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY] = $tickets;

    return $ticket;
}

function navigationBackUrlWithTicket(string $token, string $ticket): ?string
{
    $context = navigationReadContext($token);
    $record = $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY][$ticket] ?? null;
    if (
        $context === null
        || !is_array($record)
        || ($record['context_token'] ?? null) !== $token
        || ($record['binding'] ?? null) !== navigationSessionBinding()
        || ($record['role'] ?? null) !== $context['role']
        || ($record['revision'] ?? null) !== $context['revision']
        || ($record['source'] ?? null) !== $context['current']
        || ($record['target'] ?? null) !== navigationGetBackTarget($token)
        || !isset($record['expires_at'])
        || !is_int($record['expires_at'])
        || $record['expires_at'] < time()
        || ($record['consumed'] ?? true) !== false
    ) {
        return null;
    }

    $url = navigationUrlWithToken($record['target'], $token);
    if ($url === null) {
        return null;
    }
    $parts = parse_url($url);
    $query = $parts['query'] ?? '';

    return $parts['path']
        . '?' . ($query !== '' ? $query . '&' : '') . 'nav_back=' . rawurlencode($ticket)
        . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
}

function navigationBackTicketUrl(string $token): ?string
{
    $ticket = navigationCreateBackTicket($token);
    return $ticket === null ? null : navigationBackUrlWithTicket($token, $ticket);
}

function navigationConsumeBackTicket(
    ?string $ticket,
    ?string $token,
    string $currentUrl
): array {
    navigationEnsureSession();
    if (
        !is_string($ticket)
        || preg_match('/\A[a-f0-9]{64}\z/', $ticket) !== 1
        || !is_string($token)
    ) {
        return ['status' => 'invalid', 'target' => null, 'redirect_url' => null];
    }

    $role = navigationCurrentRole();
    $binding = navigationSessionBinding();
    navigationPurgeContexts();
    $tickets = $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY] ?? [];
    $record = is_array($tickets) ? ($tickets[$ticket] ?? null) : null;
    if (!is_array($record)) {
        return ['status' => 'invalid', 'target' => null, 'redirect_url' => null];
    }

    $canonicalCurrent = navigationCanonicalUrl($currentUrl, $role);
    if (
        ($record['context_token'] ?? null) !== $token
        || ($record['binding'] ?? null) !== $binding
        || ($record['role'] ?? null) !== $role
        || !isset($record['revision'], $record['source'], $record['target'])
        || !is_int($record['revision'])
        || !is_string($record['source'])
        || !is_string($record['target'])
        || navigationCanonicalUrl($record['source'], $role) !== $record['source']
        || navigationCanonicalUrl($record['target'], $role) !== $record['target']
        || !isset($record['created_at'], $record['expires_at'])
        || !is_int($record['created_at'])
        || !is_int($record['expires_at'])
        || !is_bool($record['consumed'])
        || $canonicalCurrent === null
    ) {
        return ['status' => 'wrong_context', 'target' => null, 'redirect_url' => null];
    }
    if (($record['expires_at'] ?? 0) < time()) {
        return ['status' => 'expired', 'target' => null, 'redirect_url' => null];
    }

    if (($record['consumed'] ?? false) === true) {
        if (!is_string($record['redirect_url'] ?? null)) {
            return ['status' => 'stale', 'target' => null, 'redirect_url' => null];
        }
        $replayRedirect = navigationUrlWithToken($record['target'], $token);
        if (
            $canonicalCurrent !== $record['target']
            || $replayRedirect === null
            || ($record['redirect_url'] ?? null) !== $replayRedirect
        ) {
            return ['status' => 'stale', 'target' => null, 'redirect_url' => null];
        }
        return [
            'status' => 'replay',
            'target' => $record['target'],
            'redirect_url' => $replayRedirect,
        ];
    }

    $context = navigationReadContext($token);
    if ($context === null || count($context['history']) < 2) {
        return ['status' => 'stale', 'target' => null, 'redirect_url' => null];
    }

    $expectedTarget = $context['history'][count($context['history']) - 2];
    if (
        ($record['revision'] ?? null) !== $context['revision']
        || ($record['source'] ?? null) !== $context['current']
        || ($record['source'] ?? null) !== $context['history'][count($context['history']) - 1]
        || ($record['target'] ?? null) !== $expectedTarget
        || $canonicalCurrent !== $expectedTarget
    ) {
        return ['status' => 'stale', 'target' => null, 'redirect_url' => null];
    }

    $redirectUrl = navigationUrlWithToken($expectedTarget, $token);
    if ($redirectUrl === null) {
        return ['status' => 'invalid', 'target' => null, 'redirect_url' => null];
    }

    $contexts = $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY];
    $entry = $contexts[$token];
    array_pop($entry['history']);
    $entry['revision']++;
    $entry['updated_at'] = time();
    $contexts[$token] = $entry;
    $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = $contexts;

    $record['consumed'] = true;
    $record['redirect_url'] = $redirectUrl;
    $tickets[$ticket] = $record;
    $_SESSION[NEKOORA_NAVIGATION_BACK_TICKETS_KEY] = $tickets;

    return [
        'status' => 'consumed',
        'target' => $expectedTarget,
        'redirect_url' => $redirectUrl,
    ];
}

function navigationFallbackUrl(?string $role = null): string
{
    $role = $role ?? navigationCurrentRole();
    return match ($role) {
        'guest' => 'index.php',
        'user' => 'beranda.php',
        'admin' => 'dashboard.php#ringkasan',
        default => throw new UnexpectedValueException('Role fallback navigasi tidak valid.'),
    };
}

function navigationReturnTarget(?string $token, ?string $fallback = null): string
{
    $role = navigationCurrentRole();
    $context = $token !== null ? navigationReadContext($token) : null;
    if ($context !== null && count($context['history']) > 1) {
        return $context['history'][count($context['history']) - 2];
    }

    $fallbackUrl = $fallback ?? navigationFallbackUrl($role);
    return navigationCanonicalUrl($fallbackUrl, $role)
        ?? navigationFallbackUrl($role);
}

function navigationTakeBackTarget(string $token): ?string
{
    $context = navigationReadContext($token);
    if ($context === null || count($context['history']) < 2) {
        return null;
    }

    $contexts = $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY];
    $entry = $contexts[$token];
    array_pop($entry['history']);
    $entry['revision']++;
    $entry['updated_at'] = time();
    $contexts[$token] = $entry;
    $_SESSION[NEKOORA_NAVIGATION_SESSION_KEY] = $contexts;

    return end($entry['history']);
}

function navigationUrlWithToken(string $url, string $token): ?string
{
    $context = navigationReadContext($token);
    if ($context === null) {
        return null;
    }
    $metadata = navigationExtractUrlMetadata($url);
    if (
        $metadata === null
        || $metadata['nav_back'] !== null
        || (
            $metadata['nav_token'] !== null
            && !hash_equals($token, $metadata['nav_token'])
        )
    ) {
        return null;
    }

    $canonicalUrl = navigationCanonicalUrl($url, $context['role']);
    if ($canonicalUrl === null) {
        return null;
    }

    $returnTo = null;
    if ($metadata['return_to'] !== null) {
        $returnTo = navigationValidateLegacyReturnTarget(
            $metadata['return_to'],
            $context['role']
        );
        if ($returnTo === null) {
            return null;
        }
    }

    $parts = parse_url($canonicalUrl);
    $query = $parts['query'] ?? '';
    if ($returnTo !== null) {
        $query .= ($query !== '' ? '&' : '')
            . 'return_to=' . rawurlencode($returnTo);
    }
    $query .= ($query !== '' ? '&' : '') . 'nav_token=' . rawurlencode($token);

    return $parts['path']
        . '?' . $query
        . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
}

function navigationRedirectUrl(string $url, string $token): string
{
    $target = navigationUrlWithToken($url, $token);
    if ($target === null) {
        throw new InvalidArgumentException('Tujuan redirect navigasi tidak diizinkan.');
    }

    return $target;
}

function navigationRedirectWithToken(string $url, string $token): void
{
    header('Location: ' . navigationRedirectUrl($url, $token));
    exit;
}
