<?php

declare(strict_types=1);

/**
 * Pure, non-persisting UC-002 adapter for the legacy modal's ONLY safe
 * non-economic subset. It never authorizes storing WEB enrollment fields.
 *
 * The caller MUST still authenticate the current actor, resolve the
 * enrollment from SIF/WEB, verify its version and permissions and execute
 * a dedicated note-only repository transaction. SAVE_SEND requires an
 * independently keyed notification outbox AFTER the notes COMMIT.
 */
final class Uc002LegacyPaymentNoteCommand
{
    private const ALLOWED = [
        'action', 'id_insc', 'command_id', 'pagobs', 'comfraccio',
    ];

    /**
     * Shared exact enrollment selector for note commands and read-only preview.
     * filter_var() alone converts JSON true and 1.0 to 1: reject these types
     * before any WEB enrollment lookup or transaction.
     */
    public static function enrollmentId(mixed $id): int
    {
        if (is_string($id) && preg_match('/^[1-9][0-9]*$/D', $id) !== 1) {
            throw new InvalidArgumentException('ID d’inscripció no exacte', 422);
        }
        if (!is_int($id) && !is_string($id)) {
            throw new InvalidArgumentException('Falta ID d’inscripció', 422);
        }
        $parsed = filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 2147483647]
        ]);
        if ($parsed === false) {
            throw new InvalidArgumentException('ID d’inscripció fora de rang', 422);
        }
        return (int) $parsed;
    }

    public static function prepare(array $input): array
    {
        foreach (array_keys($input) as $key) {
            if (!in_array($key, self::ALLOWED, true)) {
                throw new InvalidArgumentException(
                    'Aquest consumidor només admet observacions, mai camps econòmics', 422
                );
            }
        }
        $action = $input['action'] ?? null;
        if (!in_array($action, ['SAVE', 'SAVE_SEND'], true)) {
            throw new InvalidArgumentException('Acció d’observacions no vàlida', 422);
        }

        $id = self::enrollmentId($input['id_insc'] ?? null);

        $command = $input['command_id'] ?? null;
        if (!is_string($command) || preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',
            $command
        ) !== 1) {
            throw new InvalidArgumentException('command_id ha de ser UUIDv4', 422);
        }

        if (!array_key_exists('pagobs', $input)
            && !array_key_exists('comfraccio', $input)) {
            throw new InvalidArgumentException('No hi ha observacions per guardar', 422);
        }

        $notes = [];
        foreach (['pagobs', 'comfraccio'] as $field) {
            if (array_key_exists($field, $input)) {
                $value = $input[$field];
                if (!is_string($value)
                    || strlen($value) > 4000
                    || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1
                    || preg_match('//u', $value) !== 1) {
                    throw new InvalidArgumentException('Observacions invàlides', 422);
                }
                $notes[$field] = trim($value);
            }
        }
        if ($action === 'SAVE_SEND'
            && count(array_filter($notes, static fn(string $v): bool => $v !== '')) === 0) {
            throw new InvalidArgumentException('No es pot avisar d’observacions buides', 422);
        }

        $command = strtolower($command);
        return [
            'action' => $action,
            'id_insc' => $id,
            'command_id' => $command,
            'idempotency_key' => 'INTRANET|UC002|NOTES|COMMAND:' . $command,
            'notes' => $notes,
            'request_notification_after_commit' => $action === 'SAVE_SEND',
            'persisted' => false,
            'notification_queued' => false,
            'requires_authoritative_enrollment' => true,
            'requires_note_repository' => true,
        ];
    }
}
