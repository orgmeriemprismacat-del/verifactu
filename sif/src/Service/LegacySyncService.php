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
        $this->withTransitionalFamilyFence($sifDb, $legacyDb, $ids,
            function (bool $fenced) use ($sifDb, $legacyDb, $ids, $movementDate, $idpag, $uuidInvoice): void {
                $this->syncGroupLocked($sifDb, $legacyDb, $ids, $movementDate, $idpag, $uuidInvoice, $fenced);
            });
    }

    private function syncGroupLocked(
        \PDO $sifDb, \PDO $legacyDb, array $ids, string $movementDate,
        int $idpag, string $uuidInvoice, bool $fenced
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

            if ($fenced) {
                $this->assertLockedFamily($legacyDb, $idpag, 'G', $ids);
                // The old invoice-wide distribution cannot authorize a
                // different family with the same aggregate contract amount.
                $scope = $sifDb->prepare("SELECT DISTINCT SOURCE_ID FROM factura_linia
                    WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'INSCRIPCIO' ORDER BY SOURCE_ID LIMIT 201");
                if (!$scope || !$scope->execute([$uuidInvoice])) {
                    throw SifException::conflict('GROUP invoice enrollment scope unavailable');
                }
                $this->assertExactIds($scope->fetchAll(\PDO::FETCH_COLUMN), $ids);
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
                if ($fenced) $this->assertEnrollmentLedger($sifDb, $idInsc, $target);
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
                $this->repository->activatePaidGroupMorosos($legacyDb, $idpag, $fenced ? $ids : null);
            }
            if ($fenced && !$sifDb->inTransaction()) {
                throw SifException::conflict('GROUP SIF fence lost before WEB commit');
            }
            if (!$legacyDb->commit() || ($fenced && $legacyDb->inTransaction())) {
                throw SifException::conflict('GROUP WEB projection commit failed');
            }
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
        if (count($ids) < 2) throw SifException::conflict('PACK legacy projection needs two enrollments and a WEB transaction');
        $this->withTransitionalFamilyFence($sifDb, $legacyDb, $ids,
            function (bool $fenced) use ($sifDb, $legacyDb, $ids, $movementDate, $uuidInvoice, $uuidPayment): void {
                $this->syncPackLocked($sifDb, $legacyDb, $ids, $movementDate, $uuidInvoice, $uuidPayment, $fenced);
            });
    }

    private function syncPackLocked(
        \PDO $sifDb, \PDO $legacyDb, array $ids, string $movementDate,
        string $uuidInvoice, string $uuidPayment, bool $fenced
    ): void {
        if (!$legacyDb->beginTransaction()) {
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
                $sifDb, $uuidInvoice, $uuidPayment, $ids, $fenced
            );
            if ($fenced) $this->assertLockedFamily($legacyDb, $verified['idpag'], 'P', $ids);
            foreach ($states as $idInsc => $row) {
                $target = $verified['paid_by_enrollment'][$idInsc] ?? null;
                $current = $this->toCents((string) $row['PAGAMENT']);
                $due = $this->toCents((string) $row['A_PAGAR']);
                if ((int) $row['IDPAG'] !== $verified['idpag']
                    || !is_int($target) || $target !== $due
                    || $due <= 0 || $current < 0 || $current > $target) {
                    throw SifException::conflict('PACK WEB enrollment differs from original verified SIF funds');
                }
                if ($fenced) $this->assertEnrollmentLedger($sifDb, $idInsc, $target);
                if ($current < $target) {
                    $this->repository->syncVerifiedPackTarget(
                        $legacyDb, $idInsc, $this->amount($target), $movementDate
                    );
                }
            }
            if ($fenced && !$sifDb->inTransaction()) {
                throw SifException::conflict('PACK SIF fence lost before WEB commit');
            }
            if (!$legacyDb->commit() || ($fenced && $legacyDb->inTransaction())) {
                throw SifException::conflict('PACK WEB projection commit failed');
            }
        } catch (\Throwable $e) {
            if ($legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $e;
        }
    }

    /** Existing advisory/FLOW locks, held until the owned WEB commit. QA only. */
    private function withTransitionalFamilyFence(\PDO $sif, \PDO $web, array $ids, callable $project): void
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY') !== '1') {
            $project(false);
            return;
        }
        if ($sif === $web || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || !class_exists(TransitionalEnrollmentPaymentProjection::class)
            || count($ids) > 200) {
            throw SifException::conflict('Shared family projection requires bounded fresh sessions');
        }
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1 || $id > 2147483647) {
                throw SifException::conflict('Invalid shared family enrollment');
            }
        }
        $locks = [];
        try {
            foreach ($ids as $id) {
                $name = 'SIF.CURS.' . substr(hash('sha256', (string) $id), 0, 40);
                $lock = $sif->prepare('SELECT GET_LOCK(?, 10)');
                if (!$lock || !$lock->execute([$name]) || (string) $lock->fetchColumn() !== '1') {
                    throw SifException::conflict('Shared family projection advisory lock unavailable');
                }
                $locks[] = $name;
            }
            if ($sif->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED') === false
                || !$sif->beginTransaction() || !$sif->inTransaction()) {
                throw SifException::conflict('Shared family SIF transaction unavailable');
            }
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif, $ids);
            $engine = $web->prepare("SELECT ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'");
            if (!$engine || !$engine->execute()) throw SifException::conflict('Transactional WEB required');
            $rows = $engine->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || strtoupper((string) ($rows[0]['ENGINE'] ?? '')) !== 'INNODB') {
                throw SifException::conflict('Transactional WEB required');
            }
            $project(true);
            if ($web->inTransaction() || !$sif->inTransaction() || !$sif->commit() || $sif->inTransaction()) {
                throw SifException::conflict('Shared family projection completion uncertain; recover original receipt');
            }
        } catch (\Throwable $error) {
            try {
                if ($web->inTransaction()) $web->rollBack();
            } finally {
                if ($sif->inTransaction()) $sif->rollBack();
            }
            throw $error;
        } finally {
            $failed = false;
            foreach (array_reverse($locks) as $name) {
                try {
                    $unlock = $sif->prepare('SELECT RELEASE_LOCK(?)');
                    if (!$unlock || !$unlock->execute([$name]) || (string) $unlock->fetchColumn() !== '1') $failed = true;
                } catch (\Throwable) { $failed = true; }
            }
            if ($failed) throw SifException::conflict('Shared family lock release uncertain; recover original receipt');
        }
    }

    /** Reject a sibling outside the locked family rather than activating it. */
    private function assertLockedFamily(\PDO $web, int $idpag, string $type, array $ids): void
    {
        $q = $web->prepare('SELECT ID, TIPUS_INSC FROM inscripcions
            WHERE IDPAG = ? ORDER BY ID LIMIT 201 FOR UPDATE');
        if (!$q || !$q->execute([$idpag])) throw SifException::conflict('Shared WEB family unavailable');
        $found = [];
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (($row['TIPUS_INSC'] ?? null) !== $type) throw SifException::conflict('Mixed shared WEB family');
            $found[] = $row['ID'] ?? null;
        }
        $this->assertExactIds($found, $ids);
    }

    private function assertExactIds(array $found, array $ids): void
    {
        $actual = [];
        foreach ($found as $raw) {
            if ((!is_int($raw) && !is_string($raw)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $raw)
                || (int) $raw > 2147483647) throw SifException::conflict('Invalid shared family identity');
            $actual[] = (int) $raw;
        }
        sort($actual, SORT_NUMERIC);
        if ($actual !== $ids) throw SifException::conflict('Shared family scope differs from locked enrollments');
    }

    private function assertEnrollmentLedger(\PDO $sif, int $id, int $target): void
    {
        $repo = new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator());
        if ($this->toCents($repo->availableAmountForInscription($sif, $id, true)) !== $target) {
            throw SifException::conflict('Shared payment target differs from enrollment ledger; review original receipt');
        }
    }

    /** @return list<int> */
    private function enrollmentIds(array $relations): array
    {
        $ids = [];
        foreach ($relations as $relation) {
            if (!is_array($relation) || strtoupper(trim((string) ($relation['source_type'] ?? ''))) !== 'INSCRIPCIO') {
                continue;
            }
            $raw = $relation['source_id'] ?? null;
            if (getenv('SIF_ENV') === 'development'
                && getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY') === '1'
                && ((!is_int($raw) && !is_string($raw)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $raw)
                    || (int) $raw > 2147483647)) {
                throw SifException::conflict('Invalid transitional enrollment relation identity');
            }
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
        if (getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1') {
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
