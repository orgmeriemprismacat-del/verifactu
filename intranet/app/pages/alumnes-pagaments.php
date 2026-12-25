<?php
declare(strict_types=1);

// DEV entry into the canonical manual workspace, never the old UC002 dispatcher.
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    require_once dirname(__DIR__).'/IntranetRuntimeEnvironment.php';
    require_once dirname(__DIR__).'/Uc002PaymentAccess.php';
    IntranetRuntimeEnvironment::load();
    if (!Uc002PaymentAccess::devEntryEnabled()
        || !in_array($_SERVER['HTTP_HOST']??'', ['intranet-dev.prisma.cat','intranet-dev.prisma.cat:443'],true)
        || (!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)
            && (string)($_SERVER['SERVER_PORT']??'')!=='443'))
        throw new RuntimeException('Servei temporalment no disponible.',503);
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        header('Allow: GET');
        throw new RuntimeException('Mètode no permès',405);
    }
    if ($_GET!==[]) throw new RuntimeException('Petició no vàlida',422);
    Uc002PaymentAccess::open(true);
    // The destination rechecks its own exact ACL, edit permission and CSRF.
    header('Location: /facturacio/factures/crear-factura-manual/',true,303);
    return;
} catch (Throwable $error) {
    $status=in_array((int)$error->getCode(),[401,403,405,422,503],true)?(int)$error->getCode():503;
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($status);
    echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','mutation_performed'=>false,'message'=>'No es pot obrir la pantalla de pagaments.'],JSON_UNESCAPED_UNICODE);
    return;
}
