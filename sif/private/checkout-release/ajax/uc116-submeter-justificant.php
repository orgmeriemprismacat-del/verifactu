<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
require_once PrismaWebLayout::path('inc/Uc107ConfirmationTokenV2.php');
require_once PrismaWebLayout::path('inc/Uc116SifDocumentClient.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo '{"ok":false,"code":"METHOD_NOT_ALLOWED"}';
    return;
}

$db = null;
try {
    PublicWebMutationAuthorization::assertSameOriginAjax();
    if (($_SERVER['CONTENT_LENGTH'] ?? '0') !== '' && (int) $_SERVER['CONTENT_LENGTH'] > 2400000) {
        throw new RuntimeException('UC116_UPLOAD_TOO_LARGE', 413);
    }
    $token = $_POST['receipt_token'] ?? null;
    $requestToken = $_POST['request_token'] ?? null;
    if (!is_string($token) || !preg_match('/^uc107v2\.[A-Za-z0-9_-]{39,240}$/D', $token)
        || !is_string($requestToken) || !preg_match('/^[a-f0-9]{64}$/D', $requestToken)) {
        throw new RuntimeException('UC116_ENROLLMENT_CAPABILITY_REQUIRED', 403);
    }
    if (!isset($_FILES['file']) || !is_array($_FILES['file']) || count($_FILES) !== 1
        || (int) ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('UC116_DOCUMENT_REQUIRED', 422);
    }
    $upload = $_FILES['file'];
    $tmp = $upload['tmp_name'] ?? null;
    $size = $upload['size'] ?? null;
    if (!is_string($tmp) || !is_uploaded_file($tmp) || !is_int($size)
        || $size < 1 || $size > 2097152 || !is_readable($tmp)) {
        throw new RuntimeException('UC116_INVALID_DOCUMENT_BYTES', 422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!in_array($mime, ['application/pdf', 'image/png', 'image/jpeg'], true)) {
        throw new RuntimeException('UC116_DOCUMENT_FORMAT_UNSUPPORTED', 422);
    }
    $bytes = file_get_contents($tmp);
    if (!is_string($bytes) || strlen($bytes) !== $size) {
        throw new RuntimeException('UC116_DOCUMENT_CHANGED', 409);
    }

    $db = new ConnexioBBDDSTMT('READ_ONLY');
    $db->connectarBD();
    $q = $db->connexio->prepare('SELECT VALOR FROM params WHERE TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2');
    if ($q === false) throw new RuntimeException('UC116_CONFIRMATION_CONFIGURATION_UNAVAILABLE', 503);
    try {
        $keyName = 'keyEncriptar';
        $q->bind_param('s', $keyName);
        $q->execute();
        $q->store_result();
        if ($q->num_rows !== 1) throw new RuntimeException('UC116_CONFIRMATION_KEY_NOT_UNIQUE', 503);
        $q->bind_result($masterKey);
        $q->fetch();
    } finally { $q->close(); }
    $idInsc = Uc107ConfirmationTokenV2::decode($token, (string) $masterKey, 'COURSE');
    $requestHash = hash('sha256', $requestToken);
    $q = $db->connexio->prepare('SELECT IDPAG,RETURN_TOKEN, TIMESTAMPDIFF(SECOND,UPDATED_AT,CURRENT_TIMESTAMP) AS AGE_SECONDS '
        . 'FROM uc107_enrollment_receipt '
        . "WHERE REQUEST_HASH=? AND ID_INSC=? AND CHANNEL='CURS' AND STATUS='COMMITTED' LIMIT 2");
    if ($q === false) throw new RuntimeException('UC116_ENROLLMENT_RECEIPT_UNAVAILABLE', 503);
    try {
        $q->bind_param('si', $requestHash, $idInsc);
        $q->execute(); $q->store_result();
        if ($q->num_rows !== 1) throw new RuntimeException('UC116_RECEIPT_NOT_UNIQUE', 403);
        $q->bind_result($idpag, $issuedToken, $secondsSince);
        $q->fetch();
    } finally { $q->close(); }
    if (!is_string($issuedToken) || !hash_equals($issuedToken, $token)
        || !is_numeric($idpag) || (int) $idpag < 1
        || !is_numeric($secondsSince) || (int) $secondsSince < -60 || (int) $secondsSince > 86400) {
        throw new RuntimeException('UC116_RECEIPT_EXPIRED_OR_UNMATCHED', 403);
    }
    $q = $db->connexio->prepare('SELECT TIPUS_DESC,VALID_DESC,PAGAMENT,GENERAT,FACTURA_RELACIONADA '
        . 'FROM inscripcions WHERE ID=? AND IDPAG=? LIMIT 2');
    if ($q === false) throw new RuntimeException('UC116_ENROLLMENT_QUERY_UNAVAILABLE', 503);
    try {
        $q->bind_param('ii', $idInsc, $idpag);
        $q->execute(); $q->store_result();
        if ($q->num_rows !== 1) throw new RuntimeException('UC116_ENROLLMENT_NOT_UNIQUE', 409);
        $q->bind_result($type, $status, $paid, $generated, $invoice);
        $q->fetch();
    } finally { $q->close(); }
    if (!in_array((string) $type, ['5','6','7','8'], true) || (string) $status !== '0'
        || (float) $paid !== 0.0 || (int) $generated !== 0
        || trim((string) ($invoice ?? '')) !== '') {
        throw new RuntimeException('UC116_DOCUMENTARY_CASE_NOT_PENDING', 409);
    }
    // Business key is stable across uncertain HTTP retries; no PII or file names.
    $bridge = Uc116SifDocumentClient::fromEnvironment();
    $case = $bridge->call('enrollment', [
        'action' => 'create_pending', 'id_insc' => $idInsc, 'idpag' => (int) $idpag,
    ]);
    $uuid = $case['uuid_validation'] ?? null;
    if (!is_string($uuid) || !preg_match('/^[a-f0-9-]{36}$/D', $uuid)) {
        throw new RuntimeException('UC116_CASE_RESPONSE_INVALID', 503);
    }
    $result = $bridge->call('evidence', [
        'action' => 'submit', 'uuid_validation' => $uuid,
        'content_base64' => base64_encode($bytes),
        'request_id' => 'UC116UPLOAD:' . hash('sha256', $requestToken),
    ]);
    if (($result['storage_status'] ?? null) !== 'READY'
        || ($result['uuid_validation'] ?? null) !== $uuid) {
        throw new RuntimeException('UC116_PRIVATE_STORAGE_NOT_CONFIRMED', 503);
    }
    echo '{"ok":true,"status":"PENDING_REVIEW","document_stored":true}';
} catch (Throwable $error) {
    $status = (int) $error->getCode();
    http_response_code(in_array($status,[403,405,409,413,422],true) ? $status : 503);
    // Never expose document bytes, identity, filesystem, SQL, signatures or UUIDs.
    echo '{"ok":false,"code":"UC116_EVIDENCE_NOT_CONFIRMED"}';
} finally {
    if ($db instanceof ConnexioBBDDSTMT) {
        try { $db->desconectarBD(); } catch (Throwable $ignored) {}
    }
}
