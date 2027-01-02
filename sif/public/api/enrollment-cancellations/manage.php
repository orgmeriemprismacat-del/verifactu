<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Service\TransitionalBusinessRuntime;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EnrollmentCancellationEventRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Service\EnrollmentCancellationExecutionService;
use Prisma\Sif\Service\EnrollmentCancellationFundReconciliationService;
use Prisma\Sif\Service\EnrollmentCancellationFinalizeService;
use Prisma\Sif\Service\EnrollmentCancellationPreviewService;
use Prisma\Sif\Service\EnrollmentCancellationSnapshotService;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\CompositePaymentActionService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(
        ['ok' => false, 'error' => 'Could not read request body'],
        400
    );
    return;
}

try {
    $sifSharedDevOwner='UC006';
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
            $internalApi['enrollment_cancellation_signed_path']
            ?? '/api/enrollment-cancellations/manage.php'
        )
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    // The bulk operation has its own live course-state ACL and continuous
    // admission. Do not apply an unrelated individual UI role list to that
    // exact child; all individual callers keep their original ACL.
    $courseScoped=false;
    $hasCur010Context=array_key_exists('cur010_context',$payload);
    if (in_array($action,['individual_link_preview','individual_link_block'],true)) {
        $stage='REQUEST';
        try {
            if (($config['env']??null)!==getenv('SIF_ENV') || !TransitionalBusinessRuntime::individualCancellation()
                || $db->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('sif')
                || !\Prisma\Sif\Service\EnrollmentCancellationRouteAuthority::allowsIndividualLink($payload,(array)$actor['roles']))
                throw SifException::forbidden('Individual link outside scope');
            $actorId=(string)$actor['actor_id'];
            $stage='INTRA_DB';
            $authority=new \Prisma\Sif\Service\EnrollmentCancellationRouteAuthority(ConnectionFactory::makeLegacyIntranet($config));
            $stage='WEB_DB';
            $web=ConnectionFactory::makeLegacy($config);
            $stage='ACL';
            $authority->assertIndividualLink($web,$payload,$actorId);
            $preview=$action==='individual_link_preview';
            $stage=$preview?'PREVIEW':'BLOCK';
            $service=new \Prisma\Sif\Service\PaymentLinkSourceBlockService();
            $input=['source_type'=>'CURS','source_id'=>(string)$payload['id_insc'],'idpag'=>$payload['idpag'],
                'actor_id'=>$actorId,'reason_code'=>$preview?'ADMIN_INVALIDATION':'WITHDRAWAL'];
            JsonResponse::send($preview?$service->preview($db,$web,$input):$service->block($db,$web,$input));
        } catch (\Throwable $failure) {
            $reference=bin2hex(random_bytes(8));
            $http=$failure instanceof \DomainException?403:$failure->getCode();
            if (!in_array($http,[401,403,409,422,503],true)) $http=503;
            $diagnostic=$stage.'_FAILED';
            if ($failure->getMessage()==='Cross-channel fence not qualified; retry original operation') $diagnostic='FENCE_UNQUALIFIED';
            elseif ($stage==='ACL' && $http===409) $diagnostic='REQUEST_FAILED';
            elseif ($stage==='ACL' && $http===503) $diagnostic='INTRA_ACL_UNAVAILABLE';
            error_log('SIF_UC006_PAY_LINK_FAIL ref='.$reference.' reason='.$diagnostic.' http='.$http
                .' source='.basename($failure->getFile()).':'.$failure->getLine());
            JsonResponse::send(['ok'=>false,'diagnostic'=>$diagnostic,'reference'=>$reference],$http);
        }
        return;
    }
    if ($hasCur010Context) {
        $cur010Context=$payload['cur010_context'];unset($payload['cur010_context']);
        if (!is_array($cur010Context)||in_array('PAYMENT_CHANNEL',(array)($actor['roles']??[]),true))
            throw SifException::forbidden('CUR010_CHILD_BINDING_UNVERIFIED');
        $intraScope=ConnectionFactory::makeLegacyIntranet($config);
        (new \Prisma\Sif\Service\PaymentLinkIntranetAcl())->assertCourseStateAllowed($intraScope,(string)$actor['actor_id']);
        $webScope=ConnectionFactory::makeLegacy($config);
        $courseOwner=new \Prisma\Sif\Service\Cur010HmacEconomics(
            $db,$webScope,(string)$actor['actor_id'],(array)$actor['roles']);
        if (in_array($action,['link_preview','link_block'],true)) {
            JsonResponse::send($courseOwner->ordinaryLinkCommand($cur010Context,$payload));
            return;
        }
        $courseOwner->authorizeOrdinaryCommand($cur010Context,$payload);
        $courseScoped=true;
    }
    // Never admit the scoped link actions through an individual/general role.
    if (in_array($action,['link_preview','link_block'],true))
        throw SifException::forbidden('CUR010_CHILD_BINDING_UNVERIFIED');
    $cancellationConfig = $config['enrollment_cancellation'] ?? [];
    $previewRoles = (array) (
        $cancellationConfig['preview_roles'] ?? []
    );
    $manageRoles = (array) (
        $cancellationConfig['manage_roles'] ?? []
    );

    // #2008 has its own live READ + WRITE URL permission. An empty generic
    // role list cannot authorize any other command, including execution.
    $individualPreparation=false;
    if (array_key_exists('individual_preparation',$payload)) {
        if ($payload['individual_preparation']!==true || $hasCur010Context
            || !in_array($action,['status','preview','specialist_preview'],true)
            || ($config['env']??null)!==getenv('SIF_ENV') || !TransitionalBusinessRuntime::individualCancellation()
            || in_array('PAYMENT_CHANNEL',(array)($actor['roles']??[]),true)
            || $db->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('sif'))
            throw SifException::forbidden('Individual preparation scope unavailable');
        unset($payload['individual_preparation']);
        try {
            $route=new \Prisma\Sif\Service\EnrollmentCancellationRouteAuthority(ConnectionFactory::makeLegacyIntranet($config));
            if ($action==='specialist_preview') $route->assertIndividualSpecialistPreview($payload,(string)$actor['actor_id']);
            else $route->assertIndividualPreparation(ConnectionFactory::makeLegacy($config),$payload,(string)$actor['actor_id']);
        } catch (\DomainException $failure) {
            throw SifException::forbidden('Individual preparation not authorized');
        }
        $individualPreparation=true;
    }

    // Private signed lookup of a frozen CUR010 child, using the existing
    // cancellation endpoint and existing gates. No mutation or new role.
    if ($action === 'course_cancellation_child') {
        assertCancellationRole($actor,$manageRoles,'manage');
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || in_array('PAYMENT_CHANNEL',(array)($actor['roles']??[]),true)
            || $db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw SifException::forbidden('Course cancellation root lookup unavailable');
        $keys=['action','event_id','edition','id_insc'];
        if (count($payload)!==count($keys) || array_diff($keys,array_keys($payload))
            || !is_string($payload['event_id']) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$payload['event_id'])
            || !is_string($payload['edition']) || !preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$payload['edition'])
            || !is_int($payload['id_insc']) || $payload['id_insc']<1 || $payload['id_insc']>2147483647)
            throw SifException::validation('Invalid course cancellation child lookup');
        $actorId=(string)($actor['actor_id']??'');
        (new \Prisma\Sif\Service\PaymentLinkIntranetAcl())->assertCourseStateAllowed(
            ConnectionFactory::makeLegacyIntranet($config),$actorId);
        $child=(new TransactionRunner($db))->run(static function()use($db,$payload,$actorId):array {
            return (new \Prisma\Sif\Repository\EditionCancellationManifestRepository())
                ->child($db,$payload['event_id'],$payload['edition'],$payload['id_insc'],$actorId);
        });
        JsonResponse::send(['ok'=>true,'read_only'=>true,'child'=>$child]);
        return;
    }

    $cases = new EnrollmentCancellationCaseRepository(
        new UuidGenerator()
    );
    $invoices = new InvoiceReadRepository();
    $funds = new EnrollmentFundMovementRepository(
        new UuidGenerator()
    );
    $validator = new EnrollmentCancellationDecisionValidator();
    $snapshots = new EnrollmentCancellationSnapshotService(
        $db,
        $invoices,
        $funds
    );

    if ($action === 'preview') {
        if (!$courseScoped && (!$individualPreparation || $previewRoles!==[] || $manageRoles!==[])) assertCancellationRole(
            $actor,
            array_merge($previewRoles, $manageRoles),
            'preview'
        );

        $preview=(new EnrollmentCancellationPreviewService(
                $db,
                $cases,
                $snapshots,
                $validator
            ))->preview(
                requiredCancellationRequestId(
                    $payload['request_id'] ?? null
                ),
                positiveCancellationInt(
                    $payload['id_insc'] ?? null,
                    'Invalid cancellation inscription ID'
                ),
                cancellationReasonCode(
                    $payload['reason_code'] ?? 'ADMIN_CANCELLATION'
                ),
                (string) ($actor['actor_id'] ?? ''),
                (array) ($actor['roles'] ?? [])
            );
        if($individualPreparation&&($preview['state']??null)==='DECISION_REQUIRED'
            &&($payload['reason_code']??'ADMIN_CANCELLATION')==='ADMIN_CANCELLATION'
            &&preg_match('/^CANCEL-[a-f0-9]{32}$/D',$preview['request_id']??'')
            &&!\Prisma\Sif\Service\Fac044IndividualCancellationRectification::intentLocked($db,(string)$actor['actor_id'],$preview['request_id'])) {
            $preview['fiscal_auto_preflight']=\Prisma\Sif\Service\Fac044IndividualCancellationRectification::authorityPreflight($config,$actor);
            $document=\Prisma\Sif\Service\Fac044IndividualCancellationRectification::documentPreflight($db,$preview['snapshot']);
            if($document!==null)$preview['fiscal_auto_document']=$document;
        }
        JsonResponse::send($preview);
        return;
    }

    if ($action !== 'execute' && !$courseScoped && (!$individualPreparation || $manageRoles!==[])) {
        assertCancellationRole($actor, $manageRoles, 'manage');
    }

    if ($action==='specialist_preview') {
        // No CUR010 child or PAYMENT_CHANNEL can borrow the individual read.
        // Keep configured manage roles; the scoped caller also passed live
        // Consulta alumne READ+WRITE above. No authorization of a mutation.
        if($hasCur010Context||!\Prisma\Sif\Service\EnrollmentCancellationRouteAuthority::matchesSpecialistPreview($payload)
            ||in_array('PAYMENT_CHANNEL',(array)($actor['roles']??[]),true))
            throw SifException::validation('Invalid specialist withdrawal preview');
        JsonResponse::send((new \Prisma\Sif\Service\IndividualSpecialistCancellationPreview())->read(
            $db,ConnectionFactory::makeLegacy($config),
            positiveCancellationInt($payload['id_insc'],'Invalid inscription ID'),(string)($actor['actor_id']??'')));
        return;
    }

    if ($action==='propose_grouped_rectification') {
        $keys=['action','request_id','id_insc','final_amount','mode','type','facts','preview_only'];
        if(count($payload)!==count($keys)||array_diff($keys,array_keys($payload))
            ||!is_bool($payload['preview_only'])||!is_int($payload['id_insc'])
            ||!is_string($payload['final_amount'])||!is_string($payload['mode'])
            ||!is_string($payload['type'])||!is_string($payload['facts']))
            throw SifException::validation('Invalid grouped cancellation proposal');
        if(!TransitionalBusinessRuntime::individualCancellation())throw SifException::forbidden('Transitional grouped cancellation proposal unavailable');
        $fiscalConfig=$config['fiscal_correction']??[];
        if(($fiscalConfig['enabled']??false)!==true)throw SifException::forbidden('UC074 disabled');
        $fiscalActor=\Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver::resolveForRectification($config,$actor);
        $write=!$payload['preview_only']&&\Prisma\Sif\Service\ManualWorkspaceRectificationGate::enabled($config);
        \Prisma\Sif\Service\ManualWorkspaceRectificationGate::assert($db,$config,$write?'propose_grouped_correction':'grouped_members');
        if($write)\Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$db,$actor,'RECTIFICATION',true);
        $classifier=new \Prisma\Sif\Service\FiscalCorrectionClassifier(
            $db,new TransactionRunner($db),new ManualPaymentInvoiceRepository(),
            new FiscalCorrectionDecisionRepository(),new \Prisma\Sif\Repository\SifAuditEventRepository(new UuidGenerator()),
            new \Prisma\Sif\Service\FiscalCorrectionDecisionGuard(),new \Prisma\Sif\Service\ManualRectificationPayloadBuilder(),
            new \Prisma\Sif\Service\RectificationDecisionFingerprint(),(string)($config['env']??''),
            (string)($fiscalConfig['policy_version']??''));
        JsonResponse::send($classifier->proposeGroupedCorrection($fiscalActor,'',[],$payload['mode'],$payload['type'],$payload['facts'],!$write,[
            'request_id'=>requiredCancellationRequestId($payload['request_id']),
            'id_insc'=>positiveCancellationInt($payload['id_insc'],'Invalid inscription ID'),'final_amount'=>$payload['final_amount']]));
        return;
    }

    if ($action === 'status') {
        $case = $cases->findByRequestId(
            $db,
            requiredCancellationRequestId(
                $payload['request_id'] ?? null
            )
        );
        if ($case === null) {
            if ($courseScoped) {
                JsonResponse::send(['ok'=>false,'error'=>'CUR010_UC006_CASE_NOT_FOUND'],404);
                return;
            }
            throw SifException::notFound(
                'Cancellation case not found'
            );
        }
        if ((string) $case['ACTOR_ID']
            !== (string) ($actor['actor_id'] ?? '')
        ) {
            throw SifException::forbidden(
                'Cancellation case belongs to another actor'
            );
        }

        if ($individualPreparation && (int)$case['ENROLLMENT_ID']!==$payload['id_insc'])
            throw SifException::forbidden('Individual preparation enrollment mismatch');
        if ($courseScoped && (int)$case['ENROLLMENT_ID']!==$payload['id_insc'])
            throw SifException::conflict('CUR010_CHILD_BINDING_UNVERIFIED');
        $response=cancellationCaseResponse($case);
        if ($individualPreparation && $case['STATE']==='COMPLETED' && $case['REASON_CODE']==='ADMIN_CANCELLATION') {
            $response['notice_states']=\Prisma\Sif\Repository\NotificationOutboxRepository::cancellationNoticeStates(
                $db,$case['REQUEST_ID'],(int)$case['ENROLLMENT_ID']);
        }
        if ($individualPreparation && $case['STATE']==='DECISION_REQUIRED'
            && $case['REASON_CODE']==='ADMIN_CANCELLATION' && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$case['REQUEST_ID'])) {
            $response['fiscal_intent_locked']=\Prisma\Sif\Service\Fac044IndividualCancellationRectification::intentLocked(
                $db,(string)$actor['actor_id'],$case['REQUEST_ID']);
            if(!$response['fiscal_intent_locked']){
                $response['fiscal_auto_preflight']=\Prisma\Sif\Service\Fac044IndividualCancellationRectification::authorityPreflight($config,$actor);
                $document=\Prisma\Sif\Service\Fac044IndividualCancellationRectification::documentPreflight($db,$response['snapshot']??[]);
                if($document!==null)$response['fiscal_auto_document']=$document;
            }
        }
        if (($response['decision']['mode']??null)==='INTRA_2008' && TransitionalBusinessRuntime::individualCancellation()
            && getenv('SIF_CANCELLATION_2008_PAID')==='1') {
            // The economic proof is immutable; live reservation amounts can
            // legitimately change in V5 after academic ACK. Only the final
            // communication retry may rely on the committed audit trace.
            $acknowledged=in_array($response['state'],['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true);
            if ($acknowledged) $response['transitional_current']=false;
            $field=$acknowledged?'transitional_acknowledged':'transitional_current';
            $response[$field]=(new \Prisma\Sif\Database\TransactionRunner($db))->run(
                static function () use ($db,$cases,$case,$snapshots,$acknowledged,$response): bool {
                    $cases->lockTransitionalScope($db,(int)$case['ENROLLMENT_ID'],$case['REQUEST_ID']);
                    $locked=$cases->findByRequestId($db,$case['REQUEST_ID'],true);
                    if ($locked!==$case) return false;
                    if ($acknowledged) {
                        return \Prisma\Sif\Service\EnrollmentCancellationReservation::traceMatches(
                            $db,$locked,$response['decision'],$response['result']
                        );
                    }
                    return \Prisma\Sif\Service\EnrollmentCancellationReservation::current(
                        $db,$locked,$snapshots->resolve((int)$locked['ENROLLMENT_ID'])
                    );
                }
            );
        }
        JsonResponse::send([
            'ok' => true,
            'case' => $response,
        ]);
        return;
    }

    $makeExecutor = static function () use ($db,$cases,$invoices,$funds,$validator,$snapshots): EnrollmentCancellationExecutionService {
        $paymentService = new PaymentService(
            new TransactionRunner($db),
            new PaymentPayloadValidator(),
            new PaymentRepository(
                new UuidGenerator(),
                new PaymentStatusCalculator()
            )
        );

        $refunds = new ManualRefundService(
            new ManualPaymentInvoiceRepository(),
            new ManualRefundPayloadBuilder(),
            $paymentService,
            $funds
        );

        $credits = new CreditBalanceService(
            new TransactionRunner($db),
            new CreditBalanceRepository(new UuidGenerator()),
            new ManualPaymentInvoiceRepository(),
            new CreditBalancePayloadBuilder(),
            new PaymentPayloadValidator(),
            new PaymentRepository(
                new UuidGenerator(),
                new PaymentStatusCalculator()
            ),
            new PayloadIdempotencyValidator(),
            $funds
        );

        return new EnrollmentCancellationExecutionService(
                $db,
                $cases,
                $invoices,
                $funds,
                $validator,
                $snapshots,
                new EnrollmentCancellationFundReconciliationService(
                    $db,
                    $invoices,
                    $funds
                ),
                $refunds,
                $credits,
                new FiscalCorrectionDecisionRepository(),
                new OperationalEventRepository(new UuidGenerator()),
                new EnrollmentCancellationEventRepository(
                    new UuidGenerator()
                )
            );
    };

    // Apply only an already published, independently signed individual decision.
    if (in_array($action,['apply_signed','apply_operator','apply_operator_course'],true)) {
        if ($courseScoped&&getenv('SIF_CANCELLATION_2008_PAID')!=='1')
            throw SifException::forbidden('CUR010_UC006_PAY_PAID_DISABLED');
        if (($config['env']??null)!==getenv('SIF_ENV') || !TransitionalBusinessRuntime::individualCancellation()
            || getenv('SIF_CANCELLATION_2008_PAID')!=='1' || ($action==='apply_signed' && getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL')!=='1')
            || in_array('PAYMENT_CHANNEL',(array)($actor['roles']??[]),true))
            throw SifException::forbidden('Signed cancellation unavailable');
        if (count($payload)!==4 || !is_int($payload['id_insc']??null)
            || !is_string($payload['request_id']??null) || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$payload['request_id'])
            || !is_string($payload['ticket']??null) || !preg_match('/^[a-f0-9]{64}$/D',$payload['ticket']))
            throw SifException::validation('Invalid signed cancellation reference');
        $id=positiveCancellationInt($payload['id_insc'],'Invalid inscription ID');
        $request=$payload['request_id'];
        $operator=(string)($actor['actor_id']??'');
        $web=ConnectionFactory::makeLegacy($config);
        if ($web===$db || $db->inTransaction() || $web->inTransaction()
            || $db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql' || $web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $db->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('sif')
            || $web->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('web'))
            throw SifException::forbidden('Wrong cancellation environment');
        $web->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
        $web->exec("SET time_zone='+00:00'");
        $intra=ConnectionFactory::makeLegacyIntranet($config);
        if ($intra===$db || $intra===$web) throw SifException::forbidden('Separate authority connection required');
        $authority=new \Prisma\Sif\Service\EnrollmentCancellationRouteAuthority($intra,$courseScoped);
        $ticket=$payload['ticket'];
        if(in_array($action,['apply_operator','apply_operator_course'],true)){
            $courseCancellation=$action==='apply_operator_course';
            if($courseCancellation) (new \Prisma\Sif\Service\PaymentLinkIntranetAcl())->assertCourseStateAllowed($intra,$operator);
            $producer=\Prisma\Sif\Service\EnrollmentCancellationApprovalProducer::class;
            $name=$authority->actorName($operator);
            if($courseCancellation) \Prisma\Sif\Service\Fac044MassCancellationRectification::run(
                $db,$web,$config,$actor,$request,$id,$ticket,$authority,$cases,$snapshots,$validator);
            else \Prisma\Sif\Service\Fac044IndividualCancellationRectification::run(
                $db,$web,$config,$actor,$request,$id,$ticket,$authority,$cases,$snapshots,$validator);
            $applied=$makeExecutor()->applyTransitional($request,$operator,$name,$web,$id,
                static fn(PDO $s,string $r,int $i,string $a):array=>$producer::operatorPlan($s,$web,$r,$i,$a,$ticket,$authority,$cases,$snapshots,$courseCancellation),
                static fn(PDO $s,PDO $w,array $source):array=>$producer::operatorQuote($source,$request),
                $courseCancellation?\Closure::fromCallable([\Prisma\Sif\Service\Cur010HistoricalReceiptEvidence::class,'ownership']):static fn():array=>[]);
            JsonResponse::send(['ok'=>true,'request_id'=>$request,'enrollment_id'=>$id,'state'=>$applied['state']]);
            return;
        }
        $authorityCheck=static function(array $plan) use ($authority,$ticket,$request,$web,$id,$operator):bool {
            // Called under the original WEB lock and the evidence custody lock.
            $draft=\Prisma\Sif\Service\EnrollmentCancellationWebApproval::lockedIntent($web,$request,$id,$operator);
            return !isset($draft['intent']['final_ticket']) && !isset($draft['intent']['course_cancellation'])
                && hash_equals(hash('sha256',$request.$draft['input_hash'].$draft['source_hash']),$ticket)
                && $authority($plan);
        };
        $applied=\Prisma\Sif\Service\TransitionalEnrollmentSignedEvidence::applyCurrentApprovedCancellation(
            $makeExecutor(),$request,$operator,$web,$id,$authorityCheck);
        JsonResponse::send(['ok'=>true,'request_id'=>$request,'enrollment_id'=>$id,'state'=>$applied['state']]);
        return;
    }

    if ($action === 'execute') {
        $context = (new PaymentAuditContextFactory())->build(
            $config, $actor, [], 'CANCEL_OPERATION', 'INTRANET', 'UC086_CANCELLATION_ECONOMIC'
        );
        $context['changeset'] = ['scope' => 'ENROLLMENT_CANCELLATION_EXECUTION'];
        $result = (new CompositePaymentActionService(new PaymentActionGateway(
            $db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator())
        )))->run($context, function (\PDO $db) use ($payload, $actor, $manageRoles, $makeExecutor,$courseScoped): array {
            if (!$courseScoped) assertCancellationRole($actor, $manageRoles, 'manage');
            $decision = $payload['decision'] ?? null;
            if (!is_array($decision)) {
                throw SifException::validation(
                    'Cancellation decision is required'
                );
            }

            return $makeExecutor()->executeInTransaction(
                    requiredCancellationRequestId(
                        $payload['request_id'] ?? null
                    ),
                    (string) ($actor['actor_id'] ?? ''),
                    (array) ($actor['roles'] ?? []),
                    $decision,
                    isset($payload['id_insc'])?positiveCancellationInt($payload['id_insc'],'Invalid cancellation inscription ID'):null
                );
        });
        JsonResponse::send($result);
        return;
    }

    if (in_array($action, ['academic', 'communicate', 'finalize'], true)) {
        $finalizer = new EnrollmentCancellationFinalizeService(
            $db,
            $cases,
            new AcademicEconomicStateEventRepository(
                new UuidGenerator()
            ),
            new NotificationOutboxRepository(new UuidGenerator())
        );
        $requestId = requiredCancellationRequestId(
            $payload['request_id'] ?? null
        );
        $actorId = (string) ($actor['actor_id'] ?? '');

        if ($action === 'academic') {
            $academic = $payload['academic'] ?? null;
            if (!is_array($academic)) {
                throw SifException::validation(
                    'Cancellation academic result is required'
                );
            }

            JsonResponse::send(
                $finalizer->recordAcademic(
                    $requestId,
                    $actorId,
                    $academic
                )
            );
            return;
        }

        if ($action === 'communicate') {
            $notices = $payload['intra_2008'] ?? null;
            if ($notices !== null && (!TransitionalBusinessRuntime::individualCancellation() || !is_array($notices)
                || array_keys($notices) !== ['tutor_hash']
                || ($notices['tutor_hash'] !== null && (!is_string($notices['tutor_hash'])
                    || !preg_match('/^[a-f0-9]{64}$/D', $notices['tutor_hash']))))) {
                throw SifException::validation('Invalid DEV notification plan');
            }
            JsonResponse::send(
                $finalizer->communicate(
                    $requestId,
                    $actorId,
                    filter_var(
                        $payload['suppress_student_notification'] ?? false,
                        FILTER_VALIDATE_BOOL
                    ),
                    $notices
                )
            );
            return;
        }

        $academic = $payload['academic'] ?? null;
        if (!is_array($academic)) {
            throw SifException::validation(
                'Cancellation academic result is required'
            );
        }

        JsonResponse::send(
            $finalizer->finalize(
                $requestId,
                $actorId,
                $academic,
                isset($payload['recipient_hash'])
                    ? (string) $payload['recipient_hash']
                    : null,
                filter_var(
                    $payload['suppress_student_notification'] ?? false,
                    FILTER_VALIDATE_BOOL
                )
            )
        );
        return;
    }

    throw SifException::validation(
        'Unknown enrollment cancellation action'
    );
} catch (\Throwable $exception) {
    if (($action??null)==='specialist_preview'&&!($hasCur010Context??false)) {
        [$status,$reason]=\Prisma\Sif\Service\IndividualSpecialistCancellationPreview::failure($exception);
        $reference=bin2hex(random_bytes(8));
        $errno=$exception instanceof PDOException?(int)($exception->errorInfo[1]??0):0;
        error_log('SIF_INDIVIDUAL_SPECIALIST_PREVIEW_FAIL reason='.$reason.' http='.$status
            .' class='.get_class($exception).' mysql_errno='.$errno.' ref='.$reference);
        JsonResponse::send(['ok'=>false,'error'=>$reason,'reference'=>$reference],$status);
    } elseif (($action??null)==='apply_operator' && !($hasCur010Context??false)
        && $exception instanceof \DomainException && in_array($exception->getMessage(),[
            'FAC044_OPERATOR_SNAPSHOT_CHANGED','FAC044_OPERATOR_FUNDS_REVIEW','FAC044_OPERATOR_RECEIPT_SCOPE',
            'FAC044_OPERATOR_RECTIFICATION_REQUIRED','FAC044_OPERATOR_FISCAL_SCOPE','FAC044_OPERATOR_FISCAL_AMOUNT',
            'FAC044_OPERATOR_CLASSIFICATION_REQUIRED','FAC044_OPERATOR_AUTO_RECTIFICATION_REVIEW',
            'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED','FAC044_OPERATOR_RETENTION_MISMATCH',
            'FAC044_OPERATOR_RECEIPT_OCCUPIED','FAC044_OPERATOR_REFUND_DISPLAY_REVIEW'],true)) {
        // These are fixed precondition failures inside the original transaction,
        // not an authorization, a successful decision or permission to replay.
        $reason=$exception->getMessage();
        $reference=bin2hex(random_bytes(8));
        error_log('FAC044_OPERATOR_REVIEW reason='.$reason.' ref='.$reference);
        JsonResponse::send(['ok'=>false,'error'=>$reason,'reference'=>$reference],409);
    } elseif (($action??null)==='apply_operator' && !($hasCur010Context??false)
        && ($reason=\Prisma\Sif\Service\Fac044IndividualCancellationRectification::authorityFailure($exception))!==null) {
        $reference=bin2hex(random_bytes(8));
        error_log('AL012_FISCAL_AUTHORITY reason='.$reason.' ref='.$reference);
        JsonResponse::send(['ok'=>false,'error'=>$reason,'reference'=>$reference],$exception->getCode());
    } elseif(($action??null)==='apply_operator_course' && (!($hasCur010Context??false)||($courseScoped??false))
        &&($exception instanceof \DomainException || ($exception instanceof SifException && $exception->getCode()===409))
        &&in_array($exception->getCode(),[0,409],true)){
        // Distinguish the live INTRA ACL from genuine economic review.
        // Only these fixed domain errors are exposed; never raw messages.
        $reason=match($exception->getMessage()){
            'CUR010_HISTORICAL_RECEIPT_REVIEW'=>'CUR010_HISTORICAL_RECEIPT_REVIEW',
            'Cancellation route ACL absent or ambiguous',
            'Cancellation permission source absent or ambiguous',
            'Cancellation INTRA permission source unavailable',
            'Cancellation route permission denied',
            'Refund route permission unavailable',
            'Ambiguous refund editor'=>'CUR010_UC006_PAY_ACL',
            default=>'CUR010_UC006_ECONOMIC_REVIEW',
        };
        $source=\Prisma\Sif\Service\Cur010HmacEconomics::failureSource($exception);
        error_log('CUR010_UC006_PAY_REVIEW request='.($request??'-').' reason='.$reason.' source='.$source);
        JsonResponse::send(['ok'=>false,'error'=>$reason,'source'=>$source],409);
    } elseif (($hasCur010Context??false)) {
        $errno=$exception instanceof PDOException?(int)($exception->errorInfo[1]??0):0;
        $code=(int)$exception->getCode();
        $status=in_array($code,[401,403,404,409,422,503],true)?$code:503;
        $reason=in_array($exception->getMessage(),['CUR010_CHILD_BINDING_UNVERIFIED','CUR010_LEASE_LOST',
            'CUR010_ORIGINAL_ROOT_MISSING','CUR010_PAY_GATE','CUR010_CHILD_SCOPE','CUR010_UC006_PAY_PAID_DISABLED'],true)?$exception->getMessage():
            match(true) {
                in_array($errno,[1054,1146,1305],true)=>'CUR010_UC006_PAY_SCHEMA',
                in_array($errno,[1044,1045,1142,1143,1227,1370],true)=>'CUR010_UC006_PAY_GRANTS',
                in_array($errno,[1205,1213],true)=>'CUR010_UC006_PAY_LOCK',
                in_array($status,[401,403],true)=>'CUR010_UC006_PAY_ACL',
                $status===409=>'CUR010_UC006_PAY_CONFLICT',
                $status===422=>'CUR010_UC006_PAY_VALIDATION',
                default=>'CUR010_UC006_PAY_UNAVAILABLE',
            };
        $source=\Prisma\Sif\Service\Cur010HmacEconomics::failureSource($exception);
        $safeAction=in_array($action??null,['status','preview','execute','apply_operator_course','academic','communicate','link_preview','link_block'],true)?$action:'-';
        $child=is_int($payload['id_insc']??null)?$payload['id_insc']:0;
        error_log('CUR010_UC006_PAY_FAIL action='.$safeAction.' child='.$child.' http='.$status.' reason='.$reason.' source='.$source.' mysql_errno='.$errno);
        JsonResponse::send(['ok'=>false,'error'=>$reason,'source'=>$source],$status);
    }else JsonResponse::fromThrowable($exception);
}

