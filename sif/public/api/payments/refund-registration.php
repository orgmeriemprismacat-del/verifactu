<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\RefundRegistrationConfiguration;
use Prisma\Sif\Service\RefundRegistrationWorkflow;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$raw = file_get_contents('php://input', false, null, 0, 131073);
if (!is_string($raw) || strlen($raw) > 131072) {
    JsonResponse::send(['ok' => false, 'error' => 'Refund command body is unavailable or too large'], 413);
    return;
}

try {
    $base = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($base);
    $internal = $base['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''), (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/payments/refund-registration.php');
    try { $input = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
    catch (\Throwable) { $input = null; }
    // Authentication precedes input validation. Invalid JSON still passes
    // through the workflow gateway, producing an attributable rejected attempt.
    if (!is_array($input) || array_is_list($input)) $input = ['action' => 'INVALID_JSON'];
    $config = RefundRegistrationConfiguration::fromEnvironment($base);
    $result = (new RefundRegistrationWorkflow($db, $config))->run($actor, $input, 'INTRANET');
    // The gateway has already persisted its terminal. Internal audit metadata
    // is not part of the operator's HTTP contract.
    unset($result['payment_audit_changeset'], $result['payment_audit_before_hash'], $result['payment_audit_after_hash']);
    JsonResponse::send($result, 200);
} catch (SifException $error) {
    $status = in_array($error->getCode(), [400, 401, 403, 404, 409, 422, 503], true) ? $error->getCode() : 503;
    JsonResponse::send(['ok' => false, 'error' => $error->getMessage(), 'recovery' => 'CONSULT_ORIGINAL_CASE'], $status);
} catch (\Throwable) {
    // No PDO diagnostics, path, envelope, beneficiary or provider material.
    JsonResponse::send(['ok' => false, 'error' => 'Refund registration could not be confirmed; consult the original case',
        'recovery' => 'CONSULT_ORIGINAL_CASE'], 503);
}
