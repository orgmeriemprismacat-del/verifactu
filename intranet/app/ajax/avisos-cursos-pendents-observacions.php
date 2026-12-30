<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
$root = dirname(__DIR__, 2);
try {
    require_once $root . '/app/IntranetPendingNoticeAccess.php';
    $user = IntranetPendingNoticeAccess::open();
    IntranetPendingNoticeAccess::assertPost('avisos-cursos-pendents-observacions.php');
    IntranetPendingNoticeAccess::assertMayEditObservations($user);
    if (strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/json') {
        throw new RuntimeException('NOTICE_OBSERVATIONS_JSON_REQUIRED', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 100001);
    if (!is_string($raw) || strlen($raw) > 100000) throw new RuntimeException('NOTICE_OBSERVATIONS_BODY_TOO_LARGE', 413);
    try { $input = json_decode($raw, true, 4, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw new RuntimeException('NOTICE_OBSERVATIONS_INVALID_JSON', 400); }
    if (!is_array($input)) throw new RuntimeException('NOTICE_OBSERVATIONS_INPUT_INVALID', 422);
    require_once $root . '/app/IntranetPendingNoticeObservationWriter.php';
    $input = IntranetPendingNoticeObservationPolicy::input($input);
    $result = IntranetPendingNoticeObservationWriter::save(IntranetPendingNoticeObservationWriter::connect(), $input);
    // Do not log observation content, email addresses or other personal data.
    echo json_encode(['ok'=>true, 'email_sent'=>false] + $result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    $status = (int)$error->getCode();
    if (!in_array($status, [400,401,403,404,405,409,413,415,422], true)) $status = 503;
    http_response_code($status);
    error_log('INTRA_NOTICE_OBSERVATIONS_FAILED class=' . get_class($error) . ' status=' . $status);
    echo json_encode(['ok'=>false, 'email_sent'=>false, 'status'=>$status === 409 ? 'CONFLICT' : 'UNAVAILABLE'], JSON_THROW_ON_ERROR);
}
