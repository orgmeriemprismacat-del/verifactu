<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Read-only consistency check. It NEVER changes invoices, hashes, AEAT queues
 * or PDFs; it does not pronounce the tax classification of an absent date.
 */
final class FiscalOperationDateReadinessInspector
{
    public function inspect(PDO $db): array
    {
        $sql = <<<'SQL'
SELECT f.DATA_EMISSIO, f.DATA_OPERACIO, r.PAYLOAD_JSON
  FROM factura f
  JOIN factura_registres r ON r.ID = (
       SELECT r2.ID FROM factura_registres r2
        WHERE r2.UUID_FACTURA = f.UUID_FACTURA
          AND r2.TIPUS_REGISTRE = 'ALTA'
        ORDER BY r2.FISCAL_ORDER ASC, r2.ID ASC LIMIT 1
  )
 WHERE f.SOURCE_CHANNEL IN ('REDSYS', 'INTRANET')
   AND f.TIPUS_FACTURA = 'F1'
 ORDER BY f.DATA_EMISSIO DESC, f.ID DESC LIMIT 100
SQL;
        $stmt = $db->query($sql);
        if (!$stmt) {
            throw new \RuntimeException('FISCAL_READ_UNAVAILABLE');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 100) {
            throw new \RuntimeException('FISCAL_ROWS_INVALID');
        }

        $counts = [
            'sampled' => count($rows),
            'consistent_dated' => 0,
            'undated_unclassified' => 0,
            'inconsistent' => 0,
        ];
        $reasons = [];
        foreach ($rows as $row) {
            $classification = self::inspectRow($row);
            if ($classification === 'MATCHED') {
                ++$counts['consistent_dated'];
            } elseif ($classification === 'UNDATED') {
                ++$counts['undated_unclassified'];
            } else {
                ++$counts['inconsistent'];
                $reasons[$classification] = ($reasons[$classification] ?? 0) + 1;
            }
        }

        // Commercial invoice coverage is distinct from fiscal rectifications.
        // This only checks whether each recorded positive course coverage
        // matches its own invoice. It never updates or backfills anything.
        $coverage = $db->query(
            'SELECT COUNT(*) AS n, SUM(CASE WHEN c.COVERED_AMOUNT <> f.TOTAL THEN 1 ELSE 0 END) AS bad
               FROM commercial_course_invoice_coverage c
               JOIN factura f ON f.UUID_FACTURA = c.UUID_FACTURA'
        );
        if (!$coverage) {
            throw new \RuntimeException('COVERAGE_READ_UNAVAILABLE');
        }
        $totals = $coverage->fetch(PDO::FETCH_ASSOC);
        if (!is_array($totals)) {
            throw new \RuntimeException('COVERAGE_ROWS_INVALID');
        }
        $counts['course_coverage_rows'] = (int) ($totals['n'] ?? 0);
        $counts['course_coverage_amount_mismatches'] = (int) ($totals['bad'] ?? 0);

        ksort($reasons);
        return [
            'inspection' => 'UC023_OPERATION_DATE_READ_ONLY_V1',
            'counts' => $counts,
            'mismatch_codes' => $reasons,
            // A sample and a clean DB snapshot do NOT prove the HTTP, PDF,
            // AEAT or Redsys integration of an untested new deployment.
            'snapshot_consistent' => $counts['inconsistent'] === 0
                && $counts['course_coverage_amount_mismatches'] === 0,
            'has_dated_sample' => $counts['consistent_dated'] > 0,
            'e2e_verified' => false,
            'safe_to_merge_from_this_report_alone' => false,
        ];
    }

    /** Pure, non-identifying comparator for current and historic ALTA rows. */
    public static function inspectRow(array $row): string
    {
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload)) {
            return 'INVALID_RECORD_JSON';
        }
        $snapshot = $payload['fiscal_snapshot']['invoice'] ?? null;
        $alta = $payload['aeat']['record'] ?? null;
        if (!is_array($snapshot) || !is_array($alta)) {
            return 'MISSING_IMMUTABLE_SNAPSHOT';
        }

        $expected = $snapshot['operation_date'] ?? null;
        $stored = $row['DATA_OPERACIO'] ?? null;
        $aeat = $alta['FechaOperacion'] ?? null;
        if ($expected === null) {
            return $stored === null && $aeat === null ? 'UNDATED'
                : 'UNEXPECTED_OPERATION_DATE';
        }
        if (!is_string($expected) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $expected) !== 1) {
            return 'INVALID_FROZEN_DATE';
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $expected);
        if (!$parsed || $parsed->format('Y-m-d') !== $expected) {
            return 'INVALID_FROZEN_DATE';
        }
        $issued = substr((string) ($row['DATA_EMISSIO'] ?? ''), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $issued) || $expected > $issued) {
            return 'DATE_AFTER_ISSUANCE_OR_ISSUANCE_INVALID';
        }
        if ($stored !== $expected . ' 00:00:00') {
            return 'FROZEN_DB_MISMATCH';
        }
        if ($aeat !== $parsed->format('d-m-Y')) {
            return 'FROZEN_AEAT_MISMATCH';
        }
        return 'MATCHED';
    }
}
