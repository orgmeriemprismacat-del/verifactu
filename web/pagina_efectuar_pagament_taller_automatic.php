<?php
declare(strict_types=1);

/**
 * UC-014a canonical-only initiation. The historical TALLER V1 checkout has
 * been retired for NEW orders, including sandbox. Signed V1 callbacks are
 * still accepted at realitzaPagamentTallerAutomatic.php for review/custody;
 * that callback is never a way to initiate another payment.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Content-Type: text/plain; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Mètode no permès.');
}
$enabled = filter_var(getenv('SIF_REDSYS_TALLER_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
$drained = filter_var(getenv('SIF_REDSYS_TALLER_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN);
if (!$enabled || !$drained) {
    // Never open a new Redsys V1 sandbox/prod order as a fallback. This also
    // keeps partially configured transitions safe until evidence is approved.
    http_response_code(503);
    exit('El pagament del taller encara no està disponible. Contacta amb secretaria.');
}

// SIF performs its own signed checkout, billing nonce and WEB price checks.
require __DIR__ . '/pagina_efectuar_pagament_taller_sif.php';
