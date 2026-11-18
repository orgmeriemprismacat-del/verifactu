<?php
declare(strict_types=1);

/**
 * Explicit WEB-DEV auto_prepend_file template, PHP 8.2+.
 * Deploy as htdocs/private/config/web-runtime-bootstrap.php; never include from
 * application/PAY code. Only the fixed sibling runtime-secrets.ini is read.
 */
(static function (): void {
    if (in_array(PHP_SAPI, ['cli', 'phpdbg'], true)
        && !isset($_SERVER['HTTP_HOST']) && !isset($_SERVER['REQUEST_METHOD'])
        && empty($_SERVER['DOCUMENT_ROOT'])) {
        return;
    }
    $fail = static function (string $reason): never {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store, private, max-age=0');
        header('X-Content-Type-Options: nosniff');
        // A bounded, non-secret diagnostic code; never log or print INI data.
        header('X-Prisma-Runtime-Error: WEB_RUNTIME_' . $reason);
        exit('El servei no està disponible temporalment.');
    };
    $host = is_string($_SERVER['HTTP_HOST'] ?? null) ? strtolower($_SERVER['HTTP_HOST']) : '';
    $hostEnvironments = [
        'web-dev.prisma.cat' => 'development', 'web-dev.prisma.cat:443' => 'development',
        'web-pre.prisma.cat' => 'preproduction', 'web-pre.prisma.cat:443' => 'preproduction',
    ];
    $expectedEnvironment = $hostEnvironments[$host] ?? null;
    if ($expectedEnvironment === null
        || !is_string($_SERVER['REQUEST_METHOD'] ?? null)
        || !is_string($_SERVER['DOCUMENT_ROOT'] ?? null)) {
        $fail('HTTP_CONTEXT_INVALID');
    }

    $config = __DIR__;
    $private = dirname($config);
    $root = dirname($private);
    $public = $root . DIRECTORY_SEPARATOR . 'public';
    if (basename(__FILE__) !== 'web-runtime-bootstrap.php'
        || basename($config) !== 'config' || basename($private) !== 'private'
        || basename($root) !== 'htdocs') {
        $fail('LAYOUT_INVALID');
    }
    // Exact canonical paths reject symlinks in any parent, including a vhost
    // that still exposes htdocs/ and would expose the private configuration.
    foreach ([$root, $public, $private, $config] as $directory) {
        clearstatcache(true, $directory);
        $mode = @fileperms($directory);
        if (realpath($directory) !== $directory || !is_dir($directory)
            || is_link($directory) || $mode === false || ($mode & 0022) !== 0) {
            $fail('PRIVATE_PATH_UNSAFE');
        }
    }
    $documentRoot = rtrim($_SERVER['DOCUMENT_ROOT'], DIRECTORY_SEPARATOR);
    if ($documentRoot !== $public || realpath($documentRoot) !== $public) {
        $fail('DOCUMENT_ROOT_INVALID');
    }
    $safeFile = static function (string $path, int $unsafeMask) use ($fail): array {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false || !is_file($path) || is_link($path)
            || realpath($path) !== $path || ($stat['mode'] & $unsafeMask) !== 0
            || $stat['nlink'] !== 1) {
            $fail('PRIVATE_FILE_UNSAFE');
        }
        return $stat;
    };
    $safeFile(__FILE__, 0022);
    $file = $config . DIRECTORY_SEPARATOR . 'runtime-secrets.ini';
    $stat = $safeFile($file, 0077);
    if ($stat['size'] < 1 || $stat['size'] > 131072) $fail('INI_INVALID');
    $handle = @fopen($file, 'rb');
    if ($handle === false) $fail('INI_UNREADABLE');
    try {
        $opened = fstat($handle);
        if ($opened === false || $opened['ino'] !== $stat['ino'] || $opened['dev'] !== $stat['dev']
            || ($opened['mode'] & 0170000) !== 0100000 || ($opened['mode'] & 0077) !== 0
            || $opened['nlink'] !== 1) {
            $fail('PRIVATE_FILE_UNSAFE');
        }
        $raw = stream_get_contents($handle, 131073);
    } finally { fclose($handle); }
    if (!is_string($raw) || strlen($raw) > 131072 || str_contains($raw, "\0")) $fail('INI_INVALID');
    $required = ['SIF_ENV', 'WEB_DB_HOST', 'WEB_DB_PORT', 'WEB_DB_NAME',
        'WEB_DB_USER', 'WEB_DB_PASSWORD'];
    if ($expectedEnvironment === 'development') $required[] = 'WEB_DEV_PREFLIGHT_TOKEN';
    // Finite catalog from the 895 reviewed WEB release sources (117 keys).
    // No prefix imports and no new runtime dependency on the catalog tool.
    $types = [
        'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT' => 'bool',
        'GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL' => 'date',
        'GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST' => 'sha256_list',
        'PRISMA_CAMPUS_EXPECTED_ORIGIN' => 'campus_origin',
        'PRISMA_ENV' => 'dev_alias',
        'REDSYS_GATEWAY_URL' => 'redsys_url',
        'REDSYS_MERCHANT_CODE' => 'numeric_id',
        'REDSYS_MERCHANT_KEY' => 'redsys_key',
        'REDSYS_TERMINAL' => 'numeric_id',
        'SIF_AEAT_MODE' => 'aeat_mode',
        'SIF_AEAT_PRODUCTION_ENABLED' => 'production_disabled',
        'SIF_ENV' => 'base',
        'SIF_PAYMENT_ACCESS_OTP_ENABLED' => 'bool',
        'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED' => 'bool',
        'SIF_GIFT_CHECKOUT_URL' => 'gift_url',
        'SIF_GIFT_REDEMPTION_ACTOR_ID' => 'actor',
        'SIF_GIFT_REDEMPTION_ACTOR_ROLES' => 'roles',
        'SIF_GROUP_LEGACY_REDSYS_KEY' => 'redsys_key',
        'SIF_GROUP_LEGACY_REDSYS_MERCHANT_CODE' => 'numeric_id',
        'SIF_GROUP_LEGACY_REDSYS_TERMINAL' => 'numeric_id',
        'SIF_GROUP_LEGACY_REVIEW_DIR' => 'private_path',
        'SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS' => 'ttl_group',
        'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED' => 'bool',
        'SIF_INTERNAL_API_ALLOW_HTTP' => 'bool',
        'SIF_INTERNAL_API_BASE_URL' => 'pay_origin',
        'SIF_INTERNAL_API_KEY_ID' => 'key_id',
        'SIF_INTERNAL_API_SECRET' => 'hmac',
        'SIF_INTERNAL_GIFT_REDEMPTION_NOTIFICATION_SIGNED_PATH' => 'signed_path',
        'SIF_INTERNAL_GIFT_REDEMPTION_SIGNED_PATH' => 'signed_path',
        'SIF_INTERNAL_GIFT_RESERVATION_NOTIFICATION_SIGNED_PATH' => 'signed_path',
        'SIF_INTERNAL_REDSYS_INTENT_SIGNED_PATH' => 'signed_path',
        'SIF_NOVICE_ENROLLMENT_STAGE_ENABLED' => 'bool',
        'SIF_NOVICE_EVIDENCE_ALLOWED_MIME' => 'mime_list',
        'SIF_NOVICE_EVIDENCE_INGRESS_ENABLED' => 'bool',
        'SIF_NOVICE_EVIDENCE_MAX_BYTES' => 'max_bytes',
        'SIF_NOVICE_STAGE_RECOVERY_ENABLED' => 'bool',
        'SIF_PAYMENT_LINK_REVOCATION_ENABLED' => 'bool',
        'SIF_REDSYS_CALLBACK_URL' => 'callback_url',
        'SIF_REDSYS_COURSE_CUTOVER_ENABLED' => 'bool',
        'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED' => 'bool',
        'SIF_REDSYS_EXPECTED_GATEWAY_HOST' => 'redsys_host',
        'SIF_REDSYS_EXPECTED_PAY_HOST' => 'pay_host',
        'SIF_REDSYS_GIFT_CUTOVER_ENABLED' => 'bool',
        'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED' => 'bool',
        'SIF_REDSYS_GROUP_CUTOVER_ENABLED' => 'bool',
        'SIF_REDSYS_INTENT_ACTOR_ID' => 'actor',
        'SIF_REDSYS_INTENT_ACTOR_ROLES' => 'roles',
        'SIF_REDSYS_INTENT_API_URL' => 'pay_url',
        'SIF_REDSYS_MERCHANT_KEY' => 'redsys_key',
        'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED' => 'bool',
        'SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED' => 'bool',
        'SIF_REDSYS_PAYMENT_URL' => 'redsys_url',
        'SIF_REDSYS_TALLER_SANDBOX_ONLY' => 'bool',
        'SIF_SHARED_RECEIPT_ATOMIC_ENABLED' => 'bool',
        'SIF_TALLER_LEGACY_REVIEW_DIR' => 'private_path',
        'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET' => 'hmac',
        'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET' => 'hmac',
        'SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET' => 'hmac',
        'SIF_UC019_PAYMENT_HANDOFF_SECRET' => 'hmac',
        'SIF_UC019_SECRETARIA_DEV_ENABLED' => 'bool',
        'SIF_UC087_IDOTRO_ISSUANCE_ENABLED' => 'bool',
        'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED' => 'bool',
        'SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED' => 'bool',
        'UC017_GIFT_CHECKOUT_HMAC_SECRET' => 'hmac',
        'UC091_GROUP_QUOTE_HMAC_SECRET' => 'hmac',
        'UC107_CONFIRMATION_RECOVERY_ENABLED' => 'bool',
        'UC107_CONFIRMATION_RECOVERY_STAFF_ROLES' => 'staff_roles',
        'UC107_RECOVERY_PORTAL_HMAC_SECRET' => 'hmac',
        'UC107_RECOVERY_SECRETARY_HMAC_SECRET' => 'hmac',
        'UC111_EVIDENCE_WEB_BASE_URL' => 'web_origin',
        'UC111_PORTAL_EVIDENCE_ENABLED' => 'bool',
        'UC111_PORTAL_EVIDENCE_HMAC_SECRET' => 'hmac',
        'UC111_STAGE_OUTBOX_DISPATCH_ENABLED' => 'bool',
        'WEB_ACCREDITATION_DETAIL_ENABLED' => 'bool',
        'WEB_ALLOWED_ORIGINS' => 'origins',
        'WEB_AUTHOR_DETAIL_READ_ONLY_ENABLED' => 'bool',
        'WEB_CARNET_JOVE_ENABLED' => 'bool',
        'WEB_CARNET_JOVE_PASSWORD' => 'opaque_secret',
        'WEB_CARNET_JOVE_USER' => 'text',
        'WEB_CARNET_JOVE_WSDL' => 'text',
        'WEB_CATALOG_READ_ONLY_ENABLED' => 'bool',
        'WEB_CONTACT_READ_ONLY_ENABLED' => 'bool',
        'WEB_CONTESTS_READ_ONLY_ENABLED' => 'bool',
        'WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED' => 'bool',
        'WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED' => 'bool',
        'WEB_COURSE_STACKED_PROMOTION_ENABLED' => 'bool',
        'WEB_COURSE_TEMPORAL_PROMOTION_ENABLED' => 'bool',
        'WEB_DB_HOST' => 'base',
        'WEB_DB_NAME' => 'base',
        'WEB_DB_PASSWORD' => 'base',
        'WEB_DB_PORT' => 'base',
        'WEB_DB_USER' => 'base',
        'WEB_CONTACT_FORM_ENABLED' => 'bool',
        'WEB_DEV_PREFLIGHT_TOKEN' => 'base',
        'WEB_DEV_SMTP_MODE' => 'smtp_mode',
        'WEB_DEV_SMTP_TEST_RECIPIENT' => 'email',
        'WEB_DISCOUNT_INFO_ENABLED' => 'bool',
        'WEB_GENERIC_PAGES_ENABLED' => 'bool',
        'WEB_JORNADES_READ_ONLY_ENABLED' => 'bool',
        'WEB_MEETINGS_READ_ONLY_ENABLED' => 'bool',
        'WEB_PEOPLE_LIST_ENABLED' => 'bool',
        'WEB_PROFILES_READ_ONLY_ENABLED' => 'bool',
        'WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED' => 'bool',
        'WEB_SUMMER_CATALOG_READ_ONLY_ENABLED' => 'bool',
        'WEB_TASTETS_READ_ONLY_ENABLED' => 'bool',
        'WEB_TUTOR_DETAIL_READ_ONLY_ENABLED' => 'bool',
        'WEB_UC020B_PENDING_CATALOG_JSON' => 'json_object',
        'WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED' => 'bool',
        'WEB_UC020B_SIF_STAGE_ACTOR' => 'actor',
        'WEB_UC020B_SIF_STAGE_DEV_ENABLED' => 'bool',
        'WEB_UC020B_SIF_STAGE_ROLES' => 'stage_roles',
        'WEB_UC020B_SIF_STAGE_URL' => 'stage_url',
        'WEB_UC116_ACCEPTANCE_ENABLED' => 'bool',
        'WEB_UC116_REISSUED_RECEIPT_ENABLED' => 'bool',
        'WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS' => 'ttl_receipt',
        'WEB_UC116_SIF_ACTOR' => 'actor',
        'WEB_UC116_SIF_KEY_ID' => 'key_id',
        'WEB_UC116_SIF_ROLE' => 'role',
        'WEB_UC116_SIF_SECRET' => 'hmac',
        'WEB_WORKSHOPS_READ_ONLY_ENABLED' => 'bool',
    ];
    $allowed = array_keys($types);
    // A small, strict one-line INI contract rejects sections, duplicate keys,
    // arrays before PHP's parser can silently fold them. RAW preserves secrets.
    $seen = [];
    foreach (preg_split('/\r\n|\n|\r/', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, ';') || str_starts_with($line, '#')) continue;
        if (preg_match('/^([A-Z][A-Z0-9_]*)\s*=/', $line, $match) !== 1
            || !in_array($match[1], $allowed, true) || isset($seen[$match[1]])) {
            $fail('INI_KEYS_INVALID');
        }
        $seen[$match[1]] = true;
    }
    $ini = @parse_ini_string($raw, false, INI_SCANNER_RAW);
    if (!is_array($ini) || array_diff(array_keys($ini), $allowed) !== []) $fail('INI_INVALID');
    $effective = [];
    $missing = [];
    foreach ($allowed as $key) {
        if (isset($ini[$key]) && !is_string($ini[$key])) $fail('INI_INVALID');
        $existing = getenv($key);
        if ($existing !== false) {
            $effective[$key] = $existing;
        } else {
            if (!array_key_exists($key, $ini) && !in_array($key, $required, true)) continue;
            $effective[$key] = $ini[$key] ?? ($key === 'WEB_DB_PORT' ? '3306' : null);
            $missing[] = $key;
        }
        if (!is_string($effective[$key]) || str_contains($effective[$key], "\0")) $fail('CONFIGURATION_INVALID');
    }
    $expectedDatabase = $expectedEnvironment === 'preproduction' ? 'web_pre' : 'web_dev';
    $expectedWebHost = $expectedEnvironment === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat';
    $expectedPayHost = $expectedEnvironment === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat';
    if ($effective['SIF_ENV'] !== $expectedEnvironment || $effective['WEB_DB_NAME'] !== $expectedDatabase) {
        $fail('ENVIRONMENT_INVALID');
    }
    foreach ($effective as $value) {
        if (preg_match('/^(?:<[^<>]+>|\{\{[^{}]+\}\}|REPLACE(?:_ME)?(?:[_ -].*)?|CHANGE[_ -]?ME(?:[_ -].*)?)$/iD', trim($value)) === 1) {
            $fail('CONFIGURATION_INVALID');
        }
    }
    if (preg_match('/^[A-Za-z0-9_.:\[\]-]{1,255}$/D', $effective['WEB_DB_HOST']) !== 1
        || preg_match('/^[0-9]{1,5}$/D', $effective['WEB_DB_PORT']) !== 1
        || (int) $effective['WEB_DB_PORT'] < 1 || (int) $effective['WEB_DB_PORT'] > 65535
        || trim($effective['WEB_DB_USER']) === '' || strlen($effective['WEB_DB_USER']) > 128
        || strpbrk($effective['WEB_DB_USER'], "\r\n") !== false
        || $effective['WEB_DB_PASSWORD'] === '' || strlen($effective['WEB_DB_PASSWORD']) > 4096
        || ($expectedEnvironment === 'development'
            && preg_match('/^[\x21-\x7e]{32,256}$/D', $effective['WEB_DEV_PREFLIGHT_TOKEN']) !== 1)) {
        $fail('CONFIGURATION_INVALID');
    }
    $urlParts = static function (string $value) use ($fail): array {
        if (strlen($value) > 2048 || str_contains($value, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $value) === 1) $fail('OPTIONAL_CONFIGURATION_INVALID');
        $parts = parse_url($value);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || !is_string($parts['host'] ?? null) || $parts['host'] === ''
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) $fail('OPTIONAL_CONFIGURATION_INVALID');
        return $parts;
    };
    // Validate only provided effective optional values. Missing keys stay unset,
    // retaining each feature's own defaults, guards and dependency requirements.
    foreach ($effective as $key => $value) {
        $type = $types[$key];
        if ($type === 'base' || $value === '') continue;
        if (strlen($value) > 65536) $fail('OPTIONAL_CONFIGURATION_INVALID');
        $valid = false;
        switch ($type) {
            case 'bool':
                $valid = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== null;
                break;
            case 'production_disabled':
                $valid = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === false;
                break;
            case 'aeat_mode':
                $valid = preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,31}$/D', $value) === 1
                    && !in_array(strtolower($value), ['prod', 'production'], true);
                break;
            case 'dev_alias':
                $valid = $expectedEnvironment === 'preproduction'
                    ? strtolower($value) === 'preproduction'
                    : in_array(strtolower($value), ['dev', 'development'], true);
                break;
            case 'hmac':
                $valid = strlen($value) >= 32 && strlen($value) <= 4096 && trim($value) !== '';
                break;
            case 'opaque_secret':
                $valid = strlen($value) <= 4096 && trim($value) !== '';
                break;
            case 'redsys_key':
                $decoded = base64_decode($value, true);
                $valid = strlen($value) <= 128 && is_string($decoded)
                    && in_array(strlen($decoded), [24, 32], true);
                unset($decoded);
                break;
            case 'key_id':
                $valid = preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $value) === 1;
                break;
            case 'actor':
                $valid = preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $value) === 1;
                break;
            case 'role':
                $valid = preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $value) === 1;
                break;
            case 'roles':
            case 'stage_roles':
            case 'staff_roles':
                $pattern = match ($type) {
                    'staff_roles' => '/^[A-Z0-9_-]{2,50}$/iD',
                    'stage_roles' => '/^[A-Z][A-Z0-9_.:-]{0,63}$/D',
                    default => '/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,63}$/D',
                };
                $valid = strlen($value) <= 1024;
                foreach (explode(',', $value) as $item) {
                    if (preg_match($pattern, trim($item)) !== 1) $valid = false;
                }
                break;
            case 'numeric_id':
                $valid = preg_match('/^[0-9]{1,15}$/D', $value) === 1 && (int) $value > 0;
                break;
            case 'ttl_group':
            case 'ttl_receipt':
            case 'max_bytes':
                [$minimum, $maximum] = match ($type) {
                    'ttl_group' => [300, 2592000], 'ttl_receipt' => [60, 900],
                    default => [1, 5242880],
                };
                $valid = preg_match('/^[0-9]{1,8}$/D', $value) === 1
                    && (int) $value >= $minimum && (int) $value <= $maximum;
                break;
            case 'date':
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Europe/Madrid'));
                $valid = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) === 1
                    && $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value;
                break;
            case 'sha256_list':
                $valid = strlen($value) <= 16384;
                foreach (preg_split('/[\s,;]+/', trim($value)) ?: [] as $item) {
                    if (preg_match('/^[a-f0-9]{64}$/iD', $item) !== 1) $valid = false;
                }
                break;
            case 'mime_list':
                $valid = true;
                foreach (explode(',', $value) as $item) {
                    if (!in_array(strtolower(trim($item)), ['application/pdf', 'image/jpeg', 'image/png'], true)) $valid = false;
                }
                break;
            case 'smtp_mode':
                $valid = in_array(strtolower(trim($value)), ['mock', 'sink', 'redirect'], true);
                break;
            case 'email':
                $valid = strlen($value) <= 254 && strpbrk($value, "\r\n") === false
                    && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
                break;
            case 'text':
                // External Carnet Jove/WSDL semantics remain with its consumer.
                $valid = strlen($value) <= 2048 && trim($value) !== ''
                    && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1;
                break;
            case 'json_object':
                try {
                    $document = json_decode($value, true, 8, JSON_THROW_ON_ERROR);
                    $valid = is_array($document) && !array_is_list($document);
                } catch (Throwable $error) { $valid = false; }
                unset($document);
                break;
            case 'private_path':
                // Syntax only; existence, permissions and symlinks are checked
                // by the owning private-inbox consumer when that feature runs.
                $valid = str_starts_with($value, '/') && !str_contains($value, '\\')
                    && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1
                    && preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~D', $value) !== 1
                    && $value !== $public && !str_starts_with($value, $public . '/')
                    && preg_match('~/public(?:/|$)~i', $value) !== 1;
                break;
            case 'signed_path':
                $valid = preg_match('~^/api/[A-Za-z0-9_./-]+$~D', $value) === 1
                    && !str_contains($value, '//')
                    && preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~D', $value) !== 1;
                break;
            case 'redsys_url':
                $valid = $value === 'https://sis-t.redsys.es:25443/sis/realizarPago';
                break;
            case 'redsys_host': $valid = $value === 'sis-t.redsys.es'; break;
            case 'pay_host': $valid = $value === $expectedPayHost; break;
            case 'callback_url':
                $valid = $value === 'https://' . $expectedPayHost . '/api/redsys/callback.php';
                break;
            case 'gift_url':
                $valid = $value === 'https://' . $expectedPayHost . '/confirmarFacturacioRegal/';
                break;
            case 'pay_origin':
            case 'pay_url':
            case 'stage_url':
            case 'web_origin':
            case 'campus_origin':
                $parts = $urlParts($value);
                $expected = $type === 'web_origin' ? $expectedWebHost : $expectedPayHost;
                $valid = strtolower($parts['host']) === $expected
                    && (!isset($parts['port']) || $parts['port'] === 443);
                $path = $parts['path'] ?? '';
                if ($type === 'campus_origin') {
                    $valid = !isset($parts['port']) && !isset($parts['path'])
                        && filter_var($parts['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
                        && !in_array(strtolower($parts['host']), ['campus.prisma.cat', 'www.prisma.cat', 'pay.prisma.cat'], true);
                } elseif ($type === 'pay_origin' || $type === 'web_origin') {
                    $valid = $valid && in_array($path, ['', '/'], true);
                } else {
                    $valid = $valid && str_starts_with($path, '/') && !str_contains($path, '//')
                        && preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~D', rawurldecode($path)) !== 1;
                    if ($type === 'stage_url') $valid = $valid && $path === '/api/discount-sensitive/stage-pending.php';
                }
                break;
            case 'origins':
                $entries = array_values(array_filter(array_map('trim', preg_split('/[;,]/', $value) ?: [])));
                $valid = $entries !== [];
                $trusted = ['https://' . $expectedWebHost, 'https://' . $expectedPayHost];
                if (($effective['PRISMA_CAMPUS_EXPECTED_ORIGIN'] ?? '') !== '') $trusted[] = $effective['PRISMA_CAMPUS_EXPECTED_ORIGIN'];
                foreach ($entries as $entry) {
                    if (!in_array(rtrim($entry, '/'), $trusted, true)) $valid = false;
                }
                break;
        }
        if (!$valid) $fail('OPTIONAL_CONFIGURATION_INVALID');
    }
    // Enforce only key-separation relations already present in the reviewed
    // UC107/UC111 protocols, without requiring an inactive feature's secrets.
    foreach ([['UC107_RECOVERY_PORTAL_HMAC_SECRET', 'UC107_RECOVERY_SECRETARY_HMAC_SECRET'],
        ['UC111_PORTAL_EVIDENCE_HMAC_SECRET', 'UC107_RECOVERY_PORTAL_HMAC_SECRET'],
        ['UC111_PORTAL_EVIDENCE_HMAC_SECRET', 'SIF_INTERNAL_API_SECRET']] as [$left, $right]) {
        if (($effective[$left] ?? '') !== '' && ($effective[$right] ?? '') !== ''
            && hash_equals($effective[$left], $effective[$right])) $fail('OPTIONAL_CONFIGURATION_INVALID');
    }
    // The complete effective configuration is valid before the first mutation.
    // Existing process values, including deliberately empty values, always win.
    foreach ($missing as $key) {
        if (!putenv($key . '=' . $effective[$key])) {
            foreach ($missing as $rollback) putenv($rollback);
            $fail('ENVIRONMENT_IMPORT_FAILED');
        }
    }
})();
