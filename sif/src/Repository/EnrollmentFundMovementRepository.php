<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Service\LateDiscountFamilyReservedLotFence;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class EnrollmentFundMovementRepository
{
    public function __construct(private UuidGenerator $uuidGenerator)
    {
    }

    public function invoiceHasEnrollmentCoverage(
        \PDO $db,
        string $uuidFactura
    ): bool {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation(
                'Missing invoice UUID for enrollment coverage lookup'
            );
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,
            "SELECT (
                EXISTS (
                    SELECT 1
                    FROM factura_linia fl
                    WHERE fl.UUID_FACTURA = ?
                      AND fl.SOURCE_TYPE = 'INSCRIPCIO'
                )
                OR EXISTS (
                    SELECT 1
                    FROM fact_rels fr
                    WHERE fr.UUID_FACTURA = ?
                      AND fr.SOURCE_TYPE = 'INSCRIPCIO'
                      AND (fr.RELATION_TYPE IS NULL OR fr.RELATION_TYPE = 'ORIGIN')
                )
            )"
        );
        $stmt->execute([$uuidFactura, $uuidFactura]);

        return (int) $stmt->fetchColumn() === 1;
    }

    public function findExternalAllocationsForPayment(
        \PDO $db,
        string $uuidPayment,
        bool $forUpdate = false
    ): array {
        $uuidPayment = trim($uuidPayment);
        if ($uuidPayment === '') {
            throw SifException::validation('Missing payment UUID for enrollment fund lookup');
        }

        $sql =
            "SELECT ID, UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_DESTI, IMPORT, CURRENCY, CORRELATION_ID
             FROM enrollment_fund_movement
             WHERE UUID_PAYMENT = ?
               AND MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
             ORDER BY ID";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([$uuidPayment]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Exact attributed lots for ownership/reservation, never payment creation replay. */
    public function findLogicalExternalAllocationsForPayment(
        \PDO $db, string $uuidPayment, bool $forUpdate = false
    ): array {
        if (trim($uuidPayment) === '') throw SifException::validation('Missing payment UUID');
        if ($forUpdate) {
            $q = $db->prepare("SELECT ID_INSC_DESTI FROM enrollment_fund_movement WHERE UUID_PAYMENT=?
                AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION' ORDER BY ID FOR UPDATE");
            $q->execute([$uuidPayment]);
            $ids=array_unique(array_map('intval',$q->fetchAll(\PDO::FETCH_COLUMN)));sort($ids,SORT_NUMERIC);
            foreach($ids as $id) HistoricalFiscalLotProvenanceRepository::lockEnrollment($db,$id);
        }
        $q=HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            "SELECT ID, UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
            UUID_PAYMENT, UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_DESTI, IMPORT, CURRENCY, CORRELATION_ID
            FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
            ORDER BY ID, UUID_MOVEMENT");
        $q->execute([$uuidPayment]);
        return $q->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findFundAllocationsForInvoiceLine(
        \PDO $db,
        int $invoiceLineId,
        bool $forUpdate = false
    ): array {
        if ($invoiceLineId <= 0) {
            throw SifException::validation('Invalid invoice line for enrollment fund lookup');
        }

        $sql =
            "SELECT m.ID, m.UUID_MOVEMENT, m.MOVEMENT_TYPE, m.UUID_PAYMENT,
                    m.UUID_FACTURA, m.ID_FACTURA_LINIA,
                    m.ID_INSC_ORIGEN, m.ID_INSC_DESTI, m.IMPORT
             FROM enrollment_fund_movement m
             INNER JOIN factura_linia fl ON fl.ID = ?
             WHERE (
                    (
                        m.ID_FACTURA_LINIA = fl.ID
                        AND m.MOVEMENT_TYPE IN (
                            'EXTERNAL_ALLOCATION',
                            'COMPENSATION_ALLOCATION'
                        )
                    )
                    OR
                    (
                        m.UUID_FACTURA = fl.UUID_FACTURA
                        AND ((m.ID_INSC_ORIGEN = fl.SOURCE_ID AND fl.SOURCE_TYPE = 'INSCRIPCIO')
                            OR (fl.SOURCE_TYPE = 'CURS' AND fl.SOURCE_ID IS NULL AND EXISTS (
                                SELECT 1 FROM fact_rels fr WHERE fr.UUID_FACTURA=fl.UUID_FACTURA
                                AND fr.ID_FACTURA_LINIA=fl.ID AND fr.SOURCE_TYPE='INSCRIPCIO'
                                AND fr.RELATION_TYPE='ORIGIN' AND fr.SOURCE_ID=m.ID_INSC_ORIGEN)))
                        AND m.MOVEMENT_TYPE = 'REFUND_EXIT'
                    )
               )
               AND NOT EXISTS (
                    SELECT 1
                    FROM enrollment_fund_movement r
                    WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                      AND r.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT
               )
             ORDER BY m.ID";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        if($forUpdate){
            $raw=$db->prepare('SELECT m.UUID_MOVEMENT FROM enrollment_fund_movement m JOIN factura_linia f
                ON f.ID=? WHERE m.UUID_FACTURA=f.UUID_FACTURA OR m.ID_INSC_DESTI=f.SOURCE_ID ORDER BY m.ID FOR UPDATE');
            $raw->execute([$invoiceLineId]);$raw->fetchAll(\PDO::FETCH_COLUMN);
        }
        $stmt=HistoricalFiscalLotProvenanceRepository::prepareRead($db,$sql);
        $stmt->execute([$invoiceLineId]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function lockPayment(\PDO $db, string $uuidPayment): array
    {
        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,
            'SELECT UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, IMPORT, ESTAT, PROVIDER_REF
             FROM payment_transaction
             WHERE UUID_PAYMENT = ?
             FOR UPDATE'
        );
        $stmt->execute([$uuidPayment]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            throw SifException::validation('Payment not found for enrollment fund allocation');
        }

        return $row;
    }

    public function findInvoiceLineForInscription(
        \PDO $db,
        string $uuidFactura,
        int $idInsc
    ): array {
        if(Uc004MultilineEconomicJournal::discover($db,$uuidFactura)!==null){
            $a=\Prisma\Sif\Service\Uc004MultilinePaymentOwner::previousAccount($db,$uuidFactura)
                ??Uc004MultilineEconomicJournal::snapshot($db,$uuidFactura);
            $m=\Prisma\Sif\Service\Uc004MultilineMemberAccount::members($a,false)[$idInsc]??null;
            if($m===null)throw SifException::conflict('UC004 fiscal member unavailable');
            return $m;
        }
        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,
            "SELECT ID, ORDRE, TOTAL
             FROM factura_linia
             WHERE UUID_FACTURA = ?
               AND SOURCE_TYPE = 'INSCRIPCIO'
               AND SOURCE_ID = ?
             FOR UPDATE"
        );
        $stmt->execute([$uuidFactura, $idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if (count($rows) === 1) {
            return $rows[0];
        }
        if (count($rows) > 1) {
            throw SifException::conflict(
                'Expected exactly one direct invoice line for enrollment allocation'
            );
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,
            "SELECT fl.ID, fl.ORDRE, fl.TOTAL, fl.SOURCE_TYPE, fl.SOURCE_ID
             FROM fact_rels fr
             JOIN factura_linia fl
               ON fl.ID = fr.ID_FACTURA_LINIA
              AND fl.UUID_FACTURA = fr.UUID_FACTURA
             WHERE fr.UUID_FACTURA = ?
               AND fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.SOURCE_ID = ?
               AND fr.ID_FACTURA_LINIA IS NOT NULL
             ORDER BY fr.ID
             FOR UPDATE"
        );
        $stmt->execute([$uuidFactura, $idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if (count($rows) !== 1) {
            throw SifException::conflict(
                'Expected exactly one invoice line attribution for enrollment allocation'
            );
        }

        if (($rows[0]['SOURCE_TYPE'] ?? null) === 'CURS' && ($rows[0]['SOURCE_ID'] ?? null) === null) {
            $members = \Prisma\Sif\Service\GroupedUc004Coverage::readAll($db,$uuidFactura,true);
            if (!isset($members[$idInsc]) || (int)$members[$idInsc]['ID'] !== (int)$rows[0]['ID'])
                throw SifException::conflict('No grouped UC004 capacity for selected member');
            return $members[$idInsc];
        }
        return $rows[0];
    }

    /** UC-002 only: retain one stable gross-line anchor, cap funding at net price. */
    public function findNetInvoiceLineForInscription(\PDO $db, string $uuidFactura, int $idInsc): array
    {
        if (!$db->inTransaction()) throw new \RuntimeException('Net enrollment coverage requires an active transaction');
        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,"SELECT ID, ORDRE, TOTAL, SOURCE_TYPE, SOURCE_ID
            FROM factura_linia WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'INSCRIPCIO'
            AND SOURCE_ID = ? ORDER BY ID FOR UPDATE");
        $stmt->execute([$uuidFactura, $idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) return $this->findInvoiceLineForInscription($db, $uuidFactura, $idInsc);
        return \Prisma\Sif\Domain\EnrollmentInvoiceNetCapacity::resolve($rows, $idInsc);
    }

    /** Only the reviewed external receipt owner may create an original
     * enrollment root without a fiscal link. The historical F1 owner later
     * assigns this root, without repeating the economic movement. */
    public function insertExternalTpvRoot(\PDO $db,\Prisma\Sif\Service\ManualExternalTpvReceipt $owner,string $payment):string
    {
        $p=$owner->root($db,$payment);
        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$p['id']]);
        $uuid=$this->uuidGenerator->generate();
        $q=$db->prepare("INSERT INTO enrollment_fund_movement
            (UUID_MOVEMENT,IDEMPOTENCY_KEY,MOVEMENT_TYPE,ORDRE,UUID_PAYMENT,ID_INSC_DESTI,IMPORT,CURRENCY,CORRELATION_ID)
            VALUES (?,?,'EXTERNAL_ALLOCATION',1,?,?,?,'EUR',?)");
        if(!$q->execute([$uuid,$p['key'],$payment,$p['id'],$p['amount'],$p['authorization']])||$q->rowCount()!==1)
            throw SifException::conflict('Original external TPV enrollment root not persisted');
        return $uuid;
    }

    public function insertOrReuseExternalAllocation(
        \PDO $db,
        array $movement,
        ?\Prisma\Sif\Service\RedsysOrdinaryInvoiceReceiptAssignment $nativeReceipt = null
    ): array {
        foreach ([
            'idempotency_key',
            'order',
            'uuid_payment',
            'uuid_factura',
            'invoice_line_id',
            'id_insc',
            'amount',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $movement)
                || $movement[$field] === null
                || $movement[$field] === ''
            ) {
                throw SifException::validation('Missing enrollment fund movement field ' . $field);
            }
        }

        $normalized = [
            'uuid_movement' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $movement['idempotency_key']),
            'movement_type' => 'EXTERNAL_ALLOCATION',
            'order' => (int) $movement['order'],
            'uuid_payment' => trim((string) $movement['uuid_payment']),
            'uuid_factura' => trim((string) $movement['uuid_factura']),
            'invoice_line_id' => (int) $movement['invoice_line_id'],
            'id_insc' => (int) $movement['id_insc'],
            'amount' => $this->money($movement['amount']),
            'currency' => strtoupper(trim((string) ($movement['currency'] ?? 'EUR'))),
            'uuid_operation' => $this->optionalString($movement['uuid_operation'] ?? null),
            'correlation_id' => trim((string) $movement['correlation_id']),
            'notes' => $this->optionalString($movement['notes'] ?? null),
        ];

        if ($normalized['order'] <= 0
            || $normalized['invoice_line_id'] <= 0
            || $normalized['id_insc'] <= 0
            || (float) $normalized['amount'] <= 0
        ) {
            throw SifException::validation('Invalid enrollment fund movement values');
        }

        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$normalized['id_insc']]);

        $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($existing !== null) {
            $this->assertMatches($existing, $normalized);
            return $this->result($existing, true);
        }

        $additional=$nativeReceipt!==null&&$nativeReceipt->permitsAdditionalRoot($db,$normalized);
        $equivalent = $additional?null:$this->findEquivalentExternalAllocation(
            $db,
            $normalized,
            true
        );
        if ($equivalent !== null) {
            return $this->result($equivalent, true);
        }

        $this->assertExternalAllocationCapacity($db, $normalized);

        try {
            $db->prepare(
                'INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, NOTES
                 ) VALUES (?, ?, ?, ?, ?, NULL, ?, ?, NULL, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $normalized['uuid_movement'],
                $normalized['idempotency_key'],
                $normalized['movement_type'],
                $normalized['order'],
                $normalized['uuid_payment'],
                $normalized['uuid_factura'],
                $normalized['invoice_line_id'],
                $normalized['id_insc'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['uuid_operation'],
                $normalized['correlation_id'],
                $normalized['notes'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertMatches($existing, $normalized);
            return $this->result($existing, true);
        }

        $created = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($created === null) {
            throw new \RuntimeException('Created enrollment fund movement could not be loaded');
        }

        return $this->result($created, false);
    }

    public function insertOrReuseCompensationAllocation(
        \PDO $db,
        array $movement
    ): array {
        foreach ([
            'idempotency_key',
            'order',
            'uuid_payment',
            'id_insc',
            'amount',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $movement)
                || $movement[$field] === null
                || $movement[$field] === ''
            ) {
                throw SifException::validation(
                    'Missing compensation enrollment fund movement field ' . $field
                );
            }
        }

        $normalized = [
            'uuid_movement' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $movement['idempotency_key']),
            'movement_type' => 'COMPENSATION_ALLOCATION',
            'order' => (int) $movement['order'],
            'uuid_payment' => trim((string) $movement['uuid_payment']),
            'id_insc' => (int) $movement['id_insc'],
            'amount' => $this->money($movement['amount']),
            'currency' => strtoupper(trim((string) ($movement['currency'] ?? 'EUR'))),
            'uuid_operation' => $this->optionalString($movement['uuid_operation'] ?? null),
            'correlation_id' => trim((string) $movement['correlation_id']),
            'notes' => $this->optionalString($movement['notes'] ?? null),
        ];

        if ($normalized['idempotency_key'] === ''
            || strlen($normalized['idempotency_key']) > 160
            || $normalized['order'] <= 0
            || $normalized['id_insc'] <= 0
            || (float) $normalized['amount'] <= 0
            || $normalized['correlation_id'] === ''
            || strlen($normalized['correlation_id']) > 120
            || $normalized['currency'] === ''
        ) {
            throw SifException::validation('Invalid compensation enrollment fund movement values');
        }

        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$normalized['id_insc']]);

        $payment = $this->lockPayment($db, $normalized['uuid_payment']);
        if ((string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
        ) {
            throw SifException::conflict(
                'Compensation allocation requires a confirmed origin charge'
            );
        }

        $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($existing !== null) {
            $this->assertCompensationMatches($existing, $normalized);
            return $this->result($existing, true);
        }

        try {
            $db->prepare(
                'INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, NOTES
                 ) VALUES (?, ?, ?, ?, ?, NULL, NULL, NULL, NULL, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $normalized['uuid_movement'],
                $normalized['idempotency_key'],
                $normalized['movement_type'],
                $normalized['order'],
                $normalized['uuid_payment'],
                $normalized['id_insc'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['uuid_operation'],
                $normalized['correlation_id'],
                $normalized['notes'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertCompensationMatches($existing, $normalized);
            return $this->result($existing, true);
        }

        $created = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($created === null) {
            throw new \RuntimeException(
                'Created compensation enrollment fund movement could not be loaded'
            );
        }

        return $this->result($created, false);
    }

    public function insertOrReuseCreditCompensationAllocation(
        \PDO $db,
        array $movement
    ): array {
        foreach ([
            'idempotency_key',
            'order',
            'uuid_payment',
            'uuid_credit',
            'uuid_factura',
            'invoice_line_id',
            'id_insc',
            'amount',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $movement)
                || $movement[$field] === null
                || $movement[$field] === ''
            ) {
                throw SifException::validation(
                    'Missing compensation enrollment fund movement field ' . $field
                );
            }
        }

        $normalized = [
            'uuid_movement' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $movement['idempotency_key']),
            'movement_type' => 'COMPENSATION_ALLOCATION',
            'order' => (int) $movement['order'],
            'uuid_payment' => trim((string) $movement['uuid_payment']),
            'uuid_credit' => trim((string) $movement['uuid_credit']),
            'uuid_factura' => trim((string) $movement['uuid_factura']),
            'invoice_line_id' => (int) $movement['invoice_line_id'],
            'id_insc' => (int) $movement['id_insc'],
            'amount' => $this->money($movement['amount']),
            'currency' => strtoupper(trim((string) ($movement['currency'] ?? 'EUR'))),
            'uuid_operation' => $this->optionalString($movement['uuid_operation'] ?? null),
            'correlation_id' => trim((string) $movement['correlation_id']),
            'notes' => $this->optionalString($movement['notes'] ?? null),
        ];

        if ($normalized['idempotency_key'] === ''
            || strlen($normalized['idempotency_key']) > 160
            || $normalized['order'] <= 0
            || $normalized['invoice_line_id'] <= 0
            || $normalized['id_insc'] <= 0
            || (float) $normalized['amount'] <= 0
            || $normalized['correlation_id'] === ''
            || strlen($normalized['correlation_id']) > 120
            || $normalized['currency'] === ''
        ) {
            throw SifException::validation('Invalid compensation enrollment fund movement values');
        }

        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$normalized['id_insc']]);

        $payment = $this->lockPayment($db, $normalized['uuid_payment']);
        if ((string) $payment['TIPUS_MOVIMENT'] !== 'COMPENSATION'
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
            || !\Prisma\Sif\Domain\CreditCompensationReceiptIdentity::matches($payment, $normalized['uuid_credit'])
        ) {
            throw SifException::conflict(
                'Compensation allocation requires a confirmed compensation for the credit balance'
            );
        }

        $this->assertMoneyBackedCredit(
            $db,
            $normalized['uuid_credit']
        );

        $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($existing !== null) {
            $this->assertCreditCompensationMatches($existing, $normalized);
            return $this->result($existing, true);
        }

        $equivalent = $this->findEquivalentCreditCompensationAllocation(
            $db,
            $normalized,
            true
        );
        if ($equivalent !== null) {
            return $this->result($equivalent, true);
        }

        $allocated = $this->allocationAmountForPaymentType(
            $db,
            $normalized['uuid_payment'],
            'COMPENSATION_ALLOCATION',
            true
        );
        if ($this->cents($allocated) + $this->cents($normalized['amount'])
            > $this->cents($payment['IMPORT'])
        ) {
            throw SifException::conflict(
                'Compensation enrollment allocations exceed confirmed payment amount'
            );
        }

        try {
            $db->prepare(
                'INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, NOTES
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $normalized['uuid_movement'],
                $normalized['idempotency_key'],
                $normalized['movement_type'],
                $normalized['order'],
                $normalized['uuid_payment'],
                $normalized['uuid_credit'],
                $normalized['uuid_factura'],
                $normalized['invoice_line_id'],
                $normalized['id_insc'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['uuid_operation'],
                $normalized['correlation_id'],
                $normalized['notes'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertCreditCompensationMatches($existing, $normalized);
            return $this->result($existing, true);
        }

        $created = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($created === null) {
            throw new \RuntimeException(
                'Created compensation enrollment fund movement could not be loaded'
            );
        }

        return $this->result($created, false);
    }

    /**
     * Reconcile a confirmed payment with canonical, per-line enrollment lots.
     * Caller MUST hold payment_transaction FOR UPDATE inside a transaction.
     *
     * The invoice allocation is the ceiling, never an individual student's
     * share. Shared invoices with incomplete attribution fail closed.
     * A single-participant historical invoice may use its invoice-level
     * allocation only when all commercial lines identify that participant.
     */
    public function reconcileExistingPaymentAttributions(
        \PDO $db,
        string $uuidPayment,
        string $uuidFactura,
        string $paymentType,
        int $invoiceLineId,
        int $idInsc,
        string $allocatedAmount
    ): array {
        $movementType = match (strtoupper(trim($paymentType))) {
            'CHARGE' => 'EXTERNAL_ALLOCATION',
            'COMPENSATION' => 'COMPENSATION_ALLOCATION',
            'REFUND' => 'REFUND_EXIT',
            default => throw SifException::validation('Unsupported payment type for enrollment reconciliation'),
        };
        if (trim($uuidPayment) === '' || trim($uuidFactura) === ''
            || $invoiceLineId <= 0 || $idInsc <= 0
        ) {
            throw SifException::validation('Missing payment, invoice, line or enrollment identity');
        }

        // A confirmed physical UUID_PAYMENT must reconcile across ALL of its
        // invoice allocations, including a receipt split between invoices.
        $payment = $this->lockPayment($db, $uuidPayment);
        if (strtoupper((string) $payment['ESTAT']) !== 'CONFIRMED'
            || strtoupper((string) $payment['TIPUS_MOVIMENT']) !== strtoupper(trim($paymentType))
        ) {
            throw SifException::conflict('Payment changed while reconciling its invoice lots');
        }
        $raw=$db->prepare('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE');
        $raw->execute([$uuidPayment]);$raw->fetchAll(\PDO::FETCH_COLUMN);
        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT
             FROM payment_allocation
             WHERE UUID_PAYMENT = ?
             ORDER BY ID
             FOR UPDATE'
        );
        $stmt->execute([$uuidPayment]);
        $allocatedByInvoice = [];
        $allInvoiceCents = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $invoice = trim((string) ($row['UUID_FACTURA'] ?? ''));
            $cents = $this->cents($row['IMPORT_ASSIGNAT'] ?? null);
            if ($invoice === '' || $cents <= 0) {
                throw SifException::conflict('Payment has an invalid invoice allocation');
            }
            $allocatedByInvoice[$invoice] = ($allocatedByInvoice[$invoice] ?? 0) + $cents;
            $allInvoiceCents += $cents;
        }
        if (!$allocatedByInvoice || $allInvoiceCents !== $this->cents($payment['IMPORT'])) {
            throw SifException::conflict(
                'Confirmed UUID_PAYMENT does not match its cross-invoice payment allocations'
            );
        }
        // All invoices funded by one physical receipt must have independently
        // verifiable enrollment lots. Otherwise a lifecycle action against a
        // complete invoice could conceal missing lots on a second invoice.
        // Single-invoice historical backfills retain their separate, restricted
        // reconstruction policy below.
        if (count($allocatedByInvoice) > 1) {
            $this->assertSharedPaymentLotsComplete(
                $db, $uuidPayment, $movementType, $allocatedByInvoice
            );
        }

        // Read the authoritative payment allocation. It may contain several
        // rows for the same payment and invoice, so never trust one row alone.
        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            'SELECT IMPORT_ASSIGNAT
             FROM payment_allocation
             WHERE UUID_PAYMENT = ? AND UUID_FACTURA = ?
             FOR UPDATE'
        );
        $stmt->execute([$uuidPayment, $uuidFactura]);
        $expected = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $amount) {
            $expected += $this->cents($amount);
        }
        if ($expected <= 0 || $expected !== $this->cents($allocatedAmount)) {
            throw SifException::conflict(
                'Payment allocation for invoice differs from confirmed reconciliation amount'
            );
        }

        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            'SELECT *
             FROM enrollment_fund_movement
             WHERE UUID_PAYMENT = ?
               AND UUID_FACTURA = ?
               AND MOVEMENT_TYPE = ?
             ORDER BY ID
             FOR UPDATE'
        );
        $stmt->execute([$uuidPayment, $uuidFactura, $movementType]);
        $covered = 0;
        $matching = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $cents = $this->cents($row['IMPORT']);
            if ($cents <= 0 || $covered > $expected - $cents) {
                throw SifException::conflict(
                    'Payment lot attribution exceeds invoice payment allocation'
                );
            }
            $covered += $cents;
            $origin = (int) ($row['ID_INSC_ORIGEN'] ?? 0);
            $destination = (int) ($row['ID_INSC_DESTI'] ?? 0);
            $lineId = (int) ($row['ID_FACTURA_LINIA'] ?? 0);
            if ($movementType === 'REFUND_EXIT') {
                if ($origin <= 0 || $destination !== 0) {
                    throw SifException::conflict('Refund lot is missing an origin enrollment');
                }
                $belongs = $origin === $idInsc;
            } else {
                if ($destination <= 0 || $lineId <= 0 || $origin !== 0) {
                    throw SifException::conflict('Payment lot has no exact invoice-line enrollment');
                }
                if ($destination === $idInsc && $lineId !== $invoiceLineId) {
                    throw SifException::conflict('Payment lot uses a different invoice line for enrollment');
                }
                $belongs = $destination === $idInsc && $lineId === $invoiceLineId;
            }
            if ($belongs) {
                if (trim((string) ($row['UUID_MOVEMENT'] ?? '')) === '') {
                    throw SifException::conflict('Payment lot is missing movement identity');
                }
                $matching[] = [
                    'uuid_movement' => (string) $row['UUID_MOVEMENT'],
                    'id_insc' => $idInsc,
                    'amount' => $this->amount($cents),
                    'idempotency_reused' => true,
                ];
            }
        }

        if ($covered === $expected) {
            return ['covered' => true, 'movements' => $matching];
        }
        if ($covered > 0) {
            throw SifException::conflict(
                'Partially attributed payment requires reconciliation; do not infer missing lots'
            );
        }

        // Only reconstruct a completely unassigned historical payment when
        // exactly one enrollment owns all positive commercial invoice lines.
        // Discount lines are negative and may not have enrollment identifiers.
        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            'SELECT ID, SOURCE_TYPE, SOURCE_ID, TOTAL
             FROM factura_linia WHERE UUID_FACTURA = ? FOR UPDATE'
        );
        $stmt->execute([$uuidFactura]);
        $productLines = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $line) {
            $type = strtoupper(trim((string) ($line['SOURCE_TYPE'] ?? '')));
            $source = (int) ($line['SOURCE_ID'] ?? 0);
            $total = $this->signedCentsForReconciliation($line['TOTAL']);
            if ($type === 'INSCRIPCIO' && $source === $idInsc && $total > 0) {
                if ((int) $line['ID'] !== $invoiceLineId) {
                    throw SifException::conflict('Historical enrollment references another invoice line');
                }
                $productLines++;
                continue;
            }
            if ($type === '' && $source === 0 && $total <= 0) {
                continue; // explicit discount or zero-amount adjustment
            }
            throw SifException::conflict(
                'Shared or ambiguous invoice cannot infer a payment share from the invoice total'
            );
        }
        if ($productLines !== 1) {
            throw SifException::conflict('No single confirmed enrollment line for historical payment');
        }

        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            "SELECT DISTINCT SOURCE_ID
             FROM fact_rels
             WHERE UUID_FACTURA = ?
               AND UPPER(SOURCE_TYPE) IN ('INSCRIPCIO', 'ENROLLMENT')
             FOR UPDATE"
        );
        $stmt->execute([$uuidFactura]);
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $relatedEnrollment) {
            if ((int) $relatedEnrollment !== $idInsc) {
                throw SifException::conflict('Invoice relations indicate more than one enrollment');
            }
        }

        return ['covered' => false, 'movements' => []];
    }


    /**
     * Fail closed across ALL invoices of a multi-invoice confirmed payment.
     * The caller already holds the parent payment and allocations FOR UPDATE.
     * Never infer missing cents or attach another enrollment's money.
     *
     * @param array<string, int> $allocatedByInvoice
     */
    private function assertSharedPaymentLotsComplete(
        \PDO $db,
        string $uuidPayment,
        string $movementType,
        array $allocatedByInvoice
    ): void {
        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            "SELECT UUID_MOVEMENT, UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_ORIGEN,
                    ID_INSC_DESTI, MOVEMENT_TYPE, IMPORT
             FROM enrollment_fund_movement
             WHERE UUID_PAYMENT = ?
               AND MOVEMENT_TYPE IN (
                   'EXTERNAL_ALLOCATION', 'REFUND_EXIT', 'COMPENSATION_ALLOCATION'
               )
             ORDER BY ID
             FOR UPDATE"
        );
        $stmt->execute([$uuidPayment]);
        $actual = [];
        $seen = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $lot) {
            $invoice = trim((string) ($lot['UUID_FACTURA'] ?? ''));
            $cents = $this->cents($lot['IMPORT'] ?? null);
            if (!isset($allocatedByInvoice[$invoice])
                || $lot['MOVEMENT_TYPE'] !== $movementType || $cents <= 0
            ) {
                throw SifException::conflict(
                    'Payment has orphan, mixed-type or invalid cross-invoice lots'
                );
            }
            $origin = (int) ($lot['ID_INSC_ORIGEN'] ?? 0);
            $destination = (int) ($lot['ID_INSC_DESTI'] ?? 0);
            $lineId = (int) ($lot['ID_FACTURA_LINIA'] ?? 0);
            if ($movementType === 'REFUND_EXIT') {
                if ($origin <= 0 || $destination !== 0) {
                    throw SifException::conflict('Refund lot has no exact origin enrollment');
                }
            } else {
                if ($destination <= 0 || $origin !== 0 || $lineId <= 0) {
                    throw SifException::conflict(
                        'Shared payment lot lacks exact invoice-line enrollment'
                    );
                }
                $key = $invoice . '|' . $lineId . '|' . $destination;
                if (isset($seen[$key])) {
                    // Only the durable historical reconciliation can justify
                    // several distinct original lots on the same fiscal line.
                    if($movementType!=='EXTERNAL_ALLOCATION'||HistoricalFundFiscalLinkRepository::source($db)!=='enrollment_fund_movement_fiscal')
                        throw SifException::conflict('Duplicate invoice-line enrollment share for one payment');
                    (new \Prisma\Sif\Service\PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuidPayment);
                }
                $seen[$key] = true;
                $lineStmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
                    'SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID
                     FROM factura_linia WHERE ID = ? FOR UPDATE'
                );
                $lineStmt->execute([$lineId]);
                $line = $lineStmt->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($line)
                    || (string) $line['UUID_FACTURA'] !== $invoice
                ) {
                    throw SifException::conflict('Shared fund lot references an unrelated invoice line');
                }
                if (strtoupper((string) ($line['SOURCE_TYPE'] ?? '')) !== 'INSCRIPCIO'
                    || (int) ($line['SOURCE_ID'] ?? 0) !== $destination
                ) {
                    $link = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
                        "SELECT ID FROM fact_rels
                         WHERE UUID_FACTURA = ? AND ID_FACTURA_LINIA = ?
                           AND SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
                         LIMIT 1 FOR UPDATE"
                    );
                    $link->execute([$invoice, $lineId, $destination]);
                    if ($link->fetchColumn() === false) {
                        throw SifException::conflict(
                            'Shared fund lot has no verified invoice-line enrollment link'
                        );
                    }
                }
            }
            $actual[$invoice] = ($actual[$invoice] ?? 0) + $cents;
        }
        ksort($allocatedByInvoice, SORT_STRING);
        ksort($actual, SORT_STRING);
        if ($actual !== $allocatedByInvoice) {
            throw SifException::conflict(
                'Multi-invoice payment has missing or excess enrollment lots'
            );
        }
    }

    private function signedCentsForReconciliation(mixed $value): int
    {
        $text = trim(str_replace(',', '.', (string) $value));
        if (preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $text) !== 1) {
            throw SifException::validation('Invalid invoice line money for reconciliation');
        }
        $negative = str_starts_with($text, '-');
        $cents = $this->cents($negative ? substr($text, 1) : $text);
        return $negative ? -$cents : $cents;
    }

    public function availableAmountForInscription(
        \PDO $db,
        int $idInsc,
        bool $forUpdate = false
    ): string {
        if ($idInsc <= 0) {
            throw SifException::validation('Invalid enrollment fund inscription ID');
        }

        $sql =
            "SELECT m.ID, m.UUID_MOVEMENT, m.MOVEMENT_TYPE,
                    m.ID_INSC_ORIGEN, m.ID_INSC_DESTI, m.IMPORT
             FROM enrollment_fund_movement m
             WHERE (m.ID_INSC_ORIGEN = ? OR m.ID_INSC_DESTI = ?)
               AND m.MOVEMENT_TYPE <> 'REVERSAL'
               AND NOT EXISTS (
                   SELECT 1
                   FROM enrollment_fund_movement r
                   WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                     AND r.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT
               )
             ORDER BY m.ID";

        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([$idInsc, $idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $cents = 0;
        foreach ($rows as $row) {
            $type = (string) $row['MOVEMENT_TYPE'];
            $amount = $this->cents($row['IMPORT']);
            $origin = $row['ID_INSC_ORIGEN'] !== null ? (int) $row['ID_INSC_ORIGEN'] : null;
            $destination = $row['ID_INSC_DESTI'] !== null ? (int) $row['ID_INSC_DESTI'] : null;

            if (in_array($type, ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION'], true)
                && $destination === $idInsc
            ) {
                $cents += $amount;
                continue;
            }

            if ($type === 'INTERNAL_TRANSFER') {
                if ($destination === $idInsc) {
                    $cents += $amount;
                }
                if ($origin === $idInsc) {
                    $cents -= $amount;
                }
                continue;
            }

            if (in_array($type, ['REFUND_EXIT', 'CREDIT_CREATE', 'NON_RETURN_EXIT'], true)
                && $origin === $idInsc
            ) {
                $cents -= $amount;
            }
        }

        if ($cents < 0) {
            throw SifException::conflict(
                'Enrollment fund ledger has negative available amount'
            );
        }

        return $this->amount($cents);
    }

    public function insertOrReuseInternalTransfer(
        \PDO $db,
        array $movement,
        ?array $exactParts = null
    ): array {
        foreach ([
            'idempotency_key',
            'order',
            'id_insc_origin',
            'id_insc_destination',
            'amount',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $movement)
                || $movement[$field] === null
                || $movement[$field] === ''
            ) {
                throw SifException::validation(
                    'Missing internal-transfer enrollment fund movement field ' . $field
                );
            }
        }

        $normalized = [
            'uuid_movement' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $movement['idempotency_key']),
            'movement_type' => 'INTERNAL_TRANSFER',
            'order' => (int) $movement['order'],
            'id_insc_origin' => (int) $movement['id_insc_origin'],
            'id_insc_destination' => (int) $movement['id_insc_destination'],
            'amount' => $this->money($movement['amount']),
            'currency' => strtoupper(trim((string) ($movement['currency'] ?? 'EUR'))),
            'uuid_operation' => $this->optionalString($movement['uuid_operation'] ?? null),
            'correlation_id' => trim((string) $movement['correlation_id']),
            'notes' => $this->optionalString($movement['notes'] ?? null),
            'source_invoice' => $this->optionalString($movement['source_invoice'] ?? null),
            'destination_invoice' => $this->optionalString($movement['destination_invoice'] ?? null),
        ];

        if ($normalized['idempotency_key'] === ''
            || strlen($normalized['idempotency_key']) > 160
            || $normalized['order'] <= 0
            || $normalized['id_insc_origin'] <= 0
            || $normalized['id_insc_destination'] <= 0
            || $normalized['id_insc_origin'] === $normalized['id_insc_destination']
            || $this->cents($normalized['amount']) <= 0
            || $normalized['correlation_id'] === ''
            || strlen($normalized['correlation_id']) > 120
            || $normalized['currency'] === ''
        ) {
            throw SifException::validation('Invalid internal-transfer enrollment fund movement values');
        }

        if (($normalized['source_invoice'] === null) !== ($normalized['destination_invoice'] === null)) {
            throw SifException::validation('Internal transfer requires both invoice scopes');
        }

        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$normalized['id_insc_origin'],$normalized['id_insc_destination']]);

        // Internal #1986 caller must already have checked ownership, FAC044
        // reserves and the exact plan under the owning transaction. Never
        // expose this parameter as a browser/HTTP option.
        if ($exactParts !== null) {
            if (!$db->inTransaction()) throw new \LogicException('Exact transfer requires transaction');
            $sum = 0;
            foreach ($exactParts as $lot => $cents) {
                if (!is_string($lot) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$lot)!==1
                    || !is_int($cents) || $cents<=0 || $sum>PHP_INT_MAX-$cents) {
                    throw SifException::validation('Invalid exact transfer lot plan');
                }
                $sum += $cents;
            }
            if ($sum !== $this->cents($normalized['amount'])) {
                throw SifException::conflict('Exact transfer lot plan differs from amount');
            }
        }

        $existing = $this->findByIdempotencyKey(
            $db,
            $normalized['idempotency_key'],
            true
        );
        if ($existing !== null) {
            $this->assertInternalTransferMatches($existing, $normalized);
            $result = $this->transferResult($existing, true);
            $result['provenance'] =
                $this->ensureOriginConsumptionProvenance(
                    $db,
                    $normalized['id_insc_origin'],
                    (string) $existing['UUID_MOVEMENT'], $exactParts
                );

            return $result;
        }

        if (\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()) {
            (new \Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection())->assertNoPending($db,
                [$normalized['id_insc_origin'],$normalized['id_insc_destination']]);
        }

        $available = $this->availableAmountForInscription(
            $db,
            $normalized['id_insc_origin'],
            true
        );
        $this->assertAvailable($available, $normalized['amount']);

        try {
            $db->prepare(
                'INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, NOTES, SOURCE_UUID_FACTURA, DESTINATION_UUID_FACTURA
                 ) VALUES (?, ?, ?, ?, NULL, NULL, NULL, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $normalized['uuid_movement'],
                $normalized['idempotency_key'],
                $normalized['movement_type'],
                $normalized['order'],
                $normalized['id_insc_origin'],
                $normalized['id_insc_destination'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['uuid_operation'],
                $normalized['correlation_id'],
                $normalized['notes'],
                $normalized['source_invoice'],
                $normalized['destination_invoice'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey(
                $db,
                $normalized['idempotency_key'],
                true
            );
            if ($existing === null) {
                throw $exception;
            }

            $this->assertInternalTransferMatches($existing, $normalized);

            if ($exactParts !== null) {
                $result = $this->transferResult($existing, true);
                $result['provenance'] = $this->ensureOriginConsumptionProvenance(
                    $db, $normalized['id_insc_origin'], (string)$existing['UUID_MOVEMENT'], $exactParts
                );
                return $result;
            }
            return $this->transferResult($existing, true);
        }

        $created = $this->findByIdempotencyKey(
            $db,
            $normalized['idempotency_key'],
            true
        );
        if ($created === null) {
            throw new \RuntimeException(
                'Created internal enrollment fund transfer could not be loaded'
            );
        }

        $result = $this->transferResult($created, false);
        $result['provenance'] =
            $this->ensureOriginConsumptionProvenance(
                $db,
                $normalized['id_insc_origin'],
                (string) $created['UUID_MOVEMENT'], $exactParts
            );

        return $result;
    }

    public function insertOrReuseInternalTransferReversal(
        \PDO $db,
        array $movement
    ): array {
        foreach ([
            'idempotency_key',
            'order',
            'reverses_uuid_movement',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $movement)
                || $movement[$field] === null
                || $movement[$field] === ''
            ) {
                throw SifException::validation(
                    'Missing internal-transfer reversal field ' . $field
                );
            }
        }

        $normalized = [
            'uuid_movement' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $movement['idempotency_key']),
            'movement_type' => 'REVERSAL',
            'order' => (int) $movement['order'],
            'reverses_uuid_movement' => strtolower(
                trim((string) $movement['reverses_uuid_movement'])
            ),
            'currency' => strtoupper(trim((string) ($movement['currency'] ?? 'EUR'))),
            'uuid_operation' => $this->optionalString($movement['uuid_operation'] ?? null),
            'correlation_id' => trim((string) $movement['correlation_id']),
            'notes' => $this->optionalString($movement['notes'] ?? null),
        ];

        if ($normalized['idempotency_key'] === ''
            || strlen($normalized['idempotency_key']) > 160
            || $normalized['order'] <= 0
            || $normalized['reverses_uuid_movement'] === ''
            || $normalized['correlation_id'] === ''
            || strlen($normalized['correlation_id']) > 120
            || $normalized['currency'] === ''
        ) {
            throw SifException::validation(
                'Invalid internal-transfer reversal values'
            );
        }

        \Prisma\Sif\Service\ManualLinkedRuntime::assertCoherentFence();
        $lockedIds=null;
        if (\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()) {
            $selector=$this->findMovementByUuid($db,$normalized['reverses_uuid_movement']);
            if ($selector===null || $selector['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER')
                throw SifException::conflict('Original transfer scope unavailable');
            $lockedIds=[(int)$selector['ID_INSC_ORIGEN'],(int)$selector['ID_INSC_DESTI']];
            \Prisma\Sif\Service\SensitiveDiscountPaymentFence::lockAndAssertIds($db,$lockedIds);
        }

        $existing = $this->findByIdempotencyKey(
            $db,
            $normalized['idempotency_key'],
            true
        );

        $original = $this->findMovementByUuid(
            $db,
            $normalized['reverses_uuid_movement'],
            true
        );
        if ($original === null) {
            throw SifException::validation(
                'Enrollment fund transfer movement not found for reversal'
            );
        }
        if ((string) $original['MOVEMENT_TYPE'] !== 'INTERNAL_TRANSFER') {
            throw SifException::conflict(
                'Only INTERNAL_TRANSFER movements can be reversed by this service'
            );
        }

        $normalized['amount'] = $this->money($original['IMPORT']);
        $normalized['currency'] = (string) $original['CURRENCY'];
        $normalized['id_insc_origin'] = (int) $original['ID_INSC_ORIGEN'];
        $normalized['id_insc_destination'] = (int) $original['ID_INSC_DESTI'];

        if ($lockedIds!==null && $lockedIds!==[$normalized['id_insc_origin'],$normalized['id_insc_destination']])
            throw SifException::conflict('Original transfer scope changed');

        $this->ensureOriginConsumptionProvenance(
            $db,
            $normalized['id_insc_origin'],
            (string) $original['UUID_MOVEMENT']
        );
        $this->assertTransferSourceNotConsumed(
            $db,
            (string) $original['UUID_MOVEMENT']
        );

        if ($existing !== null) {
            $this->assertInternalTransferReversalMatches($existing, $normalized);

            return $this->reversalResult($existing, $original, true);
        }

        if (\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()) {
            (new \Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection())->assertNoPending($db,
                [$normalized['id_insc_origin'],$normalized['id_insc_destination']]);
        }

        $alreadyReversed = $this->findReversalOf(
            $db,
            $normalized['reverses_uuid_movement'],
            true
        );
        if ($alreadyReversed !== null) {
            throw SifException::conflict(
                'Internal enrollment fund transfer has already been reversed'
            );
        }

        $destinationAvailable = $this->availableAmountForInscription(
            $db,
            $normalized['id_insc_destination'],
            true
        );
        $this->assertAvailable(
            $destinationAvailable,
            $normalized['amount']
        );

        try {
            $db->prepare(
                'INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, REVERSES_UUID_MOVEMENT, NOTES
                 ) VALUES (?, ?, ?, ?, NULL, NULL, NULL, NULL,
                           NULL, NULL, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $normalized['uuid_movement'],
                $normalized['idempotency_key'],
                $normalized['movement_type'],
                $normalized['order'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['uuid_operation'],
                $normalized['correlation_id'],
                $normalized['reverses_uuid_movement'],
                $normalized['notes'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey(
                $db,
                $normalized['idempotency_key'],
                true
            );
            if ($existing === null) {
                throw $exception;
            }

            $this->assertInternalTransferReversalMatches($existing, $normalized);

            return $this->reversalResult($existing, $original, true);
        }

        $created = $this->findByIdempotencyKey(
            $db,
            $normalized['idempotency_key'],
            true
        );
        if ($created === null) {
            throw new \RuntimeException(
                'Created internal enrollment fund transfer reversal could not be loaded'
            );
        }

        return $this->reversalResult($created, $original, false);
    }

    public function insertOrReuseCreditCreate(
        \PDO $db,
        array $movement, ?array $exactParts=null
    ): array {
        foreach ([
            'idempotency_key',
            'order',
            'id_insc_origin',
            'uuid_credit',
            'amount',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $movement)
                || $movement[$field] === null
                || $movement[$field] === ''
            ) {
                throw SifException::validation(
                    'Missing credit-create enrollment fund movement field ' . $field
                );
            }
        }

        $normalized = [
            'uuid_movement' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $movement['idempotency_key']),
            'movement_type' => 'CREDIT_CREATE',
            'order' => (int) $movement['order'],
            'id_insc_origin' => (int) $movement['id_insc_origin'],
            'uuid_credit' => trim((string) $movement['uuid_credit']),
            'uuid_factura' => $this->optionalString($movement['uuid_factura'] ?? null),
            'amount' => $this->money($movement['amount']),
            'currency' => strtoupper(trim((string) ($movement['currency'] ?? 'EUR'))),
            'uuid_operation' => $this->optionalString($movement['uuid_operation'] ?? null),
            'correlation_id' => trim((string) $movement['correlation_id']),
            'notes' => $this->optionalString($movement['notes'] ?? null),
        ];

        $this->assertExitBaseValues($normalized);
        if($exactParts!==null){
            foreach($exactParts as $lot=>$cents)if(!\Prisma\Sif\Service\CourseReceiptOwnershipJournal::uuid($lot)||!is_int($cents)||$cents<=0)
                throw SifException::conflict('Exact credit provenance has invalid lot');
            if($exactParts===[]||array_sum($exactParts)!==$this->cents($normalized['amount']))
                throw SifException::conflict('Exact credit provenance does not conserve exit');
        }

        $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($existing !== null) {
            $this->assertCreditCreateMatches($existing, $normalized);
            $result = $this->exitResult($existing, true);
            $result['provenance'] =
                $this->ensureOriginConsumptionProvenance(
                    $db,
                    $normalized['id_insc_origin'],
                    (string) $existing['UUID_MOVEMENT'],$exactParts
                );

            return $result;
        }

        $creditStmt = HistoricalFundFiscalLinkRepository::prepareRead($db,
            'SELECT UUID_CREDIT, IMPORT_ORIGINAL, ESTAT
             FROM credit_balance
             WHERE UUID_CREDIT = ?
             FOR UPDATE'
        );
        $creditStmt->execute([$normalized['uuid_credit']]);
        $credit = $creditStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($credit)) {
            throw SifException::validation('Credit balance not found for enrollment fund exit');
        }
        if ($this->money($credit['IMPORT_ORIGINAL']) !== $normalized['amount']) {
            throw SifException::conflict(
                'Credit balance amount does not match enrollment fund exit'
            );
        }

        $available = $this->availableAmountForInscription(
            $db,
            $normalized['id_insc_origin'],
            true
        );
        $this->assertAvailable($available, $normalized['amount']);

        try {
            $db->prepare(
                'INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, NOTES
                 ) VALUES (?, ?, ?, ?, NULL, ?, ?, NULL, ?, NULL, ?, ?, ?, ?, ?)'
            )->execute([
                $normalized['uuid_movement'],
                $normalized['idempotency_key'],
                $normalized['movement_type'],
                $normalized['order'],
                $normalized['uuid_credit'],
                $normalized['uuid_factura'],
                $normalized['id_insc_origin'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['uuid_operation'],
                $normalized['correlation_id'],
                $normalized['notes'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertCreditCreateMatches($existing, $normalized);

            $result=$this->exitResult($existing,true);
            if($exactParts!==null)$result['provenance']=$this->ensureOriginConsumptionProvenance(
                $db,$normalized['id_insc_origin'],(string)$existing['UUID_MOVEMENT'],$exactParts);
            return $result;
        }

        $created = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($created === null) {
            throw new \RuntimeException('Created credit enrollment fund exit could not be loaded');
        }

        $result = $this->exitResult($created, false);
        $result['provenance'] =
            $this->ensureOriginConsumptionProvenance(
                $db,
                $normalized['id_insc_origin'],
                (string) $created['UUID_MOVEMENT'],$exactParts
            );

        return $result;
    }

    public function insertOrReuseNonReturnExit(
        \PDO $db,
        array $movement
    ): array {
        foreach ([
            'idempotency_key',
            'order',
            'id_insc_origin',
            'amount',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $movement)
                || $movement[$field] === null
                || $movement[$field] === ''
            ) {
                throw SifException::validation(
                    'Missing non-return enrollment fund exit field ' . $field
                );
            }
        }

        $normalized = [
            'uuid_movement' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $movement['idempotency_key']),
            'movement_type' => 'NON_RETURN_EXIT',
            'order' => (int) $movement['order'],
            'id_insc_origin' => (int) $movement['id_insc_origin'],
            'amount' => $this->money($movement['amount']),
            'currency' => strtoupper(trim((string) ($movement['currency'] ?? 'EUR'))),
            'uuid_operation' => $this->optionalString($movement['uuid_operation'] ?? null),
            'correlation_id' => trim((string) $movement['correlation_id']),
            'notes' => $this->optionalString($movement['notes'] ?? null),
        ];

        $this->assertExitBaseValues($normalized);
        if ($normalized['notes'] === null || $normalized['notes'] === '') {
            throw SifException::validation(
                'Non-return enrollment fund exit requires an explicit reason'
            );
        }

        $existing = $this->findByIdempotencyKey(
            $db,
            $normalized['idempotency_key'],
            true
        );
        if ($existing !== null) {
            $this->assertNonReturnExitMatches($existing, $normalized);
            $result = $this->exitResult($existing, true);
            $result['provenance'] =
                $this->ensureOriginConsumptionProvenance(
                    $db,
                    $normalized['id_insc_origin'],
                    (string) $existing['UUID_MOVEMENT']
                );
            return $result;
        }

        $available = $this->availableAmountForInscription(
            $db,
            $normalized['id_insc_origin'],
            true
        );
        $this->assertAvailable($available, $normalized['amount']);

        try {
            $db->prepare(
                'INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, NOTES
                 ) VALUES (?, ?, ?, ?, NULL, NULL, NULL, NULL, ?, NULL, ?, ?, ?, ?, ?)'
            )->execute([
                $normalized['uuid_movement'],
                $normalized['idempotency_key'],
                $normalized['movement_type'],
                $normalized['order'],
                $normalized['id_insc_origin'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['uuid_operation'],
                $normalized['correlation_id'],
                $normalized['notes'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey(
                $db,
                $normalized['idempotency_key'],
                true
            );
            if ($existing === null) {
                throw $exception;
            }
            $this->assertNonReturnExitMatches($existing, $normalized);
            return $this->exitResult($existing, true);
        }

        $created = $this->findByIdempotencyKey(
            $db,
            $normalized['idempotency_key'],
            true
        );
        if ($created === null) {
            throw new \RuntimeException(
                'Created non-return enrollment fund exit could not be loaded'
            );
        }

        $result = $this->exitResult($created, false);
        $result['provenance'] =
            $this->ensureOriginConsumptionProvenance(
                $db,
                $normalized['id_insc_origin'],
                (string) $created['UUID_MOVEMENT']
            );

        return $result;
    }

    public function insertOrReuseRefundExit(
        \PDO $db,
        array $movement
    ): array {
        foreach ([
            'idempotency_key',
            'order',
            'uuid_payment',
            'id_insc_origin',
            'amount',
            'correlation_id',
        ] as $field) {
            if (!array_key_exists($field, $movement)
                || $movement[$field] === null
                || $movement[$field] === ''
            ) {
                throw SifException::validation(
                    'Missing refund-exit enrollment fund movement field ' . $field
                );
            }
        }

        $normalized = [
            'uuid_movement' => $this->uuidGenerator->generate(),
            'idempotency_key' => trim((string) $movement['idempotency_key']),
            'movement_type' => 'REFUND_EXIT',
            'order' => (int) $movement['order'],
            'uuid_payment' => trim((string) $movement['uuid_payment']),
            'uuid_factura' => $this->optionalString($movement['uuid_factura'] ?? null),
            'id_insc_origin' => (int) $movement['id_insc_origin'],
            'amount' => $this->money($movement['amount']),
            'currency' => strtoupper(trim((string) ($movement['currency'] ?? 'EUR'))),
            'uuid_operation' => $this->optionalString($movement['uuid_operation'] ?? null),
            'correlation_id' => trim((string) $movement['correlation_id']),
            'notes' => $this->optionalString($movement['notes'] ?? null),
        ];

        $this->assertExitBaseValues($normalized);

        $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($existing !== null) {
            $this->assertRefundExitMatches($existing, $normalized);
            $result = $this->exitResult($existing, true);
            $result['provenance'] =
                $this->ensureOriginConsumptionProvenance(
                    $db,
                    $normalized['id_insc_origin'],
                    (string) $existing['UUID_MOVEMENT']
                );

            return $result;
        }

        $payment = $this->lockPayment($db, $normalized['uuid_payment']);
        if ((string) $payment['TIPUS_MOVIMENT'] !== 'REFUND'
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
        ) {
            throw SifException::conflict(
                'Refund enrollment fund exit requires a confirmed REFUND payment'
            );
        }

        $equivalent = $this->findEquivalentRefundExit(
            $db,
            $normalized,
            true
        );
        if ($equivalent !== null) {
            $result = $this->exitResult($equivalent, true);
            $result['provenance'] =
                $this->ensureOriginConsumptionProvenance(
                    $db,
                    $normalized['id_insc_origin'],
                    (string) $equivalent['UUID_MOVEMENT']
                );
            return $result;
        }

        $allocated = $this->refundExitAmountForPayment(
            $db,
            $normalized['uuid_payment'],
            true
        );
        $remainingPayment = $this->cents($payment['IMPORT']) - $this->cents($allocated);
        if ($this->cents($normalized['amount']) > $remainingPayment) {
            throw SifException::conflict(
                'Refund enrollment fund exits exceed confirmed REFUND amount'
            );
        }

        $available = $this->availableAmountForInscription(
            $db,
            $normalized['id_insc_origin'],
            true
        );
        $this->assertAvailable($available, $normalized['amount']);

        try {
            $db->prepare(
                'INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, NOTES
                 ) VALUES (?, ?, ?, ?, ?, NULL, ?, NULL, ?, NULL, ?, ?, ?, ?, ?)'
            )->execute([
                $normalized['uuid_movement'],
                $normalized['idempotency_key'],
                $normalized['movement_type'],
                $normalized['order'],
                $normalized['uuid_payment'],
                $normalized['uuid_factura'],
                $normalized['id_insc_origin'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['uuid_operation'],
                $normalized['correlation_id'],
                $normalized['notes'],
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertRefundExitMatches($existing, $normalized);

            return $this->exitResult($existing, true);
        }

        $created = $this->findByIdempotencyKey($db, $normalized['idempotency_key'], true);
        if ($created === null) {
            throw new \RuntimeException('Created refund enrollment fund exit could not be loaded');
        }

        $result = $this->exitResult($created, false);
        $result['provenance'] =
            $this->ensureOriginConsumptionProvenance(
                $db,
                $normalized['id_insc_origin'],
                (string) $created['UUID_MOVEMENT']
            );

        return $result;
    }

    private function refundExitAmountForPayment(
        \PDO $db,
        string $uuidPayment,
        bool $forUpdate
    ): string {
        $sql =
            "SELECT m.ID, m.IMPORT
             FROM enrollment_fund_movement m
             WHERE m.UUID_PAYMENT = ?
               AND m.MOVEMENT_TYPE = 'REFUND_EXIT'
               AND NOT EXISTS (
                   SELECT 1
                   FROM enrollment_fund_movement r
                   WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                     AND r.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT
               )
             ORDER BY m.ID";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([$uuidPayment]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $cents = 0;
        foreach ($rows as $row) {
            $cents += $this->cents($row['IMPORT']);
        }

        return $this->amount($cents);
    }

    private function assertExitBaseValues(array $movement): void
    {
        if ($movement['idempotency_key'] === ''
            || strlen($movement['idempotency_key']) > 160
            || $movement['order'] <= 0
            || $movement['id_insc_origin'] <= 0
            || $this->cents($movement['amount']) <= 0
            || $movement['correlation_id'] === ''
            || strlen($movement['correlation_id']) > 120
            || $movement['currency'] === ''
        ) {
            throw SifException::validation('Invalid enrollment fund exit values');
        }
    }

    private function assertAvailable(string $available, string $requested): void
    {
        if ($this->cents($available) < $this->cents($requested)) {
            throw SifException::conflict(
                'Enrollment fund exit exceeds available amount'
            );
        }
    }

    private function ensureOriginConsumptionProvenance(
        \PDO $db,
        int $originEnrollmentId,
        string $throughMovementUuid,
        ?array $exactParts = null
    ): array {
        HistoricalFiscalLotProvenanceRepository::lockEnrollment($db,$originEnrollmentId);
        $through = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            'SELECT ID
             FROM enrollment_fund_movement
             WHERE UUID_MOVEMENT = ?
             FOR UPDATE'
        );
        $through->execute([$throughMovementUuid]);
        $throughId = $through->fetchColumn();
        if ($throughId === false) {
            throw SifException::conflict(
                'Enrollment fund consumer movement disappeared before provenance allocation'
            );
        }

        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            "SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, IMPORT, CURRENCY, UUID_FACTURA, SOURCE_UUID_FACTURA
             FROM enrollment_fund_movement
             WHERE ID_INSC_ORIGEN = ?
               AND ID <= ?
               AND MOVEMENT_TYPE IN (
                    'INTERNAL_TRANSFER',
                    'REFUND_EXIT',
                    'CREDIT_CREATE',
                    'NON_RETURN_EXIT'
               )
               AND NOT EXISTS (
                   SELECT 1
                   FROM enrollment_fund_movement r
                   WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                     AND r.REVERSES_UUID_MOVEMENT =
                         enrollment_fund_movement.UUID_MOVEMENT
               )
             ORDER BY ID
             FOR UPDATE"
        );
        $stmt->execute([$originEnrollmentId, (int) $throughId]);
        $consumers = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $result = [];
        foreach ($consumers as $consumer) {
            $isTarget = hash_equals(strtolower((string)$consumer['UUID_MOVEMENT']), strtolower($throughMovementUuid));
            // An exact transitional operation must never backfill older consumers.
            // Their complete provenance was checked by the locked snapshot.
            if ($exactParts !== null && !$isTarget) continue;
            $current = $this->ensureSingleConsumerProvenance(
                $db,
                $originEnrollmentId,
                $consumer,
                $isTarget ? $exactParts : null
            );
            if (hash_equals(
                strtolower((string) $consumer['UUID_MOVEMENT']),
                strtolower($throughMovementUuid)
            )) {
                $result = $current;
            }
        }

        return $result;
    }

    private function ensureSingleConsumerProvenance(
        \PDO $db,
        int $originEnrollmentId,
        array $consumer,
        ?array $exactParts = null
    ): array {
        $uuidConsumer = strtolower(trim((string) (
            $consumer['UUID_MOVEMENT'] ?? ''
        )));
        $consumerId = (int) ($consumer['ID'] ?? 0);
        $consumerAmount = $this->cents(
            (string) ($consumer['IMPORT'] ?? '0.00')
        );
        $currency = strtoupper(trim((string) (
            $consumer['CURRENCY'] ?? 'EUR'
        )));
        // For a direct REFUND, never pay the student from the entity's
        // funding just because both lots belong to the same enrollment.
        // Refunds of transferred credits/A→B→C need an explicit owner-proof
        // contract; the generic FIFO allocator cannot authorize those.
        $isRefund = strtoupper((string) ($consumer['MOVEMENT_TYPE'] ?? ''))
            === 'REFUND_EXIT';
        $scopedCredit = ($consumer['MOVEMENT_TYPE'] ?? '') === 'CREDIT_CREATE'
            && !empty($consumer['UUID_FACTURA']);
        $creditInvoice = $scopedCredit
            ? strtolower(trim((string) $consumer['UUID_FACTURA'])) : '';
        $scopedTransfer = ($consumer['MOVEMENT_TYPE'] ?? '') === 'INTERNAL_TRANSFER'
            && !empty($consumer['SOURCE_UUID_FACTURA']);
        $transferInvoice = $scopedTransfer ? strtolower((string) $consumer['SOURCE_UUID_FACTURA']) : '';
        $refundInvoice = $isRefund
            ? strtolower(trim((string) ($consumer['UUID_FACTURA'] ?? '')))
            : '';
        if ($isRefund && $refundInvoice === '') {
            throw SifException::conflict(
                'Refund provenance requires an explicitly referenced source invoice'
            );
        }
        if ($uuidConsumer === ''
            || $consumerId <= 0
            || $consumerAmount <= 0
        ) {
            throw SifException::conflict(
                'Invalid enrollment fund consumer for provenance allocation'
            );
        }

        $existing = $this->provenanceRows(
            $db,
            $uuidConsumer,
            true
        );
        if ($existing !== []) {
            // UC028 may prove a completed indirect refund; never allocate a new
            // indirect refund here and never trust a caller flag or key prefix.
            $needsApprovedRefundLineage = $isRefund && array_filter(
                $existing,
                static fn (array $row): bool =>
                    strtoupper((string) ($row['SOURCE_MOVEMENT_TYPE'] ?? '')) !== 'EXTERNAL_ALLOCATION'
                    || strtolower(trim((string) ($row['SOURCE_UUID_FACTURA'] ?? ''))) !== $refundInvoice
            ) !== [];
            if ($needsApprovedRefundLineage
                && class_exists(\Prisma\Sif\Service\RefundRegistrationMonetaryLineage::class)
                && \Prisma\Sif\Service\RefundRegistrationMonetaryLineage::assertCompletedRefund($db, $uuidConsumer)
            ) {
                return $existing;
            }
            $existingCents = 0;
            foreach ($existing as $row) {
                $existingCents += $this->cents(
                    (string) $row['IMPORT']
                );

                $sourceType = strtoupper((string) (
                    $row['SOURCE_MOVEMENT_TYPE'] ?? ''
                ));
                if ($isRefund && (
                    $sourceType !== 'EXTERNAL_ALLOCATION'
                    || strtolower(trim((string) ($row['SOURCE_UUID_FACTURA'] ?? '')))
                        !== $refundInvoice
                )) {
                    throw SifException::conflict(
                        'Refund provenance references funds of a different invoice or unverified transfer'
                    );
                }
                if ($scopedCredit) {
                    $invoiceScope = $sourceType === 'INTERNAL_TRANSFER'
                        ? ($row['SOURCE_DESTINATION_UUID_FACTURA'] ?? '') : ($row['SOURCE_UUID_FACTURA'] ?? '');
                    if (strtolower(trim((string) $invoiceScope)) !== $creditInvoice) {
                        throw SifException::conflict('Credit provenance belongs to another payer invoice');
                    }
                }
                if ($scopedTransfer) {
                    $invoiceScope = $sourceType === 'INTERNAL_TRANSFER'
                        ? ($row['SOURCE_DESTINATION_UUID_FACTURA'] ?? '') : ($row['SOURCE_UUID_FACTURA'] ?? '');
                    if (strtolower((string) $invoiceScope) !== $transferInvoice) {
                        throw SifException::conflict('Internal transfer provenance belongs to another payer invoice');
                    }
                }
                if (!in_array(
                    $sourceType,
                    [
                        'EXTERNAL_ALLOCATION',
                        'COMPENSATION_ALLOCATION',
                        'INTERNAL_TRANSFER',
                    ],
                    true
                )
                    || (int) ($row['SOURCE_LEDGER_ID'] ?? 0) >= $consumerId
                    || (int) ($row['SOURCE_ID_INSC_DESTI'] ?? 0)
                        !== $originEnrollmentId
                    || strtoupper((string) (
                        $row['SOURCE_CURRENCY'] ?? ''
                    )) !== $currency
                    || (int) ($row['SOURCE_REVERSED'] ?? 0) !== 0
                ) {
                    throw SifException::conflict(
                        'Enrollment fund provenance references an invalid source movement'
                    );
                }
            }
            if ($existingCents !== $consumerAmount) {
                throw SifException::conflict(
                    'Enrollment fund provenance is partial or inconsistent'
                );
            }

            if ($exactParts !== null) {
                $actual = [];
                foreach ($existing as $part) {
                    $lot = (string)$part['UUID_SOURCE_MOVEMENT'];
                    if (isset($actual[$lot])) throw SifException::conflict('Duplicate exact transfer lot');
                    $actual[$lot] = $this->cents($part['IMPORT']);
                }
                ksort($actual,SORT_STRING);
                ksort($exactParts,SORT_STRING);
                if ($actual !== $exactParts) throw SifException::conflict('Exact transfer replay plan differs');
            }
            return $existing;
        }

        $sources = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            "SELECT *
             FROM enrollment_fund_movement
             WHERE ID < ?
               AND CURRENCY = ?
               AND (
                    (
                        MOVEMENT_TYPE IN (
                            'EXTERNAL_ALLOCATION',
                            'COMPENSATION_ALLOCATION'
                        )
                        AND ID_INSC_DESTI = ?
                    )
                    OR
                    (
                        MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
                        AND ID_INSC_DESTI = ?
                    )
               )
               AND NOT EXISTS (
                   SELECT 1
                   FROM enrollment_fund_movement r
                   WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                     AND r.REVERSES_UUID_MOVEMENT =
                         enrollment_fund_movement.UUID_MOVEMENT
               )
             ORDER BY ID, ID_FACTURA_LINIA, UUID_MOVEMENT
             FOR UPDATE"
        );
        $sources->execute([
            $consumerId,
            $currency,
            $originEnrollmentId,
            $originEnrollmentId,
        ]);
        $rows = $sources->fetchAll(\PDO::FETCH_ASSOC);

        $remaining = $consumerAmount;
        $order = 0;
        foreach ($rows as $source) {
            if ($remaining <= 0) {
                break;
            }
            $lot = (string)$source['UUID_MOVEMENT'];
            if ($exactParts !== null && (!isset($exactParts[$lot])
                || (!in_array($source['MOVEMENT_TYPE'], ['EXTERNAL_ALLOCATION','INTERNAL_TRANSFER'], true)
                    && !($scopedCredit&&$source['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION')))) {
                continue;
            }
            // A reserved original customer receipt is never eligible for
            // generic FIFO; UC090 consumes the exact reviewed sources.
            if (($source['MOVEMENT_TYPE'] ?? null) === 'EXTERNAL_ALLOCATION'
                && LateDiscountFamilyReservedLotFence::isReserved(
                    $db, (string)($source['ORIGINAL_UUID_MOVEMENT'] ?? $source['UUID_MOVEMENT'] ?? '')
                )) {
                continue;
            }
            if ($isRefund && (
                strtoupper((string) $source['MOVEMENT_TYPE']) !== 'EXTERNAL_ALLOCATION'
                || strtolower(trim((string) ($source['UUID_FACTURA'] ?? '')))
                    !== $refundInvoice
            )) {
                continue;
            }

            if ($scopedCredit) {
                $invoiceScope = $source['MOVEMENT_TYPE'] === 'INTERNAL_TRANSFER'
                    ? ($source['DESTINATION_UUID_FACTURA'] ?? '') : ($source['UUID_FACTURA'] ?? '');
                if (strtolower(trim((string) $invoiceScope)) !== $creditInvoice) continue;
            }

            if ($scopedTransfer) {
                $invoiceScope = $source['MOVEMENT_TYPE'] === 'INTERNAL_TRANSFER'
                    ? ($source['DESTINATION_UUID_FACTURA'] ?? '') : ($source['UUID_FACTURA'] ?? '');
                if (strtolower((string) $invoiceScope) !== $transferInvoice) continue;
            }

            $sourceAmount = $this->cents(
                (string) $source['IMPORT']
            );
            $alreadyConsumed = $exactParts === null
                ? $this->activeConsumedAmountForSource($db, $lot)
                : $this->lockedConsumedAmountForSource($db, $lot);
            $available = $sourceAmount - $alreadyConsumed;
            if ($available <= 0) {
                continue;
            }

            if ($exactParts !== null) {
                $allocated = $exactParts[$lot];
                if ($allocated > $available || $allocated > $remaining) {
                    throw SifException::conflict('Exact transfer lot capacity changed');
                }
            } else {
                $allocated = min($available, $remaining);
            }
            $order++;
            HistoricalFiscalLotProvenanceRepository::append($db,$uuidConsumer,$lot,$this->amount($allocated),$order);
            $remaining -= $allocated;
        }

        if ($remaining !== 0) {
            throw SifException::conflict(
                $isRefund
                    ? 'Refund has insufficient unconsumed funds from the same source invoice; review other payer or transfer'
                    : 'Enrollment fund provenance cannot cover the consumer amount'
            );
        }

        return $this->provenanceRows(
            $db,
            $uuidConsumer,
            true
        );
    }

    /** Current locking read for exact plans; do not rely on an older RR snapshot. */
    private function lockedConsumedAmountForSource(\PDO $db, string $uuidSourceMovement): int
    {
        if (!$db->inTransaction()) throw new \LogicException('Locked provenance requires transaction');
        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            "SELECT p.IMPORT
             FROM enrollment_fund_movement_provenance p
             JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
             WHERE p.UUID_SOURCE_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES'
               AND NOT EXISTS (
                   SELECT 1 FROM enrollment_fund_movement r
                   WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=c.UUID_MOVEMENT
               )
             ORDER BY p.ID FOR UPDATE"
        );
        if (!$stmt || !$stmt->execute([$uuidSourceMovement])) {
            throw SifException::unavailable('Exact transfer provenance unavailable');
        }
        $total = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $amount) {
            $cents = $this->cents($amount);
            if ($cents <= 0 || $total > PHP_INT_MAX - $cents) {
                throw SifException::conflict('Invalid exact transfer provenance amount');
            }
            $total += $cents;
        }
        return $total;
    }

    private function activeConsumedAmountForSource(
        \PDO $db,
        string $uuidSourceMovement
    ): int {
        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,
            "SELECT COALESCE(SUM(p.IMPORT), 0)
             FROM enrollment_fund_movement_provenance p
             JOIN enrollment_fund_movement c
               ON c.UUID_MOVEMENT = p.UUID_MOVEMENT
             WHERE p.UUID_SOURCE_MOVEMENT = ?
               AND p.RELATION_TYPE = 'CONSUMES'
               AND NOT EXISTS (
                   SELECT 1
                   FROM enrollment_fund_movement r
                   WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                     AND r.REVERSES_UUID_MOVEMENT = c.UUID_MOVEMENT
               )"
        );
        $stmt->execute([$uuidSourceMovement]);

        return $this->cents(
            (string) ($stmt->fetchColumn() ?: '0.00')
        );
    }

    private function provenanceRows(
        \PDO $db,
        string $uuidMovement,
        bool $forUpdate = false
    ): array {
        $sql =
            "SELECT p.ID, p.UUID_MOVEMENT, p.UUID_SOURCE_MOVEMENT,
                    p.RELATION_TYPE, p.ORDRE, p.IMPORT,
                    s.ID AS SOURCE_LEDGER_ID,
                    s.MOVEMENT_TYPE AS SOURCE_MOVEMENT_TYPE,
                    s.ID_INSC_DESTI AS SOURCE_ID_INSC_DESTI,
                    s.CURRENCY AS SOURCE_CURRENCY,
                    s.UUID_PAYMENT AS SOURCE_UUID_PAYMENT,
                    s.UUID_CREDIT AS SOURCE_UUID_CREDIT,
                    s.UUID_FACTURA AS SOURCE_UUID_FACTURA,
                    s.DESTINATION_UUID_FACTURA AS SOURCE_DESTINATION_UUID_FACTURA,
                    EXISTS (
                        SELECT 1
                        FROM enrollment_fund_movement r
                        WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                          AND r.REVERSES_UUID_MOVEMENT =
                              s.UUID_MOVEMENT
                    ) AS SOURCE_REVERSED
             FROM enrollment_fund_movement_provenance p
             JOIN enrollment_fund_movement s
               ON s.UUID_MOVEMENT = p.UUID_SOURCE_MOVEMENT
             WHERE p.UUID_MOVEMENT = ?
               AND p.RELATION_TYPE = 'CONSUMES'
             ORDER BY p.ORDRE, p.ID";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFiscalLotProvenanceRepository::prepareRead($db,$sql);
        $stmt->execute([$uuidMovement]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    private function assertTransferSourceNotConsumed(
        \PDO $db,
        string $uuidTransfer
    ): void {
        $consumed = $this->activeConsumedAmountForSource(
            $db,
            $uuidTransfer
        );
        if ($consumed > 0) {
            throw SifException::conflict(
                'Internal enrollment fund transfer cannot be reversed after its funds financed a later movement'
            );
        }
    }

    private function findMovementByUuid(
        \PDO $db,
        string $uuidMovement,
        bool $forUpdate = false
    ): ?array {
        $sql =
            'SELECT UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, REVERSES_UUID_MOVEMENT, NOTES,
                    SOURCE_UUID_FACTURA, DESTINATION_UUID_FACTURA
             FROM enrollment_fund_movement
             WHERE UUID_MOVEMENT = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([$uuidMovement]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function findReversalOf(
        \PDO $db,
        string $uuidMovement,
        bool $forUpdate = false
    ): ?array {
        $sql =
            "SELECT UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, REVERSES_UUID_MOVEMENT, NOTES
             FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'REVERSAL'
               AND REVERSES_UUID_MOVEMENT = ?";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([$uuidMovement]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function assertInternalTransferReversalMatches(
        array $existing,
        array $movement
    ): void {
        $matches =
            (string) $existing['MOVEMENT_TYPE'] === 'REVERSAL'
            && (int) $existing['ORDRE'] === $movement['order']
            && $existing['UUID_PAYMENT'] === null
            && $existing['UUID_CREDIT'] === null
            && $existing['UUID_FACTURA'] === null
            && $existing['ID_FACTURA_LINIA'] === null
            && $existing['ID_INSC_ORIGEN'] === null
            && $existing['ID_INSC_DESTI'] === null
            && $this->money($existing['IMPORT']) === $movement['amount']
            && (string) $existing['CURRENCY'] === $movement['currency']
            && (string) ($existing['UUID_OPERATION'] ?? '')
                === (string) ($movement['uuid_operation'] ?? '')
            && (string) ($existing['REVERSES_UUID_MOVEMENT'] ?? '')
                === $movement['reverses_uuid_movement'];

        if (!$matches) {
            throw SifException::conflict(
                'Internal-transfer reversal idempotency key already exists with different payload'
            );
        }
    }

    private function reversalResult(
        array $row,
        array $original,
        bool $reused
    ): array {
        return [
            'uuid_movement' => (string) $row['UUID_MOVEMENT'],
            'reverses_uuid_movement' => (string) $original['UUID_MOVEMENT'],
            'id_insc_origin' => (int) $original['ID_INSC_ORIGEN'],
            'id_insc_destination' => (int) $original['ID_INSC_DESTI'],
            'amount' => $this->money($original['IMPORT']),
            'movement_type' => 'REVERSAL',
            'idempotency_reused' => $reused,
        ];
    }

    private function assertInternalTransferMatches(
        array $existing,
        array $movement
    ): void {
        $matches =
            (string) $existing['MOVEMENT_TYPE'] === 'INTERNAL_TRANSFER'
            && (int) $existing['ORDRE'] === $movement['order']
            && $existing['UUID_PAYMENT'] === null
            && $existing['UUID_CREDIT'] === null
            && $existing['UUID_FACTURA'] === null
            && (string) ($existing['SOURCE_UUID_FACTURA'] ?? '') === (string) ($movement['source_invoice'] ?? '')
            && (string) ($existing['DESTINATION_UUID_FACTURA'] ?? '') === (string) ($movement['destination_invoice'] ?? '')
            && $existing['ID_FACTURA_LINIA'] === null
            && (int) $existing['ID_INSC_ORIGEN'] === $movement['id_insc_origin']
            && (int) $existing['ID_INSC_DESTI'] === $movement['id_insc_destination']
            && $this->money($existing['IMPORT']) === $movement['amount']
            && (string) $existing['CURRENCY'] === $movement['currency']
            && (string) ($existing['UUID_OPERATION'] ?? '')
                === (string) ($movement['uuid_operation'] ?? '');

        if (!$matches) {
            throw SifException::conflict(
                'Internal-transfer fund idempotency key already exists with different payload'
            );
        }
    }

    private function transferResult(array $row, bool $reused): array
    {
        return [
            'uuid_movement' => (string) $row['UUID_MOVEMENT'],
            'id_insc_origin' => (int) $row['ID_INSC_ORIGEN'],
            'id_insc_destination' => (int) $row['ID_INSC_DESTI'],
            'amount' => $this->money($row['IMPORT']),
            'movement_type' => (string) $row['MOVEMENT_TYPE'],
            'idempotency_reused' => $reused,
        ];
    }

    private function assertCreditCreateMatches(array $existing, array $movement): void
    {
        $matches =
            (string) $existing['MOVEMENT_TYPE'] === 'CREDIT_CREATE'
            && (int) $existing['ORDRE'] === $movement['order']
            && $existing['UUID_PAYMENT'] === null
            && (string) ($existing['UUID_CREDIT'] ?? '') === $movement['uuid_credit']
            && (string) ($existing['UUID_FACTURA'] ?? '') === (string) ($movement['uuid_factura'] ?? '')
            && (int) $existing['ID_INSC_ORIGEN'] === $movement['id_insc_origin']
            && $existing['ID_INSC_DESTI'] === null
            && $this->money($existing['IMPORT']) === $movement['amount']
            && (string) $existing['CURRENCY'] === $movement['currency']
            && (string) ($existing['UUID_OPERATION'] ?? '') === (string) ($movement['uuid_operation'] ?? '');

        if (!$matches) {
            throw SifException::conflict(
                'Credit-create fund idempotency key already exists with different payload'
            );
        }
    }

    private function assertRefundExitMatches(array $existing, array $movement): void
    {
        $matches =
            (string) $existing['MOVEMENT_TYPE'] === 'REFUND_EXIT'
            && (int) $existing['ORDRE'] === $movement['order']
            && (string) $existing['UUID_PAYMENT'] === $movement['uuid_payment']
            && $existing['UUID_CREDIT'] === null
            && (string) ($existing['UUID_FACTURA'] ?? '') === (string) ($movement['uuid_factura'] ?? '')
            && (int) $existing['ID_INSC_ORIGEN'] === $movement['id_insc_origin']
            && $existing['ID_INSC_DESTI'] === null
            && $this->money($existing['IMPORT']) === $movement['amount']
            && (string) $existing['CURRENCY'] === $movement['currency']
            && (string) ($existing['UUID_OPERATION'] ?? '') === (string) ($movement['uuid_operation'] ?? '');

        if (!$matches) {
            throw SifException::conflict(
                'Refund-exit fund idempotency key already exists with different payload'
            );
        }
    }

    private function assertNonReturnExitMatches(
        array $existing,
        array $movement
    ): void {
        $matches =
            (string) $existing['MOVEMENT_TYPE'] === 'NON_RETURN_EXIT'
            && (int) $existing['ORDRE'] === $movement['order']
            && $existing['UUID_PAYMENT'] === null
            && $existing['UUID_CREDIT'] === null
            && $existing['UUID_FACTURA'] === null
            && (string) ($existing['SOURCE_UUID_FACTURA'] ?? '') === (string) ($movement['source_invoice'] ?? '')
            && (string) ($existing['DESTINATION_UUID_FACTURA'] ?? '') === (string) ($movement['destination_invoice'] ?? '')
            && $existing['ID_FACTURA_LINIA'] === null
            && (int) $existing['ID_INSC_ORIGEN'] === $movement['id_insc_origin']
            && $existing['ID_INSC_DESTI'] === null
            && $this->money($existing['IMPORT']) === $movement['amount']
            && (string) $existing['CURRENCY'] === $movement['currency']
            && (string) ($existing['UUID_OPERATION'] ?? '')
                === (string) ($movement['uuid_operation'] ?? '')
            && (string) ($existing['NOTES'] ?? '')
                === (string) ($movement['notes'] ?? '');

        if (!$matches) {
            throw SifException::conflict(
                'Non-return fund idempotency key already exists with different payload'
            );
        }
    }

    private function exitResult(array $row, bool $reused): array
    {
        return [
            'uuid_movement' => (string) $row['UUID_MOVEMENT'],
            'id_insc_origin' => (int) $row['ID_INSC_ORIGEN'],
            'amount' => $this->money($row['IMPORT']),
            'movement_type' => (string) $row['MOVEMENT_TYPE'],
            'idempotency_reused' => $reused,
        ];
    }

    public function findByIdempotencyKey(
        \PDO $db,
        string $key,
        bool $forUpdate = false
    ): ?array {
        $sql =
            'SELECT UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, REVERSES_UUID_MOVEMENT, NOTES,
                    SOURCE_UUID_FACTURA, DESTINATION_UUID_FACTURA
             FROM enrollment_fund_movement
             WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([$key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function findEquivalentExternalAllocation(
        \PDO $db,
        array $movement,
        bool $forUpdate = false
    ): ?array {
        $sql =
            "SELECT UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, REVERSES_UUID_MOVEMENT, NOTES
             FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
               AND UUID_PAYMENT = ?
               AND UUID_FACTURA = ?
               AND ID_FACTURA_LINIA = ?
               AND ID_INSC_DESTI = ?
               AND IMPORT = ?
               AND CURRENCY = ?
             ORDER BY ID
             LIMIT 1";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([
            $movement['uuid_payment'],
            $movement['uuid_factura'],
            $movement['invoice_line_id'],
            $movement['id_insc'],
            $movement['amount'],
            $movement['currency'],
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function assertExternalAllocationCapacity(
        \PDO $db,
        array $movement
    ): void {
        $payment = $this->lockPayment(
            $db,
            (string) $movement['uuid_payment']
        );
        if (strtoupper((string) $payment['ESTAT']) !== 'CONFIRMED'
            || strtoupper((string) $payment['TIPUS_MOVIMENT']) !== 'CHARGE'
        ) {
            throw SifException::conflict(
                'External enrollment allocation requires a confirmed charge'
            );
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,
            "SELECT COALESCE(SUM(m.IMPORT), 0)
             FROM enrollment_fund_movement m
             WHERE m.UUID_PAYMENT = ?
               AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
        );
        $stmt->execute([$movement['uuid_payment']]);
        $allocated = $this->cents($stmt->fetchColumn() ?: '0.00');
        $requested = $this->cents($movement['amount']);
        $paymentAmount = $this->cents($payment['IMPORT']);

        if ($allocated + $requested > $paymentAmount) {
            throw SifException::conflict(
                'Enrollment fund allocations exceed confirmed charge amount'
            );
        }
    }

    private function findEquivalentCreditCompensationAllocation(
        \PDO $db,
        array $movement,
        bool $forUpdate = false
    ): ?array {
        $sql =
            "SELECT UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, REVERSES_UUID_MOVEMENT, NOTES
             FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'COMPENSATION_ALLOCATION'
               AND UUID_PAYMENT = ?
               AND UUID_CREDIT = ?
               AND UUID_FACTURA = ?
               AND ID_FACTURA_LINIA = ?
               AND ID_INSC_DESTI = ?
               AND IMPORT = ?
               AND CURRENCY = ?
             ORDER BY ID
             LIMIT 1";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([
            $movement['uuid_payment'],
            $movement['uuid_credit'],
            $movement['uuid_factura'],
            $movement['invoice_line_id'],
            $movement['id_insc'],
            $movement['amount'],
            $movement['currency'],
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function findEquivalentRefundExit(
        \PDO $db,
        array $movement,
        bool $forUpdate = false
    ): ?array {
        $sql =
            "SELECT UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    UUID_OPERATION, CORRELATION_ID, REVERSES_UUID_MOVEMENT, NOTES
             FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'REFUND_EXIT'
               AND UUID_PAYMENT = ?
               AND UUID_FACTURA <=> ?
               AND ID_INSC_ORIGEN = ?
               AND IMPORT = ?
               AND CURRENCY = ?
             ORDER BY ID
             LIMIT 1";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([
            $movement['uuid_payment'],
            $movement['uuid_factura'],
            $movement['id_insc_origin'],
            $movement['amount'],
            $movement['currency'],
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function allocationAmountForPaymentType(
        \PDO $db,
        string $uuidPayment,
        string $movementType,
        bool $forUpdate = false
    ): string {
        $sql =
            'SELECT ID, IMPORT
             FROM enrollment_fund_movement
             WHERE UUID_PAYMENT = ?
               AND MOVEMENT_TYPE = ?
             ORDER BY ID';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = HistoricalFundFiscalLinkRepository::prepareRead($db,$sql);
        $stmt->execute([$uuidPayment, $movementType]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $cents = 0;
        foreach ($rows as $row) {
            $cents += $this->cents($row['IMPORT']);
        }

        return $this->amount($cents);
    }

    private function assertMatches(array $existing, array $movement): void
    {
        $matches =
            (string) $existing['MOVEMENT_TYPE'] === $movement['movement_type']
            && (int) $existing['ORDRE'] === $movement['order']
            && (string) $existing['UUID_PAYMENT'] === $movement['uuid_payment']
            && $existing['UUID_CREDIT'] === null
            && (string) $existing['UUID_FACTURA'] === $movement['uuid_factura']
            && (int) $existing['ID_FACTURA_LINIA'] === $movement['invoice_line_id']
            && $existing['ID_INSC_ORIGEN'] === null
            && (int) $existing['ID_INSC_DESTI'] === $movement['id_insc']
            && $this->money($existing['IMPORT']) === $movement['amount']
            && (string) $existing['CURRENCY'] === $movement['currency']
            && (string) ($existing['UUID_OPERATION'] ?? '') === (string) ($movement['uuid_operation'] ?? '')
            && (string) $existing['CORRELATION_ID'] === $movement['correlation_id'];

        if (!$matches) {
            throw SifException::conflict(
                'Enrollment fund idempotency key already exists with different payload'
            );
        }
    }

    private function assertMoneyBackedCredit(
        \PDO $db,
        string $uuidCredit
    ): void {
        $creditStmt = HistoricalFundFiscalLinkRepository::prepareRead($db,
            'SELECT IMPORT_ORIGINAL
             FROM credit_balance
             WHERE UUID_CREDIT = ?
             FOR UPDATE'
        );
        $creditStmt->execute([$uuidCredit]);
        $creditOriginal = $creditStmt->fetchColumn();
        if ($creditOriginal === false) {
            throw SifException::validation(
                'Credit balance not found for compensation enrollment allocation'
            );
        }

        $movementStmt = HistoricalFundFiscalLinkRepository::prepareRead($db,
            "SELECT m.ID, m.IMPORT
             FROM enrollment_fund_movement m
             WHERE m.UUID_CREDIT = ?
               AND m.MOVEMENT_TYPE = 'CREDIT_CREATE'
               AND NOT EXISTS (
                   SELECT 1
                   FROM enrollment_fund_movement r
                   WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                     AND r.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT
               )
             ORDER BY m.ID
             FOR UPDATE"
        );
        $movementStmt->execute([$uuidCredit]);
        $rows = $movementStmt->fetchAll(\PDO::FETCH_ASSOC);

        $backedCents = 0;
        foreach ($rows as $row) {
            $backedCents += $this->cents($row['IMPORT']);
        }

        if ($backedCents <= 0
            || $backedCents !== $this->cents($creditOriginal)
        ) {
            throw SifException::conflict(
                'Compensation enrollment allocation requires fully money-backed credit'
            );
        }
    }

    private function assertCompensationMatches(array $existing, array $movement): void
    {
        $matches =
            (string) $existing['MOVEMENT_TYPE'] === $movement['movement_type']
            && (int) $existing['ORDRE'] === $movement['order']
            && (string) $existing['UUID_PAYMENT'] === $movement['uuid_payment']
            && $existing['UUID_CREDIT'] === null
            && $existing['UUID_FACTURA'] === null
            && $existing['ID_FACTURA_LINIA'] === null
            && $existing['ID_INSC_ORIGEN'] === null
            && (int) $existing['ID_INSC_DESTI'] === $movement['id_insc']
            && $this->money($existing['IMPORT']) === $movement['amount']
            && (string) $existing['CURRENCY'] === $movement['currency']
            && (string) ($existing['UUID_OPERATION'] ?? '')
                === (string) ($movement['uuid_operation'] ?? '');

        if (!$matches) {
            throw SifException::conflict(
                'Compensation allocation idempotency key already exists with different payload'
            );
        }
    }

    private function assertCreditCompensationMatches(array $existing, array $movement): void
    {
        $matches =
            (string) $existing['MOVEMENT_TYPE'] === $movement['movement_type']
            && (int) $existing['ORDRE'] === $movement['order']
            && (string) $existing['UUID_PAYMENT'] === $movement['uuid_payment']
            && (string) ($existing['UUID_CREDIT'] ?? '') === $movement['uuid_credit']
            && (string) ($existing['UUID_FACTURA'] ?? '') === $movement['uuid_factura']
            && (int) $existing['ID_FACTURA_LINIA'] === $movement['invoice_line_id']
            && $existing['ID_INSC_ORIGEN'] === null
            && (int) $existing['ID_INSC_DESTI'] === $movement['id_insc']
            && $this->money($existing['IMPORT']) === $movement['amount']
            && (string) $existing['CURRENCY'] === $movement['currency']
            && (string) ($existing['UUID_OPERATION'] ?? '')
                === (string) ($movement['uuid_operation'] ?? '');

        if (!$matches) {
            throw SifException::conflict(
                'Credit compensation allocation idempotency key already exists with different payload'
            );
        }
    }

    private function result(array $row, bool $reused): array
    {
        return [
            'uuid_movement' => (string) $row['UUID_MOVEMENT'],
            'id_insc' => (int) $row['ID_INSC_DESTI'],
            'amount' => $this->money($row['IMPORT']),
            'idempotency_reused' => $reused,
        ];
    }

    private function money(mixed $value): string
    {
        // Never round a fund lot: fractional cents would mint or lose money.
        return $this->amount($this->cents($value));
    }

    private function cents(mixed $value): int
    {
        $text = trim(str_replace(',', '.', (string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $text) !== 1) {
            throw SifException::validation('Invalid enrollment fund amount');
        }

        [$whole, $decimals] = array_pad(explode('.', $text, 2), 2, '');
        $decimals = str_pad($decimals, 2, '0');

        return ((int) $whole * 100) + (int) substr($decimals, 0, 2);
    }

    private function amount(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return $sign
            . intdiv($absolute, 100)
            . '.'
            . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    private function optionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