function assertCancellationRole(
    array $actor,
    array $allowedRoles,
    string $scope
): void {
    $actorRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string =>
            strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowed = array_values(array_filter(array_map(
        static fn (mixed $role): string =>
            strtoupper(trim((string) $role)),
        $allowedRoles
    )));

    if ($allowed === []
        || array_intersect($actorRoles, $allowed) === []
    ) {
        throw SifException::forbidden(
            'Enrollment cancellation ' . $scope
            . ' role is not authorized'
        );
    }
}

function requiredCancellationRequestId(mixed $value): string
{
    $requestId = trim((string) $value);
    if ($requestId === ''
        || strlen($requestId) > 120
        || preg_match('/^[A-Za-z0-9._:-]+$/D', $requestId) !== 1
    ) {
        throw SifException::validation(
            'Invalid enrollment cancellation request id'
        );
    }
    return $requestId;
}

function positiveCancellationInt(
    mixed $value,
    string $message
): int {
    if (!is_numeric($value) || (int) $value <= 0) {
        throw SifException::validation($message);
    }
    return (int) $value;
}

function cancellationReasonCode(mixed $value): string
{
    $reason = strtoupper(trim((string) $value));
    if ($reason === ''
        || strlen($reason) > 80
        || preg_match('/^[A-Z0-9_-]+$/D', $reason) !== 1
    ) {
        throw SifException::validation(
            'Invalid cancellation reason code'
        );
    }
    return $reason;
}

function cancellationCaseResponse(array $case): array
{
    $decode = static function (mixed $value): mixed {
        if ($value === null || $value === '') {
            return null;
        }
        $decoded = json_decode((string) $value, true);
        return is_array($decoded) ? $decoded : null;
    };

    return [
        'request_id' => (string) $case['REQUEST_ID'],
        'enrollment_id' => (int) $case['ENROLLMENT_ID'],
        'state' => (string) $case['STATE'],
        'reason_code' => (string) $case['REASON_CODE'],
        'snapshot' => $decode($case['SNAPSHOT_JSON'] ?? null),
        'decision' => $decode($case['DECISION_JSON'] ?? null),
        'result' => $decode($case['RESULT_JSON'] ?? null),
        'review_reason' => $case['REVIEW_REASON'] ?? null,
        'created_at' => (string) $case['CREATED_AT'],
        'updated_at' => (string) $case['UPDATED_AT'],
        'completed_at' => $case['COMPLETED_AT'] ?? null,
    ];
}
