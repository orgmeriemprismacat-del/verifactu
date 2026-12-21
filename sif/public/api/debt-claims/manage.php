<?php
declare(strict_types=1);

// Consolidation boundary; cutover and dependencies remain pending.
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, no-store, max-age=0");
http_response_code(503);
echo json_encode(["ok"=>false,"status"=>"UNAVAILABLE","message"=>"Servei temporalment no disponible."]);
return;



require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\DebtClaimLifecycleService;
use Prisma\Sif\Service\DebtClaimDefaulterSource;
use Prisma\Sif\Service\DebtClaimNotificationService;
use Prisma\Sif\Service\DebtClaimPolicy;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) (
            $internalApi['debt_claim_signed_path']
            ?? '/api/debt-claims/manage.php'
        )
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $claimConfig = $config['debt_claims'] ?? [];
    if (($claimConfig['enabled'] ?? false) !== true) {
        throw SifException::conflict(
            'Debt claim lifecycle is disabled'
        );
    }

    $cases = new DebtClaimCaseRepository(new UuidGenerator(), new PayloadIdempotencyValidator());
    $policy = new DebtClaimPolicy(
            (string) (
                $claimConfig['policy_version']
                ?? 'UC012-2026-10-V1'
            ),
            (int) ($claimConfig['defaulter_repeat_days'] ?? 30)
        );
    $service = new DebtClaimLifecycleService(
        $db, $cases, $policy,
        (array) ($claimConfig['manage_roles'] ?? []),
        new DebtClaimNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        ),
        new NotificationOutboxDeliveryService(new UuidGenerator())
    );

    $action = strtolower(trim((string) ($payload['action'] ?? '')));

    if (in_array($action, ['preview_defaulter', 'prepare_defaulter'], true)) {
        $prepare = $action === 'prepare_defaulter';
        if (count($payload)!==($prepare?4:3) || !is_int($payload['id']??null) || $payload['id']<=0
            || !in_array($payload['reason']??null,['DEFAULTER_ENTITY','DEFAULTER_STUDENT_NO_CERT','DEFAULTER_STUDENT_CERT'],true)
            || ($prepare && (!is_string($payload['fingerprint']??null) || !preg_match('/^[a-f0-9]{64}$/D',$payload['fingerprint'])))) {
            throw SifException::validation('Invalid defaulter command');
        }
        $source = new DebtClaimDefaulterSource($db, ConnectionFactory::makeLegacy($config), $cases, $policy, $service);
        JsonResponse::send($source->execute($actor,$payload['id'],$payload['reason'],
            $prepare?$payload['fingerprint']:null,
            ($claimConfig['extension_guard_mode']??'BLOCK')==='LEGACY_NONE'));
        return;
    }

    // FAC-028 must not reach a generic browser/legacy delivery writer.
    // The dedicated DEFAULTER delivery in coordination with #2219 remains
    // pending; a queued event is never evidence of a sent notice.
    if (in_array($action,['claim_delivery','complete_delivery'],true)) {
        $q=$db->prepare('SELECT TEMPLATE_CODE FROM notification_outbox WHERE UUID_NOTIFICATION=?');
        $q->execute([(string)($payload['uuid_notification']??'')]);
        if ($q->fetchColumn()==='UC012_DEBT_CLAIM_DEFAULTER') {
            throw SifException::conflict('Dedicated defaulter delivery unavailable');
        }
    }
    if ($action==='complete_notice') {
        $event=$cases->findEventByUuid($db,(string)($payload['uuid_event']??''));
        if (($event['STAGE']??null)==='DEFAULTER') throw SifException::conflict('Dedicated defaulter delivery unavailable');
    }

    if ($action === 'prepare_notice') {
        if (strtoupper(trim((string)($payload['stage']??'')))==='DEFAULTER')
            throw SifException::conflict('Defaulter requires trusted WEB source');
        $extensionGuardMode = strtoupper(trim((string) (
            $claimConfig['extension_guard_mode'] ?? 'BLOCK'
        )));
        if ($extensionGuardMode !== 'LEGACY_NONE') {
            throw SifException::conflict(
                'Debt claim extension guard is not explicitly configured. '
                . 'Use LEGACY_NONE only while no UC-096 extension registry '
                . 'can contain active grants.'
            );
        }

        JsonResponse::send($service->prepareNotice($actor, $payload));
        return;
    }

    if ($action === 'complete_notice') {
        JsonResponse::send($service->completeNotice($actor, $payload));
        return;
    }

    if ($action === 'claim_delivery') {
        JsonResponse::send([
            'ok' => true,
            'claim' => $service->claimNotificationDelivery(
                $actor,
                (string) ($payload['uuid_notification'] ?? '')
            ),
        ]);
        return;
    }

    if ($action === 'complete_delivery') {
        JsonResponse::send([
            'ok' => true,
            'delivery' => $service->completeNotificationDelivery(
                $actor,
                $payload
            ),
        ]);
        return;
    }

    if ($action === 'view_open') {
        JsonResponse::send($service->viewOpen($actor, $payload));
        return;
    }

    throw SifException::validation('Unknown debt claim action');
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
