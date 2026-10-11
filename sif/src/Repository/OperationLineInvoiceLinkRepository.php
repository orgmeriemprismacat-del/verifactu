<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/**
 * Fiscal materialization of a commercial line can be split across invoices.
 *
 * A single 90.00 commercial line may be linked to separate 50.00 and 40.00
 * invoices; linked totals must never exceed 90.00. The commercial line lock
 * serializes concurrent receipts from different DS_ORDER values.
 */
final class OperationLineInvoiceLinkRepository
{
    public function link(
        \PDO $db,
        string $uuidOperationLine,
        int $facturaLineId,
        string $linkedAmount,
        ?string $expectedCommercialNetAmount = null
    ): void {
        $uuidOperationLine = strtolower(trim($uuidOperationLine));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
            $uuidOperationLine
        ) !== 1 || $facturaLineId < 1) {
            throw SifException::validation('Invalid commercial operation invoice link');
        }
        if (!$db->inTransaction()) {
            throw SifException::conflict('Commercial fiscal coverage requires a database transaction');
        }

        $cents = $this->toCents($linkedAmount);
        if ($cents <= 0) {
            throw SifException::validation('Linked fiscal installment must be positive');
        }

        $line = $db->prepare(
            'SELECT NET_AMOUNT FROM commercial_operation_line WHERE UUID_LINE = ? FOR UPDATE'
        );
        $line->execute([$uuidOperationLine]);
        $net = $line->fetchColumn();
        if ($net === false) {
            throw SifException::conflict('Missing authoritative commercial operation line');
        }
        $capCents = $this->toCents((string) $net);
        if ($capCents <= 0 || ($expectedCommercialNetAmount !== null
            && $this->toCents($expectedCommercialNetAmount) !== $capCents)) {
            throw SifException::conflict('Commercial line amount changed during fiscal materialization');
        }

        // A replay of the same invoice line is not another installment.
        $stmt = $db->prepare(
            'SELECT FACTURA_LINE_ID, LINK_TYPE, LINKED_AMOUNT
             FROM operation_line_invoice_link
             WHERE UUID_LINE = ?'
        );
        $stmt->execute([$uuidOperationLine]);
        $sum = 0;
        $alreadyLinked = false;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $existingCents = $this->toCents((string) $row['LINKED_AMOUNT']);
            if ($existingCents <= 0 || (string) $row['LINK_TYPE'] !== 'MATERIALISED_AS') {
                throw SifException::conflict('Invalid historical commercial invoice coverage');
            }
            $sum += $existingCents;
            if ((int) $row['FACTURA_LINE_ID'] === $facturaLineId) {
                if ($existingCents !== $cents) {
                    throw SifException::conflict('Replayed invoice line has different fiscal amount');
                }
                $alreadyLinked = true;
            }
        }

        if ($sum > $capCents || (!$alreadyLinked && $sum + $cents > $capCents)) {
            throw SifException::conflict('Cumulative fiscal invoices exceed the commercial operation net amount');
        }
        if ($alreadyLinked) {
            return;
        }

        try {
            $db->prepare(
                'INSERT INTO operation_line_invoice_link (
                    UUID_LINE, FACTURA_LINE_ID, LINK_TYPE, LINKED_AMOUNT
                ) VALUES (?, ?, ?, ?)'
            )->execute([
                $uuidOperationLine, $facturaLineId, 'MATERIALISED_AS', $this->money($cents),
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            // Never treat an unrelated unique/FK conflict as successful replay.
            $same = $db->prepare(
                'SELECT LINK_TYPE, LINKED_AMOUNT
                 FROM operation_line_invoice_link
                 WHERE UUID_LINE = ? AND FACTURA_LINE_ID = ?'
            );
            $same->execute([$uuidOperationLine, $facturaLineId]);
            $row = $same->fetch(\PDO::FETCH_ASSOC);
            if ($row === false || (string) $row['LINK_TYPE'] !== 'MATERIALISED_AS'
                || $this->toCents((string) $row['LINKED_AMOUNT']) !== $cents) {
                throw SifException::conflict('Commercial invoice line link identity conflict');
            }
        }
    }

    private function toCents(string $money): int
    {
        $money = trim($money);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $money) !== 1) {
            throw SifException::validation('Commercial invoice amount must have exact cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $money, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $amount): string
    {
        return intdiv($amount, 100) . '.' . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}

