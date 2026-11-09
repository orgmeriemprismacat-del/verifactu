<?php
declare(strict_types=1);

/**
 * UC020b / WEB-DEV: report bounded, machine-readable failure diagnostics.
 * No submitted fields, exception trace, SQL, document contents or identity.
 * The caller remains responsible for authorization and HTTP status.
 */
final class Uc020bPendingFailureDiagnostic
{
    public static function code(Throwable $error): string
    {
        $message = $error->getMessage();
        if (preg_match('/^(?:UC020B|UC087)_[A-Z0-9_]{1,80}$/D', $message) === 1) {
            return $message;
        }
        return 'UC020B_PENDING_INTERNAL_FAILURE';
    }

    public static function category(Throwable $error): string
    {
        if ($error instanceof PDOException) {
            return 'DATABASE';
        }
        if ($error instanceof RuntimeException) {
            return 'APPLICATION';
        }
        return 'UNEXPECTED';
    }

    public static function reference(): string
    {
        return bin2hex(random_bytes(8));
    }
}
