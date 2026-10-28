<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * SELECT-only global verification inside the caller's consistent transaction.
 * Batches never cross HTTP requests. No fiscal data, UUID or invoice number
 * leaves this verifier; an issue identifies only its global fiscal order.
 */
final class FiscalAuditChainVerifier
{
    private const BATCH_SIZE = 200;
    private const MAX_ISSUES = 100;
    private const MAX_BIGINT = '9223372036854775807';

    public function verify(\PDO $db): array
    {
        $this->assertTransaction($db);
        $headRows = $this->rows($db,
            'SELECT LAST_FISCAL_ORDER, LAST_HASH FROM fiscal_chain_state WHERE ID = 1', [], 1);
        $latestRows = $this->rows($db,
            'SELECT ID, UUID_FACTURA, FISCAL_ORDER, HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON
             FROM factura_registres ORDER BY FISCAL_ORDER DESC, ID DESC LIMIT 1', [], 1);
        $countRows = $this->rows($db,
            'SELECT COUNT(*) AS RECORD_COUNT FROM factura_registres', [], 1);
        $expectedCount = $this->decimal($countRows[0]['RECORD_COUNT'] ?? null, true);
        if ($expectedCount === null) {
            throw SifException::unavailable('Global fiscal snapshot count is unavailable');
        }

        $rawHead = $headRows[0] ?? null;
        $latest = $latestRows[0] ?? null;
        $head = $rawHead === null ? null : [
            'LAST_FISCAL_ORDER' => $this->decimal($rawHead['LAST_FISCAL_ORDER'] ?? null, true),
            'LAST_HASH' => $this->digest($rawHead['LAST_HASH'] ?? null),
        ];
        $issues = [];
        $issueCount = '0';
        $globalIssues = [];
        $warnings = [];
        $addIssue = function (string $code, ?string $order = null) use (&$issues, &$issueCount): void {
            $issueCount = $this->increment($issueCount);
            if (count($issues) < self::MAX_ISSUES) {
                $issues[] = ['code' => $code, 'fiscal_order' => $order];
            }
        };
        $globalIssue = static function (string $code) use (&$globalIssues, $addIssue): void {
            if (!isset($globalIssues[$code])) {
                $globalIssues[$code] = true;
                $addIssue($code);
            }
        };

        $emptyHead = $rawHead === null || ($head['LAST_FISCAL_ORDER'] === '0'
            && ($rawHead['LAST_HASH'] ?? null) === null);
        if ($rawHead !== null && ($head['LAST_FISCAL_ORDER'] === null
            || ($head['LAST_FISCAL_ORDER'] !== '0' && $head['LAST_HASH'] === null)
            || ($head['LAST_FISCAL_ORDER'] === '0' && ($rawHead['LAST_HASH'] ?? null) !== null))) {
            $globalIssue('CHAIN_HEAD_INVALID');
        }
        if ($expectedCount === '0') {
            if (!$emptyHead || $latest !== null) {
                $globalIssue('CHAIN_HEAD_MISMATCH');
            }
        } elseif ($rawHead === null) {
            $globalIssue('CHAIN_HEAD_MISSING');
        }
        if ($expectedCount !== '0' && $latest === null) {
            $globalIssue('CHAIN_LATEST_MISSING');
        }

        $projector = new FiscalAuditReadProjector();
        $recordCount = '0';
        $expectedOrder = '1';
        $previous = null;
        $last = null;
        $cursor = null;
        $complete = false;
        while (true) {
            $parameters = [];
            $where = '';
            if ($cursor !== null) {
                $where = 'WHERE r.FISCAL_ORDER > CAST(? AS SIGNED)
                    OR (r.FISCAL_ORDER = CAST(? AS SIGNED) AND r.ID > CAST(? AS SIGNED))';
                $parameters = [$cursor[0], $cursor[0], $cursor[1]];
            }
            $batch = $this->rows($db,
                'SELECT r.ID, r.UUID_FACTURA, r.FISCAL_ORDER, r.TIPUS_REGISTRE,
                        r.HASH_FACT, r.HASH_FACT_ANT, r.PAYLOAD_JSON, r.AEAT_RESPONSE_JSON,
                        r.ESTAT_AEAT, r.DATE_CREATED, r.DATE_SENT,
                        f.UUID_FACTURA AS INVOICE_UUID_FACTURA, f.NUM_VISIBLE AS INVOICE_NUM_VISIBLE,
                        f.ESTAT_FACTURA AS INVOICE_ESTAT_FACTURA,
                        f.ESTAT_COBRAMENT AS INVOICE_ESTAT_COBRAMENT,
                        f.ESTAT_AEAT AS INVOICE_ESTAT_AEAT,
                        (SELECT COUNT(*) FROM factura_registres d WHERE d.ID = r.ID) AS RECORD_ID_COUNT
                 FROM factura_registres r
                 LEFT JOIN factura f ON f.UUID_FACTURA = r.UUID_FACTURA '
                    . $where . ' ORDER BY r.FISCAL_ORDER, r.ID LIMIT 200',
                $parameters, self::BATCH_SIZE);
            if ($batch === []) {
                $complete = true;
                break;
            }
            foreach ($batch as $row) {
                $recordCount = $this->increment($recordCount);
                $order = $this->decimal($row['FISCAL_ORDER'] ?? null);
                if ($order === null) {
                    $addIssue('GLOBAL_FISCAL_ORDER_INVALID');
                } else {
                    if ($order !== $expectedOrder) {
                        $addIssue($this->compare($order, $expectedOrder) < 0
                            ? 'DUPLICATE_OR_UNORDERED_FISCAL_ORDER' : 'GLOBAL_FISCAL_ORDER_GAP', $order);
                    }
                    $expectedOrder = $this->increment($order);
                }
                if ($this->decimal($row['RECORD_ID_COUNT'] ?? null) !== '1') {
                    $addIssue('DUPLICATE_RECORD_ID', $order);
                }

                // This is the actual preceding global row from the same scan.
                // A missing order remains a failure in the canonical projector.
                $record = $row + [
                    'PREVIOUS_FISCAL_ORDER' => $previous['FISCAL_ORDER'] ?? null,
                    'PREVIOUS_RECORD_HASH' => $previous['HASH_FACT'] ?? null,
                    'PREVIOUS_RECORD_PREVIOUS_HASH' => $previous['HASH_FACT_ANT'] ?? null,
                    'PREVIOUS_PAYLOAD_JSON' => $previous['PAYLOAD_JSON'] ?? null,
                ];
                $projection = $projector->project([
                    'invoice' => [
                        'UUID_FACTURA' => $row['INVOICE_UUID_FACTURA'],
                        'NUM_VISIBLE' => $row['INVOICE_NUM_VISIBLE'],
                        'ESTAT_FACTURA' => $row['INVOICE_ESTAT_FACTURA'],
                        'ESTAT_COBRAMENT' => $row['INVOICE_ESTAT_COBRAMENT'],
                        'ESTAT_AEAT' => $row['INVOICE_ESTAT_AEAT'],
                    ],
                    'records' => [$record], 'queues' => [], 'attempts' => [],
                    'chain_head' => $rawHead, 'latest_record' => $latest,
                ]);
                foreach ($projection['records'][0]['integrity']['issues'] as $code) {
                    $addIssue($code, $order);
                }
                foreach ($projection['chain']['issues'] as $code) {
                    if ($code === 'INVOICE_RECORD_INTEGRITY_FAILED') {
                        continue; // The individual, actionable codes are already retained.
                    }
                    if ($code === 'INVOICE_IDENTITY_INVALID' || $code === 'CHAIN_HEAD_INVOICE_RECORD_MISMATCH') {
                        $addIssue($code, $order);
                    } else {
                        $globalIssue($code);
                    }
                }
                foreach ($projection['warnings'] as $warning) {
                    $warnings[$warning] = true;
                }
                $previous = $row;
                $last = $row;
            }
            if (count($batch) < self::BATCH_SIZE) {
                $complete = true;
                break;
            }
            $next = [$this->signedInteger($last['FISCAL_ORDER'] ?? null),
                $this->signedInteger($last['ID'] ?? null)];
            if ($next[0] === null || $next[1] === null || $next === $cursor) {
                $globalIssue('GLOBAL_SCAN_CURSOR_INVALID');
                break;
            }
            $cursor = $next;
        }

        // A malformed/duplicate key or a missing JOIN row must never silently
        // make a keyset scan appear complete. This also verifies empty reads.
        if ($recordCount !== $expectedCount) {
            $complete = false;
            $globalIssue('GLOBAL_RECORD_COUNT_MISMATCH');
        }
        if ($last !== null && ($latest === null
            || $this->decimal($last['ID']) !== $this->decimal($latest['ID'] ?? null)
            || $this->decimal($last['FISCAL_ORDER']) !== $this->decimal($latest['FISCAL_ORDER'] ?? null)
            || ($last['HASH_FACT'] ?? null) !== ($latest['HASH_FACT'] ?? null))) {
            $globalIssue('GLOBAL_LATEST_SCAN_MISMATCH');
        }
        $this->assertTransaction($db);
        $status = $issueCount !== '0' || !$complete ? 'FAIL'
            : ($recordCount === '0' ? 'NOT_APPLICABLE' : 'PASS');
        return [
            'status' => $status, 'scope' => 'GLOBAL_SNAPSHOT', 'complete' => $complete,
            'full_chain_verified' => $status === 'PASS' && $complete,
            'record_count' => $recordCount, 'head' => $head,
            'issues' => $issues, 'warnings' => array_keys($warnings),
            'issue_count' => $issueCount,
            'issues_truncated' => $this->compare($issueCount, (string) count($issues)) > 0,
        ];
    }

    private function rows(\PDO $db, string $sql, array $parameters, int $maximum): array
    {
        try {
            $this->assertTransaction($db);
            $statement = $db->prepare($sql);
            if ($statement === false || !$statement->execute($parameters)) {
                throw new \RuntimeException('Global snapshot SELECT failed');
            }
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!in_array((string) $statement->errorCode(), ['00000', '02000'], true)
                || count($rows) > $maximum) {
                throw new \RuntimeException('Global snapshot SELECT is incomplete');
            }
            $this->assertTransaction($db);
            return $rows;
        } catch (\Throwable) {
            throw SifException::unavailable('Global fiscal snapshot is unavailable');
        }
    }

