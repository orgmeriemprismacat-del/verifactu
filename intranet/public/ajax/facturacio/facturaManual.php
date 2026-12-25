<?php
declare(strict_types=1);
// Public fixed AJAX gateway; session, ACL, CSRF and writes remain private.
$root = dirname(__DIR__, 3);
require_once $root . '/app/IntranetPublicBoundary.php';
IntranetPublicBoundary::enforce(__FILE__);
$private = $root . '/app/ajax/facturacio/facturaManual.php';
if (!is_file($private) || !is_readable($private) || is_link($private) || !@chdir($root)) {
    error_log('INTRA_MANUAL_PAGE stage=PRIVATE_AJAX_GATEWAY http=503');
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    exit('{"ok":false,"status":"REQUEST_REJECTED","invoice_issued":false,"payment_registered":false,"reconciliation_required":false,"can_repeat_issue":false,"message":"El servei de factura manual no està disponible"}');
}
require $private;
