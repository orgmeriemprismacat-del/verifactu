<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Read-only seed evidence. A matching tail is not a full fiscal-chain audit. */
final class FiscalSeedStateInspector
{
    public function inspect(\PDO $db, array $tables, array $columns): array
    {
        $result = [
            'mode' => 'READ_ONLY',
            'status' => 'NOT_VERIFIED',
            'checks' => [],
            'full_chain_integrity_verified' => false,
            'repair_authorized' => false,
        ];
        foreach ([
            'fiscal_chain_state' => ['ID', 'LAST_FISCAL_ORDER', 'LAST_HASH'],
            'factura_registres' => ['FISCAL_ORDER', 'HASH_FACT'],
        ] as $table => $required) {
            if (!in_array($table, $tables, true)
                || array_diff($required, $columns[$table] ?? []) !== []) {
                $result['status'] = 'PREREQUISITES_MISSING';
                return $result;
            }
        }
        try {
            // A consistent statement-level observation requires both data
            // tables to use InnoDB. No transaction, claim or row lock is taken.
            $engines = $db->query(
                "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME IN ('fiscal_chain_state', 'factura_registres')"
            )->fetchAll(\PDO::FETCH_KEY_PAIR);
            if (!is_array($engines)
                || !is_string($engines['fiscal_chain_state'] ?? null)
                || !is_string($engines['factura_registres'] ?? null)
                || strcasecmp($engines['fiscal_chain_state'], 'InnoDB') !== 0
                || strcasecmp($engines['factura_registres'], 'InnoDB') !== 0) {
                $result['status'] = 'ENGINE_REVIEW_REQUIRED';
                return $result;
            }
            $isolation = $db->query('SELECT @@SESSION.transaction_isolation')->fetchColumn();
            if (!is_string($isolation) || !in_array(strtoupper($isolation),
                ['READ-COMMITTED', 'REPEATABLE-READ', 'SERIALIZABLE'], true)) {
                $result['status'] = 'ISOLATION_REVIEW_REQUIRED';
                return $result;
            }
            // One SELECT, so a concurrent committed issue cannot be split
            // between the state read and the tail read. Return no hashes,
            // invoice identities, payloads or dates from the database.
            $row = $db->query(
                "SELECT
                   (SELECT COUNT(*) FROM fiscal_chain_state) AS state_rows,
                   (SELECT COUNT(*) FROM fiscal_chain_state
                    WHERE BINARY CAST(ID AS CHAR) = BINARY '1') AS root_rows,
                   (SELECT COUNT(*) FROM factura_registres) AS record_rows,
                   (SELECT COUNT(DISTINCT FISCAL_ORDER) FROM factura_registres) AS distinct_orders,
                   (SELECT MIN(FISCAL_ORDER) FROM factura_registres) AS first_order,
                   (SELECT MAX(FISCAL_ORDER) FROM factura_registres) AS last_order,
                   EXISTS (
                     SELECT 1 FROM fiscal_chain_state
                     WHERE BINARY CAST(ID AS CHAR) = BINARY '1'
                       AND BINARY CAST(LAST_FISCAL_ORDER AS CHAR) = BINARY '0'
                       AND LAST_HASH IS NULL
                   ) AS state_is_initial,
                   EXISTS (
                     SELECT 1 FROM fiscal_chain_state AS s
                     JOIN factura_registres AS r
                       ON BINARY CAST(r.FISCAL_ORDER AS CHAR) = BINARY CAST(s.LAST_FISCAL_ORDER AS CHAR)
                     WHERE BINARY CAST(s.ID AS CHAR) = BINARY '1'
                       AND r.FISCAL_ORDER = (SELECT MAX(FISCAL_ORDER) FROM factura_registres)
                       AND BINARY s.LAST_HASH = BINARY r.HASH_FACT
                       AND CHAR_LENGTH(r.HASH_FACT) = 64
                       AND r.HASH_FACT REGEXP '^[A-Fa-f0-9]{64}$'
                   ) AS state_matches_tail"
            )->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new \UnexpectedValueException('SEED_STATE_INVALID_RESULT');
            }
            foreach (['state_rows', 'root_rows', 'record_rows', 'distinct_orders',
                'first_order', 'last_order', 'state_is_initial', 'state_matches_tail'] as $key) {
                if (!array_key_exists($key, $row)) {
                    throw new \UnexpectedValueException('SEED_STATE_MISSING_RESULT');
                }
            }
            foreach (['state_rows', 'root_rows', 'record_rows', 'distinct_orders',
                'state_is_initial', 'state_matches_tail'] as $key) {
                $row[$key] = $this->integer($row[$key] ?? null);
            }
            if ($row['state_is_initial'] > 1 || $row['state_matches_tail'] > 1) {
                throw new \UnexpectedValueException('SEED_STATE_INVALID_BOOLEAN');
            }
            $empty = $row['record_rows'] === 0;
            $first = $row['first_order'] ?? null;
            $last = $row['last_order'] ?? null;
            if (($empty && ($first !== null || $last !== null || $row['distinct_orders'] !== 0))
                || (!$empty && ($first === null || $last === null))) {
                throw new \UnexpectedValueException('SEED_STATE_INVALID_RANGE');
            }
            $contiguous = $empty || ($this->integer($first) === 1
                && $this->integer($last) === $row['record_rows']
                && $row['distinct_orders'] === $row['record_rows']);
            $result['checks'] = [
                'single_state_row' => $row['state_rows'] === 1 && $row['root_rows'] === 1,
                'orders_contiguous_from_one' => $contiguous,
                'state_matches_observed_tail' => $empty
                    ? $row['state_is_initial'] === 1 : $row['state_matches_tail'] === 1,
            ];
            $result['record_count'] = $row['record_rows'];
            $result['status'] = in_array(false, $result['checks'], true)
                ? 'STATE_REVIEW_REQUIRED'
                : ($empty ? 'INITIAL_STATE_PRESENT' : 'EXISTING_STATE_MATCHES_TAIL');
        } catch (\Throwable) {
            $result['status'] = 'READ_UNAVAILABLE';
            $result['checks'] = [];
        }
        return $result;
    }

    private function integer(mixed $raw): int
    {
        if (is_int($raw) && $raw >= 0) {
            return $raw;
        }
        if (!is_string($raw) || $raw === '' || !ctype_digit($raw)) {
            throw new \UnexpectedValueException('SEED_STATE_INVALID_INTEGER');
        }
        $digits = ltrim($raw, '0');
        $digits = $digits === '' ? '0' : $digits;
        $max = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw new \UnexpectedValueException('SEED_STATE_INTEGER_OVERFLOW');
        }
        return (int) $digits;
    }
}
