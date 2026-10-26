<?php

declare(strict_types=1);

// Promoted/adapted from codi-drive eb105544; never writes legacy invoices/TXT.
$root = dirname(__DIR__, 2);
require_once $root . '/PaymentReconciliationContext.php';
require_once $root . '/TpvReconciliationUpload.php';
require_once $root . '/SifReconciliationClient.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('Mètode no admès', 405);
    [$actor, $roles] = PaymentReconciliationContext::actor(PaymentReconciliationContext::TPV_ROUTE, true);
    PaymentReconciliationContext::assertPost($_POST);
    $file = $_FILES['fitxer-tpv'] ?? null;
    if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK
        || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])
        || !is_int($file['size'] ?? null) || $file['size'] < 1 || $file['size'] > TpvStatementParser::MAX_BYTES) {
        throw new InvalidArgumentException('Cal un CSV TPV de fins a 5 MB', 422);
    }
    $bytes = file_get_contents($file['tmp_name'], false, null, 0, TpvStatementParser::MAX_BYTES + 1);
    if (!is_string($bytes) || strlen($bytes) !== $file['size']) {
        throw new InvalidArgumentException('La mida del fitxer TPV no és coherent', 422);
    }
    // Persist the same review identity before reaching the remote SIF.
    // A reload after a transport timeout must not silently create a new run.
    $reviewId = PaymentReconciliationContext::reviewId(
        $actor, is_string($_POST['review_id'] ?? null) ? $_POST['review_id'] : ''
    );
    $store = new TpvStatementEvidenceStore(
        (string) getenv('INTRANET_TPV_EVIDENCE_ROOT'), (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')
    );
    $client = new SifReconciliationClient();
    $result = (new TpvReconciliationUpload(new TpvStatementParser(), $store))->process(
        $bytes, $reviewId,
        static fn (array $payload): array => $client->reconcile($actor, $roles, $payload)
    );
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 405, 409, 422, 502, 503], true) ? $code : 503;
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $status >= 500 ? 'Conciliació no disponible; reintenteu la mateixa revisió' : $error->getMessage(),
        'creates_payments' => false, 'creates_invoices' => false], JSON_UNESCAPED_UNICODE);
}
