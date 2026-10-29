<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class HistoricalInvoiceMigrationPreflight
{
    public function assertSafe(\PDO $db, array $payload): void
    {
        $claimed = $this->findClaimedNumber($db, $payload);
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

    private function findClaimedNumber(\PDO $db, array $payload): ?array
    {
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, IDEMPOTENCY_KEY, NUM_VISIBLE, EMISSOR_NIF
             FROM factura
             WHERE NUM_VISIBLE = ?
                OR (TIPUS_SERIE = ? AND ANY_FACT = ? AND NUM_SEQ = ?)
             LIMIT 1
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
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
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

        return $last === false ? null : (int) $last;
    }
}
