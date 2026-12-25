<?php
declare(strict_types=1);

/** Private non-production configuration; no DB connections or implicit activation. */
final class IntranetRuntimeEnvironment
{
    private static ?string $loadedPath = null;

    /** @return list<string> */
    private static function allowedKeys(): array
    {
        $keys = [
            'SIF_ENV', 'SIF_INTRANET_PREPARED_IDENTITY_ENABLED',
            'SIF_AEAT_ENABLED', 'SIF_FISCAL_QR_ENABLED',
            'SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256',
            'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
            'SIF_UC001_APPROVED_READ_CONTEXT_BLOB',
            'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
        ];
        foreach (['USOC','NOVICE','DISCOUNT','DISCOUNT_PROJECTION','DISCOUNT_INTAKE','DISCOUNT_PAYMENT','MANUAL_UC004','MANUAL_WORKSPACE','MANUAL_UC023','MANUAL_LATER','MANUAL_COLLECTION','MANUAL_SHARED_COLLECTION','MANUAL_SHARED_FISCAL','MANUAL_HISTORICAL_RECEIPT','MANUAL_HISTORICAL_FISCAL','MANUAL_TPV','MANUAL_RECTIFICATION','MANUAL_MAIL','MANUAL_RECOVERY','PAYMENT_PROJECTION_FENCE','PAYMENT_PROJECTION_FENCE_QUALIFIED','MANUAL_UC004_WRITE'] as $scope) {
            foreach (['PRE','PROD'] as $target) $keys[]='SIF_TRANSITIONAL_'.$scope.'_'.$target.'_ENABLED';
        }
        foreach (['SIF_LEGACY_INTRANET_DB', 'SIF_LEGACY_DB', 'SIF_LEGACY_HISTORY_DB'] as $prefix) {
            foreach (['DSN', 'USER', 'PASSWORD'] as $suffix) $keys[] = $prefix . '_' . $suffix;
        }
        // Explicit opt-in configuration for the already guarded discount
        // endpoints. These values may only be supplied by the private file or
        // pre-existing process environment, never from public PHP, Git or HTTP.
        // Listing a key does not enable any feature or grant a SIF case right.
        foreach ([
            'SIF_INTERNAL_API_KEY_ID', 'SIF_INTERNAL_API_SECRET',
            'SIF_UC004_TRANSITIONAL_DEV_ENABLED',
            'SIF_INTERNAL_UC004_URL', 'SIF_INTERNAL_UC004_SIGNED_PATH',
            'SIF_INTERNAL_UC004_DOCUMENT_API_URL', 'SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH',
            'SIF_INTERNAL_NOVICE_PROMOTION_URL', 'SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH',
            'SIF_NOVICE_SECRETARY_DECISION_ENABLED',
            'SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED',
            'SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED',
            'SIF_NOVICE_WEB_WRITE_DSN', 'SIF_NOVICE_WEB_WRITE_USER', 'SIF_NOVICE_WEB_WRITE_PASSWORD',
            'SIF_INTERNAL_USOC_URL', 'SIF_INTERNAL_USOC_SIGNED_PATH',
            'SIF_UC019_SECRETARIA_DEV_ENABLED', 'SIF_USOC_MANAGE_ROLES',
            'SIF_UC116_SECRETARY_DEV_ENABLED', 'SIF_UC116_SECRETARY_ROLES',
            'SIF_UC116_INTERNAL_URL',
            'SIF_UC020B_SECRETARIA_DEV_ENABLED',
            'SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON',
            'SIF_UC020B_INTAKE_DEV_ENABLED', 'SIF_UC020B_INTAKE_URL',
            'SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED',
            'SIF_UC020B_PROJECTION_URL',
            'SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED',
            'SIF_UC116_GRANT_ADMIN_ENABLED', 'SIF_UC116_GRANT_ADMIN_ACTOR',
            'SIF_UC020B_GRANT_ADMIN_ROLE', 'SIF_UC020B_GRANT_ADMIN_KEY_ID',
            'SIF_UC020B_GRANT_ADMIN_SECRET',
        ] as $name) $keys[] = $name;
        // Notification inbox is staged. This allowlist only permits reading
        // operator-owned private configuration; it does not enable a feature.
        foreach ([
            'INTRANET_ALLOWED_ORIGINS',
            'INTRA_COURSE_OUTCOME_WRITE_ENABLED', 'INTRA_COURSE_OUTCOME_WRITE_DSN',
            'INTRA_COURSE_OUTCOME_WRITE_USER', 'INTRA_COURSE_OUTCOME_WRITE_PASSWORD',
            'INTRA_GIFT_CARD_RECOVERY_ENABLED',
            'INTRA_UC018_CONFIRMATION_RECOVERY_ENABLED',
            'SIF_UC018_CONFIRMATION_RECOVERY_ROLES',
            'SIF_UC018_RECOVERY_KEY_ID', 'SIF_UC018_RECOVERY_SECRET',
            'INTRA_ERROR_NOTIFICATIONS_ENABLED',
            'INTRA_ERROR_NOTIFICATIONS_SYNC_ENABLED',
            'INTRA_ERROR_NOTIFICATIONS_WEB_SYNC_ENABLED',
            'WEB_ERROR_NOTIFICATIONS_HMAC_SECRET',
            'INTRA_REFUND_INTAKE_ACTOR_DEV',
            'INTRA_PENDING_REFUNDS_DEV', 'INTRA_PENDING_REFUNDS_WRITE_DEV',
            'INTRA_PENDING_REFUNDS_REGISTER_DEV', 'INTRA_PENDING_REFUNDS_RECONCILE_DEV', 'INTRA_PENDING_REFUNDS_NOTICE_SYNC_DEV',
            'SIF_INTERNAL_REFUND_REGISTRATION_API_URL', 'SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH',
            'SIF_REFUND_REGISTRATION_UI_ENABLED',
            'INTRA_NOTIFICACIONS_ENABLED',
            'INTRA_NOTIFICACIONS_SIF_ROLS',
            'INTRA_NOTIFICACIONS_WEB_ROLS',
            'INTRA_NOTIFICACIONS_INTRANET_ROLS',
            'INTRA_NOTIFICACIONS_SYNC_ENABLED',
            'INTRA_NOTIFICACIONS_SYNC_WEB_ENABLED',
            'INTRA_NOTIFICACIONS_SYNC_ROLS',
            'INTRA_NOTIFICACIONS_EXPECTED_DB',
            'INTRA_NOTIFICACIONS_EXPECTED_SIF_ENV',
            'INTRA_NOTIFICACIONS_ALLOWED_SIF_HOST',
            'SIF_INTERNAL_INCIDENTS_URL',
            'SIF_INTERNAL_INCIDENT_SIGNED_PATH',
            'SIF_INTERNAL_SYNC_ROLES',
            'SIF_INTERNAL_SYNC_ACTOR',
            'SIF_INTERNAL_API_URL',
            'SIF_INTERNAL_API_SIGNED_PATH',
            'INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED',
            'INTRA_INDEPENDENT_ENTITY_WRITE_DEV_ENABLED',
            'INTRA_MANUAL_ENTITY_WRITE_DSN',
            'INTRA_MANUAL_ENTITY_WRITE_USER',
            'INTRA_MANUAL_ENTITY_WRITE_PASSWORD',
        ] as $name) $keys[] = $name;
        foreach ([
            'INTRANET_ACCESS_MANAGER_ENABLED',
            'INTRANET_ACCESS_MANAGER_WRITE_ENABLED',
            'INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED',
            'INTRANET_ACCESS_MANAGER_DB_DSN',
            'INTRANET_ACCESS_MANAGER_DB_USER',
            'INTRANET_ACCESS_MANAGER_DB_PASSWORD',
            // UC107 secretary recovery: isolated WEB HMAC, never the Moodle key.
            'UC107_CONFIRMATION_RECOVERY_ENABLED',
            'UC107_CONFIRMATION_RECOVERY_STAFF_ROLES',
            'UC107_RECOVERY_SECRETARY_HMAC_SECRET',
            // Private code root used by the signed secretary handoff.
            'PRISMA_COURSE_ACCESS_CODE_ROOT',
            'INTRA_EDUCATION_REPORTS_WRITE_ENABLED',
            'INTRA_EDUCATION_REPORTS_WEB_WRITE_DSN',
            'INTRA_EDUCATION_REPORTS_WEB_WRITE_USER',
            'INTRA_EDUCATION_REPORTS_WEB_WRITE_PASSWORD',
        ] as $name) $keys[] = $name;
        foreach (['HOST', 'NAME', 'USER', 'PASSWORD', 'PORT', 'SOCKET'] as $suffix) {
            $keys[] = 'GESTIO_ADMIN_DB_' . $suffix;
        }
        return $keys;
    }

