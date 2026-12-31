<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PayloadIdempotencyValidatorInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\PaymentRepository;

final class PaymentService
{
    public function __construct(
        private TransactionRunner $transactions,
        private PaymentPayloadValidator $validator,
        private PaymentRepository $payments,
        private ?PayloadIdempotencyValidatorInterface $idempotency = null
    ) {
        $this->idempotency ??= new PayloadIdempotencyValidator();
    }

    public function registerPayment(array $payload, ?callable $afterPersist = null): array
    {
        return $this->transactions->run(
            fn (\PDO $db): array => $this->registerPaymentInTransaction($db, $payload, $afterPersist)
        );
    }


    /** Used exclusively by the original signed CURS callback. */
    public function registerMultilineCourseCharge(array $payload,?callable $afterPersist=null):array
    {
        return $this->transactions->run(fn (\PDO $db):array=>Uc004MultilinePaymentOwner::charge(
            $db,$this,$payload,null,null,['id_insc'=>$payload['inscription_id'],'idpag'=>$payload['idpag']],$afterPersist));
    }

    /** Narrow, signed custody terminal: generic payment validation is unchanged.
     * Caller owns the transaction containing the immutable FAC044 case event. */
    public function registerFullyReturnedCustodyInTransaction(\PDO $db,RedsysUnallocatedReturn $owner):array
    {
        $commands=$owner->commands($db);
        $savepoint='fac044_returned_custody';
        $db->exec('SAVEPOINT '.$savepoint);
        try {
            $charge=$this->payments->createPayment($db,$commands['charge']);
            $refund=$this->payments->createPayment($db,$commands['refund']);
            $event=$owner->eventProof(['charge_uuid'=>$charge['uuid_payment'],'refund_uuid'=>$refund['uuid_payment']]);
            if (!RedsysUnallocatedReturn::verifyTerminal($db,$event['ds_order'],$event))
                throw new \DomainException('FAC044 custody pair failed canonical revalidation');
            $db->exec('RELEASE SAVEPOINT '.$savepoint);
            return $event;
        } catch (\Throwable $e) {
            $this->rollbackCreateAttempt($db,$savepoint);
            throw $e;
        }
    }

    /** Monotonic verified custody journal, never a generic payment endpoint. */
    public function registerCustodyBalanceInTransaction(\PDO $db,RedsysCustodyBalance $owner):array
    {
        $commands=$owner->commands($db);
        $savepoint='fac044_custody_balance';
        $db->exec('SAVEPOINT '.$savepoint);
        try {
            $ids=$commands['existing'];
            foreach ($commands['new'] as $k=>$payload) $ids[$k]=$this->payments->createPayment($db,$payload)['uuid_payment'];
            $event=$owner->eventProof($ids);
            if (!RedsysCustodyBalance::verify($db,$event['ds_order'],$event))
                throw new \DomainException('FAC044 custody balance did not persist exactly');
            $db->exec('RELEASE SAVEPOINT '.$savepoint);
            return $event;
        } catch (\Throwable $e) {
            $this->rollbackCreateAttempt($db,$savepoint);
            throw $e;
        }
    }

    /** Private bank-reviewed TPV: no generic unallocated CHARGE endpoint. */
    public function registerExternalTpvInTransaction(\PDO $db,ManualExternalTpvReceipt $owner):string
    {
        if(!$db->inTransaction())throw new \LogicException('Owning receipt transaction required');
        return $owner->create($db,$this->payments);
    }

