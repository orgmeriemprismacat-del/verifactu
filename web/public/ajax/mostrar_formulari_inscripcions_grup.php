<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
$preview = Uc118GroupFormTransport::authorizePreview(['codi', 'tipusInsc']);
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Edicio.php');
include PrismaWebLayout::path('DescompteGrup.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
    $codi = $preview['codi'];
    $tipusInsc = $preview['tipusInsc'];

    // Any failed reinitialization must not leave a previous group's accepted
    // commercial context available to later steps in this browser session.
    unset($_SESSION['descompteGrup']);
    $descompteGrup = new DescompteGrup('ordinador');
    $mostrar = $descompteGrup->mostraFormulariInscripcionsGrup($codi, $tipusInsc);
    $_SESSION['descompteGrup'] = serialize($descompteGrup);
    echo $mostrar;
} catch (Throwable $e) {
    // Do not return an error fragment as HTTP 200: the client requires exactly
    // one 'initialized' participant-count marker to advance to step 3.
    // Keep MySQL details and exception messages out of the public response.
    unset($_SESSION['descompteGrup']);
    $reason = $e->getMessage();
    $known = [
        'UC118_GROUP_COURSE_NOT_AVAILABLE' => [409, 'No hi ha cap edició del curs disponible per a aquesta inscripció.'],
        'UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS' => [409, 'No es pot verificar una tarifa vigent i inequívoca de descompte per a aquest curs.'],
        'UC118_GROUP_TIER_INVALID' => [409, 'No es pot verificar la configuració de les tarifes del grup.'],
        'UC118_GROUP_TIER_BOUND_INVALID' => [409, 'No es pot verificar la configuració de les tarifes del grup.'],
        'UC118_GROUP_MONEY_INVALID' => [409, 'No es pot verificar el preu del grup.'],
        'UC118_GROUP_PRICE_READ_FAILED' => [503, 'No es poden consultar els preus del grup en aquest moment.'],
    ];
    [$status, $publicMessage] = $known[$reason] ??
        [503, 'No es pot iniciar el formulari del grup en aquest moment.'];
    $publicCode = isset($known[$reason]) ? $reason : 'UC118_GROUP_PREVIEW_FAILED';
    error_log('UC118 group step 2 failed: ' . get_class($e)
        . ' code=' . (string) $e->getCode()
        . ' reason=' . $reason);
    http_response_code($status);
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Prisma-Group-Error: ' . $publicCode);
    header('Content-Type: text/html; charset=utf-8');
    echo '<p role="alert">' . htmlspecialchars($publicMessage, ENT_QUOTES, 'UTF-8') . '</p>';
}

?>
