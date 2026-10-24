<?php

declare(strict_types=1);

/**
 * UC-116: legacy discount evidence upload is not an authorized storage channel.
 * Until the authenticated, enrollment-bound private evidence service is ready,
 * refuse every request before loading legacy code, accepting bytes or sending mail.
 * Never re-enable this route by an environment flag or a public filename.
 */
http_response_code(503);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
echo json_encode(
    [
        'ok' => false,
        'status' => 'DISCOUNT_EVIDENCE_UPLOAD_UNAVAILABLE',
        'message' => 'La càrrega segura de justificants no està disponible.',
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
return;
