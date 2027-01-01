<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository;
use Prisma\Sif\Repository\UsocValidationDecisionRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\EnrollmentCancellationEventRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\DiscountSectionIntranetAcl;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\ManualPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualPaymentService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\UsocCaseReconciler;
use Prisma\Sif\Service\UsocEntityInvoiceService;
use Prisma\Sif\Service\UsocEntityPaymentService;
use Prisma\Sif\Service\UsocLifecycleGuardService;
use Prisma\Sif\Service\UsocLifecyclePlanService;
use Prisma\Sif\Service\UsocValidationDecisionService;
use Prisma\Sif\Service\UsocSecretaryLegacyWriter;
use Prisma\Sif\Service\UsocSecretaryValidationService;
use Prisma\Sif\Service\UsocSecretaryNotificationService;
use Prisma\Sif\Service\UsocSecretaryNotificationPlan;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\UsocCancellationExecutionService;
use Prisma\Sif\Service\UsocCancellationExecutionScopeGuard;
use Prisma\Sif\Service\UsocCancellationRecoveryInspector;
use Prisma\Sif\Service\UsocCancellationFiscalCommandBridge;
use Prisma\Sif\Service\RectificationCommandService;
use Prisma\Sif\Service\InternalRectificationScopeResolver;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\AeatRectificationMapper;
use Prisma\Sif\Repository\UsocCourseChangePricingReader;
use Prisma\Sif\Service\UsocCourseChangeCommandService;
use Prisma\Sif\Service\UsocCourseChangePreviewService;
use Prisma\Sif\Service\UsocCourseChangeExecutionPreparationService;
use Prisma\Sif\Service\UsocCourseChangeTargetResolver;
use Prisma\Sif\Service\UsocCourseChangeFundPlanService;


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

