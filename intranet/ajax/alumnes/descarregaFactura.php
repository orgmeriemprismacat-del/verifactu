<?php
declare(strict_types=1);

// Intentionally retired: a legacy invoice group ID is NOT an immutable
// SIF document ID. Never generate or re-render a fiscal PDF via Dompdf here.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/plain; charset=utf-8');
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo 'Error: mètode no permès';
    return;
}
http_response_code(410);
echo 'Error: descàrrega històrica retirada. Cal usar el document immutable autoritzat del SIF.';
