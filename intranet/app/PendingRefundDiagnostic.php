<?php
declare(strict_types=1);

/** FAC044 diagnostics: fixed phase identifiers, no exception messages or personal data. */
final class PendingRefundDiagnostic
{
    public static function cause(string $stage, ?Throwable $error = null): string
    {
        $message = $error?->getMessage();
        // Only exact, locally defined identifiers/messages can influence the code.
        if ($stage === 'ACL') {
            return match ($message) {
                'FAC044_ROUTE_MISSING_OR_AMBIGUOUS' => 'ACL_ROUTE_MISSING_OR_AMBIGUOUS',
                'FAC044_ROUTE_LOOKUP_UNAVAILABLE' => 'ACL_ROUTE_LOOKUP',
                'FAC044_ACL_DENIED' => 'ACL_DENIED',
                default => 'ACL',
            };
        }
        if ($stage === 'COMMAND' && $message === 'FAC044_WITHDRAWAL_ACADEMIC_PENDING') {
            return 'WITHDRAWAL_ACADEMIC_PENDING';
        }
        if ($stage === 'QUEUE') {
            if (is_string($message) && preg_match('/^FAC044_SIF_HTTP_[2-5][0-9]{2}(?:_INVALID_RESPONSE)?$/D', $message)) {
                return substr($message, 7);
            }
            return match ($message) {
                'Canonical refund endpoint unavailable', 'Refund endpoint outside authorized environment' => 'SIF_ENDPOINT_CONFIG',
                'Refund internal identity unavailable' => 'SIF_HMAC_CONFIG',
                'Refund transport unavailable' => 'SIF_TRANSPORT',
                'Pending cases disabled' => 'SIF_ENVIRONMENT',
                'Invalid refund cursor' => 'SIF_CURSOR',
                'FAC044_SIF_RESPONSE' => 'SIF_RESPONSE',
                default => 'QUEUE',
            };
        }
        return $stage;
    }

    /** The more detailed principal/credential stages stay in the private log. */
    public static function publicCode(string $stage, int $status): string
    {
        if (str_starts_with($stage, 'SESSION_') && $status === 401
            && !in_array($stage, ['SESSION_EXPIRED', 'SESSION_TIMESTAMP', 'SESSION_INACTIVE'], true)) {
            return 'FAC044_SESSION_REVALIDATION';
        }
        return 'FAC044_'.$stage;
    }

    public static function report(string $stage, int $status, ?Throwable $error = null): string
    {
        $stage = self::cause($stage, $error);
        $reference = bin2hex(random_bytes(8));
        // Use the SQL driver error number only, never getMessage(), trace, file,
        // request body, parameters, cookie, identity or connection settings.
        $sqlCode = 0;
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof mysqli_sql_exception) {
                $sqlCode = (int) $cause->getCode();
                break;
            }
        }
        $type = match (true) {
            $error instanceof TypeError => 'type_error',
            $error instanceof Error => 'php_error',
            $error instanceof mysqli_sql_exception => 'mysqli_exception',
            $error instanceof RuntimeException => 'runtime_exception',
            $error === null => 'none',
            default => 'exception',
        };
        // A basename and source line locate the failure without a filesystem path.
        $file = $error === null ? '-' : basename($error->getFile());
        if (!preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $file)) $file = '-';
        error_log(sprintf('FAC044 ref=%s stage=%s http=%d type=%s mysql_errno=%d source=%s:%d',
            $reference, $stage, $status, $type, $sqlCode, $file, $error?->getLine() ?? 0));
        $code = self::publicCode($stage, $status);
        header('X-Prisma-FAC044-Diagnostic: '.$code.'; ref='.$reference);
        return $code.' · '.$reference;
    }
}
