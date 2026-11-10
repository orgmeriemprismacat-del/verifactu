<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\WithdrawalDebtAuthorizationService;
use Prisma\Sif\Service\PaymentLinkIntranetAcl;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$body = file_get_contents('php://input');
if (!is_string($body) || $body === '' || strlen($body) > 4096) {
    JsonResponse::send(['ok' => false, 'error' => 'Invalid request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = (array) ($config['internal_api'] ?? []);
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $body, 'POST',
        (string) ($internal['withdrawal_debt_signed_path']
            ?? '/api/withdrawn-course-debt/manage.php')
    );

    // The existing INTRA DEV apartats table is the source of all human
    // permissions. HMAC authenticates the internal caller; SIF also checks
    // current actor roles and exact VIEW+EDIT policy directly in intra_dev.
    $roles = array_map('strtoupper', (array) ($actor['roles'] ?? []));
    if (!in_array('INTRANET_PAYMENT_LINK_REVOCATION_GRANTED', $roles, true)
        || in_array('PAYMENT_CHANNEL', $roles, true)
    ) {
        throw SifException::forbidden('Signed Intranet link administration grant required');
    }
    $intranetDb = ConnectionFactory::makeLegacyIntranet($config);
    (new PaymentLinkIntranetAcl())->assertAllowed($intranetDb, (string) $actor['actor_id']);
    $intranetDb = null;

    $data = json_decode($body, true);
    if (!is_array($data) || !is_int($data['id_insc'] ?? null)
        || $data['id_insc'] <= 0
    ) {
        throw SifException::validation('Original withdrawn-course enrollment ID required');
    }
    $action = (string) ($data['action'] ?? '');
    if (!in_array($action, ['preview', 'prepare', 'publish_link', 'cancel_link'], true)) {
        throw SifException::validation('Unknown withdrawn-course authorization action');
    }
    $web = ConnectionFactory::makeLegacy($config);
    $service = new WithdrawalDebtAuthorizationService();
    if ($action === 'cancel_link') {
        $uuidAuth = $data['uuid_auth'] ?? null;
        if (!is_string($uuidAuth) || preg_match('/^[0-9a-f-]{36}$/D', $uuidAuth) !== 1
            || ($data['confirmed'] ?? null) !== true
        ) {
            throw SifException::validation('Explicit confirmed link cancellation is required');
        }
        $response = (new \Prisma\Sif\Service\WithdrawnDebtPaymentLinkService())
            ->cancel($db, $uuidAuth, $data['id_insc'], (string) $actor['actor_id']);
    } elseif ($action === 'publish_link') {
        $uuidAuth = $data['uuid_auth'] ?? null;
        if (!is_string($uuidAuth) || !preg_match('/^[0-9a-f-]{36}$/D', $uuidAuth)
            || ($data['confirmed'] ?? null) !== true
        ) {
            throw SifException::validation('Explicit confirmed withdrawal link publication required');
        }
        $response = (new \Prisma\Sif\Service\WithdrawnDebtPaymentLinkService())
            ->publish($db, $web, $uuidAuth, $data['id_insc']);
    } else {
        $response = $action === 'preview'
            ? $service->inspect($db, $web, $data['id_insc'])
            : $service->prepare(
                $db, $web, $data['id_insc'],
                (string) $actor['actor_id'],
                (string) ($data['expected_fingerprint'] ?? '')
            );
    }
    JsonResponse::send(['ok' => true, 'result' => $response]);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
