<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC-090: post-consent direct-credit path, using the existing UC-029 ledger.
 * Restricted to a verified direct payer, one full-price F1 and a differences
 * rectification. No money leaves the bank, and REFUND is NEVER substituted by
 * a credit. Both credit and immutable UC-090 terminal/outbox commit atomically.
 */
final class LateDiscountDirectCreditSettlementService
{
    /** @param list<string> $settlementRoles Separately granted SIF monetary approval roles. */
    public function __construct(
        private \PDO $db,
        private LateDiscountPostFiscalReconciliation $reconciliation,
        private LateDiscountFiscalWorkflow $fiscal,
        private DiscountEvidencePrivateStorage $storage,
        private array $settlementRoles
    ) {
        if ($settlementRoles === [] || !array_is_list($settlementRoles)) {
            throw new \LogicException('UC090 monetary reviewer roles not configured.');
        }
        foreach ($settlementRoles as $role) {
            if (!is_string($role) || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role) !== 1) {
                throw new \LogicException('UC090 settlement role is invalid.');
            }
        }
    }

    public function preview(array $actor, string $case, string $holderName): array
    {
        return $this->run($actor, $case, null, $holderName, null);
    }

    public function confirm(array $actor, string $case, string $requestId,
        string $holderName, string $expectedFingerprint): array
    {
        LateDiscountPayerContext::uuid($requestId);
        if (!LateDiscountPayerContext::sha($expectedFingerprint)) {
            throw new \InvalidArgumentException('UC090 settlement requires a current approved preview.');
        }
        return $this->run($actor, $case, $requestId, $holderName, $expectedFingerprint);
    }

    public function status(array $actor, string $case, string $requestId, string $holderName): array
    {
        LateDiscountPayerContext::uuid($requestId);
        return $this->run($actor, $case, $requestId, $holderName, null, true);
    }

    private function run(array $actor, string $case, ?string $requestId,
        string $holderName, ?string $expectedFingerprint, bool $readOnlyStatus = false): array
    {
        LateDiscountPayerContext::token($case, 100);
        self::holderName($holderName);
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 credit settlement owns its transaction.');
        }
        $context = (new LateDiscountPayerContext())->locate($this->db, $case);
        // This only locates the identity. Live status/mandate are rechecked under
        // the enrollment and identity locks; no user or NIF is taken from HTTP.
        $consent = LateDiscountPayerContext::one($this->db,
            'SELECT CASE_ID,IDENTITY_BINDING_ID FROM uc090_payer_consent WHERE CASE_ID=? LIMIT 2', [$case]);
        if ($consent === null || ($consent['CASE_ID'] ?? null) !== $case) {
            throw new \DomainException('UC090 credit has no authenticated payer choice.');
        }
        $identity = LateDiscountPayerIdentity::forAdministration($this->db,
            (string)$consent['IDENTITY_BINDING_ID']);
        $result = null;
        try {
            if (!$this->db->beginTransaction() || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 credit transaction BEGIN not confirmed.');
            }
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db, $context['id_insc']);
            $locked = (new LateDiscountPayerContext())->locked($this->db, $case);
            if ($context !== $locked) {
                throw new \DomainException('UC090 credit case changed while acquiring locks.');
            }
            $intakeRow = LateDiscountPayerContext::one($this->db,
                'SELECT UUID_PAYMENT FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
                [$locked['intake_request_id']]);
            if ($intakeRow === null) {
                throw new \DomainException('UC090 credit case lacks original request.');
            }
            $intake = (new LateDiscountPostpaymentRequestEvidenceReader())->inspect(
                $this->db, $locked['intake_request_id'], $locked['id_insc'], $intakeRow['UUID_PAYMENT']);
            (new LateDiscountPostpaymentCaseAccess($this->settlementRoles, 'UC090_SETTLE_CREDIT'))
                ->allowed($this->db, (string)($actor['actor_id'] ?? ''), (array)($actor['roles'] ?? []), $intake);

            $choice = LateDiscountPayerContext::one($this->db,
                'SELECT * FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE', [$case]);
            LateDiscountPayerContext::boundChoice($locked, $choice);
            if (($choice['STATUS'] ?? null) !== 'CHOICE_RECORDED_PENDING_SETTLEMENT'
                || ($choice['CHOICE_OPTION'] ?? null) !== 'CREDIT_BALANCE'
                || !LateDiscountPayerContext::sha($choice['CHOICE_PAYLOAD_HASH'] ?? null)) {
                throw new \DomainException('UC090 bank refund or missing choice cannot generate credit.');
            }
            // Original consent remains readable for an exact terminal retry.
            // Do not require a still-active mandate merely to recover an
            // already committed credit after its short invitation TTL.
            $authority = new LateDiscountPayerAuthority($identity, $this->storage);
            $proof = (new LateDiscountPayerConsentStore($this->storage))->proof(
                $this->db, $locked, $identity,
                (string)$choice['CHOICE_REQUEST_ID'], 'CREDIT_BALANCE');
            if (($proof['verified'] ?? null) !== true
                || ($choice['CHOICE_ACTOR_ID'] ?? null) !== $identity->actorId()
                || ($choice['CHOICE_EVIDENCE_REF'] ?? null) !== ($proof['evidence_ref'] ?? null)
                || ($choice['CHOICE_EVIDENCE_HASH'] ?? null) !== ($proof['evidence_hash'] ?? null)) {
                throw new \DomainException('UC090 frozen credit choice and private consent do not match.');
            }
            $principal = $identity->lockCurrent($this->db);
            [$holderType, $holderNif] = self::holder($principal);
            $sourceId = 'UC090|CASE:' . $case . '|CREDIT_BALANCE';

            // A lost ACK after COMMIT must never call UC-029 again. The stored
            // certificate is used for replay, even if later spending consumed
            // part of the credit or the old surplus is no longer available.
            $old = LateDiscountPayerContext::one($this->db,
                'SELECT SETTLEMENT_REQUEST_ID,CHOICE_OPTION,PAYER_PARTY_KEY,CHOICE_PAYLOAD_HASH,'
                . 'SOURCE_FINGERPRINT,STATUS FROM uc090_canonical_outcome '
                . 'WHERE CASE_ID=? LIMIT 2 FOR UPDATE', [$case]);
            if ($old !== null) {
                if ($requestId === null || ($old['SETTLEMENT_REQUEST_ID'] ?? null) !== $requestId
                    || ($old['CHOICE_OPTION'] ?? null) !== 'CREDIT_BALANCE'
                    || ($old['PAYER_PARTY_KEY'] ?? null) !== $locked['payer_party_key']
                    || ($old['CHOICE_PAYLOAD_HASH'] ?? null) !== $choice['CHOICE_PAYLOAD_HASH']
                    || ($old['SOURCE_FINGERPRINT'] ?? null) !== $locked['source_fingerprint']
                    || ($old['STATUS'] ?? null) !== 'CANONICAL_EFFECTS_RECORDED') {
                    throw new \DomainException('UC090 existing canonical outcome belongs to another settlement.');
                }
                $ack = (new LateDiscountCanonicalOutcomeJournal(
                    static fn(): never => throw new \LogicException('Terminal read cannot execute fiscal actions.'),
                    static fn(): never => throw new \LogicException('Terminal read cannot issue money.'),
                    static fn(): never => throw new \LogicException('Terminal read cannot post effects.'),
                    new LateDiscountCanonicalOutcomePolicy()
                ))->inspect($this->db, $case);
                if (($ack['status'] ?? null) !== 'CANONICAL_EFFECTS_RECORDED'
                    || ($ack['choice'] ?? null) !== 'CREDIT_BALANCE') {
                    throw new \DomainException('UC090 stored monetary certificate incomplete.');
                }
                $result = $ack + ['idempotency_reused'=>true, 'financial_effect_authorized'=>false];
            } elseif ($readOnlyStatus) {
                // No terminal certificate means NO claim that money was posted.
                // The status action cannot invoke UC029 or reconstruct a credit.
                $result = ['case_id'=>$case,
                    'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
                    'choice'=>'CREDIT_BALANCE',
                    'credit_recorded'=>false,
                    'financial_effect_authorized'=>false];
            } else {
                // First monetary effect needs CURRENT authorization. Only
                // read-only terminal replay is allowed after mandate expiry.
                $authority->current($this->db, $locked);
                $current = $this->reconciliation->inspect($case, $locked['invoice_uuid']);
                if (($current['status'] ?? null) !== 'POST_FISCAL_RECONCILED'
                    || ($current['reconciliation_complete'] ?? null) !== true
                    || ($current['payer_ownership_verified'] ?? null) !== true
                    || ($current['case_id'] ?? null) !== $case
                    || ($current['payer_party_key'] ?? null) !== $locked['payer_party_key']
                    || ($current['source_fingerprint'] ?? null) !== $locked['source_fingerprint']
                    || ($current['available_surplus_cents'] ?? null) !== $locked['amount_cents']) {
                    throw new \DomainException('UC090 credit amount or verified payer changed.');
                }
                $fiscal = $this->fiscal->statusInTransaction($case, $locked['invoice_uuid']);
                if (($fiscal['status'] ?? null) !== 'FISCAL_CORRECTION_RECORDED'
                    || ($fiscal['case_id'] ?? null) !== $case
                    || !LateDiscountPayerContext::sha($fiscal['fiscal_proof_hash'] ?? null)) {
                    throw new \DomainException('UC090 only confirmed fiscal correction can release money.');
                }
                $rectification = $fiscal['rectification_uuid'];
                $input = [
                    'idempotency_key'=>$sourceId,
                    'holder_type'=>$holderType,
                    'holder_name'=>$holderName,
                    'holder_nif_cif'=>$holderNif,
                    'amount'=>DecimalAmount::format($locked['amount_cents']),
                    'source_type'=>'RECTIFICATION',
                    'source_enrollment_id'=>$locked['id_insc'],
                    'uuid_factura_origen'=>$locked['invoice_uuid'],
                    'uuid_factura_rectificativa'=>$rectification,
                    'correlation_id'=>$case,
                ];
                // The existing UC-029 reader locks the fiscal family, proven
                // external fund movements and unspent cash capacity. It
                // rejects substitutions, shared invoices and spent surplus.
                $source = (new CreditCreationSourceResolver())->resolve($this->db, $input);
                if (!is_array($source['sources'] ?? null) || $source['sources'] === []
                    || DecimalAmount::cents($source['available'] ?? null) < $locked['amount_cents']
                    || DecimalAmount::cents($source['effective_due'] ?? null) !== $current['after_net_cents']
                    || DecimalAmount::cents($source['net_paid'] ?? null) !== $current['paid_cents']) {
                    throw new \DomainException('UC090 UC029 certified credit capacity does not match chosen surplus.');
                }
                $fingerprint = self::previewFingerprint($locked, $choice,
                    $fiscal['fiscal_proof_hash'], $source, $holderType, $holderNif, $holderName);
                if ($requestId === null) {
                    $result = ['case_id'=>$case, 'status'=>'CREDIT_READY_PREVIEW',
                        'amount_cents'=>$locked['amount_cents'], 'currency'=>'EUR',
                        'holder_type'=>$holderType, 'holder_nif_cif'=>$holderNif,
                        'holder_name'=>$holderName, 'preview_fingerprint'=>$fingerprint,
                        'credit_recorded'=>false, 'financial_effect_authorized'=>false];
                } else {
                    if (!hash_equals((string)$expectedFingerprint, $fingerprint)) {
                        throw new \DomainException('UC090 credit preview or verified holder changed.');
                    }
                    $credit = new CreditBalanceService(
                        new TransactionRunner($this->db),
                        new CreditBalanceRepository(new UuidGenerator()),
                        new ManualPaymentInvoiceRepository(), new CreditBalancePayloadBuilder(),
                        new PaymentPayloadValidator(),
                        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())
                    );
                    $posted = $credit->createCreditInTransaction($this->db, $input);
                    if (($posted['ok'] ?? null) !== true
                        || !is_string($posted['uuid_credit'] ?? null)
                        || ($posted['credit_idempotency_key'] ?? null) !== $sourceId) {
                        throw new \DomainException('UC090 canonical UC029 credit write was not acknowledged.');
                    }
                    $effect = $this->postedCredit($posted['uuid_credit'], $input,
                        $choice, $locked, $source, $holderType, $holderNif, $holderName);
                    $fiscalEvidence = [
                        'correction_confirmed'=>true, 'approval_case_id'=>$case,
                        'correction_fingerprint'=>$fiscal['fingerprint'],
                        'invoice_scope_fingerprint'=>$fiscal['uc090_binding_fingerprint'],
                        'has_untreated_invoices'=>false,
                    ];
                    $payerEvidence = [
                        'owner_verified'=>true, 'consent_verified'=>true,
                        'source_fingerprint'=>$locked['source_fingerprint'],
                        'payer_party_key'=>$locked['payer_party_key'],
                        'consent_evidence_hash'=>$proof['evidence_hash'],
                        'selected_fund_lots_fingerprint'=>$effect['selected_lots_hash'],
                        'selected_fund_lots_complete'=>true,
                    ];
                    $journal = new LateDiscountCanonicalOutcomeJournal(
                        static fn(\PDO $db, array $chosen):array => $fiscalEvidence,
                        static fn(\PDO $db, array $chosen):array => $payerEvidence,
                        static fn(\PDO $db, array $chosen):array => [$effect['canonical']],
                        new LateDiscountCanonicalOutcomePolicy()
                    );
                    $terminal = $journal->record($this->db, $case, $requestId);
                    if (($terminal['status'] ?? null) !== 'CANONICAL_EFFECTS_RECORDED'
                        || ($terminal['choice'] ?? null) !== 'CREDIT_BALANCE') {
                        throw new \DomainException('UC090 monetary settlement terminal ACK unavailable.');
                    }
                    $notice = (new LateDiscountNotificationOutbox())->enqueue($this->db,
                        $case, 'SETTLEMENT_VERIFIED');
                    if (($notice['event_type'] ?? null) !== 'SETTLEMENT_VERIFIED') {
                        throw new \DomainException('UC090 terminal notification was not queued.');
                    }
                    (new SifAuditEventRepository(new UuidGenerator()))->append($this->db, [
                        'request_id'=>$requestId,'correlation_id'=>$case,
                        'action'=>'UC090_CREDIT_SETTLEMENT_CONFIRMED','result'=>'SUCCEEDED',
                        'resource_type'=>'CREDIT_BALANCE','resource_id'=>$posted['uuid_credit'],
                        'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API',
                        'actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],
                        'actor_role'=>array_values(array_intersect($actor['roles'], $this->settlementRoles))[0],
                        'reason_code'=>'POSTPAY_DISCOUNT_CUSTOMER_CREDIT_CHOICE',
                        'changeset'=>[
                            'case_id'=>$case, 'source_fingerprint'=>$locked['source_fingerprint'],
                            'choice_hash'=>$choice['CHOICE_PAYLOAD_HASH'],
                            'consent_evidence_hash'=>$proof['evidence_hash'],
                            'credit_uuid'=>$posted['uuid_credit'],
                            'amount_cents'=>$locked['amount_cents'],
                            'selected_lots_hash'=>$effect['selected_lots_hash'],
                        ],
                    ]);
                    $result = $terminal + ['uuid_credit'=>$posted['uuid_credit'],
                        'idempotency_reused'=>(bool)($posted['idempotency_reused'] ?? false),
                        'notification_queued'=>true, 'financial_effect_authorized'=>false];
                }
            }
            if ($requestId === null || $readOnlyStatus) {
                if (!$this->db->rollBack() || $this->db->inTransaction()) {
                    throw new \RuntimeException('UC090 credit read-only transaction release unknown.');
                }
            } elseif (!$this->db->commit() || $this->db->inTransaction()) {
                throw new \RuntimeException('UC090 credit settlement commit ACK unknown; reconcile same request.');
            }
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()
                && (!$this->db->rollBack() || $this->db->inTransaction())) {
                throw new \RuntimeException('UC090 credit settlement rollback ACK unknown.', 0, $error);
            }
            throw $error;
        }
    }

    /** Exactly one posted credit and its consumed original, confirmed payer-owned lots. */
    private function postedCredit(string $uuid, array $input, array $choice, array $case,
        array $source, string $holderType, string $holderNif, string $holderName): array
    {
        $credit = LateDiscountPayerContext::one($this->db,
            'SELECT UUID_CREDIT,IDEMPOTENCY_KEY,HOLDER_TYPE,HOLDER_NIF_CIF,HOLDER_NOM_RAO,'
            . 'IMPORT_ORIGINAL,SOURCE_TYPE,UUID_FACTURA_ORIGEN,UUID_FACTURA_RECTIFICATIVA '
            . 'FROM credit_balance WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE', [$uuid]);
        if ($credit === null || ($credit['UUID_CREDIT'] ?? null) !== $uuid
            || ($credit['IDEMPOTENCY_KEY'] ?? null) !== $input['idempotency_key']
            || ($credit['HOLDER_TYPE'] ?? null) !== $holderType
            || ($credit['HOLDER_NIF_CIF'] ?? null) !== $holderNif
            || ($credit['HOLDER_NOM_RAO'] ?? null) !== $holderName
            || ($credit['SOURCE_TYPE'] ?? null) !== 'RECTIFICATION'
            || ($credit['UUID_FACTURA_ORIGEN'] ?? null) !== $input['uuid_factura_origen']
            || ($credit['UUID_FACTURA_RECTIFICATIVA'] ?? null) !== $input['uuid_factura_rectificativa']
            || DecimalAmount::cents($credit['IMPORT_ORIGINAL'] ?? null) !== $case['amount_cents']) {
            throw new \DomainException('UC090 posted credit does not belong to verified original payer.');
        }
        $funds = self::rows($this->db,
            "SELECT UUID_MOVEMENT,ID_INSC_ORIGEN,UUID_FACTURA,IMPORT,CURRENCY "
            . "FROM enrollment_fund_movement WHERE UUID_CREDIT=? AND MOVEMENT_TYPE='CREDIT_CREATE' "
            . 'ORDER BY ID LIMIT 2 FOR UPDATE', [$uuid]);
        if (count($funds) !== 1
            || (string)($funds[0]['ID_INSC_ORIGEN'] ?? '') !== (string)$case['id_insc']
            || ($funds[0]['UUID_FACTURA'] ?? null) !== $case['invoice_uuid']
            || ($funds[0]['CURRENCY'] ?? null) !== 'EUR'
            || DecimalAmount::cents($funds[0]['IMPORT'] ?? null) !== $case['amount_cents']) {
            throw new \DomainException('UC090 posted credit has no complete money-backed fund exit.');
        }
        $lots = self::rows($this->db,
            'SELECT p.UUID_SOURCE_MOVEMENT,p.IMPORT,s.UUID_PAYMENT,s.MOVEMENT_TYPE,s.UUID_FACTURA,'
            . 's.ID_INSC_DESTI,s.CURRENCY FROM enrollment_fund_movement_provenance p '
            . 'JOIN enrollment_fund_movement s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT '
            . "WHERE p.UUID_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES' "
            . 'ORDER BY p.ORDRE,p.ID LIMIT 201 FOR UPDATE', [$funds[0]['UUID_MOVEMENT']]);
        if ($lots === []) throw new \DomainException('UC090 posted credit provenance is absent.');
        $allowed = [];
        foreach ($source['sources'] as $item) {
            $allowed[$item['UUID_MOVEMENT']] = $item['UUID_PAYMENT'];
        }
        $paid = 0; $seen = [];
        foreach ($lots as $lot) {
            $movement = $lot['UUID_SOURCE_MOVEMENT'] ?? null;
            if (!is_string($movement) || isset($seen[$movement])
                || !isset($allowed[$movement])
                || ($lot['UUID_PAYMENT'] ?? null) !== $allowed[$movement]
                || ($lot['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
                || ($lot['UUID_FACTURA'] ?? null) !== $case['invoice_uuid']
                || (string)($lot['ID_INSC_DESTI'] ?? '') !== (string)$case['id_insc']
                || ($lot['CURRENCY'] ?? null) !== 'EUR') {
                throw new \DomainException('UC090 credit consumed another payer/source lot.');
            }
            $seen[$movement] = true;
            $n = DecimalAmount::cents($lot['IMPORT'] ?? null);
            if ($n < 1 || $n > $case['amount_cents'] - $paid) {
                throw new \DomainException('UC090 credit consumed invalid or excess money.');
            }
            $paid += $n;
        }
        if ($paid !== $case['amount_cents']) {
            throw new \DomainException('UC090 credit is not backed by the exact selected lots.');
        }
        $lotHash = hash('sha256', LateDiscountPayerContext::json($lots));
        $receiptHash = hash('sha256', LateDiscountPayerContext::json([$credit,$funds,$lots]));
        return ['selected_lots_hash'=>$lotHash,'canonical'=>[
            'result_uuid'=>$uuid,'idempotency_key'=>$input['idempotency_key'],
            'amount_cents'=>$case['amount_cents'],
            'payer_party_key'=>$case['payer_party_key'],
            'choice_payload_hash'=>$choice['CHOICE_PAYLOAD_HASH'],
            'source_fingerprint'=>$case['source_fingerprint'],
            'canonical_receipt_hash'=>$receiptHash,
            'canonical_ledger_verified'=>true,
            'movement_type'=>'CREDIT_CREATE','credit_persisted'=>true,
            'holder_verified'=>true,'uuid_credit'=>$uuid,
        ]];
    }

    private static function rows(\PDO $db, string $sql, array $args): array
    {
        $q = $db->prepare($sql);
        if (!$q instanceof \PDOStatement || !$q->execute($args)) {
            throw new \RuntimeException('UC090 locked settlement read failed.');
        }
        $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 200) {
            throw new \DomainException('UC090 financial provenance ambiguous or too large.');
        }
        return $rows;
    }

    private static function holder(array $p): array
    {
        if (($p['identity_verified'] ?? null) !== true || ($p['identity_binding_current'] ?? null) !== true) {
            throw new \DomainException('UC090 credit holder is not independently verified.');
        }
        $kind = $p['subject_type'] ?? null;
        if ($kind === 'PERSON') {
            $nif = $p['verified_recipient_nif'] ?? null;
            $type = 'PERSON';
        } elseif ($kind === 'ENTITY_REPRESENTATIVE'
            && ($p['representation_verified'] ?? null) === true
            && ($p['representation_current'] ?? null) === true) {
            $nif = $p['verified_represented_entity_nif'] ?? null;
            $type = 'ENTITY';
        } else {
            throw new \DomainException('UC090 credit cannot be assigned by a non-representative.');
        }
        if (!is_string($nif) || preg_match('/^[A-Za-z0-9-]{5,20}$/D', $nif) !== 1) {
            throw new \DomainException('UC090 credit holder has no verified NIF/CIF.');
        }
        return [$type, strtoupper($nif)];
    }

    private static function holderName(string $name): void
    {
        if ($name === '' || trim($name) !== $name || strlen($name) > 180
            || preg_match('//u', $name) !== 1
            || preg_match('/[\x00-\x1f\x7f]/', $name)
            || preg_match_all('/./us', $name) < 3) {
            throw new \InvalidArgumentException('UC090 monetary reviewer must attest a legal holder name.');
        }
    }

    private static function previewFingerprint(array $context,array $choice,string $fiscalHash,
        array $source,string $holderType,string $holderNif,string $holderName):string
    {
        return hash('sha256',LateDiscountPayerContext::json([
            'case_id'=>$context['case_id'],'source_fingerprint'=>$context['source_fingerprint'],
            'choice_hash'=>$choice['CHOICE_PAYLOAD_HASH'],'fiscal_proof_hash'=>$fiscalHash,
            'holder_type'=>$holderType,'holder_nif_cif'=>$holderNif,
            'holder_name'=>$holderName,'amount_cents'=>$context['amount_cents'],
            'available_cents'=>DecimalAmount::cents($source['available']),
            'due_cents'=>DecimalAmount::cents($source['effective_due']),
            'net_paid_cents'=>DecimalAmount::cents($source['net_paid']),
        ]));
    }
}
