<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;

final class LegacySyncService
{
    public function __construct(private LegacySyncRepository $repository)
    {
    }

    /**
     * GROUP legacy: lock all WEB rows before reading the fresh net SIF invoice
     * balance. The paidTotal emitted earlier by the worker is NOT authoritative.
     * Refunds that require a reduction of WEB payment remain fail-closed until
     * the lifecycle-specific projector can reconcile their provenance.
     */
    public function syncGroupPaymentProjection(
        \PDO $sifDb,
        \PDO $legacyDb,
        array $relations,
        string $paidTotal,
        string $movementDate,
        int $idpag,
        string $uuidInvoice
    ): void {
        $this->toCents($paidTotal); // Validate the older transport snapshot, never use it as target.
        if ($idpag <= 0 || trim($movementDate) === '' || trim($uuidInvoice) === ''
            || $sifDb->inTransaction() || $legacyDb->inTransaction()) {
            throw SifException::conflict('GROUP WEB projection requires fresh SIF and owned WEB transaction');
        }
        $ids = $this->enrollmentIds($relations);
        TransitionalProjectionIngress::runOrdinaryScope(
            $sifDb, $legacyDb, $ids,
            function (\Closure $checkpoint) use ($sifDb,$legacyDb,$ids,$movementDate,$idpag,$uuidInvoice): array {
                $this->assertInvoiceScope($sifDb,$uuidInvoice,$ids);
                $this->syncGroupWhileHeld($sifDb,$legacyDb,$ids,$movementDate,$idpag,$uuidInvoice,$checkpoint);
                return [];
            }
        );
    }

