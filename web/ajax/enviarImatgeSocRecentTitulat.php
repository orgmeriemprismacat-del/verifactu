<?php

declare(strict_types=1);

/**
 * UC-111 A111-02: quarantine the legacy public evidence upload.
 * Source: codi-drive/web-actual/ajax/enviarImatgeSocRecentTitulat.php,
 * blob 5719ff2b7d198f2a19ba8634141ebd9f2d1df476 at main 78e6878c.
 * Original and comparison sources remain in their historical locations.
 *
 * No flag enables this route. A replacement needs an authenticated enrollment
 * binding and the existing SIF private-evidence service, not public resguards
 * or constructor-triggered mail. This is NOT that replacement workflow.
 */
http_response_code(503);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo json_encode([
    'ok' => false,
    'error_code' => 'UC111_PRIVATE_EVIDENCE_BRIDGE_PENDING',
    'message' => 'La pujada del justificant està temporalment deshabilitada. Contacta amb secretaria.',
    'mutation_performed' => false,
    'document_stored' => false,
    'notification_queued' => false,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
return;
