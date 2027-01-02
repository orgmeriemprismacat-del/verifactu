<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\ExactSqlDecimal;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\InstallmentInvoiceEligibilityPolicy;

final class PaymentRepository
{
    public function __construct(
        private UuidGenerator $uuidGenerator,
        private PaymentStatusCalculator $statusCalculator
    ) {
    }

    public function findByIdempotencyKey(\PDO $db, string $key, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM payment_transaction WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function findAllocationsForInvoice(
        \PDO $db,
        string $uuidPayment,
        string $uuidFactura,
        bool $forUpdate = false
    ): array {
        $sql = 'SELECT UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
                FROM payment_allocation
                WHERE UUID_PAYMENT = ? AND UUID_FACTURA = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidPayment, $uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findByExternalReceipt(\PDO $db, array $payload, bool $forUpdate = false): ?array
    {
        $receipts = $this->externalReceipts($payload);
        if ($receipts === []) {
            return null;
        }

        $existing = null;
        foreach ($receipts as $receipt) {
            $claimKeys = $receipt['aliases'] ?? [$receipt['key']];
            $marks = implode(', ', array_fill(0, count($claimKeys), '?'));
            $sql = "SELECT DISTINCT pt.*
                    FROM payment_external_receipt_claim c
                    INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT = c.UUID_PAYMENT
                    WHERE c.RECEIPT_KEY IN ({$marks})
                    ORDER BY pt.ID
                    LIMIT 2";
            if ($forUpdate) {
                $sql .= ' FOR UPDATE';
            }

            $stmt = $db->prepare($sql);
            $stmt->execute($claimKeys);
            $claimedRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($claimedRows) > 1) {
                throw SifException::conflict(
                    'External receipt aliases point to different payment transactions'
                );
            }
            $matched = $claimedRows[0] ?? null;

            $column = match ($receipt['type']) {
                'DS_ORDER' => 'DS_ORDER',
                'PROVIDER_REF' => 'PROVIDER_REF',
                default => 'REFERENCIA_BANCARIA',
            };
            $sql = "SELECT * FROM payment_transaction
                    WHERE {$column} = ?
                    ORDER BY ID ASC
                    LIMIT 2";
            if ($forUpdate) {
                $sql .= ' FOR UPDATE';
            }

            $stmt = $db->prepare($sql);
            $stmt->execute([$receipt['value']]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            if (count($rows) > 1) {
                throw SifException::conflict(
                    'External receipt matches multiple existing payments'
                );
            }

            $legacy = $rows[0] ?? null;
            if ($matched !== null && $legacy !== null
                && (string) $matched['UUID_PAYMENT'] !== (string) $legacy['UUID_PAYMENT']
            ) {
                throw SifException::conflict('Receipt claim conflicts with stored payment reference');
            }
            $matched ??= $legacy;

            if ($matched === null) {
                continue;
            }

            if ($existing !== null
                && (string) ($existing['UUID_PAYMENT'] ?? '')
                    !== (string) ($matched['UUID_PAYMENT'] ?? '')
            ) {
                throw SifException::conflict(
                    'External receipt identifiers point to different payments'
                );
            }

            $this->assertReceiptCompatibleWithPayment($receipt, $matched);
            $existing = $matched;
        }

        if ($existing !== null) {
            foreach ($receipts as $receipt) {
                $this->assertReceiptCompatibleWithPayment(
                    $receipt,
                    $existing
                );
            }

            // Deliberately read-only: PaymentService verifies the full
            // economic receipt before new aliases can be persisted.
        }

        return $existing;
    }

    /**
     * Only call this after PaymentService has checked the movement amount,
     * type and invoice allocations. Isolate aliases inside the outer transaction
     * so callers cannot accidentally commit half a claim set after a conflict.
     */
    public function claimVerifiedExternalReceipts(
        \PDO $db,
        array $payload,
        string $uuidPayment
    ): void {
        if (!$db->inTransaction() || trim($uuidPayment) === '') {
            throw new \RuntimeException(
                'Verified external receipt claims require a payment and active transaction'
            );
        }

        $savepoint = 'sif_verified_receipt_claims_' . bin2hex(random_bytes(8));
        $db->exec('SAVEPOINT ' . $savepoint);
        try {
            $this->claimExternalReceipts($db, $payload, $uuidPayment);
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
        } catch (\Throwable $exception) {
            try {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            } catch (\Throwable $rollbackException) {
                throw new \RuntimeException(
                    'Could not rollback partially claimed external receipt aliases',
                    0,
                    $rollbackException
                );
            }
            throw $exception;
        }
    }

    public function findAllocations(\PDO $db, string $uuidPayment): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             FROM payment_allocation
             WHERE UUID_PAYMENT = ?
             ORDER BY UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO'
        );
        $stmt->execute([$uuidPayment]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function createPayment(\PDO $db, array $payload): array
    {
        \Prisma\Sif\Service\IndependentInvoiceCompensationOwner::assertRoute($db,$payload);
        \Prisma\Sif\Service\ManualExternalTpvReceipt::assertPaymentOwner($db,$payload);
        \Prisma\Sif\Service\IndependentInvoicePendingRefund::assertRoute($db,$payload);
        \Prisma\Sif\Service\Uc004MultilinePaymentOwner::assertRoute($db,$payload);
        if(str_starts_with((string)($payload['idempotency_key']??''),'PAYMENT|RECONCILIATION|MANUAL:'))
            \Prisma\Sif\Service\ManualIndependentHistoricalTpvService::assertReceiptOwner($db,$payload);
        (new \Prisma\Sif\Service\PaymentSingleRecipientGuard())->assertLocked($db, $payload);
        // Includes canonical issuers and credit compensation that call the
        // repository directly instead of the generic PaymentService facade.
        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforePayment($db,$payload);
        \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertPayment($db,$payload);
        \Prisma\Sif\Service\RedsysGiftPrincipalAccount::assertRefundRoute($db,$payload);
        $this->assertAllocationsWithinOutstanding($db, $payload);
        $this->assertInstallmentAllocationsAllowed($db, $payload);
        $uuid = $this->uuidGenerator->generate();

        $db->prepare(
            'INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                IMPORT, DATA_MOVIMENT, PROVIDER_REF, DS_ORDER, IDPAG, REFERENCIA_BANCARIA,
                BANK_NAME, PAYLOAD_HASH, PAYLOAD_HASH_VERSION, ESTAT, NOTES
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 2, \'CONFIRMED\', ?)'
        )->execute([
            $uuid,
            $payload['idempotency_key'],
            $payload['movement_type'],
            $payload['method'],
            $payload['source_channel'],
            $payload['amount'],
            $payload['movement_date'],
            $payload['provider_ref'] ?? null,
            $payload['ds_order'] ?? null,
            $payload['idpag'] ?? null,
            $payload['reference'] ?? null,
            $payload['bank'] ?? null,
            $this->hashPayload($payload),
            $payload['notes'] ?? null,
        ]);

        $this->claimExternalReceipts($db, $payload, $uuid);

        foreach ($payload['allocations'] as $allocation) {
            $this->createAllocation($db, $uuid, $allocation);
            $this->refreshInvoicePaymentStatus($db, $allocation['uuid_factura']);
        }

        return [
            'uuid_payment' => $uuid,
        ];
    }

    /** Append ONLY missing fiscal allocation rows for the original CHARGE.
     * The workspace has already locked and independently verified fund lots,
     * fiscal family and WEB projection. Never rewrite its immutable hash. */
    public function appendHistoricalFiscalAllocations(\PDO $db,array $config,string $uuid,string $hash,array $plan,?string $historicalCommand=null):void
    {
        $enabled=$historicalCommand===null?\Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand::enabled($config):\Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand::enabled($config);
        if(!$enabled||!$db->inTransaction())
            throw SifException::unavailable('Historical fiscal allocation terminal disabled');
        $q=$db->prepare("SELECT UUID_PAYMENT,PAYLOAD_HASH,IMPORT,IDPAG,TIPUS_MOVIMENT,ESTAT FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE");
        $q->execute([$uuid]);$p=$q->fetch(\PDO::FETCH_ASSOC);
        if(!is_array($p)||$p['PAYLOAD_HASH']!==$hash||$p['TIPUS_MOVIMENT']!=='CHARGE'||$p['ESTAT']!=='CONFIRMED')
            throw SifException::conflict('Original historical CHARGE changed');
        if($historicalCommand!==null){
            HistoricalFundFiscalLinkRepository::assertInstalled($db);
            $q=$db->prepare('SELECT l.UUID_MOVEMENT,l.COMMAND_ID FROM '.HistoricalFundFiscalLinkRepository::bindingSource($db).' l JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.UUID_MOVEMENT
                WHERE m.UUID_PAYMENT=? ORDER BY l.UUID_MOVEMENT');
            $q->execute([$uuid]);$links=$q->fetchAll(\PDO::FETCH_ASSOC);
            if($links===[]||array_unique(array_column($links,'COMMAND_ID'))!==[$historicalCommand])
                throw SifException::conflict('Original historical command does not own all fiscal links');
        }
        $q=$db->prepare("SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA FOR UPDATE");
        $q->execute([$uuid]);$current=$q->fetchAll(\PDO::FETCH_ASSOC);
        $q=$db->prepare("SELECT UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,ID_INSC_ORIGEN,IMPORT,CURRENCY,MOVEMENT_TYPE,UUID_CREDIT,REVERSES_UUID_MOVEMENT
            FROM ".HistoricalFundFiscalLinkRepository::fiscalSource($db)." WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT,ID_FACTURA_LINIA");
        $q->execute([$uuid]);$lots=$q->fetchAll(\PDO::FETCH_ASSOC);
        $expected=\Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand::plan($p['IMPORT'],$current,$lots,true);
        if($expected!==$plan||$expected['append']===[])throw SifException::conflict('Original historical allocation plan changed');
        $toAllocation=static fn(array $a):array=>['uuid_factura'=>$a['uuid_factura'],'amount'=>intdiv($a['amount_cents'],100).'.'.str_pad((string)($a['amount_cents']%100),2,'0',STR_PAD_LEFT),
            'allocation_type'=>$a['allocation_type']];
        $new=['movement_type'=>'CHARGE','idpag'=>(int)$p['IDPAG'],'allocations'=>array_map($toAllocation,$plan['append'])];
        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforePayment($db,$new);
        (new \Prisma\Sif\Service\PaymentSingleRecipientGuard())->assertLocked($db,array_replace($new,['allocations'=>array_map($toAllocation,$plan['after'])]));
        \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertPayment($db,$new);
        // This is a restoration of an existing pre-rectification fiscal
        // pointer, not authorization for a new payment on a closed invoice.
        $ordinary=$new;$ordinary['allocations']=[];
        foreach($new['allocations'] as $a){
            $q=$db->prepare('SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE');
            $q->execute([$a['uuid_factura']]);
            if($q->fetchColumn()!==false){
                if($historicalCommand!==null)throw SifException::conflict('Restore rectified original before new fiscal issuance');
                \Prisma\Sif\Service\ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$a['uuid_factura'],$uuid,$this->toCents($a['amount']),true);
            }else $ordinary['allocations'][]=$a;
        }
        $this->assertAllocationsWithinOutstanding($db,$ordinary);
        foreach($new['allocations'] as $a){
            $this->createAllocation($db,$uuid,$a);
            $this->refreshInvoicePaymentStatus($db,$a['uuid_factura']);
        }
        if(\Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand::allocations($this->findAllocations($db,$uuid))!==$plan['after'])
            throw SifException::conflict('Historical allocation did not persist exactly');
    }

    /** Native historical compensation recovery: the credit was already
     * consumed and its immutable application lots already identify fiscal
     * lines. Append only the missing assignment, under the workspace's
     * complete historical graph and member locks. */
    public function appendHistoricalCompensationAllocations(\PDO $db,array $config,string $uuid,string $hash,array $plan):void
    {
        if(!\Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand::enabled($config)
            ||getenv('SIF_ENV')!=='development'||!$db->inTransaction())
            throw SifException::unavailable('Historical compensation terminal disabled');
        $q=$db->prepare('SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE');
        $q->execute([$uuid]);$p=$q->fetch(\PDO::FETCH_ASSOC);
        if(!is_array($p)||$p['PAYLOAD_HASH']!==$hash||$p['TIPUS_MOVIMENT']!=='COMPENSATION'||$p['ESTAT']!=='CONFIRMED')
            throw SifException::conflict('Original historical compensation changed');
        $expected=\Prisma\Sif\Service\HistoricalCompensationFiscalAttribution::recoveryForPayment($db,$uuid);
        if($expected!==$plan||$expected===null||$plan['append']===[])
            throw SifException::conflict('Original compensation allocation plan changed');
        $new=['movement_type'=>'COMPENSATION','idpag'=>$p['IDPAG']===null?null:(int)$p['IDPAG'],
            'allocations'=>array_map(static fn($v)=>['uuid_factura'=>$v['uuid_factura'],
                'amount'=>\Prisma\Sif\Service\ManualLinkedSettlementPolicy::money($v['amount_cents']),
                'allocation_type'=>'CREDIT_COMPENSATION'],$plan['append'])];
        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforePayment($db,$new);
        \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertPayment($db,$new);
        $ordinary=$new;$ordinary['allocations']=[];
        foreach($new['allocations'] as $a){
            $q=$db->prepare('SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE');
            $q->execute([$a['uuid_factura']]);
            if($q->fetchColumn()!==false)
                \Prisma\Sif\Service\ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$a['uuid_factura'],$uuid,$this->toCents($a['amount']),true,'COMPENSATION');
            else $ordinary['allocations'][]=$a;
        }
        $this->assertAllocationsWithinOutstanding($db,$ordinary);
        foreach($new['allocations'] as $a){
            $this->createAllocation($db,$uuid,$a);
            $this->refreshInvoicePaymentStatus($db,$a['uuid_factura']);
        }
        if(\Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand::allocations($this->findAllocations($db,$uuid))!==$plan['after'])
            throw SifException::conflict('Historical compensation allocation did not persist exactly');
    }

    /** Native signed ordinary invoice-link recovery. The typed owner
     * proves the original receipt, immutable members and reservation. Only
     * missing rows are appended; the CHARGE and its original hash survive. */
    public function appendOrdinaryInvoiceReceiptAssignment(\PDO $db,\Prisma\Sif\Service\RedsysOrdinaryInvoiceReceiptAssignment $owner):void
    {
        $command=$owner->command($db);$payload=$command['payload'];$state=$command['state'];$uuid=$command['uuid_payment'];
        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforePayment($db,$payload);
        (new \Prisma\Sif\Service\PaymentSingleRecipientGuard())->assertLocked($db,$payload);
        \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertPayment($db,$payload);
        $invoice=$command['scope']['uuid_factura'];
        if($state['append_allocation']){
            $delta=$payload;
            $delta['allocations'][0]['amount']=\Prisma\Sif\Service\InvoicePaymentLinkService::money($state['allocation_delta_cents']);
            $this->assertAllocationsWithinOutstanding($db,$delta,$owner);
            $this->createAllocation($db,$uuid,$delta['allocations'][0]);
        }
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());$orders=[];
        foreach($payload['enrollment_allocations'] as $i=>$part)$orders[$part['id_insc']]=$i+1;
        $next=max($state['max_order'],count($orders));
        foreach($state['missing_roots'] as $r){
            $created=$repo->insertOrReuseExternalAllocation($db,[
                'idempotency_key'=>$owner->rootKey($db,$r),
                'order'=>$state['existing_roots']===[]?$orders[$r['id_insc']]:++$next,'uuid_payment'=>$uuid,'uuid_factura'=>$invoice,
                'invoice_line_id'=>$r['line_id'],'id_insc'=>$r['id_insc'],'amount'=>$r['amount'],'currency'=>'EUR',
                'correlation_id'=>$uuid,'notes'=>'UC-002 deterministic enrollment attribution'],$owner);
            if($created['idempotency_reused'])throw SifException::conflict('Original mixed TPV fund changed');
        }
        $this->claimVerifiedExternalReceipts($db,$payload,$uuid);
        $owner->journal($db);
        (new \Prisma\Sif\Service\PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
        $members=\Prisma\Sif\Service\GroupedUc004Coverage::readAll($db,$invoice,true,false,true);
        \Prisma\Sif\Service\GroupedUc004Coverage::paidByMember($db,$invoice,$members,true);
        $this->refreshInvoicePaymentStatus($db,$invoice);
        \Prisma\Sif\Service\GroupedUc004Coverage::refreshEconomicProjection($db,$invoice);
    }

    /** Append the fiscal allocation of a signed original custody charge.
     * The immutable CHARGE and its receipt claim remain unchanged. */
    public function appendCustodyGiftAllocation(\PDO $db,\Prisma\Sif\Service\RedsysCustodyGiftAssignment $owner):void
    {
        $command=$owner->command($db);
        $allocation=$command['allocation'];
        $payload=['movement_type'=>'CHARGE','idpag'=>null,'allocations'=>[$allocation]];
        \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertPayment($db,$payload);
        $this->assertAllocationsWithinOutstanding($db,$payload);
        $this->createAllocation($db,$command['uuid_payment'],$allocation);
        $this->refreshInvoicePaymentStatus($db,$allocation['uuid_factura']);
    }

    /** Private bank + commercial evidence owner; preserve original receipt hash. */
    public function appendIndependentHistoricalTpvAllocation(\PDO $db,\Prisma\Sif\Service\ManualIndependentHistoricalTpvService $owner):void
    {
        $a=$owner->assignment($db);
        $payload=['movement_type'=>'CHARGE','idpag'=>null,'ds_order'=>$a['ds_order'],'allocations'=>[$a['allocation']]];
        (new \Prisma\Sif\Service\PaymentSingleRecipientGuard())->assertLocked($db,$payload);
        \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertPayment($db,$payload);
        $this->assertAllocationsWithinOutstanding($db,$payload);
        $this->createAllocation($db,$a['uuid_payment'],$a['allocation']);
        $this->refreshInvoicePaymentStatus($db,$a['allocation']['uuid_factura']);
    }

    /** Preserve the original bank CHARGE and append only the signed
     * enrollment allocation and native immutable fund root. */
    public function appendCustodyEnrollmentAllocation(\PDO $db,\Prisma\Sif\Service\RedsysCustodyEnrollmentAssignment $owner):string
    {
        $a=$owner->command($db);
        $allocation=['uuid_factura'=>$a['invoice_uuid'],'amount'=>$a['amount'],'allocation_type'=>'INVOICE_PAYMENT'];
        $payload=['movement_type'=>'CHARGE','idpag'=>$a['idpag'],'allocations'=>[$allocation]];
        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforePayment($db,$payload);
        \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertPayment($db,$payload);
        $this->assertAllocationsWithinOutstanding($db,$payload);
        $this->createAllocation($db,$a['payment_uuid'],$allocation);
        $root=(new EnrollmentFundMovementRepository(new UuidGenerator()))->insertOrReuseExternalAllocation($db,[
            'idempotency_key'=>'FAC044|CUSTODY_ENROLLMENT|'.$a['payment_uuid'],'order'=>1,'uuid_payment'=>$a['payment_uuid'],
            'uuid_factura'=>$a['invoice_uuid'],'invoice_line_id'=>$a['line_id'],'id_insc'=>$a['id'],'amount'=>$a['amount'],
            'currency'=>'EUR','correlation_id'=>$a['intent_uuid'],'notes'=>'FAC044 accredited custody enrollment assignment',
        ]);
        if($root['idempotency_reused'])throw SifException::conflict('Unexpected existing custody root');
        $receipt=$this->findByIdempotencyKey($db,'FAC044|CUSTODY_BALANCE|CHARGE|'.$owner->order(),true);
        if(!is_array($receipt)||$receipt['UUID_PAYMENT']!==$a['payment_uuid'])
            throw SifException::conflict('Original custody receipt changed');
        if($receipt['IMPORT']===$a['amount'])
            (new \Prisma\Sif\Service\PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$a['payment_uuid']);
        // Residual: the typed owner's signed return journal and exact root
        // are verified inside the same case transaction, not as a gross charge.
        $this->refreshInvoicePaymentStatus($db,$a['invoice_uuid']);
        return $root['uuid_movement'];
    }

    private function createAllocation(\PDO $db, string $uuidPayment, array $allocation): void
    {
        $db->prepare(
            'INSERT INTO payment_allocation (
                UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
            ) VALUES (?, ?, ?, ?)'
        )->execute([
            $uuidPayment,
            $allocation['uuid_factura'],
            $allocation['amount'],
            $allocation['allocation_type'],
        ]);
    }

    private function refreshInvoicePaymentStatus(\PDO $db, string $uuidFactura): void
    {
        if(\Prisma\Sif\Service\Uc004MultilinePaymentOwner::owns($db,$uuidFactura))return;
        $totalStmt = $db->prepare('SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE');
        $totalStmt->execute([$uuidFactura]);
        $total = $totalStmt->fetchColumn();

        if ($total === false) {
            throw new \RuntimeException('Invoice not found for payment allocation.');
        }

        $charges = $this->sumAllocationsByMovementTypes($db, $uuidFactura, ['CHARGE', 'COMPENSATION']);
        $refunds = $this->sumAllocationsByMovementTypes($db, $uuidFactura, ['REFUND']);
        $status = $this->statusCalculator->calculate((string) $total, $charges, $refunds);

        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT = ? WHERE UUID_FACTURA = ?')
            ->execute([$status, $uuidFactura]);

        // DATA_PAGAMENT is the first full cash settlement timestamp, NOT the
        // date of a partial installment, refund, accounting compensation, or
        // worker execution. Each movement keeps its own DATA_MOVIMENT.
        // Preserve an already established payment date on later refunds/replays.
        if (in_array($status, ['PAID', 'OVERPAID'], true)) {
            $db->prepare(
                "UPDATE factura AS f
                 INNER JOIN (
                     SELECT pa.UUID_FACTURA,
                            COALESCE(SUM(CASE
                                WHEN pt.TIPUS_MOVIMENT = 'CHARGE' THEN pa.IMPORT_ASSIGNAT
                                WHEN pt.TIPUS_MOVIMENT = 'REFUND' THEN -pa.IMPORT_ASSIGNAT
                                ELSE 0
                            END), 0) AS NET_CASH,
                            MAX(CASE WHEN pt.TIPUS_MOVIMENT = 'CHARGE'
                                THEN pt.DATA_MOVIMENT END) AS LAST_CHARGE_AT
                     FROM payment_allocation AS pa
                     INNER JOIN payment_transaction AS pt
                         ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                     WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED'
                     GROUP BY pa.UUID_FACTURA
                 ) AS cash ON cash.UUID_FACTURA = f.UUID_FACTURA
                 SET f.DATA_PAGAMENT = cash.LAST_CHARGE_AT
                 WHERE f.UUID_FACTURA = ? AND f.DATA_PAGAMENT IS NULL
                   AND f.TOTAL > 0 AND cash.LAST_CHARGE_AT IS NOT NULL
                   AND cash.NET_CASH >= f.TOTAL"
            )->execute([$uuidFactura, $uuidFactura]);
        }
    }

    private function sumAllocationsByMovementTypes(\PDO $db, string $uuidFactura, array $movementTypes): string
    {
        $marks = implode(', ', array_fill(0, count($movementTypes), '?'));
        $stmt = $db->prepare(
            "SELECT COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0)
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ? AND pt.TIPUS_MOVIMENT IN ({$marks})
               AND pt.ESTAT = 'CONFIRMED'"
        );
        $stmt->execute(array_merge([$uuidFactura], $movementTypes));

        return ExactSqlDecimal::normalize($stmt->fetchColumn());
    }

    private function claimExternalReceipts(
        \PDO $db,
        array $payload,
        string $uuidPayment
    ): void {
        foreach ($this->externalReceipts($payload) as $receipt) {
            $claimKeys = $receipt['aliases'] ?? [$receipt['key']];
            $marks = implode(', ', array_fill(0, count($claimKeys), '?'));
            $existingStmt = $db->prepare(
                "SELECT UUID_PAYMENT
                 FROM payment_external_receipt_claim
                 WHERE RECEIPT_KEY IN ({$marks})
                 FOR UPDATE"
            );
            $existingStmt->execute($claimKeys);
            $claimedRows = $existingStmt->fetchAll(\PDO::FETCH_COLUMN);

            if ($claimedRows !== []) {
                foreach ($claimedRows as $claimedPayment) {
                    if ((string) $claimedPayment !== $uuidPayment) {
                        throw SifException::conflict(
                            'External receipt is already claimed by another payment'
                        );
                    }
                }

                // Preserve historical receipt claims instead of duplicating aliases.
                continue;
            }

            $db->prepare(
                'INSERT INTO payment_external_receipt_claim (
                    RECEIPT_KEY, RECEIPT_TYPE, RECEIPT_VALUE, UUID_PAYMENT
                ) VALUES (?, ?, ?, ?)'
            )->execute([
                $receipt['key'],
                $receipt['type'],
                $receipt['value'],
                $uuidPayment,
            ]);
        }
    }

