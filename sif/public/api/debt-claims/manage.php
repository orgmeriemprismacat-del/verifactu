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
use Prisma\Sif\Service\DebtClaimDefaulterSharedScope;
use Prisma\Sif\Service\DebtClaimReminderSource;
use Prisma\Sif\Service\DebtClaimReminderDeliveryWorker;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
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
        $transport=$send?new NotificationPhpMailerTransport([
            'env'=>'development','host'=>getenv('SIF_SMTP_HOST'),'port'=>getenv('SIF_SMTP_PORT')?:587,
            'username'=>getenv('SIF_SMTP_USERNAME'),'password'=>getenv('SIF_SMTP_PASSWORD'),
            'security'=>getenv('SIF_SMTP_ENCRYPTION')?:'tls','from_email'=>getenv('SIF_SMTP_FROM_EMAIL'),
            'from_name'=>getenv('SIF_SMTP_FROM_NAME')?:'PrisMa',
            'dev_test_recipient'=>getenv('SIF_DEV_SMTP_TEST_RECIPIENT')
        ]):null;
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

    if ($action === 'view_open') {
        JsonResponse::send($service->viewOpen($actor, $payload));
        return;
    }

    throw SifException::validation('Unknown debt claim action');
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
