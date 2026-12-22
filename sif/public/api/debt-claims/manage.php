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
use Prisma\Sif\Service\FinalDebtClaimExecution;
use Prisma\Sif\Service\FinalDebtClaimCancellationDelivery;
use Prisma\Sif\Service\DebtClaimQaTransportFactory;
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

    $service = new DebtClaimLifecycleService(
        $db,
        new DebtClaimCaseRepository(
            new UuidGenerator(),
            new PayloadIdempotencyValidator()
        ),
        new DebtClaimPolicy(
            (string) (
                $claimConfig['policy_version']
                ?? 'UC012-2026-10-V1'
            ),
            (int) ($claimConfig['defaulter_repeat_days'] ?? 30)
        ),
        (array) ($claimConfig['manage_roles'] ?? []),
        new DebtClaimNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        ),
        new NotificationOutboxDeliveryService(new UuidGenerator())
    );

    $action = strtolower(trim((string) ($payload['action'] ?? '')));

    if (in_array($action, ['preview_final', 'preview_final_cancellation', 'execute_final', 'queue_final','bind_final_cancellation','check_final_cancellation','queue_final_cancellation'], true)) {
        // Existing UC012 authorization (including role and canonical source ID).
        $service->viewFinalHistory($actor, $payload);
        $keys = match ($action) {
            'preview_final','preview_final_cancellation' => ['action','source_type','source_id'],
            'execute_final' => ['action','source_type','source_id','ticket'],
            'queue_final' => ['action','source_type','source_id','ticket','moodle'],
            'bind_final_cancellation','check_final_cancellation','queue_final_cancellation'=>['action','source_type','source_id','ticket','cancellation_request'],
        };
        if (count($keys)!==count($payload)||array_diff($keys,array_keys($payload))!==[]
            || (!in_array($action,['preview_final','preview_final_cancellation'],true) && !is_string($payload['ticket']??null))
            || ($action==='queue_final' && !is_array($payload['moodle']??null))
            || (in_array($action,['bind_final_cancellation','check_final_cancellation','queue_final_cancellation'],true)
                && (!is_string($payload['cancellation_request']??null)||preg_match('/^CANCEL-[a-f0-9]{32}$/D',$payload['cancellation_request'])!==1))) {
            throw SifException::validation('Invalid FINAL command');
        }
        $final = new FinalDebtClaimExecution(
            $db, ConnectionFactory::makeFinalAcademicWriter($config),
            new DebtClaimCaseRepository(new UuidGenerator(), new PayloadIdempotencyValidator()),
            new DebtClaimPolicy((string)($claimConfig['policy_version']??'UC012-2026-10-V1'),
                (int)($claimConfig['defaulter_repeat_days']??30)),
            new DebtClaimNotificationService(new NotificationOutboxRepository(new UuidGenerator()))
        );
        $id=(int)$payload['source_id'];
        JsonResponse::send(match($action) {
            'preview_final'=>$final->preview($id,$actor),
            'preview_final_cancellation'=>$final->previewCancellation($id,$actor),
            'bind_final_cancellation'=>$final->bindCancellation($id,$payload['ticket'],$payload['cancellation_request'],$actor),
            'check_final_cancellation'=>$final->bindCancellation($id,$payload['ticket'],$payload['cancellation_request'],$actor,true),
            'queue_final_cancellation'=>$final->queueCancellation($id,$payload['ticket'],$payload['cancellation_request'],$actor),
            'execute_final'=>$final->execute($id,$payload['ticket'],$actor),
            'queue_final'=>$final->queue($id,$payload['ticket'],$payload['moodle'],$actor),
        });
        return;
    }

    // Signed UC012 delivery composition, with the consolidation fence intact.
    // FIRST/COURSE_END remain in #2219; FINAL has its own post-academic proof
    // but reuses the same transport factory and canonical outbox.
    if ($action === 'deliver_final') {
        $service->viewFinalHistory($actor,$payload);
        if (count($payload)!==5
            || !is_string($payload['uuid_notification']??null)
            || !in_array($payload['mode']??null,['dry_run','send_qa','reconcile'],true)
            || ($config['env']??null)!=='development'
            || ($claimConfig['extension_guard_mode']??null)!=='LEGACY_NONE') {
            throw SifException::conflict('FINAL DEV delivery unavailable');
        }
        $cases=new DebtClaimCaseRepository(new UuidGenerator(),new PayloadIdempotencyValidator());
        $notifications=new DebtClaimNotificationService(new NotificationOutboxRepository(new UuidGenerator()));
        $final=new FinalDebtClaimExecution($db,ConnectionFactory::makeFinalAcademicWriter($config),$cases,
            new DebtClaimPolicy((string)($claimConfig['policy_version']??'UC012-2026-10-V1'),
                (int)($claimConfig['defaulter_repeat_days']??30)),$notifications);
        $worker=new FinalDebtClaimCancellationDelivery($db,ConnectionFactory::makeLegacyIntranet($config),
            $final,$cases,$notifications,new NotificationOutboxDeliveryService(new UuidGenerator()),
            DebtClaimQaTransportFactory::make($payload['mode']==='send_qa'));
        JsonResponse::send(['ok'=>true]+$worker->process((int)$payload['source_id'],$payload['uuid_notification'],$payload['mode']==='reconcile'));
        return;
    }

    if ($action === 'prepare_notice') {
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

    if ($action === 'view_final_history') {
        JsonResponse::send($service->viewFinalHistory($actor, $payload));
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
