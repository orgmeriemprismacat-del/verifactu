<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

if (getenv('SIF_UC080_EXTERNAL_ENABLED') !== '1') {
    http_response_code(503);
    exit('Fiscal document unavailable');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}
try {
    $expectedOrigin = getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
    if (!is_string($expectedOrigin) || $expectedOrigin === ''
        || !hash_equals($expectedOrigin, (string) ($_SERVER['HTTP_ORIGIN'] ?? ''))
        || (isset($_SERVER['HTTP_SEC_FETCH_SITE'])
            && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin')
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') {
        throw new RuntimeException('Fiscal document forbidden', 403);
    }
    $portalRoot = realpath(dirname(__DIR__, 2));
    $configured = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $privateRoot = is_string($configured) ? realpath($configured) : false;
    $privateHelper = $privateRoot === false ? false : realpath($privateRoot . '/inc/PrismaPayUrls.php');
    if ($portalRoot === false || $privateRoot === false || $privateHelper === false
        || $privateRoot === $portalRoot
        || str_starts_with($privateRoot, $portalRoot . '/')
        || $privateHelper === $portalRoot
        || str_starts_with($privateHelper, $portalRoot . '/')
        || !is_file($privateHelper) || !is_readable($privateHelper)) {
        throw new RuntimeException('Fiscal identity bridge unavailable', 503);
    }
    require_once $privateHelper;
    require_once dirname(__DIR__, 2) . '/inc/CampusPaymentSession.php';
    require_once dirname(__DIR__, 2) . '/inc/CampusFiscalDocumentClient.php';
    // Live Moodle session, never a document ID, username or email from POST.
    $principal = CampusPaymentSession::principal();
    if (($principal['origin'] ?? null) !== $expectedOrigin) {
        throw new RuntimeException('Fiscal identity bridge unavailable', 403);
    }
    if (!function_exists('sesskey')) {
        throw new RuntimeException('Moodle CSRF protection unavailable', 503);
    }
    $csrf = (string) ($_SERVER['HTTP_X_MOODLE_SESSKEY'] ?? '');
    if ($csrf === '' || !hash_equals((string) sesskey(), $csrf)) {
        throw new RuntimeException('Invalid Moodle CSRF', 403);
    }
    $raw = file_get_contents('php://input', false, null, 0, 131073);
    if (!is_string($raw) || strlen($raw) > 131072) {
        throw new RuntimeException('Invalid document request', 413);
    }
    try {
        $params = json_decode($raw, true, 6, JSON_THROW_ON_ERROR);
    } catch (\JsonException $error) {
        throw new RuntimeException('Invalid document request', 422);
    }
    if (!is_array($params) || array_keys($params) !== ['document_id','token']) {
        throw new RuntimeException('Invalid document request', 422);
    }
    $id = $params['document_id'];
    $token = $params['token'];
    if (!is_int($id) || $id < 1 || $id > 2147483647
        || !is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
        throw new RuntimeException('Invalid document request', 422);
    }
    $response = (new CampusFiscalDocumentClient())->download(
        (string) $principal['user_id'], $expectedOrigin, $id, $token
    );
    $status = (int) ($response['status'] ?? 0);
    if ($status !== 200) {
        throw new RuntimeException('Fiscal document denied',
            in_array($status, [403, 404, 409, 422, 503], true) ? $status : 503);
    }
    $headers = is_array($response['headers'] ?? null) ? $response['headers'] : [];
    $bytes = $response['bytes'] ?? null;
    if (!is_string($bytes) || $bytes === '' || strlen($bytes) > 20971520
        || strtolower(trim((string) ($headers['content-type'] ?? ''))) !== 'application/pdf'
        || ($headers['x-sif-document-type'] ?? null) !== 'PDF'
        || ($headers['x-sif-document-id'] ?? null) !== (string) $id
        || !str_starts_with($bytes, '%PDF-')
        || preg_match('/%%EOF[ \t\r\n]*\z/', $bytes) !== 1) {
        throw new RuntimeException('Fiscal document integrity failure', 502);
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: attachment; filename="factura-' . $id . '.pdf"');
    echo $bytes;
} catch (\Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401,403,404,405,409,413,422,502,503], true) ? $code : 503;
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"error":"Document fiscal no disponible"}';
}
