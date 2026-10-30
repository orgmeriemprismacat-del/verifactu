<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class HistoricalInvoiceMigrationPreflight
{
    public function assertSafe(\PDO $db, array $payload): void
    {
        $matching = $this->findClaimedNumbers($db, $payload);
        if (count($matching) > 1) {
            // LIMIT 1 hides a second invoice matched by the visible number
            // or canonical components. Two matches are never a safe retry.
            throw SifException::conflict(
                'Historical invoice number is associated with multiple existing invoices'
            );
        }
        $claimed = $matching[0] ?? null;
        if ($claimed !== null) {
            $claimedIssuer = strtoupper(trim((string) ($claimed['EMISSOR_NIF'] ?? '')));
            $requestedIssuer = strtoupper(trim((string) (
                is_array($payload['issuer'] ?? null)
                    ? ($payload['issuer']['nif'] ?? '')
                    : ''
            )));

            if ($claimedIssuer !== ''
                && $requestedIssuer !== ''
                && $claimedIssuer !== $requestedIssuer
            ) {
                throw SifException::conflict(
                    'Historical invoice number is already assigned to a different issuer; current invoice uniqueness is global'
                );
            }

            if ((string) $claimed['IDEMPOTENCY_KEY'] === (string) $payload['idempotency_key']) {
                return;
            }

            throw SifException::conflict(
                'Historical invoice number is already assigned to another invoice'
            );
        }

        $lastSequence = $this->currentFiscalSequence($db, $payload);
        if ($lastSequence === null) {
            $currentYear = (int) (new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            ))->format('Y');

            if ((int) $payload['year'] >= $currentYear) {
                throw SifException::conflict(
                    'Historical invoice series/year has no fiscal sequence checkpoint; migration requires an explicit coexistence decision'
                );
            }

            return;
        }

        if ((int) $payload['num_seq'] > $lastSequence) {
            throw SifException::conflict(
                'Historical invoice number is ahead of the active fiscal sequence; migration requires an explicit coexistence decision'
            );
        }
    }

    private function findClaimedNumbers(\PDO $db, array $payload): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, IDEMPOTENCY_KEY, NUM_VISIBLE, EMISSOR_NIF
             FROM factura
             WHERE NUM_VISIBLE = ?
                OR (TIPUS_SERIE = ? AND ANY_FACT = ? AND NUM_SEQ = ?)
             LIMIT 2
             FOR UPDATE'
        );
        if (!$stmt instanceof \PDOStatement || $stmt->execute([
            $payload['num_visible'],
            $payload['series'],
            $payload['year'],
            $payload['num_seq'],
        ]) !== true) {
            throw SifException::unavailable('Historical number collision lookup failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::unavailable('Historical number lookup result was not available');
        }
        // With ERRMODE_SILENT an empty or partial fetch is not evidence of
        // absence unless the driver reports a successful SQLSTATE.
        try {
            $sqlState = $stmt->errorCode();
        } catch (\Throwable) {
            throw SifException::unavailable('Historical number read status unavailable');
        }
        if ($sqlState !== '00000') {
            throw SifException::unavailable('Historical number collision read failed');
        }
        return $rows;
    }

    private function currentFiscalSequence(\PDO $db, array $payload): ?int
    {
        $stmt = $db->prepare(
            'SELECT LAST_NUM
             FROM fiscal_sequence
             WHERE TIPUS_SERIE = ? AND ANY_FACT = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$stmt instanceof \PDOStatement
            || $stmt->execute([$payload['series'], $payload['year']]) !== true) {
            throw SifException::unavailable('Historical fiscal sequence checkpoint lookup failed');
        }
        $last = $stmt->fetchColumn();
        if ($last === false) {
            // PDO fetchColumn() returns false both at EOF and on a fetch
            // failure with ERRMODE_SILENT. Only a clean SQLSTATE is evidence
            // that the fiscal-sequence checkpoint is genuinely absent.
            try {
                $sqlState = $stmt->errorCode();
            } catch (\Throwable) {
                throw SifException::unavailable('Historical fiscal sequence read status unavailable');
            }
            if ($sqlState !== '00000') {
                throw SifException::unavailable('Historical fiscal sequence read failed');
            }
            return null; // Confirmed clean EOF, no checkpoint row.
        }
        // A corrupt/overflowed LAST_NUM cannot become a valid zero checkpoint.
        if (is_int($last) && $last >= 0 && $last <= 2147483647) {
            return $last;
        }
        if (is_string($last) && ctype_digit($last)) {
            $digits = ltrim($last, '0');
            $digits = $digits === '' ? '0' : $digits;
            $limit = '2147483647';
            if (strlen($digits) < strlen($limit)
                || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) <= 0)) {
                return (int) $digits;
            }
        }
        throw SifException::unavailable('Historical fiscal sequence checkpoint has invalid numeric value');
    }
}
