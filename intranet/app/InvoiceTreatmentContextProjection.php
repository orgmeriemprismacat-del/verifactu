<?php
declare(strict_types=1);

/** Presentation of an already-authorized UC-007 view; no ledger calculations. */
final class InvoiceTreatmentContextProjection
{
    public static function project(array $authorizedView, string $uuid): array
    {
        $uuid = self::uuid($uuid);
        return [
            // Never substitute raw relations for the effective canonical graph.
            'relations' => self::collection($authorizedView, 'resolved_relations',
                static fn (array $row): array => self::relation($row, $uuid)),
            'movements' => self::collection($authorizedView, 'payments',
                static fn (array $row): array => self::movement($row)),
            'fiscal_family' => self::family($authorizedView, $uuid),
            'documents' => self::collection($authorizedView, 'documents',
                static fn (array $row): array => self::document($row, $uuid)),
        ];
    }

    private static function collection(array $view, string $key, callable $project): array
    {
        if (!array_key_exists($key, $view) || $view[$key] === null) {
            return ['availability' => 'NOT_EXPOSED', 'rows' => []];
        }
        if (!is_array($view[$key]) || !array_is_list($view[$key])) {
            throw new RuntimeException('Invalid invoice context collection', 502);
        }
        $rows = [];
        foreach ($view[$key] as $row) {
            if (!is_array($row)) throw new RuntimeException('Invalid invoice context row', 502);
            $rows[] = $project($row);
        }
        // MINIMAL visibility also returns []; this says nothing about physical rows.
        return ['availability' => $rows === [] ? 'EMPTY_PROJECTION' : 'ROWS_EXPOSED', 'rows' => $rows];
    }

    private static function family(array $view, string $uuid): array
    {
        $family = self::collection($view, 'rectifications', static function (array $row): array {
            $original = self::uuid($row['UUID_FACTURA_RECTIFICADA'] ?? null);
            $rectification = self::uuid($row['UUID_FACTURA_RECTIFICATIVA'] ?? null);
            if ($original === $rectification) {
                throw new RuntimeException('Invoice fiscal relation cannot reference itself', 502);
            }
            return [
                'original_uuid' => $original,
                'original_number' => self::text($row['RECTIFICADA_NUM_VISIBLE'] ?? null),
                'rectification_uuid' => $rectification,
                'rectification_number' => self::text($row['RECTIFICATIVA_NUM_VISIBLE'] ?? null),
                'reason' => self::text($row['MOTIU'] ?? null),
                'mode' => self::text($row['MODE_RECTIFICACIO'] ?? null),
                'created_at' => self::text($row['CREATED_AT'] ?? null),
            ];
        });
        if ($family['availability'] !== 'ROWS_EXPOSED') return $family;

        // The read API returns the whole family, including siblings and edges
        // that do not directly touch the queried invoice. Validate membership
        // through undirected reachability without deduplicating displayed rows
        // or interpreting this graph as permission to issue a rectification.
        $graph = [];
        foreach ($family['rows'] as $row) {
            $graph[$row['original_uuid']][$row['rectification_uuid']] = true;
            $graph[$row['rectification_uuid']][$row['original_uuid']] = true;
        }
        $seen = [$uuid => true];
        $queue = [$uuid];
        for ($position = 0; $position < count($queue); $position++) {
            foreach ($graph[$queue[$position]] ?? [] as $neighbor => $_) {
                if (!isset($seen[$neighbor])) {
                    $seen[$neighbor] = true;
                    $queue[] = $neighbor;
                }
            }
        }
        foreach ($family['rows'] as $row) {
            if (!isset($seen[$row['original_uuid']], $seen[$row['rectification_uuid']])) {
                throw new RuntimeException('Invoice fiscal family is disconnected from the requested invoice', 502);
            }
        }
        return $family;
    }

    private static function relation(array $row, string $uuid): array
    {
        if (self::uuid($row['RESOLVED_FOR_UUID'] ?? null) !== $uuid) {
            throw new RuntimeException('Invoice relation is resolved for another invoice', 502);
        }
        $owner = self::uuid($row['UUID_FACTURA'] ?? null);
        $resolution = $row['RELATION_RESOLUTION'] ?? null;
        if (($resolution !== 'DIRECT' && $resolution !== 'RECTIFIED_ORIGIN')
            || ($resolution === 'DIRECT' && $owner !== $uuid)
            || ($resolution === 'RECTIFIED_ORIGIN' && $owner === $uuid)) {
            throw new RuntimeException('Inconsistent invoice relation resolution', 502);
        }
        return [
            'source_type' => self::text($row['SOURCE_TYPE'] ?? null),
            'source_id' => self::text($row['SOURCE_ID'] ?? null),
            'relation_type' => self::text($row['RELATION_TYPE'] ?? null),
            'source_invoice_uuid' => $owner,
            'resolution' => $resolution,
            'legacy_relation' => self::text($row['FACTURA_RELACIONADA'] ?? null),
            'idpag' => self::text($row['IDPAG'] ?? null),
        ];
    }

    private static function movement(array $row): array
    {
        return [
            'payment_uuid' => self::uuid($row['UUID_PAYMENT'] ?? null),
            'type' => self::text($row['TIPUS_MOVIMENT'] ?? null),
            'method' => self::text($row['METODE'] ?? null),
            'transaction_amount' => self::amount($row['IMPORT'] ?? null),
            'allocated_amount' => self::amount($row['IMPORT_ASSIGNAT'] ?? null),
            'allocation_type' => self::text($row['TIPUS_ASSIGNACIO'] ?? null),
            'state' => self::text($row['ESTAT'] ?? null),
            'occurred_at' => self::text($row['DATA_MOVIMENT'] ?? null),
        ];
    }

    private static function document(array $row, string $uuid): array
    {
        $owner = self::uuid($row['UUID_FACTURA'] ?? null);
        $id = $row['ID'] ?? null;
        // Match the existing document-delivery boundary without numeric coercion.
        // Metadata does not grant document access or prove the bytes are ready.
        if ($owner !== $uuid || (!is_int($id) && !is_string($id))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
            || (strlen((string) $id) === 10 && strcmp((string) $id, '2147483647') > 0)) {
            throw new RuntimeException('Invalid invoice document identity', 502);
        }
        return [
            'id' => (string) $id,
            'invoice_uuid' => $owner,
            'type' => self::text($row['TIPUS'] ?? null),
            'state' => self::text($row['ESTAT'] ?? null),
            'created_at' => self::text($row['CREATED_AT'] ?? null),
        ];
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new RuntimeException('Invalid invoice context identity', 502);
        }
        return strtolower($value);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? (string) $value : null;
    }

    private static function amount(mixed $value): ?string
    {
        // DECIMAL values from PDO are strings. No floats, casts, rounding or sums.
        return is_string($value) && preg_match('/^-?[0-9]+\.[0-9]{2}$/D', $value) === 1 ? $value : null;
    }
}
