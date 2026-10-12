<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Idempotent post-commit projection for a withdrawn course.
 *
 * Does NOT change DATA_BAIXA, INSC CURS, the original course code,
 * fiscal records, or the payer identity. Replays recompute SIF truth.
 */
final class WithdrawnDebtLegacyProjectionService
{
    public function sync(
        \PDO $sifDb, \PDO $legacyDb, string $uuidInvoice,
        string $uuidPayment, int $idInsc, int $idpag
    ): array {
        if ($idInsc < 1 || $idpag < 1
            || preg_match('/^[0-9a-f-]{36}$/iD', $uuidInvoice) !== 1
            || preg_match('/^[0-9a-f-]{36}$/iD', $uuidPayment) !== 1
        ) {
            throw SifException::validation('Invalid withdrawn-course projection identity');
        }
        $stmt = $sifDb->prepare(
            'SELECT UUID_FACTURA, TOTAL, ESTAT_FACTURA, TIPUS_FACTURA, TIPUS_SERIE
             FROM factura WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$uuidInvoice]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice)
            || (string) $invoice['ESTAT_FACTURA'] !== 'ISSUED'
            || (string) $invoice['TIPUS_FACTURA'] !== 'F1'
            || (string) $invoice['TIPUS_SERIE'] !== 'A'
        ) {
            throw SifException::conflict('Withdrawn-course projection requires an issued original invoice');
        }

        $receipt = $sifDb->prepare(
            'SELECT UUID_PAYMENT, IMPORT, TIPUS_MOVIMENT, METODE, ESTAT,
                    IDPAG, DS_ORDER
             FROM payment_transaction WHERE UUID_PAYMENT = ?'
        );
        $receipt->execute([$uuidPayment]);
        $bank = $receipt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($bank)
            || (string) $bank['TIPUS_MOVIMENT'] !== 'CHARGE'
            || (string) $bank['METODE'] !== 'REDSYS'
            || (string) $bank['ESTAT'] !== 'CONFIRMED'
            || (int) $bank['IDPAG'] !== $idpag
            || trim((string) ($bank['DS_ORDER'] ?? '')) === ''
        ) {
            throw SifException::conflict('Withdrawn-course projection has no confirmed bank receipt');
        }

        $stmt = $sifDb->prepare(
            'SELECT pa.IMPORT_ASSIGNAT, pa.UUID_FACTURA
             FROM payment_allocation pa WHERE pa.UUID_PAYMENT = ?'
        );
        $stmt->execute([$uuidPayment]);
        $alloc = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($alloc) !== 1
            || (string) $alloc[0]['UUID_FACTURA'] !== $uuidInvoice
            || $this->cents($alloc[0]['IMPORT_ASSIGNAT']) !== $this->cents($bank['IMPORT'])
        ) {
            throw SifException::conflict('Withdrawn-course bank receipt is not allocated to its original invoice');
        }

        $funds = $sifDb->prepare(
            "SELECT UUID_FACTURA, ID_INSC_DESTI, IMPORT, MOVEMENT_TYPE
             FROM enrollment_fund_movement
             WHERE UUID_PAYMENT = ?"
        );
        $funds->execute([$uuidPayment]);
        $lots = $funds->fetchAll(\PDO::FETCH_ASSOC);
        if (count($lots) !== 1
            || (string) $lots[0]['MOVEMENT_TYPE'] !== 'EXTERNAL_ALLOCATION'
            || (int) $lots[0]['ID_INSC_DESTI'] !== $idInsc
            || (string) $lots[0]['UUID_FACTURA'] !== $uuidInvoice
            || $this->cents($lots[0]['IMPORT']) !== $this->cents($bank['IMPORT'])
        ) {
            throw SifException::conflict('Withdrawn-course ledger fund lot differs from bank allocation');
        }

        $stmt = $sifDb->prepare(
            "SELECT pt.TIPUS_MOVIMENT, pt.ESTAT, pa.IMPORT_ASSIGNAT,
                    pa.UUID_PAYMENT, pt.IMPORT AS PAYMENT_IMPORT
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?"
        );
        $stmt->execute([$uuidInvoice]);
        $receipts = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $paid = 0;
        foreach ($receipts as $row) {
            if ((string) $row['ESTAT'] !== 'CONFIRMED'
                || (string) $row['TIPUS_MOVIMENT'] !== 'CHARGE'
            ) {
                throw SifException::conflict('Withdrawn-course projection has a transformed receipt requiring review');
            }
            $paid += $this->cents($row['IMPORT_ASSIGNAT']);
        }
        $invoiceTotal = $this->cents($invoice['TOTAL']);
        if ($paid <= 0 || $paid > $invoiceTotal) {
            throw SifException::conflict('Withdrawn-course projection would overpay the original invoice');
        }

        // A legacy DB transaction is independent of SIF. A failure here
        // is retryable after the committed SIF receipt; never issue another
        // CHARGE/F1. Lock the withdrawn source row and compare exact cents.
        $ownsTx = !$legacyDb->inTransaction();
        if ($ownsTx) {
            $legacyDb->beginTransaction();
        }
        try {
            $stmt = $legacyDb->prepare(
                'SELECT ID, IDPAG, PAGAMENT, DATA_BAIXA
                 FROM inscripcions WHERE ID = ? FOR UPDATE'
            );
            $stmt->execute([$idInsc]);
            $original = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($original)
                || (int) $original['IDPAG'] !== $idpag
                || trim((string) ($original['DATA_BAIXA'] ?? '')) === ''
            ) {
                throw SifException::conflict('Original academic withdrawal has changed before projection');
            }
            $before = $this->cents($original['PAGAMENT']);
            if ($before > $paid) {
                throw SifException::conflict('WEB payment exceeds current reconciled SIF charges');
            }
            if ($before < $paid) {
                // A narrowly scoped update: do not mark academically active.
                $upd = $legacyDb->prepare(
                    'UPDATE inscripcions SET PAGAMENT = ?
                     WHERE ID = ? AND IDPAG = ? AND DATA_BAIXA IS NOT NULL'
                );
                $upd->execute([$this->money($paid), $idInsc, $idpag]);
                if ($upd->rowCount() !== 1) {
                    throw SifException::conflict('Withdrawn-course WEB projection was not applied');
                }
            }
            if ($ownsTx) {
                $legacyDb->commit();
            }
            return [
                'ok' => true,
                'read_only_academic_state' => true,
                'id_insc' => $idInsc,
                'idpag' => $idpag,
                'projected_paid' => $this->money($paid),
                'idempotency_reused' => $before === $paid,
            ];
        } catch (\Throwable $error) {
            if ($ownsTx && $legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $error;
        }
    }

    private function cents(mixed $value): int
    {
        $raw = (string) $value;
        if (preg_match('/^\d{1,10}\.\d{2}$/D', $raw) !== 1) {
            throw SifException::conflict('Ambiguous course payment precision');
        }
        [$whole, $fraction] = explode('.', $raw, 2);
        return (int) $whole * 100 + (int) $fraction;
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
