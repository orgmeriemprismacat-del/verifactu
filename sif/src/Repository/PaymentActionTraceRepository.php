<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** Read-only, bounded inspection. Never infers a financial result. */
final class PaymentActionTraceRepository
{
    public function requestedPage(\PDO $db, int $afterId, int $limit, int $minimumAgeSeconds): array
    {
        if ($afterId < 0 || $limit < 1 || $limit > 500
            || $minimumAgeSeconds < 60 || $minimumAgeSeconds > 2592000) {
            throw SifException::validation('Invalid payment audit reconciliation bounds');
        }
        $statement = $db->prepare(
            "SELECT ID, UUID_EVENT, UUID_PAYMENT, PAYMENT_IDEMPOTENCY_KEY, REQUEST_ID, CORRELATION_ID,
                    ACTION, SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE,
                    ACTOR_ID, ACTOR_ROLE, REASON_CODE, CHANGESET_JSON
             FROM payment_action_event
             WHERE ID > ? AND RESULT = 'REQUESTED' AND IS_TERMINAL = 0
               AND RECORDED_AT < DATE_SUB(CURRENT_TIMESTAMP(6), INTERVAL ? SECOND)
             ORDER BY ID LIMIT " . ($limit + 1)
        );
        $statement->execute([$afterId, $minimumAgeSeconds]);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        return ['requests' => $rows, 'has_more' => $hasMore,
            'next_after_id' => $rows === [] ? $afterId : (int) $rows[array_key_last($rows)]['ID']];
    }

    public function classify(\PDO $db, array $request): string
    {
        // REQUEST_ID has an index. Exact comparisons below also defend against
        // case-insensitive database collations. Cap pathological reused IDs.
        $statement = $db->prepare(
            'SELECT UUID_EVENT, UUID_PAYMENT, PAYMENT_IDEMPOTENCY_KEY, REQUEST_ID, CORRELATION_ID, ACTION, RESULT, IS_TERMINAL,
                    SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE, ACTOR_ID,
                    ACTOR_ROLE, REASON_CODE, CHANGESET_JSON
             FROM payment_action_event WHERE REQUEST_ID = ? ORDER BY ID LIMIT 1001'
        );
        $statement->execute([$request['REQUEST_ID']]);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) > 1000) {
            return 'AMBIGUOUS';
        }
        $linked = ($this->metadata($request)['_uc086']['version'] ?? null) === 1;
        $requested = 0;
        $terminals = 0;
        foreach ($rows as $row) {
            foreach (['REQUEST_ID', 'CORRELATION_ID', 'SOURCE_ENVIRONMENT', 'SOURCE_CHANNEL',
                'ACTOR_TYPE', 'ACTOR_ID', 'ACTOR_ROLE', 'REASON_CODE'] as $field) {
                if (($row[$field] ?? null) !== ($request[$field] ?? null)) {
                    continue 2;
                }
            }
            if ($linked) {
                $trace = $this->metadata($row)['_uc086'] ?? [];
                if (($trace['version'] ?? null) === 1
                    && ($trace['request_event_uuid'] ?? null) === $request['UUID_EVENT']
                    && (int) $row['IS_TERMINAL'] === 1
                    && ($row['ACTION'] === $request['ACTION']
                        || ($request['ACTION'] === 'CREATE_REQUEST' && in_array($row['ACTION'],
                            ['CREATE', 'IDEMPOTENCY_REUSE', 'VALIDATION_REJECTED', 'ACCESS_DENIED', 'MARK_ERROR'], true)))) {
                    $terminals++;
                }
                continue;
            }
            if (($this->metadata($row)['_uc086']['version'] ?? null) === 1) {
                continue;
            }
            foreach (['UUID_PAYMENT', 'PAYMENT_IDEMPOTENCY_KEY'] as $field) {
                if (($row[$field] ?? null) !== null && ($request[$field] ?? null) !== null
                    && $row[$field] !== $request[$field]) {
                    continue 2;
                }
            }
            // Historical producers sometimes use CREATE_REQUEST -> CREATE.
            $actions = $request['ACTION'] === 'CREATE_REQUEST'
                ? ['CREATE_REQUEST', 'CREATE', 'IDEMPOTENCY_REUSE', 'VALIDATION_REJECTED', 'ACCESS_DENIED']
                : [$request['ACTION']];
            if (!in_array($row['ACTION'], $actions, true)) {
                continue;
            }
            if ((int) $row['IS_TERMINAL'] === 0 && $row['RESULT'] === 'REQUESTED') {
                $requested++;
            } elseif ((int) $row['IS_TERMINAL'] === 1) {
                // New linked terminals cannot close a historical request.
                if (($this->metadata($row)['_uc086']['request_event_uuid'] ?? null) === null) {
                    $terminals++;
                }
            }
        }
        if ($linked) {
            return $terminals === 1 ? 'COMPLETE' : ($terminals === 0 ? 'MISSING_TERMINAL' : 'AMBIGUOUS');
        }
        if ($requested === 1 && $terminals === 1) {
            return 'LEGACY_MATCHED';
        }
        return $terminals === 0 ? 'MISSING_TERMINAL' : 'AMBIGUOUS';
    }

    private function metadata(array $row): array
    {
        $decoded = json_decode((string) ($row['CHANGESET_JSON'] ?? ''), true);
        return is_array($decoded) ? $decoded : [];
    }
}
