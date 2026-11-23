<?php
declare(strict_types=1);

/**
 * Private, fixed-category diagnostics for UC019 secretary validation.
 * Log no enrollment IDs, user identifiers, request IDs, cookies, CSRF values,
 * HMAC secrets, SQL or arbitrary exception messages.
 */
final class IntranetUsocValidationFailureDiagnostic
{
    public static function reason(
        \Throwable $error, mixed $upstreamError = null, ?int $upstreamHttp = null
    ): string
    {
        $known = [
            'INTRA_DISCOUNTS_SESSION_REQUIRED' => 'SESSION_UNVERIFIED',
            'INTRA_DISCOUNTS_ROUTE_PERMISSION_DENIED' => 'APARTATS_PERMISSION_DENIED',
            'INTRA_DISCOUNTS_ROUTE_POLICY_MISSING' => 'APARTATS_POLICY_MISSING',
            'INTRA_DISCOUNTS_ROUTE_POLICY_UNAVAILABLE' => 'APARTATS_POLICY_UNAVAILABLE',
            'INTRA_DISCOUNTS_CURRENT_ROLES_REQUIRED' => 'CURRENT_ROLES_MISSING',
            'INTRA_DISCOUNTS_CURRENT_ROLES_INVALID' => 'CURRENT_ROLES_INVALID',
            'Token de sessio no valid' => 'USOC_CSRF_INVALID',
            'UC-019 secretaria no habilitada en aquest entorn' => 'USOC_CHANNEL_DISABLED',
        ];
        if (isset($known[$error->getMessage()])) {
            return $known[$error->getMessage()];
        }
        if (preg_match('/^UC019_UPSTREAM_HTTP_(401|403|409|422|503)$/D', $error->getMessage(), $m) === 1) {
            return $m[1] === '503'
                ? self::upstreamServerReason($upstreamError, $upstreamHttp)
                : 'USOC_UPSTREAM_HTTP_' . $m[1];
        }
        return match (true) {
            $error instanceof \PDOException => 'DATABASE_FAILURE',
            $error instanceof \TypeError => 'PHP_TYPE_ERROR',
            $error instanceof \Error => 'PHP_RUNTIME_ERROR',
            $error->getCode() === 401 => 'SESSION_UNCLASSIFIED',
            $error->getCode() === 403 => 'AUTHORIZATION_UNCLASSIFIED',
            $error->getCode() === 409 => 'STATE_CONFLICT',
            $error->getCode() === 422 => 'INPUT_INVALID',
            default => 'SERVICE_UNAVAILABLE',
        };
    }

    /**
     * The INTRA response may be HTTP 503 even when PAY returned HTTP 500.
     * Retain that distinction in private logs without exposing upstream text.
     */
    private static function upstreamServerReason(mixed $upstreamError, ?int $upstreamHttp): string
    {
        if ($upstreamHttp === null || $upstreamHttp === 503) {
            return self::upstream503Reason($upstreamError);
        }
        if ($upstreamHttp === 500) {
            if (!is_string($upstreamError) || strlen($upstreamError) > 512) {
                return 'USOC_UPSTREAM_HTTP_500_UNCLASSIFIED';
            }
            return match ($upstreamError) {
                'UC-019 WEB writer DSN not configured'
                    => 'USOC_UPSTREAM_500_WEB_WRITER_DSN_MISSING',
                'Legacy DB DSN not configured'
                    => 'USOC_UPSTREAM_500_WEB_READER_DSN_MISSING',
                default => 'USOC_UPSTREAM_HTTP_500_UNCLASSIFIED',
            };
        }
        return match ($upstreamHttp) {
            502 => 'USOC_UPSTREAM_HTTP_502',
            504 => 'USOC_UPSTREAM_HTTP_504',
            default => 'USOC_UPSTREAM_HTTP_OTHER',
        };
    }

    /** Classify only an exact, approved PAY error; never log its raw message. */
    private static function upstream503Reason(mixed $upstreamError): string
    {
        if (!is_string($upstreamError) || strlen($upstreamError) > 512) {
            return 'USOC_UPSTREAM_HTTP_503_UNCLASSIFIED';
        }
        return match ($upstreamError) {
            'UC-019 secretary validation is not enabled'
                => 'USOC_UPSTREAM_503_FEATURE_DISABLED',
            'UC-019 secretary databases are not the DEV pair'
                => 'USOC_UPSTREAM_503_DATABASE_TARGET_MISMATCH',
            'Intranet discount authorization is unavailable.'
                => 'USOC_UPSTREAM_503_INTRA_ACL_UNAVAILABLE',
            'Intranet discount authorization lookup failed.',
            'Intranet discount policy lookup failed.'
                => 'USOC_UPSTREAM_503_INTRA_ACL_QUERY_FAILED',
            'Intranet discount policy lookup inconsistent.'
                => 'USOC_UPSTREAM_503_INTRA_ACL_QUERY_INCONSISTENT',
            'Intranet database identity unreadable.'
                => 'USOC_UPSTREAM_503_INTRA_DATABASE_UNAVAILABLE',
            'WEB enrollment engine preflight is unavailable'
                => 'USOC_UPSTREAM_503_WEB_ENGINE_UNAVAILABLE',
            'USOC authoritative offer source is unavailable'
                => 'USOC_UPSTREAM_503_OFFER_SOURCE_UNAVAILABLE',
            default => 'USOC_UPSTREAM_HTTP_503_UNCLASSIFIED',
        };
    }

    public static function report(
        mixed $action, string $phase, \Throwable $error, int $http,
        mixed $upstreamError = null, ?int $upstreamHttp = null
    ): void
    {
        $actions = ['list', 'preview', 'decide', 'payment-access'];
        $phases = ['FEATURE_GATE','HTTP_METHOD','SESSION_RECHECK','ACTION',
            'SECTION_ACL','CSRF','SIF_CLIENT','SIF_REQUEST','SIF_RESPONSE','RESULT_VALIDATION'];
        $action = is_string($action) && in_array($action,$actions,true) ? $action : 'UNKNOWN';
        $phase = in_array($phase,$phases,true) ? $phase : 'UNKNOWN';
        $ref = bin2hex(random_bytes(8));
        header('X-Prisma-Intra-Usoc-Reference: '.$ref);
        $safeUpstreamHttp = $upstreamHttp !== null && $upstreamHttp >= 100 && $upstreamHttp <= 599
            ? $upstreamHttp : 0;
        error_log('INTRA_USOC_VALIDATION_FAILURE ref='.$ref
            .' action='.$action.' phase='.$phase
            .' reason='.self::reason($error, $upstreamError, $upstreamHttp)
            .' http='.$http.' upstream_http='.$safeUpstreamHttp);
    }
}
