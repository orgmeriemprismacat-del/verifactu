<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ClaimPaymentLegacySyncService
{
    public function assertBaselineSynchronized(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $idInsc,
        int $idpag,
        string $uuidFactura
    ): array {
        $legacy = $this->legacyRow($legacyDb, $idInsc, $idpag);
        $legacyCents = $this->centsOrZero($legacy['PAGAMENT'] ?? null, 'legacy payment');
        $contractCents = $this->positiveCents(
            $legacy['A_PAGAR'] ?? null,
            'legacy contract total'
        );
        $invoiceTotalCents = $this->invoiceTotalCents($sifDb, $uuidFactura);
        if ($contractCents !== $invoiceTotalCents) {
            throw SifException::conflict(
                'Legacy contract total does not match SIF invoice total'
            );
        }

        $sifCents = $this->invoiceNetCents($sifDb, $uuidFactura);

        if ($legacyCents !== $sifCents) {
            throw SifException::conflict(
                'Legacy payment baseline does not match SIF invoice ledger'
            );
        }

        return [
            'legacy_payment' => $this->amount($legacyCents),
            'sif_payment' => $this->amount($sifCents),
            'synchronized' => true,
        ];
    }

    public function syncAfterSifSuccess(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $idInsc,
        int $idpag,
        string $uuidFactura,
        string $numVisible,
        string $expectedReceiptAmount
    ): array {
        $legacy = $this->legacyRow($legacyDb, $idInsc, $idpag, true);
        $legacyCents = $this->centsOrZero($legacy['PAGAMENT'] ?? null, 'legacy payment');
        $contractCents = $this->positiveCents(
            $legacy['A_PAGAR'] ?? null,
            'legacy contract total'
        );
        $invoiceTotalCents = $this->invoiceTotalCents($sifDb, $uuidFactura);
        if ($contractCents !== $invoiceTotalCents) {
            throw SifException::conflict(
                'Legacy contract total does not match SIF invoice total'
            );
        }

        $sifCents = $this->invoiceNetCents($sifDb, $uuidFactura);
        $receiptCents = $this->positiveCents(
            $expectedReceiptAmount,
            'claim payment receipt amount'
        );

        if ($sifCents > $contractCents) {
            throw SifException::conflict('SIF invoice ledger exceeds legacy contract total');
        }
        if ($legacyCents > $sifCents) {
            throw SifException::conflict('Legacy payment is ahead of SIF invoice ledger');
        }

        $delta = $sifCents - $legacyCents;
        if (
            $delta !== 0
            && !$this->isValidSifProjectionPoint(
                $sifDb,
                $uuidFactura,
                $legacyCents
            )
        ) {
            throw SifException::conflict(
                'Legacy payment does not match a valid SIF ledger projection point'
            );
        }

        $paid = $sifCents >= $contractCents;
        $status = $paid ? 'PAID' : 'PARTIALLY_PAID';
        $paymentDate = $paid
            ? $this->latestConfirmedPositiveMovementDate($sifDb, $uuidFactura)
            : null;
        $noteToken = 'SIF_CLAIM_PAYMENT ' . $uuidFactura . ' ' . $status;

        $update = $legacyDb->prepare(
            "UPDATE inscripcions
             SET PAGAMENT = ?,
                 `DATA PAG` = CASE
                     WHEN ? = 1 THEN COALESCE(NULLIF(`DATA PAG`, ''), ?)
                     ELSE `DATA PAG`
                 END,
                 `INSC CURS` = CASE
                     WHEN ? = 1 AND `INSC CURS` = 'M' THEN '1'
                     ELSE `INSC CURS`
                 END,
                 OBSERVACIONS = CASE
                    WHEN LOCATE(?, COALESCE(OBSERVACIONS, '')) > 0 THEN OBSERVACIONS
                    ELSE CONCAT(
                        COALESCE(OBSERVACIONS, ''),
                        '\n',
                        ?,
                        ' ',
                        ?
                    )
                 END
             WHERE ID = ? AND IDPAG = ?"
        );
        $update->execute([
            $this->amount($sifCents),
            $paid ? 1 : 0,
            $paymentDate,
            $paid ? 1 : 0,
            $noteToken,
            $noteToken,
            $numVisible,
            $idInsc,
            $idpag,
        ]);

        $updatedRows = $update->rowCount();
        if ($updatedRows > 1) {
            throw SifException::conflict(
                'Claim payment legacy sync updated more than one inscription'
            );
        }
        if ($delta !== 0 && $updatedRows !== 1) {
            throw SifException::conflict(
                'Claim payment legacy sync did not update the expected inscription'
            );
        }

        return [
            'idpag' => $idpag,
            'id_insc' => $idInsc,
            'previous_legacy_payment' => $this->amount($legacyCents),
            'projected_payment' => $this->amount($sifCents),
            'receipt_amount' => $this->amount($receiptCents),
            'status' => $status,
            'payment_date' => $paymentDate,
            'already_synchronized' => $delta === 0,
        ];
    }

    private function legacyRow(
        \PDO $legacyDb,
        int $idInsc,
        int $idpag,
        bool $forUpdate = false
    ): array {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw SifException::validation('Invalid claim payment legacy identity');
        }

        $sql = 'SELECT A_PAGAR, PAGAMENT, `INSC CURS`
                FROM inscripcions
                WHERE ID = ? AND IDPAG = ?
                LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $legacyDb->prepare($sql);
        $stmt->execute([$idInsc, $idpag]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            throw SifException::conflict(
                'Legacy inscription not found during claim payment sync'
            );
        }

        return $row;
    }

    private function isValidSifProjectionPoint(
        \PDO $sifDb,
        string $uuidFactura,
        int $legacyCents
    ): bool {
        if ($legacyCents === 0) {
            return true;
        }

        $stmt = $sifDb->prepare(
            "SELECT pt.ID, pt.TIPUS_MOVIMENT, SUM(pa.IMPORT_ASSIGNAT) AS IMPORT_ASSIGNAT
             FROM payment_allocation AS pa
             INNER JOIN payment_transaction AS pt
                ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
               AND pt.ESTAT = 'CONFIRMED'
               AND pt.TIPUS_MOVIMENT IN ('CHARGE', 'COMPENSATION', 'REFUND')
             GROUP BY pt.ID, pt.TIPUS_MOVIMENT
             ORDER BY pt.ID"
        );
        $stmt->execute([$uuidFactura]);

        $running = 0;
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $amount = $this->cents(
                $row['IMPORT_ASSIGNAT'] ?? 0,
                'SIF payment allocation'
            );
            $type = strtoupper(trim((string) ($row['TIPUS_MOVIMENT'] ?? '')));
            if ($type === 'REFUND') {
                $running -= $amount;
            } else {
                $running += $amount;
            }

            if (max(0, $running) === $legacyCents) {
                return true;
            }
        }

        return false;
    }

    private function latestConfirmedPositiveMovementDate(
        \PDO $sifDb,
        string $uuidFactura
    ): string {
        $stmt = $sifDb->prepare(
            "SELECT MAX(pt.DATA_MOVIMENT)
             FROM payment_allocation AS pa
             INNER JOIN payment_transaction AS pt
                ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
               AND pt.ESTAT = 'CONFIRMED'
               AND pt.TIPUS_MOVIMENT IN ('CHARGE', 'COMPENSATION')"
        );
        $stmt->execute([$uuidFactura]);
        $date = trim((string) $stmt->fetchColumn());

        if ($date === '') {
            throw SifException::conflict(
                'Paid claim invoice has no confirmed positive movement date'
            );
        }

        return $date;
    }

    private function invoiceTotalCents(\PDO $sifDb, string $uuidFactura): int
    {
        $stmt = $sifDb->prepare(
            'SELECT TOTAL FROM factura WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$uuidFactura]);
        $total = $stmt->fetchColumn();

        if ($total === false) {
            throw SifException::conflict(
                'SIF invoice not found during claim payment legacy sync'
            );
        }

        return $this->positiveCents($total, 'SIF invoice total');
    }

    private function invoiceNetCents(\PDO $sifDb, string $uuidFactura): int
    {
        $stmt = $sifDb->prepare(
            "SELECT COALESCE(SUM(
                CASE
                    WHEN pt.TIPUS_MOVIMENT IN ('CHARGE', 'COMPENSATION')
                        THEN pa.IMPORT_ASSIGNAT
                    WHEN pt.TIPUS_MOVIMENT = 'REFUND'
                        THEN -pa.IMPORT_ASSIGNAT
                    ELSE 0
                END
            ), 0)
             FROM payment_allocation AS pa
             INNER JOIN payment_transaction AS pt
                ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
               AND pt.ESTAT = 'CONFIRMED'"
        );
        $stmt->execute([$uuidFactura]);

        return max(0, $this->cents($stmt->fetchColumn(), 'SIF invoice payment total'));
    }

    private function centsOrZero(mixed $value, string $label): int
    {
        if ($value === null || trim((string) $value) === '') {
            return 0;
        }

        return $this->cents($value, $label);
    }

    private function positiveCents(mixed $value, string $label): int
    {
        $cents = $this->cents($value, $label);
        if ($cents <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return $cents;
    }

    private function cents(mixed $value, string $label): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid ' . $label);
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
