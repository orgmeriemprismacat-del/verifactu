<?php

class SifInternalApiClient
{
    private const UC004_CONTRACT_VERSION = 'UC004-V1';
    private const UC004_RECIPIENT_CONTRACT_VERSION = 'UC004-V2';
    public const UC004_FISCAL_CONTEXT_VERSION = 1;
    public const UC004_RECIPIENT_CONTEXT_VERSION = 2;
    public const UC004_E_FACT_CONTEXT_VERSION = 3;
    public const UC004_MAIL_CONTEXT_VERSION = 4;
    public const UC004_GROUPED_CONTEXT_VERSION = 5;
    public const UC004_CONTACT_CONTEXT_VERSION = 6;
    public const UC004_MULTILINE_CONTEXT_VERSION = 7;
    private const UC004_E_FACT_CONTRACT_VERSION = 'UC004-V3';
    private string $url = '';
    private string $signedPath = '';
    private string $keyId = '';
    private string $secret = '';
    private string $courseChangeUrl = '';
    private string $courseChangeSignedPath = '';
    private string $courseChangeManageUrl = '';
    private string $courseChangeManageSignedPath = '';
    private string $rectificationUrl = '';
    private string $rectificationSignedPath = '';
    private string $studentEconomicsUrl = '';
    private string $studentEconomicsSignedPath = '';
    private string $cancellationUrl = '';
    private string $cancellationSignedPath = '';
    private string $paymentUrl = '';
    private string $paymentSignedPath = '';
    private string $paymentReconciliationUrl = '';
    private string $paymentReconciliationSignedPath = '';
    private string $creditApplyUrl = '';
    private string $creditApplySignedPath = '';
    private string $invoiceIssueUrl = '';
    private string $invoiceIssueSignedPath = '';
    private int $timeout;
    private ?string $devScope = null;
    private ?Closure $cur010CommandContext = null;

    /** Isolate the canonical DEV consultation channels from unrelated writers.
     * Other environments retain the existing transport configuration contract. */
    public static function forStudentConsultation(string $scope = 'STUDENT_READ', int $timeout = 10): self
    {
        if (!in_array($scope,['STUDENT_READ','PAYER','TERMS'],true)) {
            throw new InvalidArgumentException('Invalid consultation transport scope');
        }
        return getenv('SIF_ENV')==='development' ? new self(timeout:$timeout,devScope:$scope) : new self();
    }

    /** FAC028 preview, preparation and QA delivery use only their signed owner. */
    public static function forDefaulterClaims(): self
    {
        return new self(timeout:30,devScope:'FAC028');
    }

    /** Dedicated DEV UC004 transport: unrelated writer routes cannot prevent preview. */
    public static function forUc004(): self
    {
        return new self(timeout:30, devScope:'UC004');
    }

    /** DEV manual invoice: only its signed PAY endpoints, not configuration
     * for unrelated legacy writers. PRE/PROD keep the existing contract. */
    public static function forManualInvoiceWorkspace(): self
    {
        return getenv('SIF_ENV')==='development'
            ? new self(timeout:30, devScope:'MANUAL_WORKSPACE')
            : new self();
    }

    /** CUR010 only needs its fixed economic endpoints and canonical UC006 child.
     * Unrelated writers and optional invoice-query configuration cannot block it. */
    public static function forCourseStatus(?Closure $commandContext=null): self
    {
        $client=new self(timeout:30, devScope:'CUR010');
        $client->cur010CommandContext=$commandContext;
        return $client;
    }

    public function hasCourseCancellationContext():bool
    {return $this->devScope==='CUR010'&&$this->cur010CommandContext!==null;}

    /** Narrow, independently configured read-only UC007 transport. */
    public static function forInvoiceQuery(): self
    {
        return getenv('SIF_ENV')==='development' ? new self(devScope:'UC007_READ') : new self();
    }

