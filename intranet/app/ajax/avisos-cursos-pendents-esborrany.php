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
    IntranetPendingNoticeAccess::assertPost('avisos-cursos-pendents-esborrany.php');
    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]))
        !== 'application/json') {
        throw new RuntimeException('NOTICE_DRAFT_JSON_REQUIRED', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) {
        throw new RuntimeException('NOTICE_DRAFT_BODY_TOO_LARGE', 413);
    }
    try { $payload = json_decode($raw, true, 12, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new RuntimeException('NOTICE_DRAFT_INVALID_JSON', 400, $error); }
    if (!is_array($payload) || array_is_list($payload)) {
        throw new RuntimeException('NOTICE_DRAFT_OBJECT_REQUIRED', 422);
    }
    $keys = array_keys($payload);
    sort($keys);
    if ($keys !== ['action', 'any', 'curs', 'ids', 'mes']
        || ($payload['action'] ?? null) !== 'preview'
        || !is_array($payload['ids'])
        || !array_is_list($payload['ids'])
        || count($payload['ids']) === 0
        || count($payload['ids']) > 30) {
        throw new RuntimeException('NOTICE_DRAFT_INPUT_INVALID', 422);
    }
    require_once $root . '/app/IntranetPendingNoticeCourseReader.php';
    $edition = IntranetPendingNoticeCourseReader::filter([
        'action'=>'list', 'curs'=>$payload['curs'],
        'any'=>$payload['any'], 'mes'=>$payload['mes'], 'after'=>0,
    ]);
    if ($edition['mes'] === '') throw new RuntimeException('NOTICE_DRAFT_EDITION_REQUIRED', 422);
    require_once $root . '/app/IntranetPendingCourseNoticeDraftReader.php';
    $drafts = [];
    $versions = [];
    $blocked = [];
    $seen = [];
    foreach ($payload['ids'] as $rawId) {
        if ((!is_int($rawId) && !is_string($rawId))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string)$rawId) !== 1
            || (float)$rawId > 2147483647 || isset($seen[(string)$rawId])) {
            throw new RuntimeException('NOTICE_DRAFT_ENROLLMENT_INVALID', 422);
        }
        $id = (int)$rawId;
        $seen[(string)$id] = true;
        try {
            $draft = IntranetPendingCourseNoticeDraftReader::draft($id);
            if ($draft['course'] !== $edition['curs']
                || (int)$draft['edition_year'] !== $edition['any']
                || (string)$draft['edition_month'] !== $edition['mes']) {
                throw new RuntimeException('NOTICE_DRAFT_EDITION_MISMATCH', 409);
            }
            // The browser gets a plain text preview, not an HTML document or
            // a token that could be forwarded accidentally.
            $versions[$id] = hash('sha256', serialize($draft));
            $signature = IntranetPendingCourseMailComposer::signedHtml('',IntranetPendingCourseMailComposer::signatureFor($user));
            $draft['body_text'] .= "\n\n".trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</p>|</div>~i',"\n",$signature)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
            unset($draft['body_html']);
            $drafts[] = $draft;
        } catch (Throwable $error) {
            error_log('INTRA_NOTICE_DRAFT_HELD id=' . $id . ' class=' . get_class($error));
            $blocked[] = ['id_insc'=>$id, 'status'=>'REVIEW',
                'message'=>'La matrícula requereix revisió o ja consta avisada.'];
        }
    }
    // Only the last selection in this session may be confirmed.
    $batch = bin2hex(random_bytes(24));
    $_SESSION['cur012_preview'] = ['expires'=>time()+900, 'versions'=>$versions, 'batch'=>$batch];
    http_response_code(200);
    echo json_encode([
        'ok'=>true,
        'batch'=>$batch, 'drafts'=>$drafts,
        'blocked'=>$blocked,
        'email_sent'=>false,
        'mutation_performed'=>false,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if (!in_array($status, [400,401,403,404,405,409,413,415,422], true)) $status = 503;
    error_log('INTRA_NOTICE_DRAFT_FAILED class=' . get_class($error) . ' status=' . $status);
    http_response_code($status);
    echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','email_sent'=>false,
        'mutation_performed'=>false], JSON_THROW_ON_ERROR);
}
