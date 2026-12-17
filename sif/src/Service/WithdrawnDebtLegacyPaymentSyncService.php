<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Post-commit SIF -> WEB projection for a withdrawn course. Never changes
 * academic status, withdrawal date, original course or fiscal documents.
 */
final class WithdrawnDebtLegacyPaymentSyncService
{
    public function sync(
        \PDO $sifDb, \PDO $webDb, int $idInsc, int $idpag,
        string $uuidInvoice, string $uuidPayment, string $amount
    ): array {
        if ($idInsc <= 0 || $idpag <= 0 || trim($uuidInvoice) === ''
            || trim($uuidPayment) === '' || $this->cents($amount) <= 0
        ) {
            throw SifException::validation('Invalid withdrawn course WEB projection scope');
        }
        return (new TransitionalLegacyFamilyProjectionBoundary())->run(
            $sifDb, $webDb, [$idInsc],
            fn (bool $fenced): array => $this->syncLocked(
                $sifDb, $webDb, $idInsc, $idpag, $uuidInvoice, $uuidPayment, $amount, $fenced
            )
        );
    }

    private function syncLocked(
        \PDO $sifDb, \PDO $webDb, int $idInsc, int $idpag,
        string $uuidInvoice, string $uuidPayment, string $amount, bool $fenced
    ): array {
        // This projection is only for an unchanged original course F1.
        // Rectified, cancelled or multi-source fiscal families require review.
        $invoiceStmt = $sifDb->prepare(
            "SELECT f.TOTAL, f.TIPUS_SERIE, f.TIPUS_FACTURA, f.ESTAT_FACTURA
             FROM factura f
             WHERE f.UUID_FACTURA = ?"
        );
        $invoiceStmt->execute([$uuidInvoice]);
        $invoice = $invoiceStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice)
            || (string) $invoice['TIPUS_SERIE'] !== 'A'
            || (string) $invoice['TIPUS_FACTURA'] !== 'F1'
            || (string) $invoice['ESTAT_FACTURA'] !== 'ISSUED'
        ) {
            throw SifException::conflict('Withdrawn course projection requires an unchanged issued original F1');
        }
        $rectifications = $sifDb->prepare(
            'SELECT 1 FROM factura_rectificacio
             WHERE UUID_FACTURA_RECTIFICATIVA = ?
                OR UUID_FACTURA_RECTIFICADA = ? LIMIT 1'
        );
        $rectifications->execute([$uuidInvoice, $uuidInvoice]);
        if ($rectifications->fetchColumn() !== false) {
            throw SifException::conflict('Rectified withdrawn course needs full fiscal-family reconciliation');
        }
        $origin = $sifDb->prepare(
            "SELECT 1 FROM fact_rels
             WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'INSCRIPCIO'
               AND SOURCE_ID = ? AND RELATION_TYPE = 'ORIGIN' LIMIT 1"
        );
        $origin->execute([$uuidInvoice, $idInsc]);
        if ($origin->fetchColumn() === false) {
            throw SifException::conflict('Withdrawn-course invoice has no verified original enrollment');
        }

        if ($fenced) {
            // Validate every original enrollment relation, not merely the
            // existence of the requested one in a possibly shared invoice.
            $scope = $sifDb->prepare("SELECT SOURCE_ID FROM fact_rels
                WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'INSCRIPCIO'
                  AND RELATION_TYPE = 'ORIGIN' ORDER BY SOURCE_ID LIMIT 2");
            if (!$scope || !$scope->execute([$uuidInvoice])) {
                throw SifException::conflict('Withdrawn-course fiscal scope unavailable');
            }
            (new TransitionalLegacyFamilyProjectionBoundary())->assertExactIds(
                $scope->fetchAll(\PDO::FETCH_COLUMN), [$idInsc]
            );
        }

        $receipt = $sifDb->prepare(
            "SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, ESTAT, IMPORT, IDPAG
             FROM payment_transaction WHERE UUID_PAYMENT = ?"
        );
        $receipt->execute([$uuidPayment]);
        $newPayment = $receipt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($newPayment)
            || (string) $newPayment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || (string) $newPayment['METODE'] !== 'REDSYS'
            || (string) $newPayment['ESTAT'] !== 'CONFIRMED'
            || (int) $newPayment['IDPAG'] !== $idpag
            || $this->cents($newPayment['IMPORT']) !== $this->cents($amount)
        ) {
            throw SifException::conflict('Withdrawn course sync lacks original confirmed Redsys payment');
        }

        $stmt = $sifDb->prepare(
            "SELECT p.UUID_PAYMENT, p.IMPORT, p.TIPUS_MOVIMENT, p.ESTAT,
                    pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT
             FROM payment_transaction p
             LEFT JOIN payment_allocation pa ON pa.UUID_PAYMENT = p.UUID_PAYMENT
             WHERE p.IDPAG = ? ORDER BY p.ID, pa.ID"
        );
        $stmt->execute([$idpag]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) {
            throw SifException::conflict('Withdrawn-course SIF payment group is empty');
        }
        $totals = [];
        $allocations = [];
        foreach ($rows as $row) {
            $payment = trim((string) ($row['UUID_PAYMENT'] ?? ''));
            if ($payment === '' || (string) $row['ESTAT'] !== 'CONFIRMED'
                || (string) $row['TIPUS_MOVIMENT'] !== 'CHARGE'
                || (string) ($row['UUID_FACTURA'] ?? '') !== $uuidInvoice
            ) {
                throw SifException::conflict('Withdrawn course group has unverified economic movement');
            }
            $total = $this->cents($row['IMPORT']);
            if (isset($totals[$payment]) && $totals[$payment] !== $total) {
                throw SifException::conflict('Payment gross differs across allocations');
            }
            $totals[$payment] = $total;
            $allocations[$payment] = ($allocations[$payment] ?? 0)
                + $this->cents($row['IMPORT_ASSIGNAT']);
        }
        foreach ($totals as $uuid => $total) {
            if (($allocations[$uuid] ?? -1) !== $total) {
                throw SifException::conflict('Withdrawn course invoice allocations are incomplete');
            }
        }

        $stmt = $sifDb->prepare(
            "SELECT UUID_PAYMENT, MOVEMENT_TYPE, UUID_FACTURA,
                    ID_INSC_DESTI, ID_INSC_ORIGEN, IMPORT
             FROM enrollment_fund_movement
             WHERE ID_INSC_DESTI = ? OR ID_INSC_ORIGEN = ?"
        );
        $stmt->execute([$idInsc, $idInsc]);
        $lots = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $movement) {
            $payment = (string) ($movement['UUID_PAYMENT'] ?? '');
            if ((string) $movement['MOVEMENT_TYPE'] !== 'EXTERNAL_ALLOCATION'
                || (string) $movement['UUID_FACTURA'] !== $uuidInvoice
                || (int) $movement['ID_INSC_DESTI'] !== $idInsc
                || $movement['ID_INSC_ORIGEN'] !== null
                || !isset($totals[$payment])
            ) {
                throw SifException::conflict('Withdrawn course fund lots need reconciliation');
            }
            $lots[$payment] = ($lots[$payment] ?? 0) + $this->cents($movement['IMPORT']);
        }
        ksort($lots);
        ksort($totals);
        if ($lots !== $totals) {
            throw SifException::conflict('Withdrawn course fund lots do not match charges');
        }

        $newCents = $this->cents($amount);
        $allCents = array_sum($totals);
        if ($fenced) {
            if (($totals[$uuidPayment] ?? null) !== $newCents) {
                throw SifException::conflict('Withdrawn-course callback receipt is not attributed to the original enrollment');
            }
            (new TransitionalLegacyFamilyProjectionBoundary())->assertEnrollmentLedger($sifDb, $idInsc, $allCents);
        }
        if ($allCents <= 0 || $allCents > $this->cents($invoice['TOTAL'])) {
            throw SifException::conflict('Projected withdrawn-course charges exceed original F1 net total');
        }
        $previousCents = $allCents - $newCents;
        if ($previousCents < 0) {
            throw SifException::conflict('Withdrawn course prior charge total is negative');
        }
        $begun = $webDb->beginTransaction();
        if ($fenced && (!$begun || !$webDb->inTransaction())) {
            throw SifException::conflict('Withdrawn-course WEB transaction unavailable');
        }
        try {
            if ($fenced) {
                $scope = TransitionalEnrollmentCommercialEvidence::lockedIndividual($webDb, $idInsc);
                if ($scope['idpag'] !== $idpag) throw SifException::conflict('Withdrawn-course payment identity changed');
            }
            $stmt = $webDb->prepare(
                'SELECT IDPAG, DATA_BAIXA, PAGAMENT
                 FROM inscripcions WHERE ID = ? FOR UPDATE'
            );
            $stmt->execute([$idInsc]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row) || (int) $row['IDPAG'] !== $idpag
                || trim((string) ($row['DATA_BAIXA'] ?? '')) === ''
            ) {
                throw SifException::conflict('Original course withdrawal no longer matches WEB');
            }
            $webPaid = $this->cents($row['PAGAMENT'] ?? '0.00');
            if ($webPaid !== $previousCents && $webPaid !== $allCents) {
                throw SifException::conflict('Original WEB paid projection is not reconciled');
            }
            if ($webPaid !== $allCents) {
                $update = $webDb->prepare(
                    'UPDATE inscripcions SET PAGAMENT = ? WHERE ID = ? AND IDPAG = ?'
                );
                $updated = $update->execute([$this->money($allCents), $idInsc, $idpag]);
                if (($fenced && !$updated) || $update->rowCount() !== 1) {
                    throw SifException::conflict('Original course WEB paid projection was not updated');
                }
            }
            if ($fenced) {
                // Check the money and original withdrawal date on replay as
                // well as fresh updates; do not activate or alter academics.
                $stmt->execute([$idInsc]);
                $actual = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($actual) || (int) $actual['IDPAG'] !== $idpag
                    || $actual['DATA_BAIXA'] !== $row['DATA_BAIXA']
                    || $this->cents($actual['PAGAMENT'] ?? null) !== $allCents
                    || !$sifDb->inTransaction()) {
                    throw SifException::conflict('Withdrawn-course WEB monetary postcondition failed');
                }
                $after = TransitionalEnrollmentCommercialEvidence::lockedIndividual($webDb, $idInsc);
                if ($after['state'] !== $scope['state'] || $after['idpag'] !== $idpag
                    || $after['price_cents'] !== $scope['price_cents'] || $after['payment_cents'] !== $allCents) {
                    throw SifException::conflict('Withdrawn-course WEB academic or economic state changed');
                }
            }
            $committed = $webDb->commit();
            if ($fenced && (!$committed || $webDb->inTransaction())) {
                throw SifException::conflict('Withdrawn-course WEB commit uncertain; recover original receipt');
            }
            return [
                'ok' => true, 'id_insc' => $idInsc,
                'projected_payment' => $this->money($allCents),
                'academic_status_unchanged' => true,
                'idempotency_reused' => $webPaid === $allCents,
            ];
        } catch (\Throwable $error) {
            if ($webDb->inTransaction()) {
                $webDb->rollBack();
            }
            throw $error;
        }
    }

    private function cents(mixed $raw): int
    {
        $value = (string) $raw;
        if (!preg_match('/^\d{1,10}\.\d{2}$/D', $value)) {
            throw SifException::conflict('Invalid course money precision');
        }
        [$euros, $decimals] = explode('.', $value, 2);
        return (int) $euros * 100 + (int) $decimals;
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100)
            . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
