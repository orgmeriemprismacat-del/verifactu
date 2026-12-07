<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
$preview = Uc118GroupFormTransport::authorizePreview(['codi', 'tipusInsc']);
// Buffer legacy includes and renderer output. PHP closing tags or warnings
// must not make HTTP headers impossible to set on a classified failure.
$groupObLevel = ob_get_level();
ob_start();
try {
    include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
    include PrismaWebLayout::path('Text.php');
    include PrismaWebLayout::path('Url.php');
    include PrismaWebLayout::path('Numero.php');
    include PrismaWebLayout::path('Edicio.php');
    include PrismaWebLayout::path('DescompteGrup.php');
    include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
    include PrismaWebLayout::path('inc/missatgesError.php');

    $codi = $preview['codi'];
    $tipusInsc = $preview['tipusInsc'];

    // Any failed reinitialization must not leave a previous group's accepted
    // commercial context available to later steps in this browser session.
    unset($_SESSION['descompteGrup']);
    $descompteGrup = new DescompteGrup('ordinador');
    $mostrar = $descompteGrup->mostraFormulariInscripcionsGrup($codi, $tipusInsc);
    $_SESSION['descompteGrup'] = serialize($descompteGrup);
    // Make the prepared group durable BEFORE returning the initialized
    // marker: the next AJAX POST is allowed to use this same session.
    if (session_status() !== PHP_SESSION_ACTIVE || !session_write_close()) {
        throw new RuntimeException('UC118_GROUP_SESSION_SAVE_FAILED');
    }
    while (ob_get_level() > $groupObLevel) {
        ob_end_clean();
    }
    echo $mostrar;
} catch (Throwable $e) {
    while (ob_get_level() > $groupObLevel) {
        ob_end_clean();
    }
    // Do not return an error fragment as HTTP 200: the client requires exactly
    // one 'initialized' participant-count marker to advance to step 3.
    // Keep MySQL details and exception messages out of the public response.
    unset($_SESSION['descompteGrup']);
    $reason = $e->getMessage();
    $known = [
        'UC118_GROUP_COURSE_NOT_AVAILABLE' => [409, 'No hi ha cap edició del curs disponible per a aquesta inscripció.'],
        'UC118_GROUP_BASE_PRICE_NOT_AVAILABLE' => [409, 'No hi ha cap preu base vigent i vàlid per a aquesta edició del curs.'],
        'UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS' => [409, 'No es pot verificar una tarifa vigent i inequívoca de descompte per a aquest curs.'],
        'UC118_GROUP_TIER_INVALID' => [409, 'No es pot verificar la configuració de les tarifes del grup.'],
        'UC118_GROUP_TIER_BOUND_INVALID' => [409, 'No es pot verificar la configuració de les tarifes del grup.'],
        'UC118_GROUP_MONEY_INVALID' => [409, 'No es pot verificar el preu del grup.'],
        'UC118_GROUP_PRICE_READ_FAILED' => [503, 'No es poden consultar els preus del grup en aquest moment.'],
        'UC118_GROUP_SESSION_SAVE_FAILED' => [503, 'No s’ha pogut conservar la sessió del grup. Recarrega la pàgina i torna a començar.'],
    ];
    // Source-specific diagnosis, without disclosing SQL, paths or values.
    // The exact exception is recorded only in the PHP server log, correlated
    // with the short opaque trace shown to the browser operator.
    $publicCode = 'UC118_GROUP_PREVIEW_FAILED';
    if (isset($known[$reason])) {
        [$status, $publicMessage] = $known[$reason];
        $publicCode = $reason;
    } elseif ($reason === 'WEB_DATABASE_CONFIGURATION_INVALID') {
        $status = 503;
        $publicCode = 'UC118_GROUP_WEB_DB_CONFIG_INVALID';
        $publicMessage = 'La configuració de la base de dades WEB no està disponible.';
    } elseif ($e instanceof mysqli_sql_exception) {
        $status = 503;
        $publicMessage = 'No es pot completar una consulta de la base de dades WEB.';
        $publicCode = 'UC118_GROUP_WEB_DB_QUERY_FAILED';
        // Structural hints are exposed only on WEB-DEV; never SQL text,
        // schema names, connection details, query parameters or row content.
        if (getenv('SIF_ENV') === 'development'
            && strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === 'web-dev.prisma.cat') {
            if ((int) $e->getCode() === 1146) {
                $publicCode = 'UC118_GROUP_WEB_DB_TABLE_MISSING';
            } elseif ((int) $e->getCode() === 1054) {
                $publicCode = 'UC118_GROUP_WEB_DB_COLUMN_MISSING';
            }
        }
    } elseif ($e instanceof Error) {
        $status = 503;
        $publicCode = 'UC118_GROUP_PHP_RUNTIME_FAILURE';
        $publicMessage = 'El formulari ha trobat un error d’execució PHP.';
    } else {
        $status = 503;
        $publicMessage = 'No es pot iniciar el formulari del grup en aquest moment.';
    }
    $traceId = bin2hex(random_bytes(6));
    // Reuse the WEB private logger (with PHP error_log fallback). A trace
    // remains useful over FTP even where the PHP global error log is hidden.
    try {
        require_once PrismaWebLayout::path('inc/LegacyWebErrorLogger.php');
        LegacyWebErrorLogger::recordThrowable(
            'UC118_GROUP_STEP2_TRACE=' . $traceId,
            $e,
            '/ajax/mostrar_formulari_inscripcions_grup.php'
        );
    } catch (Throwable $loggingFailure) {
        // The logger is never allowed to replace the original HTTP error.
        error_log('UC118_GROUP_STEP2_LOGGING_FAILED trace=' . $traceId);
    }
    http_response_code($status);
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Prisma-Group-Error: ' . $publicCode);
    header('X-Prisma-Group-Trace: ' . $traceId);
    header('Content-Type: text/html; charset=utf-8');
    echo '<p role="alert">' . htmlspecialchars($publicMessage, ENT_QUOTES, 'UTF-8') . '</p>';
}

?>
