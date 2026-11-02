<?php
// UC-108 backend reference is incomplete. Do not enable registration until its dedicated gate passes.
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');
http_response_code(503);
echo json_encode(['ok' => false, 'error' => 'UC108_BACKEND_NOT_RELEASED']);
