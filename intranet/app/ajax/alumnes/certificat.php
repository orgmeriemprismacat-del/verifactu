<?php
declare(strict_types=1);

/** Authenticated academic-certificate adapter: read-only preview POST, PDF download POST. */
// Legacy includes or PDF-library warnings must never precede the binary PDF.
// Capture only our own output; do not log its contents (it may contain student data).
$bufferLevel = ob_get_level();
ob_start();
$discardOutput = static function () use ($bufferLevel): void {
    $unexpected = false;
    while (ob_get_level() > $bufferLevel) {
        $unexpected = $unexpected || (ob_get_length() ?: 0) > 0;
        ob_end_clean();
    }
    if ($unexpected) error_log('INTRA_DEV_ACADEMIC_CERTIFICATE_UNEXPECTED_OUTPUT');
};
$stage = 'REQUEST';
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$root = dirname(__DIR__, 3);
try {
    require_once $root . '/app/IntranetStudentConsultationAccess.php';
    require_once $root . '/app/IntranetAcademicCertificateService.php';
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
    $stage = 'AUTH';
    [$user] = IntranetStudentConsultationAccess::open($action === 'download');
    if ($action === 'preview') {
        require_once $root . '/app/IntranetMutationCsrf.php';
        IntranetMutationCsrf::assertValid(IntranetStudentConsultationAccess::CSRF_SCOPE, $_SERVER);
    }
    $stage = 'REQUEST';
    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (preg_match('~^application/json(?:\s*;\s*charset=utf-8)?$~iD', $contentType) !== 1) {
        throw new RuntimeException('Cal enviar JSON', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) throw new RuntimeException('Petició massa gran', 413);
    try { $data = json_decode($raw, true, 6, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new RuntimeException('JSON invàlid', 422, $error); }
    // Require the reviewed context for every download, also with projection off.
    $revisionRequired=$action==='download';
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

    $stage = 'ACADEMIC';
    require_once $root . '/app/Intranet.php';
    require_once $root . '/app/Date.php';
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl(IntranetStudentConsultationAccess::ROUTE);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    if ($action === 'preview') {
        $html = IntranetAcademicCertificateService::preview($intranet, $id, $type, $dni);
        $discardOutput();
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        return;
    }

    // Render fully before changing the academic record. No path is ever
    // returned to the browser and no legacy GET unlink/temporary file exists.
    $expected = IntranetAcademicCertificateService::assertEligible($id, $type, $dni);
    // pdf() verifies the reviewed context against the actual original print template.
    $stage = 'PDF';
    $bytes = IntranetAcademicCertificateService::pdf($intranet, $id, $type, $dni, $expected,
        $data['projection_revision'], $data['projection_context']);
    // Never record a download after headers have already been sent outside our buffer.
    if (headers_sent()) throw new RuntimeException('Resposta PDF no disponible', 503);
    $stage = 'JOURNAL';
    IntranetAcademicCertificateService::recordDownload($id, $type, $dni, $expected);
    $stage = 'RESPONSE';
    $discardOutput();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' .
        IntranetAcademicCertificateService::filename($id, $type) . '"');
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    echo $bytes;
} catch (Throwable $error) {
    $discardOutput();
    $status = (int) $error->getCode();
    if (!in_array($status, [401, 403, 404, 405, 409, 413, 415, 422, 503], true)) {
        $status = 503;
    }
    // Constant diagnostics only: never return arbitrary SQL errors, paths,
    // database identifiers, configuration values or exception text on 5xx.
    $code = 'CERTIFICATE_' . $stage;
    $message = match ($stage) {
        'AUTH' => 'No es pot validar la sessió o el permís del certificat.',
        'ACADEMIC' => 'No es poden consultar les dades acadèmiques del certificat.',
        'PDF' => 'No es pot generar el PDF del certificat.',
        'JOURNAL' => 'No es pot registrar la generació del certificat a WEB (OBS CERT).',
        'RESPONSE' => 'No es pot lliurar el document PDF al navegador.',
        default => 'No es pot preparar el certificat acadèmic ara mateix.',
    };
    if ($status >= 500) {
        [$code, $message] = match ($error->getMessage()) {
            'Dompdf privat no disponible a INTRA DEV' =>
                ['CERTIFICATE_PDF_DEPENDENCY', 'El motor PDF (Dompdf) no està disponible al servidor DEV.'],
            'Directori privat de certificats no disponible',
            'No es pot preparar la memòria temporal privada',
            'Directori temporal no segur',
            'Directori temporal privat no disponible' =>
                ['CERTIFICATE_PDF_CACHE', 'La memòria temporal privada del motor PDF no està disponible al servidor DEV.'],
            'Fons del certificat no disponible', 'Fons del certificat invàlid' =>
                ['CERTIFICATE_PDF_BACKGROUND', 'El fons original del certificat no està disponible al servidor DEV.'],
            'CERTIFICATE_WEB_WRITER_CONFIG' =>
                ['CERTIFICATE_WEB_WRITER_CONFIG', 'La configuració del compte de certificats de WEB no està acreditada. Cal revisar-la al servidor abans de repetir la descàrrega.'],
            'CERTIFICATE_WEB_WRITER_CONNECT' =>
                ['CERTIFICATE_WEB_WRITER_CONNECT', 'No s’ha pogut obrir la connexió del compte de certificats de WEB. Cal revisar-la al servidor abans de repetir la descàrrega.'],
            'CERTIFICATE_WEB_WRITER_VERIFY' =>
                ['CERTIFICATE_WEB_WRITER_VERIFY', 'No s’han pogut acreditar els permisos o la sessió del compte de certificats de WEB. Cal revisar-los al servidor abans de repetir la descàrrega.'],
            'Dedicated WEB writer unavailable or privileges not verified' =>
                ['CERTIFICATE_WEB_WRITER', 'El compte dedicat de certificats de WEB no està disponible o els seus permisos no estan acreditats.'],
            default => [$code, $message],
        };
    } else {
        $message = $error instanceof RuntimeException ? $error->getMessage() : $message;
    }
    error_log('INTRA_DEV_ACADEMIC_CERTIFICATE_FAIL code=' . $code
        . ' class=' . get_class($error) . ' status=' . $status);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'code' => $code,
        'message' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
