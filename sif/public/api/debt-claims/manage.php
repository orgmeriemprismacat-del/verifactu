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
use Prisma\Sif\Service\FinalDebtClaimDelivery;
use Prisma\Sif\Service\DebtClaimQaTransportFactory;
use Prisma\Sif\Service\DebtClaimReminderDeliveryWorker;
use Prisma\Sif\Service\DebtClaimReminderSource;
use Prisma\Sif\Service\DebtClaimDefaulterSource;
use Prisma\Sif\Service\DebtClaimDefaulterSharedScope;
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

    if (in_array($action, ['preview_final', 'preview_final_cancellation', 'review_shared_final_cancellation', 'execute_final', 'queue_final','bind_final_cancellation','check_final_cancellation','queue_final_cancellation'], true)) {
        // Existing UC012 authorization (including role and canonical source ID).
        $service->viewFinalHistory($actor, $payload);
        $keys = match ($action) {
            'preview_final','preview_final_cancellation','review_shared_final_cancellation' => ['action','source_type','source_id'],
            'execute_final' => ['action','source_type','source_id','ticket'],
            'queue_final' => ['action','source_type','source_id','ticket','moodle'],
            'bind_final_cancellation','check_final_cancellation','queue_final_cancellation'=>['action','source_type','source_id','ticket','cancellation_request'],
        };
        if (count($keys)!==count($payload)||array_diff($keys,array_keys($payload))!==[]
            || (!in_array($action,['preview_final','preview_final_cancellation','review_shared_final_cancellation'],true) && !is_string($payload['ticket']??null))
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
            new DebtClaimNotificationService(new NotificationOutboxRepository(new UuidGenerator())),
            static fn()=>ConnectionFactory::makeLegacyIntranet($config)
        );
        $id=(int)$payload['source_id'];
        JsonResponse::send(match($action) {
            'preview_final'=>$final->preview($id,$actor),
            'preview_final_cancellation'=>$final->previewCancellation($id,$actor),
            'review_shared_final_cancellation'=>$final->previewSharedCancellationReview($id),
            'bind_final_cancellation'=>$final->bindCancellation($id,$payload['ticket'],$payload['cancellation_request'],$actor),
            'check_final_cancellation'=>$final->bindCancellation($id,$payload['ticket'],$payload['cancellation_request'],$actor,true),
            'queue_final_cancellation'=>$final->queueCancellation($id,$payload['ticket'],$payload['cancellation_request'],$actor),
            'execute_final'=>$final->execute($id,$payload['ticket'],$actor),
            'queue_final'=>$final->queue($id,$payload['ticket'],$payload['moodle'],$actor),
        });
        return;
    }

    // Signed UC012 delivery composition, with the consolidation fence intact.
    // FINAL has its own post-academic proof; it shares the QA transport
    // factory and canonical outbox with FIRST/COURSE_END below.
    if ($action === 'deliver_final') {
        $service->viewFinalHistory($actor,$payload);
        if (count($payload)!==5
            || !is_string($payload['uuid_notification']??null)
            || !in_array($payload['mode']??null,['dry_run','send_qa','reconcile'],true)
            || ($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development'
            // Registering already accepted receipts cannot grant another
            // claim or reopen an obsolete payment link. Keep it independent
            // of the current extension source, like FAC028 reconciliation.
            || ($payload['mode']!=='reconcile'&&($claimConfig['extension_guard_mode']??null)!=='LEGACY_NONE')) {
            throw SifException::conflict('FINAL DEV delivery unavailable');
        }
        $cases=new DebtClaimCaseRepository(new UuidGenerator(),new PayloadIdempotencyValidator());
        $notifications=new DebtClaimNotificationService(new NotificationOutboxRepository(new UuidGenerator()));
        if($payload['mode']==='reconcile'){
            // No writer, live invitation, directory, template or SMTP
            // provider is needed to reconcile recorded receipts.
            JsonResponse::send(['ok'=>true]+FinalDebtClaimDelivery::reconcileRecorded(
                $db,$cases,$notifications,(int)$payload['source_id'],$payload['uuid_notification']));
            return;
        }
        $intra=ConnectionFactory::makeLegacyIntranet($config);
        $final=new FinalDebtClaimExecution($db,ConnectionFactory::makeFinalAcademicWriter($config),$cases,
            new DebtClaimPolicy((string)($claimConfig['policy_version']??'UC012-2026-10-V1'),
                (int)($claimConfig['defaulter_repeat_days']??30)),$notifications,static fn()=>$intra);
        $worker=new FinalDebtClaimDelivery($db,$intra,
            $final,$cases,$notifications,new NotificationOutboxDeliveryService(new UuidGenerator()),
            DebtClaimQaTransportFactory::make($payload['mode']==='send_qa'));
        JsonResponse::send(['ok'=>true]+$worker->process((int)$payload['source_id'],$payload['uuid_notification']));
        return;
    }

    if ($action==='reconcile_shared_defaulter') {
        if (count($payload)!==4 || !is_int($payload['id']??null) || $payload['id']<=0
            || !is_string($payload['receipt']??null) || !preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$payload['receipt'])
            || !is_string($payload['amount']??null) || !preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$payload['amount'])
            || $payload['amount']==='0.00') throw SifException::validation('Invalid shared receipt reconciliation');
        JsonResponse::send(DebtClaimDefaulterSharedScope::reconcile($db,ConnectionFactory::makeLegacy($config),$service,$actor,
            $payload['id'],$payload['receipt'],$payload['amount']));
        return;
    }

    if (in_array($action, ['preview_defaulter', 'prepare_defaulter'], true)) {
        $prepare = $action === 'prepare_defaulter';
        if (count($payload)!==($prepare?4:3) || !is_int($payload['id']??null) || $payload['id']<=0
            || !in_array($payload['reason']??null,['DEFAULTER_ENTITY','DEFAULTER_STUDENT_NO_CERT','DEFAULTER_STUDENT_CERT'],true)
            || ($prepare && (!is_string($payload['fingerprint']??null) || !preg_match('/^[a-f0-9]{64}$/D',$payload['fingerprint'])))) {
            throw SifException::validation('Invalid defaulter command');
        }
        $source = new DebtClaimDefaulterSource($db, ConnectionFactory::makeLegacy($config), $cases, $policy, $service,static fn()=>ConnectionFactory::makeLegacyIntranet($config));
        JsonResponse::send($source->execute($actor,$payload['id'],$payload['reason'],
            $prepare?$payload['fingerprint']:null,
            ($claimConfig['extension_guard_mode']??'BLOCK')==='LEGACY_NONE'));
        return;
    }

    // UC012 communication-only composition. The unconditional consolidation
    // fence above remains unchanged. This branch is reached only after
    // approved cutover, signed actor authentication and the lifecycle gate.
    if ($action === 'deliver_reminder') {
        $service->assertReminderDeliveryAccess($actor);
        if (count($payload)!==4 || !is_string($payload['uuid_notification']??null)
            || !in_array($payload['stage']??null,['FIRST','COURSE_END','DEFAULTER'],true)
            || !in_array($payload['mode']??null,['dry_run','send_qa','reconcile','copy_dry_run','copy_send_qa','retry_pre_send'],true)) {
            throw SifException::validation('Invalid UC012 reminder command');
        }
        if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development'
            || ($payload['mode']!=='reconcile' && ($claimConfig['extension_guard_mode']??null)!=='LEGACY_NONE')) {
            throw SifException::conflict('UC012 DEV reminder unavailable');
        }
        $send=in_array($payload['mode'],['send_qa','copy_send_qa'],true);
        $copy=in_array($payload['mode'],['copy_dry_run','copy_send_qa'],true);
        $retry=$payload['mode']==='retry_pre_send';
        if (($copy||$retry) && $payload['stage']!=='DEFAULTER') throw SifException::validation('Invalid archive stage');
        if ($payload['mode']==='reconcile' && $payload['stage']!=='DEFAULTER') throw SifException::validation('Invalid notice reconciliation');
        if ($send && getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1') {
            throw SifException::conflict('UC012 QA SMTP disabled');
        }
        // Same private co-installation as the cancellation QA worker. Never
        // include a public WEB template or fall back to a second renderer.
        $template=dirname(__DIR__,4).'/intranet/app/IntranetDebtClaimReminderMail.php';
        if (!is_file($template)) throw SifException::conflict('UC012 template unavailable');
        require_once $template;
        $providers=require dirname(__DIR__,3).'/config/course-terms.php';
        $web=ConnectionFactory::makeLegacy($config);
        $transport=DebtClaimQaTransportFactory::make($send);
        $worker=new DebtClaimReminderDeliveryWorker($db,$cases,$service,
            new DebtClaimReminderSource($db,$web,$policy,$providers,static fn()=>ConnectionFactory::makeLegacyIntranet($config)),
            new \IntranetDebtClaimReminderMail(),$transport);
        JsonResponse::send(['ok'=>true]+($retry
            ? $worker->retryDefaulterPreSend($actor,$payload['uuid_notification'])
            : ($copy ? $worker->processManagementCopy($actor,$payload['uuid_notification'])
                : $worker->process($actor,$payload['uuid_notification'],$payload['stage'],$payload['mode']==='reconcile'))));
        return;
    }

    if (in_array($action,['claim_delivery','complete_delivery','complete_notice'],true)) {
        $service->assertReminderDeliveryAccess($actor);
        if ($action==='complete_notice') {
            $event=$cases->findEventByUuid($db,(string)($payload['uuid_event']??''));
            $code=$event?'UC012_DEBT_CLAIM_'.$event['STAGE']:null;
        } else {
            $lookup=$db->prepare('SELECT TEMPLATE_CODE FROM notification_outbox WHERE UUID_NOTIFICATION=?');
            $lookup->execute([(string)($payload['uuid_notification']??'')]);
            $code=$lookup->fetchColumn();
        }
        if ((in_array($code,DebtClaimReminderDeliveryWorker::CODES,true) || $code===DebtClaimReminderDeliveryWorker::COPY_CODE)) {
            throw SifException::conflict('Use the dedicated UC012 reminder delivery or private reconciliation');
        }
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
