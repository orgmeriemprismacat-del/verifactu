<?php
declare(strict_types=1);

/**
 * UC-116 metadata-only permission. This does not grant access to evidence
 * bytes or to DECIDE_DISCOUNT, and never derives an actor from a browser ID.
 */
final class UC116DiscountSummaryAccess
{
    public static function actor(bool $sessionRechecked): array
    {
        if (!$sessionRechecked || session_status() !== PHP_SESSION_ACTIVE
            || !is_string($_SESSION['usuari'] ?? null)
            || strlen($_SESSION['usuari']) > 65536) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_SESSION_REQUIRED', 401);
        }
        require_once dirname(__DIR__) . '/Text.php';
        require_once dirname(__DIR__) . '/Usuari.php';
        require_once dirname(__DIR__) . '/SifAuthenticatedActor.php';
        $user = @unserialize($_SESSION['usuari'], [
            'allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64,
        ]);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        // Reuse the legacy source of truth: usuaris.ROLS stores role IDs
        // and intranet.rols maps (ID -> ROL). Session roles were already
        // refreshed from usuaris by comprovarSessio.php. No guessed numeric
        // IDs, default grants, or deployment role-list configuration.
        if (!self::hasMetadataRole($roles)) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_ROLE_REQUIRED', 403);
        }
        return [$actor, $roles];
    }

    /** Resolve only the three business-approved read roles, from Intranet DB. */
    private static function hasMetadataRole(array $roles): bool
    {
        $db = null;
        try {
            require_once dirname(__DIR__) . '/ConnexioIntranet.php';
            $db = new ConnexioIntranet();
            $db->connectarBD();
            $ids = array_values(array_unique(array_map(
                static fn($v): string => trim((string) $v), $roles
            )));
            if ($ids === [] || count($ids) > 32) return false;
            foreach ($ids as $rawId) {
                // Historical role IDs are numeric; reject malformed role
                // tokens rather than comparing names supplied by the client.
                if (!preg_match('/^[1-9][0-9]{0,8}$/D', $rawId)) return false;
                $id = (int) $rawId;
                $stmt = $db->prepare('SELECT ROL FROM rols WHERE ID=?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows !== 1) return false;
                $stmt->bind_result($roleName);
                if (!$stmt->fetch()) return false;
                $db->closeStmt();
                if (in_array(self::canonicalRole((string) $roleName), [
                    'SECRETARIA', 'GESTIO', 'FACTURACIO'
                ], true)) return true;
            }
            return false;
        } catch (Throwable $error) {
            // DB grants/schema unavailable: no reading private student state.
            return false;
        } finally {
            if ($db !== null) {
                try { $db->desconectarBD(); } catch (Throwable $ignored) {}
            }
        }
    }

    /** Canonical human role names from Intranet. No broad substring checks. */
    private static function canonicalRole(string $value): string
    {
        $ascii = strtr(trim($value), [
            'à'=>'a','è'=>'e','é'=>'e','í'=>'i','ï'=>'i','ò'=>'o',
            'ó'=>'o','ú'=>'u','ü'=>'u','ç'=>'c',
            'À'=>'A','È'=>'E','É'=>'E','Í'=>'I','Ï'=>'I','Ò'=>'O',
            'Ó'=>'O','Ú'=>'U','Ü'=>'U','Ç'=>'C',
        ]);
        return strtoupper($ascii);
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_SESSION_REQUIRED', 401);
        }
        $value = $_SESSION['csrf_uc116_discount_summary'] ?? null;
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            $value = bin2hex(random_bytes(32));
            $_SESSION['csrf_uc116_discount_summary'] = $value;
        }
        return $value;
    }

    public static function assertCsrf(mixed $supplied): void
    {
        $expected = $_SESSION['csrf_uc116_discount_summary'] ?? null;
        if (!is_string($supplied) || !is_string($expected)
            || preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
            || !hash_equals($expected, $supplied)) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_CSRF_REQUIRED', 403);
        }
    }

    public static function id(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,9}$/D', $value) !== 1
            || (int) $value > 2147483647) {
            throw new RuntimeException('UC116_DISCOUNT_SUMMARY_ID_INVALID', 422);
        }
        return (int) $value;
    }
}
