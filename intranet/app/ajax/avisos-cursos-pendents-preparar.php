<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$root = dirname(__DIR__, 2);
try {
    require_once $root . '/app/IntranetPendingNoticeAccess.php';
    $user = IntranetPendingNoticeAccess::open();
    IntranetPendingNoticeAccess::assertPost('avisos-cursos-pendents-preparar.php');
    IntranetPendingNoticeAccess::assertMayPrepareSend($user);
    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]))
        !== 'application/json') {
        throw new RuntimeException('NOTICE_PREPARE_JSON_REQUIRED', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) {
        throw new RuntimeException('NOTICE_PREPARE_BODY_TOO_LARGE', 413);
    }
    try { $input = json_decode($raw, true, 12, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) {
        throw new RuntimeException('NOTICE_PREPARE_INVALID_JSON', 400, $error);
    }
    if (!is_array($input) || array_is_list($input)) {
        throw new RuntimeException('NOTICE_PREPARE_OBJECT_REQUIRED', 422);
    }
    $keys = array_keys($input);
    sort($keys);
    if ($keys !== ['action', 'any', 'batch', 'curs', 'ids', 'mes']
        || !is_string($input['batch']) || !preg_match('/^[a-f0-9]{48}$/D', $input['batch'])
        || ($input['action'] ?? null) !== 'prepare'
        || !is_array($input['ids']) || !array_is_list($input['ids'])
        || count($input['ids']) < 1 || count($input['ids']) > 30) {
        throw new RuntimeException('NOTICE_PREPARE_INPUT_INVALID', 422);
    }

    require_once $root . '/app/IntranetPendingNoticeCourseReader.php';
    $edition = IntranetPendingNoticeCourseReader::filter([
        'action'=>'list', 'curs'=>$input['curs'], 'any'=>$input['any'],
        'mes'=>$input['mes'], 'after'=>0
    ]);
    if ($edition['mes'] === '') {
        throw new RuntimeException('NOTICE_PREPARE_EDITION_REQUIRED', 422);
    }
    $ids = [];
    foreach ($input['ids'] as $rawId) {
        if ((!is_int($rawId) && !is_string($rawId))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string)$rawId) !== 1
            || (float)$rawId > 2147483647
            || isset($ids[(int)$rawId])) {
            throw new RuntimeException('NOTICE_PREPARE_ID_DUPLICATED_OR_INVALID', 422);
        }
        $ids[(int)$rawId] = true;
    }

    $preview = $_SESSION['cur012_preview'] ?? [];
    if (($preview['expires'] ?? 0) < time()
        || !hash_equals($preview['batch'] ?? '', $input['batch'])
        || array_keys($preview['versions'] ?? []) !== array_keys($ids)) {
        throw new RuntimeException('NOTICE_PREVIEW_REQUIRED', 409);
    }
    [$actor] = SifAuthenticatedActor::fromUser($user);
    require_once $root . '/app/IntranetPendingCourseNoticeDraftReader.php';
    require_once $root . '/app/IntranetPendingNoticeOutboxConnection.php';
    require_once $root . '/app/IntranetPendingNoticeOutboxRepository.php';
    $db = IntranetPendingNoticeOutboxConnection::connect();

    $results = [];
    $held = [];
    foreach (array_keys($ids) as $id) {
        try {
            $draft = IntranetPendingCourseNoticeDraftReader::draft($id);
            if (!hash_equals($preview['versions'][$id], hash('sha256', serialize($draft)))
                || $draft['course'] !== $edition['curs']
                || (int)$draft['edition_year'] !== $edition['any']
                || (string)$draft['edition_month'] !== $edition['mes']) {
                throw new RuntimeException('NOTICE_PREPARE_WRONG_EDITION', 409);
            }
            $result = IntranetPendingNoticeOutboxRepository::prepare($db, $draft, $actor);
            $results[] = $result;
        } catch (Throwable $error) {
            error_log('INTRA_NOTICE_PREPARE_HELD id=' . $id . ' type=' . get_class($error));
            $held[] = ['id_insc'=>$id, 'status'=>'REVIEW'];
        }
    }

    http_response_code(200);
    echo json_encode([
        'ok'=>true,
        'prepared'=>$results,
        'held'=>$held,
        'emails_sent_by_request'=>0,
        'smtp_enabled'=>false
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if (!in_array($status, [400,401,403,404,405,409,413,415,422], true)) $status = 503;
    http_response_code($status);
    error_log('INTRA_NOTICE_PREPARE_FAILED class=' . get_class($error) . ' status=' . $status);
    echo json_encode([
        'ok'=>false, 'status'=>'UNAVAILABLE', 'emails_sent_by_request'=>0
    ], JSON_THROW_ON_ERROR);
}