    private function configureDevScope(string $scope,int $timeout): void
    {
        if ($scope === 'UC007_READ') {
            require_once __DIR__.'/Uc001ReadChannelGate.php';
            Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
            $this->url=trim((string)getenv('SIF_INTERNAL_API_URL'));
            $this->signedPath=trim((string)(getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php'));
            Uc001ReadChannelGate::assertSifTarget($this->url,$this->signedPath);
            $this->keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
            $this->secret=(string)getenv('SIF_INTERNAL_API_SECRET');
            if ($this->keyId===''||$this->secret==='') throw new RuntimeException('UC007 transport unavailable',503);
            $this->timeout=max(1,min(30,$timeout));
            $this->devScope=$scope;
            return;
        }
        if ($scope === 'FAC028') {
            if (getenv('SIF_ENV')!=='development') throw new RuntimeException('FAC028 transport fora de DEV',503);
            $this->keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
            $this->secret=(string)getenv('SIF_INTERNAL_API_SECRET');
            if ($this->keyId===''||trim($this->secret)==='') throw new RuntimeException('FAC028 HMAC no disponible',503);
            $this->signedPath='/api/debt-claims/manage.php';
            $this->url='https://pay-dev.prisma.cat'.$this->signedPath;
            $this->timeout=max(1,min(30,$timeout));
            $this->devScope=$scope;
            return;
        }
        if ($scope === 'UC006_INDIVIDUAL') {
            require_once __DIR__.'/EnrollmentCancellationRuntime.php';
            require_once __DIR__.'/TransitionalBusinessRuntime.php';
            $host='https://'.TransitionalBusinessRuntime::payHost();
            $path='/api/enrollment-cancellations/manage.php';
            if (!EnrollmentCancellationRuntime::environmentAllowed()
                || !in_array(trim((string)getenv('SIF_ENROLLMENT_CANCELLATION_API_URL')),['',$host.$path,$host.':443'.$path],true)
                || !in_array(trim((string)getenv('SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH')),['',$path],true)) {
                throw new RuntimeException('UC006 cancellation target unavailable',503);
            }
            $this->keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
            $this->secret=(string)getenv('SIF_INTERNAL_API_SECRET');
            if ($this->keyId===''||trim($this->secret)==='') throw new RuntimeException('UC006 HMAC unavailable',503);
            $this->signedPath='/api/factures/query.php'; // canonical origin for derived, allowlisted routes only
            $this->url=$host.$this->signedPath;
            $this->cancellationSignedPath=$path;
            $this->cancellationUrl=$host.$path;
            $this->timeout=max(1,min(30,$timeout));
            $this->devScope=$scope;
            return;
        }
        if ($scope === 'CUR010') {
            if (getenv('SIF_ENV')!=='development') throw new RuntimeException('CUR010 transport outside DEV',503);
            $this->keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
            $this->secret=(string)getenv('SIF_INTERNAL_API_SECRET');
            if ($this->keyId===''||trim($this->secret)==='') throw new RuntimeException('CUR010 HMAC unavailable',503);
            $host='https://pay-dev.prisma.cat';
            // Base origin only: the scoped request never allows a general query.
            $this->signedPath='/api/factures/query.php';
            $this->url=$host.$this->signedPath;
            $this->studentEconomicsSignedPath='/api/students/economics.php';
            $this->studentEconomicsUrl=$host.$this->studentEconomicsSignedPath;
            $this->cancellationSignedPath='/api/enrollment-cancellations/manage.php';
            $this->cancellationUrl=$host.$this->cancellationSignedPath;
            $this->timeout=max(1,min(30,$timeout));
            $this->devScope=$scope;
            return;
        }
        if ($scope === 'MANUAL_WORKSPACE') {
            $host='https://pay-dev.prisma.cat';
            $query='/api/factures/query.php';
            if (getenv('SIF_ENV')!=='development'
                || !in_array(trim((string)getenv('SIF_INTERNAL_API_URL')),['',$host.$query],true)
                || !in_array(trim((string)getenv('SIF_INTERNAL_QUERY_API_URL')),['',$host.$query],true)
                || !in_array(trim((string)getenv('SIF_INTERNAL_API_SIGNED_PATH')),['',$query],true)) {
                throw new RuntimeException('Transport de factura manual DEV no configurat',503);
            }
            $this->keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
            $this->secret=(string)getenv('SIF_INTERNAL_API_SECRET');
            if ($this->keyId===''||$this->secret==='') {
                throw new RuntimeException('Transport de factura manual DEV no configurat',503);
            }
            $this->url=$host.$query;
            $this->signedPath=$query;
            // Each optional route is verified by its consumer and again
            // against the scoped envelope immediately before signing.
            // A broken economics/payment URL cannot prevent independent
            // preview, bank-reference check, query or recovery.
            $this->studentEconomicsSignedPath=trim((string)getenv('SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH'))?:'/api/students/economics.php';
            $this->studentEconomicsUrl=trim((string)getenv('SIF_STUDENT_ECONOMIC_API_URL'))?:$host.'/api/students/economics.php';
            $this->paymentSignedPath=trim((string)getenv('SIF_INTERNAL_PAYMENT_SIGNED_PATH'))?:'/api/payments/register.php';
            $this->paymentUrl=trim((string)getenv('SIF_PAYMENT_API_URL'))?:$host.'/api/payments/register.php';
            // Explicit standard HTTPS port denotes exactly the canonical origin.
            if ($this->studentEconomicsUrl===$host.':443/api/students/economics.php')
                $this->studentEconomicsUrl=$host.'/api/students/economics.php';
            if ($this->paymentUrl===$host.':443/api/payments/register.php')
                $this->paymentUrl=$host.'/api/payments/register.php';
            $this->timeout=max(1,min(30,$timeout));
            $this->devScope=$scope;
            return;
        }
        if ($scope === 'UC004') {
            $path='/api/factures/before-payment.php';
            $url='https://pay-dev.prisma.cat'.$path;
            if (getenv('SIF_ENV')!=='development'
                || !in_array(getenv('SIF_INTERNAL_UC004_URL'),[false,'',$url],true)
                || !in_array(getenv('SIF_INTERNAL_UC004_SIGNED_PATH'),[false,'',$path],true)) {
                throw new RuntimeException('UC004 transport target unavailable',503);
            }
            $this->keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
            $this->secret=(string)getenv('SIF_INTERNAL_API_SECRET');
            if ($this->keyId==='' || $this->secret==='') throw new RuntimeException('UC004 transport credentials unavailable',503);
            $this->url=$url;
            $this->signedPath=$path;
            $this->timeout=max(1,min(30,$timeout));
            $this->devScope=$scope;
            return;
        }
        // AL-021 / UC-1764: the contact owner and current invitation have
        // their own pinned DEV origin and signed paths. No invoice/query,
        // rectification or money-writer settings are needed for this scope.
        if ($scope==='PAYER') {
            if (getenv('SIF_ENV')!=='development')
                throw new RuntimeException('Transport de pagador fora de DEV',503);
            $this->keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
            $this->secret=(string)getenv('SIF_INTERNAL_API_SECRET');
            if ($this->keyId===''||$this->secret==='')
                throw new RuntimeException('Transport de pagador no configurat',503);
            $this->signedPath='/api/payment-access/contact.php';
            $this->url='https://pay-dev.prisma.cat'.$this->signedPath;
            $this->timeout=max(1,min(30,$timeout));
            $this->devScope=$scope;
            return;
        }
        if (getenv('SIF_ENV')!=='development' || !in_array($scope,['STUDENT_READ','TERMS'],true))
            throw new RuntimeException('Transport de consulta no disponible',503);
        $host='https://pay-dev.prisma.cat';
        $query='/api/factures/query.php';
        $economics='/api/students/economics.php';
        $canonicalQuery=in_array(getenv('SIF_INTERNAL_API_URL'),[false,'',$host.$query],true)
            && in_array(getenv('SIF_INTERNAL_QUERY_API_URL'),[false,'',$host.$query],true)
            && in_array(getenv('SIF_INTERNAL_API_SIGNED_PATH'),[false,'',$query],true);
        $explicit=getenv('SIF_STUDENT_ECONOMIC_API_URL');
        if ((!in_array($explicit,[false,'',$host.$economics],true))
            || (($explicit===false||$explicit==='')&&!$canonicalQuery)
            || !in_array(getenv('SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH'),[false,'',$economics],true)) {
            throw new RuntimeException('Transport de consulta SIF no disponible',503);
        }
        $this->keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
        $this->secret=(string)getenv('SIF_INTERNAL_API_SECRET');
        if ($this->keyId===''||$this->secret==='') throw new RuntimeException('Transport de consulta no configurat',503);
        $this->timeout=max(1,min(30,$timeout));
        $this->url=$host.$query;
        $this->signedPath=$query;
        $this->studentEconomicsUrl=$host.$economics;
        $this->studentEconomicsSignedPath=$economics;
        $this->devScope=$scope;
    }

    private function assertScopedRequest(string $url,string $path,array $payload): void
    {
        if ($this->devScope===null) return;
        if ($this->devScope==='UC007_READ') {
            if ($path!==$this->signedPath || $url!==$this->url
                || !in_array($payload['action']??null,['search','view'],true))
                throw new RuntimeException('Operació fora de l’àmbit UC007',403);
            return;
        }
        if ($this->devScope==='FAC028') {
            $action=$payload['action']??null;
            if (getenv('SIF_ENV')!=='development'||$path!==$this->signedPath||$url!==$this->url
                || !(in_array($action,['preview_defaulter','prepare_defaulter'],true)
                    || ($action==='deliver_reminder' && ($payload['stage']??null)==='DEFAULTER')))
                throw new RuntimeException('Operació fora de l’àmbit FAC028 DEV',403);
            return;
        }
        if ($this->devScope==='UC006_INDIVIDUAL') {
            $action=$payload['action']??null;
            $allowed=match($path) {
                '/api/enrollment-cancellations/manage.php'=>!array_key_exists('cur010_context',$payload)
                    &&in_array($action,['status','preview','specialist_preview','execute','academic','communicate','apply_operator',
                        'apply_signed','propose_grouped_rectification','individual_link_preview','individual_link_block'],true),
                default=>false,
            };
            $host='https://'.TransitionalBusinessRuntime::payHost();
            if (!EnrollmentCancellationRuntime::environmentAllowed()||!$allowed||!in_array($url,[$host.$path,$host.':443'.$path],true))
                throw new RuntimeException('Operació fora de l’àmbit UC006 individual',403);
            return;
        }
        if ($this->devScope==='CUR010') {
            $action=$payload['action']??null;
            $allowed=match($path) {
                '/api/courses/course-status.php'=>in_array($action,[
                    'readiness','cancellation_readiness','admission_readiness','lookup','ingress','open','ordinary','ordinary_batch','ordinary_payment_methods','ordinary_fac044_scope','ordinary_fac044','child_ready','specialist_ready','specialist_batch',
                    'specialist_scope','specialist_approve','specialist_academic_approval','specialist_academic_ack',
                    'specialist_fac044','specialist_facts','edition_facts','edition_prepare','edition_ack','notice_facts',
                    'notice_contacts','notice_stage','notice_next','notice_claim','notice_complete','terminal','summary',
                ],true),
                '/api/students/course-activation-notice.php'=>true, // typed read-only owner validates the request
                '/api/students/economics.php'=>$action==='payment_method_search'
                    && is_array($payload['enrollment_ids']??null) && count($payload['enrollment_ids'])===1
                    && (!array_key_exists('context',$payload) || ($payload['context']==='CUR010'
                        && count($payload)===5 && ($payload['method']??null)==='AL012_ALL'
                        && ($payload['after']??null)===0 && is_int($payload['enrollment_ids'][0]??null)
                        && $payload['enrollment_ids'][0]>0 && $payload['enrollment_ids'][0]<=2147483647)),
                '/api/enrollment-cancellations/manage.php'=>in_array($action,['course_cancellation_child','status','preview','execute','academic','communicate','apply_operator_course'],true)
                    || (is_array($payload['cur010_context']??null)
                        && ($payload['source_type']??null)==='CURS'
                        && (($action==='link_preview'&&($payload['reason_code']??null)==='ADMIN_INVALIDATION')
                            ||($action==='link_block'&&($payload['reason_code']??null)==='WITHDRAWAL'))),
                default=>false,
            };
            if (getenv('SIF_ENV')!=='development'||!$allowed||!in_array($url,['https://pay-dev.prisma.cat'.$path,'https://pay-dev.prisma.cat:443'.$path],true))
                throw new RuntimeException('Operació fora de l’àmbit CUR010 DEV',403);
            return;
        }
        if ($this->devScope==='MANUAL_WORKSPACE') {
            $action=$payload['action']??null;
            $allowed=match($path) {
                '/api/factures/query.php'=>in_array($action,['manual_workspace_search','manual_workspace_view'],true),
                '/api/students/economics.php'=>in_array($action,[
                    'manual_invoice_discovery_access','manual_workspace_family_history','manual_invoice_specialists',
                    'manual_invoice_original_pricing','manual_linked_settlement_preview','manual_course_payment_invitation',
                ],true),
                '/api/factures/manual-workspace.php'=>$action==='CLOSE_ISSUE'
                    ? array_keys($payload)===['action','command_id']
                        &&is_string($payload['command_id'])
                        &&preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$payload['command_id'])===1
                    : in_array($action,[
                    'CHECK_BANK_REFERENCE','LOOKUP_RECEIPT','PREVIEW','ISSUE','STATUS','SEND_OPTIONAL',
                    'EXTERNAL_TPV_WORKSPACE',
                    'SPECIALIST_WORKSPACE_PREVIEW','CONFIRM_SPECIALIST_WORKSPACE','SPECIALIST_WORKSPACE_ORDER',
                    'SPECIALIST_WORKSPACE_ORDER_ENQUEUE','SPECIALIST_WORKSPACE_STATUS','SPECIALIST_WORKSPACE_RECENT',
                    'SPECIALIST_WORKSPACE_RECOVER_PROJECTION','LINKED_INVOICE_MAIL_PREVIEW','LINKED_INVOICE_MAIL_QUEUE',
                    'TPV_WORKSPACE_INSPECT','TPV_WORKSPACE_ENQUEUE','HISTORICAL_FISCAL_PREVIEW','CONFIRM_HISTORICAL_FISCAL',
                    'HISTORICAL_FISCAL_RECENT','HISTORICAL_FISCAL_STATUS','HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW',
                    'CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT','HISTORICAL_RECEIPT_ASSIGNMENT_RECENT',
                    'HISTORICAL_RECEIPT_ASSIGNMENT_STATUS','SHARED_WORKSPACE_FISCAL_PREVIEW','CONFIRM_SHARED_WORKSPACE_FISCAL',
                    'SHARED_WORKSPACE_FISCAL_STATUS','SHARED_WORKSPACE_FISCAL_RECENT','SHARED_WORKSPACE_PREVIEW',
                    'CONFIRM_SHARED_WORKSPACE_COLLECTION','SHARED_WORKSPACE_RECOVER_PROJECTION','LINKED_COLLECTION_STATUS',
                    'LINKED_COLLECTION_RECENT','UC023_WORKSPACE_STATUS','UC023_WORKSPACE_RECENT',
                    'UC023_WORKSPACE_POSTCOMMIT_RECOVERY','UC004_WORKSPACE_STATUS','UC004_WORKSPACE_RECENT',
                    'UC004_WORKSPACE_PREVIEW','UC023_LATER_WORKSPACE_PREVIEW','UC023_WORKSPACE_PREVIEW',
                ],true),
                '/api/factures/rectify.php'=>($payload['manual_workspace']??null)===true
                    &&in_array($action,['proposal_status','approved_rectification_context','preview','confirm',
                        'grouped_members','propose_grouped_correction','propose_recipient_correction','approve_proposal'],true),
                '/api/factures/before-payment.php'=>$action==='CONFIRM_WORKSPACE_UC004'&&($payload['confirmed']??null)===true,
                '/api/payments/uc023-first-manual-settlement.php'=>in_array($action,
                    ['CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL'],true)&&($payload['confirmed']??null)===true,
                '/api/payments/register.php'=>is_array($payload['manual_linked_scope']??null),
                default=>false,
            };
            if (getenv('SIF_ENV')!=='development'||!$allowed||$url!=='https://pay-dev.prisma.cat'.$path) {
                throw new RuntimeException('Operació fora de l’àmbit de factura manual DEV',403);
            }
            return;
        }
        // PAYER has exactly two owners: contact administration and the
        // read-only current invitation. Do not open the general PAY transport.
        if ($this->devScope==='PAYER' && $path==='/api/payment-access/current-invitation.php') {
            if ($url!=='https://pay-dev.prisma.cat'.$path||($payload['action']??null)!=='READ_LINK')
                throw new RuntimeException('Operació fora de l’àmbit de pagador',403);
            return;
        }
        if ($this->devScope==='PAYER') {
            if ($path!=='/api/payment-access/contact.php'||$url!=='https://pay-dev.prisma.cat'.$path
                ||!in_array($payload['action']??null,['READ','SET','REVOKE','READ_RECEIPT','WITHDRAW_ACCESS'],true))
                throw new RuntimeException('Operació fora de l’àmbit de pagador',403);
            return;
        }
        $expected=match($this->devScope) {
            'STUDENT_READ'=>'/api/students/economics.php',
            'TERMS'=>'/api/students/course-terms.php',
            'UC004'=>'/api/factures/before-payment.php',
        };
        if ($path!==$expected||$url!=='https://pay-dev.prisma.cat'.$expected
            || ($this->devScope==='UC004' && !in_array($payload['action']??null,['preview','confirm','search_coverage'],true))
            || ($this->devScope==='STUDENT_READ' &&
                !(array_key_exists('action',$payload)
                    ? in_array($payload['action'],['payment_method_search','direct_charge_methods','uc071_consultation_direct_charge','uc071_consultation_payment_methods','enrollment_family_history','student_consultation_family_history','gift_redemption_evidence','selected_enrollment_documents','student_consultation_documents','student_consultation_balances','novice_promotion_summary','student_consultation_summary','student_consultation_payment_method_search'],true)
                    : isset($payload['id_insc']) && array_diff(array_keys($payload),['id_insc','correlation_id'])===[]))) {
            throw new RuntimeException('Operació fora de l’àmbit de consulta',403);
        }
    }

    public function __construct(
        ?string $url = null,
        ?string $signedPath = null,
        ?string $keyId = null,
        ?string $secret = null,
        int $timeout = 10,
        ?string $courseChangeUrl = null,
        ?string $courseChangeSignedPath = null,
        ?string $rectificationUrl = null,
        ?string $rectificationSignedPath = null,
        ?string $studentEconomicsUrl = null,
        ?string $studentEconomicsSignedPath = null,
        ?string $cancellationUrl = null,
        ?string $cancellationSignedPath = null,
        ?string $paymentUrl = null,
        ?string $paymentSignedPath = null,
        ?string $paymentReconciliationUrl = null,
        ?string $paymentReconciliationSignedPath = null,
        ?string $creditApplyUrl = null,
        ?string $creditApplySignedPath = null,
        ?string $invoiceIssueUrl = null,
        ?string $invoiceIssueSignedPath = null,
        ?string $devScope = null
    ) {
        if ($devScope!==null) { $this->configureDevScope($devScope,$timeout); return; }
        $this->url = trim((string) ($url ?? getenv('SIF_INTERNAL_API_URL') ?: ''));
        $this->signedPath = trim((string) ($signedPath ?? getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php'));
        if($url===null && $this->url==='' && getenv('SIF_ENV')==='development'
            && in_array(getenv('SIF_INTERNAL_QUERY_API_URL'),[false,'','https://pay-dev.prisma.cat/api/factures/query.php'],true)
            && $this->signedPath==='/api/factures/query.php'
            && is_string(getenv('SIF_INTERNAL_API_KEY_ID')) && getenv('SIF_INTERNAL_API_KEY_ID')!==''
            && is_string(getenv('SIF_INTERNAL_API_SECRET')) && getenv('SIF_INTERNAL_API_SECRET')!=='') {
            $this->url='https://pay-dev.prisma.cat/api/factures/query.php';
        }
        $this->keyId = trim((string) ($keyId ?? getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
        $configuredSecret = $secret !== null
            ? $secret
            : (getenv('SIF_INTERNAL_API_SECRET') ?: '');
        $this->secret = (string) $configuredSecret;
        $this->courseChangeUrl = trim((string) ($courseChangeUrl ?? getenv('SIF_COURSE_CHANGE_API_URL') ?: ''));
        $this->courseChangeSignedPath = trim((string) ($courseChangeSignedPath ?? getenv('SIF_INTERNAL_COURSE_CHANGE_SIGNED_PATH') ?: '/api/course-changes/preview.php'));
        $defaultManageUrl = $this->courseChangeUrl !== ''
            ? preg_replace('~/preview\\.php$~', '/manage.php', $this->courseChangeUrl)
            : '';
        $this->courseChangeManageUrl = trim((string) (getenv('SIF_COURSE_CHANGE_MANAGE_API_URL') ?: $defaultManageUrl));
        $this->courseChangeManageSignedPath = trim((string) (getenv('SIF_INTERNAL_COURSE_CHANGE_MANAGE_SIGNED_PATH') ?: '/api/course-changes/manage.php'));
        $this->rectificationUrl = trim((string) (
            $rectificationUrl ?? getenv('SIF_RECTIFICATION_API_URL') ?: ''
        ));
        $this->rectificationSignedPath = trim((string) (
            $rectificationSignedPath
            ?? getenv('SIF_INTERNAL_RECTIFICATION_SIGNED_PATH')
            ?: '/api/factures/rectify.php'
        ));
        $this->studentEconomicsUrl = trim((string) (
            $studentEconomicsUrl
            ?? getenv('SIF_STUDENT_ECONOMIC_API_URL')
            ?: ''
        ));
        $this->studentEconomicsSignedPath = trim((string) (
            $studentEconomicsSignedPath
            ?? getenv('SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH')
            ?: '/api/students/economics.php'
        ));
        if($studentEconomicsUrl===null && $this->studentEconomicsUrl==='' && getenv('SIF_ENV')==='development'
            && $this->url==='https://pay-dev.prisma.cat/api/factures/query.php'
            && $this->signedPath==='/api/factures/query.php'
            && $this->studentEconomicsSignedPath==='/api/students/economics.php') {
            $this->studentEconomicsUrl='https://pay-dev.prisma.cat/api/students/economics.php';
        }
        $this->cancellationUrl = trim((string) (
            $cancellationUrl
            ?? getenv('SIF_ENROLLMENT_CANCELLATION_API_URL')
            ?: $this->url
        ));
        $this->cancellationSignedPath = trim((string) (
            $cancellationSignedPath
            ?? getenv('SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH')
            ?: '/api/enrollment-cancellations/manage.php'
        ));
        // The default DEV URL is the invoice query, not the UC006 endpoint.
        // Match the exact pinned origin and signed path used by PAY DEV.
        if ($cancellationUrl===null && trim((string)getenv('SIF_ENROLLMENT_CANCELLATION_API_URL'))===''
            && getenv('SIF_ENV')==='development'
            && $this->url==='https://pay-dev.prisma.cat/api/factures/query.php'
            && $this->signedPath==='/api/factures/query.php'
            && $this->cancellationSignedPath==='/api/enrollment-cancellations/manage.php') {
            $this->cancellationUrl=$this->urlWithPath($this->url,$this->cancellationSignedPath,$this->signedPath);
        }
        $this->paymentSignedPath = trim((string) (
            $paymentSignedPath
            ?? getenv('SIF_INTERNAL_PAYMENT_SIGNED_PATH')
            ?: '/api/payments/register.php'
        ));
        $this->paymentUrl = trim((string) (
            $paymentUrl
            ?? getenv('SIF_PAYMENT_API_URL')
            ?: $this->urlWithPath($this->url, $this->paymentSignedPath, $this->signedPath)
        ));
        $this->paymentReconciliationSignedPath = trim((string) (
            $paymentReconciliationSignedPath
            ?? getenv('SIF_INTERNAL_PAYMENT_RECONCILIATION_SIGNED_PATH')
            ?: '/api/payments/reconcile.php'
        ));
        $this->paymentReconciliationUrl = trim((string) (
            $paymentReconciliationUrl
            ?? getenv('SIF_PAYMENT_RECONCILIATION_API_URL')
            ?: $this->urlWithPath($this->url, $this->paymentReconciliationSignedPath, $this->signedPath)
        ));
        $this->creditApplySignedPath = trim((string) (
            $creditApplySignedPath
            ?? getenv('SIF_INTERNAL_CREDIT_APPLY_SIGNED_PATH')
            ?: '/api/credits/apply.php'
        ));
        $this->creditApplyUrl = trim((string) (
            $creditApplyUrl
            ?? getenv('SIF_CREDIT_APPLY_API_URL')
            ?: $this->urlWithPath($this->url, $this->creditApplySignedPath, $this->signedPath)
        ));
        $this->invoiceIssueSignedPath = trim((string) (
            $invoiceIssueSignedPath
            ?? getenv('SIF_INTERNAL_INVOICE_ISSUE_SIGNED_PATH')
            ?: '/api/factures/issue.php'
        ));
        $this->invoiceIssueUrl = trim((string) (
            $invoiceIssueUrl
            ?? getenv('SIF_INVOICE_ISSUE_API_URL')
            ?: $this->urlWithPath($this->url, $this->invoiceIssueSignedPath, $this->signedPath)
        ));
        $this->timeout = max(1, min(30, $timeout));

        if ($this->url === '' || $this->keyId === '' || $this->secret === '') {
            throw new RuntimeException('SIF internal API is not configured');
        }

        $this->assertSecureUrl($this->url);
        if ($this->courseChangeUrl !== '') {
            $this->assertSecureUrl($this->courseChangeUrl);
        }
        if ($this->courseChangeManageUrl !== '') {
            $this->assertSecureUrl($this->courseChangeManageUrl);
        }
        if ($this->rectificationUrl !== '') {
            $this->assertSecureUrl($this->rectificationUrl);
        }
        if ($this->studentEconomicsUrl !== '') {
            $this->assertSecureUrl($this->studentEconomicsUrl);
        }
        if ($this->cancellationUrl !== '') {
            $this->assertSecureUrl($this->cancellationUrl);
        }
        $this->assertSecureUrl($this->paymentUrl);
        $this->assertSecureUrl($this->paymentReconciliationUrl);
        $this->assertSecureUrl($this->creditApplyUrl);
        $this->assertSecureUrl($this->invoiceIssueUrl);
    }

    /**
     * UC-1764: secretary-only payer contact CRUD with HMAC actor/ACL binding.
     * Only this signed backend route may update SIF payer contacts.
     */
    public function managePaymentAccessContact(string $actorId, array $roles, array $request): array
    {
        $path = '/api/payment-access/contact.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        if (getenv('SIF_ENV')==='development') {
            $target=parse_url($url);
            if (!is_array($target) || ($target['scheme']??null)!=='https'
                || ($target['host']??null)!=='pay-dev.prisma.cat' || ($target['path']??null)!==$path
                || isset($target['user']) || isset($target['pass']) || isset($target['query']) || isset($target['fragment'])
                || (isset($target['port']) && $target['port']!==443)) {
                throw new RuntimeException('Transport PAY DEV no disponible.',503);
            }
        }
        return $this->requestTo($url, $path, $actorId, $roles, $request);
    }

    /** UC012 delivery of an already committed reminder, behind the existing
     * internal signed route. The caller must supply the fixed server-side
     * stage and session user; no recipient, amount or URL is accepted. */
    public function deliverDebtClaimReminder($user,$intranet,string $stage,string $uuid,bool $sendQa=false): array
    {
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)) {
            throw new InvalidArgumentException('Invalid UC012 notification UUID');
        }
        require_once __DIR__.'/ClaimLegacyMutationGuard.php';
        require_once __DIR__.'/SifAuthenticatedActor.php';
        if (!in_array($stage,['FIRST','COURSE_END'],true)) throw new InvalidArgumentException('Invalid UC012 reminder stage');
        ClaimLegacyMutationGuard::assertAllowed($user,$intranet,$stage);
        [$actorId,$roles]=SifAuthenticatedActor::fromUser($user);
        $path='/api/debt-claims/manage.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url,$path,$actorId,$roles,[
            'action'=>'deliver_reminder','stage'=>$stage,'uuid_notification'=>$uuid,'mode'=>$sendQa?'send_qa':'dry_run'
        ]);
    }

    /** Signed DEV read-only route, separate from contact administration. */
    public function readCurrentCoursePayerInvitation(string $actorId,array $roles,array $request): array
    {
        $path='/api/payment-access/current-invitation.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        $base=parse_url($this->url);
        $target=parse_url($url);
        if (!is_array($base)||!is_array($target)
            ||strtolower((string)($base['host']??''))!==strtolower((string)($target['host']??''))
            ||($target['path']??'')!==$path||isset($target['query'])||isset($target['fragment'])) {
            throw new RuntimeException('Invitation consultation endpoint origin mismatch');
        }
        return $this->requestTo($url,$path,$actorId,$roles,$request);
    }

    /** CUR-010: candidate signed read-only academic notice endpoint (#2198).
     * No alternative endpoint, token generation, or payment command.
     * The owner must independently enforce the original CUR-010 ACL.
     */
    public function readCourseActivationNotice(string $actorId,array $roles,array $request):array
    {
        $path='/api/students/course-activation-notice.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        $parts=parse_url($url);
        if (getenv('SIF_ENV')!=='development' || !is_array($parts)
            || ($parts['scheme']??null)!=='https'
            || ($parts['host']??null)!=='pay-dev.prisma.cat'
            || (isset($parts['port']) && $parts['port']!==443)
            || ($parts['path']??null)!==$path
            || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('CUR010 notice endpoint unavailable',503);
        }
        return $this->requestTo($url,$path,$actorId,$roles,$request);
    }

    /** CUR010 economic authority. No browser command or reverse callback. */
    public function courseStatusEconomics(string $actorId,array $roles,array $request):array
    {
        if (getenv('SIF_ENV')!=='development'||$this->devScope!=='CUR010') throw new RuntimeException('CUR010_SCOPE',403);
        $path='/api/courses/course-status.php';
        return $this->requestTo('https://pay-dev.prisma.cat'.$path,$path,$actorId,$roles,$request);
    }

