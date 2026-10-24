<?php
declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Exception\SifException;

/**
 * UC-008: isolate errors on the experimental durable panel channel.
 * Never expose PDO, DSN or schema diagnostics on this opt-in path.
 */
final class IncidentDurableRequestGuard
{
    private const GUARDED = [
        'prepare', 'prepared_status', 'assign', 'evidence',
        'resolve', 'dismiss', 'reopen',
    ];
    // The four panel reads also need a safe error boundary with the flag
    // OFF: a failed journal or connection must not reflect private SQL/DSN.
    private const READS = ['recover', 'view', 'summary', 'list'];

    public static function isGuarded(string $action): bool
    {
        return in_array($action, self::READS, true)
            || (getenv('SIF_UC008_DURABLE_PREPARE_ENABLED') === '1'
                && in_array($action, self::GUARDED, true));
    }

    public static function sanitize(\Throwable $error): \Throwable
    {
        // Preserve only known application denials, never unexpected 5xx,
        // driver messages or arbitrary exception text from internal services.
        if ($error instanceof SifException
            && in_array($error->getCode(), [400, 401, 403, 404, 409, 422], true)) {
            return $error;
        }

        return SifException::unavailable('Durable incident command service unavailable');
    }
}
