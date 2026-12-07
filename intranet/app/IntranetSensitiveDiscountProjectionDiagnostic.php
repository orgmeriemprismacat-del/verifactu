<?php
declare(strict_types=1);

/**
 * Private, bounded UC020b projection diagnostics for INTRA-DEV.
 *
 * No POST data, enrollment/validation UUID, business request ID, roles,
 * names, SQL, headers, session IDs or exception free text enter the log.
 */
final class IntranetSensitiveDiscountProjectionDiagnostic
{
    public static function reason(\Throwable $error): string
    {
        $known = [
            'UC020b secretary evidence route is not enabled.' => 'DOCUMENTARY_CHANNEL_DISABLED',
            'UC020b secretary price projection not enabled.' => 'PROJECTION_CHANNEL_DISABLED',
            'INTRA_DISCOUNTS_SESSION_REQUIRED' => 'SESSION_UNVERIFIED',
            'INTRA_DISCOUNTS_ROUTE_PERMISSION_DENIED' => 'APARTATS_EDIT_DENIED',
            'INTRA_DISCOUNTS_ROUTE_POLICY_MISSING' => 'APARTATS_POLICY_MISSING',
            'INTRA_DISCOUNTS_ROUTE_POLICY_UNAVAILABLE' => 'APARTATS_POLICY_UNAVAILABLE',
            'INTRA_DISCOUNTS_CURRENT_ROLES_REQUIRED' => 'CURRENT_ROLES_MISSING',
            'INTRA_DISCOUNTS_CURRENT_ROLES_INVALID' => 'CURRENT_ROLES_INVALID',
            'UC020b session confirmation is missing.' => 'CSRF_REJECTED',
            'UC020b projection action unavailable.' => 'INVALID_ACTION',
            'UC020b signed projection fields invalid.' => 'INVALID_FIELDS',
            'UC020b case or request identity invalid.' => 'INVALID_IDENTIFIERS',
            'UC020b private projection transport not configured.' => 'CLIENT_CONFIG_REJECTED',
            'UC020b secure transport unavailable.' => 'TRANSPORT_UNAVAILABLE',
            'UC020b secure transport options unavailable.' => 'TRANSPORT_OPTIONS_REJECTED',
            'UC020b private projection result uncertain; use same business request id.' => 'TRANSPORT_UNCERTAIN',
            'UC020B_PROJECTION_UPSTREAM_JSON_INVALID' => 'UPSTREAM_JSON_INVALID',
            'UC020B_PROJECTION_UPSTREAM_REPLY_INVALID' => 'UPSTREAM_REPLY_INVALID',
            'UC020b projection response request binding changed.' => 'RESULT_REQUEST_MISMATCH',
            'UC020b projection result binding invalid.' => 'RESULT_CASE_MISMATCH',
            'UC020b approved amount binding unconfirmed.' => 'BINDING_UNCONFIRMED',
        ];
        $message = $error->getMessage();
        if (isset($known[$message])) return $known[$message];
        if (preg_match('/^UC020B_PROJECTION_UPSTREAM_HTTP_([1-5][0-9]{2})$/D', $message, $match) === 1) {
            return 'UPSTREAM_HTTP_' . $match[1];
        }
        return match (true) {
            $error instanceof \PDOException => 'DATABASE_FAILURE',
            $error instanceof \JsonException => 'JSON_FAILURE',
            $error instanceof \TypeError => 'PHP_TYPE_ERROR',
            $error instanceof \ParseError => 'PHP_PARSE_ERROR',
            $error instanceof \Error => 'PHP_RUNTIME_FAILURE',
            $error->getCode() === 401 => 'AUTHENTICATION_REJECTED',
            $error->getCode() === 403 => 'AUTHORIZATION_REJECTED',
            $error->getCode() === 409 => 'STATE_CONFLICT',
            $error->getCode() === 422 => 'VALIDATION_REJECTED',
            default => 'UNAVAILABLE',
        };
    }

    public static function report(string $phase, mixed $action, \Throwable $error, int $http): void
    {
        $phases = ['FEATURE_GATE','HTTP_METHOD','SESSION_RECHECK','SECTION_ACL',
            'CSRF','PAYLOAD','CLIENT_CONFIG','PAY_REQUEST','PAY_REPLY'];
        $actions = ['inspect','bind-approved-amount','prepare','complete','reconcile','reconcile-notification'];
        $phase = in_array($phase,$phases,true) ? $phase : 'UNKNOWN';
        $action = is_string($action) && in_array($action,$actions,true) ? $action : 'UNKNOWN';
        $ref = bin2hex(random_bytes(8));
        header('X-Prisma-Intra-UC020b-Reference: ' . $ref);
        error_log('INTRA_UC020B_PROJECTION_FAILURE ref=' . $ref
            . ' action=' . $action . ' phase=' . $phase
            . ' reason=' . self::reason($error) . ' http=' . $http);
    }
}
