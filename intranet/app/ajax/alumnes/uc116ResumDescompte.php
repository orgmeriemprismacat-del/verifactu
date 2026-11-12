<?php
declare(strict_types=1);

// UC116 read-only enrollment discount metadata. This endpoint never exposes
// uploaded bytes, grants, participant identity or evidence decision controls.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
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
        throw new RuntimeException('UC116_DISCOUNT_READ_SAME_ORIGIN_REQUIRED', 403);
    }
    require dirname(__DIR__, 3) . '/app/inc/comprovarSessio.php';
    require_once dirname(__DIR__, 3) . '/app/UC116DiscountSummaryAccess.php';
    require_once dirname(__DIR__, 3) . '/app/UC116DiscountSummary.php';
    require_once dirname(__DIR__, 3) . '/app/UC116DiscountSummaryReader.php';
    $action = $_POST['action'] ?? null;
    if (!in_array($action, ['detail', 'history', 'search_document'], true)) {
        throw new RuntimeException('UC116_DISCOUNT_READ_ACTION_INVALID', 422);
    }
    $sessionRechecked = (bool) ($configOk ?? false);
    if ($action === 'history') {
        // History has its own apartats READ row; validation rights do not grant it.
        UC116DiscountSummaryAccess::actor($sessionRechecked, '/dades/historic/validacio-descomptes/');
    } elseif ($action === 'search_document') {
        // Only Consulta alumne may search by an identity document.
        UC116DiscountSummaryAccess::actor($sessionRechecked, '/alumnes/mostrar-alumne/');
    } else {
        // Individual metadata detail is offered on both section screens.
        try {
            UC116DiscountSummaryAccess::actor($sessionRechecked, '/alumnes/mostrar-alumne/');
        } catch (RuntimeException $error) {
            if ((int) $error->getCode() !== 403) throw $error;
            UC116DiscountSummaryAccess::actor($sessionRechecked, '/dades/historic/validacio-descomptes/');
        }
    }
    UC116DiscountSummaryAccess::assertCsrf($_POST['csrf'] ?? null);

    // Same read account used by the credential-rechecking Intranet bootstrap.
    // The new endpoint neither mutates WEB nor attempts a SIF write.
    $web = new ConnexioWeb();
    $web->connectarBD();
    $reader = new UC116DiscountSummaryReader();
    if ($action === 'detail') {
        $id = UC116DiscountSummaryAccess::id($_POST['id_insc'] ?? null);
        $result = ['entry' => $reader->detail($web, $id)];
    } elseif ($action === 'search_document') {
        // The ability to read documentary metadata is not enough to enumerate
        // students. Also require the existing Consulta alumne page permission.
        require_once dirname(__DIR__, 3) . '/app/LegacyInvoiceReadAuthorization.php';
        $rawUser = $_SESSION['usuari'] ?? null;
        if (!is_string($rawUser) || strlen($rawUser) > 65536) {
            throw new RuntimeException('UC1120_SEARCH_SESSION_REQUIRED', 401);
        }
        $user = @unserialize($rawUser, [
            'allowed_classes' => [Usuari::class, Text::class],
            'max_depth' => 64,
        ]);
        LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/mostrar-alumne/');
        $document = UC116DiscountSummaryReader::documentQuery($_POST['document'] ?? null);
        $result = $reader->searchDocument($web, $document);
    } else {
        $cursor = $_POST['before'] ?? '2147483647';
        $result = $reader->historicPage($web, UC116DiscountSummaryAccess::id($cursor));
    }
    echo json_encode(['ok'=>true,'result'=>$result], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    http_response_code(in_array($status,[401,403,409,422,503],true) ? $status : 503);
    echo '{"ok":false,"code":"UC116_DISCOUNT_READ_UNAVAILABLE"}';
} finally {
    if ($web !== null) {
        try { $web->desconectarBD(); } catch (Throwable $ignored) {}
    }
}

