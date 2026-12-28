<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PayloadIdempotencyValidatorInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;

final class CreditBalanceService
{
    public function __construct(
        private TransactionRunner $transactions,
        private CreditBalanceRepository $credits,
        private ManualPaymentInvoiceRepository $invoices,
        private CreditBalancePayloadBuilder $builder,
        private PaymentPayloadValidator $paymentValidator,
        private PaymentRepository $payments,
        private ?PayloadIdempotencyValidatorInterface $idempotency = null,
        private ?EnrollmentFundMovementRepository $funds = null,
        private ?\Closure $independentWeb = null
    ) {
        $this->idempotency ??= new PayloadIdempotencyValidator();
        $this->funds ??= new EnrollmentFundMovementRepository(new UuidGenerator());
    }

    public function createCredit(array $input): array
    {
        $payload = $this->builder->forCreditBalance($input);
        $key = trim((string) ($payload['idempotency_key'] ?? ''));
        $sourceEnrollmentId = (int) ($payload['source_enrollment_id'] ?? 0);

        if ($sourceEnrollmentId > 0 && $key === '') {
            throw SifException::validation(
                'Credit balance from enrollment funds requires idempotency_key'
            );
        }

        if ($key === '') {
            return $this->createCreditWithoutIdempotency($payload);
        }

        $payload['idempotency_key'] = $key;

        try {
            return $this->createOrReuseCredit($payload);
        } catch (\PDOException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            return $this->reuseCreditAfterDuplicateKey($payload);
        }
    }

