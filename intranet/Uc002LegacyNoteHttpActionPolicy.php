<?php

declare(strict_types=1);

/**
 * UC-002 HTTP release boundary for textual notes.
 *
 * SAVE_SEND exists in the pure staging service only for a future approved
 * notification contract. It MUST NOT become remotely invokable just because
 * the independent note endpoint's HTTP 503 gate is eventually reviewed.
 * Keep the allowlist constant in code, not configurable by env or the client.
 */
final class Uc002LegacyNoteHttpActionPolicy
{
    public static function authorize(array $request): string
    {
        $action = $request['action'] ?? null;
        if ($action === 'SAVE_SEND') {
            throw new RuntimeException('Desar i enviar observacions encara no està autoritzat', 403);
        }
        if (!is_string($action) || !in_array($action, ['PREVIEW', 'SAVE', 'INSPECT_HOLD', 'INSPECT_SAVE'], true)) {
            throw new InvalidArgumentException('Acció de notes no autoritzada', 422);
        }
        return $action;
    }
}
