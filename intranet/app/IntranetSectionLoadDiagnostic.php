<?php
declare(strict_types=1);

/** Safe correlation for page load errors; never emit DB errors, paths or values. */
final class IntranetSectionLoadDiagnostic
{
    public static function describe(string $page, string $phase, Throwable $error, ?int $sessionStatus = null,
        ?string $sessionStage = null, ?Throwable $sessionError = null): array
    {
        $phases = ['DEPENDENCIES', 'METHOD', 'SESSION', 'ACL', 'RENDER', 'NOTICE_CHANNEL', 'NOTICE_READ', 'NOTICE_RENDER', 'NOTICE_PORTAL', 'DELIVERY'];
        if (!in_array($phase, $phases, true)) $phase = 'RENDER';
        $code = (int) $error->getCode();
        $status = in_array($code, [401,403,405], true) ? $code : 503;
        if ($phase === 'SESSION') {
            $status = $sessionStatus === 401 ? 401 : 503;
            $error = $sessionError ?? $error;
        }
        $stage = $phase === 'SESSION' && is_string($sessionStage)
            && preg_match('/^SESSION_[A-Z_]{1,60}$/D', $sessionStage) === 1 ? $sessionStage : $phase;
        $reference = bin2hex(random_bytes(8));
        $safeName = static fn(string $name): string => preg_match('/^[a-zA-Z0-9_.-]{1,120}$/D', $name) === 1 ? $name : 'unknown';
        $type = match (true) {
            $error instanceof mysqli_sql_exception => 'mysqli_sql_exception',
            $error instanceof Error => 'php_error',
            $error instanceof RuntimeException => 'runtime_exception',
            default => 'exception',
        };
        $errno = $error instanceof mysqli_sql_exception ? (int) $error->getCode() : 0;
        error_log('INTRA_SECTION_LOAD ref=' . $reference . ' page=' . $safeName(basename($page))
            . ' stage=' . $stage . ' http=' . $status . ' type=' . $type . ' mysql_errno=' . $errno
            . ' source=' . $safeName(basename($error->getFile())) . ':' . $error->getLine());
        return ['status'=>$status, 'reference'=>$reference, 'stage'=>$stage];
    }

    public static function respond(array $diagnostic): never
    {
        http_response_code($diagnostic['status']);
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/plain; charset=utf-8');
        exit('No s’ha pogut carregar l’apartat. Diagnòstic: ' . $diagnostic['stage'] . ' · ' . $diagnostic['reference']);
    }
}
