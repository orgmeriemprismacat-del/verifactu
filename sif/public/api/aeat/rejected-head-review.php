<?php
declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\{ConnectionFactory, TransactionRunner};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\{AeatRejectedHeadPolicy, AeatRejectedHeadReviewService, InternalApiAuthenticator};

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
try {
    // Use the same private configuration source as the worker/preflight before
    // evaluating the feature gate. Loading values opens no DB or transport.
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    $policy = AeatRejectedHeadPolicy::fromEnvironment();
    // No connection, nonce, fiscal read or write while this proposal is inactive.
    if (!$policy->enabled()) throw SifException::forbidden('Rejected-head review is disabled');
    $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json') {
        JsonResponse::send(['ok' => false, 'error' => 'JSON required'], 415);
        return;
    }
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($raw) || strlen($raw) > 16384) {
        JsonResponse::send(['ok' => false, 'error' => 'Review request too large'], 413);
        return;
    }
    try { $object = json_decode($raw, false, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw SifException::validation('Invalid review JSON'); }
    if (!$object instanceof stdClass) throw SifException::validation('Review object required');
    $request = AeatRejectedHeadReviewService::normalize((array) $object);
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $internal = (array) ($config['internal_api'] ?? []);
    $db = ConnectionFactory::make($config);
    $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''), (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)))->authenticate(
            $_SERVER, $raw, 'POST', '/api/aeat/rejected-head-review.php');
    $aeat = (array) ($config['aeat'] ?? []);
    $context = ['source_environment' => (string) ($config['env'] ?? ''),
        'submission_environment' => ($aeat['mode'] ?? '') === 'production' ? 'production' : 'preproduction',
        'release_id' => ($aeat['mode'] ?? '') === 'production' ? ($aeat['release_id'] ?? null) : null];
    JsonResponse::send((new AeatRejectedHeadReviewService(new TransactionRunner($db), $policy, $context))
        ->handle($actor, $request));
} catch (SifException $error) {
    JsonResponse::fromThrowable($error);
} catch (Throwable) {
    // Never disclose database, transport, secret-file or exception details.
    JsonResponse::send(['ok' => false, 'error' => 'Rejected-head review unavailable; query status before repeating'], 503);
}