    public function registerPaymentInTransaction(
        \PDO $db,
        array $payload,
        ?callable $afterPersist = null
    ): array {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'registerPaymentInTransaction requires an active transaction'
            );
        }

        // Reject unsupported public recipient selectors before any economic lookup.
        PaymentSingleRecipientGuard::assertSupportedRequest($payload);
        Fac044UsocStudentTransfer::assertPayment($db,$payload);
        Uc004MultilinePaymentOwner::assertRoute($db,$payload);
        UsocEntityRefundOwner::assertRoute($db,$payload);
        IndependentInvoicePendingRefund::assertRoute($db,$payload);
        $idempotencyKey = $this->validator->validateIdempotencyKey($payload);
        self::assertNotCustodyKey($idempotencyKey);
        $payload['idempotency_key'] = $idempotencyKey;
        SensitiveDiscountPaymentFence::beforePayment($db,$payload);
        $existing = $this->payments->findByIdempotencyKey($db, $idempotencyKey, true);
        if ($existing !== null) {
            return $this->reuseSameIdempotencyPayment(
                $db,
                $payload,
                $existing,
                $afterPersist
            );
        }

        $payload = $this->validator->validate($payload);

        $external = $this->payments->findByExternalReceipt($db, $payload, true);
        if ($external !== null) {
            return $this->reuseVerifiedExternalReceipt(
                $db,
                $payload,
                $external,
                $afterPersist
            );
        }

        $savepoint = 'sif_payment_create_' . bin2hex(random_bytes(8));
        $db->exec('SAVEPOINT ' . $savepoint);

        try {
            $created = $this->payments->createPayment($db, $payload);
        } catch (\Throwable $exception) {
            $this->rollbackCreateAttempt($db, $savepoint);

            if (!$exception instanceof \PDOException
                || !$this->isDuplicateKeyException($exception)
            ) {
                throw $exception;
            }

            $existing = $this->payments->findByIdempotencyKey(
                $db,
                $payload['idempotency_key'],
                true
            );
            if ($existing !== null) {
                return $this->reuseSameIdempotencyPayment(
                    $db,
                    $payload,
                    $existing,
                    $afterPersist
                );
            }

            $external = $this->payments->findByExternalReceipt(
                $db,
                $payload,
                true
            );
            if ($external !== null) {
                return $this->reuseVerifiedExternalReceipt(
                    $db,
                    $payload,
                    $external,
                    $afterPersist
                );
            }

            throw $exception;
        }

        try {
            $result = $this->finalizeResult($db, $payload, [
                'ok' => true,
                'idempotency_reused' => false,
                'uuid_payment' => $created['uuid_payment'],
            ], $afterPersist);
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            return $result;
        } catch (\Throwable $exception) {
            // Callback failures are never interpreted as payment collisions.
            $this->rollbackCreateAttempt($db, $savepoint);
            throw $exception;
        }



    }

    /**
     * Guard post-persist callbacks for an already-registered idempotency key.
     * A caller may catch a callback exception and commit unrelated work;
     * it must not preserve partial writes made by the callback.
     */
    private function reuseSameIdempotencyPayment(
        \PDO $db,
        array $payload,
        array $existing,
        ?callable $afterPersist
    ): array {
        self::assertNotCustodyKey((string)($existing['IDEMPOTENCY_KEY']??''));
        $savepoint = 'sif_idempotent_reuse_' . bin2hex(random_bytes(8));
        $db->exec('SAVEPOINT ' . $savepoint);
        try {
            $this->assertSamePayload($payload, $existing);
            $external = $this->payments->findByExternalReceipt($db, $payload, true);
            if ($external !== null
                && (string) $external['UUID_PAYMENT'] !== (string) $existing['UUID_PAYMENT']
            ) {
                throw \Prisma\Sif\Exception\SifException::conflict(
                    'Idempotency key conflicts with external receipt owner'
                );
            }
            $this->assertSameEconomicReceipt($db, $payload, $existing, true);
            $result = $this->finalizeResult(
                $db,
                $payload,
                $this->existingResult($existing),
                $afterPersist
            );
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            return $result;
        } catch (\Throwable $exception) {
            try {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            } catch (\Throwable $rollbackException) {
                throw new \RuntimeException(
                    'Could not rollback idempotent payment reuse',
                    0,
                    $rollbackException
                );
            }
            throw $exception;
        }
    }

    /**
     * The external receipt match, new aliases and the audit hook must be one
     * savepoint-atomic step when used inside an existing transaction.
     */
    private function reuseVerifiedExternalReceipt(
        \PDO $db,
        array $payload,
        array $existing,
        ?callable $afterPersist
    ): array {
        self::assertNotCustodyKey((string)($existing['IDEMPOTENCY_KEY']??''));
        $savepoint = 'sif_external_reuse_' . bin2hex(random_bytes(8));
        $db->exec('SAVEPOINT ' . $savepoint);
        try {
            // New idempotency key for an existing external receipt: the locked
            // payment's original channel/method and bank must remain coherent
            // before reconciliation can append any verified alias.
            Uc002ManualReceiptReplayIdentity::assert($payload, $existing);
            // A provider-only original may legitimately acquire one verified
            // bank reference. Once claimed, a second different reference
            // must not attach to the SAME immutable CHARGE.
            if (($payload['source_channel'] ?? null) === 'INTRANET'
                && in_array($payload['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
                && ($payload['movement_type'] ?? null) === 'CHARGE') {
                Uc002ManualReceiptAliasConsistency::assert(
                    $db, $payload, (string) ($existing['UUID_PAYMENT'] ?? '')
                );
            }
            $this->assertSameEconomicReceipt($db, $payload, $existing);
            $result = $this->finalizeResult(
                $db,
                $payload,
                $this->existingResult($existing, true),
                $afterPersist
            );
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            return $result;
        } catch (\Throwable $exception) {
            try {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            } catch (\Throwable $rollbackException) {
                throw new \RuntimeException(
                    'Could not rollback external receipt reuse',
                    0,
                    $rollbackException
                );
            }
            throw $exception;
        }
    }

    /** A custody claim may never be reused by an invoice/WEB post-persist callback. */
    public static function assertNotCustodyKey(string $key):void
    {
        if(str_starts_with(strtoupper($key),ManualExternalTpvInvoiceReceipt::PREFIX)&&!ManualExternalTpvInvoiceReceipt::activeKey($key))
            throw \Prisma\Sif\Exception\SifException::conflict('Payment is owned by specialist external TPV reconciliation');
        if(str_starts_with(strtoupper($key),ManualExternalTpvReceipt::PREFIX))
            throw \Prisma\Sif\Exception\SifException::conflict('Payment is owned by external TPV reconciliation');
        if (str_starts_with(strtoupper($key),'FAC044|CUSTODY_BALANCE|')
            || str_starts_with(strtoupper($key),'FAC044|CUSTODY_RETURN|'))
            throw \Prisma\Sif\Exception\SifException::conflict('Payment is owned by FAC044 custody reconciliation');
    }

    private function rollbackCreateAttempt(
        \PDO $db,
        string $savepoint
    ): void {
        try {
            $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
        } catch (\Throwable $rollbackException) {
            throw new \RuntimeException(
                'Could not rollback partial payment create attempt',
                0,
                $rollbackException
            );
        }
    }

    private function finalizeResult(
        \PDO $db,
        array $payload,
        array $result,
        ?callable $afterPersist
    ): array {
        if ($afterPersist !== null) {
            $afterPersist($db, $payload, $result);
        }

        // Only a scope-certified new grouped correction may collect against
        // the immutable economic origin. Bare payment writes roll back.
        if(($result['idempotency_reused']??false)===false&&($payload['movement_type']??null)==='CHARGE'){
            foreach($payload['allocations']??[] as $allocation){
                $uuid=$allocation['uuid_factura'];
                if(Uc004MultilinePaymentOwner::owns($db,$uuid))continue;
                if(!GroupedUc004Coverage::isShared($db,$uuid,true))continue;
                $members=GroupedUc004Coverage::readAll($db,$uuid,true);
                if(!isset(reset($members)['ORIGINAL_TOTAL']))continue;
                $paid=GroupedUc004Coverage::paidByMember($db,$uuid,$members,true);
                $part=$payload['enrollment_allocations']??[];
                if($part===[])$part=[['inscription_id'=>$payload['inscription_id'],'amount'=>$allocation['amount']]];
                $expected=[];foreach($part as $row)$expected[(int)$row['inscription_id']]=$this->toCents($row['amount']);
                $q=$db->prepare("SELECT ID_INSC_DESTI,IMPORT FROM enrollment_fund_movement
                    WHERE UUID_FACTURA=? AND UUID_PAYMENT=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION' FOR UPDATE");
                $q->execute([$uuid,$result['uuid_payment']]);
                $actual=[];foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $row){
                    $id=(int)$row['ID_INSC_DESTI'];$actual[$id]=($actual[$id]??0)+$this->toCents($row['IMPORT']);
                }
                ksort($expected);ksort($actual);
                if($actual!==$expected)throw \Prisma\Sif\Exception\SifException::conflict('Corrected grouped receipt lacks its exact committed member lots');
                GroupedUc004Coverage::refreshEconomicProjection($db,$uuid);
            }
        }
        return $result;
    }

    private function assertSamePayload(array $payload, array $existing): void
    {
        $hash = (string) ($existing['PAYLOAD_HASH'] ?? '');
        if ((int) ($existing['PAYLOAD_HASH_VERSION'] ?? 1) === 1) {
            // Legacy rows were hashed with json_encode in incoming key order.
            // Never compare a legacy fingerprint as if it were canonical v2.
            try {
                $legacy = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw \Prisma\Sif\Exception\SifException::validation('Invalid payment payload encoding');
            }
            $this->idempotency->assertMatches($legacy, $hash);
            return;
        }
        if ((int) $existing['PAYLOAD_HASH_VERSION'] !== 2) {
            throw \Prisma\Sif\Exception\SifException::conflict('Unknown payment idempotency hash version');
        }
        $this->idempotency->assertMatches($payload, $hash);
    }

    private function assertSameEconomicReceipt(\PDO $db, array $payload, array $existing,bool $originalKeyVerified=false): void
    {
        if ((string) ($existing['ESTAT'] ?? '') !== 'CONFIRMED') {
            throw \Prisma\Sif\Exception\SifException::conflict('External receipt payment is not confirmed');
        }

        if ((string) ($existing['TIPUS_MOVIMENT'] ?? '') !== (string) ($payload['movement_type'] ?? '')) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'External receipt already exists with a different movement type'
            );
        }

        if ($this->toCents((string) ($existing['IMPORT'] ?? '0'))
            !== $this->toCents((string) ($payload['amount'] ?? '0'))
        ) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'External receipt already exists with a different amount'
            );
        }

        $existingAllocations = $this->payments->findAllocations(
            $db,
            (string) ($existing['UUID_PAYMENT'] ?? '')
        );

        $expected = [];
        foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
            if (!is_array($allocation)) {
                continue;
            }
            $expected[] = [
                'uuid_factura' => trim((string) ($allocation['uuid_factura'] ?? '')),
                'amount_cents' => $this->toCents((string) ($allocation['amount'] ?? '0')),
                'allocation_type' => strtoupper(
                    trim((string) ($allocation['allocation_type'] ?? ''))
                ),
            ];
        }

        $actual = [];
        foreach ($existingAllocations as $allocation) {
            $actual[] = [
                'uuid_factura' => trim((string) ($allocation['UUID_FACTURA'] ?? '')),
                'amount_cents' => $this->toCents((string) ($allocation['IMPORT_ASSIGNAT'] ?? '0')),
                'allocation_type' => strtoupper(
                    trim((string) ($allocation['TIPUS_ASSIGNACIO'] ?? ''))
                ),
            ];
        }

        usort(
            $expected,
            static fn (array $a, array $b): int =>
                ($a['uuid_factura'] <=> $b['uuid_factura'])
                ?: ($a['amount_cents'] <=> $b['amount_cents'])
                ?: ($a['allocation_type'] <=> $b['allocation_type'])
        );
        usort(
            $actual,
            static fn (array $a, array $b): int =>
                ($a['uuid_factura'] <=> $b['uuid_factura'])
                ?: ($a['amount_cents'] <=> $b['amount_cents'])
                ?: ($a['allocation_type'] <=> $b['allocation_type'])
        );

        if ($expected !== $actual
            && !($originalKeyVerified && ManualWorkspaceHistoricalReceiptCommand::permitsOriginalReplay($db,$existing,$expected,$actual))) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'External receipt already exists with different invoice allocation semantics'
            );
        }

        // Compare the STORED invoice family, after proving exact allocation
        // equivalence and before any alias or post-persist callback. An old
        // mixed-recipient CHARGE must not gain a fresh successful replay.
        (new PaymentSingleRecipientGuard())->assertLocked($db, array_replace($payload, [
            'movement_type' => (string) $existing['TIPUS_MOVIMENT'],
            'allocations' => array_map(static fn (array $allocation): array => [
                'uuid_factura' => (string) $allocation['UUID_FACTURA'],
            ], $existingAllocations),
        ]));

        // Persist aliases only after the original economic movement is verified.
        $this->payments->claimVerifiedExternalReceipts(
            $db,
            $payload,
            (string) ($existing['UUID_PAYMENT'] ?? '')
        );
    }

    private function toCents(string $amount): int
    {
        return \Prisma\Sif\Domain\StrictMoneyCents::parse($amount);
    }

    private function existingResult(array $existing, bool $reconciledExternal = false): array
    {
        return [
            'ok' => true,
            'idempotency_reused' => true,
            'reconciled_existing' => $reconciledExternal,
            'uuid_payment' => $existing['UUID_PAYMENT'],
        ];
    }

    private function isDuplicateKeyException(\PDOException $exception): bool
    {
        if ((string) $exception->getCode() !== '23000') {
            return false;
        }

        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        if ($driverCode !== 1062) {
            return false;
        }

        $message = strtoupper((string) ($exception->errorInfo[2] ?? $exception->getMessage()));

        if (str_contains($message, 'IDEMPOTENCY_KEY')
            || str_contains($message, 'UQ_PAYMENT_EXTERNAL_RECEIPT_TYPE_VALUE')
        ) {
            return true;
        }

        // Do not treat a duplicate PRIMARY in an unrelated table, including
        // one raised by afterPersist, as a safe payment-idempotency retry.
        if (preg_match(
            "/KEY '(?:PRIMARY|PAYMENT_EXTERNAL_RECEIPT_CLAIM\\.PRIMARY)'/",
            $message
        ) !== 1) {
            return false;
        }

        return preg_match(
            "/DUPLICATE ENTRY '(?:DS_ORDER|PROVIDER_REF|BANK_REFERENCE|BANK_REF)\\|/",
            $message
        ) === 1;
    }
}

