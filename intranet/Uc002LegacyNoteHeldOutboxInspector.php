<?php

declare(strict_types=1);

/**
 * UC-002: read-only inspection of a legacy SAVE_SEND intent.
 *
 * Independent of SIF payment/revenue and of the manual receipt SMTP worker.
 * This class DOES NOT send, claim, retry or change status. HOLD_POLICY remains
 * undeliverable until a separately approved recipient/template policy exists.
 *
 * Lock order follows the note writer: enrollment -> command -> outbox. An
 * initial unlocked lookup discovers the enrollment selector only; every
 * relevant identity and byte hash is revalidated under the enrollment lock.
 */
final class Uc002LegacyNoteHeldOutboxInspector
{
    public function inspect(PDO $web, string $commandUuid): array
    {
        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',
            $commandUuid
        )) {
            throw new InvalidArgumentException('UC002 note intent requires command UUIDv4', 422);
        }
        if ($web->inTransaction()) {
            throw new LogicException('UC002 held-note inspector owns a WEB read transaction');
        }
        $uuid = strtolower($commandUuid);
        // No write is possible from this initial lookup. A vanished/changed
        // outbox entry is rejected after locking the parent enrollment.
        $hint = $this->one($web,
            'SELECT ID_INSC FROM uc002_payment_note_outbox WHERE COMMAND_UUID = ? LIMIT 2',
            [$uuid]);
        $id = $this->id($hint['ID_INSC'] ?? null);
        if (!$web->beginTransaction()) {
            throw new RuntimeException('Cannot begin UC002 note inspection', 503);
        }
        try {
            $enrollment = $this->one($web,
                'SELECT ID, pag_observacions, forma_pagament FROM inscripcions WHERE ID = ? FOR UPDATE',
                [$id]);
            if ($enrollment === null || $this->id($enrollment['ID'] ?? null) !== $id) {
                throw new RuntimeException('UC002 held note source is missing', 409);
            }
            $command = $this->one($web,
                'SELECT ID_INSC, ACTOR_SHA256, ACTION, INTENT_SHA256, BEFORE_SHA256, AFTER_SHA256
                 FROM uc002_payment_note_command WHERE COMMAND_UUID = ? FOR UPDATE',
                [$uuid]);
            $notice = $this->one($web,
                'SELECT ID_INSC, NOTES_SHA256, STATUS
                 FROM uc002_payment_note_outbox WHERE COMMAND_UUID = ? FOR UPDATE',
                [$uuid]);
            if ($command === null || $notice === null
                || $this->id($command['ID_INSC'] ?? null) !== $id
                || $this->id($notice['ID_INSC'] ?? null) !== $id
                || ($command['ACTION'] ?? null) !== 'SAVE_SEND') {
                throw new RuntimeException('UC002 held note command or source changed', 409);
            }
            foreach (['ACTOR_SHA256', 'INTENT_SHA256', 'BEFORE_SHA256', 'AFTER_SHA256'] as $field) {
                if (!$this->hash($command[$field] ?? null)) {
                    throw new RuntimeException('UC002 note command hashes are corrupt', 409);
                }
            }
            if (!$this->hash($notice['NOTES_SHA256'] ?? null)
                || !hash_equals($command['AFTER_SHA256'], $notice['NOTES_SHA256'])
                || !in_array($notice['STATUS'] ?? null, ['HOLD_POLICY', 'CANCELLED'], true)) {
                throw new RuntimeException('UC002 note notification identity is inconsistent', 409);
            }

            $status = (string) $notice['STATUS'];
            if ($status === 'HOLD_POLICY') {
                foreach (['pag_observacions', 'forma_pagament'] as $key) {
                    if (isset($enrollment[$key]) && !is_string($enrollment[$key])) {
                        throw new RuntimeException('UC002 source note is corrupt', 409);
                    }
                }
                $snapshot = [
                    'pagobs' => (string) ($enrollment['pag_observacions'] ?? ''),
                    'comfraccio' => (string) ($enrollment['forma_pagament'] ?? ''),
                ];
                $sourceHash = hash('sha256', json_encode(
                    $snapshot,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
                ));

                if (!hash_equals($sourceHash, $notice['NOTES_SHA256'])) {
                    $status = 'REVIEW_STALE_NOTES';
                } else {
                    // Two active holds for one version are ambiguous even
                    // though the normal writer cancels duplicates. Catch
                    // inconsistent imported/history rows before any delivery.
                    $stmt = $web->prepare(
                        "SELECT COMMAND_UUID FROM uc002_payment_note_outbox
                         WHERE ID_INSC = ? AND NOTES_SHA256 = ? AND STATUS = 'HOLD_POLICY'
                         ORDER BY COMMAND_UUID LIMIT 2 FOR UPDATE"
                    );
                    if (!$stmt instanceof PDOStatement
                        || !$stmt->execute([$id, $sourceHash])) {
                        throw new RuntimeException('UC002 note hold deduplication unavailable', 503);
                    }
                    $holders = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    if (!is_array($holders) || count($holders) !== 1
                        || (string) $holders[0] !== $uuid) {
                        $status = 'REVIEW_DUPLICATE_HOLD';
                    }
                }
            }
            if (!$web->commit()) {
                throw new RuntimeException('UC002 note inspection transaction uncertain', 503);
            }
            return [
                'command_id' => $uuid,
                'id_insc' => $id,
                'status' => $status,
                'delivery_allowed' => false,
                'recipient_approved' => false,
                'mail_sent' => false,
                'economic_mutation_performed' => false,
            ];
        } catch (Throwable $error) {
            if ($web->inTransaction()) $web->rollBack();
            throw $error;
        }
    }

    private function one(PDO $db, string $sql, array $args): ?array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof PDOStatement || !$stmt->execute($args)) {
            throw new RuntimeException('UC002 note inspection read failed', 503);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw new RuntimeException('UC002 note inspection is ambiguous', 409);
        }
        return $rows[0] ?? null;
    }

    private function id(mixed $raw): int
    {
        if ((!is_int($raw) && (!is_string($raw)
                || preg_match('/^[1-9][0-9]*$/D', $raw) !== 1))
            || filter_var($raw, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 2147483647],
            ]) === false) {
            throw new RuntimeException('UC002 note intent is missing exact enrollment identity', 409);
        }
        return (int) $raw;
    }

    private function hash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{64}$/D', $value) === 1;
    }
}
