<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\RefundRegistrationConfiguration;
use Prisma\Sif\Service\RefundRegistrationEvidenceIntake;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$raw = file_get_contents('php://input', false, null, 0, 2049);
if (!is_string($raw) || strlen($raw) > 2048) {
    JsonResponse::send(['ok' => false, 'error' => 'Invalid refund intake body'], 413);
    return;
}

try {
    $base = require dirname(__DIR__, 3) . '/config/sif.php';
    $config = RefundRegistrationConfiguration::fromEnvironment($base);
    $db = ConnectionFactory::make($base);
    $internal = $base['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''), (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)))
        ->authenticate($_SERVER, $raw, 'POST', '/api/payments/refund-evidence-import.php');
    $intake = new RefundRegistrationEvidenceIntake($config);
    // Record the actual granted role, not the first unrelated role in the header.
    // Rejected operators still enter the audited intake and are denied there.
    try { $actor['effective_role'] = $intake->authorizeHttp($actor); }
    catch (SifException) {}
    $audit = (new PaymentAuditContextFactory())->build($config, $actor, [], 'RECONCILE', 'INTRANET', 'UC028_EVIDENCE_INTAKE');
    $gateway = new PaymentActionGateway($db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator()));
    // The intake owns its gateway transaction and the receipt lock through COMMIT.
    // The exact authorized actor and roles are already part of the signed request.
    $result = $intake->run($db, $gateway, $audit, static function () use ($intake, $actor, $raw): array {
        $intake->authorizeHttp($actor);
        try { $input = json_decode($raw, true, 8, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw SifException::validation('Invalid refund intake JSON'); }
        if (!is_array($input)) throw SifException::validation('Invalid refund intake command');
        return $intake->readStaged($input);
    });
    JsonResponse::send($result, 200);
} catch (SifException $error) {
    $status = in_array($error->getCode(), [400, 401, 403, 404, 409, 422, 503], true) ? $error->getCode() : 503;
    JsonResponse::send(['ok' => false, 'error' => $error->getMessage(), 'creates_payment' => false], $status);
} catch (\Throwable) {
    JsonResponse::send(['ok' => false, 'error' => 'Refund evidence intake not confirmed; retry the same immutable document',
        'creates_payment' => false], 503);
}
