<?php
declare(strict_types=1);

/**
 * One protected INTRANET-DEV screen, with a temporary DB route transition.
 * The browser receives a clean URL; only one ACL row may exist, under either
 * the migrated canonical URL or the original legacy URL.
 */
final class IntranetAccessManagerRoute
{
    public const CANONICAL = '/superadministracio/gestionar-accessos/';
    public const LEGACY = '/gestionar-accessos.php';

    public static function isProtected(string $url): bool
    {
        return $url === self::CANONICAL || $url === self::LEGACY;
    }

    /** Actual URL from the unique existing ACL row, never a guessed grant. */
    public static function databaseUrl(mysqli $db): string
    {
        $stmt = $db->prepare(
            'SELECT URL FROM apartats WHERE URL IN (?, ?) LIMIT 2'
        );
        $canonical = self::CANONICAL;
        $legacy = self::LEGACY;
        $stmt->bind_param('ss', $canonical, $legacy);
        try {
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('Apartat SUPERADMIN absent o duplicat', 503);
            }
            $stmt->bind_result($url);
            if (!$stmt->fetch() || !is_string($url) || !self::isProtected($url)) {
                throw new RuntimeException('Ruta SUPERADMIN no vàlida', 503);
            }
            return $url;
        } finally {
            $stmt->close();
        }
    }
}