    /** Fixed DEV-only invitation endpoint. No fiscal or payer management command. */
    public function manageGroupedPaymentInvitation(string $actorId, array $roles, array $request): array
    {
        $path='/api/payment-access/grouped-invitation.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        $parts=parse_url($url);
        if (getenv('SIF_ENV')!=='development' || !is_array($parts)
            || ($parts['scheme']??null)!=='https'
            || ($parts['host']??null)!=='pay-dev.prisma.cat'
            || (isset($parts['port']) && $parts['port']!==443)
            || ($parts['path']??null)!==$path
            || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Grouped invitation endpoint is unavailable',503);
        }
        return $this->requestTo($url,$path,$actorId,$roles,$request);
    }

    /** Fixed DEV-only invoice payment-link management endpoint. */
    public function manageInvoicePaymentLink(string $actorId, array $roles, array $request): array
    {
        $path='/api/invoice-payment/manage.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        $parts=parse_url($url);
        if (getenv('SIF_ENV')!=='development' || !is_array($parts)
            || ($parts['scheme']??null)!=='https'
            || ($parts['host']??null)!=='pay-dev.prisma.cat'
            || (isset($parts['port']) && $parts['port']!==443)
            || ($parts['path']??null)!==$path
            || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Invoice payment link endpoint is unavailable',503);
        }
        return $this->requestTo($url,$path,$actorId,$roles,$request);
    }

