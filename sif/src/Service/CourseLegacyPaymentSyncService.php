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
        string $expectedVariant = 'CURS',
        string $uuidPayment = ''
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
            return $this->syncWhileLocked(
                $sifDb, $legacyDb, $idpag, $idInsc, $uuidFactura, $numVisible, $expectedVariant, $uuidPayment
            );
        } finally {
            // Advisory locks are connection scoped, not transaction scoped.
            // Failure to release must fail closed so the callback is retried.
            $unlock = $sifDb->prepare('SELECT RELEASE_LOCK(?)');
            $unlock->execute([$lockName]);
            if ((int) $unlock->fetchColumn() !== 1) {
                throw new \RuntimeException('Course legacy projection lock release failed; retry original callback');
            }
        }
    }

    private function syncWhileLocked(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $idpag,
        int $idInsc,
        string $uuidFactura,
        string $numVisible,
        string $expectedVariant,
        string $uuidPayment
    ): array {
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
        if (!$legacyDb->beginTransaction()) {
            throw SifException::conflict('Course WEB projection could not start WEB transaction');
        }

        try {
            // Serialize ALL workers for the same WEB enrollment before
            // querying the authoritative SIF ledger. Reading SIF first would
            // allow an older worker to overwrite a newer projection.
            $legacy = $legacyDb->prepare(
                'SELECT A_PAGAR, PAGAMENT, FRACCIO, `INSC CURS`, TIPUS_INSC, FACTURA_RELACIONADA
                 FROM inscripcions WHERE ID = ? AND IDPAG = ? FOR UPDATE'
            );
            $legacy->execute([$idInsc, $idpag]);
            $row = $legacy->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw SifException::conflict('Legacy inscription not found during SIF payment sync');
            }

            if (!in_array($expectedVariant, ['CURS', 'TALLER'], true)
                || ($expectedVariant === 'TALLER') !== ((string) ($row['TIPUS_INSC'] ?? '') === 'T')) {
                throw SifException::conflict('SIF checkout variant differs from locked WEB enrollment');
            }

            $contractTotalCents = $this->signedCents($row['A_PAGAR'] ?? 0, 'legacy contract total');
            if ($contractTotalCents <= 0) {
                throw SifException::conflict('Legacy inscription has invalid contract total');
            }

            // Read AFTER obtaining the WEB row lock. The sum deliberately
            // includes refunds and compensation: MAX(old, new) would break
            // legitimate adjustments. Never use browser/PAGAMENT as source.
            $stmt = $sifDb->prepare(
                "SELECT COALESCE(SUM(CASE
                    WHEN TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION') THEN IMPORT
                    WHEN TIPUS_MOVIMENT = 'REFUND' THEN -IMPORT
                    ELSE 0 END), 0)
                 FROM payment_transaction
                 WHERE IDPAG = ? AND ESTAT = 'CONFIRMED'"
            );
            $stmt->execute([$idpag]);
            $confirmedRaw = $stmt->fetchColumn();
            $confirmedCents = max(0, $this->signedCents($confirmedRaw, 'confirmed payment total'));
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

            $workshopProjection = null;
            if ($expectedVariant === 'TALLER') {
                // This is a second, idempotent WEB write in the SAME locked
                // WEB transaction, after confirmed SIF F1 + allocation.
                // On failure the WEB transaction rolls back and the Redsys
                // worker retries the same original DS_ORDER.
                $rawGroup = $row['FACTURA_RELACIONADA'] ?? null;
                $group = $rawGroup === null || $rawGroup === '' ? null : (int) $rawGroup;
                $workshopProjection = (new TallerWebFiscalProjectionService())->project(
                    $sifDb, $legacyDb, $idInsc, $idpag,
                    $uuidFactura, $uuidPayment, $group
                );
            }

            if (!$legacyDb->commit()) {
                throw SifException::conflict('Course WEB projection could not commit WEB transaction');
            }

            return [
                'idpag' => $idpag,
                'id_insc' => $idInsc,
                'confirmed_amount' => $confirmed,
                'projected_payment' => $projected,
                'status' => $paid ? 'PAID' : 'PARTIALLY_PAID',
                'workshop_fiscal_projection' => $workshopProjection,
            ];
        } catch (\Throwable $error) {
            if ($legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $error;
        }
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