    private function syncGroupWhileHeld(
        \PDO $sifDb, \PDO $legacyDb, array $ids, string $movementDate,
        int $idpag, string $uuidInvoice, \Closure $checkpoint
    ): void {
        if (!$legacyDb->beginTransaction()) {
            throw SifException::conflict('Could not start GROUP WEB projection transaction');
        }
        try {
            $states = [];
            $groupTotal = 0;
            // Locks in ascending enrollment order; never read a new SIF balance
            // before acquiring every relevant WEB enrollment row lock.
            foreach ($ids as $idInsc) {
                $state = $this->repository->groupPaymentState($legacyDb, $idInsc);
                if ($state === null || (int) $state['IDPAG'] !== $idpag) {
                    throw SifException::conflict('GROUP legacy enrollment no longer matches the SIF source');
                }
                $due = $this->toCents((string) ($state['A_PAGAR'] ?? '0.00'));
                $current = $this->toCents((string) ($state['PAGAMENT'] ?? '0.00'));
                if ($due < 0 || $current < 0 || $current > $due) {
                    throw SifException::conflict('Invalid legacy GROUP payment state');
                }
                $states[$idInsc] = ['due' => $due, 'current' => $current];
                $groupTotal += $due;
            }

            $invoice = $sifDb->prepare(
                'SELECT TOTAL, ESTAT_FACTURA FROM factura WHERE UUID_FACTURA = ?'
            );
            $invoice->execute([$uuidInvoice]);
            $fiscal = $invoice->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($fiscal) || (string) $fiscal['ESTAT_FACTURA'] !== 'ISSUED'
                || $this->toCents((string) $fiscal['TOTAL']) !== $groupTotal) {
                throw SifException::conflict('GROUP invoice total differs from locked WEB enrollment family');
            }
            // Confirmed operations without an allocation to this invoice
            // must never be silently omitted (notably REFUND without a lot).
            $unscoped = $sifDb->prepare(
                "SELECT COUNT(*) FROM payment_transaction pt
                 WHERE pt.IDPAG = ? AND pt.ESTAT = 'CONFIRMED'
                   AND NOT EXISTS (
                       SELECT 1 FROM payment_allocation pa
                       WHERE pa.UUID_PAYMENT = pt.UUID_PAYMENT AND pa.UUID_FACTURA = ?
                   )"
            );
            $unscoped->execute([$idpag, $uuidInvoice]);
            if ((int) $unscoped->fetchColumn() !== 0) {
                throw SifException::conflict('GROUP legacy has confirmed movements outside invoice scope');
            }
            $net = (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice($sifDb, $uuidInvoice);
            $remaining = $this->toCents($net);
            if ($remaining < 0 || $remaining > $groupTotal) {
                throw SifException::conflict('Fresh GROUP SIF balance exceeds the commercial contract');
            }

            foreach ($states as $idInsc => $state) {
                $target = min($state['due'], max(0, $remaining));
                $remaining -= $target;
                if ($state['current'] > $target) {
                    // No MAX(PAGAMENT): would suppress a legitimate refund.
                    // Legacy projection cannot safely reconstruct its owner.
                    throw SifException::conflict('GROUP legacy requires refund/lifecycle reconciliation');
                }
                if ($state['current'] < $target) {
                    $this->repository->syncGroupPaymentTarget(
                        $legacyDb, $idInsc, $this->amount($target), $movementDate
                    );
                }
            }
            if ($remaining !== 0) {
                throw SifException::conflict('GROUP WEB distribution failed to conserve SIF balance');
            }
            if ($this->toCents($net) === $groupTotal) {
                // Never activate a row outside the immutable locked invoice scope.
                $this->repository->activatePaidGroupMorosos($legacyDb, $idpag,
                    SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled() ? $ids : null);
            }
            $checkpoint();
            if (!$legacyDb->commit()) {
                throw SifException::conflict('GROUP WEB projection commit failed');
            }
            $checkpoint();
        } catch (\Throwable $e) {
            if ($legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $e;
        }
    }

    /**
     * PACK legacy is strictly full-payment; all enrollment lots must be
     * reconciled to one current original F1 before any WEB status change.
     */
    public function syncPackFullPayment(
        \PDO $sifDb,
        \PDO $legacyDb,
        array $relations,
        string $movementDate,
        string $uuidInvoice,
        string $uuidPayment
    ): void {
        if ($sifDb->inTransaction() || $legacyDb->inTransaction()
            || trim($movementDate) === '' || trim($uuidInvoice) === ''
            || trim($uuidPayment) === '') {
            throw SifException::conflict('PACK WEB projection requires fresh SIF and owned WEB transaction');
        }
        $ids = $this->enrollmentIds($relations);
        TransitionalProjectionIngress::runOrdinaryScope(
            $sifDb, $legacyDb, $ids,
            function (\Closure $checkpoint) use ($sifDb,$legacyDb,$ids,$movementDate,$uuidInvoice,$uuidPayment): array {
                $this->assertInvoiceScope($sifDb,$uuidInvoice,$ids);
                $this->syncPackWhileHeld($sifDb,$legacyDb,$ids,$movementDate,$uuidInvoice,$uuidPayment,$checkpoint);
                return [];
            }
        );
    }

    private function syncPackWhileHeld(
        \PDO $sifDb, \PDO $legacyDb, array $ids, string $movementDate,
        string $uuidInvoice, string $uuidPayment, \Closure $checkpoint
    ): void {
        if (count($ids) < 2 || !$legacyDb->beginTransaction()) {
            throw SifException::conflict('PACK legacy projection needs two enrollments and a WEB transaction');
        }
        try {
            $states = [];
            foreach ($ids as $idInsc) {
                $row = $this->repository->packPaymentState($legacyDb, $idInsc);
                if (!is_array($row) || (int) $row['IDPAG'] <= 0) {
                    throw SifException::conflict('PACK WEB enrollment no longer exists or changed group');
                }
                $states[$idInsc] = $row;
            }
            // Crucially AFTER acquiring all WEB locks. The returned amounts
            // are sourced from SIF payment allocations and original fund lots.
            $verified = (new LegacyPackLedgerProjectionGuard())->verify(
                $sifDb, $uuidInvoice, $uuidPayment, $ids
            );
            foreach ($states as $idInsc => $row) {
                $target = $verified['paid_by_enrollment'][$idInsc] ?? null;
                $current = $this->toCents((string) $row['PAGAMENT']);
                $due = $this->toCents((string) $row['A_PAGAR']);
                if ((int) $row['IDPAG'] !== $verified['idpag']
                    || !is_int($target) || $target !== $due
                    || $due <= 0 || $current < 0 || $current > $target) {
                    throw SifException::conflict('PACK WEB enrollment differs from original verified SIF funds');
                }
                if ($current < $target) {
                    $this->repository->syncVerifiedPackTarget(
                        $legacyDb, $idInsc, $this->amount($target), $movementDate
                    );
                }
            }
            $checkpoint();
            if (!$legacyDb->commit()) {
                throw SifException::conflict('PACK WEB projection commit failed');
            }
            $checkpoint();
        } catch (\Throwable $e) {
            if ($legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $e;
        }
    }

    /** The worker's immutable invoice relation set must match the locked
     * scope exactly. Include line sources (recipient/pack) as well as origins. */
    private function assertInvoiceScope(\PDO $sifDb,string $invoice,array $ids):void
    {
        if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()) return;
        $stmt=$sifDb->prepare("SELECT SOURCE_ID FROM fact_rels
            WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN'
            UNION SELECT SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO'");
        if (!$stmt || !$stmt->execute([$invoice,$invoice]))
            throw SifException::unavailable('Legacy projection invoice scope unavailable');
        $actual=[];
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $raw) {
            if ((!is_int($raw)&&!is_string($raw)) || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw)
                || (int)$raw>2147483647)
                throw SifException::conflict('Invalid immutable invoice enrollment source');
            $actual[(int)$raw]=(int)$raw;
        }
        ksort($actual,SORT_NUMERIC);
        if (array_values($actual)!==$ids)
            throw SifException::conflict('Legacy projection scope differs from immutable invoice');
    }

