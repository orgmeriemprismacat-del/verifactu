<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc002LegacyPaymentNoteCommand.php';
require_once dirname(__DIR__) . '/Uc002LegacyNoteHeldIntentPolicy.php';

/**
 * WEB-only UC-002 note writer. No fiscal, economic or email mutation.
 *
 * Caller MUST supply a dedicated, environment-pinned WEB writer PDO and
 * independently enforce current session, consultation/payment edit ACL,
 * same-origin and CSRF before calling apply(). This service owns the entire
 * WEB transaction; the durable notification intent is in the same commit.
 * HOLD_POLICY deliberately is NOT a deliverable SMTP status.
 */
final class Uc002LegacyPaymentNoteRepository
{
    public function preview(PDO $web, int $idInsc): array
    {
        $row = $this->enrollment($web, $idInsc, false);
        $notes = self::notes($row);
        return [
            'id_insc' => $idInsc,
            'pagobs' => $notes['pagobs'],
            'comfraccio' => $notes['comfraccio'],
            'expected_notes_sha256' => self::fingerprint($notes),
            'mutation_performed' => false,
        ];
    }

    /**
     * $request contains the pure note command and expected_notes_sha256 from
     * preview(). A browser-supplied hash is only a concurrency precondition,
     * NEVER identity, receipt, permission or verification evidence.
     */
    public function apply(PDO $web, array $request, string $actorId): array
    {
        if ($web->inTransaction()) {
            throw new LogicException('UC002 notes writer requires ownership of its WEB transaction');
        }
        $expected = $request['expected_notes_sha256'] ?? null;
        if (!is_string($expected) || preg_match('/^[0-9a-f]{64}$/D', $expected) !== 1) {
            throw new InvalidArgumentException('Cal la versió exacta de les observacions', 422);
        }
        unset($request['expected_notes_sha256']);
        $plan = Uc002LegacyPaymentNoteCommand::prepare($request);
        $actorId = trim($actorId);
        if ($actorId === '' || strlen($actorId) > 120
            || preg_match('/^[A-Za-z0-9_.@-]+$/D', $actorId) !== 1) {
            throw new RuntimeException('Identitat de l’editor absent o invàlida', 403);
        }
        $actorHash = hash('sha256', $actorId);
        $payloadHash = hash('sha256', json_encode([
            'action' => $plan['action'],
            'id_insc' => $plan['id_insc'],
            'expected_notes_sha256' => $expected,
            'notes' => $plan['notes'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        if (!$web->beginTransaction()) {
            throw new RuntimeException('No es pot iniciar la transacció de notes WEB', 503);
        }
        try {
            // Serialize all note commands on the enrollment first. This also
            // avoids cross-command lock-order inversions with WEB projectors.
            $locked = $this->enrollment($web, $plan['id_insc'], true);
            $existing = $this->one($web,
                'SELECT ID_INSC, ACTOR_SHA256, ACTION, INTENT_SHA256, AFTER_SHA256
                 FROM uc002_payment_note_command WHERE COMMAND_UUID = ? FOR UPDATE',
                [$plan['command_id']]);
            if ($existing !== null) {
                if ((int) ($existing['ID_INSC'] ?? 0) !== $plan['id_insc']
                    || ($existing['ACTION'] ?? null) !== $plan['action']
                    || !hash_equals((string) ($existing['ACTOR_SHA256'] ?? ''), $actorHash)
                    || !hash_equals((string) ($existing['INTENT_SHA256'] ?? ''), $payloadHash)) {
                    throw new RuntimeException('La clau de desament correspon a una altra petició', 409);
                }
                // A command replay must still carry a valid recorded
                // post-write fingerprint. Never report success for corrupt
                // immutable command metadata.
                $committedHash = $existing['AFTER_SHA256'] ?? null;
                if (!is_string($committedHash)
                    || preg_match('/^[0-9a-f]{64}$/D', $committedHash) !== 1) {
                    throw new RuntimeException('Corrupt persisted UC002 notes command', 409);
                }
                $notice = $this->notice($web, $plan);
                if (!$web->commit()) {
                    throw new RuntimeException('COMMIT de notes WEB no confirmat', 503);
                }
                return self::result($plan, true, (string) $existing['AFTER_SHA256'], $notice);
            }

            $before = self::notes($locked);
            $beforeHash = self::fingerprint($before);
            if (!hash_equals($expected, $beforeHash)) {
                throw new RuntimeException(
                    'Les observacions han canviat. Rellegiu-les abans de desar.', 409
                );
            }
            $after = array_replace($before, $plan['notes']);
            $afterHash = self::fingerprint($after);
            $map = ['pagobs' => 'pag_observacions', 'comfraccio' => 'forma_pagament'];
            $assignments = [];
            $params = [];
            foreach ($map as $key => $column) {
                if (array_key_exists($key, $plan['notes'])) {
                    $assignments[] = $column . ' = ?';
                    $params[] = $after[$key];
                }
            }
            // At least one note is guaranteed by Uc002LegacyPaymentNoteCommand.
            $params[] = $plan['id_insc'];
            $stmt = $web->prepare('UPDATE inscripcions SET ' . implode(', ', $assignments)
                . ' WHERE ID = ?');
            if (!$stmt->execute($params)) {
                throw new RuntimeException('WEB note UPDATE was not confirmed', 503);
            }
            // A trigger, schema mismatch or constrained database write must
            // never leave the command/outbox claiming bytes not persisted.
            // Re-read in the SAME transaction before registering its hash.
            $reloaded = self::notes($this->enrollment($web, $plan['id_insc'], false));
            if (!hash_equals($afterHash, self::fingerprint($reloaded))) {
                throw new RuntimeException('WEB note state changed during persistence', 409);
            }

            $stmt = $web->prepare(
                'INSERT INTO uc002_payment_note_command
                 (COMMAND_UUID, ID_INSC, ACTOR_SHA256, ACTION,
                  INTENT_SHA256, BEFORE_SHA256, AFTER_SHA256, CREATED_AT)
                 VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))'
            );
            $stmt->execute([
                $plan['command_id'], $plan['id_insc'], $actorHash, $plan['action'],
                $payloadHash, $beforeHash, $afterHash,
            ]);

            // The enrollment row is still locked. Cancel stale unsent
            // note intents in this same COMMIT and prevent a second HOLD for
            // an unchanged version (otherwise a later SMTP worker could
            // deliver duplicate or obsolete observations).
            $notice = (new Uc002LegacyNoteHeldIntentPolicy())->afterNoteWrite(
                $web, $plan['id_insc'], $afterHash,
                $plan['request_notification_after_commit'] === true
            );
            if ($notice !== null) {
                $stmt = $web->prepare(
                    'INSERT INTO uc002_payment_note_outbox
                     (COMMAND_UUID, ID_INSC, NOTES_SHA256, STATUS, CREATED_AT)
                     VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6))'
                );
                $stmt->execute([
                    $plan['command_id'], $plan['id_insc'], $afterHash, $notice,
                ]);
            }

            if (!$web->commit()) {
                throw new RuntimeException('COMMIT de notes WEB no confirmat', 503);
            }
            return self::result($plan, false, $afterHash, $notice);
        } catch (Throwable $error) {
            if ($web->inTransaction()) {
                $web->rollBack();
            }
            throw $error;
        }
    }

