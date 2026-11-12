<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo '{"ok":false,"code":"METHOD_NOT_ALLOWED"}';
    return;
}

$web = null;
try {
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
        || (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) {
        throw new RuntimeException('DISCOUNT_QUEUE_REQUEST_INVALID', 403);
    }
    // The shared session bootstrap assigns its own $root in this include scope.
    // File-relative paths keep subsequent dependencies independent of that state.
    require dirname(__DIR__, 2) . '/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2) . '/IntranetDiscountSectionAccess.php';
    require_once dirname(__DIR__, 2) . '/DiscountValidationQueueReader.php';
    require_once dirname(__DIR__, 2) . '/NoviceSecretaryRuntimeGate.php';
    require_once dirname(__DIR__, 2) . '/UC019SecretaryAccess.php';
    require_once dirname(__DIR__, 2) . '/UC020bSecretaryEvidenceGate.php';
    require_once dirname(__DIR__, 2) . '/ConnexioWeb.php';

    IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'READ');
    DiscountValidationQueueReader::assertCsrf($_POST['csrfToken'] ?? null);
    $action = $_POST['action'] ?? null;
    if (!in_array($action, ['pending', 'detail'], true)) {
        throw new RuntimeException('DISCOUNT_QUEUE_ACTION_INVALID', 422);
    }
    $kind = DiscountValidationQueueReader::kind($_POST['kind'] ?? null);
    $allowed = ['action', 'kind', 'csrfToken', $action === 'detail' ? 'idInsc' : 'cursor'];
    if (array_diff(array_keys($_POST), $allowed) !== []) {
        throw new RuntimeException('DISCOUNT_QUEUE_FIELDS_INVALID', 422);
    }
    $id = $action === 'detail' ? DiscountValidationQueueReader::id($_POST['idInsc'] ?? null) : null;
    $cursor = $_POST['cursor'] ?? '';
    if ($action === 'pending' && (!is_string($cursor) || strlen($cursor) > 4096)) {
        throw new RuntimeException('DISCOUNT_QUEUE_CURSOR_INVALID', 422);
    }

    $canWrite = false;
    try {
        IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'WRITE');
        $canWrite = true;
    } catch (RuntimeException $denied) {
        if ((int) $denied->getCode() !== 403) throw $denied;
    }
    $capabilities = ['NOVICE' => $canWrite && NoviceSecretaryRuntimeGate::fromEnvironment(),
        'USOC' => false, 'DOCUMENTARY' => false];
    if ($canWrite) {
        try {
            UC019SecretaryAccess::assertEnabled();
            $capabilities['USOC'] = true;
        } catch (RuntimeException $disabled) {
            if ((int) $disabled->getCode() !== 503) throw $disabled;
        }
        try {
            UC020bSecretaryEvidenceGate::assertEnabled();
            $capabilities['DOCUMENTARY'] = true;
        } catch (RuntimeException $disabled) {
            if ((int) $disabled->getCode() !== 503) throw $disabled;
        }
    }

    $reader = new DiscountValidationQueueReader();
    $web = new ConnexioWeb();
    $web->connectarBD();
    $result = $action === 'detail'
        ? ['kind' => $kind, 'entry' => $reader->detail($web, $kind, $id, $capabilities)]
        : $reader->pending($web, $kind, $cursor, $capabilities);
    echo json_encode([
        'ok' => true, 'result' => $result,
        'can_decide_novice' => $capabilities['NOVICE'],
        'can_decide_usoc' => $capabilities['USOC'],
        'can_decide_documentary' => $capabilities['DOCUMENTARY'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    http_response_code(in_array($status, [401,403,409,422,503], true) ? $status : 503);
    echo '{"ok":false,"code":"DISCOUNT_QUEUE_UNAVAILABLE"}';
} finally {
    if ($web !== null) {
        try { $web->desconectarBD(); } catch (Throwable $ignored) {}
    }
}
