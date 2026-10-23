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
        string $numVisible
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
            $result = $this->syncWhileLocked(
                $sifDb, $legacyDb, $idpag, $idInsc, $uuidFactura, $numVisible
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
        string $numVisible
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

            if (!$legacyDb->commit()) {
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