$cancellationAttempt = null;
$courseChangeAttempt = null;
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
        (string) ($internalApi['usoc_signed_path'] ?? '/api/usoc/manage.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $usocConfig = $config['usoc'] ?? [];
    $readRoles = (array) ($usocConfig['read_roles'] ?? []);
    $manageRoles = (array) ($usocConfig['manage_roles'] ?? []);

    if (in_array($action, ['execute_cancellation', 'cancellation_execution_status', 'cancellation_recovery_inspection'], true)) {
        $cancellationAudit = (new PaymentAuditContextFactory())->build(
            $config, $actor, [], $action === 'execute_cancellation' ? 'CANCEL_OPERATION' : 'VIEW', 'INTRANET', 'UC086_USOC_CANCELLATION'
        );
        $cancellationAudit['changeset'] = ['scope' => 'USOC_CANCELLATION_PROCESS', 'execution_boundary' => 'INDEPENDENT_COMMITS'];
        $lifecycleRequest = $payload['request_id'] ?? null;
        if (is_string($lifecycleRequest) && preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', trim($lifecycleRequest)) === 1) {
            $cancellationAudit['changeset']['lifecycle_request_id'] = trim($lifecycleRequest);
        }
        $cancellationAttempt = (new PaymentActionGateway($db, new TransactionRunner($db),
            new PaymentActionEventRepository(new UuidGenerator())))->begin($cancellationAudit);
    }

    if (in_array($action, ['course_change_notification_recipient', 'bind_course_change_destination',
        'confirm_course_change_legacy_handoff', 'course_change_fiscal_proposal', 'execute_course_change',
        'course_change_academic_authorization', 'course_change_approve_fiscal', 'course_change_fiscal_approval_status',
        'course_change_execution_status', 'course_change_preview', 'prepare_course_change'], true)) {
        $courseChangeAudit = (new PaymentAuditContextFactory())->build($config, $actor, [],
            $action === 'execute_course_change' ? 'REALLOCATE' : 'VIEW', 'INTRANET', 'UC086_USOC_COURSE_CHANGE');
        $courseChangeAudit['changeset'] = ['scope' => 'USOC_COURSE_CHANGE_PROCESS',
            'operation' => $action, 'execution_boundary' => 'INDEPENDENT_COMMITS'];
        $courseChangeGateway = new PaymentActionGateway($db, new TransactionRunner($db),
            new PaymentActionEventRepository(new UuidGenerator()));
        $courseChangeAttempt = $courseChangeGateway->begin($courseChangeAudit);
        $sendCourseChange = static function (array $result) use ($courseChangeGateway, $courseChangeAttempt): void {
            JsonResponse::send($courseChangeGateway->runStarted($courseChangeAttempt, static fn (): array => $result));
        };
    }

    $cases = new UsocFinancingCaseRepository(new UuidGenerator());

    if (in_array($action, ['view', 'reconcile', 'register_entity_payment'], true)) {
        // Identity comes only from HMAC. Do not copy payment/bank data or caller
        // correlation fields into this multipurpose endpoint's audit context.
        $auditContext = (new PaymentAuditContextFactory())->build(
            $config, $actor, [], match ($action) {
                'view' => 'VIEW', 'reconcile' => 'RECONCILE', default => 'CREATE',
            }, 'INTRANET', $action === 'register_entity_payment' ? 'UC086_USOC_ENTITY' : 'UC086_USOC_CASE'
        );
        $auditContext['changeset'] = ['scope' => 'USOC_FINANCING_CASE', 'operation' => $action];
        // Record only well-formed internal target identifiers. Invalid inputs
        // still reach the audited validation below; never copy their raw text.
        if ($action === 'register_entity_payment') {
            $target = $payload['uuid_entity_invoice'] ?? null;
            if (is_string($target) && preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', trim($target)) === 1) {
                $auditContext['changeset']['uuid_entity_invoice'] = trim($target);
            }
        } else {
            foreach (['id_insc', 'idpag'] as $key) {
                try { $auditContext['changeset'][$key] = positiveInt($payload[$key] ?? null, 'Invalid USOC target'); }
                catch (SifException) { /* The operation records the validation rejection after REQUESTED. */ }
            }
        }
        $gateway = new PaymentActionGateway(
            $db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator())
        );

        if ($action !== 'register_entity_payment') {
            $operation = function (\PDO $db) use ($action, $actor, $readRoles, $manageRoles, $payload, $cases): array {
                assertUsocRole($actor, $action === 'view' ? array_merge($readRoles, $manageRoles) : $manageRoles,
                    $action === 'view' ? 'read' : 'manage');
                $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid USOC inscription ID');
                $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid USOC IDPAG');
                $case = $action === 'view'
                    ? $cases->findByInscriptionAndIdpag($db, $idInsc, $idpag)
                    : (new UsocCaseReconciler($cases))->reconcile($db, $idInsc, $idpag);
                if ($case === null) { throw SifException::conflict('USOC financing case not found'); }
                $result = ['ok' => true, 'case' => $case];
                if ($action === 'view') {
                    $result['capabilities'] = ['read' => true, 'manage' => actorHasUsocRole($actor, $manageRoles)];
                }
                return $result;
            };
            // Reconciliation changes case status and can trigger a promotion
            // postcommit. Both must stay inside the enrollment/edition fence,
            // acquired before the audited transaction opens.
            if ($action === 'reconcile' && getenv('SIF_ENV')==='development'
                && \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) {
                $attempt=$gateway->begin($auditContext);
                try {
                    assertUsocRole($actor,$manageRoles,'manage');
                    $id=positiveInt($payload['id_insc']??null,'Invalid USOC inscription ID');
                    $idpag=positiveInt($payload['idpag']??null,'Invalid USOC IDPAG');
                    $web=ConnectionFactory::makeLegacy($config);
                    $result=\Prisma\Sif\Service\CourseCancellationIngressFence::withCurrentEnrollment($db,$web,$id,$idpag,
                        static function()use($gateway,$attempt,$operation,$db,$config):array {
                            $result=$gateway->runStarted($attempt,$operation);
                            return $result+\Prisma\Sif\Service\NovicePromotionUsocPostcommit::fromConfig($config)->afterCommit($db,$result['case']);
                        });
                } catch (\Throwable $e) {$attempt->fail($e);throw $e;}
            } else {
                $result=$gateway->run($auditContext,$operation);
                if ($action==='reconcile') $result+=\Prisma\Sif\Service\NovicePromotionUsocPostcommit::fromConfig($config)->afterCommit($db,$result['case']);
            }
        } else {
            // Begin before authorization/input validation, then consume this
            // exact attempt inside the payment transaction. No nested gateway.
            $attempt = $gateway->begin($auditContext);
            try {
                assertUsocRole($actor, $manageRoles, 'manage');
                $uuidFactura = trim((string) ($payload['uuid_entity_invoice'] ?? ''));
                $paymentInput = $payload['payment'] ?? null;
                if ($uuidFactura === '' || !is_array($paymentInput)) {
                    throw SifException::validation('Invalid USOC entity payment input');
                }
                $service = new UsocEntityPaymentService(
                    $cases,
                    new ManualPaymentService(
                        new ManualPaymentInvoiceRepository(),
                        new ManualPaymentPayloadBuilder(),
                        new PaymentService(
                            new TransactionRunner($db),
                            new PaymentPayloadValidator(),
                            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
                        )
                    ),
                    new UsocCaseReconciler($cases),
                    novicePostcommit: \Prisma\Sif\Service\NovicePromotionUsocPostcommit::fromConfig($config)
                );
                $result = ['ok' => true, 'payment' => getenv('SIF_ENV')==='development'
                    ? $service->registerFencedEntityInvoice($db, ConnectionFactory::makeLegacy($config),
                        $uuidFactura, $paymentInput, $auditContext, $attempt)
                    : $service->registerByEntityInvoiceUuid($db, $uuidFactura, $paymentInput, $auditContext, $attempt)];
            } catch (\Throwable $exception) {
                $attempt->fail($exception);
                throw $exception;
            }
        }

        JsonResponse::send($result);
        return;
    }

    $discountSectionAuthorization = null;
    if (DiscountSectionIntranetAcl::supports('uc019', $action)) {
        // These four secretary operations use the same live apartats policy
        // as INTRA. This grants no entity invoicing, payment or lifecycle right.
        $discountSectionAuthorization = DiscountSectionIntranetAcl::authorize(
            $config, $actor, 'uc019', $action
        );
    } else {
        assertUsocRole($actor, $manageRoles, 'manage');
    }

    if ($action === 'course_change_notification_recipient') {
        $status=buildUsocCourseChangeCommands($db,$cases)->status((string)$actor['actor_id'],requiredRequestId($payload['request_id'] ?? null));
        $execution=$status['execution'];
        if (($execution['state'] ?? '')!=='REQUESTED' || ($execution['phase'] ?? '')!=='LEGACY_COMPLETED') throw SifException::conflict('Complete academic handoff before selecting notification');
        $web=ConnectionFactory::makeLegacy($config);
        $stmt=$web->prepare('SELECT CORREU FROM inscripcions WHERE ID IN (?,?)');
        $stmt->execute([$execution['id_insc'],$execution['result']['destination_id_insc'] ?? 0]);
        $emails=$stmt->fetchAll(\PDO::FETCH_COLUMN);
        $emails=array_map(static fn($email)=>strtolower(trim((string)$email)),$emails);
        if (count($emails)!==2 || $emails[0]!==$emails[1] || !filter_var($emails[0],FILTER_VALIDATE_EMAIL)) throw SifException::conflict('Course change notification recipient requires review');
        $sendCourseChange(['ok'=>true,'recipient'=>['recipient_type'=>'STUDENT','recipient_hash'=>hash('sha256',$emails[0])]]); return;
    }

    if (in_array($action, ['bind_course_change_destination', 'confirm_course_change_legacy_handoff',
        'course_change_fiscal_proposal', 'execute_course_change', 'course_change_academic_authorization', 'course_change_approve_fiscal', 'course_change_fiscal_approval_status'], true)) {
        $requestId = requiredRequestId($payload['request_id'] ?? null);
        // Every mutating phase belongs to the same authenticated operator.
        $status = buildUsocCourseChangeCommands($db,$cases)->status((string)$actor['actor_id'],$requestId);
        $execution = $status['execution'];
        if (in_array($action,['course_change_approve_fiscal','course_change_fiscal_approval_status'],true)) {
            $sendCourseChange((new \Prisma\Sif\Service\UsocCourseChangeFiscalApprovalService($db,$config))
                ->handle($actor,$execution,$payload,$action==='course_change_fiscal_approval_status'));
            return;
        }
        if ($action === 'course_change_fiscal_proposal') {
            $sendCourseChange(['ok'=>true,'proposal'=>\Prisma\Sif\Service\UsocCourseChangeServiceFactory::create($db,$config,false)
                ->fiscalProposal($db,$requestId,(string)$actor['actor_id'])]);
            return;
        }
        (new \Prisma\Sif\Service\UsocCourseChangeExecutionScopeGuard())->assertAllowed($actor,$usocConfig);
        if ($action === 'course_change_academic_authorization') {
            if ($execution['state'] !== 'REQUESTED' || !in_array($execution['phase'],['REQUESTED','DESTINATION_RESERVED','LEGACY_COMPLETED'],true)) {
                throw SifException::conflict('USOC academic operation requires an active preparation checkpoint');
            }
            $sendCourseChange(['ok'=>true,'academic_authorized'=>true,'request_id'=>$requestId]);
        } elseif ($action === 'bind_course_change_destination') {
            $pricing = $execution['pricing'];
            if (!is_array($pricing)) throw SifException::conflict('USOC frozen target is missing');
            $total = (new UsocCourseChangeTargetResolver())->resolve($pricing)['target_student_total'];
            $marker = $payload['reservation_marker'] ?? null;
            if (!is_string($marker)) throw SifException::validation('Missing USOC reservation marker');
            $destinationId=positiveInt($payload['destination_id_insc']??null,'Invalid USOC destination inscription');
            $destinationIdpag=positiveInt($payload['destination_idpag']??null,'Invalid USOC destination IDPAG');
            $bind=static function(?array $scope=null)use($db,$requestId,$execution,$destinationId,$destinationIdpag,$marker,$total):array {
                if ($scope!==null && (($scope[(int)$execution['id_insc']]['idpag']??null)!==(int)$execution['idpag']
                    || ($scope[$destinationId]['idpag']??null)!==$destinationIdpag))
                    throw SifException::conflict('USOC bound IDPAG differs from native WEB scope');
                return (new \Prisma\Sif\Service\UsocCourseChangeDestinationBindingService(new UsocLifecycleExecutionRepository(new UuidGenerator())))
                    ->bind($db,$requestId,$execution['id_insc'],$execution['idpag'],$destinationId,$destinationIdpag,$marker,$total);
            };
            $result=$bind;
            if ($execution['state']!=='COMPLETED' && getenv('SIF_ENV')==='development'
                && \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) {
                $web=ConnectionFactory::makeLegacy($config);
                $result=static fn():array=>\Prisma\Sif\Service\CourseCancellationIngressFence::withStagedCourseChange(
                    $db,$web,(int)$execution['id_insc'],$destinationId,$bind,true);
            }
            $sendCourseChange(['ok'=>true,'binding'=>$result()]);
        } elseif ($action === 'confirm_course_change_legacy_handoff') {
            $web=ConnectionFactory::makeLegacy($config);
            $confirm=static fn():array=>(new \Prisma\Sif\Service\UsocCourseChangeLegacyHandoffService(new UsocLifecycleExecutionRepository(new UuidGenerator())))
                ->confirm($db,$web,$requestId,(string)$actor['actor_id']);
            if ($execution['state']!=='COMPLETED' && getenv('SIF_ENV')==='development'
                && \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) {
                $destinationId=positiveInt($execution['result']['destination_id_insc']??null,'Missing USOC bound destination');
                $result=\Prisma\Sif\Service\CourseCancellationIngressFence::withStagedCourseChange(
                    $db,$web,(int)$execution['id_insc'],$destinationId,$confirm,true);
            } else $result=$confirm();
            $sendCourseChange(['ok'=>true,'handoff'=>$result]);
        } else {
            if (!is_array($payload['input'] ?? null)) throw SifException::validation('Missing USOC execution input');
            $destinationId=positiveInt($payload['destination_id_insc']??null,'Invalid USOC destination inscription');
            $execute=static function()use($db,$config,$execution,$requestId,$actor,$destinationId,$payload,$courseChangeAudit,$courseChangeAttempt):array {
                // Revalidate the actual WEB handoff under the continuous
                // source/destination fence. COMPLETED replay is read only.
                if ($execution['state']==='REQUESTED' && ($execution['phase']??'')==='LEGACY_COMPLETED') {
                    (new \Prisma\Sif\Service\UsocCourseChangeLegacyHandoffService(new UsocLifecycleExecutionRepository(new UuidGenerator())))
                        ->confirm($db,ConnectionFactory::makeLegacy($config),$requestId,(string)$actor['actor_id']);
                }
                return \Prisma\Sif\Service\UsocCourseChangeServiceFactory::create($db,$config,true)
                    ->execute($db,$execution['id_insc'],$execution['idpag'],$requestId,(string)$actor['actor_id'],(array)$actor['roles'],
                        $destinationId,$payload['input'],$courseChangeAudit,$courseChangeAttempt);
            };
            if ($execution['state']!=='COMPLETED' && getenv('SIF_ENV')==='development'
                && \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) {
                $web=ConnectionFactory::makeLegacy($config);
                $result=\Prisma\Sif\Service\CourseCancellationIngressFence::withStagedCourseChange(
                    $db,$web,(int)$execution['id_insc'],$destinationId,$execute,true);
            } else $result=$execute();
            JsonResponse::send(['ok'=>true,'execution'=>$result]);
        }
        return;
    }

    if ($action === 'course_change_execution_status') {
        $requestId = requiredRequestId($payload['request_id'] ?? null);
        $status=buildUsocCourseChangeCommands($db, $cases)->status((string)$actor['actor_id'],$requestId);
        $status['execution']['capabilities']=\Prisma\Sif\Service\UsocCourseChangeCapabilities::forActor($actor,$config,$status['execution']);
        $sendCourseChange($status);
        return;
    }

    if (in_array($action, ['course_change_preview', 'prepare_course_change'], true)) {
        $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid USOC inscription ID');
        $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid USOC IDPAG');
        if (!is_array($payload['target'] ?? null)) {
            throw SifException::validation('Invalid USOC course change target');
        }
        $target = UsocCourseChangePricingReader::targetRequest($payload['target']);
        $web = ConnectionFactory::makeLegacy($config);
        $intranet = $target['change_number'] === 4 ? ConnectionFactory::makeLegacyIntranet($config) : null;
        $commands = buildUsocCourseChangeCommands($db, $cases);
        if ($action === 'course_change_preview') {
            $sendCourseChange($commands->preview($web, $intranet, $idInsc, $idpag, $target));
        } else {
            if (!is_string($payload['expected_pricing_fingerprint'] ?? null)) {
                throw SifException::validation('Missing USOC preview pricing fingerprint');
            }
            $prepare=static fn():array=>$commands->prepare(
                $web,$intranet,$idInsc,$idpag,
                requiredRequestId($payload['request_id']??null),(string)$actor['actor_id'],
                (array)$actor['roles'],$target,$payload['expected_pricing_fingerprint']);
            $sendCourseChange(\Prisma\Sif\Service\CourseCancellationIngressFence::withCurrentEnrollment(
                $db,$web,$idInsc,$idpag,$prepare));
        }
        return;
    }

    if ($action === 'lifecycle_guard') {
        $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid USOC inscription ID');
        $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid USOC IDPAG');
        $operation = strtolower(trim((string) ($payload['operation'] ?? '')));
        if (!in_array($operation, ['course_change', 'cancellation'], true)) {
            throw SifException::validation('Invalid USOC lifecycle operation');
        }

        JsonResponse::send([
            'ok' => true,
            'guard' => (new UsocLifecycleGuardService($cases))->check(
                $db,
                $idInsc,
                $idpag,
                $operation
            ),
        ]);
        return;
    }

    if ($action === 'lifecycle_plan') {
        $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid USOC inscription ID');
        $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid USOC IDPAG');
        $operation = strtolower(trim((string) ($payload['operation'] ?? '')));
        if (!in_array($operation, ['course_change', 'cancellation'], true)) {
            throw SifException::validation('Invalid USOC lifecycle operation');
        }

        $guard = new UsocLifecycleGuardService($cases);
        JsonResponse::send([
            'ok' => true,
            'plan' => (new UsocLifecyclePlanService($cases, $guard))->plan(
                $db,
                $idInsc,
                $idpag,
                $operation
            ),
        ]);
        return;
    }

    if (in_array($action, ['secretary_validation_list', 'secretary_payment_access', 'secretary_validation_preview', 'secretary_validation_apply'], true)) {
        // A source-controlled implementation is not an authorization to
        // mutate DEV/TEST/PROD. Real cutover remains explicitly gated.
        if (!(($config['env'] ?? null)==='development' && getenv('SIF_ENV')==='development'
            && getenv('SIF_UC019_SECRETARIA_DEV_ENABLED')==='1')
            && !(\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('USOC',$config)
                && \Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER))) {
            throw SifException::unavailable('UC-019 secretary validation is not enabled');
        }
        $legacyDb = ConnectionFactory::makeLegacy($config);
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'sif');
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($legacyDb,'web');
        $secretary = new UsocSecretaryValidationService(
            new UsocValidationDecisionService(
                new UsocValidationDecisionRepository(new UuidGenerator())
            ),
            new UsocSecretaryLegacyWriter(),
            new UsocSecretaryNotificationService(
                new NotificationOutboxRepository(new UuidGenerator()),
                new UsocSecretaryNotificationPlan()
            )
        );
        if ($action === 'secretary_validation_list') {
            $afterId = $payload['after_id'] ?? 0;
            if (!is_int($afterId) || $afterId < 0 || $afterId > 999999999999) {
                throw SifException::validation('Invalid USOC queue cursor');
            }
            JsonResponse::send(['ok' => true, 'queue' => $secretary->pending($legacyDb, $afterId)]);
            return;
        }
        $idInsc = $payload['id_insc'] ?? null;
        if (!is_int($idInsc) || $idInsc < 1 || $idInsc > 999999999999) {
            throw SifException::validation('Invalid canonical USOC enrollment ID');
        }
        if ($action === 'secretary_payment_access') {
            // This HMAC request already has the authorized actor/roles and its
            // own internal API audit/nonce. No mail, invoice or bank intent.
            JsonResponse::send(['ok' => true, 'access' =>
                (new \Prisma\Sif\Service\UsocSecretaryPaymentAccessService())->create($db, $legacyDb, $idInsc)]);
            return;
        }
        if ($action === 'secretary_validation_preview') {
            JsonResponse::send([
                'ok' => true,
                'enrollment' => $secretary->preview($db, $legacyDb, $idInsc),
            ]);
            return;
        }
        // Never escalate the shared SIF_LEGACY_DB read-only account.
        // This additional WEB credential may update only VALID_DESC in DEV.
        $writerDb = ConnectionFactory::makeUsocSecretaryWriter($config);
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($writerDb,'web');
        JsonResponse::send([
            'ok' => true,
            'decision' => \Prisma\Sif\Service\CourseCancellationIngressFence::withPendingEnrollment(
                $db,$legacyDb,$idInsc,static fn():array=>$secretary->decide(
                $db, $legacyDb, $writerDb,
                requiredRequestId($payload['request_id'] ?? null),
                $idInsc,
                desiredValidDesc($payload['desired_valid_desc'] ?? null),
                (string) ($actor['actor_id'] ?? ''),
                $discountSectionAuthorization->currentRoles()
            )),
        ]);
        return;
    }

    if ($action === 'begin_validation_decision') {
        $legacyDb = ConnectionFactory::makeLegacy($config);
        $service = new UsocValidationDecisionService(
            new UsocValidationDecisionRepository(new UuidGenerator())
        );

        $idInsc=positiveInt($payload['id_insc']??null,'Invalid USOC inscription ID');
        JsonResponse::send([
            'ok' => true,
            'decision' => \Prisma\Sif\Service\CourseCancellationIngressFence::withPendingEnrollment(
                $db,$legacyDb,$idInsc,static fn():array=>$service->begin(
                $db,
                $legacyDb,
                requiredRequestId($payload['request_id'] ?? null),
                $idInsc,
                desiredValidDesc($payload['desired_valid_desc'] ?? null),
                (string) ($actor['actor_id'] ?? ''),
                (array) ($actor['roles'] ?? [])
            )),
        ]);
        return;
    }

    if ($action === 'complete_validation_decision') {
        $legacyDb = ConnectionFactory::makeLegacy($config);
        $service = new UsocValidationDecisionService(
            new UsocValidationDecisionRepository(new UuidGenerator())
        );

        $requestId=requiredRequestId($payload['request_id']??null);
        $actorId=(string)($actor['actor_id']??'');
        $complete=static fn():array=>$service->complete($db,$legacyDb,$requestId,$actorId);
        if(getenv('SIF_ENV')==='development' && \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) {
            $prior=(new UsocValidationDecisionRepository(new UuidGenerator()))->findByRequestId($db,$requestId);
            if($prior===null || (string)$prior['ACTOR_ID']!==$actorId)
                throw SifException::conflict('USOC validation decision not found for actor');
            $result=\Prisma\Sif\Service\CourseCancellationIngressFence::withPendingEnrollment($db,$legacyDb,(int)$prior['ID_INSC'],$complete);
        } else $result=$complete();
        JsonResponse::send(['ok'=>true,'decision'=>$result]);
        return;
    }

    if ($action === 'cancellation_execution_status') {
        $requestId = requiredRequestId($payload['request_id'] ?? null);
        $execution = (new UsocLifecycleExecutionRepository(new UuidGenerator()))
            ->findByRequestId($db, $requestId);

        if ($execution === null) {
            $readResult = (new PaymentActionGateway($db, new TransactionRunner($db),
                new PaymentActionEventRepository(new UuidGenerator())))->runStarted($cancellationAttempt,
                    static fn (): array => ['ok'=>true,'resolution'=>'NOT_FOUND','request_id'=>$requestId,'execution'=>null]);
            JsonResponse::send($readResult);
            return;
        }
        if ((string) $execution['ACTOR_ID'] !== (string) ($actor['actor_id'] ?? '')) {
            throw SifException::forbidden('USOC cancellation execution belongs to another actor');
        }

        if (strtoupper((string)$execution['OPERATION'])!=='CANCELLATION') throw SifException::conflict('Request belongs to another lifecycle operation');
        $readResult = (new PaymentActionGateway($db, new TransactionRunner($db),
            new PaymentActionEventRepository(new UuidGenerator())))->runStarted($cancellationAttempt, static fn (): array => [
            'ok' => true,
            'execution' => $execution,
        ]);
        JsonResponse::send($readResult);
        return;
    }

    // Authenticated and authorized READ-ONLY fiscal/economic recovery check.
    // Never trust an unscoped request ID: preserve the same actor ownership
    // guard as cancellation_execution_status. No sensitive ledger amounts or
    // bank identifiers are returned by the inspector.
    if ($action === 'cancellation_recovery_inspection') {
        $requestId = requiredRequestId($payload['request_id'] ?? null);
        $execution = (new UsocLifecycleExecutionRepository(new UuidGenerator()))
            ->findByRequestId($db, $requestId);
        if ($execution === null) {
            throw SifException::conflict('USOC cancellation execution not found');
        }
        if ((string) $execution['ACTOR_ID'] !== (string) ($actor['actor_id'] ?? '')) {
            throw SifException::forbidden('USOC cancellation execution belongs to another actor');
        }

        $readResult = (new PaymentActionGateway($db, new TransactionRunner($db),
            new PaymentActionEventRepository(new UuidGenerator())))->runStarted($cancellationAttempt, static fn (): array => [
            'ok' => true,
            'inspection' => (new UsocCancellationRecoveryInspector())
                ->inspect($db, $requestId),
        ]);
        JsonResponse::send($readResult);
        return;
    }

    if (in_array($action, ['execute_cancellation', 'cancellation_fiscal_proposal','cancellation_approval_status','cancellation_approve_fiscal'], true)) {
        $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid USOC inscription ID');
        $idpag = positiveInt($payload['idpag'] ?? null, 'Invalid USOC IDPAG');
        $input = $payload['input'] ?? null;
        if (!is_array($input)) {
            throw SifException::validation('Invalid USOC cancellation execution input');
        }

        if ($action === 'execute_cancellation') {
            (new UsocCancellationExecutionScopeGuard())->assertAllowed(
                $actor,
                (array) $usocConfig,
                $input
            );
        }

        $paymentService = new PaymentService(
            new TransactionRunner($db),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
        );
        $guard = new UsocLifecycleGuardService($cases);

        // UC-005 is an independent fiscal security boundary. An actor
        // authorized for USOC management is NOT automatically authorized to
        // issue rectifying invoices. Refuse RECTIFY when UC-005 is disabled.
        $rectificationBridge = null;
        $wantsFiscal = $action === 'execute_cancellation' && (
            strtoupper(trim((string) ($input['student']['fiscal_action'] ?? ''))) === 'RECTIFY'
            || strtoupper(trim((string) ($input['entity']['fiscal_action'] ?? ''))) === 'RECTIFY'
        );
        if ($wantsFiscal) {
            $fiscalConfig = (array) ($config['rectification'] ?? []);
            if (($fiscalConfig['enabled'] ?? false) !== true) {
                throw SifException::forbidden('UC-005 fiscal rectification is disabled');
            }
            $fiscalScope = new InternalRectificationScopeResolver(
                (array) ($fiscalConfig['write_roles'] ?? [])
            );
            $fiscalScope->resolve($actor);
            $fiscalInvoices = new ManualPaymentInvoiceRepository();
            $fiscalBuilder = new ManualRectificationPayloadBuilder();
            $issuer = (array) ($config['issuer'] ?? []);
            $aeat = (array) ($config['aeat'] ?? []);
            $environment = strtoupper(trim((string) ($config['env'] ?? 'local')));
            $mapper = new AeatRectificationMapper(
                $fiscalInvoices,
                (string) ($issuer['nif'] ?? ''),
                (string) ($issuer['name'] ?? ''),
                [
                    'system_name' => (string) ($aeat['system_name'] ?? ''),
                    'system_id' => (string) ($aeat['system_id'] ?? ''),
                    'system_version' => (string) ($aeat['system_version'] ?? ''),
                    'installation_id' => (string) ($aeat['installation_id'] ?? ''),
                ],
                in_array(
                    $environment,
                    ['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION'],
                    true
                )
            );
            $documents = (array) ($config['documents'] ?? []);
            $rectificationBridge = new UsocCancellationFiscalCommandBridge(
                new RectificationCommandService(
                    $db,
                    $fiscalInvoices,
                    $fiscalBuilder,
                    new ManualRectificationService(
                        $fiscalInvoices,
                        new RectificationRepository(),
                        $fiscalBuilder,
                        buildInvoiceService($db)
                    ),
                    new FiscalCorrectionDecisionGuard(),
                    new PayloadIdempotencyValidator(),
                    new SifAuditEventRepository(new UuidGenerator()),
                    new OperationalEventRepository(new UuidGenerator()),
                    (string) ($config['env'] ?? 'unknown'),
                    $mapper,
                    new DocumentJobRepository(new UuidGenerator()),
                    (string) ($documents['generator_version'] ?? 'invoice-documents-v1')
                ),
                $fiscalScope
            );
        }

        $service = new UsocCancellationExecutionService(
            new UsocLifecyclePlanService($cases, $guard),
            new UsocLifecycleExecutionRepository(new UuidGenerator()),
            new ManualRectificationService(
                new ManualPaymentInvoiceRepository(),
                new RectificationRepository(),
                new ManualRectificationPayloadBuilder(),
                buildInvoiceService($db)
            ),
            new ManualRefundService(
                new ManualPaymentInvoiceRepository(),
                new ManualRefundPayloadBuilder(),
                $paymentService
            ),
            new OperationalEventRepository(new UuidGenerator()),
            new EnrollmentCancellationEventRepository(new UuidGenerator()),
            null,
            null,
            $rectificationBridge
        );

        if (in_array($action,['cancellation_approval_status','cancellation_approve_fiscal'],true)) {
            $proposal=$service->fiscalProposal($db,$idInsc,$idpag,requiredRequestId($payload['request_id']??null),
                (string)$actor['actor_id'],$input);
            JsonResponse::send((new \Prisma\Sif\Service\UsocCourseChangeFiscalApprovalService($db,$config))
                ->cancellation($actor,$proposal,$payload,$input['reason_code'],$action==='cancellation_approval_status'));
            return;
        }
        if ($action === 'cancellation_fiscal_proposal') {
            JsonResponse::send([
                'ok' => true,
                'proposal' => $service->fiscalProposal(
                    $db,
                    $idInsc,
                    $idpag,
                    requiredRequestId($payload['request_id'] ?? null),
                    (string) ($actor['actor_id'] ?? ''),
                    $input
                ),
            ]);
            return;
        }

        $execute=static fn():array=>$service->execute(
            $db,$idInsc,$idpag,requiredRequestId($payload['request_id']??null),
            (string)($actor['actor_id']??''),(array)($actor['roles']??[]),$input,$cancellationAudit,$cancellationAttempt
        );
        $execution=$execute;
        if (in_array(getenv('SIF_ENV'),['development','preproduction'],true) && \Prisma\Sif\Service\ManualLinkedRuntime::fenceRequested()) {
            // A terminal replay is validated again by the canonical owner;
            // it does not initiate fiscal or academic effects on a closed row.
            $prior=(new UsocLifecycleExecutionRepository(new UuidGenerator()))
                ->findByRequestId($db,requiredRequestId($payload['request_id']??null));
            if (($prior['STATE']??null)!=='COMPLETED') {
                $web=ConnectionFactory::makeLegacy($config);
                $execution=static fn():array=>\Prisma\Sif\Service\CourseCancellationIngressFence::withCurrentEnrollment(
                    $db,$web,$idInsc,$idpag,$execute);
            }
        }
        JsonResponse::send(['ok'=>true,'execution'=>$execution()]);
        return;
    }

    if ($action === 'issue_entity_invoice') {
        $input = $payload['input'] ?? null;
        if (!is_array($input)) {
            throw SifException::validation('Invalid USOC entity invoice input');
        }

        $input['created_by'] = (string) ($actor['actor_id'] ?? '');
        $input['correlation_id'] = (string) ($actor['request_id'] ?? '');

        $legacyDb = ConnectionFactory::makeLegacy($config);
        $invoiceService = buildInvoiceService($db);
        $service = new UsocEntityInvoiceService(
            new LegacyUsocSnapshotRepository(),
            new LegacyUsocInvoicePayloadBuilder(),
            $invoiceService,
            new UsocStudentInvoiceLinkRepository(),
            $cases
        );

        JsonResponse::send([
            'ok' => true,
            'invoice' => $service->issueEntityFromExplicitInput($db, $legacyDb, $input),
        ]);
        return;
    }

    throw SifException::validation('Unknown USOC action');
} catch (\Throwable $exception) {
    $cancellationAttempt?->fail($exception);
    $courseChangeAttempt?->fail($exception);
    JsonResponse::fromThrowable($exception);
}