    private function externalReceipts(array $payload): array
    {
        $receipts = [];

        $dsOrder = trim((string) ($payload['ds_order'] ?? ''));
        if ($dsOrder !== '') {
            $receipts[] = [
                'key' => 'DS_ORDER|' . $dsOrder,
                'aliases' => ['DS_ORDER|' . $dsOrder],
                'type' => 'DS_ORDER',
                'value' => $dsOrder,
            ];
        }

        $providerRef = trim((string) ($payload['provider_ref'] ?? ''));
        // UC-029a stores UUID_CREDIT here as provenance. A credit may fund
        // several distinct orders; it is not a unique external receipt.
        $creditCompensation = ($payload['movement_type'] ?? null) === 'COMPENSATION'
            && ($payload['method'] ?? null) === 'COMPENSACIO';
        if ($providerRef !== '' && !$creditCompensation) {
            $receipts[] = [
                'key' => 'PROVIDER_REF|' . $providerRef,
                'aliases' => ['PROVIDER_REF|' . $providerRef],
                'type' => 'PROVIDER_REF',
                'value' => $providerRef,
            ];
        }

        $reference = trim((string) ($payload['reference'] ?? ''));
        if ($reference !== '') {
            $receipts[] = [
                'key' => 'BANK_REFERENCE|' . $reference,
                'aliases' => [
                    'BANK_REFERENCE|' . $reference,
                    'BANK_REF|' . $reference,
                ],
                'type' => 'BANK_REFERENCE',
                'value' => $reference,
            ];
        }

        return $receipts;
    }