    /** @return list<int> */
    private function enrollmentIds(array $relations): array
    {
        $ids = [];
        foreach ($relations as $relation) {
            if (!is_array($relation) || strtoupper(trim((string) ($relation['source_type'] ?? ''))) !== 'INSCRIPCIO') {
                continue;
            }
            $raw=$relation['source_id']??null;
            if (SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
                && ((!is_int($raw)&&!is_string($raw)) || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw)
                    || (int)$raw>2147483647))
                throw SifException::conflict('Invalid legacy enrollment relation');
            $id = (int) ($raw ?? 0);
            if ($id <= 0 || isset($ids[$id])) {
                throw SifException::conflict('Duplicate or invalid legacy enrollment relation');
            }
            $ids[$id] = $id;
        }
        ksort($ids, SORT_NUMERIC);
        if (!$ids) {
            throw SifException::conflict('Legacy payment projection requires enrollment relations');
        }
        return array_values($ids);
    }

    public function syncAfterSifSuccess(
        \PDO $legacyDb,
        array $relations,
        string $uuidFactura,
        string $numVisible,
        string $estatCobrament,
        ?\PDO $sifDb = null,
        ?string $uuidPayment = null
    ): ?array {
        // Opt-in versioned projection for explicit CLI consumers. The
        // legacy 5-argument call remains unchanged while UC047 is OFF.
        if ($sifDb !== null) {
            return (new LegacySummaryRecoveryService(
                new LegacySyncPostCommitVerifier($this->repository)
            ))->project(
                $sifDb, $legacyDb, $relations, $uuidFactura,
                $numVisible, $estatCobrament, $uuidPayment
            );
        }
        if (getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1' || Cur010ProjectionScope::requested()) {
            throw SifException::conflict('UC-047 summary requires committed SIF context');
        }
        foreach ($relations as $relation) {
            $sourceType = strtoupper(trim((string) ($relation['source_type'] ?? '')));
            if (!isset($relation['source_id'])) {
                continue;
            }

            if ($sourceType === 'REGAL') {
                $this->repository->syncGiftSummary(
                    $legacyDb,
                    (int) $relation['source_id'],
                    $uuidFactura,
                    $numVisible,
                    $estatCobrament
                );
                continue;
            }

            if ($sourceType !== 'INSCRIPCIO') {
                continue;
            }

            $facturaRelacionada = isset($relation['factura_relacionada'])
                ? (int) $relation['factura_relacionada']
                : null;

            $this->repository->syncInscripcioSummary(
                $legacyDb,
                (int) $relation['source_id'],
                $facturaRelacionada,
                $uuidFactura,
                $numVisible,
                $estatCobrament
            );
        }
        return null;
    }

    /** Restricted transitional legacy lane: reuse the existing non-versioned
     * WEB verification, without opening the UC047 journal or SIF writer. */
    public function syncLegacyVerified(
        \Prisma\Sif\Database\RedsysSharedWebSession $web,
        array $relations, string $invoice, string $number, string $state
    ): array {
        if (!$web->isLegacySummarySession()) {
            throw SifException::conflict('Invalid legacy summary session');
        }
        return (new LegacySyncPostCommitVerifier($this->repository))
            ->sync($web, $relations, $invoice, $number, $state);
    }

    /** All allocated invoices of an already committed receipt, including shared receipts. */
    public function refreshPaymentSummaries(\PDO $sifDb, \PDO $legacyDb, string $payment): array
    {
        if ($sifDb->inTransaction() || $legacyDb->inTransaction() || $sifDb === $legacyDb) {
            throw SifException::conflict('UC-047 receipt summaries require separate postcommit sessions');
        }
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $payment)) {
            throw SifException::validation('Invalid UC-047 confirmed receipt identity');
        }
        $statement = $sifDb->prepare("SELECT DISTINCT pa.UUID_FACTURA FROM payment_allocation pa
            INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
            WHERE pa.UUID_PAYMENT = ? AND pt.ESTAT = 'CONFIRMED' ORDER BY pa.UUID_FACTURA");
        if ($statement === false || !$statement->execute([$payment])) {
            throw SifException::unavailable('UC-047 receipt allocation source unavailable');
        }
        $invoices = $statement->fetchAll(\PDO::FETCH_COLUMN);
        if ($invoices === []) throw SifException::conflict('UC-047 receipt has no confirmed invoice allocations');
        $service = new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier($this->repository));
        $results = [];
        foreach ($invoices as $invoice) $results[] = $service->refresh($sifDb, $legacyDb, (string) $invoice, $payment);
        return ['status' => 'VERIFIED', 'uuid_payment' => $payment, 'invoices' => $results];
    }

    private function toCents(string $amount): int
    {
        $normalized = trim(str_replace(',', '.', $amount));
        if (!preg_match('/^-?\\d{1,10}(?:\\.\\d{1,2})?$/D', $normalized)) {
            throw SifException::validation('Invalid money amount');
        }

        $negative = str_starts_with($normalized, '-');
        if ($negative) {
            $normalized = substr($normalized, 1);
        }

        [$euros, $decimals] = array_pad(explode('.', $normalized, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');

        return $negative ? -$cents : $cents;
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
