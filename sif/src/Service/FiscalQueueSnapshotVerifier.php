<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;

/**
 * DEV recovery audit: only SELECTs in the caller's consistent snapshot.
 * This is not a worker, does not claim/send/retry, and outputs no payload,
 * invoice identity, attempt UUID, response data or free-form error.
 */
final class FiscalQueueSnapshotVerifier
{
    private const LIMIT = 20000;
    private const MAX_ISSUES = 100;
    private const STATES = ['PENDING', 'RETRY', 'PROCESSING', 'REVIEW', 'SENT', 'DEAD_LETTER'];
    private const TERMINAL = ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'];

    public function verify(\PDO $db): array
    {
        $records = $this->rows($db, 'SELECT ID, UUID_FACTURA, FISCAL_ORDER, HASH_FACT, HASH_FACT_ANT,
            PAYLOAD_JSON, ESTAT_AEAT, AEAT_RESPONSE_JSON FROM factura_registres ORDER BY ID');
        $queues = $this->rows($db, 'SELECT ID, UUID_FACTURA, STATUS, ATTEMPTS, PAYLOAD_JSON
            FROM fiscal_queue ORDER BY ID');
        $attempts = $this->rows($db, 'SELECT ID, UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID,
            ATTEMPT_NO, STATUS, RESPONSE_JSON, RESPONSE_CODE, RESPONSE_CSV
            FROM aeat_submission_attempt ORDER BY ID');
        return $this->inspect($records, $queues, $attempts);
    }

    private function rows(\PDO $db, string $sql): array
    {
        try {
            if (!$db->inTransaction()) {
                throw new \RuntimeException('Snapshot missing');
            }
            $stmt = $db->query($sql . ' LIMIT ' . (self::LIMIT + 1));
            if ($stmt === false) {
                throw new \RuntimeException('SELECT failed');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) > self::LIMIT || !$db->inTransaction()
                || !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                throw new \RuntimeException('Snapshot incomplete or limit exceeded');
            }
            return $rows;
        } catch (\Throwable) {
            throw SifException::unavailable('Fiscal queue snapshot unavailable or exceeds audit limit');
        }
    }

    private function inspect(array $records, array $queues, array $attempts): array
    {
        $issues = [];
        $issueCount = 0;
        $alerts = [];
        $add = static function (string $code, ?string $order = null) use (&$issues, &$issueCount): void {
            ++$issueCount;
            if (count($issues) < self::MAX_ISSUES) {
                $issues[] = ['code' => $code, 'fiscal_order' => $order];
            }
        };
        $alert = static function (string $code) use (&$alerts): void {
            $alerts[$code] = ($alerts[$code] ?? 0) + 1;
        };
        $byOrder = $byId = $queueBindings = $queuesByOrder = $queueIds = $latest = [];
        $counts = array_fill_keys(self::STATES, 0);
        $hash = new HashCalculator();
        foreach ($records as $record) {
            $order = self::number($record['FISCAL_ORDER']);
            $id = self::number($record['ID']);
            if ($order === null || $id === null || isset($byOrder[$order]) || isset($byId[$id])) {
                $add('RECORD_IDENTITY_INVALID_OR_DUPLICATED', $order);
                continue;
            }
            $byOrder[$order] = $record;
            $byId[$id] = $order;
        }
        foreach ($queues as $queue) {
            $id = self::number($queue['ID']);
            $payload = self::json($queue['PAYLOAD_JSON']);
            $order = self::number($payload['fiscal_order'] ?? null);
            $state = $queue['STATUS'];
            if (is_string($state) && isset($counts[$state])) {
                ++$counts[$state];
            } else {
                $add('QUEUE_STATUS_INVALID', $order);
            }
            if ($id === null || isset($queueIds[$id])) {
                $add('QUEUE_ID_INVALID_OR_DUPLICATED', $order);
                continue;
            }
            $queueIds[$id] = true;
            if (self::number($queue['ATTEMPTS'], true) === null) {
                $add('QUEUE_ATTEMPTS_INVALID', $order);
            }
            $record = $order === null ? null : ($byOrder[$order] ?? null);
            if ($record === null || !is_string($queue['UUID_FACTURA'])
                || $queue['UUID_FACTURA'] !== $record['UUID_FACTURA']
                || ($payload['uuid_factura'] ?? null) !== $record['UUID_FACTURA']) {
                $add('QUEUE_RECORD_BINDING_INVALID', $order);
                continue;
            }
            $frozen = self::json($record['PAYLOAD_JSON']);
            $digest = $record['HASH_FACT'];
            $previous = $record['HASH_FACT_ANT'];
            if ($frozen === null || !is_string($digest)
                || preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1
                || ($previous !== null && (!is_string($previous)
                    || preg_match('/^[a-f0-9]{64}$/D', $previous) !== 1))
                || !hash_equals($digest, $hash->calculate($frozen, $previous))
                || !hash_equals($digest, $hash->calculate($payload, $previous))) {
                $add('QUEUE_PAYLOAD_HASH_MISMATCH', $order);
                continue;
            }
            $queueBindings[$id] = $order;
            $queuesByOrder[$order][] = $id;
            $recordState = $record['ESTAT_AEAT'];
            if ($state === 'SENT' && (!in_array($recordState, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true)
                || self::json($record['AEAT_RESPONSE_JSON']) === null)) {
                $add('SENT_WITHOUT_ACCEPTED_RECORD_RESPONSE', $order);
            }
            if (in_array($state, ['PENDING', 'RETRY', 'PROCESSING'], true) && $recordState !== 'PENDING') {
                $add('ACTIVE_QUEUE_RECORD_STATE_MISMATCH', $order);
            }
            if (in_array($recordState, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true) && $state !== 'SENT') {
                $add('ACCEPTED_RECORD_QUEUE_NOT_SENT', $order);
            }
            if ($state === 'REVIEW' || $state === 'DEAD_LETTER' || $state === 'PROCESSING') {
                $alert('QUEUE_' . $state);
            }
        }
        foreach ($byOrder as $order => $record) {
            $n = count($queuesByOrder[$order] ?? []);
            if ($n !== 1) {
                $add($n === 0 ? 'RECORD_WITHOUT_EXACT_QUEUE' : 'RECORD_WITH_MULTIPLE_QUEUES', (string) $order);
            }
        }

        $attemptIds = $attemptUuids = $attemptNumbers = [];
        foreach ($attempts as $attempt) {
            $id = self::number($attempt['ID']);
            $recordId = self::number($attempt['FACTURA_REGISTRE_ID']);
            $queueId = self::number($attempt['FISCAL_QUEUE_ID']);
            $number = self::number($attempt['ATTEMPT_NO']);
            $uuid = $attempt['UUID_ATTEMPT'];
            $order = $recordId === null ? null : ($byId[$recordId] ?? null);
            if ($id === null || isset($attemptIds[$id]) || !is_string($uuid) || $uuid === ''
                || isset($attemptUuids[$uuid]) || $queueId === null || $number === null || $order === null
                || ($queueBindings[$queueId] ?? null) !== $order
                || isset($attemptNumbers[$recordId][$number])) {
                $add('ATTEMPT_BINDING_INVALID_OR_DUPLICATED', $order);
                continue;
            }
            $attemptIds[$id] = true;
            $attemptUuids[$uuid] = true;
            $attemptNumbers[$recordId][$number] = true;
            $state = $attempt['STATUS'];
            if (!in_array($state, [...self::TERMINAL, 'STARTED', 'FAILED', 'UNCERTAIN'], true)) {
                $add('ATTEMPT_STATUS_INVALID', $order);
            } elseif (in_array($state, self::TERMINAL, true)) {
                $response = self::json($attempt['RESPONSE_JSON']);
                try {
                    if ($response === null) {
                        throw new \RuntimeException('Response absent');
                    }
                    AeatTerminalResponseConsistency::assertConsistent($attempt, $response);
                } catch (\Throwable) {
                    $add('ATTEMPT_TERMINAL_RESPONSE_INCONSISTENT', $order);
                }
            }
            if (!isset($latest[$queueId]) || self::cmp($number, $latest[$queueId]['number']) > 0) {
                $latest[$queueId] = ['number' => $number, 'status' => $state];
            }
        }

        foreach ($queues as $queue) {
            $id = self::number($queue['ID']);
            $order = $id === null ? null : ($queueBindings[$id] ?? null);
            if ($order === null) {
                continue;
            }
            $state = $queue['STATUS'];
            $recordState = $byOrder[$order]['ESTAT_AEAT'];
            $last = $latest[$id]['status'] ?? null;
            if ($last === 'STARTED' || $last === 'UNCERTAIN') {
                $alert('ATTEMPT_OUTCOME_UNCERTAIN');
            }
            if (in_array($recordState, self::TERMINAL, true)) {
                if ($last === null) {
                    // Historic terminal records may predate the attempt ledger.
                    // Do not infer proof or silently relabel them.
                    $alert('TERMINAL_ATTEMPT_EVIDENCE_MISSING');
                } elseif ($last !== $recordState) {
                    $add('LATEST_ATTEMPT_RECORD_STATE_MISMATCH', $order);
                }
            } elseif (in_array($last, self::TERMINAL, true)) {
                $alert('TERMINAL_ATTEMPT_NOT_PROJECTED');
            }
        }

        return [
            'status' => $issueCount !== 0 ? 'FAIL' : ($alerts !== [] ? 'REVIEW' : 'PASS'),
            'bindings_verified' => $issueCount === 0,
            'record_count' => count($records), 'queue_count' => count($queues),
            'attempt_count' => count($attempts), 'queue_states' => $counts,
            'issues' => $issues, 'issue_count' => $issueCount,
            'issues_truncated' => $issueCount > count($issues),
            'attention' => $alerts,
            'remote_acceptance_proven' => false,
        ];
    }

    private static function json(mixed $raw): ?array
    {
        if (!is_string($raw)) {
            return null;
        }
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            return is_array($data) && !array_is_list($data) ? $data : null;
        } catch (\JsonException) {
            return null;
        }
    }

    private static function number(mixed $value, bool $zero = false): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        return is_string($value) && preg_match($zero ? '/^(0|[1-9][0-9]*)$/D' : '/^[1-9][0-9]*$/D', $value) === 1
            && self::cmp($value, '9223372036854775807') <= 0 ? $value : null;
    }

    private static function cmp(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }
}
