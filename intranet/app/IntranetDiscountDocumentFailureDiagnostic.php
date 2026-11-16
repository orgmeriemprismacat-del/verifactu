<?php
declare(strict_types=1);

/**
 * Private, bounded diagnostics for documentary requests on INTRA DEV.
 * Never log request fields, document identifiers, user IDs, secrets, cookies
 * or arbitrary exception text. The browser only receives an opaque reference.
 */
final class IntranetDiscountDocumentFailureDiagnostic
{
    public static function reason(\Throwable $error): string
    {
        $message = $error->getMessage();
        $known = [
            'UC116_SECRETARY_DISABLED' => 'LOOKUP_CHANNEL_DISABLED',
            'UC116_CSRF_UNVERIFIED' => 'LOOKUP_CSRF_REJECTED',
            'UC020b secretary evidence route is not enabled.' => 'REVIEW_CHANNEL_DISABLED',
            'UC020b session confirmation is missing.' => 'REVIEW_CSRF_REJECTED',
            'INTRA_DISCOUNTS_SESSION_REQUIRED' => 'SESSION_UNVERIFIED',
            'INTRA_DISCOUNTS_ROUTE_PERMISSION_DENIED' => 'APARTATS_ROLE_DENIED',
            'INTRA_DISCOUNTS_ROUTE_POLICY_MISSING' => 'APARTATS_POLICY_MISSING',
            'INTRA_DISCOUNTS_ROUTE_POLICY_UNAVAILABLE' => 'APARTATS_POLICY_UNAVAILABLE',
            'UC116 internal endpoint is not configured safely.' => 'CLIENT_ENDPOINT_INVALID',
            'UC116 secure transport is unavailable.' => 'CLIENT_CURL_UNAVAILABLE',
            'UC116 response is uncertain; reconcile or retry with the same business request id.' => 'CLIENT_TRANSPORT_UNCERTAIN',
            'UC116_UPSTREAM_JSON_INVALID' => 'UPSTREAM_JSON_INVALID',
            'UC116_UPSTREAM_REPLY_INVALID' => 'UPSTREAM_REPLY_INVALID',
            'UC116_LOOKUP_RESPONSE_INVALID' => 'LOOKUP_REPLY_INVALID',
            'UC116_QUEUE_NOT_CONFIRMED' => 'LOOKUP_UPSTREAM_UNCONFIRMED',
            'UC116_QUEUE_TLS_TRANSPORT_UNAVAILABLE' => 'LOOKUP_CURL_UNAVAILABLE',
            'UC020b review availability is not verified.' => 'REVIEW_REPLY_INVALID',
        ];
        if (isset($known[$message])) return $known[$message];
        if (preg_match('/^UC116_UPSTREAM_CONFLICT_UC116_(CASE_RESOLVED|DOCUMENT_ABSENT|DOCUMENT_INTEGRITY|DOCUMENT_CONFLICT)$/D', $message, $parts) === 1) {
            return 'UPSTREAM_CONFLICT_' . $parts[1];
        }
        if (preg_match('/^UC116_UPSTREAM_HTTP_([1-5][0-9]{2})$/D', $message, $parts) === 1) {
            return 'UPSTREAM_HTTP_' . $parts[1];
        }
        if (preg_match('/^UC116_UPSTREAM_JSON_INVALID_(EMPTY|UTF8_BOM|HTML_PAGE|MARKUP_PREFIX|JSON_PREFIX|OTHER_TEXT)_(JSON|HTML|TEXT|UNKNOWN|OTHER)$/D', $message, $parts) === 1) {
            // A fixed shape/media category only; no bytes of the upstream body.
            return 'UPSTREAM_JSON_INVALID_' . $parts[1] . '_' . $parts[2];
        }
        return match (true) {
            $error instanceof \PDOException => 'DATABASE_FAILURE',
            $error instanceof \JsonException => 'JSON_FAILURE',
            $error instanceof \TypeError => 'PHP_TYPE_ERROR',
            $error instanceof \ParseError => 'PHP_PARSE_ERROR',
            $error instanceof \Error => 'PHP_RUNTIME_FAILURE',
            $error->getCode() === 401 => 'AUTHENTICATION_UNCLASSIFIED',
            $error->getCode() === 403 => 'AUTHORIZATION_UNCLASSIFIED',
            $error->getCode() === 409 => 'STATE_CONFLICT_UNCLASSIFIED',
            $error->getCode() === 422 => 'VALIDATION_UNCLASSIFIED',
            default => 'UNAVAILABLE_UNCLASSIFIED',
        };
    }

    public static function publicCode(\Throwable $error): string
    {
        // No personal data, storage paths or exception text in the response.
        $message=$error->getMessage();
        if($message==='UC020b private evidence bytes cannot be verified.')
            return 'UC116_DOCUMENT_INTEGRITY';
        $prefix='UC116_UPSTREAM_CONFLICT_';
        if(str_starts_with($message,$prefix)){
            $code=substr($message,strlen($prefix));
            if(in_array($code,[
                'UC116_CASE_RESOLVED','UC116_DOCUMENT_ABSENT',
                'UC116_DOCUMENT_INTEGRITY','UC116_DOCUMENT_CONFLICT',
            ],true)) return $code;
        }
        return 'UC116_DOCUMENT_CONFLICT';
    }

    public static function report(string $flow, string $phase, mixed $action, \Throwable $error, int $httpStatus): void
    {
        $flow = in_array($flow, ['EVIDENCE', 'LOOKUP'], true) ? $flow : 'UNKNOWN';
        $phases = [
            'FEATURE_GATE', 'HTTP_METHOD', 'SESSION_RECHECK', 'ACTION', 'SECTION_ACL',
            'CSRF', 'PAYLOAD', 'CLIENT_DEPENDENCY', 'CLIENT_CONFIG',
            'PAY_REQUEST', 'PAY_REPLY', 'DOCUMENT_VERIFICATION',
        ];
        $phase = in_array($phase, $phases, true) ? $phase : 'UNKNOWN';
        $actions = [
            'lookup', 'list', 'preview', 'download', 'review-state',
            'resolve', 'resolve-without-evidence', 'prepare-enrollment',
            'payment-access', 'submit',
        ];
        $action = is_string($action) && in_array($action, $actions, true) ? $action : 'UNKNOWN';
        $reference = bin2hex(random_bytes(8));
        header('X-Prisma-Intra-Documentary-Reference: ' . $reference);
        error_log('INTRA_DOCUMENTARY_FAILURE ref=' . $reference
            . ' flow=' . $flow . ' action=' . $action
            . ' phase=' . $phase . ' reason=' . self::reason($error)
            . ' http=' . $httpStatus);
    }
}