    private function assertReceiptCompatibleWithPayment(
        array $receipt,
        array $payment
    ): void {
        $column = match ($receipt['type']) {
            'DS_ORDER' => 'DS_ORDER',
            'PROVIDER_REF' => 'PROVIDER_REF',
            default => 'REFERENCIA_BANCARIA',
        };
        $stored = trim((string) ($payment[$column] ?? ''));
        if ($stored !== '' && $stored !== (string) $receipt['value']) {
            throw SifException::conflict(
                'External receipt identifier conflicts with existing payment metadata'
            );
        }
    }

    private function assertAllocationsWithinOutstanding(\PDO $db, array $payload,
        ?\Prisma\Sif\Service\RedsysOrdinaryInvoiceReceiptAssignment $original=null): void
    {
        $movementType = strtoupper(trim((string) ($payload['movement_type'] ?? '')));
        if (!in_array($movementType, ['CHARGE', 'COMPENSATION'], true)) {
            return;
        }

        $allocations = $payload['allocations'] ?? [];
        if (!is_array($allocations) || $allocations === []) {
            return;
        }

        // UC-023: only a NEW confirmed installment needs the active-family
        // preflight. Existing immutable receipts take PaymentService's replay
        // path before createPayment, even when the invoice is later corrected.
        $isInstallment = false;
        foreach ($allocations as $allocation) {
            if (is_array($allocation)
                && strtoupper(trim((string) ($allocation['allocation_type'] ?? ''))) === 'INSTALLMENT_PAYMENT'
            ) {
                $isInstallment = true;
                break;
            }
        }

        $requestedByInvoice = [];
        foreach ($allocations as $allocation) {
            if (!is_array($allocation)) {
                continue;
            }

            $uuidFactura = trim((string) ($allocation['uuid_factura'] ?? ''));
            if ($uuidFactura === '') {
                throw SifException::validation('Payment allocation requires invoice UUID');
            }

            $requestedCents = $this->toCents((string) ($allocation['amount'] ?? '0'));
            if ($requestedCents <= 0) {
                throw SifException::validation('Payment allocation amount must be positive');
            }

            $requestedByInvoice[$uuidFactura] = ($requestedByInvoice[$uuidFactura] ?? 0)
                + $requestedCents;
        }

        ksort($requestedByInvoice, SORT_STRING);

        \Prisma\Sif\Service\Uc004MultilinePaymentOwner::assertRoute($db,$payload);
        foreach ($requestedByInvoice as $uuidFactura => $requestedCents) {
            if (\Prisma\Sif\Service\Uc004MultilinePaymentOwner::owns($db,$uuidFactura)) continue;
            $invoiceStmt = $db->prepare(
                'SELECT TOTAL, ESTAT_FACTURA, TIPUS_SERIE, TIPUS_FACTURA
                 FROM factura
                 WHERE UUID_FACTURA = ?
                 FOR UPDATE'
            );
            $invoiceStmt->execute([$uuidFactura]);
            $invoice = $invoiceStmt->fetch(\PDO::FETCH_ASSOC);
            if ($invoice === false) {
                throw SifException::validation('Invoice not found for payment allocation');
            }

            $invoiceStatus = strtoupper(trim((string) ($invoice['ESTAT_FACTURA'] ?? '')));
            $series = strtoupper(trim((string) ($invoice['TIPUS_SERIE'] ?? '')));
            $invoiceType = strtoupper(trim((string) ($invoice['TIPUS_FACTURA'] ?? '')));
            if (\Prisma\Sif\Service\GroupedUc004Coverage::isShared($db,$uuidFactura,true)){
                $members=\Prisma\Sif\Service\GroupedUc004Coverage::readAll($db,$uuidFactura,true);
                if(isset(reset($members)['ORIGINAL_TOTAL'])){
                    if(\Prisma\Sif\Service\Uc004NonNativeCompensationLedger::assertCorrectedApplication($db,$uuidFactura,$payload,$requestedCents))continue;
                    $paid=\Prisma\Sif\Service\GroupedUc004Coverage::paidByMember($db,$uuidFactura,$members,true,$original);
                    if($original!==null){
                        // Corrected ordinary members retain their own net capacity.
                        // Validate the WHOLE signed receipt against the pre-receipt
                        // balance, although only its missing fiscal delta is written.
                        $full=$original->command($db)['payload'];
                        $full['enrollment_allocations']=array_map(static fn($r)=>['inscription_id'=>$r['id_insc']]+$r,$full['enrollment_allocations']);
                        \Prisma\Sif\Service\GroupedUc004Coverage::assertCorrectedCharge($full,$uuidFactura,$members,$paid,$this->toCents($full['amount']));
                    }else \Prisma\Sif\Service\GroupedUc004Coverage::assertCorrectedCharge($payload,$uuidFactura,$members,$paid,$requestedCents);
                    continue;
                }
            }
            if ($invoiceStatus === 'RECTIFIED'
                || $series === 'R'
                || str_starts_with($invoiceType, 'R')
            ) {
                throw SifException::conflict(
                    'Payment requires consolidated fiscal-family resolution for rectified invoice'
                );
            }

            if ($isInstallment) {
                // The invoice row was locked FOR UPDATE above. A separate
                // locking read of the fiscal relation prevents assigning fresh
                // money to an original subsequently corrected by another F1.
                $rectification = $db->prepare(
                    'SELECT 1 FROM factura_rectificacio
                     WHERE UUID_FACTURA_RECTIFICADA = ?
                     LIMIT 1 FOR UPDATE'
                );
                $rectification->execute([$uuidFactura]);
                (new InstallmentInvoiceEligibilityPolicy())->assertCanAllocate(
                    $invoice,
                    $rectification->fetchColumn() !== false
                );
            }

            $invoiceTotal = (string) $invoice['TOTAL'];

            $charges = $this->sumAllocationsByMovementTypes(
                $db,
                $uuidFactura,
                ['CHARGE', 'COMPENSATION']
            );
            $refunds = $this->sumAllocationsByMovementTypes(
                $db,
                $uuidFactura,
                ['REFUND']
            );
            $coverageCents = $this->toCents((string) $invoiceTotal);
            $directCents = $this->toCents($charges) - $this->toCents($refunds);
            $paidCents = \Prisma\Sif\Service\TransitionalCourseChangeCollectionEvidence::nativeAtomicPaid(
                $db,$uuidFactura,$payload,$directCents,$coverageCents
            );
            $pendingCents = max(0,$coverageCents-$paidCents);

            if ($requestedCents > $pendingCents) {
                throw SifException::conflict(
                    'Payment allocation exceeds pending invoice balance; route excess through UC-104'
                );
            }
        }
    }

