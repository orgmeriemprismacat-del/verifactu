<?php
declare(strict_types=1);

/**
 * Private, fixed-category diagnostics for UC019 secretary validation.
 * Log no enrollment IDs, user identifiers, request IDs, cookies, CSRF values,
 * HMAC secrets, SQL or arbitrary exception messages.
 */
final class IntranetUsocValidationFailureDiagnostic
{
    public static function reason(\Throwable $error): string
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
            return 'USOC_UPSTREAM_HTTP_' . $m[1];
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

    public static function report(mixed $action, string $phase, \Throwable $error, int $http): void
    {
        $actions = ['list', 'preview', 'decide', 'payment-access'];
        $phases = ['FEATURE_GATE','HTTP_METHOD','SESSION_RECHECK','ACTION',
            'SECTION_ACL','CSRF','SIF_CLIENT','SIF_REQUEST','SIF_RESPONSE','RESULT_VALIDATION'];
        $action = is_string($action) && in_array($action,$actions,true) ? $action : 'UNKNOWN';
        $phase = in_array($phase,$phases,true) ? $phase : 'UNKNOWN';
        $ref = bin2hex(random_bytes(8));
        header('X-Prisma-Intra-Usoc-Reference: '.$ref);
        error_log('INTRA_USOC_VALIDATION_FAILURE ref='.$ref
            .' action='.$action.' phase='.$phase
            .' reason='.self::reason($error).' http='.$http);
    }
}