    public function manageGroupSchoolPayer(string $actorId, array $roles, array $request): array
    {
        $path = trim((string) (getenv('SIF_INTERNAL_GROUP_SCHOOL_ADMIN_SIGNED_PATH')
            ?: '/api/groups/school-payer.php'));
        $url = trim((string) (getenv('SIF_GROUP_SCHOOL_ADMIN_API_URL')
            ?: $this->urlWithPath($this->url, $path, $this->signedPath)));
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, $request);
    }

    /** Read the audited UC049 summary over its own exact signed route. */
    /** Fixed HMAC route for the private REGAL document; no recipient override. */
    public function manageGiftCard(string $actorId, array $roles, array $command): array
    {
        $path = '/api/gifts/card-recovery.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        // Candidate only for the existing dedicated DEV intranet.
        if (getenv('SIF_ENV') !== 'development' || parse_url($url, PHP_URL_HOST) !== 'pay-dev.prisma.cat') {
            throw new RuntimeException('Gift card API environment mismatch', 503);
        }
        return $this->requestTo($url, $path, $actorId, $roles, $command);
    }

    /** Separate UC-018 HMAC key; never expose this capability to the browser. */
    public function recoverGiftConfirmation(string $actorId, array $roles, array $command): array
    {
        $path = '/api/gifts/redemption/confirmation-recovery.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $key = (string) getenv('SIF_UC018_RECOVERY_KEY_ID');
        $secret = (string) getenv('SIF_UC018_RECOVERY_SECRET');
        if (getenv('SIF_ENV') !== 'development'
            || $url !== 'https://pay-dev.prisma.cat'.$path
            || $key === '' || strlen($secret) < 32
            || $key === (string)getenv('SIF_INTERNAL_API_KEY_ID')
            || hash_equals((string)getenv('SIF_INTERNAL_API_SECRET'), $secret)
            || $this->keyId !== $key || !hash_equals($this->secret, $secret)) {
            throw new RuntimeException('Gift confirmation recovery unavailable', 503);
        }
        return $this->requestTo($url, $path, $actorId, $roles, $command);
    }

    public function previewUc049InvoiceMail(
        string $actorId, array $roles, int $documentId
    ): array {
        if ($documentId < 1 || $documentId > 2147483647) {
            throw new InvalidArgumentException('UC049 invalid preview document', 422);
        }
        $path = '/api/notifications/uc049-preview.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, [
            'document_id' => $documentId,
        ]);
    }

    public function previewUc049FiscalInvoiceMail(string $actorId, array $roles, int $documentId): array
    {
        if ($documentId < 1 || $documentId > 2147483647) {
            throw new InvalidArgumentException('UC049 invalid invoice document', 422);
        }
        return $this->requestUc049Fiscal($actorId, $roles, 'preview', ['document_id' => $documentId]);
    }

    public function requestUc049InvoiceMail(
        string $actorId, array $roles, int $documentId, string $commandId
    ): array {
        if ($documentId < 1 || $documentId > 2147483647) {
            throw new InvalidArgumentException('UC049 invalid invoice document', 422);
        }
        return $this->requestUc049Fiscal($actorId, $roles, 'send', [
            'document_id' => $documentId,
            'command_id' => $this->uc049CommandId($commandId),
            'confirmation' => 'SEND_CONFIRMED_FISCAL_CONTACT',
        ]);
    }

    public function readUc049InvoiceMailStatus(string $actorId, array $roles, string $commandId): array
    {
        return $this->requestUc049Fiscal($actorId, $roles, 'status', [
            'command_id' => $this->uc049CommandId($commandId),
        ]);
    }

    public function cancelUc049InvoiceMail(string $actorId, array $roles, string $commandId): array
    {
        return $this->requestUc049Fiscal($actorId, $roles, 'cancel', [
            'command_id' => $this->uc049CommandId($commandId),
            'confirmation' => 'CANCEL_UNSENT_FISCAL_INVOICE',
        ]);
    }

    private function uc049CommandId(string $commandId): string
    {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $commandId) !== 1) {
            throw new InvalidArgumentException('UC049 command must be UUIDv4', 422);
        }
        return strtolower($commandId);
    }

    private function requestUc049Fiscal(string $actorId, array $roles, string $action, array $payload): array
    {
        $path = match ($action) {
            'preview' => '/api/notifications/uc049-preview-fiscal.php',
            'send' => '/api/notifications/uc049-send-fiscal.php',
            'status' => '/api/notifications/uc049-status-fiscal.php',
            'cancel' => '/api/notifications/uc049-cancel-fiscal.php',
            default => throw new InvalidArgumentException('UC049 invalid fiscal action', 422),
        };
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, $payload);
    }

    /**
     * UC-049: sign the exact DEV-QA fiscal mail command. This method does not
     * choose a recipient or send email. SIF checks the real environment/actor.
     */
    public function requestUc049DevInvoiceQa(
        string $actorId, array $roles, int $documentId, string $commandId
    ): array {
        if ($documentId < 1 || $documentId > 2147483647
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $commandId) !== 1
        ) {
            throw new InvalidArgumentException('UC049 invalid QA document command', 422);
        }
        $path = '/api/notifications/uc049-send-dev.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, [
            'document_id' => $documentId,
            'command_id' => strtolower($commandId),
            'confirmation' => 'SEND_DEV_TEST_ONLY',
        ]);
    }

    /**
     * Read UC049 DEV QA SMTP state without re-sending or claiming the outbox.
     * Only the original HMAC actor may see the status in PAY.
     */
    public function readUc049DevInvoiceQaStatus(
        string $actorId, array $roles, string $commandId
    ): array {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $commandId) !== 1) {
            throw new InvalidArgumentException('UC049 invalid status command', 422);
        }
        $path = '/api/notifications/uc049-status-dev.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, [
            'command_id' => strtolower($commandId),
        ]);
    }

    /** Cancel an unsent, actor-owned UC049 DEV QA outbox notification. */
    public function cancelUc049DevInvoiceQa(
        string $actorId, array $roles, string $commandId
    ): array {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $commandId) !== 1) {
            throw new InvalidArgumentException('UC049 invalid cancel command', 422);
        }
        $path = '/api/notifications/uc049-cancel-dev.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, [
            'command_id' => strtolower($commandId),
            'confirmation' => 'CANCEL_UNSENT_DEV_QA',
        ]);
    }

    public function viewInvoice(string $actorId, array $roles, string $uuidFactura): array
    {
        return $this->request($actorId, $roles, [
            'action' => $this->devScope==='MANUAL_WORKSPACE'?'manual_workspace_view':'view',
            'uuid_factura' => trim($uuidFactura),
        ]);
    }

    public function searchInvoices(string $actorId, array $roles, array $criteria, int $limit = 50): array
    {
        return $this->request($actorId, $roles, [
            'action' => $this->devScope==='MANUAL_WORKSPACE'?'manual_workspace_search':'search',
            'criteria' => $criteria,
            'limit' => max(1, min(100, $limit)),
        ]);
    }

    /**
     * UC-023 signed READ-ONLY observation of a SIF-frozen CURS_PAYMENT event.
     * No browser-derived enrollment, IDPAG, invoice or fiscal recipient here.
     * Caller must separately revalidate the session ACL and operation ownership.
     */
    public function inspectUc023CommercialScope(
        string $actorId,
        array $roles,
        string $operationUuid,
        string $receiptAmount
    ): array {
        $path = '/api/payments/uc023-frozen-scope.php';
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $operationUuid) !== 1
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $receiptAmount) !== 1) {
            throw new InvalidArgumentException('Invalid UC023 commercial scope request', 422);
        }
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, [
            'action'=>'INSPECT_SCOPE',
            'uuid_operation'=>strtolower($operationUuid),
            'amount'=>$receiptAmount,
        ]);
    }

    /**
     * UC-023 safe HMAC-only observation: IDPAG comes from WEB read-only server,
     * and SIF must find exactly one immutable matching CURS_PAYMENT event.
     */
    public function resolveUc023EnrollmentScope(
        string $actorId, array $roles, int $idInsc, int $idpag, string $amount
    ): array {
        if ($idInsc <= 0 || $idpag <= 0
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw new InvalidArgumentException('Invalid UC023 WEB enrollment scope', 422);
        }
        $path = '/api/payments/uc023-frozen-scope.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, [
            'action'=>'RESOLVE_ENROLLMENT', 'id_insc'=>$idInsc,
            'idpag'=>$idpag, 'amount'=>$amount,
        ]);
    }

    /**
     * UC-023 server-to-server fiscal PREVIEW/CONFIRM, separate from payment.
     * The caller MUST first resolve enrollment IDPAG and edit ACL in INTRANET.
     * The SIF then independently re-reads the WEB, INTRANET and fiscal source.
     */
    public function uc023FiscalApproval(string $actorId, array $roles, array $request): array
    {
        $action = $request['action'] ?? null;
        if (!in_array($action, ['PREVIEW','CONFIRM'], true)
            || !is_int($request['id_insc'] ?? null)
            || !is_int($request['idpag'] ?? null)
            || $request['id_insc'] < 1 || $request['idpag'] < 1
            || !is_string($request['amount'] ?? null)) {
            throw new InvalidArgumentException('Invalid UC023 signed fiscal request', 422);
        }
        $path = '/api/payments/uc023-fiscal-approval.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, $request);
    }

    /**
     * UC-023 TERMINAL payment/fiscal command: dedicated signed server-only
     * route, accepts only the SIF UUID of a pre-existing audited bank review.
     * Never send a browser amount, fiscal receiver, bank boolean or DS_ORDER.
     */
    public function settleUc023FirstManual(
        string $actorId, array $roles, string $uuidReview
    ): array {
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            $uuidReview) !== 1) {
            throw new InvalidArgumentException('UC023 original SIF bank review UUID invalid',422);
        }
        $path = '/api/payments/uc023-first-manual-settlement.php';
        $url = $this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url,$path,$actorId,$roles,[
            'action'=>'ISSUE_FIRST_MANUAL_F1',
            'uuid_review'=>strtolower($uuidReview)
        ]);
    }

    /** Only the original session-reserved server proposal may reach this
     * canonical UC023 terminal. Its hard 503 remains part of release control. */
    public function settleWorkspaceUc023(string $actorId,array $roles,array $request):array
    {
        require_once __DIR__.'/ManualLinkedRuntime.php';
        ManualLinkedRuntime::assertWrite((($request['action']??null)==='CONFIRM_WORKSPACE_LATER_MANUAL'?'LATER':'UC023'));
        if(!in_array($request['action']??null,['CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL'],true)
            ||($request['confirmed']??null)!==true)
            throw new InvalidArgumentException('Comanda UC023 no confirmada',422);
        $path='/api/payments/uc023-first-manual-settlement.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        $target=parse_url($url);
        if(($target['host']??null)!==ManualLinkedRuntime::payHost()
            ||($target['scheme']??null)!=='https'||($target['path']??null)!==$path
            ||isset($target['user'])||isset($target['pass'])||isset($target['query'])||isset($target['fragment'])
            ||(isset($target['port'])&&$target['port']!==443))
            throw new RuntimeException('UC023 necessita SIF DEV',503);
        return $this->requestTo($url,$path,$actorId,$roles,$request);
    }

    /** Exact session-reserved before-payment command on the original UC004
     * signed terminal; no browser can supply a fiscal payload. */
    public function settleWorkspaceUc004(string $actorId,array $roles,array $request):array
    {
        require_once __DIR__.'/ManualLinkedRuntime.php';
        ManualLinkedRuntime::assertWrite('UC004');
        if(($request['action']??null)!=='CONFIRM_WORKSPACE_UC004'||($request['confirmed']??null)!==true)
            throw new InvalidArgumentException('Comanda UC004 no confirmada',422);
        $path='/api/factures/before-payment.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);$target=parse_url($url);
        if(($target['host']??null)!==ManualLinkedRuntime::payHost()
            ||($target['scheme']??null)!=='https'||($target['path']??null)!==$path
            ||isset($target['user'])||isset($target['pass'])||isset($target['query'])||isset($target['fragment'])
            ||(isset($target['port'])&&$target['port']!==443))
            throw new RuntimeException('UC004 necessita SIF DEV',503);
        return $this->requestTo($url,$path,$actorId,$roles,$request);
    }

    /** The DEV history adapter validates the resolved endpoint, including the
     * canonical DEV fallback configured by this client, not a second raw INI check. */
    public function assertDevStudentEconomicsTransport(): void
    {
        $url=parse_url($this->studentEconomicsUrl);
        if (getenv('SIF_ENV')!=='development' || !is_array($url)
            || ($url['scheme']??null)!=='https' || ($url['host']??null)!=='pay-dev.prisma.cat'
            || ($url['path']??null)!=='/api/students/economics.php'
            || $this->studentEconomicsSignedPath!=='/api/students/economics.php'
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || (isset($url['port']) && $url['port']!==443)) {
            throw new RuntimeException('Transport de consulta SIF no disponible.',503);
        }
    }

    public function viewSelectedEnrollmentDocuments(string $actorId,array $roles,int $idInsc,bool $fromStudentConsultation=false):array
    {
        $this->assertDevStudentEconomicsTransport();
        if ($idInsc<1||$idInsc>2147483647) throw new InvalidArgumentException('Invalid enrollment id');
        return $this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,
            $actorId,$roles,['action'=>$fromStudentConsultation?'student_consultation_documents':'selected_enrollment_documents','id_insc'=>$idInsc]);
    }

    /** UC111 student detail: read-only, scoped to a verified WEB enrollment. */
    public function viewNovicePromotionSummary(string $actorId,array $roles,int $idInsc,string $dni):array
    {
        $this->assertDevStudentEconomicsTransport();
        if ($idInsc<1||$idInsc>2147483647||preg_match('/^[A-Za-z0-9. _-]{3,30}$/D',$dni)!==1)
            throw new InvalidArgumentException('Invalid promotional identity',422);
        return $this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,
            $actorId,$roles,['action'=>'novice_promotion_summary','id_insc'=>$idInsc,'dni'=>$dni]);
    }

    public function viewStudentEconomics(
        string $actorId,
        array $roles,
        int $idInsc,
        ?string $correlationId = null,
        bool $fromStudentConsultation = false, bool $withdrawal = false, bool $courseChange = false
    ): array {
        if ($this->studentEconomicsUrl === '') {
            throw new RuntimeException('SIF student economic API is not configured');
        }
        if ($idInsc <= 0) {
            throw new InvalidArgumentException('Invalid student enrollment id');
        }

        $payload = [
            'id_insc' => $idInsc,
        ];
        if ($fromStudentConsultation) {
            $this->assertDevStudentEconomicsTransport();
            $payload['action'] = 'student_consultation_summary';
            if ($courseChange) $payload['uc071'] = true;
        } elseif ($courseChange) {
            throw new InvalidArgumentException('UC071 requires student consultation scope');
        }
        $correlationId = trim((string) $correlationId);
        if ($correlationId !== '') {
            $payload['correlation_id'] = $correlationId;
        }

        return $this->requestTo(
            $this->studentEconomicsUrl,
            $this->studentEconomicsSignedPath,
            $actorId,
            $roles,
            $payload
        );
    }

    /**
     * #2005: positive evidence only, not a balance or a legacy classification.
     * IDs must be obtained by the authenticated server-side WEB search.
     */
    /** Read-only authorization for the manual workspace; never returns payment evidence. */
    public function authorizeManualInvoiceDiscovery(string $actorId,array $roles): void
    {
        $path='/api/students/economics.php';
        $url=$this->studentEconomicsUrl;
        // A missing separate endpoint may use only the configured canonical DEV SIF origin.
        if($url==='' && $this->url==='https://pay-dev.prisma.cat/api/factures/query.php'
            && $this->signedPath==='/api/factures/query.php') {
            $url='https://pay-dev.prisma.cat'.$path;
        }
        if(getenv('SIF_ENV')!=='development' || $url!=='https://pay-dev.prisma.cat'.$path
            || $this->studentEconomicsSignedPath!==$path || $this->keyId==='' || $this->secret==='') {
            throw new RuntimeException('SIF manual discovery transport unavailable',503);
        }
        $response=$this->requestTo($url,$path,$actorId,$roles,['action'=>'manual_invoice_discovery_access']);
        if(($response['_http_status']??null)===403) {
            throw new RuntimeException('No tens permís de lectura econòmica del SIF.',403);
        }
        if(($response['_http_status']??null)!==200 || ($response['ok']??null)!==true
            || ($response['coverage']??null)!=='MANUAL_INVOICE_DISCOVERY_ACCESS') {
            throw new RuntimeException('SIF manual discovery authorization unavailable',503);
        }
    }

    public function readEnrollmentDirectChargeMethods(
        string $actorId, array $roles, array $enrollmentIds
    ): array {
        return $this->directChargeRows($actorId,$roles,$enrollmentIds,false);
    }

    /** Single UC071 source only, via the signed DEV student consultation ACL. */
    public function readCourseChangeDirectCharge(string $actorId,array $roles,int $id):array
    {
        if ($this->devScope!=='STUDENT_READ' || $id<1 || $id>2147483647) {
            throw new InvalidArgumentException('Invalid course change enrollment',422);
        }
        return $this->directChargeRows($actorId,$roles,[$id],true);
    }

    private function directChargeRows(string $actorId,array $roles,array $enrollmentIds,bool $courseChange):array
    {
        if (!array_is_list($enrollmentIds) || $enrollmentIds === []
            || count($enrollmentIds) > 500) {
            throw new InvalidArgumentException('Invalid enrollment batch', 422);
        }
        foreach ($enrollmentIds as $id) {
            if (!is_int($id) || $id <= 0) {
                throw new InvalidArgumentException('Invalid enrollment identifier', 422);
            }
        }
        $url = parse_url($this->studentEconomicsUrl);
        if (getenv('SIF_ENV') !== 'development'
            || !is_array($url) || ($url['scheme'] ?? '') !== 'https'
            || ($url['host'] ?? '') !== 'pay-dev.prisma.cat'
            || ($url['path'] ?? '') !== '/api/students/economics.php'
            || $this->studentEconomicsSignedPath !== '/api/students/economics.php'
            || isset($url['user']) || isset($url['pass']) || isset($url['query'])
            || isset($url['fragment']) || (isset($url['port']) && $url['port'] !== 443)) {
            throw new RuntimeException('SIF charge method transport unavailable', 503);
        }
        $ids = array_values(array_unique($enrollmentIds, SORT_REGULAR));
        $response = $this->requestTo(
            $this->studentEconomicsUrl, $this->studentEconomicsSignedPath,
            $actorId, $roles, ['action' => $courseChange ? 'uc071_consultation_direct_charge' : 'direct_charge_methods', 'enrollment_ids' => $ids]
        );
        if (($response['_http_status'] ?? null) !== 200 || ($response['ok'] ?? null) !== true
            || ($response['coverage'] ?? null) !== 'DIRECT_CONFIRMED_ONLY'
            || !is_array($response['rows'] ?? null) || !array_is_list($response['rows'])) {
            if ($courseChange) {
                $ref=$response['_student_read_reference']??'';
                error_log('INTRA_UC071_DIRECT http='.(int)($response['_http_status']??0)
                    .' ref='.(is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'-'));
            }
            throw new RuntimeException('SIF charge method evidence unavailable', 503);
        }
        $allowed = array_fill_keys($ids, true);
        $seen = [];
        $result = [];
        foreach ($response['rows'] as $row) {
            if (!is_array($row) || count($row) !== 2
                || !is_int($row['enrollment_id'] ?? null) || !isset($allowed[$row['enrollment_id']])
                || !is_string($row['method'] ?? null)
                || preg_match('/^[A-Z][A-Z0-9_]{0,29}$/D', $row['method']) !== 1) {
                throw new RuntimeException('Invalid SIF charge method evidence', 503);
            }
            $id = $row['enrollment_id'];
            $method = $row['method'];
            if (isset($seen[$id][$method])) continue;
            $seen[$id][$method] = true;
            $result[] = $row;
        }
        return $result;
    }

    /** Exact selected rows; signed consultation READ, not generic fiscal roles. */
    public function viewEnrollmentBalances(string $actorId,array $roles,array $ids,string $dni):array
    {
        require_once __DIR__.'/IntranetEnrollmentBalanceReader.php';
        if (!IntranetEnrollmentBalanceReader::validIds($ids)||trim($dni)===''||strlen($dni)>150)
            throw new InvalidArgumentException('Invalid enrollment balances',422);
        $this->assertDevStudentEconomicsTransport();
        return $this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,
            $actorId,$roles,['action'=>'student_consultation_balances','ids'=>$ids,'dni'=>$dni]);
    }

    /** UC071's one-source observation, with independent canonical selector results. */
    public function readCourseChangePaymentMethods(string $actorId,array $roles,int $id):array
    {
        if ($this->devScope!=='STUDENT_READ'||$id<1||$id>2147483647)
            throw new InvalidArgumentException('Invalid course change payment scope',422);
        $this->assertDevStudentEconomicsTransport();
        $response=$this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,
            $actorId,$roles,['action'=>'uc071_consultation_payment_methods','id_insc'=>$id]);
        if (($response['_http_status']??null)!==200) {
            $ref=$response['_student_read_reference']??'';
            error_log('INTRA_UC071_METHODS http='.(int)($response['_http_status']??0)
                .' ref='.(is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'-'));
            throw new RuntimeException('SIF course change payment methods unavailable',503);
        }
        // An older PAY release cannot prove UC071's historical owner.
        // Never reinterpret a person-wide summary as a method result.
        return self::courseChangePaymentMethodProjection($response,$id);
    }

    /** Reject incomplete, foreign or extra fields instead of manufacturing negative evidence. */
    public static function courseChangePaymentMethodProjection(array $response,int $id):array
    {
        $names=['TPV','Transferència','Manual','Compensació'];
        $methods=$response['methods']??null;
        if ($id<1||$id>2147483647||($response['ok']??null)!==true
            ||($response['coverage']??null)!=='UC071_ATTRIBUTED_AND_VERIFIED_LEGACY'
            ||($response['id_insc']??null)!==$id||!is_array($methods)||count($methods)!==count($names)
            ||array_diff($names,array_keys($methods)))
            throw new RuntimeException('Invalid course change payment method evidence',503);
        $ordered=[];
        foreach ($names as $method) {
            if (!in_array($methods[$method],['MATCH','NO_MATCH','REVIEW','UNAVAILABLE'],true))
                throw new RuntimeException('Invalid course change payment method result',503);
            $ordered[$method]=$methods[$method];
        }
        return $ordered;
    }

    /** The canonical four-method withdrawal reader, bounded to one UC006
     * child. Never enter the separate Consulta alumne action or render UI. */
    public function courseCancellationPaymentMethods(string $actor,array $roles,int $id):array
    {
        if ($this->devScope!=='CUR010'||$id<1||$id>2147483647)
            throw new InvalidArgumentException('Invalid course cancellation payment scope',422);
        $this->assertDevStudentEconomicsTransport();
        $response=$this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,
            $actor,$roles,['action'=>'payment_method_search','context'=>'CUR010',
                'method'=>'AL012_ALL','after'=>0,'enrollment_ids'=>[$id]]);
        return self::withdrawalMethodProjection($response,$id);
    }

    public function withdrawalPaymentMethods(string $actor,array $roles,int $id):array
    {
        $this->cancellationLookup=null;
        if ($this->devScope!=='STUDENT_READ' || $id<1 || $id>2147483647)
            throw new InvalidArgumentException('Invalid withdrawal scope',422);
        $this->assertDevStudentEconomicsTransport();
        $response=$this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,
            $actor,$roles,['action'=>'student_consultation_payment_method_search','context'=>'AL-012',
                'method'=>'AL012_ALL','after'=>0,'enrollment_ids'=>[$id]]);
        try {
            return self::withdrawalMethodProjection($response,$id);
        } catch (RuntimeException $error) {
            $ref=$response['_student_read_reference']??'';
            $source=$response['withdrawal_source']??'';
            $this->cancellationLookup=['status'=>$error->getCode(),
                'reference'=>is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'',
                'source'=>in_array($source,['HISTORY','WEB','RECEIPTS','ATTRIBUTION'],true)
                    ? $source : (($response['_http_status']??0)===200?'VERSION':'SERVICE')];
            throw $error;
        }
    }

    public static function withdrawalMethodProjection(array $response,int $id):array
    {
        $status=$response['_http_status']??0;
        $methods=$response['methods']??null;
        $names=['TPV','Transferència','Manual','Compensació'];
        if ($status!==200 || $id<1 || $id>2147483647 || ($response['ok']??null)!==true
            || ($response['coverage']??null)!=='AL012_VERIFIED_METHODS' || ($response['id_insc']??null)!==$id
            || !is_array($methods) || count($methods)!==count($names))
            throw new RuntimeException('Withdrawal payment evidence unavailable',in_array($status,[401,403,409],true)?$status:503);
        $matched=[];
        foreach ($names as $name) {
            if (!is_bool($methods[$name]??null)) throw new RuntimeException('Invalid withdrawal method',503);
            if ($methods[$name]) $matched[]=$name;
        }
        return ['matched'=>$matched,'review'=>[]];
    }

    /** Last scoped method lookup, for the cancellation reader's private diagnostics. */
    private ?array $cancellationLookup = null;

    public function cancellationLookupFailure(): ?array
    {
        return $this->cancellationLookup;
    }

    /** #2005: exact DEV transport and bounded, strictly validated search page. */
    public function searchEnrollmentPaymentMethods(
        string $actorId,array $roles,string $method,int $after,?array $ids,
        bool $fromStudentConsultation = false
    ): array {
        $this->cancellationLookup=null;
        if ($after<0 || $after>2147483647 || trim($method)==='' || strlen($method)>400
            || ($ids!==null && ($after!==0 || !array_is_list($ids) || $ids===[] || count($ids)>500))) {
            throw new InvalidArgumentException('Invalid payment search scope',422);
        }
        foreach ($ids??[] as $id) {
            if (!is_int($id)||$id<=0||$id>2147483647) throw new InvalidArgumentException('Invalid enrollment id',422);
        }
        $this->assertDevStudentEconomicsTransport();
        $response=$this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,
            $actorId,$roles,['action'=>$fromStudentConsultation?'student_consultation_payment_method_search':'payment_method_search','method'=>$method,'after'=>$after,'enrollment_ids'=>$ids]);
        if ($fromStudentConsultation && ($response['_http_status']??null)!==200) {
            $ref=$response['_student_read_reference']??'';
            $this->cancellationLookup=[
                'status'=>(int)($response['_http_status']??0),
                'reference'=>is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'',
            ];
        }
        if (($response['_http_status']??null)===403) throw new RuntimeException('Sense permís de consulta econòmica',403);
        if (($response['_http_status']??null)===409) throw new RuntimeException('Hi ha pagaments pendents de conciliar. No es pot garantir el resultat del filtre.',409);
        if (($response['_http_status']??null)!==200 || ($response['ok']??null)!==true
            || ($response['coverage']??null)!=='ATTRIBUTED_AND_VERIFIED_LEGACY'
            || !is_array($response['matches']??null)||!array_is_list($response['matches'])
            || count($response['matches'])>500 || !array_key_exists('next_after',$response)) {
            throw new RuntimeException('SIF payment method evidence unavailable',503);
        }
        $next=$response['next_after'];
        if ($next!==null && ($ids!==null || !is_int($next)||$next<=$after||$next>2147483647))
            throw new RuntimeException('Invalid payment search cursor',503);
        $seen=[];
        $allowed=$ids===null?null:array_fill_keys($ids,true);
        foreach ($response['matches'] as $id) {
            if (!is_int($id)||$id<=$after||$id>2147483647||isset($seen[$id])
                || ($next!==null&&$id>$next)||($allowed!==null&&!isset($allowed[$id])))
                throw new RuntimeException('Invalid payment search evidence',503);
            $seen[$id]=true;
        }
        return ['matches'=>$response['matches'],'next_after'=>$next];
    }

    /** #2031: signed administrative lineage only, never raw SIF snapshots. */
    public function readEnrollmentFamilyHistory(string $actorId,array $roles,int $idInsc): array
    {
        $url=parse_url($this->studentEconomicsUrl);
        if ($idInsc<=0 || $idInsc>2147483647 || getenv('SIF_ENV')!=='development'
            || !is_array($url) || ($url['scheme']??'')!=='https'
            || ($url['host']??'')!=='pay-dev.prisma.cat'
            || ($url['path']??'')!=='/api/students/economics.php'
            || $this->studentEconomicsSignedPath!=='/api/students/economics.php'
            || isset($url['user']) || isset($url['pass']) || isset($url['query'])
            || isset($url['fragment']) || (isset($url['port']) && $url['port']!==443)) {
            throw new RuntimeException('SIF family history transport unavailable',503);
        }
        $reply=$this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,
            $actorId,$roles,['action'=>match($this->devScope) {
                'MANUAL_WORKSPACE'=>'manual_workspace_family_history',
                'STUDENT_READ'=>'student_consultation_family_history',
                default=>'enrollment_family_history',
            },'id_insc'=>$idInsc]);
        if (($reply['_http_status']??null)!==200 || ($reply['ok']??null)!==true
            || ($reply['coverage']??null)!=='ENROLLMENT_FAMILY_HISTORY'
            || ($reply['id_insc']??null)!==$idInsc) {
            if ($this->devScope==='STUDENT_READ') {
                $reference=$reply['_student_read_reference']??'';
                $status=(int)($reply['_http_status']??0);
                error_log('INTRA_STUDENT_FAMILY_HISTORY_READ_FAIL http='.$status
                    .' pay_ref='.(is_string($reference)&&preg_match('/^[a-f0-9]{16}$/D',$reference)?$reference:'-'));
                // Authorization and changed scope are not transient failures.
                if (in_array($status,[403,409],true)) {
                    throw new RuntimeException($status===403?'No tens permís per consultar la família.':'La família ha canviat. Torna a consultar.', $status);
                }
            }
            throw new RuntimeException('SIF family history evidence unavailable',503);
        }
        if (($reply['state']??null)==='REVIEW') return ['state'=>'REVIEW'];
        if (!is_string($reply['fingerprint']??null) || preg_match('/^[a-f0-9]{64}$/D',$reply['fingerprint'])!==1)
            throw new RuntimeException('Invalid SIF family history fingerprint',503);
        if (($reply['state']??null)==='NO_CANONICAL')
            return ['state'=>'NO_CANONICAL','fingerprint'=>$reply['fingerprint']];
        if (($reply['state']??null)!=='VERIFIED' || !is_array($reply['origins']??null) || !array_is_list($reply['origins'])
            || $reply['origins']===[] || count($reply['origins'])>500
            || !array_key_exists('contact_fingerprint',$reply)
            || ($reply['contact_fingerprint']!==null && (!is_string($reply['contact_fingerprint'])
                || preg_match('/^[a-f0-9]{64}$/D',$reply['contact_fingerprint'])!==1))) {
            throw new RuntimeException('SIF family history evidence unavailable',503);
        }
        foreach ($reply['origins'] as $entry) {
            if (!is_array($entry) || count($entry)!==2 || !is_int($entry['id']??null)
                || !is_int($entry['origin']??null) || $entry['id']<=0 || $entry['id']>2147483647
                || $entry['origin']<=0 || $entry['origin']>2147483647) {
                throw new RuntimeException('Invalid SIF family history scope',503);
            }
        }
        return ['state'=>'VERIFIED','fingerprint'=>$reply['fingerprint'],'origins'=>$reply['origins'],
            'contact_fingerprint'=>$reply['contact_fingerprint']];
    }

    /** Original commercial pricing only, through the FULL SIF read boundary. */
    public function readManualInvoiceOriginalPricing(string $actorId,array $roles,int $anchor):array
    {
        require_once __DIR__.'/ManualLinkedRuntime.php';
        $url=parse_url($this->studentEconomicsUrl);
        if($anchor<1||$anchor>2147483647||getenv('SIF_ENV')!=='development'
            ||!is_array($url)||($url['scheme']??'')!=='https'||($url['host']??'')!==ManualLinkedRuntime::payHost()
            ||($url['path']??'')!=='/api/students/economics.php'
            ||$this->studentEconomicsSignedPath!=='/api/students/economics.php'
            ||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment'])
            ||(isset($url['port'])&&$url['port']!==443))
            throw new RuntimeException('SIF original commercial pricing unavailable',503);
        $reply=$this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,$actorId,$roles,
            ['action'=>'manual_invoice_original_pricing','id_insc'=>$anchor]);
        if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true
            ||($reply['coverage']??null)!=='MANUAL_INVOICE_ORIGINAL_PRICING'||($reply['id_insc']??null)!==$anchor
            ||($reply['can_issue_invoice']??null)!==false||($reply['can_register_payment']??null)!==false)
            throw new RuntimeException('Original price evidence unavailable',503);
        return $reply;
    }

    public function readManualInvoiceSpecialists(string $actorId,array $roles,array $candidates):array
    {
        require_once __DIR__.'/ManualLinkedRuntime.php';
        $url=parse_url($this->studentEconomicsUrl);
        if(count($candidates)>100||getenv('SIF_ENV')!=='development'
            ||!is_array($url)||($url['scheme']??'')!=='https'||($url['host']??'')!==ManualLinkedRuntime::payHost()
            ||($url['path']??'')!=='/api/students/economics.php'
            ||$this->studentEconomicsSignedPath!=='/api/students/economics.php'
            ||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment'])
            ||(isset($url['port'])&&$url['port']!==443))
            throw new RuntimeException('SIF specialist observation unavailable',503);
        $reply=$this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,$actorId,$roles,
            ['action'=>'manual_invoice_specialists','candidates'=>$candidates]);
        if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true
            ||($reply['coverage']??null)!=='MANUAL_INVOICE_SPECIALISTS'||!is_array($reply['items']??null)||count($reply['items'])>count($candidates))
            throw new RuntimeException('Specialist evidence unavailable',503);
        return $reply['items'];
    }

    public function manualCoursePaymentInvitation(string $actorId,array $roles,int $anchor,int $idpag):array
    {
        if($this->devScope!=='MANUAL_WORKSPACE'||getenv('SIF_ENV')!=='development'||$anchor<1||$idpag<1)
            throw new RuntimeException('Enllaç OTP no disponible.',503);
        $reply=$this->requestTo('https://pay-dev.prisma.cat/api/students/economics.php','/api/students/economics.php',
            $actorId,$roles,['action'=>'manual_course_payment_invitation','id_insc'=>$anchor,'idpag'=>$idpag]);
        if(($reply['_http_status']??null)===409)
            throw new RuntimeException('Consulta el pagador autoritzat de la matrícula o la factura original abans de cobrar.',409);
        if(($reply['_http_status']??null)!==200){
            $ref=$reply['reference']??null;
            $phase=$reply['stage']??null;
            $reason=$reply['reason']??null;
            $ref=is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'-';
            $phase=is_string($phase)&&preg_match('/^[A-Z_]{1,40}$/D',$phase)?$phase:'UNKNOWN';
            $reason=in_array($reason,['PAYMENT_OTP_FEATURE_DISABLED','PAYMENT_OTP_SECRET_MISSING','COURSE_INVITATION_UNAVAILABLE','PAY_INVITATION_CODEC_INVALID','PAY_INVITATION_CODEC_UNAVAILABLE'],true)?$reason:'-';
            error_log(sprintf('INTRA_MANUAL_COURSE_INVITATION http=%d pay_ref=%s stage=%s reason=%s',(int)($reply['_http_status']??0),$ref,$phase,$reason));
            if($ref!=='-'&&($reply['_http_status']??null)===503)throw new ManualLinkedSettlementUnavailable($ref,$reason==='-'?$phase:$reason);
            if(in_array($reply['_http_status']??null,[401,403,422],true))throw new RuntimeException('No s’ha autoritzat l’enllaç de pagament per a aquesta matrícula.',(int)$reply['_http_status']);
        }
        $url=$reply['url']??null;
        if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true||($reply['otp_required']??null)!==true
            ||($reply['id_insc']??null)!==$anchor||($reply['idpag']??null)!==$idpag
            ||!is_string($url)||!preg_match('~^https://pay-dev[.]prisma[.]cat/pagament/#(?:ci2[.]'.$idpag.'[.][a-f0-9]{64}|ci3[.][A-Za-z0-9_-]{39,252})$~D',$url))
            throw new RuntimeException('No es pot obtenir l’enllaç amb verificació del correu.',503);
        return ['url'=>$url,'otp_required'=>true];
    }

    /** Linked collection simulation only, through the FULL SIF read boundary. */
    public function previewManualLinkedSettlement(string $actorId,array $roles,int $anchor,array $collection):array
    {
        require_once __DIR__.'/ManualLinkedRuntime.php';
        $url=parse_url($this->studentEconomicsUrl);
        if($anchor<1||$anchor>2147483647||getenv('SIF_ENV')!=='development'
            ||!is_array($url)||($url['scheme']??'')!=='https'||($url['host']??'')!==ManualLinkedRuntime::payHost()
            ||($url['path']??'')!=='/api/students/economics.php'
            ||$this->studentEconomicsSignedPath!=='/api/students/economics.php'
            ||isset($url['user'])||isset($url['pass'])||isset($url['query'])||isset($url['fragment'])
            ||(isset($url['port'])&&$url['port']!==443))
            throw new RuntimeException('SIF linked settlement unavailable',503);
        $reply=$this->requestTo($this->studentEconomicsUrl,$this->studentEconomicsSignedPath,$actorId,$roles,
            ['action'=>'manual_linked_settlement_preview','id_insc'=>$anchor,'collection'=>$collection]);
        $http=$reply['_http_status']??0;
        if($http!==200||($reply['ok']??null)!==true){
            // Only fixed codes/references cross the channel. Never surface raw PAY or SQL errors.
            $ref=$reply['reference']??null;
            $ref=is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'-';
            $reason=$reply['code']??null;
            $reason=in_array($reason,['LINKED_SETTLEMENT_REVIEW','LINKED_SETTLEMENT_UNAVAILABLE','LINKED_SETTLEMENT_INVALID'],true)?$reason:'-';
            error_log(sprintf('INTRA_MANUAL_LINKED_REPLY http=%d code=%s pay_ref=%s',(int)$http,$reason,$ref));
            [$message,$code]=match($http){
                401,403=>['El SIF no ha autoritzat la consulta del cobrament amb els permisos de l’apartat.',403],
                409=>[match($reply['reason']??null){
                    'RECEIPT_SCOPE_REVIEW'=>'El SIF ha localitzat una referència de cobrament que no pot atribuir inequívocament a aquesta compra. Revisa-la; no registris el cobrament de nou.',
                    'RECEIPT_AMOUNT_MISMATCH'=>'L’import declarat no coincideix amb el cobrament que ja consta al SIF.',
                    'RECEIPT_DATE_MISMATCH'=>'La data declarada no coincideix amb el cobrament que ja consta al SIF.',
                    'PURCHASE_CHANGED'=>'La compra ha canviat durant la comprovació. Torna a cercar-la.',
                    default=>'El SIF ha detectat que cal revisar la conciliació del cobrament abans de continuar.',
                },409],
                400,422=>['Les dades del cobrament no són vàlides. Revisa la referència, la data i l’import.',422],
                default=>['No es pot completar la comprovació del cobrament al SIF.',503],
            };
            if($code===503&&$ref!=='-') {
                $phase=$reply['stage']??null;
                $phase=in_array($phase,['INITIAL','INPUT','WEB_CONNECTION','WEB_ROOT','WEB_MEMBERS','FAMILY',
                    'WEB_AMOUNTS','SIF_SNAPSHOT','SIF_RELATION_GRAPH','SIF_RECEIPT','SIF_RECEIPT_ALIASES',
                    'SIF_RECEIPT_OWNERSHIP','SIF_RECEIPT_LOTS','SIF_COVERAGE','SIF_FUNDS','SIF_SCOPE_RECEIPTS',
                    'SIF_INVOICES','POLICY','WEB_RECHECK','OBSERVATION','CANDIDATE'],true)?$phase:'UNKNOWN';
                throw new ManualLinkedSettlementUnavailable($ref,$phase);
            }
            throw new RuntimeException($message,$code);
        }
        if(($reply['coverage']??null)!=='MANUAL_LINKED_SETTLEMENT_PREVIEW'||($reply['id_insc']??null)!==$anchor
            ||($reply['plan']['simulation']??null)!==true||($reply['plan']['can_issue_invoice']??null)!==false||($reply['plan']['can_register_payment']??null)!==false)
            throw new RuntimeException('Resposta de comprovació del cobrament incompleta.',503);
        return $reply;
    }

    /** #2030: selected WEB enrollment and gift IDs only; never send a gift code. */
    public function readGiftRedemptionEvidence(string $actorId, array $roles, int $idInsc, ?int $giftId): string
    {
        if ($idInsc <= 0 || ($giftId !== null && $giftId <= 0)) throw new InvalidArgumentException('Invalid gift evidence scope', 422);
        $url = parse_url($this->studentEconomicsUrl);
        if (getenv('SIF_ENV') !== 'development'
            || !is_array($url) || ($url['scheme'] ?? '') !== 'https'
            || ($url['host'] ?? '') !== 'pay-dev.prisma.cat'
            || ($url['path'] ?? '') !== '/api/students/economics.php'
            || $this->studentEconomicsSignedPath !== '/api/students/economics.php'
            || isset($url['user']) || isset($url['pass']) || isset($url['query'])
            || isset($url['fragment']) || (isset($url['port']) && $url['port'] !== 443)) {
            throw new RuntimeException('SIF gift evidence transport unavailable', 503);
        }
        $response = $this->requestTo($this->studentEconomicsUrl, $this->studentEconomicsSignedPath,
            $actorId, $roles, ['action' => 'gift_redemption_evidence', 'id_insc' => $idInsc, 'gift_id' => $giftId]);
        if (($response['_http_status'] ?? null) !== 200 || ($response['ok'] ?? null) !== true
            || ($response['coverage'] ?? null) !== 'GIFT_REDEMPTION_EVIDENCE'
            || ($response['id_insc'] ?? null) !== $idInsc || !array_key_exists('gift_id', $response)
            || $response['gift_id'] !== $giftId
            || !in_array($response['state'] ?? null, $giftId === null
                ? ['NO_EVIDENCE','SIF_WITHOUT_WEB','CHANGE_REVIEW','CHANGE_UNVERIFIED','RIGHT_MOVED','REVIEW']
                : ['CONSUMED_VERIFIED','HISTORICAL_WEB_ONLY','CHANGE_REVIEW','CHANGE_UNVERIFIED','RIGHT_TRANSFERRED','REVIEW'], true)) {
            throw new RuntimeException('SIF gift evidence unavailable', 503);
        }
        return $response['state'];
    }

    /** Only authenticated UC004 candidate IDs; no fiscal or WEB mutation. */
    public function uc004SearchCoverage(string $actorId,array $roles,array $ids):array
    {
        if ($this->devScope!=='UC004' || !array_is_list($ids) || count($ids)<1 || count($ids)>500
            || count(array_unique($ids,SORT_REGULAR))!==count($ids))
            throw new RuntimeException('UC004 coverage request unavailable',503);
        foreach ($ids as $id) if (!is_int($id) || $id<1 || $id>2147483647)
            throw new RuntimeException('UC004 coverage request unavailable',503);
        $reply=$this->request($actorId,$roles,['action'=>'search_coverage','inscription_ids'=>$ids]);
        $covered=$reply['covered_ids']??null;
        if (($reply['_http_status']??null)!==200 || ($reply['ok']??null)!==true
            || ($reply['inscription_ids']??null)!==$ids || !is_array($covered) || !array_is_list($covered))
            throw new RuntimeException('UC004 coverage response unavailable',503);
        $seen=[];
        foreach ($covered as $id) {
            if (!is_int($id) || !in_array($id,$ids,true) || isset($seen[$id]))
                throw new RuntimeException('UC004 coverage response unavailable',503);
            $seen[$id]=true;
        }
        return $covered;
    }

    public function previewInvoiceBeforePayment(
        string $actorId,
        array $roles,
        array $inscriptionIds,
        int $entityId,
        string $observations = '',
        array $fiscalContext = []
    ): array {
        return $this->request($actorId, $roles, array_merge([
            'contract_version' => array_key_exists('multiline', $fiscalContext) ? 'UC004-V7' : (array_key_exists('responsible_contact', $fiscalContext) ? 'UC004-V6' : (array_key_exists('additional_detail', $fiscalContext) ? 'UC004-V5' : (($fiscalContext['mail_review'] ?? null) === true ? 'UC004-V4' : (array_key_exists('e_fact', $fiscalContext)
                ? self::UC004_E_FACT_CONTRACT_VERSION
                : (array_intersect(array_keys($fiscalContext),
                    ['billing_country', 'billing_id_type', 'billing_id_country', 'billing_document']) !== []
                    ? self::UC004_RECIPIENT_CONTRACT_VERSION : self::UC004_CONTRACT_VERSION))))),
            'action' => 'preview',
            'inscription_ids' => array_values($inscriptionIds),
            'entity_id' => $entityId,
            'observations' => trim($observations),
        ], $this->uc004FiscalContext($fiscalContext, false)));
    }

    public function confirmInvoiceBeforePayment(
        string $actorId,
        array $roles,
        array $inscriptionIds,
        int $entityId,
        string $expectedFingerprint,
        string $observations = '',
        array $fiscalContext = []
    ): array {
        return $this->request($actorId, $roles, array_merge([
            'contract_version' => array_key_exists('multiline', $fiscalContext) ? 'UC004-V7' : (array_key_exists('responsible_contact', $fiscalContext) ? 'UC004-V6' : (array_key_exists('additional_detail', $fiscalContext) ? 'UC004-V5' : (($fiscalContext['mail_review'] ?? null) === true ? 'UC004-V4' : (array_key_exists('e_fact', $fiscalContext)
                ? self::UC004_E_FACT_CONTRACT_VERSION : self::UC004_RECIPIENT_CONTRACT_VERSION)))),
            'action' => 'confirm',
            'inscription_ids' => array_values($inscriptionIds),
            'entity_id' => $entityId,
            'expected_fingerprint' => strtolower(trim($expectedFingerprint)),
            'observations' => trim($observations),
        ], $this->uc004FiscalContext($fiscalContext, true)));
    }

    /** UC-069: only explicitly accepted fiscal context enters the signed body. */
    private function uc004FiscalContext(array $input, bool $confirm): array
    {
        if (array_diff(array_keys($input), ['billing_province', 'confirmed_fiscal_snapshot', 'billing_country', 'billing_id_type', 'billing_id_country', 'billing_document', 'e_fact', 'mail_review', 'delivery', 'additional_detail', 'responsible_contact', 'multiline']) !== []) {
            throw new InvalidArgumentException('Unsupported UC004 fiscal context', 422);
        }
        $result = [];
        if (array_key_exists('e_fact', $input)) {
            if (!in_array($input['e_fact'], [0, 1], true)) {
                throw new InvalidArgumentException('Invalid UC004 e_fact', 422);
            }
            $result['e_fact'] = $input['e_fact'];
        }
        if (array_key_exists('mail_review', $input)) {
            if ($input['mail_review'] !== true || !isset($result['e_fact'])) throw new InvalidArgumentException('Invalid UC004 mail review',422);
            $result['mail_review'] = true;
            if ($confirm) {
                $choice = $input['delivery'] ?? null;
                if (!is_array($choice) || array_keys($choice) !== ['destination','fingerprint']
                    || !in_array($choice['destination'], ['CONTACT','GESTIO','NONE'], true)
                    || !is_string($choice['fingerprint']) || !preg_match('/^[a-f0-9]{64}$/D',$choice['fingerprint']))
                    throw new InvalidArgumentException('Invalid UC004 delivery choice',422);
                $result['delivery'] = $choice;
            } elseif (array_key_exists('delivery',$input)) throw new InvalidArgumentException('Unexpected UC004 delivery choice',422);
        } elseif (array_key_exists('delivery',$input)) throw new InvalidArgumentException('UC004 mail review required',422);
        if (array_key_exists('additional_detail', $input)) {
            $detail = $input['additional_detail'];
            if (($result['mail_review'] ?? null) !== true || !is_string($detail)
                || preg_match('//u', $detail) !== 1 || strlen($detail) > 500
                || preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u', $detail) === 1)
                throw new InvalidArgumentException('Invalid UC004 additional detail',422);
            $result['additional_detail'] = trim($detail);
        }
        if (array_key_exists('responsible_contact', $input)) {
            if (!array_key_exists('additional_detail', $result)) throw new InvalidArgumentException('UC004 grouped contact required',422);
            require_once __DIR__ . '/SifUc004IssueRequestValidator.php';
            $result['responsible_contact'] = SifUc004IssueRequestValidator::normalizeContact($input['responsible_contact']);
        }
        if (array_key_exists('multiline', $input)) {
            if (!array_key_exists('additional_detail', $result)) throw new InvalidArgumentException('UC004 grouped context required',422);
            require_once __DIR__ . '/SifUc004IssueRequestValidator.php';
            $result['multiline'] = SifUc004IssueRequestValidator::normalizeMultiline($input['multiline']);
        }
        if (array_key_exists('billing_province', $input)) {
            if (!is_string($input['billing_province'])) {
                throw new InvalidArgumentException('Invalid UC004 billing province', 422);
            }
            $province = trim($input['billing_province']);
            // The signed client must reject the same invalid provincial
            // inputs as the SIF receiver, also when mbstring is unavailable.
            $length = function_exists('mb_strlen')
                ? mb_strlen($province, 'UTF-8')
                : preg_match_all('/./us', $province);
            if (!is_int($length) || $length < 2 || $length > 100
                || preg_match('/[^\p{Z}\p{C}]/u', $province) !== 1
                || preg_match('/\p{Cf}/u', $province) === 1
                // Match UC-069's SIF/proxy XML-invalid Unicode guard before HMAC.
                || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $province) !== 1
                || preg_match('/[\x00-\x1f\x7f<>]/', $province) === 1) {
                throw new InvalidArgumentException('Invalid UC004 billing province', 422);
            }
            $result['billing_province'] = $province;
        }
        foreach (['billing_country', 'billing_id_type', 'billing_id_country'] as $field) {
            if (!array_key_exists($field, $input)) continue;
            if (!is_string($input[$field])) throw new InvalidArgumentException('Invalid UC004 ' . $field, 422);
            $value = strtoupper(trim($input[$field]));
            $valid = $field === 'billing_id_type'
                ? in_array($value, ['NIF', '02', '03', '04', '05', '06'], true)
                : preg_match('/^[A-Z]{2}$/D', $value) === 1;
            if (!$valid) throw new InvalidArgumentException('Invalid UC004 ' . $field, 422);
            $result[$field] = $value;
        }
        if (array_key_exists('billing_document', $input)) {
            $document = $input['billing_document'];
            if (!is_string($document)) {
                throw new InvalidArgumentException('Invalid UC004 billing document', 422);
            }
            $document = trim($document);
            $length = preg_match('//u', $document) === 1
                ? preg_match_all('/./us', $document) : false;
            if (!is_int($length) || $length < 1 || $length > 20
                || preg_match('/\\S/u', $document) !== 1
                || preg_match('/\\p{Cf}/u', $document) === 1
                || preg_match('/[\\x00-\\x1F\\x7F<>]/', $document) === 1
                || preg_match('/\\A[\\x{20}-\\x{D7FF}\\x{E000}-\\x{FFFD}\\x{10000}-\\x{10FFFF}]+\\z/uD', $document) !== 1) {
                throw new InvalidArgumentException('Invalid UC004 billing document', 422);
            }
            $type = $result['billing_id_type']
                ?? (($result['billing_country'] ?? 'ES') === 'ES' ? 'NIF' : null);
            if ($type === 'NIF' && preg_match('/^[A-Z0-9]{9}$/D', $document) !== 1) {
                throw new InvalidArgumentException('Invalid UC004 canonical NIF document', 422);
            }
            $result['billing_document'] = $document;
        }
        if ($confirm) {
            if (!isset($result['billing_country'])) throw new InvalidArgumentException('Explicit UC004 fiscal country is required', 422);
            if (($input['confirmed_fiscal_snapshot'] ?? null) !== true) {
                throw new InvalidArgumentException('Explicit UC004 fiscal acceptance is required', 422);
            }
            $result['confirmed_fiscal_snapshot'] = true;
        }
        return $result;
    }

    /**
     * UC-074 explicit human fiscal classification. Never infer invoice_type
     * from refund amounts or USOC cancellation. The SIF endpoint performs
     * independent fiscal permission and source-fingerprint verification.
     */
    public function approveFiscalCorrection(
        string $actorId,
        array $roles,
        string $uuidFactura,
        array $correction,
        array $classification,
        array $approvalEvidence,
        string $approvalRequestId
    ): array {
        $this->assertRectificationConfigured();

        return $this->requestTo(
            $this->rectificationUrl,
            $this->rectificationSignedPath,
            $actorId,
            $roles,
            [
                'action' => 'approve_classification',
                'approval_request_id' => trim($approvalRequestId),
                'uuid_factura' => trim($uuidFactura),
                'correction' => $correction,
                'classification' => $classification,
                'approval_evidence' => $approvalEvidence,
            ]
        );
    }

    /** Exact signed DEV UC005/UC074 workspace bridge, same fiscal owner. */
    public function manualWorkspaceRectification(string $actorId,array $roles,array $payload):array
    {
        require_once __DIR__.'/ManualLinkedRuntime.php';
        $path='/api/factures/rectify.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $p=parse_url($url);
        if(!is_array($p)||($p['scheme']??null)!=='https'
            ||($p['host']??null)!==ManualLinkedRuntime::payHost()||($p['path']??null)!==$path
            ||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])
            ||(isset($p['port'])&&$p['port']!==443))throw new RuntimeException('Rectificació manual necessita PAY DEV',503);
        return $this->requestTo($url,$path,$actorId,$roles,$payload+['manual_workspace'=>true]);
    }

    public function previewRectification(
        string $actorId,
        array $roles,
        string $uuidFactura,
        array $correction,
        string $classificationEventUuid
    ): array {
        $this->assertRectificationConfigured();

        return $this->requestTo(
            $this->rectificationUrl,
            $this->rectificationSignedPath,
            $actorId,
            $roles,
            [
                'action' => 'preview',
                'uuid_factura' => trim($uuidFactura),
                'correction' => $correction,
                'classification_event_uuid' => strtolower(trim($classificationEventUuid)),
            ]
        );
    }

    public function confirmRectification(
        string $actorId,
        array $roles,
        string $uuidFactura,
        array $correction,
        string $classificationEventUuid,
        string $expectedFingerprint
    ): array {
        $this->assertRectificationConfigured();

        return $this->requestTo(
            $this->rectificationUrl,
            $this->rectificationSignedPath,
            $actorId,
            $roles,
            [
                'action' => 'confirm',
                'uuid_factura' => trim($uuidFactura),
                'correction' => $correction,
                'classification_event_uuid' => strtolower(trim($classificationEventUuid)),
                'expected_fingerprint' => strtolower(trim($expectedFingerprint)),
            ]
        );
    }

    /** Only the DEV manual collection bridge; never send a bank payload
     * to the generic configured URL if the exact target is not PAY-DEV. */
    public function registerManualLinkedCollection(string $actorId,array $roles,array $payload):array
    {
        require_once __DIR__.'/ManualLinkedRuntime.php';
        ManualLinkedRuntime::assertWrite('COLLECTION');
        if(($payload['action']??null)==='CONFIRM_SHARED_WORKSPACE_COLLECTION')
            return $this->manualInvoiceWorkspace($actorId,$roles,$payload);
        $p=parse_url($this->paymentUrl);
        if(!is_array($p)||($p['scheme']??null)!=='https'
            ||($p['host']??null)!==ManualLinkedRuntime::payHost()||($p['path']??null)!=='/api/payments/register.php'
            ||$this->paymentSignedPath!=='/api/payments/register.php'||isset($p['user'])||isset($p['pass'])
            ||isset($p['query'])||isset($p['fragment'])||(isset($p['port'])&&$p['port']!==443)
            ||!is_array($payload['manual_linked_scope']??null))
            throw new RuntimeException('El registre vinculat necessita el SIF DEV',503);
        return $this->registerPayment($actorId,$roles,$payload);
    }

    public function registerPayment(
        string $actorId,
        array $roles,
        array $payload
    ): array {
        return $this->requestTo(
            $this->paymentUrl,
            $this->paymentSignedPath,
            $actorId,
            $roles,
            $payload
        );
    }

    /**
     * Signed back-office transfer capture. Never transmits browser-supplied
     * per-enrollment allocations; SIF freezes and orders those itself.
     * The recorded payer is a staff declaration from the receipt, not a
     * certified bank-account holder.
     */
    /**
     * SIF read-only scope lookup for a PACK/GRUP receipt.
     * This does not authorize posting or promise that a balance remains.
     */
    /**
     * Staff-only legacy V1 evidence; HMAC signed, no PAY/browser token and no
     * authority to issue invoice or initiate payment.
     */
    public function previewLegacyPaymentRecovery(
        string $actorId, array $roles, string $identityType, int $id
    ): array {
        require_once __DIR__ . '/LegacyPaymentRecoveryIntranetGate.php';
        // Converts only an already validated server-side identity. Browser
        // cannot pass amount, raw V1 token or an authority-bearing field.
        LegacyPaymentRecoveryIntranetGate::assertEnabled($_SERVER);
        $validated = LegacyPaymentRecoveryIntranetGate::normalize([
            'identity_type' => $identityType,
            'id' => (string) $id,
        ]);
        $path = trim((string) (getenv('SIF_INTERNAL_LEGACY_RECOVERY_SIGNED_PATH')
            ?: '/api/payments/legacy-recovery-preview.php'));
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, $validated);
    }

    public function previewOrderedSharedReceipt(
        string $actorId, array $roles, string $uuidFactura
    ): array {
        $path = trim((string) (getenv('SIF_INTERNAL_SHARED_PREVIEW_SIGNED_PATH')
            ?: '/api/payments/shared-receipt-preview.php'));
        $url = trim((string) (getenv('SIF_SHARED_PREVIEW_API_URL')
            ?: $this->urlWithPath($this->url, $path, $this->signedPath)));
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, [
            'action' => 'preview',
            'uuid_factura' => strtolower(trim($uuidFactura)),
        ]);
    }

    public function registerOrderedSharedReceipt(
        string $actorId, array $roles, array $receipt
    ): array {
        $path = trim((string) (getenv('SIF_INTERNAL_BANK_RECEIPT_SIGNED_PATH')
            ?: '/api/payments/bank-receipt.php'));
        $url = trim((string) (getenv('SIF_BANK_RECEIPT_API_URL')
            ?: $this->urlWithPath($this->url, $path, $this->signedPath)));
        $this->assertSecureUrl($url);
        $receipt['action'] = 'ordered_shared';
        return $this->requestTo($url, $path, $actorId, $roles, $receipt);
    }

    /** FAC-001 signed observation, never the durable reconciliation command. */
    public function inspectTpvFile(string $actorId,array $roles,array $payload): array
    {
        return self::inspectTpvAtOrigin($this->url,$this->keyId,$this->secret,$this->timeout,$actorId,$roles,$payload);
    }

    /**
     * The TPV inspection needs only its fixed DEV destination and the shared
     * HMAC credentials. Do not initialize unrelated write/query endpoints:
     * their absent or invalid optional URLs must not disable FAC-001.
     */
    public static function inspectTpvFileFromRuntime(string $actorId,array $roles,array $payload): array
    {
        $runtime=self::tpvRuntimeConfiguration();
        if (isset($runtime['_tpv_failure'])) return $runtime;
        return self::inspectTpvAtOrigin($runtime['url'],$runtime['key_id'],$runtime['secret'],30,$actorId,$roles,$payload);
    }

    private static function tpvRuntimeConfiguration(): array
    {
        if (getenv('SIF_ENV')!=='development') return ['ok'=>false,'_tpv_failure'=>'CLIENT_ENVIRONMENT'];
        // Explicit origins must still be correct. When no generic query URL
        // is configured, this DEV-only route has its own canonical origin.
        $url=trim((string)getenv('SIF_INTERNAL_API_URL'));
        if ($url==='') $url=trim((string)getenv('SIF_INTERNAL_QUERY_API_URL'));
        if ($url==='') $url='https://pay-dev.prisma.cat';
        if (!self::isTpvDevOrigin($url)) return ['ok'=>false,'_tpv_failure'=>'CLIENT_ENVIRONMENT'];
        $keyId=trim((string)getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret=(string)getenv('SIF_INTERNAL_API_SECRET');
        if ($keyId==='' || $secret==='' || preg_match('/[\x00-\x1f\x7f]/',$keyId))
            return ['ok'=>false,'_tpv_failure'=>'CLIENT_CONFIG'];
        return ['url'=>$url,'key_id'=>$keyId,'secret'=>$secret];
    }

    private static function isTpvDevOrigin(string $url): bool
    {
        $base=parse_url($url);
        return is_array($base)
            && strtolower((string)($base['scheme']??''))==='https'
            && strtolower((string)($base['host']??''))==='pay-dev.prisma.cat'
            && (!isset($base['port']) || $base['port']===443)
            && !isset($base['user']) && !isset($base['pass']) && !isset($base['query']) && !isset($base['fragment']);
    }

    private static function inspectTpvAtOrigin(string $url,string $keyId,string $secret,int $timeout,string $actorId,array $roles,array $payload): array
    {
        $path='/api/payments/inspect-tpv.php';
        if (getenv('SIF_ENV')!=='development' || !self::isTpvDevOrigin($url))
            return ['ok'=>false,'_tpv_failure'=>'CLIENT_ENVIRONMENT'];
        try {
            return self::requestSigned('https://pay-dev.prisma.cat'.$path,$path,$actorId,$roles,$payload,$keyId,$secret,$timeout,true);
        } catch (Throwable $error) {
            // Do not surface transport messages (URLs, headers or secrets).
            return ['ok'=>false,'_tpv_failure'=>'TRANSPORT'];
        }
    }

    public function reconcileTpvFile(
        string $actorId,
        array $roles,
        array $payload
    ): array {
        return $this->requestTo(
            $this->paymentReconciliationUrl,
            $this->paymentReconciliationSignedPath,
            $actorId,
            $roles,
            $payload
        );
    }

    public function previewCredit(string $actorId, array $roles, string $uuidCredit, string $uuidFactura, array $payment): array
    {
        return $this->requestTo($this->creditApplyUrl, $this->creditApplySignedPath, $actorId, $roles, [
            'action' => 'preview_credit', 'uuid_credit' => $uuidCredit,
            'uuid_factura' => $uuidFactura, 'payment' => $payment,
        ]);
    }

    public function applyCredit(
        string $actorId,
        array $roles,
        string $uuidCredit,
        string $uuidFactura,
        array $payment
    ): array {
        return $this->requestTo(
            $this->creditApplyUrl,
            $this->creditApplySignedPath,
            $actorId,
            $roles,
            [
                'action' => 'apply_credit',
                'uuid_credit' => trim($uuidCredit),
                'uuid_factura' => trim($uuidFactura),
                'payment' => $payment,
            ]
        );
    }

    /**
     * DEV-only manual invoice route, signed with the existing SIF HMAC
     * credentials. Intranet never constructs or writes fiscal invoice rows.
     */
    public function manualInvoiceWorkspace(
        string $actorId, array $roles, array $request
    ): array {
        $path='/api/factures/manual-workspace.php';
        if(($request['action']??null)==='EXTERNAL_TPV_WORKSPACE'&&getenv('SIF_ENV')!=='development')throw new RuntimeException('Revisió privada només disponible a DEV',503);
        if(getenv('SIF_ENV')==='development' && ($this->url!=='https://pay-dev.prisma.cat/api/factures/query.php'
            || $this->signedPath!=='/api/factures/query.php' || $this->keyId==='' || $this->secret==='')) {
            throw new RuntimeException('Transport de factura manual DEV no configurat',503);
        }
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        $base=parse_url($this->url);
        $target=parse_url($url);
        if (!is_array($base) || !is_array($target)
            || ($base['host']??null)!==($target['host']??null)
            || ($target['path']??null)!==$path
            || isset($target['query']) || isset($target['fragment'])) {
            throw new RuntimeException('Manual invoice SIF origin mismatch');
        }
        if (in_array(getenv('SIF_ENV'),['preproduction','production'],true)) {
            require_once __DIR__.'/TransitionalBusinessRuntime.php';
            require_once __DIR__.'/ManualLinkedRuntime.php';
            $action=$request['action']??null;
            $legacy=in_array($action,['UC004_WORKSPACE_PREVIEW','UC004_WORKSPACE_STATUS','UC004_WORKSPACE_RECENT'],true)&&TransitionalBusinessRuntime::enabled('MANUAL_UC004');
            $linked=in_array($action,['LINKED_INVOICE_MAIL_PREVIEW','LINKED_INVOICE_MAIL_QUEUE','TPV_WORKSPACE_INSPECT','TPV_WORKSPACE_ENQUEUE','SHARED_WORKSPACE_RECOVER_PROJECTION','SHARED_WORKSPACE_PREVIEW','SHARED_WORKSPACE_FISCAL_PREVIEW','CONFIRM_SHARED_WORKSPACE_FISCAL','SHARED_WORKSPACE_FISCAL_STATUS','SHARED_WORKSPACE_FISCAL_RECENT','HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW','CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT','HISTORICAL_RECEIPT_ASSIGNMENT_STATUS','HISTORICAL_RECEIPT_ASSIGNMENT_RECENT','HISTORICAL_FISCAL_PREVIEW','CONFIRM_HISTORICAL_FISCAL','HISTORICAL_FISCAL_STATUS','HISTORICAL_FISCAL_RECENT','CONFIRM_SHARED_WORKSPACE_COLLECTION','LINKED_COLLECTION_STATUS','LINKED_COLLECTION_RECENT','UC023_WORKSPACE_PREVIEW','UC004_WORKSPACE_PREVIEW','UC004_WORKSPACE_STATUS','UC004_WORKSPACE_RECENT','UC023_LATER_WORKSPACE_PREVIEW','UC023_WORKSPACE_STATUS','UC023_WORKSPACE_RECENT','UC023_WORKSPACE_POSTCOMMIT_RECOVERY'],true);
            if ((!$legacy&&!(ManualLinkedRuntime::readEnabled()&&$linked))||$url!=='https://'.TransitionalBusinessRuntime::payHost().$path)
                throw new RuntimeException('Manual linked terminal not qualified',503);
            return $this->manualWorkspaceResponse($url,$path,$actorId,$roles,$request);
        }
        if (in_array($request['action']??null,['SPECIALIST_WORKSPACE_PREVIEW','CONFIRM_SPECIALIST_WORKSPACE','SPECIALIST_WORKSPACE_ORDER','SPECIALIST_WORKSPACE_ORDER_ENQUEUE','SPECIALIST_WORKSPACE_STATUS','SPECIALIST_WORKSPACE_RECENT','SPECIALIST_WORKSPACE_RECOVER_PROJECTION','LINKED_INVOICE_MAIL_PREVIEW','LINKED_INVOICE_MAIL_QUEUE','TPV_WORKSPACE_INSPECT','TPV_WORKSPACE_ENQUEUE','SHARED_WORKSPACE_RECOVER_PROJECTION','SHARED_WORKSPACE_PREVIEW','SHARED_WORKSPACE_FISCAL_PREVIEW','CONFIRM_SHARED_WORKSPACE_FISCAL','SHARED_WORKSPACE_FISCAL_STATUS','SHARED_WORKSPACE_FISCAL_RECENT','HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW','CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT','HISTORICAL_RECEIPT_ASSIGNMENT_STATUS','HISTORICAL_RECEIPT_ASSIGNMENT_RECENT','HISTORICAL_FISCAL_PREVIEW','CONFIRM_HISTORICAL_FISCAL','HISTORICAL_FISCAL_STATUS','HISTORICAL_FISCAL_RECENT','CONFIRM_SHARED_WORKSPACE_COLLECTION','LINKED_COLLECTION_STATUS','LINKED_COLLECTION_RECENT','UC023_WORKSPACE_PREVIEW','UC004_WORKSPACE_PREVIEW','UC004_WORKSPACE_STATUS','UC004_WORKSPACE_RECENT','UC023_LATER_WORKSPACE_PREVIEW','UC023_WORKSPACE_STATUS','UC023_WORKSPACE_RECENT','UC023_WORKSPACE_POSTCOMMIT_RECOVERY'],true)
            && (getenv('SIF_ENV')!=='development'||($target['host']??null)!=='pay-dev.prisma.cat'
                ||($target['scheme']??null)!=='https'||isset($target['user'])||isset($target['pass'])
                ||(isset($target['port'])&&$target['port']!==443))) {
            throw new RuntimeException('La recuperació vinculada necessita el SIF DEV',503);
        }
        return $this->manualWorkspaceResponse($url,$path,$actorId,$roles,$request);
    }


    /** Private correlation with PAY; never log the submitted invoice, DS_ORDER or contact. */
    private function manualWorkspaceResponse(string $url,string $path,string $actorId,array $roles,array $request):array
    {
        $reply=$this->requestTo($url,$path,$actorId,$roles,$request);
        if(($reply['_http_status']??0)!==200||($reply['ok']??null)!==true){
            $action=$request['action']??null;
            $ref=$reply['reference']??null;
            error_log(sprintf('INTRA_MANUAL_WORKSPACE_REPLY action=%s http=%d pay_ref=%s',
                is_string($action)&&preg_match('/^[A-Za-z][A-Za-z0-9_]{0,59}$/D',$action)?strtoupper($action):'UNKNOWN',
                (int)($reply['_http_status']??0),
                is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'-'));
        }
        return $reply;
    }

    public function issueInvoiceWithPayment(
        string $actorId,
        array $roles,
        array $invoicePayload,
        array $payment
    ): array {
        $invoicePayload['payment'] = $payment;

        return $this->requestTo(
            $this->invoiceIssueUrl,
            $this->invoiceIssueSignedPath,
            $actorId,
            $roles,
            $invoicePayload
        );
    }

    public function previewCourseChange(string $actorId, array $roles, array $payload): array
    {
        if ($this->courseChangeUrl === '') {
            throw new RuntimeException('SIF course change API is not configured');
        }

        return $this->requestTo(
            $this->courseChangeUrl,
            $this->courseChangeSignedPath,
            $actorId,
            $roles,
            $payload
        );
    }

    /** Dedicated transitional UC071 driver. No definitive command or credit fallback. */
    public function advanceTransitionalCourseChange(string $actorId,array $roles,int $origin,string $key,string $inputHash):array
    {
        $url=trim((string)(getenv('SIF_TRANSITIONAL_COURSE_CHANGE_API_URL')?:''));
        if (getenv('SIF_ENV')!=='development'||$url==='') throw new RuntimeException('Transitional course change API unavailable');
        $this->assertSecureUrl($url);
        if (parse_url($url,PHP_URL_SCHEME)!=='https'
            ||parse_url($url,PHP_URL_HOST)!=='pay-dev.prisma.cat'
            ||!in_array(parse_url($url,PHP_URL_PORT),[null,443],true)
            ||parse_url($url,PHP_URL_PATH)!=='/api/course-changes/transitional-advance.php'
            ||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null
            ||parse_url($url,PHP_URL_QUERY)!==null||parse_url($url,PHP_URL_FRAGMENT)!==null)
            throw new RuntimeException('Invalid transitional course change route');
        return $this->requestTo($url,'/api/course-changes/transitional-advance.php',$actorId,$roles,
            ['origin'=>$origin,'operation_key'=>$key,'input_hash'=>$inputHash]);
    }

    /** Private UC071 notice capability; never expose its result to a browser. */
    public function unpaidTransitionalCourseChangeInvitation(string $actorId,array $roles,array $payload):string
    {
        $base=trim((string)(getenv('SIF_TRANSITIONAL_COURSE_CHANGE_API_URL')?:''));
        $path='/api/course-changes/transitional-unpaid-invitation.php';
        if (getenv('SIF_ENV')!=='development'||parse_url($base,PHP_URL_SCHEME)!=='https'
            ||parse_url($base,PHP_URL_HOST)!=='pay-dev.prisma.cat'
            ||!in_array(parse_url($base,PHP_URL_PORT),[null,443],true)
            ||parse_url($base,PHP_URL_PATH)!=='/api/course-changes/transitional-advance.php'
            ||parse_url($base,PHP_URL_USER)!==null||parse_url($base,PHP_URL_PASS)!==null
            ||parse_url($base,PHP_URL_QUERY)!==null||parse_url($base,PHP_URL_FRAGMENT)!==null)
            throw new RuntimeException('Invalid private unpaid invitation route');
        $reply=$this->requestTo('https://pay-dev.prisma.cat'.$path,$path,$actorId,$roles,$payload);
        $url=$reply['url']??null;
        if (($reply['_http_status']??null)!==200||($reply['ok']??null)!==true
            ||($reply['status']??null)!=='INVITATION_VERIFIED'||!is_string($url)
            ||!str_starts_with($url,'https://pay-dev.prisma.cat/pagament/#')
            ||strlen($url)<=strlen('https://pay-dev.prisma.cat/pagament/#')||strlen($url)>4096
            ||preg_match('/[\x00-\x20\\\\]/',$url))
            throw new RuntimeException('Private unpaid invitation unavailable');
        return $url;
    }

    public function confirmCourseChange(string $actorId, array $roles, array $payload): array
    {
        return $this->manageCourseChange($actorId, $roles, 'confirm', $payload);
    }

    public function completeCourseChangeFiscal(string $actorId, array $roles, array $payload): array
    {
        return $this->manageCourseChange($actorId, $roles, 'fiscal_complete', $payload);
    }

    /**
     * UC-006: only the authenticated backend may attest an inactive target.
     * The SIF endpoint still independently validates the stored event state.
     */
    public function reserveCourseChangeTarget(string $actorId, array $roles, array $payload): array
    {
        return $this->manageCourseChange($actorId, $roles, 'target_reserve', $payload);
    }

    public function completeCourseChangeEconomic(string $actorId, array $roles, array $payload): array
    {
        return $this->manageCourseChange($actorId, $roles, 'economic_complete', $payload);
    }

    public function completeCourseChangeAcademic(string $actorId, array $roles, array $payload): array
    {
        return $this->manageCourseChange($actorId, $roles, 'academic_complete', $payload);
    }

    public function courseChangeStatus(string $actorId, array $roles, string $uuidEvent): array
    {
        return $this->manageCourseChange($actorId, $roles, 'status', [
            'uuid_event' => strtolower(trim($uuidEvent)),
        ]);
    }

    private function manageCourseChange(
        string $actorId,
        array $roles,
        string $action,
        array $payload
    ): array {
        if ($this->courseChangeManageUrl === '') {
            throw new RuntimeException('SIF course change manage API is not configured');
        }

        $payload['action'] = $action;

        return $this->requestTo(
            $this->courseChangeManageUrl,
            $this->courseChangeManageSignedPath,
            $actorId,
            $roles,
            $payload
        );
    }

    private bool $individualCancellation=false;

    /** Private server-side context and narrow DEV transport. Never accepted
     * from the AJAX body; do not require configuration for unrelated writers. */
    public static function forIndividualCancellation():self
    {
        $client=new self(timeout:30,devScope:'UC006_INDIVIDUAL');
        $client->individualCancellation=true;
        return $client;
    }

    public function hasIndividualCancellationContext(): bool
    {
        return $this->individualCancellation && $this->devScope==='UC006_INDIVIDUAL';
    }

    public function manageEnrollmentCancellation(
        string $actorId,
        array $roles,
        array $payload
    ): array {
        if ($this->cancellationUrl === '' || $this->cancellationSignedPath === '') {
            throw new RuntimeException('SIF enrollment cancellation API is not configured');
        }

        if ($this->individualCancellation && in_array($payload['action']??null,['status','preview','specialist_preview'],true)) {
            $payload['individual_preparation']=true;
        }
        if ($this->cur010CommandContext!==null) {
            if ($this->devScope!=='CUR010'||array_key_exists('cur010_context',$payload))
                throw new RuntimeException('CUR010_CHILD_BINDING_UNVERIFIED',409);
            $payload['cur010_context']=($this->cur010CommandContext)();
        }
        try {
            $reply=$this->requestTo($this->cancellationUrl,$this->cancellationSignedPath,$actorId,$roles,$payload);
        } catch (Throwable $e) {
            if ($this->cur010CommandContext!==null) {
                require_once __DIR__.'/EnrollmentCancellationWorkflow.php';
                EnrollmentCancellationWorkflow::assertScopedPayReply($payload,['_http_status'=>0]);
            }
            throw $e;
        }
        if ($this->cur010CommandContext!==null) {
            require_once __DIR__.'/EnrollmentCancellationWorkflow.php';
            EnrollmentCancellationWorkflow::assertScopedPayReply($payload,$reply);
        }
        return $reply;
    }

    /** FAC-027: no browser-selected stage, endpoint, actor or financial data. */
    public function viewFinalDebtClaimHistory(string $actorId, array $roles, int $id): array
    {
        if ($id < 1) throw new InvalidArgumentException('Invalid inscription', 422);
        $path = '/api/debt-claims/manage.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, [
            'action'=>'view_final_history','source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,
        ]);
    }

    /** Only the fixed FINAL actions from the authenticated FAC027 adapter. */
    public function finalDebtClaimCommand(string $actorId,array $roles,int $id,string $action,
        ?string $ticket=null,?array $moodle=null,?string $cancellationRequest=null): array
    {
        if($id<1||!in_array($action,['preview_final','preview_final_cancellation','review_shared_final_cancellation','execute_final','queue_final','bind_final_cancellation','check_final_cancellation','queue_final_cancellation'],true)
            ||(in_array($action,['preview_final','preview_final_cancellation','review_shared_final_cancellation'],true)?($ticket!==null||$moodle!==null):(!is_string($ticket)||preg_match('/^[a-f0-9]{64}$/D',$ticket)!==1))
            ||(($action==='queue_final')!==($moodle!==null))
            || (in_array($action,['bind_final_cancellation','check_final_cancellation','queue_final_cancellation'],true) !== (is_string($cancellationRequest)&&preg_match('/^CANCEL-[a-f0-9]{32}$/D',$cancellationRequest)===1))
            || ($cancellationRequest!==null && !in_array($action,['bind_final_cancellation','check_final_cancellation','queue_final_cancellation'],true))) throw new InvalidArgumentException('Invalid FINAL command',422);
        $path='/api/debt-claims/manage.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        $payload=['action'=>$action,'source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id];
        if($ticket!==null) $payload['ticket']=$ticket;
        if($moodle!==null) $payload['moodle']=$moodle;
        if($cancellationRequest!==null) $payload['cancellation_request']=$cancellationRequest;
        return $this->requestTo($url,$path,$actorId,$roles,$payload);
    }

    /** Only receipt inspection/reconciliation, or an explicit DEV QA handoff. */
    public function inspectFinalDebtClaimDelivery(string $actorId,array $roles,int $id,string $uuid,bool $reconcile,bool $sendQa=false): array
    {
        if($sendQa&&($reconcile||getenv('SIF_ENV')!=='development'||getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'))
            throw new RuntimeException('FINAL QA delivery unavailable',503);
        if($id<1||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)!==1)
            throw new InvalidArgumentException('Invalid FINAL delivery identity',422);
        $path='/api/debt-claims/manage.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url,$path,$actorId,$roles,[
            'action'=>'deliver_final','source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,
            'uuid_notification'=>$uuid,'mode'=>$sendQa?'send_qa':($reconcile?'reconcile':'dry_run')
        ]);
    }

    /** Read the original CUR010 child using the existing signed UC006
     * boundary. No manifest, amounts or approval supplied by the caller. */
    public function readCourseCancellationChild(string $actorId,array $roles,string $event,string $edition,int $id):array
    {
        if (getenv('SIF_ENV')!=='development' || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$event)
            || !preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition) || $id<1 || $id>2147483647)
            throw new RuntimeException('CUR010 child lookup unavailable',503);
        $reply=$this->manageEnrollmentCancellation($actorId,$roles,
            ['action'=>'course_cancellation_child','event_id'=>$event,'edition'=>$edition,'id_insc'=>$id]);
        if (($reply['_http_status']??null)!==200 || ($reply['ok']??null)!==true || ($reply['read_only']??null)!==true
            || !is_array($reply['child']??null))
            throw new RuntimeException('CUR010 original child unavailable',409);
        return $reply['child'];
    }

    /** UC-075 uses the existing HMAC transport and a dedicated fiscal path. */
    public function manageFiscalRecordCorrection(string $actorId, array $roles, array $payload): array
    {
        $path = '/api/factures/fiscal-record-correction.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url, $path, $actorId, $roles, $payload);
    }

    private function assertRectificationConfigured(): void
    {
        if ($this->rectificationUrl === '' || $this->rectificationSignedPath === '') {
            throw new RuntimeException('SIF rectification API is not configured');
        }
    }

    /**
     * Trusted backoffice only. Invalidates the ORIGINAL enrollment IDPAG
     * authorization, not the course debt, invoice or already collected money.
     * The SIF will bind the action to the signed actor identity.
     */
    /** Minimal SIF identity preflight; does not inspect or alter fiscal debt. */
    public function previewOriginalCoursePaymentLink(
        string $actorId, array $roles, int $idInsc, int $idpag
    ): array {
        return $this->requestOriginalCoursePaymentLink(
            $actorId, $roles, $idInsc, $idpag, 'ADMIN_INVALIDATION', 'CURS', true
        );
    }

    public function blockOriginalCoursePaymentLink(
        string $actorId,
        array $roles,
        int $idInsc,
        int $idpag,
        string $reasonCode,
        string $sourceType = 'CURS'
    ): array {
        return $this->requestOriginalCoursePaymentLink(
            $actorId, $roles, $idInsc, $idpag, $reasonCode, $sourceType, false
        );
    }

    private function requestOriginalCoursePaymentLink(
        string $actorId,
        array $roles,
        int $idInsc,
        int $idpag,
        string $reasonCode,
        string $sourceType,
        bool $preview
    ): array {
        if ($idInsc <= 0 || $idpag <= 0
            || !in_array($sourceType, ['CURS', 'USOC_ALUMNE'], true)
        ) {
            throw new InvalidArgumentException('Invalid original payment link identity');
        }
        // A bulk child already has a canonical UC006 owner with live CUR010
        // ACL, admitted root and lease. Don't send it through the separate
        // payment-link admin endpoint or ask for an unrelated role grant.
        if ($this->devScope==='CUR010') {
            if (!$this->hasCourseCancellationContext())
                throw new RuntimeException('CUR010_CHILD_BINDING_UNVERIFIED',409);
            return $this->manageEnrollmentCancellation($actorId,$roles,[
                'action'=>$preview?'link_preview':'link_block',
                'id_insc'=>$idInsc,'idpag'=>$idpag,'source_type'=>$sourceType,'reason_code'=>$reasonCode,
            ]);
        }
        $signedPath = trim((string) (
            getenv('SIF_INTERNAL_PAYMENT_LINK_BLOCK_SIGNED_PATH')
            ?: '/api/redsys/payment-link/block.php'
        ));
        if ($signedPath !== '/api/redsys/payment-link/block.php') {
            throw new RuntimeException('Unexpected signed payment link block path');
        }
        $url = trim((string) (
            getenv('SIF_PAYMENT_LINK_BLOCK_API_URL')
            ?: $this->urlWithPath($this->url, $signedPath, $this->signedPath)
        ));
        $this->assertSecureUrl($url);
        $parts = parse_url($url);
        $base = parse_url($this->url);
        if (!is_array($parts) || !is_array($base)
            || strtolower((string) ($parts['host'] ?? '')) !== strtolower((string) ($base['host'] ?? ''))
            || ($parts['path'] ?? '') !== $signedPath
            || isset($parts['query']) || isset($parts['fragment'])
        ) {
            throw new RuntimeException('Payment link block URL must use the configured SIF endpoint');
        }
        // Validate legacy pins above even in DEV. Never retry a refused
        // command via the administrative endpoint or the bulk child owner.
        if ($this->hasIndividualCancellationContext()) {
            $pay='https://'.TransitionalBusinessRuntime::payHost();
            if (!in_array($url,[$pay.$signedPath,$pay.':443'.$signedPath],true)
                || $sourceType!=='CURS' || $reasonCode!==($preview?'ADMIN_INVALIDATION':'WITHDRAWAL')
                || !in_array('INTRANET_PAYMENT_LINK_REVOCATION_GRANTED',$roles,true)
                || in_array('PAYMENT_CHANNEL',$roles,true))
                throw new RuntimeException('Individual payment link scope unavailable',403);
            return $this->manageEnrollmentCancellation($actorId,$roles,[
                'action'=>$preview?'individual_link_preview':'individual_link_block',
                'id_insc'=>$idInsc,'idpag'=>$idpag,
            ]);
        }
        $payload=[
            'action' => $preview ? 'preview_original_course_link' : 'block_original_course_link',
            'source_type' => $sourceType,
            'source_id' => (string) $idInsc,
            'idpag' => $idpag,
            'reason_code' => $reasonCode,
        ];
        return $this->requestTo($url,$signedPath,$actorId,$roles,$payload);
    }

    /**
     * SIF finance-only withdrawal debt preview/prepare. The result never
     * includes a bearer link or a REDSYS order; PREPARED is non-payable.
     */
    public function manageWithdrawnCourseDebt(
        string $actorId, array $roles, int $idInsc,
        string $action, ?string $fingerprint = null
    ): array {
        if ($idInsc < 1 || !in_array($action, ['preview', 'prepare'], true)) {
            throw new InvalidArgumentException('Invalid withdrawn-course debt request', 422);
        }
        $path = '/api/withdrawn-course-debt/manage.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        $base = parse_url($this->url);
        $target = parse_url($url);
        if (!is_array($base) || !is_array($target)
            || strtolower((string) ($target['host'] ?? ''))
                !== strtolower((string) ($base['host'] ?? ''))
            || ($target['path'] ?? '') !== $path
            || isset($target['query']) || isset($target['fragment'])
        ) {
            throw new RuntimeException('Withdrawn-course SIF endpoint origin mismatch');
        }
        $payload = ['action' => $action, 'id_insc' => $idInsc];
        if ($action === 'prepare') {
            if (!is_string($fingerprint) || preg_match('/^[0-9a-f]{64}$/D', $fingerprint) !== 1) {
                throw new InvalidArgumentException('Withdrawn debt preview fingerprint required', 422);
            }
            $payload['expected_fingerprint'] = $fingerprint;
        }
        return $this->requestTo($url, $path, $actorId, $roles, $payload);
    }

    /**
     * Cancels a NEW withdrawn-course bearer link, or a pending order only if
     * no Redsys bank notification/payment has been received yet.
     */
    public function cancelWithdrawnCourseDebtLink(
        string $actorId, array $roles, int $idInsc, string $uuidAuth
    ): array {
        if ($idInsc < 1 || preg_match('/^[a-f0-9-]{36}$/D', $uuidAuth) !== 1) {
            throw new InvalidArgumentException('Invalid withdrawn debt link cancellation scope', 422);
        }
        $path = '/api/withdrawn-course-debt/manage.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        $base = parse_url($this->url);
        $target = parse_url($url);
        if (!is_array($base) || !is_array($target)
            || strtolower((string) ($base['host'] ?? ''))
                !== strtolower((string) ($target['host'] ?? ''))
            || ($target['path'] ?? '') !== $path
            || isset($target['query']) || isset($target['fragment'])
        ) {
            throw new RuntimeException('Withdrawn debt cancellation endpoint origin mismatch');
        }
        return $this->requestTo($url, $path, $actorId, $roles, [
            'action' => 'cancel_link',
            'id_insc' => $idInsc,
            'uuid_auth' => $uuidAuth,
            'confirmed' => true,
        ]);
    }

    public function publishWithdrawnCourseDebtLink(
        string $actorId, array $roles, int $idInsc, string $uuidAuth
    ): array {
        if ($idInsc < 1 || preg_match('/^[a-f0-9-]{36}$/D', $uuidAuth) !== 1) {
            throw new InvalidArgumentException('Invalid withdrawn debt publication scope', 422);
        }
        $path = '/api/withdrawn-course-debt/manage.php';
        $url = $this->urlWithPath($this->url, $path, $this->signedPath);
        $this->assertSecureUrl($url);
        $base = parse_url($this->url);
        $target = parse_url($url);
        if (!is_array($base) || !is_array($target)
            || strtolower((string) ($base['host'] ?? ''))
                !== strtolower((string) ($target['host'] ?? ''))
            || ($target['path'] ?? '') !== $path
            || isset($target['query']) || isset($target['fragment'])
        ) {
            throw new RuntimeException('Withdrawn debt publication origin does not match SIF');
        }
        return $this->requestTo($url, $path, $actorId, $roles, [
            'action' => 'publish_link',
            'id_insc' => $idInsc,
            'uuid_auth' => $uuidAuth,
            'confirmed' => true,
        ]);
    }

    /**
     * One canonical HMAC feed for SIF incident notifications.
     * Callers must validate the allowed host and source environment independently.
     * This method reuses the existing signed transport and does not read details.
     */
    public function incidentSyncPage(
        string $actorId,
        array $roles,
        int $afterId = 0,
        int $limit = 50
    ): array {
        if ($afterId < 0 || $limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Invalid SIF incident sync paging');
        }
        $url = trim((string) (getenv('SIF_INTERNAL_INCIDENTS_URL') ?: ''));
        $path = trim((string) (
            getenv('SIF_INTERNAL_INCIDENT_SIGNED_PATH') ?: '/api/incidents/manage.php'
        ));
        $parts = parse_url($url);
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || (string) ($parts['path'] ?? '') !== $path
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || $url === '' || $path === '') {
            throw new RuntimeException('Unapproved SIF incident sync URL');
        }
        $this->assertSecureUrl($url);

        return $this->requestTo($url, $path, $actorId, $roles, [
            'action' => 'sync_page',
            'after_id' => $afterId,
            'limit' => $limit,
        ]);
    }

    private function request(string $actorId, array $roles, array $payload): array
    {
        return $this->requestTo($this->url, $this->signedPath, $actorId, $roles, $payload);
    }

    public function courseTerms(string $actor, array $roles, int $id, string $dni, array $command, ?string $ticket): array
    {
        $host='https://pay-dev.prisma.cat';
        $path='/api/students/course-terms.php';
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_COURSE_TERMS_DEV')!=='1'
            || $this->studentEconomicsUrl!==$host.'/api/students/economics.php') {
            throw new RuntimeException('Operació no disponible',503);
        }
        $reply=$this->requestTo($host.$path,$path,$actor,$roles,compact('id','dni','command','ticket'));
        $status=$reply['_http_status']??null;
        if ($status!==200 || ($reply['ok']??null)!==true || !is_array($reply['result']??null)) {
            throw new RuntimeException('Cal revisar les condicions de pagament.',in_array($status,[403,409,422],true)?$status:503);
        }
        return $reply['result'];
    }

    /** FAC-028 signed commands. Actor and URL permission are resolved in the private controller. */
    public function defaulterCommand(string $actorId,array $roles,int $id,string $category,?string $fingerprint=null): array
    {
        $path='/api/debt-claims/manage.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        $body=['action'=>$fingerprint===null?'preview_defaulter':'prepare_defaulter','id'=>$id,'reason'=>$category];
        if ($fingerprint!==null) $body['fingerprint']=$fingerprint;
        return $this->requestTo($url,$path,$actorId,$roles,$body);
    }

    /** Same UC012 worker as PR #2219, with FAC-028 route ACL at the AJAX boundary. */
    public function deliverDefaulterNotice(string $actorId,array $roles,string $uuid,string $mode): array
    {
        $path='/api/debt-claims/manage.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url,$path,$actorId,$roles,[
            'action'=>'deliver_reminder','uuid_notification'=>$uuid,'stage'=>'DEFAULTER','mode'=>$mode,
        ]);
    }

    public function reconcileSharedDefaulterReceipt(string $actorId,array $roles,int $id,string $receipt,string $amount): array
    {
        $path='/api/debt-claims/manage.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url,$path,$actorId,$roles,[
            'action'=>'reconcile_shared_defaulter','id'=>$id,'receipt'=>$receipt,'amount'=>$amount,
        ]);
    }

    public function reconcileDefaulterReceipt(string $actorId,array $roles,int $id,string $receipt,string $amount): array
    {
        $path='/api/claim-payments/register.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url,$path,$actorId,$roles,[
            'source_inscription_id'=>$id,'claim_case_id'=>'LEGACY-INSC:'.$id.':DEFAULTER',
            'external_receipt_type'=>'BANK_REFERENCE','external_receipt_id'=>$receipt,
            'reconcile_only'=>true,'payment'=>['amount'=>$amount],
        ]);
    }

    /** Existing UC024 receipt circuit; never issue a factura or mutate WEB here. */
    public function registerDefaulterReceipt(string $actorId,array $roles,int $id,string $invoice,string $receipt,array $payment): array
    {
        $path='/api/claim-payments/register.php';
        $url=$this->urlWithPath($this->url,$path,$this->signedPath);
        $this->assertSecureUrl($url);
        return $this->requestTo($url,$path,$actorId,$roles,[
            'source_inscription_id'=>$id,'claim_case_id'=>'LEGACY-INSC:'.$id.':DEFAULTER',
            'uuid_factura'=>$invoice,'external_receipt_type'=>'BANK_REFERENCE',
            'external_receipt_id'=>$receipt,'payment'=>$payment,
        ]);
    }

    private function requestTo(string $url, string $signedPath, string $actorId, array $roles, array $payload, bool $tpvDiagnostic = false): array
    {
        $this->assertScopedRequest($url,$signedPath,$payload);
        return self::requestSigned($url,$signedPath,$actorId,$roles,$payload,$this->keyId,$this->secret,$this->timeout,$tpvDiagnostic);
    }

    private static function requestSigned(string $url,string $signedPath,string $actorId,array $roles,array $payload,string $keyId,string $secret,int $timeout,bool $tpvDiagnostic = false): array
    {
        [$headers,$body]=self::signedEnvelope($signedPath,$actorId,$roles,$payload,$keyId,$secret);
        $uc004 = $signedPath === '/api/factures/before-payment.php'
            && in_array($payload['action']??null,['preview','confirm','search_coverage'],true);
        $ref = '';
        $studentPanel = $url === 'https://pay-dev.prisma.cat/api/students/economics.php'
            && $signedPath === '/api/students/economics.php'
            && (in_array($payload['action'] ?? null, ['novice_promotion_summary','student_consultation_summary','student_consultation_documents','student_consultation_balances','student_consultation_family_history','student_consultation_payment_method_search','uc071_consultation_direct_charge','uc071_consultation_payment_methods'], true)
                || (!array_key_exists('action',$payload) && isset($payload['id_insc'])));
        if ($uc004 || $studentPanel) {
            foreach ($headers as $header) {
                if (str_starts_with($header,'X-SIF-Request-Id: ')) {
                    $ref=substr(hash('sha256',substr($header,18)),0,16);
                    break;
                }
            }
        }
        try {
            [$status, $response] = self::send($url, $headers, $body, $timeout);
        } catch (\Throwable $error) {
            if ($studentPanel) return ['ok'=>false,'_http_status'=>0,'_student_read_reference'=>$ref,'_student_read_failure'=>'TRANSPORT'];
            if (!$uc004) throw $error;
            return ['ok'=>false,'_http_status'=>0,'code'=>'UC004_TRANSPORT_FAILED','reference'=>$ref];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            if ($studentPanel) return ['ok'=>false,'_http_status'=>$status,'_student_read_reference'=>$ref,'_student_read_failure'=>'NON_JSON'];
            if ($tpvDiagnostic) return ['ok'=>false,'_http_status'=>$status,'_tpv_failure'=>'NON_JSON'];
            if ($uc004) return ['ok'=>false,'_http_status'=>$status,'code'=>'UC004_NON_JSON','reference'=>$ref];
            throw new RuntimeException('Invalid SIF internal API response');
        }

        $decoded['_http_status'] = $status;
        if ($studentPanel && ($status >= 400 || ($decoded['ok'] ?? null) !== true)) {
            $decoded['_student_read_reference'] = $ref;
            $decoded['_student_read_failure'] = 'UPSTREAM';
        }
        if ($uc004 && ($status>=400 || ($decoded['ok']??null)!==true) && !isset($decoded['reference'])) $decoded['reference']=$ref;
        return $decoded;
    }

    /** Shared HMAC contract for the configured channels and FAC-001. */
    private static function signedEnvelope(string $signedPath,string $actorId,array $roles,array $payload,string $keyId,string $secret): array
    {
        $actorId = trim($actorId);
        if ($actorId === '') {
            throw new InvalidArgumentException('Missing SIF actor id');
        }

        $roles = self::normalizeRoles($roles);
        if ($roles === []) {
            throw new InvalidArgumentException('Missing SIF actor roles');
        }

        $body = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        if ($body === false) {
            throw new RuntimeException('Could not encode SIF request payload');
        }

        $timestamp = (string) time();
        $requestId = self::uuidV4();
        $canonicalRoles = implode(',', $roles);
        $bodyHash = hash('sha256', $body);
        $canonical = implode("\n", [
            'POST',
            $signedPath,
            $timestamp,
            $requestId,
            $actorId,
            $canonicalRoles,
            $bodyHash,
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
            'X-SIF-Key-Id: ' . $keyId,
            'X-SIF-Timestamp: ' . $timestamp,
            'X-SIF-Request-Id: ' . $requestId,
            'X-SIF-Actor-Id: ' . $actorId,
            'X-SIF-Actor-Roles: ' . $canonicalRoles,
            'X-SIF-Signature: ' . $signature,
        ];

        return [$headers,$body];
    }

    private static function send(string $url, array $headers, string $body, int $timeout): array
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            if ($curl === false) {
                throw new RuntimeException('Could not initialize SIF HTTP client');
            }

            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_FOLLOWLOCATION => false,
            ]);

            $response = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);

            if (!is_string($response)) {
                throw new RuntimeException(
                    $error !== '' ? 'Could not reach SIF internal API: ' . $error : 'Could not reach SIF internal API'
                );
            }

            return [$status, $response];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
        ]);

        $response = file_get_contents($url, false, $context);
        if ($response === false) {
            throw new RuntimeException('Could not reach SIF internal API');
        }

        return [self::httpStatus($http_response_header ?? []), $response];
    }

    private function assertSecureUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('Invalid SIF internal API URL');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme === 'https') {
            return;
        }

        $allowLocalHttp = filter_var(
            getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        );

        if ($allowLocalHttp
            && $scheme === 'http'
            && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            return;
        }

        throw new RuntimeException('SIF internal API requires HTTPS');
    }

    private function urlWithPath(
        string $url,
        string $path,
        ?string $baseSignedPath = null
    ): string {
        $parts = parse_url($url);
        if (!is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || trim($path) === ''
        ) {
            throw new RuntimeException('Could not derive SIF internal API URL');
        }

        $authority = $parts['scheme'] . '://' . $parts['host'];
        if (isset($parts['port'])) {
            $authority .= ':' . $parts['port'];
        }

        $prefix = '';
        $urlPath = (string) ($parts['path'] ?? '');
        $baseSignedPath = trim((string) $baseSignedPath);
        if ($urlPath !== '' && $baseSignedPath !== '') {
            $canonicalBase = '/' . ltrim($baseSignedPath, '/');
            if (str_ends_with($urlPath, $canonicalBase)) {
                $prefix = substr($urlPath, 0, -strlen($canonicalBase));
            }
        }

        return rtrim($authority . $prefix, '/') . '/' . ltrim($path, '/');
    }

    private static function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            $value = strtoupper(trim((string) $role));
            if ($value !== '') {
                $normalized[$value] = true;
            }
        }

        return array_keys($normalized);
    }

    private static function httpStatus(array $headers): int
    {
        $status = 0;
        foreach ($headers as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', (string) $header, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        return $status;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}



/** Diagnostic metadata validated before crossing from PAY to the browser. */
final class ManualLinkedSettlementUnavailable extends RuntimeException
{
    public function __construct(public readonly string $payReference,public readonly string $phase)
    {
        parent::__construct('No es pot completar la comprovació del cobrament al SIF.',503);
    }
}
