<?php
declare(strict_types=1);

/** Authenticated academic-certificate adapter: read-only preview POST, PDF download POST. */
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
    if ($method !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Mètode no permès', 405);
    }
    if (!is_string($action) || !in_array($action, ['preview', 'download'], true)) {
        throw new RuntimeException('Operació de certificat no admesa', 405);
    }
    // Both actions require a session and CSRF. Only a download mutates the
    // academic journal, so normal previews must work for READ-only roles.
    [$user] = IntranetStudentConsultationAccess::open($action === 'download');
    if ($action === 'preview') {
        require_once $root . '/app/IntranetMutationCsrf.php';
        IntranetMutationCsrf::assertValid(IntranetStudentConsultationAccess::CSRF_SCOPE, $_SERVER);
    }
    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (preg_match('~^application/json(?:\s*;\s*charset=utf-8)?$~iD', $contentType) !== 1) {
        throw new RuntimeException('Cal enviar JSON', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) throw new RuntimeException('Petició massa gran', 413);
    try { $data = json_decode($raw, true, 6, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new RuntimeException('JSON invàlid', 422, $error); }
    // JSON object key order is not meaningful; require the three exact keys
    // without accepting missing or additional fields.
    $revisionRequired=$action==='download' && IntranetAcademicIdentityProjection::readable();
    if (!is_array($data) || array_is_list($data) || count($data) !== ($revisionRequired?5:3)
        || ($revisionRequired && (!isset($data['projection_revision']) || !is_int($data['projection_revision']) || $data['projection_revision']<0
            || !is_string($data['projection_context']??null) || preg_match('/^[a-f0-9]{64}$/D',$data['projection_context'])!==1))
        || !array_key_exists('id_insc', $data) || !array_key_exists('tipus', $data) || !array_key_exists('dni', $data)) {
        throw new RuntimeException('Camps de certificat invàlids', 422);
    }
    $dni = $data['dni'];
    if (!is_string($dni) || preg_match('~^[a-zA-Z0-9./ -]{1,32}$~D', $dni) !== 1 || trim($dni)==='') {
        throw new RuntimeException('Document identificatiu invàlid',422);
    }
    $id = IntranetAcademicCertificateService::id($data['id_insc']);
    $type = IntranetAcademicCertificateService::type($data['tipus']);
    if ($action === 'preview' && $type === 'INSCRIT') {
        IntranetStudentConsultationAccess::requireEditPermission($user);
    }

    require_once $root . '/app/Intranet.php';
    require_once $root . '/app/Date.php';
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl(IntranetStudentConsultationAccess::ROUTE);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    if ($action === 'preview') {
        $html = IntranetAcademicCertificateService::preview($intranet, $id, $type, $dni);
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        return;
    }

    // Render fully before changing the academic record. No path is ever
    // returned to the browser and no legacy GET unlink/temporary file exists.
    $expected = IntranetAcademicCertificateService::assertEligible($id, $type, $dni);
    if ($revisionRequired && (($expected['projection_revision']??null)!==$data['projection_revision']
        || !hash_equals(IntranetAcademicCertificateService::previewContext($id,$type,$expected),$data['projection_context'])))
        throw new RuntimeException('La identitat acadèmica ha canviat. Torna a previsualitzar el certificat.',409);
    $bytes = IntranetAcademicCertificateService::pdf($intranet, $id, $type, $dni, $expected);
    IntranetAcademicCertificateService::recordDownload($id, $type, $dni, $expected);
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