    private function assertTransaction(\PDO $db): void
    {
        try {
            $active = $db->inTransaction();
        } catch (\Throwable) {
            throw SifException::unavailable('Global fiscal transaction state is unavailable');
        }
        if (!$active) {
            throw SifException::unavailable('Global fiscal verification requires a consistent transaction');
        }
    }

    private function decimal(mixed $value, bool $zero = false): ?string
    {
        if (is_int($value)) $value = (string) $value;
        return is_string($value)
            && preg_match($zero ? '/^(0|[1-9][0-9]*)$/D' : '/^[1-9][0-9]*$/D', $value) === 1
            && $this->compare($value, self::MAX_BIGINT) <= 0 ? $value : null;
    }

    private function signedInteger(mixed $value): ?string
    {
        if (is_int($value)) $value = (string) $value;
        if (!is_string($value) || preg_match('/^(0|-?[1-9][0-9]*)$/D', $value) !== 1) return null;
        $negative = $value[0] === '-';
        $digits = $negative ? substr($value, 1) : $value;
        return $this->compare($digits, $negative ? '9223372036854775808' : self::MAX_BIGINT) <= 0
            ? $value : null;
    }

    private function digest(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/Di', $value) === 1 ? $value : null;
    }

    private function increment(string $value): string
    {
        for ($i = strlen($value) - 1; $i >= 0; --$i) {
            if ($value[$i] !== '9') {
                $value[$i] = (string) ((int) $value[$i] + 1);
                return $value;
            }
            $value[$i] = '0';
        }
        return '1' . $value;
    }

    private function compare(string $left, string $right): int
    {
        return strlen($left) <=> strlen($right) ?: strcmp($left, $right);
    }
}
