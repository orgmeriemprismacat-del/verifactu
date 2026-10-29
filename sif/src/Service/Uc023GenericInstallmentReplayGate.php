<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

/**
 * The generic UC-002 payment endpoint is not an alternate NEW UC-023 writer.
 *
 * Old generic INSTALLMENT_PAYMENT commands may be recovered only by replaying
 * the same confirmed payment, allocation and existing fund lot. A missing lot
 * must never be silently backfilled by the generic post-persist callback.
 *
 * Run under the existing SIF payment transaction, BEFORE PaymentService.
 * PaymentService still checks full payload hash/external receipt ownership.
 */
final class Uc023GenericInstallmentReplayGate
{
    public function assertReplayOnly(PDO $db, array $payload): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC023 generic replay guard needs the SIF payment transaction');
        }
        $items = $payload['allocations'] ?? null;
        if (!is_array($items)) {
            return; // PaymentPayloadValidator owns malformed ordinary requests.
        }
        $hasInstallment = false;
        foreach ($items as $item) {
            if (is_array($item) && strtoupper(trim((string) ($item['allocation_type'] ?? ''))) === 'INSTALLMENT_PAYMENT') {
                $hasInstallment = true;
            }
        }
        if (!$hasInstallment) {
            return; // UC-002 ordinary receipts are not touched.
        }
        if (count($items) !== 1 || !is_array($items[0])
            || strtoupper(trim((string) ($items[0]['allocation_type'] ?? ''))) !== 'INSTALLMENT_PAYMENT'
            || ($payload['movement_type'] ?? null) !== 'CHARGE'
            || ($payload['source_channel'] ?? null) !== 'INTRANET'
            || !in_array($payload['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
        ) {
            throw SifException::conflict('UC023 generic replay is not a single original manual CHARGE');
        }

        $key = $payload['idempotency_key'] ?? null;
        if (!is_string($key) || $key === '' || strlen($key) > 180) {
            throw SifException::validation('UC023 generic replay needs the original immutable payment key');
        }
        $found = $this->rows($db,
            'SELECT UUID_PAYMENT, ESTAT, TIPUS_MOVIMENT FROM payment_transaction
             WHERE IDEMPOTENCY_KEY = ? FOR UPDATE',
            [$key]
        );
        if (count($found) !== 1
            || ($found[0]['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($found[0]['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
        ) {
            throw SifException::conflict('NEW UC023 installments must use the dedicated signed payment endpoint');
        }
        $uuidPayment = (string) ($found[0]['UUID_PAYMENT'] ?? '');
        $expected = $items[0];
        $insc = $payload['inscription_id'] ?? null;
        if (!$this->uuid($uuidPayment) || !$this->uuid($expected['uuid_factura'] ?? null)
            || !$this->positiveId($insc) || !is_string($expected['amount'] ?? null)
            || !is_string($payload['amount'] ?? null)
        ) {
            throw SifException::validation('UC023 generic replay has incomplete invoice or enrollment identity');
        }
        $uuidInvoice = strtolower((string) $expected['uuid_factura']);
        $amount = StrictMoneyCents::parse($expected['amount']);
        if ($amount <= 0 || $amount !== StrictMoneyCents::parse($payload['amount'])) {
            throw SifException::conflict('UC023 generic replay amount no longer matches its original charge');
        }

        $allocations = $this->rows($db,
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             FROM payment_allocation WHERE UUID_PAYMENT = ? ORDER BY ID FOR UPDATE',
            [$uuidPayment]
        );
        $funds = $this->rows($db,
            'SELECT UUID_FACTURA, ID_INSC_DESTI, IMPORT, MOVEMENT_TYPE, CURRENCY
             FROM enrollment_fund_movement WHERE UUID_PAYMENT = ? ORDER BY ID FOR UPDATE',
            [$uuidPayment]
        );
        if (count($allocations) !== 1 || count($funds) !== 1) {
            throw SifException::conflict('UC023 historical generic receipt has no unique immutable allocation and fund');
        }
        $allocation = $allocations[0];
        $fund = $funds[0];
        if (strtolower((string) ($allocation['UUID_FACTURA'] ?? '')) !== $uuidInvoice
            || ($allocation['TIPUS_ASSIGNACIO'] ?? null) !== 'INSTALLMENT_PAYMENT'
            || StrictMoneyCents::parse((string) ($allocation['IMPORT_ASSIGNAT'] ?? '')) !== $amount
            || strtolower((string) ($fund['UUID_FACTURA'] ?? '')) !== $uuidInvoice
            || !$this->positiveId($fund['ID_INSC_DESTI'] ?? null)
            || (int) $fund['ID_INSC_DESTI'] !== (int) $insc
            || ($fund['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
            || ($fund['CURRENCY'] ?? null) !== 'EUR'
            || StrictMoneyCents::parse((string) ($fund['IMPORT'] ?? '')) !== $amount
        ) {
            throw SifException::conflict('UC023 generic replay has altered receipt, fiscal owner or fund provenance');
        }
    }

    private function rows(PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw SifException::conflict('UC023 generic replay source is unavailable');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::conflict('UC023 generic replay source is incomplete');
        }
        return $rows;
    }

    private function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',
            $value
        ) === 1;
    }

    private function positiveId(mixed $value): bool
    {
        if (is_int($value)) {
            return $value > 0;
        }
        if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1) {
            return false;
        }
        $max = (string) PHP_INT_MAX;
        return strlen($value) < strlen($max)
            || (strlen($value) === strlen($max) && strcmp($value, $max) <= 0);
    }
}
