<?php
declare(strict_types=1);

// UC-002: release fence. No payment, queue or SMTP operation is authorized.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode([
    'ok' => false,
    'status' => 'UNAVAILABLE',
    'notice_queued' => false,
    'mail_sent' => false,
    'error' => 'L’enviament de rebuts manuals està pendent de validació.',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
