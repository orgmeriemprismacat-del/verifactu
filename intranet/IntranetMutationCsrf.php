<?php

declare(strict_types=1);

/**
 * Session-bound, purpose-scoped CSRF tokens for mutating intranet adapters.
 * This helper is inert until a server-side endpoint explicitly calls it.
 * Callers must independently enforce session authentication, role and origin.
 */
final class IntranetMutationCsrf
{
    private const SESSION_KEY = '_sif_intranet_mutation_csrf';
    private const TTL_SECONDS = 7200;

    public static function token(string $scope): string
    {
        self::requireSession();
        self::validateScope($scope);

        $entry = $_SESSION[self::SESSION_KEY][$scope] ?? null;
        if (!self::validEntry($entry)) {
            $entry = [
                'token' => bin2hex(random_bytes(32)),
                'created_at' => time(),
            ];
            $_SESSION[self::SESSION_KEY][$scope] = $entry;
        }

        return $entry['token'];
    }

    public static function assertValid(string $scope, array $server): void
    {
        self::requireSession();
        self::validateScope($scope);

        if (strtoupper((string) ($server['REQUEST_METHOD'] ?? '')) !== 'POST') {
            throw new RuntimeException('La mutació requereix POST', 405);
        }

        $entry = $_SESSION[self::SESSION_KEY][$scope] ?? null;
        $header = $server['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!self::validEntry($entry)
            || !is_string($header)
            || preg_match('/^[a-f0-9]{64}$/D', $header) !== 1
            || !hash_equals($entry['token'], $header)) {
            throw new RuntimeException('Token CSRF invàlid o caducat', 403);
        }
    }

    private static function requireSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION) || !is_array($_SESSION)) {
            throw new RuntimeException('Sessió no disponible per validar CSRF', 401);
        }
    }

    private static function validateScope(string $scope): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,39}$/D', $scope) !== 1) {
            throw new InvalidArgumentException('Àmbit CSRF no vàlid', 422);
        }
    }

    private static function validEntry(mixed $entry): bool
    {
        if (!is_array($entry)
            || !isset($entry['token'], $entry['created_at'])
            || !is_string($entry['token'])
            || preg_match('/^[a-f0-9]{64}$/D', $entry['token']) !== 1
            || !is_int($entry['created_at'])) {
            return false;
        }

        $now = time();
        return $entry['created_at'] > 0
            && $entry['created_at'] <= $now
            && $now - $entry['created_at'] <= self::TTL_SECONDS;
    }
}