    /**
     * Default on hosting: sibling of public/, private/config/runtime-secrets.ini.
     * An explicit path is trusted operator configuration, never request input.
     * Existing process environment wins. Missing default files are tolerated for
     * existing env-based/local setups; consumers retain their own validation.
     */
    public static function load(?string $file = null): bool
    {
        $explicit = $file ?? getenv('INTRA_RUNTIME_SECRETS_FILE');
        if ($explicit !== false && (!is_string($explicit) || trim($explicit) === '')) {
            throw new RuntimeException('INTRA_RUNTIME_PRIVATE_PATH_INVALID', 503);
        }
        $candidate = is_string($explicit) ? $explicit
            : dirname(__DIR__) . '/private/config/runtime-secrets.ini';
        // Revalidate replacements made by FTP/another process, including symlinks.
        // A cached private realpath must not authorize a now-public target.
        clearstatcache(true);
        if (!is_file($candidate)) {
            if (is_string($explicit)) throw new RuntimeException('INTRA_RUNTIME_PRIVATE_FILE_MISSING', 503);
            return false;
        }
        $path = realpath($candidate);
        if ($path === false || !is_readable($path)) {
            throw new RuntimeException('INTRA_RUNTIME_PRIVATE_FILE_UNREADABLE', 503);
        }
        $roots = [realpath(__DIR__)];
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        if (is_string($documentRoot) && $documentRoot !== '') {
            $root = realpath($documentRoot);
            if ($root === false) throw new RuntimeException('INTRA_RUNTIME_WEBROOT_UNKNOWN', 503);
            $roots[] = $root;
        }
        foreach ($roots as $root) {
            if ($root !== false && ($path === $root || str_starts_with($path, rtrim($root, '/') . '/'))) {
                throw new RuntimeException('INTRA_RUNTIME_FILE_MUST_BE_PRIVATE', 503);
            }
        }
        if (self::$loadedPath !== null) {
            if (self::$loadedPath !== $path) throw new RuntimeException('INTRA_RUNTIME_PATH_CHANGED', 503);
            return true;
        }
        $size = @filesize($path);
        if (!function_exists('putenv') || !is_int($size) || $size > 65536) {
            throw new RuntimeException('INTRA_RUNTIME_LOAD_UNAVAILABLE', 503);
        }
        $contents = @file_get_contents($path, false, null, 0, 65537);
        if (!is_string($contents) || strlen($contents) > 65536 || str_contains($contents, "\0")) {
            throw new RuntimeException('INTRA_RUNTIME_PRIVATE_FILE_UNREADABLE', 503);
        }
        // Flat INI only; PHP's last-key-wins behavior must not mask duplicate keys.
        $seen = [];
        $quotedValues = [];
        $allowed = array_fill_keys(self::allowedKeys(), true);
        foreach (preg_split('/\r\n|\n|\r/', $contents) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, ';')) continue;
            if (preg_match('/^([A-Z][A-Z0-9_]*)\s*=/', $line, $match) !== 1) {
                throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
            }
            if (isset($seen[$match[1]])) {
                @error_log('INTRA_RUNTIME_DUPLICATE_KEY name=' . substr($match[1], 0, 128));
                throw new RuntimeException('INTRA_RUNTIME_KEYS_DUPLICATED', 503);
            }
            $seen[$match[1]] = true;
            // PHP's INI parser can tolerate an unterminated quote. Reject it
            // explicitly instead of installing a silently truncated credential.
            $syntax = ltrim(substr($line, strpos($line, '=') + 1));
            if (str_starts_with($syntax, '"')) {
                $closing = null;
                $escaped = false;
                for ($i = 1; $i < strlen($syntax); ++$i) {
                    if ($escaped) { $escaped = false; continue; }
                    if ($syntax[$i] === '\\') { $escaped = true; continue; }
                    if ($syntax[$i] === '"') { $closing = $i; break; }
                }
                $tail = $closing === null ? '' : trim(substr($syntax, $closing + 1));
                if ($closing === null || ($tail !== '' && !str_starts_with($tail, ';'))) {
                    throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
                }
                // Decode only INI quote/backslash escapes. INI_SCANNER_RAW
                // deliberately avoids interpolation but retains these escapes.
                $body = substr($syntax, 1, $closing - 1);
                $decoded = '';
                for ($i = 0; $i < strlen($body); ++$i) {
                    if ($body[$i] === '\\' && $i + 1 < strlen($body)
                        && in_array($body[$i + 1], ['\\', '"'], true)) ++$i;
                    $decoded .= $body[$i];
                }
                $quotedValues[$match[1]] = $decoded;
            } elseif (str_contains($syntax, '"') || str_starts_with($syntax, "'")) {
                throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
            }
        }
        try {
            $values = @parse_ini_string($contents, false, INI_SCANNER_RAW);
        } catch (Throwable $ignored) {
            throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
        }
        if (!is_array($values) || array_diff_key($seen, $values) !== [] || array_diff_key($values, $seen) !== []) {
            throw new RuntimeException('INTRA_RUNTIME_INI_INVALID', 503);
        }
        foreach ($quotedValues as $name => $value) $values[$name] = $value;
        foreach ($values as $name => $value) {
            if (!is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new RuntimeException('INTRA_RUNTIME_VALUE_INVALID', 503);
            }
        }
        if (!isset($values['SIF_ENV']) || $values['SIF_ENV'] === '') {
            @error_log('INTRA_RUNTIME_REQUIRED_KEY_MISSING name=SIF_ENV');
            throw new RuntimeException('INTRA_RUNTIME_REQUIRED_KEY_MISSING', 503);
        }
        if (!in_array($values['SIF_ENV'], ['development', 'test', 'preproduction'], true)
            && !($values['SIF_ENV']==='production'&&getenv('SIF_ENV')==='production')) {
            throw new RuntimeException('INTRA_RUNTIME_DEV_FILE_REQUIRED', 503);
        }
        $existingMode = getenv('SIF_ENV');
        if ($existingMode !== false && $existingMode !== $values['SIF_ENV']) {
            throw new RuntimeException('INTRA_RUNTIME_ENVIRONMENT_CONFLICT', 503);
        }
        // All lines must still be valid and unique, but extra keys never become
        // process variables. Keep the existing allowlist and every feature gate.
        $unknown = array_diff_key($values, $allowed);
        foreach (array_slice(array_keys($unknown), 0, 20) as $name) {
            @error_log('INTRA_RUNTIME_UNKNOWN_KEY_IGNORED name=' . substr($name, 0, 128));
        }
        if (count($unknown) > 20) {
            @error_log('INTRA_RUNTIME_UNKNOWN_KEYS_ADDITIONAL count=' . (count($unknown) - 20));
        }
        $values = array_intersect_key($values, $allowed);
        // Validate everything before the first putenv. Never print or log values.
        $installed = [];
        try {
            foreach ($values as $name => $value) {
                if (getenv($name) !== false) continue;
                if (!putenv($name . '=' . $value)) throw new RuntimeException('INTRA_RUNTIME_EXPORT_FAILED', 503);
                $installed[] = $name;
            }
        } catch (Throwable $ignored) {
            foreach ($installed as $name) putenv($name);
            throw new RuntimeException('INTRA_RUNTIME_EXPORT_FAILED', 503);
        }
        self::$loadedPath = $path;
        return true;
    }
}

