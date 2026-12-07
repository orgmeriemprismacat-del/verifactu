<?php

declare(strict_types=1);

// UC-001 cutover candidate: RETIRED legacy invoice mutation.
// Intentionally standalone: no session, database, SIF, or side effects.
// Not approved for deployment until the invoice UI and UC-005 workflow are verified.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
http_response_code(410);

echo json_encode([
    'ok' => false,
    'error_code' => 'LEGACY_INVOICE_MUTATION_RETIRED',
    'action' => 'EDIT_LEGACY_INVOICE',
    'error' => 'Edició directa de factures llegades retirada. Consulteu el flux de facturació SIF autoritzat.',
    'mutation_performed' => false,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
