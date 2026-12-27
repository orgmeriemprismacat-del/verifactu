<?php

declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || $rawBody === '') {
    JsonResponse::send(['ok' => false, 'error' => 'Missing request body'], 400);
    return;
}

try {
    // Same signed revocation/lookup boundary used by UC006 in DEV.
    $sifSharedDevOwner='UC006';
    $config = require dirname(__DIR__, 4) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    // Do not return "not blocked" when the revocation ledger is unavailable.
    if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
        || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true)
    ) {
        throw SifException::unavailable('Payment link revocation guard is not available');
    }
    $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    if ($database !== 'sif_dev'
        && preg_match('/^sif_test(?:_[a-z0-9]+)*$/D', $database) !== 1
    ) {
        throw SifException::unavailable('Payment link revocation is restricted to DEV/TEST');
    }

    $internal = (array) ($config['internal_api'] ?? []);
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $rawBody, 'POST',
        (string) ($internal['payment_link_status_signed_path']
            ?? '/api/redsys/payment-link/status.php')
    );
    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role required');
    }

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)
        || !is_int($payload['id_insc'] ?? null)
        || $payload['id_insc'] <= 0
        || !is_int($payload['idpag'] ?? null)
        || $payload['idpag'] <= 0
    ) {
        throw SifException::validation('Invalid original course payment scope');
    }
    $stmt = $db->prepare(
        "SELECT 1 FROM payment_link_source_block
         WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
           AND SOURCE_ID = ? AND IDPAG = ? LIMIT 1"
    );
    $stmt->execute([
        (string) $payload['id_insc'], (int) $payload['idpag'],
    ]);
    JsonResponse::send([
        'ok' => true,
        'blocked' => $stmt->fetchColumn() !== false,
        'id_insc' => (int) $payload['id_insc'],
        'idpag' => (int) $payload['idpag'],
    ]);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
