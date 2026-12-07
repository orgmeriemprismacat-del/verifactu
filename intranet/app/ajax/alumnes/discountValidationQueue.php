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
$stage = 'REQUEST';
try {
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
        || (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) {
        throw new RuntimeException('DISCOUNT_QUEUE_REQUEST_INVALID', 403);
    }
    // The shared session bootstrap assigns its own $root in this include scope.
    // File-relative paths keep subsequent dependencies independent of that state.
    $stage = 'SESSION';
    require dirname(__DIR__, 2) . '/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 2) . '/IntranetDiscountSectionAccess.php';
    require_once dirname(__DIR__, 2) . '/DiscountValidationQueueReader.php';
    require_once dirname(__DIR__, 2) . '/DiscountValidationAvailability.php';
    require_once dirname(__DIR__, 2) . '/ConnexioWeb.php';

    $stage = 'AUTHORIZATION';
    IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'READ');
    $stage = 'CSRF';
    DiscountValidationQueueReader::assertCsrf($_POST['csrfToken'] ?? null);
    $stage = 'INPUT';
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

    $stage = 'CAPABILITIES';
    $canWrite = false;
    try {
        IntranetDiscountSectionAccess::actor((bool) ($configOk ?? false), 'WRITE');
        $canWrite = true;
    } catch (RuntimeException $denied) {
        if ((int) $denied->getCode() !== 403) throw $denied;
    }
    $availability = DiscountValidationAvailability::fromEnvironment($canWrite);
    $capabilities = DiscountValidationAvailability::queueCapabilities($availability);

    $stage = 'QUEUE_READER';
    $reader = new DiscountValidationQueueReader();
    $stage = 'WEB_CONNECT';
    $web = new ConnexioWeb();
    $web->connectarBD();
    $stage = 'WEB_QUERY';
    $result = $action === 'detail'
        ? ['kind' => $kind, 'entry' => $reader->detail($web, $kind, $id, $capabilities)]
        : $reader->pending($web, $kind, $cursor, $capabilities);
    // Refresh every local capability with the data, including live WRITE
    // revocation and documentary lookup/projection. HTML is not authoritative.
    $stage = 'RESPONSE';
    echo json_encode(['ok' => true, 'result' => $result] + $availability,
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    // A failed recovery read must never discard a browser retry memo or
    // reveal SQL, personal data or runtime secrets in the AJAX response.
    $rawStatus = (int) $error->getCode();
    $status = in_array($rawStatus, [401,403,409,422,503], true) ? $rawStatus : 503;
    $reason = $error instanceof RuntimeException
        && preg_match('/^DISCOUNT_QUEUE_[A-Z_]+$/D', $error->getMessage()) === 1
            ? $error->getMessage() : 'UNCLASSIFIED';
    $publicCode = match ($status) {
        401 => 'DISCOUNT_QUEUE_SESSION_REQUIRED',
        403 => 'DISCOUNT_QUEUE_ACCESS_DENIED',
        409 => 'DISCOUNT_QUEUE_ENTRY_UNAVAILABLE',
        422 => 'DISCOUNT_QUEUE_INVALID_REQUEST',
        default => 'DISCOUNT_QUEUE_UNAVAILABLE',
    };
    $reference = bin2hex(random_bytes(8));
    $action = in_array($_POST['action'] ?? null, ['pending', 'detail'], true) ? $_POST['action'] : 'invalid';
    $kind = in_array($_POST['kind'] ?? null, ['discounts', 'novices'], true) ? $_POST['kind'] : 'invalid';
    // The WEB connection layer wraps mysqli errors; inspect the bounded cause
    // chain without logging exception messages, SQL text or credential values.
    $sqlError = null;
    for ($cause = $error, $depth = 0; $cause !== null && $depth < 8;
         $cause = $cause->getPrevious(), ++$depth) {
        if ($cause instanceof mysqli_sql_exception) {
            $sqlError = $cause;
            break;
        }
    }
    $dbCode = $sqlError !== null ? (string) $sqlError->getCode() : '-';
    $dbState = $sqlError !== null ? $sqlError->getSqlState() : '-';
    error_log('INTRA_DISCOUNT_QUEUE_FAILURE ref=' . $reference
        . ' action=' . $action . ' kind=' . $kind . ' status=' . $status
        . ' stage=' . $stage . ' reason=' . $reason . ' class=' . get_class($error)
        . ' db_errno=' . $dbCode . ' db_sqlstate=' . $dbState);
    http_response_code($status);
    echo json_encode(['ok' => false, 'code' => $publicCode, 'ref' => $reference],
        JSON_THROW_ON_ERROR);
} finally {
    if ($web !== null) {
        try { $web->desconectarBD(); } catch (Throwable $ignored) {}
    }
}
