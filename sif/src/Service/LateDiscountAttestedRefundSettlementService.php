<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC090 bank-confirmed REFUND branch for one direct payer / complete F1.
 *
 * This service NEVER instructs Redsys or a bank to return money. It registers
 * only an INDEPENDENTLY SIGNED, already-confirmed external refund (Ed25519),
 * via the existing UC028/006 refund and provenance writer. Ledger + terminal
 * certificate + notification intent commit together in one SIF transaction.
 */
final class LateDiscountAttestedRefundSettlementService
{
    /** @param list<string> $settlementRoles independently configured staff roles */
    public function __construct(
        private \PDO $db,
        private LateDiscountPostFiscalReconciliation $reconciliation,
        private LateDiscountFiscalWorkflow $fiscal,
        private DiscountEvidencePrivateStorage $storage,
        private array $settlementRoles,
        private array $bankSignerSettings
    ) {
        if ($settlementRoles === [] || !array_is_list($settlementRoles)) {
            throw new \LogicException('UC090 refund settlement reviewer policy unavailable.');
        }
        foreach ($settlementRoles as $role) {
            if (!is_string($role) || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1) {
                throw new \LogicException('UC090 refund reviewer role malformed.');
            }
        }
    }

    public function preview(array $actor, string $case): array
    {
        return $this->run($actor,$case,null,null);
    }

    public function confirm(array $actor,string $case,string $request,string $expectedFingerprint):array
    {
        LateDiscountPayerContext::uuid($request);
        if (!LateDiscountPayerContext::sha($expectedFingerprint)) {
            throw new \InvalidArgumentException('UC090 refund approval must match an immutable preview.');
        }
        return $this->run($actor,$case,$request,$expectedFingerprint);
    }

    public function status(array $actor,string $case,string $request):array
    {
        LateDiscountPayerContext::uuid($request);
        return $this->run($actor,$case,$request,null,true);
    }