    private function notice(PDO $web, array $plan): ?string
    {
        if ($plan['request_notification_after_commit'] !== true) {
            return null;
        }
        $row = $this->one($web,
            'SELECT ID_INSC, STATUS FROM uc002_payment_note_outbox
             WHERE COMMAND_UUID = ? FOR UPDATE', [$plan['command_id']]);
        if ($row === null || (int) ($row['ID_INSC'] ?? 0) !== $plan['id_insc']
            || !in_array($row['STATUS'] ?? null, ['HOLD_POLICY', 'CANCELLED'], true)) {
            throw new RuntimeException('Traça de notificació d’observacions incompleta', 409);
        }
        return (string) $row['STATUS'];
    }

    private function enrollment(PDO $web, int $id, bool $lock): array
    {
        if ($id < 1 || $id > 2147483647) {
            throw new InvalidArgumentException('Inscripció no vàlida', 422);
        }
        $row = $this->one($web,
            'SELECT ID, pag_observacions, forma_pagament
             FROM inscripcions WHERE ID = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$id]);
        if ($row === null || (int) ($row['ID'] ?? 0) !== $id) {
            throw new RuntimeException('Inscripció WEB absent o ambigua', 409);
        }
        return $row;
    }

    private function one(PDO $db, string $sql, array $args): ?array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw new RuntimeException('Lectura d’observacions incompleta o ambigua', 409);
        }
        return $rows[0] ?? null;
    }

    private static function notes(array $row): array
    {
        foreach (['pag_observacions', 'forma_pagament'] as $column) {
            if (isset($row[$column]) && !is_string($row[$column])) {
                throw new RuntimeException('Observacions WEB corruptes', 409);
            }
        }
        return [
            'pagobs' => (string) ($row['pag_observacions'] ?? ''),
            'comfraccio' => (string) ($row['forma_pagament'] ?? ''),
        ];
    }

    private static function fingerprint(array $notes): string
    {
        return hash('sha256', json_encode(
            ['pagobs' => $notes['pagobs'], 'comfraccio' => $notes['comfraccio']],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    private static function result(array $plan, bool $reused, string $after, ?string $notice): array
    {
        return [
            'ok' => true,
            'id_insc' => $plan['id_insc'],
            'command_id' => $plan['command_id'],
            'persisted' => true,
            'idempotency_reused' => $reused,
            'notes_sha256' => $after,
            'notification_intent_saved' => $notice !== null,
            'notification_status' => $notice,
            'notification_queued' => false,
            'mail_sent' => false,
            'economic_mutation_performed' => false,
        ];
    }
}
