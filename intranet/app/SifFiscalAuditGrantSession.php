<?php

declare(strict_types=1);

/** The raw credential is private to the authenticated PHP session, never a URL or DTO. */
final class SifFiscalAuditGrantSession
{
    private const KEY = '_uc035_fiscal_audit_access';
    private const REVISION_KEY = '_uc035_fiscal_audit_access_revision';

    public static function normalize(mixed $access): array
    {
        if (!is_array($access) || count($access) !== 2 || !is_string($access['grant_id'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $access['grant_id']) !== 1
            || !is_string($access['token'] ?? null) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $access['token']) !== 1) {
            throw new InvalidArgumentException('Invalid auditor access credential', 422);
        }
        $bytes = base64_decode(strtr($access['token'], '-_', '+/'), true);
        if (!is_string($bytes) || strlen($bytes) !== 32
            || rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=') !== $access['token']) {
            throw new InvalidArgumentException('Invalid auditor access credential', 422);
        }
        return ['grant_id' => strtolower($access['grant_id']), 'token' => $access['token']];
    }

    public static function read(string $actor): ?array
    {
        self::session();
        if (!array_key_exists(self::KEY, $_SESSION)) return null;
        $entry = $_SESSION[self::KEY];
        if (!is_array($entry) || ($entry['actor_id'] ?? null) !== $actor) {
            unset($_SESSION[self::KEY]);
            return null;
        }
        if (($entry['blocked'] ?? false) === true) {
            throw new RuntimeException('Temporary access must be validated or explicitly cleared', 403);
        }
        try { return self::normalize($entry['access'] ?? null); }
        catch (Throwable) { throw new RuntimeException('Stored auditor access unavailable', 403); }
    }

    public static function hasSelection(string $actor): bool
    {
        self::session();
        $entry = $_SESSION[self::KEY] ?? null;
        if (!is_array($entry) || ($entry['actor_id'] ?? null) !== $actor) {
            unset($_SESSION[self::KEY]);
            return false;
        }
        return true;
    }

    /** An opaque selection revision, unrelated to the credential, safe to return to this session's UI. */
    public static function revision(string $actor): string
    {
        self::session();
        $entry = $_SESSION[self::REVISION_KEY] ?? null;
        if (!is_array($entry) || ($entry['actor_id'] ?? null) !== $actor
            || !is_string($entry['value'] ?? null) || preg_match('/^[a-f0-9]{32}$/D', $entry['value']) !== 1) {
            return self::rotate($actor);
        }
        return $entry['value'];
    }

    /** Admit at most one bind per revision; a late old bind cannot replace a newer selection. */
    public static function beginBind(string $actor, string $expected): void
    {
        self::assertRevisionShape($expected);
        if (!hash_equals(self::revision($actor), $expected)) {
            throw new RuntimeException('Auditor selection changed; review the current selection', 409);
        }
        self::rotate($actor);
        self::block($actor);
    }

    public static function assertRevisionShape(mixed $revision): void
    {
        if (!is_string($revision) || preg_match('/^[a-f0-9]{32}$/D', $revision) !== 1) {
            throw new InvalidArgumentException('Invalid auditor selection revision', 422);
        }
    }

    /** A failed bind must never silently fall back to an actor's wider internal role. */
    public static function block(string $actor): void
    {
        self::session();
        $_SESSION[self::KEY] = ['actor_id' => $actor, 'blocked' => true];
    }

    /** Call only while the session lock is retained and a live signed read has succeeded. */
    public static function bind(string $actor, array $access, array $scope): void
    {
        self::session();
        $access = self::normalize($access);
        if (($scope['kind'] ?? null) !== 'AUDITOR_GRANT' || ($scope['grant_id'] ?? null) !== $access['grant_id']) {
            throw new RuntimeException('Auditor access not confirmed', 502);
        }
        $_SESSION[self::KEY] = ['actor_id' => $actor, 'access' => $access];
    }

    public static function clear(string $actor): void
    {
        self::session();
        unset($_SESSION[self::KEY]);
        // Cancellation is intentional even if a previously admitted bind rotated its nonce.
        self::rotate($actor);
    }

    private static function rotate(string $actor): string
    {
        $revision = bin2hex(random_bytes(16));
        $_SESSION[self::REVISION_KEY] = ['actor_id' => $actor, 'value' => $revision];
        return $revision;
    }

    private static function session(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION) || !is_array($_SESSION)) {
            throw new RuntimeException('Authenticated session required', 401);
        }
    }
}
