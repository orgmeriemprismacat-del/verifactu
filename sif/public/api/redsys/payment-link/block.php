<?php

declare(strict_types=1);

require dirname(__DIR__, 4) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentLinkSourceBlockService;
use Prisma\Sif\Service\PaymentLinkIntranetAcl;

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

    // The backoffice checked the actual intra_dev.apartats VIEW + EDIT ACL
    // before signing this request. A PAYMENT_CHANNEL role cannot revoke.
    $roles = array_map('strtoupper', (array) ($actor['roles'] ?? []));
    if (!in_array('INTRANET_PAYMENT_LINK_REVOCATION_GRANTED', $roles, true)
        || in_array('PAYMENT_CHANNEL', $roles, true)
    ) {
        throw SifException::forbidden('Signed Intranet payment-link grant required');
    }
    // PAYMENT_CHANNEL is never sufficient authority to cancel an existing
    // link, even when it can create an intent.
    $data = json_decode($rawBody, true);
    if (!is_array($data)
        || !in_array($data['action'] ?? null, [
            'preview_original_course_link', 'block_original_course_link'
        ], true)
    ) {
        throw SifException::validation('Unknown payment link action');
    }

    $sourceType = $data['source_type'] ?? null;
    $sourceId = $data['source_id'] ?? null;
    $idpag = $data['idpag'] ?? null;
    $reason = $data['reason_code'] ?? null;
    // The HMAC assertion proves that a trusted service made this request;
    // it does not by itself prove that this actor currently has the right.
    // Independently re-read the canonical Intranet ACL before any mutation.
    $intranetDb = ConnectionFactory::makeLegacyIntranet($config);
    (new PaymentLinkIntranetAcl())->assertAllowed(
        $intranetDb, (string) $actor['actor_id']
    );
    $intranetDb = null;

    // Actor is derived ONLY from the verified HMAC headers, never JSON.
    $legacyDb = ConnectionFactory::makeLegacy($config);
    $service = new PaymentLinkSourceBlockService();
    $method = $data['action'] === 'preview_original_course_link' ? 'preview' : 'block';
    $result = $service->{$method}(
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