    private function run(array $actor,string $case,?string $request,
        ?string $expectedFingerprint,bool $statusOnly=false):array
    {
        LateDiscountPayerContext::token($case,100);
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 refund settlement must own one SIF transaction.');
        }
        $context=(new LateDiscountPayerContext())->locate($this->db,$case);
        $c=LateDiscountPayerContext::one($this->db,
            'SELECT CASE_ID,IDENTITY_BINDING_ID FROM uc090_payer_consent WHERE CASE_ID=? LIMIT 2',[$case]);
        if ($c===null || ($c['CASE_ID']??null)!==$case) {
            throw new \DomainException('UC090 bank refund requires an authenticated payer decision.');
        }
        $identity=LateDiscountPayerIdentity::forAdministration($this->db,
            (string)$c['IDENTITY_BINDING_ID']);
        $result=null;
        try {
            if ($this->db->beginTransaction()!==true || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 refund transaction cannot start.');
            }
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$context['id_insc']);
            $locked=(new LateDiscountPayerContext())->locked($this->db,$case);
            if ($locked!==$context) {
                throw new \DomainException('UC090 refund case changed while locking its funds.');
            }
            $anchor=LateDiscountPayerContext::one($this->db,
                'SELECT UUID_PAYMENT FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
                [$locked['intake_request_id']]);
            if ($anchor===null) throw new \DomainException('UC090 refund intake anchor absent.');
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())->inspect(
                $this->db,$locked['intake_request_id'],$locked['id_insc'],$anchor['UUID_PAYMENT']);
            (new LateDiscountPostpaymentCaseAccess($this->settlementRoles,'UC090_SETTLE_REFUND'))
                ->allowed($this->db,(string)($actor['actor_id']??''),(array)($actor['roles']??[]),$intake);
            $choice=LateDiscountPayerContext::one($this->db,
                'SELECT * FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            LateDiscountPayerContext::boundChoice($locked,$choice);
            if (($choice['STATUS']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
                || ($choice['CHOICE_OPTION']??null)!=='REFUND'
                || !LateDiscountPayerContext::sha($choice['CHOICE_PAYLOAD_HASH']??null)) {
                throw new \DomainException('UC090 only a verified bank refund choice can settle externally.');
            }
            $proof=(new LateDiscountPayerConsentStore($this->storage))->proof(
                $this->db,$locked,$identity,(string)$choice['CHOICE_REQUEST_ID'],'REFUND');
            if (($proof['verified']??null)!==true
                || ($choice['CHOICE_ACTOR_ID']??null)!==$identity->actorId()
                || ($choice['CHOICE_EVIDENCE_REF']??null)!==($proof['evidence_ref']??null)
                || ($choice['CHOICE_EVIDENCE_HASH']??null)!==($proof['evidence_hash']??null)) {
                throw new \DomainException('UC090 selected REFUND is missing original private consent.');
            }
            $identity->lockCurrent($this->db);
            $identity->assertControlsPayerKey($locked['payer_party_key']);
            $old=LateDiscountPayerContext::one($this->db,
                'SELECT SETTLEMENT_REQUEST_ID,CHOICE_OPTION,PAYER_PARTY_KEY,'
                . 'CHOICE_PAYLOAD_HASH,SOURCE_FINGERPRINT,STATUS '
                . 'FROM uc090_canonical_outcome WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if ($old!==null) {
                if ($request===null || $old['SETTLEMENT_REQUEST_ID']!==$request
                    || $old['CHOICE_OPTION']!=='REFUND'
                    || $old['PAYER_PARTY_KEY']!==$locked['payer_party_key']
                    || $old['CHOICE_PAYLOAD_HASH']!==$choice['CHOICE_PAYLOAD_HASH']
                    || $old['SOURCE_FINGERPRINT']!==$locked['source_fingerprint']
                    || $old['STATUS']!=='CANONICAL_EFFECTS_RECORDED') {
                    throw new \DomainException('UC090 recorded refund already belongs to another settlement.');
                }
                $certificate=(new LateDiscountCanonicalOutcomeJournal(
                    static fn():never=>throw new \LogicException('Terminal read cannot create fiscal effects.'),
                    static fn():never=>throw new \LogicException('Terminal read cannot move funds.'),
                    static fn():never=>throw new \LogicException('Terminal read cannot fabricate proof.'),
                    new LateDiscountCanonicalOutcomePolicy()
                ))->inspect($this->db,$case);
                if (($certificate['status']??null)!=='CANONICAL_EFFECTS_RECORDED'
                    || ($certificate['choice']??null)!=='REFUND') {
                    throw new \DomainException('UC090 refund existing outcome certificate invalid.');
                }
                $result=$certificate+['idempotency_reused'=>true,
                    'bank_refund_executed_by_this_service'=>false];
            } elseif ($statusOnly) {
                $result=['case_id'=>$case,'status'=>'REFUND_AWAITING_CANONICAL_LEDGER',
                    'bank_refund_executed_by_this_service'=>false,
                    'financial_effect_authorized'=>false];
            } else {
                // Before the first SIF REFUND, the original choice's mandate
                // must still be current. A recovered ACK above is read-only.
                (new LateDiscountPayerAuthority($identity,$this->storage))->current($this->db,$locked);
                $attestationRequest=$request;
                // The preview uses the one signed bank case's request ID,
                // not an arbitrary staff-supplied refundable amount.
                if ($attestationRequest===null) {
                    $lookup=LateDiscountPayerContext::one($this->db,
                        'SELECT SETTLEMENT_REQUEST_ID FROM uc090_refund_attested_confirmation '
                        . 'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
                    if ($lookup===null) throw new \DomainException('UC090 bank transfer confirmation unavailable.');
                    $attestationRequest=(string)$lookup['SETTLEMENT_REQUEST_ID'];
                }
                $external=(new LateDiscountExternalRefundAttestation())->locked(
                    $this->db,$case,$attestationRequest,$this->bankSignerSettings);
                $bank=$external['values'];
                if ($bank['case_id']!==$case
                    || $bank['payer_party_key']!==$locked['payer_party_key']
                    || $bank['source_fingerprint']!==$locked['source_fingerprint']
                    || $bank['choice_payload_hash']!==$choice['CHOICE_PAYLOAD_HASH']
                    || $bank['invoice_uuid']!==$locked['invoice_uuid']
                    || $bank['source_enrollment_id']!==$locked['id_insc']
                    || DecimalAmount::cents($bank['amount'])!==$locked['amount_cents']) {
                    throw new \DomainException('UC090 bank proof does not match chosen original-payer refund.');
                }
                $current=$this->reconciliation->inspect($case,$locked['invoice_uuid']);
                if (($current['status']??null)!=='POST_FISCAL_RECONCILED'
                    || ($current['case_id']??null)!==$case
                    || ($current['reconciliation_complete']??null)!==true
                    || ($current['payer_ownership_verified']??null)!==true
                    || ($current['source_fingerprint']??null)!==$locked['source_fingerprint']
                    || ($current['payer_party_key']??null)!==$locked['payer_party_key']
                    || ($current['available_surplus_cents']??null)!==$locked['amount_cents']) {
                    throw new \DomainException('UC090 external refund source/amount changed before registry update.');
                }
                $fiscal=$this->fiscal->statusInTransaction($case,$locked['invoice_uuid']);
                if (($fiscal['status']??null)!=='FISCAL_CORRECTION_RECORDED'
                    || ($fiscal['case_id']??null)!==$case
                    || !LateDiscountPayerContext::sha($fiscal['fiscal_proof_hash']??null)
                    || ($fiscal['fiscal_effect_cents']??null)>=0) {
                    throw new \DomainException('UC090 bank REFUND requires a valid canonical negative fiscal correction.');
                }
                $input=[
                    'uuid_factura_origen'=>$locked['invoice_uuid'],
                    'uuid_factura_rectificativa'=>$fiscal['rectification_uuid'],
                    'source_enrollment_id'=>$locked['id_insc'],
                    'amount'=>$bank['amount'],
                ];
                $capacity=(new CreditCreationSourceResolver())->resolve($this->db,$input);
                if (($capacity['sources']??[])===[]
                    || DecimalAmount::cents($capacity['available']??null)<$locked['amount_cents']
                    || DecimalAmount::cents($capacity['effective_due']??null)!==$current['after_net_cents']
                    || DecimalAmount::cents($capacity['net_paid']??null)!==$current['paid_cents']) {
                    throw new \DomainException('UC090 original payer has no certified refundable cash capacity.');
                }
                $fingerprint=hash('sha256',LateDiscountPayerContext::json([
                    'case_id'=>$case,'bank_hash'=>$external['hash'],
                    'choice_hash'=>$choice['CHOICE_PAYLOAD_HASH'],
                    'fiscal_hash'=>$fiscal['fiscal_proof_hash'],
                    'source_hash'=>$locked['source_fingerprint'],
                    'available'=>$capacity['available'],
                    'due'=>$capacity['effective_due'],'paid'=>$capacity['net_paid'],
                    'amount'=>$bank['amount'],
                ]));
                if ($request===null) {
                    $result=['case_id'=>$case,'status'=>'REFUND_CONFIRMED_READY_FOR_SIF',
                        'preview_fingerprint'=>$fingerprint,
                        'settlement_request_id'=>$attestationRequest,
                        'amount_cents'=>$locked['amount_cents'],
                        'bank_attestation_hash'=>$external['hash'],
                        'bank_refund_executed_by_this_service'=>false,
                        'refund_registered'=>false,
                        'financial_effect_authorized'=>false];
                } else {
                    if (!hash_equals((string)$expectedFingerprint,$fingerprint)) {
                        throw new \DomainException('UC090 bank refund authorization preview changed.');
                    }
                    $method=$bank['external_source']==='REDSYS_PROVIDER_VERIFIED'
                        ? 'REDSYS' : 'TRANSFERENCIA';
                    $key='UC090|CASE:'.$case.'|REFUND';
                    $refund=new ManualRefundService(
                        new ManualPaymentInvoiceRepository(),
                        new ManualRefundPayloadBuilder(),
                        new PaymentService(
                            new TransactionRunner($this->db),new PaymentPayloadValidator(),
                            new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator())
                        ),
                        new EnrollmentFundMovementRepository(new UuidGenerator())
                    );
                    $posted=$refund->registerByUuid($this->db,$locked['invoice_uuid'],[
                        'idempotency_key'=>$key,
                        'amount'=>$bank['amount'],
                        'movement_date'=>LateDiscountBankSettlementClock::localMovementDate($bank['movement_date']),
                        'method'=>$method,
                        'reference'=>$bank['external_reference'],
                        'bank'=>$bank['bank_name'],
                        'source_enrollment_id'=>$locked['id_insc'],
                        'correlation_id'=>$case,
                        'notes'=>'UC090 independently confirmed external bank refund',
                    ]);
                    if (($posted['ok']??null)!==true
                        || !is_string($posted['uuid_payment']??null)
                        || ($posted['payment_idempotency_key']??null)!==$key) {
                        throw new \DomainException('UC090 canonical UC028 REFUND registry did not ACK.');
                    }
                    $effect=$this->verifyPostedRefund($posted['uuid_payment'],
                        $key,$bank,$external,$locked,$choice,$capacity);
                    $fiscalEvidence=[
                        'correction_confirmed'=>true,'approval_case_id'=>$case,
                        'correction_fingerprint'=>$fiscal['fingerprint'],
                        'invoice_scope_fingerprint'=>$fiscal['uc090_binding_fingerprint'],
                        'has_untreated_invoices'=>false,
                    ];
                    $payerEvidence=[
                        'owner_verified'=>true,'consent_verified'=>true,
                        'source_fingerprint'=>$locked['source_fingerprint'],
                        'payer_party_key'=>$locked['payer_party_key'],
                        'consent_evidence_hash'=>$proof['evidence_hash'],
                        'selected_fund_lots_fingerprint'=>$effect['selected_lots_hash'],
                        'selected_fund_lots_complete'=>true,
                    ];
                    $terminal=(new LateDiscountCanonicalOutcomeJournal(
                        static fn(\PDO $db,array $choice):array=>$fiscalEvidence,
                        static fn(\PDO $db,array $choice):array=>$payerEvidence,
                        static fn(\PDO $db,array $choice):array=>[$effect['canonical']],
                        new LateDiscountCanonicalOutcomePolicy()
                    ))->record($this->db,$case,$request);
                    if (($terminal['status']??null)!=='CANONICAL_EFFECTS_RECORDED'
                        || ($terminal['choice']??null)!=='REFUND') {
                        throw new \DomainException('UC090 independently settled bank refund terminal ACK missing.');
                    }
                    $notice=(new LateDiscountNotificationOutbox())->enqueue(
                        $this->db,$case,'SETTLEMENT_VERIFIED');
                    if (($notice['event_type']??null)!=='SETTLEMENT_VERIFIED') {
                        throw new \DomainException('UC090 REFUND notification intent missing.');
                    }
                    (new SifAuditEventRepository(new UuidGenerator()))->append($this->db,[
                        'request_id'=>$request,'correlation_id'=>$case,
                        'action'=>'UC090_REFUND_SETTLEMENT_CONFIRMED',
                        'result'=>'SUCCEEDED','resource_type'=>'PAYMENT',
                        'resource_id'=>$posted['uuid_payment'],
                        'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API',
                        'actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],
                        'actor_role'=>array_values(array_intersect($actor['roles'],$this->settlementRoles))[0],
                        'reason_code'=>'POSTPAY_DISCOUNT_CUSTOMER_REFUND_CHOICE',
                        'changeset'=>[
                            'case_id'=>$case,'source_fingerprint'=>$locked['source_fingerprint'],
                            'choice_hash'=>$choice['CHOICE_PAYLOAD_HASH'],
                            'bank_attestation_hash'=>$external['hash'],
                            'bank_receipt_hash'=>$bank['bank_receipt_sha256'],
                            'refunded_payment_uuid'=>$posted['uuid_payment'],
                            'amount_cents'=>$locked['amount_cents'],
                            'selected_lots_hash'=>$effect['selected_lots_hash'],
                        ],
                    ]);
                    $result=$terminal+[
                        'refund_uuid_payment'=>$posted['uuid_payment'],
                        'bank_refund_executed_by_this_service'=>false,
                        'refund_registered'=>true,'notification_queued'=>true,
                        'idempotency_reused'=>(bool)($posted['idempotency_reused']??false),
                    ];
                }
            }
            if ($request===null || $statusOnly) {
                if ($this->db->rollBack()!==true || $this->db->inTransaction()) {
                    throw new \RuntimeException('UC090 bank refund preview rollback unknown.');
                }
            } elseif ($this->db->commit()!==true || $this->db->inTransaction()) {
                throw new \RuntimeException('UC090 REFUND ledger commit unknown; reconcile same request.');
            }
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()
                && ($this->db->rollBack()!==true || $this->db->inTransaction())) {
                throw new \RuntimeException('UC090 REFUND settlement rollback unknown.',0,$error);
            }
            throw $error;
        }
    }

    /** Inspect canonical REFUND, its sole allocation/exit and external lots. */
    private function verifyPostedRefund(string $uuid,string $key,array $bank,array $attested,
        array $context,array $choice,array $capacity):array
    {
        $payment=LateDiscountPayerContext::one($this->db,
            'SELECT UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,ESTAT,IMPORT,'
            . 'METODE,DATA_MOVIMENT,REFERENCIA_BANCARIA,BANK_NAME '
            . 'FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',[$uuid]);
        if ($payment===null || $payment['UUID_PAYMENT']!==$uuid
            || $payment['IDEMPOTENCY_KEY']!==$key
            || $payment['TIPUS_MOVIMENT']!=='REFUND'
            || $payment['ESTAT']!=='CONFIRMED'
            || $payment['IMPORT']!==$bank['amount']
            || $payment['REFERENCIA_BANCARIA']!==$bank['external_reference']
            || $payment['METODE']!==($bank['external_source']==='REDSYS_PROVIDER_VERIFIED'
                ? 'REDSYS' : 'TRANSFERENCIA')
            || $payment['BANK_NAME']!==$bank['bank_name']) {
            throw new \DomainException('UC090 canonical REFUND differs from independent bank confirmation.');
        }
        LateDiscountBankSettlementClock::assertSamePostedTime(
            $payment['DATA_MOVIMENT']??null,$bank['movement_date']);
        $alloc=self::rows($this->db,'SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO '
            . 'FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 2 FOR UPDATE',[$uuid]);
        if (count($alloc)!==1 || $alloc[0]['UUID_PAYMENT']!==$uuid
            || $alloc[0]['UUID_FACTURA']!==$context['invoice_uuid']
            || $alloc[0]['IMPORT_ASSIGNAT']!==$bank['amount']
            || $alloc[0]['TIPUS_ASSIGNACIO']!=='INVOICE_REFUND') {
            throw new \DomainException('UC090 refund invoice allocation incomplete.');
        }
        $exits=self::rows($this->db,'SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,'
            . 'ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT,CURRENCY '
            . "FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='REFUND_EXIT' "
            . 'ORDER BY ID LIMIT 2 FOR UPDATE',[$uuid]);
        if (count($exits)!==1 || $exits[0]['UUID_PAYMENT']!==$uuid
            || $exits[0]['UUID_FACTURA']!==$context['invoice_uuid']
            || (string)$exits[0]['ID_INSC_ORIGEN']!==(string)$context['id_insc']
            || $exits[0]['ID_INSC_DESTI']!==null
            || $exits[0]['IMPORT']!==$bank['amount']
            || $exits[0]['CURRENCY']!=='EUR') {
            throw new \DomainException('UC090 refund does not have a complete enrollment fund exit.');
        }
        $lots=self::rows($this->db,
            'SELECT p.UUID_SOURCE_MOVEMENT,p.IMPORT,s.UUID_PAYMENT,s.MOVEMENT_TYPE,'
            . 's.UUID_FACTURA,s.ID_INSC_DESTI,s.CURRENCY '
            . 'FROM enrollment_fund_movement_provenance p '
            . 'JOIN enrollment_fund_movement s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT '
            . "WHERE p.UUID_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES' "
            . 'ORDER BY p.ORDRE,p.ID LIMIT 201 FOR UPDATE',[$exits[0]['UUID_MOVEMENT']]);
        if ($lots===[]) throw new \DomainException('UC090 refund has no cash provenance.');
        $allowed=[];
        foreach ($capacity['sources'] as $original) {
            $allowed[$original['UUID_MOVEMENT']]=$original['UUID_PAYMENT'];
        }
        $seen=[];$covered=0;
        foreach ($lots as $lot) {
            $id=$lot['UUID_SOURCE_MOVEMENT']??null;
            if (!is_string($id) || isset($seen[$id]) || !isset($allowed[$id])
                || $lot['UUID_PAYMENT']!==$allowed[$id]
                || $lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'
                || $lot['UUID_FACTURA']!==$context['invoice_uuid']
                || (string)$lot['ID_INSC_DESTI']!==(string)$context['id_insc']
                || $lot['CURRENCY']!=='EUR') {
                throw new \DomainException('UC090 refund consumed another payer or invoice.');
            }
            $seen[$id]=true;
            $n=DecimalAmount::cents($lot['IMPORT']??null);
            if ($n<=0 || $n>$context['amount_cents']-$covered) {
                throw new \DomainException('UC090 refund provenance amount inconsistent.');
            }
            $covered+=$n;
        }
        if ($covered!==$context['amount_cents']) {
            throw new \DomainException('UC090 refund provenance does not cover the exact bank transfer.');
        }
        return [
            'selected_lots_hash'=>hash('sha256',LateDiscountPayerContext::json($lots)),
            'canonical'=>[
                'result_uuid'=>$uuid,'idempotency_key'=>$key,
                'amount_cents'=>$context['amount_cents'],
                'payer_party_key'=>$context['payer_party_key'],
                'choice_payload_hash'=>$choice['CHOICE_PAYLOAD_HASH'],
                'source_fingerprint'=>$context['source_fingerprint'],
                'canonical_receipt_hash'=>hash('sha256',LateDiscountPayerContext::json([
                    $attested['hash'],$payment,$alloc,$exits,$lots
                ])),
                'canonical_ledger_verified'=>true,
                'movement_type'=>'REFUND_EXIT',
                'external_refund_confirmed'=>true,
                'source_payment_owner_verified'=>true,
                'bank_confirmation_hash'=>$attested['hash'],
            ],
        ];
    }

    private static function rows(\PDO $db,string $sql,array $params):array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('UC090 external refund ledger read failed.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>200) {
            throw new \DomainException('UC090 external refund lineage is ambiguous or too large.');
        }
        return $rows;
    }
}
