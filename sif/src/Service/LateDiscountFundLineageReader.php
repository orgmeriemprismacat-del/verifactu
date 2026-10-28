<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: locked and bounded evidence of monetary lineage for one ID_INSC.
 *
 * The enrollment-fund ledger is evidence, not a bank settlement certificate.
 * Refund exits and created credit are never classified as executed banking
 * operations here. Identity of payer, fiscal decisions and quote prices must
 * be verified separately by the eventual UC090 coordinator.
 */
final class LateDiscountFundLineageReader
{
    private const MAX_MOVEMENTS = 200;

    /** @return array<string,mixed> */
    public function inspect(\PDO $db, int $idInsc): array
    {
        if ($idInsc <= 0) {
            throw new \InvalidArgumentException('UC090 requires positive enrollment ID.');
        }
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 fund lineage requires a SIF transaction.');
        }

        // Include the origin and destination to avoid interpreting a group
        // transfer as an external bank CHARGE for each participant.
        $rows = $this->read($db,
            'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, UUID_PAYMENT, UUID_FACTURA,
                    ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                    REVERSES_UUID_MOVEMENT, IMPORT, CURRENCY
             FROM enrollment_fund_movement
             WHERE ID_INSC_ORIGEN = ? OR ID_INSC_DESTI = ?
             ORDER BY ID LIMIT 201 FOR UPDATE', [$idInsc, $idInsc], self::MAX_MOVEMENTS);

        $movements = [];
        $paymentIds = [];
        foreach ($rows as $row) {
            $uuid = self::uuid($row['UUID_MOVEMENT'] ?? null);
            if (isset($movements[$uuid])
                || !in_array((string)($row['MOVEMENT_TYPE'] ?? ''),
                    ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION', 'INTERNAL_TRANSFER',
                        'REVERSAL', 'REFUND_EXIT', 'CREDIT_CREATE', 'NON_RETURN_EXIT'], true)
                || ($row['CURRENCY'] ?? null) !== 'EUR') {
                throw new \DomainException('UC090 fund movement duplicates or differs from the allowed ledger.');
            }
            $row['UC090_CENTS'] = self::cents($row['IMPORT'] ?? null);
            if ($row['UC090_CENTS'] < 1) {
                throw new \DomainException('UC090 positive monetary movement required.');
            }
            $type = $row['MOVEMENT_TYPE'];
            $origin = self::nullableId($row['ID_INSC_ORIGEN'] ?? null);
            $destination = self::nullableId($row['ID_INSC_DESTI'] ?? null);
            if (($origin !== $idInsc && $destination !== $idInsc)
                || ($type === 'EXTERNAL_ALLOCATION' && $destination !== $idInsc)
                || (in_array($type, ['REFUND_EXIT', 'CREDIT_CREATE', 'NON_RETURN_EXIT'], true)
                    && $origin !== $idInsc)
                || ($type === 'INTERNAL_TRANSFER'
                    && ($origin === null || $destination === null || $origin === $destination))) {
                throw new \DomainException('UC090 fund source/destination is inconsistent.');
            }
            if (in_array($type, ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION', 'REFUND_EXIT'], true)) {
                $paymentId = self::uuid($row['UUID_PAYMENT'] ?? null);
                $paymentIds[$paymentId] = true;
            }
            $movements[$uuid] = $row;
        }

        // Reversals may be recorded on a separate enrollment or on the
        // opposite side of a transfer: they must not go undetected merely
        // because their own ID_INSC columns do not match the inspected one.
        if (count($movements) > 0) {
            $uuids = array_keys($movements);
            $sql = 'SELECT UUID_MOVEMENT, REVERSES_UUID_MOVEMENT, MOVEMENT_TYPE, IMPORT, CURRENCY
                    FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT IN ('
                . implode(',', array_fill(0, count($uuids), '?'))
                . ') ORDER BY ID LIMIT 201 FOR UPDATE';
            $reversals = $this->read($db, $sql, $uuids, self::MAX_MOVEMENTS);
        } else {
            $reversals = [];
        }
        $cancelled = [];
        foreach ($reversals as $reversal) {
            if (($reversal['MOVEMENT_TYPE'] ?? null) !== 'REVERSAL'
                || ($reversal['CURRENCY'] ?? null) !== 'EUR') {
                throw new \DomainException('UC090 movement reversal provenance is malformed.');
            }
            $target = self::uuid($reversal['REVERSES_UUID_MOVEMENT'] ?? null);
            $uuid = self::uuid($reversal['UUID_MOVEMENT'] ?? null);
            if (!isset($movements[$target]) || isset($cancelled[$target])
                || $uuid === $target
                || self::cents($reversal['IMPORT'] ?? null) !== $movements[$target]['UC090_CENTS']) {
                throw new \DomainException('UC090 reversal is duplicated or incomplete.');
            }
            $cancelled[$target] = true;
        }

        // Confirm payment identities and operation classes without ever
        // looking at the fiscal billing recipient as if it were the payer.
        ksort($paymentIds, SORT_STRING);
        $payments = [];
        foreach ($paymentIds as $uuid => $_) {
            $fetched = $this->read($db,
                'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IMPORT, IDPAG
                 FROM payment_transaction WHERE UUID_PAYMENT = ? LIMIT 2 FOR UPDATE',
                [$uuid], 1);
            if (count($fetched) !== 1
                || self::uuid($fetched[0]['UUID_PAYMENT'] ?? null) !== $uuid
                || ($fetched[0]['ESTAT'] ?? null) !== 'CONFIRMED') {
                throw new \DomainException('UC090 external transaction is not confirmed or unique.');
            }
            $payment = $fetched[0];
            $payment['UC090_CENTS'] = self::cents($payment['IMPORT'] ?? null);
            if ($payment['UC090_CENTS'] < 1) {
                throw new \DomainException('UC090 external transaction has invalid amount.');
            }
            $payments[$uuid] = $payment;
        }

        $external = 0;
        $credited = 0;
        $refundExits = 0;
        $transfers = 0;
        $unclassified = false;
        $consumedByPayment = [];
        foreach ($movements as $uuid => $row) {
            if (isset($cancelled[$uuid])) continue;
            $type = (string)$row['MOVEMENT_TYPE'];
            $value = $row['UC090_CENTS'];
            $payId = $row['UUID_PAYMENT'] === null ? null : strtolower((string)$row['UUID_PAYMENT']);
            if ($type === 'EXTERNAL_ALLOCATION') {
                if (($payments[$payId]['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE') {
                    throw new \DomainException('UC090 enrollment external allocation is not a confirmed CHARGE.');
                }
                $consumedByPayment[$payId] = ($consumedByPayment[$payId] ?? 0) + $value;
                if ($consumedByPayment[$payId] > $payments[$payId]['UC090_CENTS']) {
                    throw new \DomainException('UC090 enrollment attribution exceeds confirmed external charge.');
                }
                $external += $value;
            } elseif ($type === 'REFUND_EXIT') {
                if (($payments[$payId]['TIPUS_MOVIMENT'] ?? null) !== 'REFUND') {
                    throw new \DomainException('UC090 refund exit has no confirmed REFUND transaction.');
                }
                $consumedByPayment[$payId] = ($consumedByPayment[$payId] ?? 0) + $value;
                if ($consumedByPayment[$payId] > $payments[$payId]['UC090_CENTS']) {
                    throw new \DomainException('UC090 refund attribution exceeds confirmed refund transaction.');
                }
                $refundExits += $value;
            } elseif ($type === 'CREDIT_CREATE') {
                $credited += $value;
            } elseif ($type === 'INTERNAL_TRANSFER') {
                $transfers += ($row['ID_INSC_DESTI'] !== null
                    && (int)$row['ID_INSC_DESTI'] === $idInsc) ? $value : -$value;
            } elseif ($type === 'REVERSAL') {
                // A reversal without an observed original cannot be allocated.
                $unclassified = true;
            } else {
                // COMPENSATION_ALLOCATION is not external cash. NON_RETURN_EXIT
                // may consume funds. Both require full source reconciliation.
                $unclassified = true;
            }
        }
        if ($external < $refundExits + $credited) {
            throw new \DomainException('UC090 recorded exits exceed directly allocated external funds.');
        }
        $digest = [
            'id_insc' => $idInsc, 'rows' => $rows, 'reversals' => $reversals,
            'payments' => $payments,
        ];

        return [
            'status' => 'REVIEW_REQUIRED',
            'id_insc' => $idInsc,
            'external_allocated_cents' => $external,
            'refund_exit_recorded_cents' => $refundExits,
            'credit_created_cents' => $credited,
            'net_internal_transfer_cents' => $transfers,
            'contains_unclassified_movement' => $unclassified,
            'movement_count' => count($rows),
            'payment_count' => count($payments),
            'snapshot_fingerprint' => hash('sha256', json_encode($digest,
                JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'reconciliation_complete' => false,
            'bank_refund_verified' => false,
            'payer_party_key' => null,
            'available_surplus_cents' => null,
            'financial_effect_authorized' => false,
        ];
    }

    private static function nullableId(mixed $id): ?int
    {
        if ($id === null) return null;
        $str = is_int($id) ? (string)$id : $id;
        if (!is_string($str) || preg_match('/^[1-9][0-9]{0,15}$/D', $str) !== 1) {
            throw new \DomainException('UC090 invalid movement enrollment identity.');
        }
        return (int)$str;
    }

    private static function uuid(mixed $id): string
    {
        if (!is_string($id)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di', $id) !== 1) {
            throw new \DomainException('UC090 invalid ledger UUID.');
        }
        return strtolower($id);
    }

    private static function cents(mixed $literal): int
    {
        if (!is_string($literal)
            || preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $literal, $m) !== 1) {
            throw new \DomainException('UC090 movement monetary amount is not exact.');
        }
        return (int)$m[1] * 100 + (int)$m[2];
    }

    /** @return list<array<string,mixed>> */
    private function read(\PDO $db, string $sql, array $params, int $max): array
    {
        $s = $db->prepare($sql);
        if (!$s instanceof \PDOStatement || !$s->execute($params)) {
            throw new \RuntimeException('UC090 fund lineage data source unavailable.');
        }
        $rows = $s->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > $max) {
            throw new \RuntimeException('UC090 fund lineage read is unbounded or malformed.');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \RuntimeException('UC090 fund lineage contains malformed rows.');
            }
        }
        return $rows;
    }
}
