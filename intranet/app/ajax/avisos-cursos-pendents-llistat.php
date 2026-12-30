<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$root = dirname(__DIR__, 2);
try {
    require_once $root . '/app/IntranetPendingNoticeAccess.php';
    IntranetPendingNoticeAccess::openList();
    IntranetPendingNoticeAccess::assertPost('avisos-cursos-pendents-llistat.php');
    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]))
        !== 'application/json') {
        throw new RuntimeException('NOTICE_LIST_JSON_REQUIRED', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 2049);
    if (!is_string($raw) || strlen($raw) > 2048) {
        throw new RuntimeException('NOTICE_LIST_INPUT_TOO_LARGE', 413);
    }
    try {
        $decoded = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('NOTICE_LIST_INVALID_JSON', 400, $error);
    }
    if (!is_array($decoded) || array_is_list($decoded)) {
        throw new RuntimeException('NOTICE_LIST_JSON_OBJECT_REQUIRED', 422);
    }
    require_once $root . '/app/IntranetPendingNoticeCourseReader.php';
    if (($decoded['action'] ?? null) === 'editions') {
        $response = IntranetPendingNoticeCourseReader::pendingEditions(
            IntranetPendingNoticeCourseReader::editionFilter($decoded)
        );
    } else {
        $filter = IntranetPendingNoticeCourseReader::filter($decoded);
        if ($filter['mes'] === '') throw new RuntimeException('NOTICE_LIST_EDITION_REQUIRED', 422);
        $response = IntranetPendingNoticeCourseReader::listForEdition($filter);
    }
    http_response_code(200);
    echo json_encode(['ok'=>true] + $response,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if (!in_array($status, [400,401,403,404,405,413,415,422], true)) $status = 503;
    error_log('INTRA_PENDING_NOTICE_LIST_FAILED class=' . get_class($error) . ' status=' . $status);
    http_response_code($status);
    echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','email_sent'=>false,'mutation_performed'=>false],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}
