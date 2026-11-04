<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc002LegacyPaymentNoteCommand.php';

/**
 * Read-only recovery of an uncertain UC-002 SAVE, never a second writer.
 * The caller must revalidate current payment-edit ACL, CSRF and same-origin.
 * A missing command is UNCONFIRMED, NOT proof of rollback or permission to retry.
 * Enrollment -> command lock order matches the note writer.
 */
final class Uc002LegacyNoteSaveInspector
{
    public function inspect(PDO $web, int $idInsc, string $commandId, string $actorId): array
    {
        $id = Uc002LegacyPaymentNoteCommand::enrollmentId($idInsc);
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $commandId) !== 1) {
            throw new InvalidArgumentException('Comanda SAVE no vàlida', 422);
        }
        $actorId = trim($actorId);
        if ($actorId === '' || strlen($actorId) > 120
            || preg_match('/^[A-Za-z0-9_.@-]+$/D', $actorId) !== 1) {
            throw new RuntimeException('Editor de notes no vàlid', 403);
        }
        if ($web->inTransaction()) {
            throw new LogicException('UC002 SAVE inspector requires its own transaction');
        }
        $uuid = strtolower($commandId);
        if (!$web->beginTransaction()) {
            throw new RuntimeException('No es pot iniciar la comprovació SAVE', 503);
        }
        try {
            $enrollment = $this->one($web,
                'SELECT ID, pag_observacions, forma_pagament FROM inscripcions WHERE ID = ? FOR UPDATE',
                [$id]);
            if ($enrollment === null || (int) ($enrollment['ID'] ?? 0) !== $id) {
                throw new RuntimeException('Matrícula WEB absent o ambigua', 409);
            }
            $command = $this->one($web,
                'SELECT ID_INSC, ACTOR_SHA256, ACTION, INTENT_SHA256, BEFORE_SHA256, AFTER_SHA256
                 FROM uc002_payment_note_command WHERE COMMAND_UUID = ? FOR UPDATE',
                [$uuid]);
            $found = $command !== null;
            $current = false;
            if ($found) {
                if ((int) ($command['ID_INSC'] ?? 0) !== $id
                    || ($command['ACTION'] ?? null) !== 'SAVE'
                    || !is_string($command['ACTOR_SHA256'] ?? null)
                    || !hash_equals(hash('sha256', $actorId), $command['ACTOR_SHA256'])) {
                    throw new RuntimeException('La comanda no correspon a aquest desament', 409);
                }
                foreach (['ACTOR_SHA256', 'INTENT_SHA256', 'BEFORE_SHA256', 'AFTER_SHA256'] as $key) {
                    if (!is_string($command[$key] ?? null)
                        || preg_match('/^[a-f0-9]{64}$/D', $command[$key]) !== 1) {
                        throw new RuntimeException('Metadades del SAVE corruptes', 409);
                    }
                }
                foreach (['pag_observacions', 'forma_pagament'] as $key) {
                    if (isset($enrollment[$key]) && !is_string($enrollment[$key])) {
                        throw new RuntimeException('Notes WEB corruptes', 409);
                    }
                }
                $notesHash = hash('sha256', json_encode([
                    'pagobs' => (string) ($enrollment['pag_observacions'] ?? ''),
                    'comfraccio' => (string) ($enrollment['forma_pagament'] ?? ''),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                $current = hash_equals($command['AFTER_SHA256'], $notesHash);
            }
            if (!$web->commit()) {
                throw new RuntimeException('No s’ha pogut confirmar la consulta SAVE', 503);
            }
            return [
                'ok' => true,
                'id_insc' => $id,
                'command_id' => $uuid,
                'status' => !$found ? 'UNCONFIRMED' : ($current ? 'PERSISTED_CURRENT' : 'PERSISTED_SUPERSEDED'),
                'persisted' => $found,
                'retry_allowed' => false,
                'mutation_performed' => false,
                'economic_mutation_performed' => false,
                'notification_queued' => false,
                'mail_sent' => false,
            ];
        } catch (Throwable $error) {
            if ($web->inTransaction()) {
                $web->rollBack();
            }
            throw $error;
        }
    }

    private function one(PDO $web, string $sql, array $args): ?array
    {
        $stmt = $web->prepare($sql);
        if (!$stmt instanceof PDOStatement || !$stmt->execute($args)) {
            throw new RuntimeException('Lectura de comprovació SAVE fallida', 503);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw new RuntimeException('Consulta SAVE ambigua', 409);
        }
        return $rows[0] ?? null;
    }
}