    public function createCreditInTransaction(\PDO $db, array $input): array
    {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'createCreditInTransaction requires an active transaction'
            );
        }

        $payload = $this->builder->forCreditBalance($input);
        Uc004MultilineCreditOwner::parts($db,$payload);
        $key = trim((string) ($payload['idempotency_key'] ?? ''));
        $sourceEnrollmentId = (int) ($payload['source_enrollment_id'] ?? 0);

        if ($sourceEnrollmentId > 0 && $key === '') {
            throw SifException::validation(
                'Credit balance from enrollment funds requires idempotency_key'
            );
        }

        if ($key === '') {
            $created = $this->credits->createCredit($db, $payload);
            $this->ensureCreditFundExit(
                $db,
                $payload,
                (string) $created['uuid_credit']
            );

            return [
                'ok' => true,
                'idempotency_reused' => false,
                'uuid_credit' => $created['uuid_credit'],
                'import_disponible' => $created['import_disponible'],
                'estat' => $created['estat'],
                'credit_idempotency_key' => null,
            ];
        }

        $payload['idempotency_key'] = $key;
        $existing = $this->credits->findByIdempotencyKey($db, $key, true);
        if ($existing !== null) {
            $this->assertSameCreditPayload($payload, $existing);
            $this->ensureCreditFundExit(
                $db,
                $payload,
                (string) $existing['UUID_CREDIT']
            );
            $result = $this->existingCreditResult($existing, true);
            $result['credit_idempotency_key'] = $key;

            return $result;
        }

        $payload['idempotency_payload_hash'] = $this->idempotency->calculateHash(
            $this->creditIdempotencyPayload($payload)
        );

        try {
            $created = $this->credits->createCredit($db, $payload);
        } catch (\PDOException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            $existing = $this->credits->findByIdempotencyKey($db, $key, true);
            if ($existing === null) {
                throw $exception;
            }

            $this->assertSameCreditPayload($payload, $existing);
            $this->ensureCreditFundExit(
                $db,
                $payload,
                (string) $existing['UUID_CREDIT']
            );
            $result = $this->existingCreditResult($existing, true);
            $result['credit_idempotency_key'] = $key;

            return $result;
        }

        $this->ensureCreditFundExit(
            $db,
            $payload,
            (string) $created['uuid_credit']
        );

        return [
            'ok' => true,
            'idempotency_reused' => false,
            'uuid_credit' => $created['uuid_credit'],
            'import_disponible' => $created['import_disponible'],
            'estat' => $created['estat'],
            'credit_idempotency_key' => $key,
        ];
    }

    private function createCreditWithoutIdempotency(array $payload): array
    {
        return $this->transactions->run(function (\PDO $db) use ($payload): array {
            Uc004MultilineCreditOwner::parts($db,$payload);
            $created = $this->credits->createCredit($db, $payload);
            $this->ensureCreditFundExit(
                $db,
                $payload,
                (string) $created['uuid_credit']
            );

            return [
                'ok' => true,
                'idempotency_reused' => false,
                'uuid_credit' => $created['uuid_credit'],
                'import_disponible' => $created['import_disponible'],
                'estat' => $created['estat'],
            ];
        });
    }

    private function createOrReuseCredit(array $payload): array
    {
        return $this->transactions->run(function (\PDO $db) use ($payload): array {
            Uc004MultilineCreditOwner::parts($db,$payload);
            $existing = $this->credits->findByIdempotencyKey(
                $db,
                (string) $payload['idempotency_key'],
                true
            );
            if ($existing !== null) {
                $this->assertSameCreditPayload($payload, $existing);
                $this->ensureCreditFundExit(
                    $db,
                    $payload,
                    (string) $existing['UUID_CREDIT']
                );

                return $this->existingCreditResult($existing, true);
            }

            $payload['idempotency_payload_hash'] = $this->idempotency->calculateHash(
                $this->creditIdempotencyPayload($payload)
            );
            $created = $this->credits->createCredit($db, $payload);
            $this->ensureCreditFundExit(
                $db,
                $payload,
                (string) $created['uuid_credit']
            );

            return [
                'ok' => true,
                'idempotency_reused' => false,
                'uuid_credit' => $created['uuid_credit'],
                'import_disponible' => $created['import_disponible'],
                'estat' => $created['estat'],
            ];
        });
    }

    private function reuseCreditAfterDuplicateKey(array $payload): array
    {
        return $this->transactions->run(function (\PDO $db) use ($payload): array {
            Uc004MultilineCreditOwner::parts($db,$payload);
            $existing = $this->credits->findByIdempotencyKey(
                $db,
                (string) $payload['idempotency_key'],
                true
            );
            if ($existing === null) {
                throw new \RuntimeException(
                    'Duplicate key detected, but existing credit balance could not be loaded.'
                );
            }

            $this->assertSameCreditPayload($payload, $existing);
            $this->ensureCreditFundExit(
                $db,
                $payload,
                (string) $existing['UUID_CREDIT']
            );

            return $this->existingCreditResult($existing, true);
        });
    }

    private function assertSameCreditPayload(array $payload, array $existing): void
    {
        $this->idempotency->assertMatches(
            $this->creditIdempotencyPayload($payload),
            (string) ($existing['IDEMPOTENCY_PAYLOAD_HASH'] ?? '')
        );
    }

    private function creditIdempotencyPayload(array $payload): array
    {
        unset($payload['idempotency_payload_hash']);

        return $payload;
    }

    private function ensureCreditFundExit(
        \PDO $db,
        array $payload,
        string $uuidCredit
    ): void {
        $exact=Uc004MultilineCreditOwner::parts($db,$payload);
        $idInsc = (int) ($payload['source_enrollment_id'] ?? 0);
        if ($idInsc <= 0) {
            return;
        }

        $key = trim((string) ($payload['idempotency_key'] ?? ''));
        if ($key === '') {
            throw SifException::validation(
                'Credit enrollment fund exit requires idempotency_key'
            );
        }

        $correlationId = trim((string) ($payload['correlation_id'] ?? ''));
        if ($correlationId === '') {
            $correlationId = 'UC006|CREDIT|'
                . substr(hash('sha256', $key), 0, 32);
        }

        $this->funds->insertOrReuseCreditCreate(
            $db,
            [
                'idempotency_key' => 'FUND|CREDIT_CREATE|'
                    . hash('sha256', $key)
                    . '|INSC:' . $idInsc,
                'order' => 1,
                'id_insc_origin' => $idInsc,
                'uuid_credit' => $uuidCredit,
                'uuid_factura' => $payload['uuid_factura_origen'] ?? null,
                'amount' => $payload['amount'],
                'currency' => 'EUR',
                'uuid_operation' => $payload['uuid_operation'] ?? null,
                'correlation_id' => $correlationId,
                'notes' => 'UC-006 enrollment funds converted to credit balance',
            ],$exact
        );
    }

    private function existingCreditResult(array $existing, bool $reused): array
    {
        return [
            'ok' => true,
            'idempotency_reused' => $reused,
            'uuid_credit' => (string) $existing['UUID_CREDIT'],
            'import_disponible' => \Prisma\Sif\Domain\DecimalAmount::normalize((string) $existing['IMPORT_DISPONIBLE']),
            'estat' => (string) $existing['ESTAT'],
        ];
    }

    public function applyCreditByUuid(string $uuidCredit, string $uuidFactura, array $input): array
    {
        try {
            return $this->applyCredit($uuidCredit, 'uuid', $uuidFactura, $input);
        } catch (\PDOException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            return $this->reuseCompensationAfterDuplicateKey($uuidCredit, 'uuid', $uuidFactura, $input);
        }
    }

    /** Read-only preflight; execution always repeats these checks under locks. */
    public function previewCompensation(string $uuidCredit, string $uuidFactura, array $input): array
    {
        return $this->transactions->run(function (\PDO $db) use ($uuidCredit, $uuidFactura, $input): array {
            [$credit, $invoice, $payload, $candidate] = $this->lockedCompensationContext($db, $uuidCredit, 'uuid', $uuidFactura, $input);
            $native=Uc004MultilineCreditOwner::locked($db,$invoice['UUID_FACTURA']);
            $ordinary=null;
            $independent=$candidate===null?null:$this->independent($db,$invoice,$credit,$payload,$candidate,false);
            if($native!==null)Uc004MultilineCreditOwner::application($db,$native,$credit,$payload);
            else if($independent===null)$ordinary=Uc004MultilineCreditOwner::ordinaryDestination($db,$credit,$invoice,$payload);
            $this->assertCreditCanBeApplied($db,$credit,$invoice,$payload['amount'],$native,$ordinary,$independent);
            if (isset($payload['target_enrollment_id'])) {
                if(isset($ordinary))$this->funds->findNetInvoiceLineForInscription($db, $uuidFactura, $payload['target_enrollment_id']);
                else $this->funds->findInvoiceLineForInscription($db, $uuidFactura, $payload['target_enrollment_id']);
            }
            return [
                'ok' => true, 'mutation_performed' => false,
                'uuid_credit' => $credit['UUID_CREDIT'], 'uuid_factura' => $invoice['UUID_FACTURA'],
                'num_visible' => $invoice['NUM_VISIBLE'], 'amount' => $payload['amount'],
                'movement_date' => $payload['movement_date'], 'notes' => $payload['notes'] ?? '',
                'holder_name' => $credit['HOLDER_NOM_RAO'],
                'holder_tax_id' => $credit['HOLDER_NIF_CIF'] ?? null,
                'source_type' => $credit['SOURCE_TYPE'],
                'uuid_factura_origen' => $credit['UUID_FACTURA_ORIGEN'] ?? null,
                'import_disponible' => $credit['IMPORT_DISPONIBLE'],
                'invoice_outstanding' => $this->outstanding($db,$invoice,$native,$ordinary,$independent),
                'review_after' => $credit['REVIEW_AFTER'] ?? null,
                'review_required' => $this->creditReviewRequired($credit),
                'context_hash' => $this->compensationContextHash($db, $credit, $invoice,$payload['target_enrollment_id']??null,$payload['amount'],$independent),
                'target_enrollment_id' => $payload['target_enrollment_id'] ?? null,
                'target_invoice_line_id' => $payload['target_invoice_line_id'] ?? null,
                ...($independent===null?[]:['independent_target'=>['kind'=>$independent['kind'],'line'=>$independent['line'],'case'=>$independent['case']]]),
                ...(!isset($ordinary)?[]:['member_outstanding'=>GroupedUc004Coverage::money($ordinary['member_pending'])]),
            ];
        });
    }

    private function creditReviewRequired(array $credit): bool
    {
        $date = $credit['REVIEW_AFTER'] ?? null;
        if ($date === null || $date === '') return false;
        $timezone = new \DateTimeZone((string) (getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'));
        return (string) $date <= (new \DateTimeImmutable('today', $timezone))->format('Y-m-d');
    }

    private function assertCreditReviewed(array $credit, array $input): void
    {
        if ($this->creditReviewRequired($credit) && ($input['credit_review_confirmed'] ?? false) !== true) {
            throw SifException::validation('Credit balance requires operator review before compensation');
        }
    }

    private function compensationContextHash(\PDO $db, array $credit, array $invoice,?int $target=null,?string $amount=null,?array $independent=null): string
    {
        return hash('sha256', json_encode([
            $credit['UUID_CREDIT'], $credit['HOLDER_NIF_CIF'] ?? null, $credit['HOLDER_NOM_RAO'],
            $credit['SOURCE_TYPE'], $credit['UUID_FACTURA_ORIGEN'] ?? null,
            $credit['IMPORT_DISPONIBLE'], $credit['ESTAT'], $credit['REVIEW_AFTER'] ?? null,
            $invoice['UUID_FACTURA'], $invoice['BILLING_NIF_CIF'] ?? null, $invoice['BILLING_NOM_RAO'] ?? null,
            $invoice['ESTAT_FACTURA'], $invoice['TIPUS_SERIE'], $invoice['TIPUS_FACTURA'],
            $this->credits->invoiceOutstandingAmount($db, (string) $invoice['UUID_FACTURA']),
            ...(($native=Uc004MultilineCreditOwner::locked($db,$invoice['UUID_FACTURA']))===null?[]:[$native['hash'],$native['events'],$target]),
            ...($independent!==null?[$independent,$amount]:(($ordinary=Uc004MultilineCreditOwner::ordinaryDestination($db,$credit,$invoice,['target_enrollment_id'=>$target]))===null?[]:[$ordinary,$amount])),
        ], JSON_THROW_ON_ERROR));
    }

    private function assertCompensationContext(\PDO $db, array $credit, array $invoice, array $input,?int $target=null,?string $amount=null,?array $independent=null): void
    {
        if (isset($input['expected_context_hash']) && (!is_string($input['expected_context_hash'])
            || !hash_equals($this->compensationContextHash($db, $credit, $invoice,$target,$amount,$independent), $input['expected_context_hash']))) {
            throw SifException::conflict('Credit or invoice changed after operator review');
        }
    }

    public function applyCreditByNumVisible(string $uuidCredit, string $numVisible, array $input): array
    {
        try {
            return $this->applyCredit($uuidCredit, 'num_visible', $numVisible, $input);
        } catch (\PDOException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            return $this->reuseCompensationAfterDuplicateKey($uuidCredit, 'num_visible', $numVisible, $input);
        }
    }

    public function applyCreditByUuidInTransaction(
        \PDO $db,
        string $uuidCredit,
        string $uuidFactura,
        array $input
    ): array {
        return $this->applyCreditInTransaction(
            $db,
            $uuidCredit,
            'uuid',
            $uuidFactura,
            $input
        );
    }

    public function applyCreditByNumVisibleInTransaction(
        \PDO $db,
        string $uuidCredit,
        string $numVisible,
        array $input
    ): array {
        return $this->applyCreditInTransaction(
            $db,
            $uuidCredit,
            'num_visible',
            $numVisible,
            $input
        );
    }

    private function applyCreditInTransaction(
        \PDO $db,
        string $uuidCredit,
        string $invoiceSelectorType,
        string $invoiceSelector,
        array $input
    ): array {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'applyCreditInTransaction requires an active transaction'
            );
        }

        [$credit, $invoice, $payload, $candidate] = $this->lockedCompensationContext(
            $db,
            $uuidCredit,
            $invoiceSelectorType,
            $invoiceSelector,
            $input
        );

        $native=Uc004MultilineCreditOwner::locked($db,$invoice['UUID_FACTURA']);
        if($native!==null){
            $existing=$this->payments->findByIdempotencyKey($db,$payload['idempotency_key'],true);
            return Uc004MultilinePaymentOwner::compensate($db,$native,$credit,$payload,$existing,
                fn()=> $this->applyLocked($db,$credit,$invoice,$payload,$input,$native));
        }
        $existing=$this->payments->findByIdempotencyKey($db,$payload['idempotency_key'],true);
        if($candidate!==null){
            if($existing===null&&!isset($input['expected_context_hash']))throw SifException::conflict('Independent compensation requires a reviewed preview');
            $independent=$this->independent($db,$invoice,$credit,$payload,$candidate,$existing!==null);
            return IndependentInvoiceCompensationOwner::withApplication($db,$independent,$payload,$credit,
                fn()=> $this->applyLocked($db,$credit,$invoice,$payload,$input,null,null,$independent));
        }
        $ordinary=Uc004MultilineCreditOwner::ordinaryDestination($db,$credit,$invoice,$payload,$existing!==null);
        if($ordinary!==null&&$existing===null&&!isset($input['expected_context_hash']))
            throw SifException::conflict('UC004 ordinary compensation requires a reviewed preview');
        $result=Uc004NonNativeCompensationLedger::withApplication($db,$ordinary??[],$payload,fn()=> $this->applyLocked($db,$credit,$invoice,$payload,$input,null,$ordinary));
        return $ordinary===null?$result:$result+($ordinary['family']===null?['uc004_ordinary_projection_required'=>true]:['uc004_specialist_projection_required'=>true]);
    }

    private function independent(\PDO $db,array $invoice,array $credit,array $payload,array $candidate,bool $replay):array
    {
        $web=(!$replay&&$candidate['kind']==='USOC_ENTITY'&&$this->independentWeb!==null)?($this->independentWeb)():null;
        return IndependentInvoiceCompensationOwner::prepare($db,$invoice,$credit,$payload,$candidate,$web,$replay);
    }

    private function applyLocked(\PDO $db,array $credit,array $invoice,array $payload,array $input,?array $native,?array $ordinary=null,?array $independent=null):array
    {
        $existing = $this->payments->findByIdempotencyKey(
            $db,
            $payload['idempotency_key'],
            true
        );
        if ($existing !== null) {
            $this->assertSamePaymentPayload($payload, $existing);
            $this->ensureCompensationFundAllocation(
                $db,
                $payload,
                (string) $existing['UUID_PAYMENT'],
                $credit,
                $invoice
            );
            $result = $this->existingPaymentResult($existing, $credit, $invoice);
            $result['payment_idempotency_key'] = (string) $existing['IDEMPOTENCY_KEY'];

            return $result;
        }

        $this->assertCreditCanBeApplied(
            $db,
            $credit,
            $invoice,
            $payload['amount'],$native,$ordinary,$independent
        );
        $this->assertCreditReviewed($credit, $input);
        $this->assertCompensationContext($db, $credit, $invoice, $input,$payload['target_enrollment_id']??null,$payload['amount'],$independent);

        try {
            $payment = $this->payments->createPayment($db, $payload);
        } catch (\PDOException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            $existing = $this->payments->findByIdempotencyKey(
                $db,
                $payload['idempotency_key'],
                true
            );
            if ($existing === null) {
                throw $exception;
            }

            $this->assertSamePaymentPayload($payload, $existing);
            $this->ensureCompensationFundAllocation(
                $db,
                $payload,
                (string) $existing['UUID_PAYMENT'],
                $credit,
                $invoice
            );
            $result = $this->existingPaymentResult($existing, $credit, $invoice);
            $result['payment_idempotency_key'] = (string) $existing['IDEMPOTENCY_KEY'];

            return $result;
        }

        $this->ensureCompensationFundAllocation(
            $db,
            $payload,
            (string) $payment['uuid_payment'],
            $credit,
            $invoice
        );
        $updatedCredit = $this->consumeCredit(
            $db,
            $credit,
            $payload['amount']
        );

        if($ordinary['destination_ledger']['corrected']??false)
            GroupedUc004Coverage::refreshEconomicProjection($db,$invoice['UUID_FACTURA']);

        return [
            'ok' => true,
            'idempotency_reused' => false,
            'uuid_payment' => $payment['uuid_payment'],
            'uuid_credit' => $updatedCredit['UUID_CREDIT'],
            'uuid_factura' => $invoice['UUID_FACTURA'],
            'num_visible' => $invoice['NUM_VISIBLE'],
            'import_disponible' => $updatedCredit['IMPORT_DISPONIBLE'],
            'credit_estat' => $updatedCredit['ESTAT'],
            'payment_idempotency_key' => $payload['idempotency_key'],
        ];
    }

    private function applyCredit(string $uuidCredit, string $invoiceSelectorType, string $invoiceSelector, array $input): array
    {
        $result=$this->transactions->run(fn(\PDO $db)=>$this->applyCreditInTransaction($db,$uuidCredit,$invoiceSelectorType,$invoiceSelector,$input));
        if(!isset($result['uc004_projection_required']))unset($result['payment_idempotency_key']);
        return $result;
    }

    private function reuseCompensationAfterDuplicateKey(
        string $uuidCredit,
        string $invoiceSelectorType,
        string $invoiceSelector,
        array $input
    ): array {
        $result=$this->transactions->run(fn(\PDO $db)=>$this->applyCreditInTransaction($db,$uuidCredit,$invoiceSelectorType,$invoiceSelector,$input));
        if(!isset($result['uc004_projection_required']))unset($result['payment_idempotency_key']);
        return $result;
    }

    private function lockedCompensationContext(
        \PDO $db,
        string $uuidCredit,
        string $invoiceSelectorType,
        string $invoiceSelector,
        array $input
    ): array {
        // Acquire the complete native FLOW scope before credit/invoice row locks.
        $candidate=$invoiceSelectorType==='uuid'?$this->invoices->findByUuid($db,trim($invoiceSelector)):
            $this->invoices->findByNumVisible($db,trim($invoiceSelector));
        $independent=$candidate===null?null:Uc004MultilineCreditOwner::lockApplicationScope($db,$candidate['UUID_FACTURA'],trim($uuidCredit),$input);
        $credit = $this->credits->findByUuid($db, trim($uuidCredit), true);
        if ($credit === null) {
            throw SifException::validation('Credit balance not found');
        }

        if ($invoiceSelectorType === 'uuid') {
            $invoice = $this->invoices->findByUuid($db, trim($invoiceSelector), true);
        } else {
            $invoice = $this->invoices->findByNumVisible($db, trim($invoiceSelector), true);
        }

        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for credit compensation');
        }

        $this->assertCreditHolderMatchesInvoice($db, $credit, $invoice);


        $source=$credit['UUID_FACTURA_ORIGEN']??null;
        if($independent===null&&is_string($source)&&\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$source)!==null
            &&\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$invoice['UUID_FACTURA'])===null){
            $family=Uc004NonNativeCompensationLedger::family($db,$invoice['UUID_FACTURA'],true);
            if($family!==null){
                if(isset($input['uuid_operation'])&&$input['uuid_operation']!==$family['operation'])
                    throw SifException::conflict('UC004 compensation operation mismatch');
                $input['uuid_operation']=$family['operation'];
            }
        }

        $payload = $this->paymentValidator->validate(
            $this->builder->forCompensation($credit['UUID_CREDIT'], $invoice['UUID_FACTURA'], $input, $invoice)
        );

        // Preserve the payload of historical applications whose provider_ref
        // was the credit UUID. Only an exact idempotency-key lookup may select
        // this compatibility path; a new application always gets its own ref.
        $existing = $this->payments->findByIdempotencyKey($db, $payload['idempotency_key'], true);
        if ($existing !== null && (string) ($existing['PROVIDER_REF'] ?? '') === (string) $credit['UUID_CREDIT']) {
            $payload['provider_ref'] = (string) $credit['UUID_CREDIT'];
        }

        return [$credit, $invoice, $payload, $independent];
    }

    private function ensureCompensationFundAllocation(
        \PDO $db,
        array $payload,
        string $uuidPayment,
        array $credit,
        array $invoice
    ): void {
        $idInsc = (int) ($payload['target_enrollment_id'] ?? 0);
        if ($idInsc <= 0) {
            return;
        }

        $source=$credit['UUID_FACTURA_ORIGEN']??null;
        $nonNative=is_string($source)
            &&\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$source)!==null
            &&\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$invoice['UUID_FACTURA'])===null;
        $line = $nonNative
            ?$this->funds->findNetInvoiceLineForInscription($db,$invoice['UUID_FACTURA'],$idInsc)
            :$this->funds->findInvoiceLineForInscription($db,$invoice['UUID_FACTURA'],$idInsc);

        $key = (string) $payload['idempotency_key'];
        $correlationId = trim((string) ($payload['correlation_id'] ?? ''));
        if ($correlationId === '') {
            $correlationId = 'UC006|COMPENSATION|'
                . substr(hash('sha256', $key), 0, 32);
        }

        $this->funds->insertOrReuseCreditCompensationAllocation(
            $db,
            [
                'idempotency_key' => 'FUND|COMPENSATION|'
                    . hash('sha256', $key)
                    . '|INSC:' . $idInsc,
                'order' => max(1, (int) ($line['ORDRE'] ?? 1)),
                'uuid_payment' => $uuidPayment,
                'uuid_credit' => (string) $credit['UUID_CREDIT'],
                'uuid_factura' => (string) $invoice['UUID_FACTURA'],
                'invoice_line_id' => (int) $line['ID'],
                'id_insc' => $idInsc,
                'amount' => $payload['amount'],
                'currency' => 'EUR',
                'uuid_operation' => $payload['uuid_operation'] ?? null,
                'correlation_id' => $correlationId,
                'notes' => $payload['notes']
                    ?? 'UC-006 credit compensation allocated to enrollment',
            ]
        );
    }

    private function assertCreditCanBeApplied(\PDO $db, array $credit, array $invoice, string $amount, ?array $native=null,?array $ordinary=null,?array $independent=null): void
    {
        if ((!in_array($invoice['ESTAT_FACTURA']??'', ($native===null&&!($ordinary['destination_ledger']['corrected']??false))?['ISSUED']:['ISSUED','RECTIFIED'],true))
            || ($invoice['TIPUS_SERIE'] ?? '') === 'R'
            || str_starts_with((string) ($invoice['TIPUS_FACTURA'] ?? ''), 'R')) {
            throw SifException::conflict('Credit compensation requires an active issued invoice');
        }
        if (($credit['ESTAT'] ?? '') !== 'ACTIVE') {
            throw SifException::validation('Credit balance is not active');
        }

        $amountCents = $this->cents($amount);
        $availableCents = $this->cents((string) $credit['IMPORT_DISPONIBLE']);
        if ($amountCents > $availableCents) {
            throw SifException::validation('Compensation amount exceeds available credit');
        }

        $outstanding = $this->outstanding($db,$invoice,$native,$ordinary,$independent);
        if ($amountCents > $this->cents($outstanding)) {
            throw SifException::validation('Compensation amount exceeds invoice outstanding amount');
        }
    }

    private function outstanding(\PDO $db,array $invoice,?array $native,?array $ordinary,?array $independent=null):string
    {
        if($independent!==null)return GroupedUc004Coverage::money($independent['pending']);
        if($native!==null)return GroupedUc004Coverage::money(array_sum($native['state']['pending']));
        if($ordinary!==null)return GroupedUc004Coverage::money(Uc004NonNativeCompensationLedger::pending($ordinary['destination_ledger']));
        return $this->credits->invoiceOutstandingAmount($db,(string)$invoice['UUID_FACTURA']);
    }

    private function assertCreditHolderMatchesInvoice(
        \PDO $db,
        array $credit,
        array $invoice
    ): void {
        $invoiceTaxId = $this->normalizeTaxId(
            (string) ($invoice['BILLING_NIF_CIF'] ?? '')
        );
        $creditTaxId = $this->normalizeTaxId(
            (string) ($credit['HOLDER_NIF_CIF'] ?? '')
        );

        if ($creditTaxId === '') {
            $originUuid = trim((string) ($credit['UUID_FACTURA_ORIGEN'] ?? ''));
            if ($originUuid !== '') {
                $origin = $this->invoices->findByUuid($db, $originUuid);
                if ($origin !== null) {
                    $creditTaxId = $this->normalizeTaxId(
                        (string) ($origin['BILLING_NIF_CIF'] ?? '')
                    );
                }
            }
        }

        if ($creditTaxId !== '') {
            if ($invoiceTaxId === '' || !hash_equals($creditTaxId, $invoiceTaxId)) {
                throw SifException::conflict(
                    'Credit balance holder does not match invoice fiscal recipient'
                );
            }

            return;
        }

        $creditName = $this->normalizeHolderName(
            (string) ($credit['HOLDER_NOM_RAO'] ?? '')
        );
        $invoiceName = $this->normalizeHolderName(
            (string) ($invoice['BILLING_NOM_RAO'] ?? '')
        );

        if ($creditName === ''
            || $invoiceName === ''
            || !hash_equals($creditName, $invoiceName)
        ) {
            throw SifException::conflict(
                'Credit balance holder cannot be matched to invoice recipient'
            );
        }
    }

    private function normalizeTaxId(string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value))) ?? '';
    }

    private function normalizeHolderName(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return mb_strtoupper($value, 'UTF-8');
    }

    private function consumeCredit(\PDO $db, array $credit, string $amount): array
    {
        $availableCents = $this->cents((string) $credit['IMPORT_DISPONIBLE']);
        $newAvailable = $this->amount(max(0, $availableCents - $this->cents($amount)));
        $status = $newAvailable === '0.00' ? 'USED' : 'ACTIVE';

        $this->credits->updateAvailableAmount($db, (string) $credit['UUID_CREDIT'], $newAvailable, $status);
        $credit['IMPORT_DISPONIBLE'] = $newAvailable;
        $credit['ESTAT'] = $status;

        return $credit;
    }

    private function assertSamePaymentPayload(array $payload, array $existing): void
    {
        $version = (int) ($existing['PAYLOAD_HASH_VERSION'] ?? 1);
        $hash = (string) ($existing['PAYLOAD_HASH'] ?? '');

        if ($version === 1) {
            try {
                $legacy = json_encode(
                    $payload,
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_PRESERVE_ZERO_FRACTION
                    | JSON_THROW_ON_ERROR
                );
            } catch (\JsonException $exception) {
                throw SifException::validation('Invalid payment payload encoding');
            }

            $this->idempotency->assertMatches($legacy, $hash);

            return;
        }

        if ($version !== 2) {
            throw SifException::conflict('Unknown payment idempotency hash version');
        }

        $this->idempotency->assertMatches($payload, $hash);
    }

    private function existingPaymentResult(array $existing, array $credit, array $invoice): array
    {
        return [
            'ok' => true,
            'idempotency_reused' => true,
            'uuid_payment' => $existing['UUID_PAYMENT'],
            'uuid_credit' => $credit['UUID_CREDIT'],
            'uuid_factura' => $invoice['UUID_FACTURA'],
            'num_visible' => $invoice['NUM_VISIBLE'],
            'import_disponible' => $credit['IMPORT_DISPONIBLE'],
            'credit_estat' => $credit['ESTAT'],
        ];
    }

    private function isDuplicateKeyException(\PDOException $exception): bool
    {
        return (string) $exception->getCode() === '23000';
    }

    private function cents(string $amount): int
    {
        return \Prisma\Sif\Domain\StrictMoneyCents::parse($amount);
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
