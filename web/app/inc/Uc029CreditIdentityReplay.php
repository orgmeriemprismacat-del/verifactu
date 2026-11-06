<?php
declare(strict_types=1);

/**
 * Dedicated WEB nonce replay journal. Claim before SIF lookup, in autocommit.
 * A failed SIF lookup is still spent: user must reauthenticate via the portal.
 * No student identifiers, credit IDs, NIFs or economic data are persisted here.
 */
final class Uc029CreditIdentityReplay
{
    public static function claim(string $nonce, callable $durableInsert): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $nonce) !== 1) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
        if ($durableInsert(hash('sha256', $nonce)) !== true) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
    }

    public static function claimMysql(mysqli $db, string $nonce, int $expiresAt): void
    {
        if ($expiresAt <= time() || $expiresAt > time() + 120) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
        $state = $db->query('SELECT @@session.autocommit');
        $row = $state === false ? false : $state->fetch_row();
        if ($state !== false) $state->free();
        if (!is_array($row) || (string) ($row[0] ?? '') !== '1') {
            throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
        }
        self::claim($nonce, static function (string $hash) use ($db, $expiresAt): bool {
            $stmt = $db->prepare(
                'INSERT INTO uc029_credit_identity_nonce (NONCE_SHA256, EXPIRES_AT) ' .
                'VALUES (?, FROM_UNIXTIME(?))'
            );
            if ($stmt === false) {
                throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
            }
            try {
                if (!$stmt->bind_param('si', $hash, $expiresAt)) return false;
                try {
                    return $stmt->execute() && $stmt->affected_rows === 1;
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062) return false;
                    throw $e;
                }
            } finally {
                $stmt->close();
            }
        });
    }
}
