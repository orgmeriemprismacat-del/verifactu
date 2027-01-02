<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\EnrollmentDirectChargeMethodReader;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\StudentEconomicReadRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalStudentEconomicScopeResolver;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Service\StudentConsultationSectionAcl;
use Prisma\Sif\Service\StudentEconomicReadGateway;
use Prisma\Sif\Service\StudentEconomicReadService;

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

$panelRead = false;
$panelStage = 'CONFIG';
try {
    $candidate=json_decode($rawBody,true);
    if (is_array($candidate)&&in_array($candidate['action']??null,['manual_invoice_discovery_access','manual_workspace_family_history','manual_invoice_specialists','manual_invoice_original_pricing','manual_linked_settlement_preview','manual_course_payment_invitation'],true))
        $sifSharedDevOwner='MANUAL_WORKSPACE';
    $panelRead = in_array($_SERVER['HTTP_HOST'] ?? '', ['pay-dev.prisma.cat','pay-dev.prisma.cat:443'],true)
        && is_array($candidate) && (in_array($candidate['action'] ?? null,['novice_promotion_summary','student_consultation_summary','student_consultation_documents','student_consultation_balances','student_consultation_family_history','student_consultation_payment_method_search','uc071_consultation_direct_charge','uc071_consultation_payment_methods'],true)
            || (!array_key_exists('action',$candidate) && isset($candidate['id_insc'])));
    unset($candidate);
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $panelStage = 'SIF_DB';
    $sifDb = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $signedPath = (string) (
        $internalApi['student_economics_signed_path']
        ?? '/api/students/economics.php'
    );
    $authenticator = new InternalApiAuthenticator(
        $sifDb,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    );

    $panelStage = 'HMAC';
    $actor = $authenticator->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        $signedPath
    );

    $panelStage = 'INPUT';
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }
    $courseChange = array_key_exists('uc071',$payload);
    if ($courseChange && (($payload['action']??null)!=='student_consultation_summary' || $payload['uc071'] !== true))
        throw SifException::validation('Invalid UC071 scope');

    if (($config['env']??null)==='development' && in_array($payload['action']??null,[
        'manual_invoice_discovery_access','manual_workspace_family_history','manual_invoice_specialists',
        'manual_invoice_original_pricing','manual_linked_settlement_preview','manual_course_payment_invitation'
    ],true)) {
        $config=\Prisma\Sif\Service\ManualWorkspaceSectionAcl::configure($config,$sifDb,$actor);
        if($payload['action']==='manual_workspace_family_history')$payload['action']='enrollment_family_history';
    }

    // UC111: the existing student detail read, not the secretary decision
    // owner. HMAC and FULL scope precede every read of promotion amounts.
    if (($payload['action'] ?? null) === 'novice_promotion_summary') {
        if (($config['env'] ?? null) !== 'development') {
            throw SifException::forbidden('Novice student summary is DEV only');
        }
        if (array_diff(array_keys($payload), ['action','id_insc','dni']) !== []
            || !is_int($payload['id_insc'] ?? null) || $payload['id_insc'] < 1 || $payload['id_insc'] > 2147483647
            || !is_string($payload['dni'] ?? null) || preg_match('/^[A-Za-z0-9. _-]{3,30}$/D', $payload['dni']) !== 1) {
            throw SifException::validation('Invalid novice student summary request');
        }
        $panelStage = 'PROMOTION_AUTHORIZATION';
        StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)->resolveFull($actor);
        $panelStage = 'WEB_IDENTITY';
        $legacy = ConnectionFactory::makeStudentConsultationReader($config,'web',$actor);
        $query = $legacy->prepare('SELECT DNI FROM inscripcions WHERE ID = ? LIMIT 2');
        $query->execute([$payload['id_insc']]);
        $identities = $query->fetchAll(PDO::FETCH_COLUMN);
        $normalize = static fn(string $identity): string => strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($identity)));
        $identity = $normalize($payload['dni']);
        // Never infer identity from a partial list or query a different
        // commercial party when an academic correction is not reconciled.
        if (count($identities) !== 1 || !is_string($identities[0])
            || strlen($identity) < 3 || $normalize($identities[0]) !== $identity) {
            throw SifException::conflict('Novice student identity not verified');
        }
        $panelStage = 'PROMOTION_READ';
        $summary = (new \Prisma\Sif\Service\NovicePromotionStudentSummaryService())->byIdentity($sifDb, $identity);
        JsonResponse::send(['ok'=>true,'read_only'=>true,'anchor_enrollment_id'=>$payload['id_insc']] + $summary);
        return;
    }

    // Independent read of each exact WEB enrollment and direct-receipt
    // reconciliation; neither FAC044 write owner nor payment cutover required.
    if (($payload['action']??null)==='student_consultation_balances') {
        if (count($payload)!==3 || !\Prisma\Sif\Service\StudentEnrollmentBalanceRead::validIds($payload['ids']??null)
            || !is_string($payload['dni']??null)||trim($payload['dni'])===''||strlen($payload['dni'])>150)
            throw SifException::validation('Invalid student balance scope');
        $panelStage='BALANCE_AUTHORIZATION';
        StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)->resolveFull($actor);
        $panelStage='BALANCE_WEB_CONNECTION';
        $web=ConnectionFactory::makeStudentConsultationReader($config,'web',$actor);
        $panelStage='BALANCE_READ';
        JsonResponse::send((new \Prisma\Sif\Service\StudentEnrollmentBalanceRead())->read($sifDb,$web,$payload['ids'],$payload['dni']));
        return;
    }

    // Manual invoice discovery needs FULL authorization, not a payment-table scan.
    // No fiscal evidence, financial data, writes or feature activation here.
    if (($payload['action'] ?? null) === 'manual_invoice_discovery_access') {
        if (($config['env'] ?? null) !== 'development') {
            throw SifException::forbidden('Manual invoice discovery is DEV only');
        }
        if (array_keys($payload) !== ['action']) {
            throw SifException::validation('Invalid manual discovery authorization');
        }
        $queryConfig=$config['student_economics'] ?? [];
        (new InternalStudentEconomicScopeResolver(
            (array)($queryConfig['full_read_roles']??[]),
            (array)($queryConfig['minimal_read_roles']??[])
        ))->resolveFull($actor);
        JsonResponse::send(['ok'=>true,'coverage'=>'MANUAL_INVOICE_DISCOVERY_ACCESS']);
        return;
    }

    // #2005: a deliberately narrow, DEV-only batch of positive evidence.
    // Reuse the same signed path, replay protection and server-side economic
    // role resolver. MINIMAL projections must not disclose payment methods.
    $uc071Direct = ($payload['action'] ?? null) === 'uc071_consultation_direct_charge';
    if ($uc071Direct || ($payload['action'] ?? null) === 'direct_charge_methods') {
        if (($config['env'] ?? null) !== 'development') {
            throw SifException::forbidden('Student charge method batch is DEV only');
        }
        $queryConfig = $config['student_economics'] ?? [];
        $panelStage = 'DIRECT_CHARGE_AUTHORIZATION';
        $resolver = $uc071Direct
            ? StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)
            : new InternalStudentEconomicScopeResolver(
                (array) ($queryConfig['full_read_roles'] ?? []),
                (array) ($queryConfig['minimal_read_roles'] ?? [])
            );
        $resolved = $resolver->resolve($actor);
        if (($resolved['student_economic_scope']['projection'] ?? null) !== 'FULL') {
            throw SifException::forbidden('Full student economic read scope required');
        }
        if (count($payload) !== 2 || !is_array($payload['enrollment_ids'] ?? null)
            || $payload['enrollment_ids'] === [] || ($uc071Direct && count($payload['enrollment_ids'])!==1)) {
            throw SifException::validation('Invalid enrollment batch');
        }
        try {
            EnrollmentDirectChargeMethodReader::plan($payload['enrollment_ids']);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::validation('Invalid enrollment batch');
        }
        try {
            $rows = (new EnrollmentDirectChargeMethodReader())->read($sifDb, $payload['enrollment_ids']);
        } catch (\Throwable $exception) {
            error_log('SIF_STUDENT_DIRECT_CHARGE_METHOD_READ_FAIL class=' . get_class($exception));
            JsonResponse::send(['ok' => false, 'error' => 'Charge method evidence unavailable'], 503);
            return;
        }
        JsonResponse::send([
            'ok' => true,
            'coverage' => 'DIRECT_CONFIRMED_ONLY',
            'rows' => $rows,
        ]);
        return;
    }

    // UC071 only: one exact source, one authorized read session and four
    // canonical selectors. A partial response is never complete evidence of absence.
    if (($payload['action'] ?? null) === 'uc071_consultation_payment_methods') {
        if (count($payload)!==2 || !is_int($payload['id_insc']??null)
            || $payload['id_insc']<1 || $payload['id_insc']>2147483647)
            throw SifException::validation('Invalid course change payment scope');
        $panelStage='UC071_METHODS_AUTHORIZATION';
        StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)->resolveFull($actor);
        $panelStage='UC071_METHODS_WEB_CONNECTION';
        $web=ConnectionFactory::makeStudentConsultationReader($config,'web',$actor);
        $panelStage='UC071_METHODS_READ';
        $reader=new \Prisma\Sif\Repository\EnrollmentPaymentMethodSearch();
        // WEB owns enrollments; GESTIO owns original receipts and their
        // historical relation snapshot. Reuse the canonical one-enrollment
        // reader introduced by AL-012, without routing UC071 as a withdrawal.
        $historyDb=null;
        $history=static function()use($config,&$historyDb):\PDO {
            return $historyDb??=ConnectionFactory::makeLegacyHistory($config);
        };
        $id=$payload['id_insc'];
        $methods=[];
        foreach (['TPV','Transferència','Manual','Compensació'] as $method) {
            try {
                $page=$reader->read($sifDb,$web,$method,0,[$id],$history);
                if (!array_key_exists('next_after',$page)||$page['next_after']!==null
                    || !in_array($page['matches']??null,[[],[$id]],true))
                    throw new \RuntimeException('Invalid scoped payment method page');
                $methods[$method]=$page['matches']===[$id]?'MATCH':'NO_MATCH';
            } catch (\DomainException $error) {
                $methods[$method]='REVIEW';
                error_log('SIF_UC071_METHODS method='.$method.' status=REVIEW');
            } catch (\Throwable $error) {
                $methods[$method]='UNAVAILABLE';
                // SQLSTATE and exception class only; never raw SQL, values or identity.
                $code=(string)$error->getCode();
                error_log('SIF_UC071_METHODS method='.$method.' status=UNAVAILABLE class='.get_class($error)
                    .' code='.(preg_match('/^[A-Z0-9]{1,8}$/D',$code)?$code:'-'));
            }
        }
        JsonResponse::send(['ok'=>true,'coverage'=>'UC071_ATTRIBUTED_AND_VERIFIED_LEGACY',
            'id_insc'=>$id,'methods'=>$methods]);
        return;
    }

    if (in_array($payload['action'] ?? null,['payment_method_search','student_consultation_payment_method_search'],true)) {
        if (($config['env'] ?? null) !== 'development') {
            throw SifException::forbidden('Payment method search is DEV only');
        }
        $queryConfig = $config['student_economics'] ?? [];
        $consultationPaymentMethod = $payload['action'] === 'student_consultation_payment_method_search';
        $panelStage = 'PAYMENT_METHOD_AUTHORIZATION';
        $resolver = $consultationPaymentMethod
            ? StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)
            : new InternalStudentEconomicScopeResolver(
                (array) ($queryConfig['full_read_roles'] ?? []),
                (array) ($queryConfig['minimal_read_roles'] ?? [])
            );
        $resolver->resolveFull($actor);
        $cur010Withdrawal = !$consultationPaymentMethod && ($payload['context'] ?? null) === 'CUR010';
        if ($cur010Withdrawal) {
            // Same FULL economic scope as the ordinary CUR010 search AND
            // the actual course-state route ACL. No person-wide or write API.
            if (!in_array($_SERVER['HTTP_HOST']??'',['pay-dev.prisma.cat','pay-dev.prisma.cat:443'],true)
                || in_array('PAYMENT_CHANNEL',(array)($actor['roles']??[]),true))
                throw SifException::forbidden('Course cancellation payment reader DEV only');
            if (count($payload)!==5||($payload['method']??null)!=='AL012_ALL'||($payload['after']??null)!==0
                || !is_array($payload['enrollment_ids']??null)||count($payload['enrollment_ids'])!==1
                || !is_int($payload['enrollment_ids'][0]??null)||$payload['enrollment_ids'][0]<1||$payload['enrollment_ids'][0]>2147483647)
                throw SifException::validation('Invalid course cancellation payment scope');
            (new \Prisma\Sif\Service\PaymentLinkIntranetAcl())->assertCourseStateAllowed(
                ConnectionFactory::makeLegacyIntranet($config),(string)$actor['actor_id']);
        }
        $withdrawal = $cur010Withdrawal || ($consultationPaymentMethod && ($payload['context'] ?? null) === 'AL-012');
        if (count($payload) !== ($withdrawal ? 5 : 4)
            || ($withdrawal && (!is_array($payload['enrollment_ids'] ?? null) || count($payload['enrollment_ids']) !== 1))
            || !is_string($payload['method'] ?? null)
            || !is_int($payload['after'] ?? null) || $payload['after'] < 0
            || $payload['after'] > 2147483647 || !array_key_exists('enrollment_ids',$payload)
            || ($payload['enrollment_ids'] !== null && !is_array($payload['enrollment_ids']))) {
            throw SifException::validation('Invalid payment method search page');
        }
        $panelStage = 'PAYMENT_METHOD_WEB_CONNECTION';
        $paymentReadStage = null;
        try {
            $paymentMethodWeb = $consultationPaymentMethod
                ? ConnectionFactory::makeStudentConsultationReader($config,'web',$actor)
                : ConnectionFactory::makeLegacy($config);
            $panelStage = 'PAYMENT_METHOD_READ';
            if ($withdrawal && $payload['method']==='AL012_ALL') {
                if ($payload['after']!==0 || !is_int($payload['enrollment_ids'][0]??null))
                    throw new \InvalidArgumentException('Invalid withdrawal scope');
                JsonResponse::send(\Prisma\Sif\Service\WithdrawalPaymentMethods::read(
                    $sifDb,$paymentMethodWeb,$payload['enrollment_ids'][0],
                    static fn() => ConnectionFactory::makeLegacyHistory($config),$panelStage));
                return;
            }
            $page = null;
            if ($withdrawal && $payload['after']===0 && is_int($payload['enrollment_ids'][0]??null)
                && in_array($payload['method'],['TPV','Transferència','Manual','Compensació'],true)) {
                $id=$payload['enrollment_ids'][0];
                $panelStage='WITHDRAWAL_DIRECT_RECEIPTS';
                $methods=\Prisma\Sif\Service\StudentEnrollmentBalanceRead::withdrawalMethods($sifDb,$paymentMethodWeb,$id);
                if ($methods!==null) {
                    $selector=\Prisma\Sif\Repository\EnrollmentPaymentMethodSearch::selection($payload['method']);
                    $page=['matches'=>array_intersect($methods,$selector['methods']) ? [$id] : [],'next_after'=>null];
                }
                $panelStage='WITHDRAWAL_METHOD_SEARCH';
            }
            $page ??= (new \Prisma\Sif\Repository\EnrollmentPaymentMethodSearch())->read(
                $sifDb,$paymentMethodWeb,$payload['method'],
                $payload['after'],$payload['enrollment_ids'],
                static fn() => ConnectionFactory::makeLegacyHistory($config),$paymentReadStage);
        } catch (\InvalidArgumentException $error) {
            throw SifException::validation('Invalid payment method search page');
        } catch (\DomainException $error) {
            $reconciliationRef='';
            if ($consultationPaymentMethod && !$withdrawal) {
                $requestId=$_SERVER['HTTP_X_SIF_REQUEST_ID']??'';
                if (is_string($requestId) && preg_match('/^[a-f0-9-]{36}$/Di',$requestId)===1)
                    $reconciliationRef=' ref='.substr(hash('sha256',$requestId),0,16);
            }
            error_log('SIF_PAYMENT_METHOD_SEARCH_RECONCILIATION_REQUIRED stage='.($paymentReadStage??$panelStage).$reconciliationRef);
            JsonResponse::send(['ok'=>false,'error'=>'Payment method provenance requires reconciliation'],409);
            return;
        } catch (\Throwable $error) {
            if ($consultationPaymentMethod) {
                // Preserve the established withdrawal diagnostics. For the
                // modal, pinpoint the failing source in the private PAY log.
                if (!$withdrawal && $paymentReadStage!==null) $panelStage=$paymentReadStage;
                throw $error;
            }
            error_log('SIF_PAYMENT_METHOD_SEARCH_FAIL class=' . get_class($error));
            JsonResponse::send(['ok'=>false,'error'=>'Payment method evidence unavailable'],503);
            return;
        }
        JsonResponse::send(['ok'=>true,'coverage'=>'ATTRIBUTED_AND_VERIFIED_LEGACY']+$page);
        return;
    }

    // #2031: only administrative purchase/academic lineage from canonical SIF
    // records. No amount, fiscal recipient or entitlement is returned.
    $consultationFamily=($payload['action']??null)==='student_consultation_family_history';
    if ($consultationFamily || ($payload['action'] ?? null) === 'enrollment_family_history') {
        if (($config['env'] ?? null) !== 'development') {
            throw SifException::forbidden('Family history evidence is DEV only');
        }
        $queryConfig = $config['student_economics'] ?? [];
        $panelStage='FAMILY_AUTHORIZATION';
        $resolver=$consultationFamily
            ? StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)
            : new InternalStudentEconomicScopeResolver(
                (array) ($queryConfig['full_read_roles'] ?? []),
                (array) ($queryConfig['minimal_read_roles'] ?? []));
        $resolver->resolveFull($actor);
        if (count($payload)!==2 || !is_int($payload['id_insc']??null)
            || $payload['id_insc']<=0 || $payload['id_insc']>2147483647) {
            throw SifException::validation('Invalid family history scope');
        }
        try {
            $panelStage='FAMILY_WEB_CONNECTION';
            $web=$consultationFamily
                ? ConnectionFactory::makeStudentConsultationReader($config,'web',$actor)
                : ConnectionFactory::makeLegacy($config);
            $panelStage='FAMILY_EVIDENCE';
            $evidence=(new \Prisma\Sif\Repository\EnrollmentFamilyHistoryEvidenceReader())->read(
                $web,$sifDb,$payload['id_insc']);
        } catch (\Throwable $error) {
            if ($consultationFamily) throw $error;
            error_log('SIF_ENROLLMENT_FAMILY_HISTORY_FAIL class='.get_class($error));
            JsonResponse::send(['ok'=>false,'error'=>'Family history evidence unavailable'],503);
            return;
        }
        JsonResponse::send(['ok'=>true,'coverage'=>'ENROLLMENT_FAMILY_HISTORY',
            'id_insc'=>$payload['id_insc']]+$evidence);
        return;
    }

    if (($payload['action'] ?? null) === 'manual_invoice_specialists') {
        if (($config['env'] ?? null) !== 'development') {
            \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$sifDb,$actor,'UC004',false);
        }
        $queryConfig=$config['student_economics']??[];
        (new InternalStudentEconomicScopeResolver((array)($queryConfig['full_read_roles']??[]),
            (array)($queryConfig['minimal_read_roles']??[])))->resolveFull($actor);
        if(count($payload)!==2||!is_array($payload['candidates']??null))
            throw SifException::validation('Invalid specialist search');
        try {
            $items=(new \Prisma\Sif\Repository\ManualInvoiceSpecialistReader())->read(
                ConnectionFactory::makeLegacy($config),$sifDb,$payload['candidates']);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid specialist search');
        } catch (\Throwable $error) {
            error_log('SIF_MANUAL_SPECIALIST_READ_FAIL class='.get_class($error));
            JsonResponse::send(['ok'=>false,'error'=>'Specialist evidence requires review'],409);
            return;
        }
        JsonResponse::send(['ok'=>true,'coverage'=>'MANUAL_INVOICE_SPECIALISTS','items'=>$items]);
        return;
    }

    // Manual invoice: original commercial evidence, never authority to
    // register a payment, assign funds or create a fiscal document.
    if (($payload['action'] ?? null) === 'manual_invoice_original_pricing') {
        if (($config['env'] ?? null) !== 'development') {
            \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$sifDb,$actor,'UC004',false);
        }
        $queryConfig=$config['student_economics']??[];
        (new InternalStudentEconomicScopeResolver(
            (array)($queryConfig['full_read_roles']??[]),
            (array)($queryConfig['minimal_read_roles']??[])
        ))->resolveFull($actor);
        if(count($payload)!==2||!is_int($payload['id_insc']??null)
            ||$payload['id_insc']<1||$payload['id_insc']>2147483647)
            throw SifException::validation('Invalid original price anchor');
        try {
            $result=(new \Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader())->read(
                ConnectionFactory::makeLegacy($config),$sifDb,$payload['id_insc']
            );
        } catch (\Throwable $error) {
            // Expected for historical purchases without frozen source or
            // transport/schema failures. Never expose raw data or recalculate.
            error_log('SIF_MANUAL_ORIGINAL_PRICING_READ_REVIEW class='.get_class($error));
            $result=['state'=>'REVIEW','members'=>[],'can_issue_invoice'=>false,'can_register_payment'=>false];
        }
        JsonResponse::send(['ok'=>true,'coverage'=>'MANUAL_INVOICE_ORIGINAL_PRICING',
            'id_insc'=>$payload['id_insc']]+$result);
        return;
    }

    // Linked manual settlement is an advisory inspection only. No UC002,
    // UC004 or UC023 HTTP cutover gate is opened by this action.
    // Explicit read-only invitation. Never return the old bearer checkout
    // token or send an OTP to the operator. PAY owns current eligibility and
    // the browser must still prove access to the authorized payer's email.
    if (($payload['action']??null)==='manual_course_payment_invitation') {
        if(($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development')
            throw SifException::forbidden('Manual OTP invitation is DEV only');
        if(array_keys($payload)!==['action','id_insc','idpag']||!is_int($payload['id_insc'])||$payload['id_insc']<1
            ||!is_int($payload['idpag'])||$payload['idpag']<1)
            throw SifException::validation('Invalid course invitation scope');
        $id=$payload['id_insc'];$idpag=$payload['idpag'];
        $invitationStage='OTP_CONFIGURATION';
        try {
            \Prisma\Sif\Service\PaymentAccessOtpService::assertEnabled();
            $invitationStage='WEB_CONNECTION';
            $reader=ConnectionFactory::makeManualWorkspaceObservationReader($config,'web',$actor);
            $q=$reader->prepare("SELECT ID,IDPAG,TIPUS_INSC, `INSC CURS` AS ACTIVE,A_PAGAR,PAGAMENT,TIPUS_DESC,VALID_DESC
                FROM inscripcions WHERE IDPAG=? AND (`INSC CURS` IS NULL OR `INSC CURS` NOT IN ('C','X') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),'') NOT IN ('','0')) LIMIT 2");
            $q->execute([$idpag]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
            $row=$rows[0]??null;
            if(count($rows)!==1||(int)$row['ID']!==$id||(int)$row['IDPAG']!==$idpag||$row['TIPUS_INSC']!=='I'
                ||!in_array((string)$row['ACTIVE'],['0','1','M'],true)
                ||(string)$row['TIPUS_DESC']==='4'
                ||\Prisma\Sif\Service\ManualLinkedSettlementPolicy::cents((string)$row['A_PAGAR'])
                    <=\Prisma\Sif\Service\ManualLinkedSettlementPolicy::cents((string)$row['PAGAMENT']))
                throw SifException::conflict('Original course is not payable');
            // The current WEB projection is not a fiscal authorization.
            // Verify the exact unbilled first-payment scope before offering a
            // new invitation. A prior invoice or ambiguous balance belongs to
            // its original payment owner, not to this initial invitation.
            $invitationStage='SIF_COVERAGE';
            $settlementReader=new \Prisma\Sif\Repository\ManualLinkedSettlementReader();
            $observed=$settlementReader->read($reader,$sifDb,$id,['mode'=>'NONE']);
            if(($observed['scope']['member_ids']??null)!==[$id]
                ||($observed['scope']['idpag']??null)!==$idpag
                ||($observed['plan']['action']??null)!=='PREINVOICE_CANDIDATE')
                throw SifException::conflict('Original course payment requires existing coverage owner');
            $invitationStage='LINK_OWNER';
            (new \Prisma\Sif\Service\PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($sifDb,$id,$idpag);
            if(\Prisma\Sif\Service\CoursePayerEvents::latest($sifDb,$idpag,'LINK')!==null)
                throw SifException::conflict('Current designated payer invitation must be retrieved in its owner');
            $invitationStage='INVITATION_CODEC';
            $url=\Prisma\Sif\Service\CoursePaymentContinuationLink::nativeUrl($idpag,'development');
        } catch (\Throwable $error) {
            $http=$error instanceof \DomainException?409:($error instanceof SifException
                &&in_array($error->getCode(),[401,403,409,422,503],true)?$error->getCode():503);
            if($invitationStage==='SIF_COVERAGE'&&isset($settlementReader))$invitationStage=$settlementReader->diagnosticPhase();
            $reason=in_array($error->getMessage(),['PAYMENT_OTP_FEATURE_DISABLED','PAYMENT_OTP_SECRET_MISSING','COURSE_INVITATION_UNAVAILABLE','PAY_INVITATION_CODEC_INVALID','PAY_INVITATION_CODEC_UNAVAILABLE'],true)?$error->getMessage():'-';
            $ref=bin2hex(random_bytes(8));
            $cause=$error;
            while(!$cause instanceof \PDOException&&$cause->getPrevious()!==null)$cause=$cause->getPrevious();
            error_log(sprintf('SIF_MANUAL_COURSE_INVITATION ref=%s stage=%s http=%d reason=%s mysql_errno=%d source=%s:%d',
                $ref,$invitationStage,$http,$reason,$cause instanceof \PDOException?(int)($cause->errorInfo[1]??0):0,basename($cause->getFile()),$cause->getLine()));
            JsonResponse::send(['ok'=>false,'code'=>'COURSE_INVITATION_UNAVAILABLE','reference'=>$ref,'stage'=>$invitationStage,'reason'=>$reason],$http);
            return;
        }
        JsonResponse::send(['ok'=>true,'id_insc'=>$id,'idpag'=>$idpag,'url'=>$url,'otp_required'=>true]);
        return;
    }

    if (($payload['action'] ?? null) === 'manual_linked_settlement_preview') {
        if (($config['env'] ?? null)!=='development'||getenv('SIF_ENV')!=='development') {
            \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$sifDb,$actor,'COLLECTION',false);
        }
        $queryConfig=$config['student_economics']??[];
        (new InternalStudentEconomicScopeResolver(
            (array)($queryConfig['full_read_roles']??[]),
            (array)($queryConfig['minimal_read_roles']??[])
        ))->resolveFull($actor);
        if(count($payload)!==3||!is_int($payload['id_insc']??null)
            ||$payload['id_insc']<1||$payload['id_insc']>2147483647||!is_array($payload['collection']??null))
            throw SifException::validation('Invalid linked settlement request');
        try {
            $collection=\Prisma\Sif\Service\ManualLinkedSettlementPolicy::request($payload['collection']);
        } catch (\DomainException $error) {
            $ref=bin2hex(random_bytes(8));
            error_log('SIF_MANUAL_LINKED_SETTLEMENT ref='.$ref.' stage=INPUT http=422 reason=INVALID_COLLECTION');
            JsonResponse::send(['ok'=>false,'code'=>'LINKED_SETTLEMENT_INVALID','reference'=>$ref,'reason'=>'INVALID_COLLECTION','stage'=>'INPUT'],422);
            return;
        }
        $settlementStage='WEB_CONNECTION';
        $settlementReader=new \Prisma\Sif\Repository\ManualLinkedSettlementReader();
        try {
            $legacyDb=($config['env']??null)==='development'
                ? ConnectionFactory::makeManualWorkspaceObservationReader($config,'web',$actor)
                : ConnectionFactory::makeLegacy($config);
            $settlementStage='OBSERVATION';
            $observed=$settlementReader->read($legacyDb,$sifDb,$payload['id_insc'],$collection);
            // The candidate is returned to the signed INTRANET server only;
            // it cannot write until the separate explicit UC002 command.
            $settlementStage='CANDIDATE';
            $candidate=(new \Prisma\Sif\Service\ManualLinkedCollectionCommand())->candidate(
                $sifDb,$config,$actor,$observed,$collection);
        } catch (\Throwable $error) {
            // A domain conflict is not a DB outage; both remain fail-closed.
            $status=$error instanceof \DomainException?409:($error instanceof SifException
                &&in_array($error->getCode(),[401,403,409,422,503],true)?$error->getCode():503);
            $code=$status===409?'LINKED_SETTLEMENT_REVIEW':($status===422?'LINKED_SETTLEMENT_INVALID':'LINKED_SETTLEMENT_UNAVAILABLE');
            $reason=$error instanceof \DomainException?match($error->getMessage()){
                'Receipt requires reconciliation','Receipt ownership not verified'=>'RECEIPT_SCOPE_REVIEW',
                'Declared amount differs from existing receipt'=>'RECEIPT_AMOUNT_MISMATCH',
                'Declared date differs from existing receipt'=>'RECEIPT_DATE_MISMATCH',
                'Purchase changed during observation','Anchor changed'=>'PURCHASE_CHANGED',
                default=>'REVIEW',
            }:'-';
            if($settlementStage==='OBSERVATION')$settlementStage=$settlementReader->diagnosticPhase();
            $ref=bin2hex(random_bytes(8));
            $cause=$error;
            while(!$cause instanceof \PDOException&&$cause->getPrevious()!==null)$cause=$cause->getPrevious();
            $source=basename($cause->getFile());
            if(!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$source))$source='-';
            $errno=$cause instanceof \PDOException?(int)($cause->errorInfo[1]??0):0;
            error_log(sprintf('SIF_MANUAL_LINKED_SETTLEMENT ref=%s stage=%s http=%d reason=%s class=%s mysql_errno=%d source=%s:%d',
                $ref,$settlementStage,$status,$reason,get_class($cause),$errno,$source,$cause->getLine()));
            JsonResponse::send(['ok'=>false,'code'=>$code,'reference'=>$ref,'reason'=>$reason,'stage'=>$settlementStage,
                'error'=>$status===409?'Linked settlement requires reconciliation':'Linked settlement unavailable'],$status);
            return;
        }
        JsonResponse::send(['ok'=>true,'coverage'=>'MANUAL_LINKED_SETTLEMENT_PREVIEW',
            'id_insc'=>$payload['id_insc'],'execution_candidate'=>$candidate]+$observed);
        return;
    }

    if (($payload['action'] ?? null) === 'gift_redemption_evidence') {
        if (($config['env'] ?? null) !== 'development') {
            throw SifException::forbidden('Gift redemption evidence is DEV only');
        }
        $queryConfig = $config['student_economics'] ?? [];
        $resolved = (new InternalStudentEconomicScopeResolver(
            (array) ($queryConfig['full_read_roles'] ?? []),
            (array) ($queryConfig['minimal_read_roles'] ?? [])
        ))->resolve($actor);
        if (($resolved['student_economic_scope']['projection'] ?? null) !== 'FULL') {
            throw SifException::forbidden('Full student economic read scope required');
        }
        if (count($payload) !== 3 || !is_int($payload['id_insc'] ?? null) || $payload['id_insc'] <= 0
            || !array_key_exists('gift_id', $payload)
            || ($payload['gift_id'] !== null && (!is_int($payload['gift_id']) || $payload['gift_id'] <= 0))) {
            throw SifException::validation('Invalid gift evidence scope');
        }
        try {
            $state = (new \Prisma\Sif\Repository\GiftRedemptionEvidenceReader())->read(
                ConnectionFactory::makeLegacy($config), $sifDb, $payload['id_insc'], $payload['gift_id']);
        } catch (\Throwable $error) {
            error_log('SIF_GIFT_EVIDENCE_READ_FAIL class=' . get_class($error));
            JsonResponse::send(['ok' => false, 'error' => 'Gift evidence unavailable'], 503);
            return;
        }
        JsonResponse::send(['ok' => true, 'coverage' => 'GIFT_REDEMPTION_EVIDENCE',
            'id_insc' => $payload['id_insc'], 'gift_id' => $payload['gift_id'], 'state' => $state]);
        return;
    }

    $consultationDocuments=($payload['action']??null)==='student_consultation_documents';
    $documentsOnly=$consultationDocuments||($payload['action']??null)==='selected_enrollment_documents';
    if ($documentsOnly && (($config['env']??null)!=='development'
        || array_diff(array_keys($payload),['action','id_insc','correlation_id'])!==[]
        || !is_int($payload['id_insc']??null)||$payload['id_insc']<1||$payload['id_insc']>2147483647
        || (isset($payload['correlation_id'])&&!is_string($payload['correlation_id'])))) {
        throw SifException::validation('Invalid selected enrollment documents request');
    }
    $consultationSummary = ($payload['action'] ?? null) === 'student_consultation_summary';
    if ($consultationSummary && (($config['env']??null)!=='development'
        || array_diff(array_keys($payload),['action','id_insc','correlation_id','uc071'])!==[]
        || !is_int($payload['id_insc']??null) || $payload['id_insc']<1 || $payload['id_insc']>2147483647)) {
        throw SifException::validation('Invalid student consultation summary request');
    }
    $idInsc = $payload['id_insc'] ?? null;
    if (!is_numeric($idInsc) || (int) $idInsc <= 0) {
        throw SifException::validation('Invalid enrollment id');
    }

    $correlationValue = $payload['correlation_id'] ?? '';
    if (!is_string($correlationValue)) {
        throw SifException::validation('Invalid correlation ID');
    }
    $correlationId = trim($correlationValue);
    // Correlation IDs are bounded UTF-8. Do not make a read depend on an
    // optional PHP mbstring extension (including an empty correlation ID).
    $correlationLength = preg_match_all('/./us', $correlationId);
    if ($correlationLength === false) {
        throw SifException::validation('Invalid correlation ID encoding');
    }
    if ($correlationLength > 120) {
        throw SifException::validation('Correlation ID is too long');
    }

    $queryConfig = $config['student_economics'] ?? [];
    // Resolve the explicit main-screen operation against the current INTRA
    // READ ACL, not a second runtime role list. Other signed consumers keep
    // their established scope. No write operation uses this resolver.
    $panelStage = 'ECONOMIC_AUTHORIZATION';
    $scopeResolver = $consultationDocuments
        ? StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor,StudentConsultationSectionAcl::INVOICE_ROUTE)
        : ($consultationSummary
        ? StudentConsultationSectionAcl::readResolver($config,$sifDb,$actor)
        : new InternalStudentEconomicScopeResolver(
            (array) ($queryConfig['full_read_roles'] ?? []),
            (array) ($queryConfig['minimal_read_roles'] ?? [])
        ));
    if ($documentsOnly) {
        $scopeResolver->resolveFull($actor);
    } else {
        $scopeResolver->resolve($actor);
    }
    $panelStage = 'WEB_CONNECTION';
    $legacyDb = $consultationSummary || $consultationDocuments
        ? ConnectionFactory::makeStudentConsultationReader($config,'web',$actor)
        : ConnectionFactory::makeLegacy($config);
    $uuidGenerator = new UuidGenerator();
    $gateway = new StudentEconomicReadGateway(
        $scopeResolver,
        new StudentEconomicReadService(
            $legacyDb,
            $sifDb,
            new StudentEconomicReadRepository(
                (int) ($queryConfig['max_enrollments'] ?? 200)
            ),
            new InvoiceQueryService(
                $sifDb,
                new InvoiceReadRepository(),
                new ResolvedInvoiceVisibilityPolicy()
            ),
            new SifAuditEventRepository($uuidGenerator),
            new PaymentActionEventRepository($uuidGenerator)
        ),
        (string) ($config['env'] ?? 'local')
    );

    $panelStage = 'ECONOMIC_READ';
    $result = $gateway->view(
        $actor,
        (int) $idInsc,
        $correlationId === '' ? null : $correlationId,
        $documentsOnly
    );
    if ($courseChange && ($result['projection']??null)==='FULL') {
        $result['uc071_line_scope'] = \Prisma\Sif\Service\CourseChangeInvoiceReadEvidence::project($result,(int)$idInsc);
    }
    JsonResponse::send($result);
} catch (\Throwable $exception) {
    if ($panelRead) {
        $requestId = $_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '';
        $ref = is_string($requestId) && preg_match('/^[a-f0-9-]{36}$/Di',$requestId) === 1
            ? substr(hash('sha256',$requestId),0,16) : bin2hex(random_bytes(8));
        $code = $exception->getCode();
        $status = is_int($code) && $code >= 400 && $code <= 599 ? $code : 500;
        // A database/service error after the FULL ACL is not a permission denial.
        if ($status===500 && ($panelStage==='PAYMENT_METHOD_READ'
            || str_starts_with($panelStage,'PAYMENT_METHOD_READ_'))) $status=503;
        $roleDenied = $status === 403 && in_array($exception->getMessage(),
            ['Student economic read role is not authorized','Full student economic read scope required','Student consultation read permission denied'],true);
        // Fixed diagnostic vocabulary only: never print SQL, names, credentials
        // or the raw exception message. Retain the driver errno of wrapped errors.
        $reason = in_array($exception->getMessage(), [
            'STUDENT_READ_ENVIRONMENT','STUDENT_READ_PAY_REQUEST','STUDENT_READ_NORMALIZED_RBAC',
            'STUDENT_READ_SIF_SCHEMA','STUDENT_READ_CONTEXT',
            'STUDENT_READ_INTRA_CONFIG','STUDENT_READ_INTRA_CONNECTION','STUDENT_READ_INTRA_SCHEMA','STUDENT_READ_INTRA_READ_ONLY','STUDENT_READ_INTRA_ACL_QUERY',
            'STUDENT_READ_WEB_CONFIG','STUDENT_READ_WEB_CONNECTION','STUDENT_READ_WEB_SCHEMA','STUDENT_READ_WEB_READ_ONLY',
            'HISTORICAL_GESTIO_DEV_ONLY','HISTORICAL_GESTIO_CONNECTION_NOT_CONFIGURED',
            'HISTORICAL_GESTIO_INVALID_DSN','HISTORICAL_GESTIO_WRONG_DATABASE','HISTORICAL_GESTIO_READER_UNAVAILABLE',
            'Student consultation ACL lookup failed','Student consultation read permission denied',
            'Cross-channel fence not qualified; retry original operation','Transitional database privilege boundary not verified',
        ],true) ? str_replace(' ','_',$exception->getMessage()) : 'UNCLASSIFIED';
        $cause = $exception;
        while (!$cause instanceof PDOException && $cause->getPrevious() !== null) $cause = $cause->getPrevious();
        $errno = $cause instanceof PDOException ? (int) ($cause->errorInfo[1] ?? 0) : 0;
        $source = basename($cause->getFile());
        if (preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$source) !== 1) $source = '-';
        error_log(sprintf('SIF_STUDENT_PANEL_READ_FAIL ref=%s stage=%s status=%d reason=%s class=%s mysql_errno=%d source=%s:%d',
            $ref,$panelStage,$status,$reason,get_class($exception),$errno,$source,$cause->getLine()));
        JsonResponse::send(['ok'=>false,'error'=>$roleDenied?'SIF_ROLE_DENIED':'STUDENT_PANEL_READ_FAILED',
            'reference'=>$ref]+(!empty($withdrawal) ? ['withdrawal_source'=>match($panelStage) {
                'WITHDRAWAL_HISTORY'=>'HISTORY',
                'PAYMENT_METHOD_WEB_CONNECTION'=>'WEB',
                'WITHDRAWAL_DIRECT_RECEIPTS'=>'RECEIPTS',
                'WITHDRAWAL_METHOD_SEARCH'=>'ATTRIBUTION',
                default=>'SERVICE',
            }] : []),$status);
        return;
    }
    JsonResponse::fromThrowable($exception);
}
