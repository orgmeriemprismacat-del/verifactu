<?php

declare(strict_types=1);

// Retired by DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01.
// No fiscal history, WEB/SIF connection, or bank intent is needed here.
// Keep the tombstone in the release to replace previously deployed copies.
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
http_response_code(410);
echo json_encode(['ok' => false, 'error_code' => 'ENDPOINT_RETIRED']);
