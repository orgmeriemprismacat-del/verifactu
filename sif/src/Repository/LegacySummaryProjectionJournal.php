<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** Operational checkpoints only; the corresponding event history is append-only. */
final class LegacySummaryProjectionJournal
{
    public function key(array $payload): string
    {
        return hash('sha256', $this->json($payload));
    }

    public function load(\PDO $db, string $key): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw SifException::validation('Invalid UC-047 projection key');
        }
        $row = $this->query($db, 'SELECT * FROM sif_legacy_summary_projection WHERE PROJECTION_KEY = ?', [$key])
            ->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::notFound('UC-047 projection not found');
        }
        try {
            $payload = json_decode((string) $row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw SifException::conflict('Corrupt UC-047 projection payload');
        }
        if (!is_array($payload) || !hash_equals($key, $this->key($payload))) {
            throw SifException::conflict('UC-047 projection payload hash mismatch');
        }
        // The indexed SIF header is a second copy of immutable payload identity.
        // Do not claim a VALID/VERIFIED projection when UUID_FACTURA or the
        // initiating payment disagree with the hashed source of truth.
        $headerInvoice = $row['UUID_FACTURA'] ?? null;
        $payloadInvoice = $payload['uuid_factura'] ?? null;
        $headerPayment = $row['UUID_PAYMENT'] ?? null;
        $payloadPayment = $payload['uuid_payment'] ?? null;
        if (!is_string($headerInvoice) || !is_string($payloadInvoice)
            || strcasecmp($headerInvoice, $payloadInvoice) !== 0
            || !array_key_exists('uuid_payment', $payload)
            || ($payloadPayment !== null && (!is_string($payloadPayment)
                || !is_string($headerPayment) || strcasecmp($headerPayment, $payloadPayment) !== 0))
            || ($payloadPayment === null && $headerPayment !== null)) {
            throw SifException::conflict('UC-047 projection header/payload identity mismatch');
        }
        return $row + ['payload' => $payload];
    }

    /** Read-only operational view; event history remains fully stored in SIF. */
    public function inspect(\PDO $db, string $key): array
    {
        $row = $this->load($db, $key);
        return ['projection_key' => $key, 'status' => $row['STATUS'],
            'superseded_by' => $row['SUPERSEDED_BY'] ?? null,
            'attempts' => (int) $row['ATTEMPTS'], 'last_error_code' => $row['LAST_ERROR_CODE'],
            'payload' => $row['payload'],
            'relations' => $this->query($db,
                'SELECT SOURCE_TYPE, SOURCE_ID, RESULT, LAST_ERROR_CODE FROM sif_legacy_summary_projection_item
                 WHERE PROJECTION_KEY = ? ORDER BY SOURCE_TYPE, SOURCE_ID', [$key])->fetchAll(\PDO::FETCH_ASSOC),
            'recent_events' => array_reverse($this->query($db,
                'SELECT ID, ACTION, ACTOR_ID, REASON_CODE, OUTCOMES_JSON, CREATED_AT FROM sif_legacy_summary_projection_event
                 WHERE PROJECTION_KEY = ? ORDER BY ID DESC LIMIT 100', [$key])->fetchAll(\PDO::FETCH_ASSOC)),
            'event_limit' => 100];
    }

    /** Caller holds the session lock until after WEB and the terminal checkpoint. */
    public function beginAttempt(\PDO $db, array $payload): string
    {
        $key = $this->key($payload);
        $this->transaction($db, function () use ($db, $key, $payload): void {
            $this->query($db,
                'INSERT INTO sif_legacy_summary_projection (PROJECTION_KEY, UUID_FACTURA, UUID_PAYMENT, PAYLOAD_JSON)
                 VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE PROJECTION_KEY = PROJECTION_KEY',
                [$key, $payload['uuid_factura'], $payload['uuid_payment'], $this->json($payload)]
            );
            $row = $this->load($db, $key);
            if ($this->json($row['payload']) !== $this->json($payload)) {
                throw SifException::conflict('UC-047 immutable projection payload differs');
            }
            if (!in_array($row['STATUS'], ['PENDING', 'RETRY', 'VERIFIED'], true)) {
                throw SifException::conflict('UC-047 projection requires an explicit reviewed reopen');
            }
            // Retried attempts must advance the durable counter before the
            // ATTEMPT event is allowed to claim a new execution.
            $attempts = $row['ATTEMPTS'] ?? null;
            if ((!is_int($attempts) && !is_string($attempts))
                || !ctype_digit((string) $attempts)
                || strlen((string) $attempts) > 18
                // ATTEMPTS is a signed SQL INT, not a PHP 64-bit integer.
                || (int) $attempts >= 2147483647) {
                throw SifException::conflict('UC-047 journal attempt counter is invalid');
            }
            $expectedAttempts = (int) $attempts + 1;
            foreach ($payload['relations'] as $relation) {
                $this->query($db,
                    'INSERT INTO sif_legacy_summary_projection_item (PROJECTION_KEY, SOURCE_TYPE, SOURCE_ID)
                     VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE PROJECTION_KEY = PROJECTION_KEY',
                    [$key, $relation['source_type'], $relation['source_id']]
                );
                // A successful INSERT may still leave the item absent. Fail
                // before any WEB write, instead of discovering it only after
                // the independent WEB transaction has already committed.
                $item = $this->query($db,
                    'SELECT RESULT, LAST_ERROR_CODE FROM sif_legacy_summary_projection_item
                     WHERE PROJECTION_KEY = ? AND SOURCE_TYPE = ? AND SOURCE_ID = ? FOR UPDATE',
                    [$key, $relation['source_type'], $relation['source_id']]
                )->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($item) || !in_array($item['RESULT'] ?? null,
                    ['PENDING', 'RETRY', 'REVIEW_REQUIRED', 'UPDATED', 'ALREADY_SYNCED'], true)) {
                    throw SifException::conflict('UC-047 begin attempt item postcondition failed');
                }
            }
            $this->query($db,
                "UPDATE sif_legacy_summary_projection SET STATUS = 'PENDING', ATTEMPTS = ATTEMPTS + 1,
                 UPDATED_AT = CURRENT_TIMESTAMP(6) WHERE PROJECTION_KEY = ?", [$key]
            );
            $after = $this->load($db, $key);
            if (($after['STATUS'] ?? null) !== 'PENDING'
                || (string) ($after['ATTEMPTS'] ?? '') !== (string) $expectedAttempts) {
                throw SifException::conflict('UC-047 begin attempt postcondition failed');
            }
            $this->event($db, $key, 'ATTEMPT', 'uc047-summary-projector', 'POSTCOMMIT_SUMMARY', null);
        });
        return $key;
    }

    public function finish(\PDO $db, string $key, string $status, array $outcomes, ?string $errorCode): void
    {
        if (!in_array($status, ['VERIFIED', 'RETRY', 'REVIEW_REQUIRED'], true)) {
            throw SifException::validation('Invalid UC-047 checkpoint status');
        }
        // LAST_ERROR_CODE is VARCHAR(40) on both request and item. A VERIFIED
        // acknowledgement cannot carry an error, while retry/review must keep
        // a nonempty safe code; never rely on SQL truncation for audit fields.
        if (($status === 'VERIFIED' && $errorCode !== null)
            || ($status !== 'VERIFIED' && ($errorCode === null
                || preg_match('/^[A-Z][A-Z0-9_]{0,39}$/D', $errorCode) !== 1))) {
            throw SifException::validation('Invalid UC-047 checkpoint error code');
        }
        $this->transaction($db, function () use ($db, $key, $status, $outcomes, $errorCode): void {
            $row = $this->load($db, $key);
            // A terminal result is valid only for the active attempt. Without
            // this fence a stale caller can turn REVIEW_REQUIRED or SUPERSEDED
            // back into VERIFIED without a reviewed reopen/new attempt.
            if (($row['STATUS'] ?? null) !== 'PENDING') {
                throw SifException::conflict('UC-047 terminal checkpoint requires a pending attempt');
            }
            if (count($outcomes) !== count($row['payload']['relations'])) {
                throw SifException::conflict('UC-047 checkpoint must cover every source relation');
            }
            foreach ($row['payload']['relations'] as $index => $relation) {
                $outcome = $outcomes[$index];
                if (($outcome['source_type'] ?? null) !== $relation['source_type']
                    || ($outcome['source_id'] ?? null) !== $relation['source_id']
                    || !in_array($outcome['result'] ?? '', $status === 'VERIFIED'
                        ? ['UPDATED', 'ALREADY_SYNCED'] : [$status], true)) {
                    throw SifException::conflict('UC-047 checkpoint source/result mismatch');
                }
                $this->query($db,
                    'UPDATE sif_legacy_summary_projection_item SET RESULT = ?, LAST_ERROR_CODE = ?,
                     UPDATED_AT = CURRENT_TIMESTAMP(6) WHERE PROJECTION_KEY = ? AND SOURCE_TYPE = ? AND SOURCE_ID = ?',
                    [$outcome['result'], $errorCode, $key, $relation['source_type'], $relation['source_id']]
                );
                // A successful execute() does not prove a matching item still
                // exists. Verify inside this same SIF transaction before a
                // terminal VERIFIED checkpoint can be published.
                $persisted = $this->query($db,
                    'SELECT RESULT, LAST_ERROR_CODE FROM sif_legacy_summary_projection_item
                     WHERE PROJECTION_KEY = ? AND SOURCE_TYPE = ? AND SOURCE_ID = ? FOR UPDATE',
                    [$key, $relation['source_type'], $relation['source_id']]
                )->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($persisted) || ($persisted['RESULT'] ?? null) !== $outcome['result']
                    || ($persisted['LAST_ERROR_CODE'] ?? null) !== $errorCode) {
                    throw SifException::conflict('UC-047 item checkpoint postcondition failed');
                }
            }
            $this->query($db,
                'UPDATE sif_legacy_summary_projection SET STATUS = ?, LAST_ERROR_CODE = ?,
                 UPDATED_AT = CURRENT_TIMESTAMP(6) WHERE PROJECTION_KEY = ?', [$status, $errorCode, $key]
            );
            $header = $this->query($db,
                'SELECT STATUS, LAST_ERROR_CODE FROM sif_legacy_summary_projection
                 WHERE PROJECTION_KEY = ? FOR UPDATE', [$key])->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($header) || ($header['STATUS'] ?? null) !== $status
                || ($header['LAST_ERROR_CODE'] ?? null) !== $errorCode) {
                throw SifException::conflict('UC-047 request checkpoint postcondition failed');
            }
            $this->event($db, $key, $status, 'uc047-summary-projector', $errorCode ?? 'WEB_POSTCONDITIONS_VERIFIED', $outcomes);
        });
    }

    public function reopen(\PDO $db, string $key, string $actor, string $reason): void
    {
        foreach ([$actor, $reason] as $value) {
            if (trim($value) === '' || strlen($value) > 120 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                throw SifException::validation('UC-047 reviewed reopen requires actor and reason');
            }
        }
        $this->transaction($db, function () use ($db, $key, $actor, $reason): void {
            $row = $this->load($db, $key);
            if ($row['STATUS'] !== 'REVIEW_REQUIRED') {
                throw SifException::conflict('Only a reviewed UC-047 conflict may be reopened');
            }
            $this->query($db,
                "UPDATE sif_legacy_summary_projection SET STATUS = 'RETRY', LAST_ERROR_CODE = NULL,
                 UPDATED_AT = CURRENT_TIMESTAMP(6) WHERE PROJECTION_KEY = ?", [$key]
            );
            $after = $this->load($db, $key);
            if (($after['STATUS'] ?? null) !== 'RETRY'
                || ($after['LAST_ERROR_CODE'] ?? null) !== null) {
                throw SifException::conflict('UC-047 reviewed reopen postcondition failed');
            }
            // Do not erase the item evidence of the unresolved conflict.
            $this->event($db, $key, 'REOPEN', trim($actor), trim($reason), null);
        });
    }

    public function supersede(\PDO $db, string $oldKey, string $newKey): void
    {
        if ($oldKey === $newKey) return;
        $this->transaction($db, function () use ($db, $oldKey, $newKey): void {
            $this->query($db, 'SELECT PROJECTION_KEY FROM sif_legacy_summary_projection WHERE PROJECTION_KEY = ? FOR UPDATE', [$oldKey]);
            $old = $this->load($db, $oldKey);
            $new = $this->load($db, $newKey);
            if ($new['STATUS'] !== 'VERIFIED' || strtolower($old['payload']['uuid_factura']) !== strtolower($new['payload']['uuid_factura'])
                || (int) ($new['payload']['revision'] ?? 0) <= (int) ($old['payload']['revision'] ?? 0)) {
                throw SifException::conflict('UC-047 supersession requires a verified newer revision of the same invoice');
            }
            if (!empty($old['SUPERSEDED_BY'])) {
                $existing = $this->load($db, $old['SUPERSEDED_BY']);
                if ((int) ($existing['payload']['revision'] ?? 0) >= (int) $new['payload']['revision']) return;
            }
            $this->query($db, "UPDATE sif_legacy_summary_projection SET STATUS = 'SUPERSEDED', SUPERSEDED_BY = ?,
                UPDATED_AT = CURRENT_TIMESTAMP(6) WHERE PROJECTION_KEY = ?", [$newKey, $oldKey]);
            $after = $this->load($db, $oldKey);
            if (($after['STATUS'] ?? null) !== 'SUPERSEDED'
                || ($after['SUPERSEDED_BY'] ?? null) !== $newKey) {
                throw SifException::conflict('UC-047 supersede postcondition failed');
            }
            // Keep the original per-relation outcomes and add the replacement link.
            $this->event($db, $oldKey, 'SUPERSEDED', 'uc047-summary-projector', 'LATEST_SIF_STATE', ['projection_key' => $newKey]);
        });
    }

    private function event(\PDO $db, string $key, string $action, string $actor, string $reason, ?array $outcomes): void
    {
        $this->query($db,
            'INSERT INTO sif_legacy_summary_projection_event (PROJECTION_KEY, ACTION, ACTOR_ID, REASON_CODE, OUTCOMES_JSON)
             VALUES (?, ?, ?, ?, ?)', [$key, $action, $actor, $reason, $outcomes === null ? null : $this->json($outcomes)]
        );
    }

    private function transaction(\PDO $db, callable $callback): void
    {
        if ($db->inTransaction()) {
            throw SifException::conflict('UC-047 journal requires its own postcommit transaction');
        }
        if (!$db->beginTransaction()) {
            throw SifException::unavailable('UC-047 journal begin failed');
        }
        try {
            $callback();
            if (!$db->commit()) {
                throw SifException::unavailable('UC-047 journal commit failed');
            }
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private function query(\PDO $db, string $sql, array $params): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) {
            throw SifException::unavailable('UC-047 journal persistence unavailable');
        }
        return $stmt;
    }

    private function json(array $payload): string
    {
        $canonical = function (array $value) use (&$canonical): array {
            if (!array_is_list($value)) ksort($value, SORT_STRING);
            foreach ($value as &$item) if (is_array($item)) $item = $canonical($item);
            return $value;
        };
        return json_encode($canonical($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
