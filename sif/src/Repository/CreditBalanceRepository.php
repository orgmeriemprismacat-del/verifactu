<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;

final class CreditBalanceRepository
{
    public function __construct(private UuidGenerator $uuidGenerator)
    {
    }

    public function createCredit(\PDO $db, array $payload): array
    {
        $uuid = $this->uuidGenerator->generate();

        $db->prepare(
            'INSERT INTO credit_balance (
                UUID_CREDIT, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH,
                HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
                IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, REVIEW_AFTER, ESTAT
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'ACTIVE\')'
        )->execute([
            $uuid,
            $payload['idempotency_key'] ?? null,
            $payload['idempotency_payload_hash'] ?? null,
            $payload['holder_type'],
            $payload['holder_id'] ?? null,
            $payload['holder_nif_cif'] ?? null,
            $payload['holder_name'],
            $payload['amount'],
            $payload['amount'],
            $payload['source_type'],
            $payload['source_id'] ?? null,
            $payload['uuid_factura_origen'] ?? null,
            $payload['uuid_factura_rectificativa'] ?? null,
            $payload['review_after'] ?? null,
        ]);

        return [
            'uuid_credit' => $uuid,
            'import_disponible' => $payload['amount'],
            'estat' => 'ACTIVE',
        ];
    }

    public function findByIdempotencyKey(\PDO $db, string $key, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM credit_balance WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function findByUuid(\PDO $db, string $uuidCredit, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM credit_balance WHERE UUID_CREDIT = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidCredit]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function updateAvailableAmount(\PDO $db, string $uuidCredit, string $available, string $status): void
    {
        $db->prepare('UPDATE credit_balance SET IMPORT_DISPONIBLE = ?, ESTAT = ? WHERE UUID_CREDIT = ?')
            ->execute([$available, $status, $uuidCredit]);
    }

    public function invoiceOutstandingAmount(\PDO $db, string $uuidFactura): string
    {
        $totalStmt = $db->prepare('SELECT TOTAL FROM factura WHERE UUID_FACTURA = ?');
        $totalStmt->execute([$uuidFactura]);
        $total = $totalStmt->fetchColumn();

        if ($total === false) {
            throw new \RuntimeException('Invoice not found for outstanding amount.');
        }

        $charges = $this->sumAllocationsByMovementTypes($db, $uuidFactura, ['CHARGE', 'COMPENSATION']);
        $refunds = $this->sumAllocationsByMovementTypes($db, $uuidFactura, ['REFUND']);
        $outstanding = max(0, $this->cents((string) $total) - $this->cents($charges) + $this->cents($refunds));

        return $this->amount($outstanding);
    }

    private function sumAllocationsByMovementTypes(\PDO $db, string $uuidFactura, array $movementTypes): string
    {
        $marks = implode(', ', array_fill(0, count($movementTypes), '?'));
        $stmt = $db->prepare(
            "SELECT COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0)
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ? AND pt.TIPUS_MOVIMENT IN ({$marks})"
        );
        $stmt->execute(array_merge([$uuidFactura], $movementTypes));

        return $this->amount($this->cents((string) $stmt->fetchColumn()));
    }

    private function cents(string $amount): int
    {
        $amount = trim($amount);
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', $amount, $match)) {
            throw new \InvalidArgumentException('Invalid credit balance amount.');
        }

        return ((int) $match[1] * 100)
            + (int) str_pad($match[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
