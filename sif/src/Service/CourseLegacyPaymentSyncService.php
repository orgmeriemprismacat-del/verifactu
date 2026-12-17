<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class CourseLegacyPaymentSyncService
{
    public function sync(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $idpag,
        int $idInsc,
        string $uuidFactura,
        string $numVisible,
        ?string $uc130DsOrder = null
    ): array {
        if ($idpag < 1 || $idInsc < 1) {
            throw SifException::validation('Invalid legacy course sync identity');
        }

        // This is a post-COMMIT SIF -> WEB projection. A transaction opened
        // earlier on SIF could hold an old REPEATABLE READ snapshot even after
        // the WEB lock is acquired; retry with a fresh SIF connection instead.
        if ($sifDb->inTransaction()) {
            throw SifException::conflict('Course WEB projection requires a fresh committed SIF read');
        }

        // A worker must own the WEB transaction to guarantee that its
        // projection is committed before the callback is acknowledged.
        if ($legacyDb->inTransaction()) {
            throw SifException::conflict('Course WEB projection requires its own WEB transaction');
        }
        $transitionalFence = getenv('SIF_ENV') === 'development'
            && getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY') === '1';
        if ($transitionalFence && ($sifDb === $legacyDb
            || $sifDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $legacyDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || !class_exists(TransitionalEnrollmentPaymentProjection::class))) {
            throw SifException::unavailable('Shared transitional course projection fence unavailable');
        }
        // Use the SAME per-enrollment SIF mutex as RedsysCourseSettlementHandler.
        // The settlement releases it before RedsysLegacySyncingProcessor projects
        // to WEB. Reacquiring it here serializes both settlements and projections
        // and ensures the SIF total is read only AFTER winning the mutex.
        // Never use GREATEST(PAGAMENT, ...): legitimate refunds can lower totals.
        $lockName = 'SIF.CURS.' . substr(hash('sha256', (string) $idInsc), 0, 40);
        $lock = $sifDb->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new \RuntimeException('Course legacy projection lock unavailable; retry original callback');
        }

        try {
            if ($transitionalFence) {
                // Same order as shared recovery and ordinary WEB projection.
                // READ COMMITTED avoids freezing a pre-FLOW documentary snapshot.
                if ($sifDb->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED') === false
                    || !$sifDb->beginTransaction() || !$sifDb->inTransaction()) {
                    throw SifException::conflict('Course SIF fence transaction unavailable');
                }
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sifDb, [$idInsc]);
            }
            $result = $this->syncWhileLocked(
                $sifDb, $legacyDb, $idpag, $idInsc, $uuidFactura, $numVisible, $uc130DsOrder, $transitionalFence
            );
            if ($transitionalFence && (!$sifDb->inTransaction() || !$sifDb->commit() || $sifDb->inTransaction())) {
                throw SifException::conflict('Course projection outcome requires reconciliation; SIF fence completion uncertain');
            }
        } catch (\Throwable $error) {
            if ($transitionalFence && $sifDb->inTransaction()) {
                // syncWhileLocked owns WEB cleanup; no success or new receipt
                // is permitted after a failed or uncertain projection.
                $sifDb->rollBack();
            }
            throw $error;
        } finally {
            // Advisory locks are connection scoped, not transaction scoped.
            // Failure to release must fail closed so the callback is retried.
            $unlock = $sifDb->prepare('SELECT RELEASE_LOCK(?)');
            $unlock->execute([$lockName]);
            if ((int) $unlock->fetchColumn() !== 1) {
                throw new \RuntimeException('Course legacy projection lock release failed; retry original callback');
            }
        }
        if (isset($result['ordinary_projection_required'])) {
            if ($result['ordinary_projection_required'] !== $uuidFactura) {
                throw SifException::conflict('Manual receipt belongs to another fiscal family; callback reconciliation required');
            }
            if (getenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED') !== '1'
                || !in_array(getenv('SIF_ENV'), ['development', 'test', 'preproduction'], true)) {
                throw SifException::conflict('Manual receipt projection is pending qualification; IDPAG-only overwrite refused');
            }
            // The IDPAG-only total cannot see a UC-002 manual receipt. Release
            // our single mutex first, then acquire the full ordered lock set.
            $projection = (new OrdinaryEnrollmentPaymentProjection())->sync(
                $sifDb, $legacyDb, $result['ordinary_projection_required'], [$idInsc => $idpag]
            );
            foreach ($projection['enrollments'] as $enrollment) {
                if ($enrollment['inscription_id'] === $idInsc) {
                    return ['idpag' => $idpag, 'id_insc' => $idInsc,
                        'confirmed_amount' => $enrollment['projected_payment'],
                        'projected_payment' => $enrollment['projected_payment'], 'status' => $enrollment['status']];
                }
            }
            throw SifException::conflict('Ordinary projection lost its course enrollment');
        }
        return $result;
    }

    private function syncWhileLocked(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $idpag,
        int $idInsc,
        string $uuidFactura,
        string $numVisible,
        ?string $uc130DsOrder,
        bool $transitionalFence
    ): array {
        // In transitional QA the caller owns a fresh READ COMMITTED
        // transaction and FLOW. Otherwise preserve the legacy autocommit read.
        if ($sifDb->inTransaction() !== $transitionalFence) {
            throw SifException::conflict('Course WEB projection requires the expected SIF transaction state');
        }

        // A worker must own the WEB transaction to guarantee that its
        // projection is committed before the callback is acknowledged.
        if ($legacyDb->inTransaction()) {
            throw SifException::conflict('Course WEB projection requires its own WEB transaction');
        }
        if ($transitionalFence) {
            $engine = $legacyDb->prepare("SELECT ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'");
            if (!$engine || !$engine->execute()) {
                throw SifException::conflict('Transactional WEB enrollment table required');
            }
            $engines = $engine->fetchAll(\PDO::FETCH_ASSOC);
            if (count($engines) !== 1 || strtoupper((string) ($engines[0]['ENGINE'] ?? '')) !== 'INNODB') {
                throw SifException::conflict('Transactional WEB enrollment table required');
            }
        }
        if (!$legacyDb->beginTransaction() || ($transitionalFence && !$legacyDb->inTransaction())) {
            throw SifException::conflict('Course WEB projection could not start WEB transaction');
        }

        try {
            // Serialize ALL workers for the same WEB enrollment before
            // querying the authoritative SIF ledger. Reading SIF first would
            // allow an older worker to overwrite a newer projection.
            $legacy = $legacyDb->prepare(
                'SELECT A_PAGAR, PAGAMENT, FRACCIO, `INSC CURS`
                 FROM inscripcions WHERE ID = ? AND IDPAG = ? FOR UPDATE'
            );
            $legacy->execute([$idInsc, $idpag]);
            $row = $legacy->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw SifException::conflict('Legacy inscription not found during SIF payment sync');
            }

            // UC-002 staged coexistence guard: when OFF, keep the established
            // course projection SQL and result path byte-identical in behavior.
            // Even an accidentally enabled production flag must not run this path.
            if (getenv('SIF_UC002_ORDINARY_CORE_ENABLED') === '1'
                && in_array(getenv('SIF_ENV'), ['development', 'test', 'preproduction'], true)) {
                // Recheck AFTER the WEB lock, while holding the course mutex.
                // A manual projector cannot already have published a later value
                // between this check and the legacy IDPAG-only update below.
                $manual = $sifDb->prepare("SELECT DISTINCT pa.UUID_FACTURA
                    FROM payment_transaction pt
                    JOIN payment_allocation pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
                    JOIN factura_linia fl ON fl.UUID_FACTURA = pa.UUID_FACTURA
                    WHERE fl.SOURCE_TYPE = 'INSCRIPCIO' AND fl.SOURCE_ID = ?
                      AND pt.ESTAT = 'CONFIRMED' AND pt.TIPUS_MOVIMENT = 'CHARGE'
                      AND pt.SOURCE_CHANNEL = 'INTRANET' AND pt.METODE IN ('MANUAL','TRANSFERENCIA')
                    ORDER BY pa.UUID_FACTURA LIMIT 2");
                $manual->execute([$idInsc]);
                $manualInvoices = $manual->fetchAll(\PDO::FETCH_ASSOC);
                if (count($manualInvoices) > 1) throw SifException::conflict('Multiple manual invoice families require reconciliation');
                if ($manualInvoices !== []) {
                    if (!$legacyDb->rollBack()) throw SifException::conflict('Could not release course WEB discovery transaction');
                    return ['ordinary_projection_required' => (string) $manualInvoices[0]['UUID_FACTURA']];
                }

            }

            $contractTotalCents = $this->signedCents($row['A_PAGAR'] ?? 0, 'legacy contract total');
            if ($contractTotalCents <= 0) {
                throw SifException::conflict('Legacy inscription has invalid contract total');
            }
            $uc130Snapshot = null;
            if ($uc130DsOrder !== null) {
                // The price committed by UC130 belongs to the SIF obligation.
                // Keep historical WEB.A_PAGAR intact; derive PAID and the cap
                // from the actual, settled immutable owner intent instead.
                [$contractTotalCents, $uc130Snapshot] = $this->uc130ContractTotal(
                    $sifDb, $uc130DsOrder, $idpag, $idInsc,
                    $uuidFactura, $contractTotalCents
                );
            }

            // Read AFTER obtaining the WEB row lock. The sum deliberately
            // includes refunds and compensation: MAX(old, new) would break
            // legitimate adjustments. Never use browser/PAGAMENT as source.
            if ($uc130Snapshot === null) {
                if ($transitionalFence) {
                    // Reuse #2182's locked individual identity; IDPAG-only
                    // aggregation must not attribute a sibling's receipt.
                    $scope = TransitionalEnrollmentCommercialEvidence::lockedIndividual($legacyDb, $idInsc);
                    if ($scope['idpag'] !== $idpag) {
                        throw SifException::conflict('Course WEB payment identity changed');
                    }
                }
                $stmt = $sifDb->prepare(
                    "SELECT COALESCE(SUM(CASE
                        WHEN TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION') THEN IMPORT
                        WHEN TIPUS_MOVIMENT = 'REFUND' THEN -IMPORT
                        ELSE 0 END), 0)
                     FROM payment_transaction
                     WHERE IDPAG = ? AND ESTAT = 'CONFIRMED'"
                );
                $stmt->execute([$idpag]);
                $rawConfirmedCents = $this->signedCents($stmt->fetchColumn(), 'confirmed payment total');
                if ($transitionalFence && $rawConfirmedCents < 0) {
                    throw SifException::conflict('Negative course payment total requires reconciliation');
                }
                $confirmedCents = max(0, $rawConfirmedCents);
            } else {
                // Shared historical IDPAG receipts are individually proven
                // and counted only for their actual funded enrollment.
                $confirmedCents = $this->uc130ConfirmedTotal($sifDb, $idpag, $idInsc, $uc130Snapshot);
            }
            if ($transitionalFence) {
                // Acknowledged transfers/refunds can make an old IDPAG sum
                // stale. Compare against the existing enrollment ledger,
                // without silently replacing or repairing either source.
                $funds = new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(
                    new \Prisma\Sif\Domain\UuidGenerator()
                );
                $ledger = $this->signedCents(
                    $funds->availableAmountForInscription($sifDb, $idInsc, true), 'enrollment fund ledger'
                );
                if ($ledger !== $confirmedCents) {
                    throw SifException::conflict('Course receipt total differs from enrollment funds; review original callback');
                }
                // The old min(contract, paid) writer must not hide an excess
                // preserved by the transitional ledger. Leave it for review.
                if ($confirmedCents > $contractTotalCents) {
                    throw SifException::conflict('Course overpayment needs dedicated reconciliation before WEB projection');
                }
            }
            $confirmed = $this->amount($confirmedCents);

            $projectedCents = min($contractTotalCents, $confirmedCents);
            $projected = $this->amount($projectedCents);
            $paid = $projectedCents >= $contractTotalCents;
            $timestamp = date('Y-m-d H:i:s');
            $noteToken = 'SIF_PAYMENT ' . $uuidFactura;

            $update = $legacyDb->prepare(
                "UPDATE inscripcions
                 SET PAGAMENT = ?,
                     `DATA PAG` = CASE WHEN ? = 1 THEN COALESCE(`DATA PAG`, ?) ELSE `DATA PAG` END,
                     `INSC CURS` = CASE WHEN ? = 1 AND `INSC CURS` = 'M' THEN '1' ELSE `INSC CURS` END,
                     OBSERVACIONS = CASE
                        WHEN LOCATE(?, COALESCE(OBSERVACIONS, '')) > 0 THEN OBSERVACIONS
                        ELSE CONCAT(COALESCE(OBSERVACIONS, ''), '\n', ?, ' ', ?, ' ', ?)
                     END
                 WHERE ID = ? AND IDPAG = ?"
            );
            if (!$update->execute([
                $projected,
                $paid ? 1 : 0,
                $timestamp,
                $paid ? 1 : 0,
                $noteToken,
                $noteToken,
                $numVisible,
                $paid ? 'PAID' : 'PARTIALLY_PAID',
                $idInsc,
                $idpag,
            ])) {
                throw SifException::conflict('Legacy course payment projection update failed');
            }

            if ($update->rowCount() > 1) {
                throw SifException::conflict('Legacy course sync updated more than one inscription');
            }

            if ($transitionalFence && !$sifDb->inTransaction()) {
                throw SifException::conflict('Course SIF fence transaction lost before WEB commit');
            }
            if (!$legacyDb->commit() || ($transitionalFence && $legacyDb->inTransaction())) {
                throw SifException::conflict('Course WEB projection could not commit WEB transaction');
            }

            return [
                'idpag' => $idpag,
                'id_insc' => $idInsc,
                'confirmed_amount' => $confirmed,
                'projected_payment' => $projected,
                'status' => $paid ? 'PAID' : 'PARTIALLY_PAID',
            ];
        } catch (\Throwable $error) {
            if ($legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $error;
        }
    }

    private function uc130ContractTotal(
        \PDO $sifDb, string $dsOrder, int $idpag,
        int $idInsc, string $uuidFactura, int $legacyTotalCents
    ): array {
        if ($dsOrder === '' || strlen($dsOrder) > 40) {
            throw SifException::conflict('UC130 projection requires the original settled order');
        }
        $stmt = $sifDb->prepare(
            "SELECT i.SOURCE_TYPE, i.SOURCE_ID, i.IDPAG, i.CURRENCY, i.EXPECTED_AMOUNT,
                    i.SNAPSHOT_JSON, b.IDPAG AS BALANCE_IDPAG, b.CONTRACT_TOTAL,
                    p.IDPAG AS PAYMENT_IDPAG, p.IMPORT AS PAYMENT_AMOUNT,
                    p.ESTAT AS PAYMENT_STATUS, p.TIPUS_MOVIMENT, p.METODE,
                    a.IMPORT_ASSIGNAT
             FROM redsys_payment_intent i
             LEFT JOIN redsys_course_balance_lock b ON b.ID_INSC = ?
             LEFT JOIN payment_transaction p ON p.DS_ORDER = i.DS_ORDER
             LEFT JOIN payment_allocation a ON a.UUID_PAYMENT = p.UUID_PAYMENT AND a.UUID_FACTURA = ?
             WHERE i.DS_ORDER = ?"
        );
        $stmt->execute([$idInsc, $uuidFactura, $dsOrder]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict('UC130 projection has no unique settled owner intent');
        }
        $row = $rows[0];
        try {
            $snapshot = json_decode((string) ($row['SNAPSHOT_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC130 projection owner snapshot is corrupt');
        }
        $commercial = is_array($snapshot) ? ($snapshot['uc130_commercial_snapshot'] ?? null) : null;
        $line = is_array($commercial) ? ($commercial['lines'][0] ?? null) : null;
        $inscription = is_array($snapshot) ? ($snapshot['inscription'] ?? null) : null;
        $payment = is_array($snapshot) ? ($snapshot['payment'] ?? null) : null;
        $handoff = is_array($snapshot) ? ($snapshot['uc130_handoff'] ?? null) : null;
        if (!is_array($commercial) || ($commercial['contract_version'] ?? null) !== 'UC130-PAYMENT-SNAPSHOT-V1'
            || ($commercial['enrollment_ids'] ?? null) !== [$idInsc]
            || !is_array($commercial['lines'] ?? null) || count($commercial['lines']) !== 1
            || !is_array($line) || ($line['id_insc'] ?? null) !== $idInsc
            || !is_int($line['commercial_cents'] ?? null) || $line['commercial_cents'] < 1
            || $line['commercial_cents'] > 100000000000
            || ($commercial['total_cents'] ?? null) !== $line['commercial_cents']
            || ($line['origin_idpag_reference'] ?? null) !== (string) $idpag
            || !is_array($inscription) || (string) ($inscription['ID'] ?? '') !== (string) $idInsc
            || (string) ($inscription['IDPAG'] ?? '') !== (string) $idpag
            || !is_array($payment) || (string) ($payment['idpag'] ?? '') !== (string) $idpag
            || !is_array($handoff) || !is_array($handoff['enrollment_ids'] ?? null)
            || !in_array($idInsc, $handoff['enrollment_ids'], true)
            || ($row['SOURCE_TYPE'] ?? null) !== 'CURS' || (string) ($row['SOURCE_ID'] ?? '') !== (string) $idInsc
            || (string) ($row['IDPAG'] ?? '') !== (string) $idpag || ($row['CURRENCY'] ?? null) !== 'EUR'
            || (string) ($row['BALANCE_IDPAG'] ?? '') !== (string) $idpag
            || (string) ($row['PAYMENT_IDPAG'] ?? '') !== (string) $idpag
            || ($row['PAYMENT_STATUS'] ?? null) !== 'CONFIRMED'
            || ($row['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE' || ($row['METODE'] ?? null) !== 'REDSYS'
        ) {
            throw SifException::conflict('UC130 projection source differs from its immutable settled contract');
        }
        $total = $line['commercial_cents'];
        foreach ([$inscription['A_PAGAR'] ?? null, $payment['contract_total'] ?? null, $row['CONTRACT_TOTAL'] ?? null] as $amount) {
            if ($this->signedCents($amount, 'UC130 frozen contract') !== $total) {
                throw SifException::conflict('UC130 projection contract differs from the frozen SIF obligation');
            }
        }
        $receipt = $this->signedCents($row['EXPECTED_AMOUNT'] ?? null, 'UC130 expected receipt');
        $allocated = $this->signedCents($row['IMPORT_ASSIGNAT'] ?? null, 'UC130 invoice allocation');
        if ($receipt <= 0 || $receipt > $total || $allocated <= 0 || $allocated > $receipt
            || $this->signedCents($payment['amount'] ?? null, 'UC130 frozen receipt') !== $receipt
            || $this->signedCents($row['PAYMENT_AMOUNT'] ?? null, 'UC130 confirmed receipt') !== $receipt
            || $this->signedCents($handoff['legacy_contract_total'] ?? null, 'UC130 historical contract') !== $legacyTotalCents
        ) {
            throw SifException::conflict('UC130 projection receipt or historical WEB price changed');
        }
        return [$total, $snapshot];
    }

    private function uc130ConfirmedTotal(\PDO $db, int $idpag, int $idInsc, array $snapshot): int
    {
        $stmt = $db->prepare(
            "SELECT p.UUID_PAYMENT, p.DS_ORDER, p.IMPORT, p.IDPAG,
                    p.TIPUS_MOVIMENT, p.METODE, p.ESTAT, i.SOURCE_TYPE, i.SOURCE_ID,
                    (SELECT COALESCE(SUM(m.IMPORT), 0) FROM enrollment_fund_movement m
                     WHERE m.UUID_PAYMENT = p.UUID_PAYMENT AND m.ID_INSC_DESTI = ?
                       AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION')) AS ALLOCATED
             FROM payment_transaction p
             LEFT JOIN redsys_payment_intent i ON i.DS_ORDER = p.DS_ORDER
             WHERE p.IDPAG = ? AND p.ESTAT = 'CONFIRMED'"
        );
        $stmt->execute([$idInsc, $idpag]);
        $total = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $payment) {
            if (Uc130CourseReceiptScope::belongsToSibling($db, $payment, $snapshot, $idInsc, $idpag)) continue;
            $amount = $this->signedCents($payment['IMPORT'] ?? null, 'UC130 enrollment receipt');
            if (($payment['SOURCE_TYPE'] ?? null) !== 'CURS'
                || (string) ($payment['SOURCE_ID'] ?? '') !== (string) $idInsc
                || (string) ($payment['IDPAG'] ?? '') !== (string) $idpag
                || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
                || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
                || ($payment['METODE'] ?? null) !== 'REDSYS' || $amount <= 0
                || $this->signedCents($payment['ALLOCATED'] ?? null, 'UC130 enrollment allocation') !== $amount
            ) {
                throw SifException::conflict('UC130 projection has an unattributed receipt or reversal requiring reconciliation');
            }
            $total += $amount;
        }
        return $total;
    }

    private function signedCents(mixed $value, string $label): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation("Invalid {$label}");
        }

        $negative = str_starts_with($raw, '-');
        if ($negative) {
            $raw = substr($raw, 1);
        }
        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');

        return $negative ? -$cents : $cents;
    }

    private function amount(int $cents): string
    {
        if ($cents < 0) {
            return '-' . $this->amount(-$cents);
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
