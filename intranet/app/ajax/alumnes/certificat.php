<?php
declare(strict_types=1);

/** Authenticated academic-certificate adapter: preview GET, PDF download POST. */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$root = dirname(__DIR__, 3);
require_once $root . '/app/IntranetStudentConsultationAccess.php';
require_once $root . '/app/IntranetAcademicCertificateService.php';

try {
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
    $action = $_GET['action'] ?? null;
    if ($method !== 'GET' && $method !== 'POST') {
        header('Allow: GET, POST');
        throw new RuntimeException('Mètode no permès', 405);
    }
    if (!is_string($action) || ($method === 'GET' && $action !== 'preview')
        || ($method === 'POST' && $action !== 'download')) {
        throw new RuntimeException('Operació de certificat no admesa', 405);
    }
    // Session, same-origin, current DB role and POST CSRF are checked on every request.
    [$user] = IntranetStudentConsultationAccess::open($method === 'POST');
    if ($method === 'GET') {
        $id = IntranetAcademicCertificateService::id($_GET['id_insc'] ?? null);
        $type = IntranetAcademicCertificateService::type($_GET['tipus'] ?? null);
        if ($type === 'INSCRIT') {
            IntranetStudentConsultationAccess::requireEditPermission($user);
        }
    } else {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (preg_match('~^application/json(?:\s*;\s*charset=utf-8)?$~iD', $contentType) !== 1) {
            throw new RuntimeException('Cal enviar JSON', 415);
        }
        $raw = file_get_contents('php://input', false, null, 0, 4097);
        if (!is_string($raw) || strlen($raw) > 4096) throw new RuntimeException('Petició massa gran', 413);
        try { $data = json_decode($raw, true, 6, JSON_THROW_ON_ERROR); }
        catch (JsonException $error) { throw new RuntimeException('JSON invàlid', 422, $error); }
        // JSON object key order is not meaningful; require the two exact keys
        // without accepting missing or additional fields.
        if (!is_array($data) || array_is_list($data) || count($data) !== 2
            || !array_key_exists('id_insc', $data) || !array_key_exists('tipus', $data)) {
            throw new RuntimeException('Camps de certificat invàlids', 422);
        }
        $id = IntranetAcademicCertificateService::id($data['id_insc']);
        $type = IntranetAcademicCertificateService::type($data['tipus']);
    }

    require_once $root . '/app/Intranet.php';
    require_once $root . '/app/Date.php';
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl(IntranetStudentConsultationAccess::ROUTE);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    if ($method === 'GET') {
        $html = IntranetAcademicCertificateService::preview($intranet, $id, $type);
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        return;
    }

    // Render fully before changing the academic record. No path is ever
    // returned to the browser and no legacy GET unlink/temporary file exists.
    $bytes = IntranetAcademicCertificateService::pdf($intranet, $id, $type);
    IntranetAcademicCertificateService::recordDownload($id, $type);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' .
        IntranetAcademicCertificateService::filename($id, $type) . '"');
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    echo $bytes;
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    if (!in_array($status, [401, 403, 404, 405, 409, 413, 415, 422, 503], true)) {
        $status = 503;
    }
    error_log('INTRA_DEV_ACADEMIC_CERTIFICATE_FAIL class=' . get_class($error)
        . ' status=' . $status);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'message' => $status >= 500
            ? 'No es pot preparar el certificat acadèmic ara mateix'
            : $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
