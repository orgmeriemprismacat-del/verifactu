<?php

declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentLinkSourceBlockService;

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
    $config = require dirname(__DIR__, 4) . '/config/sif.php';
    $sifDb = ConnectionFactory::make($config);
    $internal = (array) ($config['internal_api'] ?? []);
    $actor = (new InternalApiAuthenticator(
        $sifDb,
        new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internal['payment_link_block_signed_path']
            ?? '/api/redsys/payment-link/block.php')
    );

    $policy = (array) ($config['payment_link_revocation'] ?? []);
    $allowed = array_values(array_unique(array_filter(array_map(
        static fn ($role): string => strtoupper(trim((string) $role)),
        (array) ($policy['write_roles'] ?? [])
    ))));
    $roles = array_map('strtoupper', (array) ($actor['roles'] ?? []));
    if ($allowed === [] || array_intersect($allowed, $roles) === []) {
        throw SifException::forbidden('Authorized intranet finance role required');
    }
    // PAYMENT_CHANNEL is never sufficient authority to cancel an existing
    // link, even when it can create an intent.
    $data = json_decode($rawBody, true);
    if (!is_array($data)
        || ($data['action'] ?? null) !== 'block_original_course_link'
    ) {
        throw SifException::validation('Unknown payment link action');
    }

    $sourceType = $data['source_type'] ?? null;
    $sourceId = $data['source_id'] ?? null;
    $idpag = $data['idpag'] ?? null;
    $reason = $data['reason_code'] ?? null;
    // Actor is derived ONLY from the verified HMAC headers, never JSON.
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $result = (new PaymentLinkSourceBlockService())->block(
        $sifDb,
        $legacyDb,
        [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'idpag' => $idpag,
            'reason_code' => $reason,
            'actor_id' => (string) $actor['actor_id'],
        ]
    );

    JsonResponse::send($result);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