function actorHasUsocRole(array $actor, array $allowedRoles): bool
{
    $actorRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowed = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        $allowedRoles
    )));

    return $allowed !== [] && array_intersect($actorRoles, $allowed) !== [];
}

function assertUsocRole(array $actor, array $allowedRoles, string $scope): void
{
    $actorRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowed = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        $allowedRoles
    )));

    if (!actorHasUsocRole($actor, $allowedRoles)) {
        throw SifException::forbidden('USOC ' . $scope . ' role is not authorized');
    }
}

function desiredValidDesc(mixed $value): int
{
    if (!is_numeric($value) || !in_array((int) $value, [1, 2], true)) {
        throw SifException::validation('Invalid desired USOC validation decision');
    }

    return (int) $value;
}

function requiredRequestId(mixed $value): string
{
    if (!is_string($value)) throw SifException::validation('Invalid USOC request id');
    $requestId = trim((string) $value);
    if (
        $requestId === ''
        || strlen($requestId) > 120
        || preg_match('/^[A-Za-z0-9._:-]+$/D', $requestId) !== 1
    ) {
        throw SifException::validation('Invalid USOC validation request id');
    }

    return $requestId;
}

function positiveInt(mixed $value, string $message): int
{
    if (!is_int($value) && !is_string($value)) {
        throw SifException::validation($message);
    }
    $literal = (string) $value;
    if (preg_match('/^[1-9][0-9]{0,17}$/D', $literal) !== 1) {
        throw SifException::validation($message);
    }
    $id = filter_var($literal, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($id === false) {
        throw SifException::validation($message);
    }
    return $id;
}

function buildInvoiceService(\PDO $db): InvoiceService
{
    return new InvoiceService(
        new TransactionRunner($db),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
    );
}

function buildUsocCourseChangeCommands(\PDO $db, UsocFinancingCaseRepository $cases): UsocCourseChangeCommandService
{
    $executions = new UsocLifecycleExecutionRepository(new UuidGenerator());
    $previews = new UsocCourseChangePreviewService(
        new UsocLifecyclePlanService($cases, new UsocLifecycleGuardService($cases)),
        new UsocCourseChangeTargetResolver(), new UsocCourseChangeFundPlanService()
    );
    return new UsocCourseChangeCommandService(
        $db, new UsocCourseChangePricingReader(), $cases, $executions, $previews,
        new UsocCourseChangeExecutionPreparationService($previews, $executions)
    );
}
