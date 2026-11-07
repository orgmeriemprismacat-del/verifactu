<?php
declare(strict_types=1);

/**
 * One protected INTRANET-DEV screen under the existing Developer section.
 * During the DB transition, the old top-level and PHP URLs remain aliases.
 * Only one actual ACL row may exist across these three routes.
 */
final class IntranetAccessManagerRoute
{
    public const CANONICAL = '/developer/gestionar-accessos/';
    public const PREVIOUS_CANONICAL = '/superadministracio/gestionar-accessos/';
    public const LEGACY = '/gestionar-accessos.php';

    public static function isProtected(string $url): bool
    {
        return in_array($url, [self::CANONICAL, self::PREVIOUS_CANONICAL, self::LEGACY], true);
    }

    /** Actual URL from the unique existing ACL row, never a guessed grant. */
    public static function databaseUrl(mysqli $db): string
    {
        $stmt = $db->prepare(
            'SELECT URL FROM apartats WHERE URL IN (?, ?, ?) LIMIT 2'
        );
        $canonical = self::CANONICAL;
        $previous = self::PREVIOUS_CANONICAL;
        $legacy = self::LEGACY;
        $stmt->bind_param('sss', $canonical, $previous, $legacy);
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
