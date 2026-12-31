<?php
declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\DebtClaimLifecycleService;
use Prisma\Sif\Service\DebtClaimFac028Authorization;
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

header('Content-Type: application/json; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input', false, null, 0, 16385);
if ($rawBody === false || strlen($rawBody)>16384 || strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''),2)[0]))!=='application/json') {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

$phase='CONFIGURATION';
try {
    // Fixed DEV owner, not a feature flag or caller-selected scope.
    require_once dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    // Only the three FAC028 communication commands are admitted. All other
    // UC012 actions (including FINAL and settlement) retain the 503 fence.
    $payload = json_decode($rawBody, true);
    $action = is_array($payload) && is_string($payload['action']??null) ? $payload['action'] : '';
    if (getenv('SIF_ENV')!=='development'
        || !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)
        || !(in_array($action,['preview_defaulter','prepare_defaulter'],true)
            || ($action==='deliver_reminder' && ($payload['stage']??null)==='DEFAULTER'))) {
        JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],503);
        return;
    }
    $sifSharedDevOwner='FAC028';
    $config = require dirname(__DIR__,3).'/config/sif.php';
    if (($config['env']??null)!=='development' || ($config['aeat']['send_enabled']??null)!==false
        || ($config['documents']['fiscal_qr_enabled']??null)!==false) {
        JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],503);
        return;
    }
    $phase='SIF_CONNECTION';
    $db = ConnectionFactory::make($config);
    \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'sif');
    $phase='AUTHORIZATION';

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

    $claimConfig = $config['debt_claims'] ?? [];
    // The only admitted actions are FAC028. Re-read the same route/account
    // ACL as INTRA rather than imposing a second, unrelated env role list
    // on legacy role IDs. All generic UC012 and fiscal routes stay fenced.
    $phase='FAC028_ACL_CONNECTION';
    $aclReader=ConnectionFactory::makeFac028AuthorizationReader($config,$actor);
    $phase='FAC028_ACL';
    $fac028Roles=DebtClaimFac028Authorization::authorize($aclReader,$actor);
    unset($aclReader);
    $phase='CLAIM_COMPOSITION';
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
        $fac028Roles,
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
            // FINAL preserves the original claim criteria; UC096 is not a gate.
            ) {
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
            DebtClaimQaTransportFactory::make($payload['mode']==='send_qa', $config));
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
        $phase='WEB_CONNECTION';
        $web=ConnectionFactory::makeLegacy($config);
        $phase='DEFAULTER_SOURCE';
        $source = new DebtClaimDefaulterSource($db, $web, $cases, $policy, $service,static fn()=>ConnectionFactory::makeLegacyIntranet($config));
        JsonResponse::send($source->execute($actor,$payload['id'],$payload['reason'],
            $prepare?$payload['fingerprint']:null,
            ($claimConfig['extension_guard_mode']??'BLOCK')==='LEGACY_NONE',
            static function(string $stage)use(&$phase):void{$phase=$stage;}));
        return;
    }

    // UC012 communication-only composition. The scoped DEV fence and signed
    // actor authorization above remain mandatory.
    if ($action === 'deliver_reminder') {
        $service->assertReminderDeliveryAccess($actor);
        if (count($payload)!==4 || !is_string($payload['uuid_notification']??null)
            || ($payload['stage']??null)!=='DEFAULTER'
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
            $phase='QA_TRANSPORT';
            throw SifException::unavailable('UC012 QA SMTP disabled');
        }
        // Same private co-installation as the cancellation QA worker. Never
        // include a public WEB template or fall back to a second renderer.
        $phase='RENDERER';
        $mail=null;
        $providers=[];
        if ($payload['mode']!=='reconcile') {
            // FTP deployments may install the same canonical INTRA files
            // under PAY's private directory, never in the DocumentRoot.
            $roots=[dirname(__DIR__,3).'/private/uc012-intranet',dirname(__DIR__,4).'/intranet'];
            $template=null;
            foreach ($roots as $root) {
                $candidate=$root.'/app/IntranetDebtClaimReminderMail.php';
                if (is_file($candidate) && is_readable($candidate)) { $template=$candidate; break; }
            }
            if ($template===null) throw SifException::unavailable('UC012 template unavailable');
            require_once $template;
            foreach (['responsable-grup-entitat','alumnes-sense-certificat','deutes-antics'] as $name)
                \IntranetPrivateTemplatePath::resolve('templates/facturacio/control-morosos/'.$name.'.php');
            $mail=new \IntranetDebtClaimReminderMail();
            $phase='FUND_EVIDENCE';
            // Read-only private evidence composition; never opens the public
            // course-terms writer or toggles its feature flag.
            // Resolve private fund providers only for canonical CURS
            // delivery. An unrelated provider cannot block historical DEV.
            $providers=static function():array {
                $sifFac028ReadOnlyProviders=true;
                return require dirname(__DIR__,3).'/config/course-terms.php';
            };
        }
        $phase='WEB_CONNECTION';
        $web=ConnectionFactory::makeLegacy($config);
        $phase='QA_TRANSPORT';
        $transport=DebtClaimQaTransportFactory::make($send, $config);
        $phase='DELIVERY';
        $worker=new DebtClaimReminderDeliveryWorker($db,$cases,$service,
            new DebtClaimReminderSource($db,$web,$policy,$providers,static fn()=>ConnectionFactory::makeLegacyIntranet($config)),
            $mail,$transport);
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
    // Do not reflect SQL, paths, mail addresses or payment tokens in HTTP.
    $reference=substr(hash('sha256',(string)($_SERVER['HTTP_X_SIF_REQUEST_ID']??'').$phase),0,16);
    $rawCode=$exception->getCode();
    $code=(int)$rawCode;
    $status=in_array($code,[400,401,403,404,409,422,503],true)?$code:
        ($exception instanceof \DomainException?409:503);
    $sqlstate=$exception instanceof \PDOException && preg_match('/^[A-Z0-9]{5}$/D',(string)$rawCode)?(string)$rawCode:'-';
    if ($exception instanceof \PDOException && is_array($exception->errorInfo??null))
        $sqlstate=preg_match('/^[A-Z0-9]{5}$/D',(string)($exception->errorInfo[0]??''))?(string)$exception->errorInfo[0]:'-';
    $errno=$exception instanceof \PDOException?(int)($exception->errorInfo[1]??0):0;
    $reason=$exception instanceof SifException && preg_match('/^FAC028_AUTHORIZATION_[A-Z_]+$/D',$exception->getMessage())
        ?$exception->getMessage():'-';
    error_log('FAC028 ref='.$reference.' stage='.$phase.' class='.get_class($exception).' code='.$code
        .' http='.$status.' reason='.$reason.' sqlstate='.$sqlstate.' mysql_errno='.$errno);
    JsonResponse::send(['ok'=>false,'status'=>$status===503?'SERVICE_UNAVAILABLE':'REVIEW_REQUIRED',
        'stage'=>$phase,'reference'=>$reference],$status);
}
