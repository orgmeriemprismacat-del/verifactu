<?php

declare(strict_types=1);

/** Legacy echo contract preserved; no remote assets or raw backend error details. */
function missatgeError(mixed $codiError): void
{
    $code = (is_int($codiError) || is_string($codiError))
        && preg_match('/^[0-9]{1,6}$/D', (string) $codiError) === 1
        ? (string) $codiError : '';
    if ($code !== '' && getenv('INTRA_ERROR_NOTIFICATIONS_ENABLED') === '1'
        && getenv('SIF_ENV') === 'development') {
        try {
            if (!is_file(dirname(__DIR__) . '/IntranetErrorNotificationLogger.php')
                || !is_file(dirname(__DIR__) . '/ApplicationErrorNotificationJournal.php')) {
                throw new RuntimeException('Notification hook dependency unavailable');
            }
            require_once dirname(__DIR__) . '/IntranetErrorNotificationLogger.php';
            IntranetErrorNotificationLogger::record($code);
        } catch (Throwable $ignored) {
            error_log('INTRA_ERROR_NOTIFICATION_HOOK_UNAVAILABLE');
        }
    }
    echo '<div class="container no-trobat" role="alert"><h1 class="text-centrat">Error'
        . ($code === '' ? '' : ' ' . $code)
        . '</h1><p class="text-centrat">No es pot completar la consulta. Refresca la pàgina; '
        . 'si l’error continua, comunica el codi al responsable del servei.</p></div>';
}
