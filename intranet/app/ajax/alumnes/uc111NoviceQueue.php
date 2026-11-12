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
        || (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 2048) {
        throw new RuntimeException('UC111_QUEUE_REQUEST_INVALID', 403);
    }
    $root = dirname(__DIR__, 3);
    require $root . '/app/inc/comprovarSessio.php';
    require_once $root . '/app/IntranetDiscountSectionAccess.php';
    require_once $root . '/app/NoviceSecretaryQueueReader.php';
    require_once $root . '/app/NoviceSecretaryRuntimeGate.php';
    require_once $root . '/app/ConnexioWeb.php';
    IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'READ');
    $expected = $_SESSION['csrf_validar_docent_novell'] ?? null;
    $received = $_POST['csrfToken'] ?? null;
    if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
        || !is_string($received) || !hash_equals($expected, $received)) {
        throw new RuntimeException('UC111_QUEUE_CSRF_INVALID', 403);
    }
    $action = $_POST['action'] ?? 'pending';
    if (!in_array($action, ['pending', 'detail'], true)) {
        throw new RuntimeException('UC111_QUEUE_ACTION_INVALID', 422);
    }
    $id = $action === 'detail'
        ? NoviceSecretaryQueueReader::id($_POST['idInsc'] ?? null)
        : NoviceSecretaryQueueReader::id($_POST['after'] ?? '0', true);
    $canDecide = false;
    if (NoviceSecretaryRuntimeGate::fromEnvironment()) {
        try {
            IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'WRITE');
            $canDecide = true;
        } catch (RuntimeException $denied) {
            if ((int) $denied->getCode() !== 403) throw $denied;
        }
    }
    $web = new ConnexioWeb();
    $web->connectarBD();
    $reader = new NoviceSecretaryQueueReader();
    $result = $action === 'detail'
        ? ['entry' => $reader->detail($web, $id)] : $reader->pending($web, $id);
    echo json_encode(['ok' => true, 'result' => $result, 'can_decide' => $canDecide],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    http_response_code(in_array($status, [401,403,409,422,503], true) ? $status : 503);
    echo '{"ok":false,"code":"UC111_QUEUE_UNAVAILABLE"}';
} finally {
    if ($web !== null) {
        try { $web->desconectarBD(); } catch (Throwable $ignored) {}
    }
}