    private function assertInstallmentAllocationsAllowed(\PDO $db, array $payload): void
    {
        $allocations = $payload['allocations'] ?? [];
        if (!is_array($allocations)) {
            return;
        }

        $hasInstallment = false;
        foreach ($allocations as $allocation) {
            if (is_array($allocation)
                && strtoupper(trim((string) ($allocation['allocation_type'] ?? ''))) === 'INSTALLMENT_PAYMENT') {
                $hasInstallment = true;
                break;
            }
        }

        if (!$hasInstallment) {
            return;
        }
        if (($payload['movement_type'] ?? null) !== 'CHARGE') {
            throw SifException::validation('Installment allocation requires a CHARGE movement');
        }

        $inscriptionId = (int) ($payload['inscription_id'] ?? 0);
        if ($inscriptionId <= 0) {
            throw SifException::validation('Installment payment requires inscription_id');
        }

        foreach ($allocations as $allocation) {
            if (!is_array($allocation)
                || strtoupper(trim((string) ($allocation['allocation_type'] ?? ''))) !== 'INSTALLMENT_PAYMENT') {
                continue;
            }

            $uuidFactura = trim((string) ($allocation['uuid_factura'] ?? ''));
            if ($uuidFactura === '') {
                throw SifException::validation('Installment allocation requires invoice UUID');
            }

            // The process-local native V7 owner has already validated exact
            // member net pending. Header-level excess of a different target
            // must not conceal a remaining member debt.
            if(\Prisma\Sif\Service\Uc004MultilinePaymentOwner::owns($db,$uuidFactura))continue;

            $invoiceStmt = $db->prepare(
                'SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
            );
            $invoiceStmt->execute([$uuidFactura]);
            $invoiceTotal = $invoiceStmt->fetchColumn();
            if ($invoiceTotal === false) {
                throw SifException::validation('Invoice not found for installment allocation');
            }

            $coverageStmt = $db->prepare(
                "SELECT 1
                 FROM fact_rels
                 WHERE UUID_FACTURA = ?
                   AND SOURCE_TYPE = 'INSCRIPCIO'
                   AND SOURCE_ID = ?
                   AND RELATION_TYPE = 'ORIGIN'
                 LIMIT 1"
            );
            $coverageStmt->execute([$uuidFactura, $inscriptionId]);
            if ($coverageStmt->fetchColumn() === false) {
                throw SifException::conflict('Inscription is not covered by the target invoice');
            }

            $charges = $this->sumAllocationsByMovementTypes(
                $db,
                $uuidFactura,
                ['CHARGE', 'COMPENSATION']
            );
            $refunds = $this->sumAllocationsByMovementTypes(
                $db,
                $uuidFactura,
                ['REFUND']
            );

            $pendingCents = max(
                0,
                $this->toCents((string) $invoiceTotal)
                - ($this->toCents($charges) - $this->toCents($refunds))
            );
            $requestedCents = $this->toCents((string) ($allocation['amount'] ?? '0'));

            if ($requestedCents <= 0) {
                throw SifException::validation('Installment allocation amount must be positive');
            }

            if ($requestedCents > $pendingCents) {
                throw SifException::conflict('Installment amount exceeds pending invoice balance');
            }
        }
    }

    private function toCents(string $amount): int
    {
        return StrictMoneyCents::parse($amount);
    }

    private function hashPayload(array $payload): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($payload);
    }
}
