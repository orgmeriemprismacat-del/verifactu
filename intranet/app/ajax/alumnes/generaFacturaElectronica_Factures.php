<?php

// UC-004 cutover boundary.
// Adapted from codi-drive/intranet-actual/ajax/alumnes/generaFacturaElectronica_Factures.php
// Source blob: 2367046254fcd9049928264056094cf62b3b6c8a (main 78e6878c).
//
// The replacement contract uses the signed SIF command bridge below.
// Its canonical UI remains gated; this tombstone does not activate it:
//   browser -> sifFacturaAbansPagar.php -> SIF before-payment.php.
//
// Keep this legacy URL fail-closed so a stale client, bookmark or direct POST
// cannot bypass server-side authorization, CSRF, idempotency, fiscal chaining
// and the UC-004 coverage guard.
//
// The legacy Intranet::generarFacturaElectronica_Alumnes() implementation is
// retained only as historical code until the broader legacy cleanup. It is no
// longer an authorised fiscal entry point.

http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

echo json_encode([
    'ok' => false,
    'error' => 'Flux llegat de factura abans de pagar retirat. Utilitza el circuit SIF.',
    'code' => 'UC004_LEGACY_MUTATION_RETIRED',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
