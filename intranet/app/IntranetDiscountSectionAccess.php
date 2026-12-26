<?php
declare(strict_types=1);

/**
 * Canonical INTRA-DEV authorization for the Validar descomptes section.
 *
 * The only business-role policy is intra_dev.apartats:
 * ROLS_VISUALITZAR for READ and ROLS_EDITAR for WRITE.
 * Session credentials and current roles must have been rechecked first.
 * Operational feature switches and SIF case-scoped evidence grants are not
 * alternative role lists and never bypass this authorization.
 */
final class IntranetDiscountSectionAccess
{
    public const ROUTE = '/alumnes/validar-descomptes/';
    public const HISTORY_ROUTE = '/dades/historic/validacio-descomptes/';

    /** @return array{0:string,1:list<string>} Actor and current session roles */
    public static function actor(bool $sessionRechecked, string $permission = 'READ'): array
    {
        if (!in_array($permission, ['READ', 'WRITE'], true)) {
            throw new InvalidArgumentException('INTRA_DISCOUNTS_PERMISSION_UNKNOWN');
        }
        if (!$sessionRechecked || session_status() !== PHP_SESSION_ACTIVE
            || !is_string($_SESSION['usuari'] ?? null)
            || strlen($_SESSION['usuari']) > 65536) {
            throw new RuntimeException('INTRA_DISCOUNTS_SESSION_REQUIRED', 401);
        }

        require_once __DIR__ . '/Text.php';
        require_once __DIR__ . '/Usuari.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        self::authorize($user, $permission);
        // HMAC signs this assertion together with the actor and payload. SIF
        // independently re-reads usuaris/apartats before accepting it; this is
        // neither a persisted role nor a wildcard permission for other APIs.
        $roles[] = 'INTRANET_DISCOUNTS_READ_GRANTED';
        if ($permission === 'WRITE') $roles[] = 'INTRANET_DISCOUNTS_WRITE_GRANTED';
        return [$actor, $roles];
    }

    /** The two ACL columns in apartats are the entire route permission policy. */
    public static function authorize(Usuari $user, string $permission): void
    {
        self::authorizeRoute($user, $permission, self::ROUTE);
    }

    /**
     * Reuse the exact apartats reader for the relocated, read-only history.
     * Route selection is a server-side allowlist, never a browser parameter.
     * Authorizing history does not issue the validation section's SIF assertions.
     */
    public static function authorizeRoute(Usuari $user, string $permission, string $route): void
    {
        if (!in_array($permission, ['READ', 'WRITE'], true)) {
            throw new InvalidArgumentException('INTRA_DISCOUNTS_PERMISSION_UNKNOWN');
        }
        if (!in_array($route, [self::ROUTE, self::HISTORY_ROUTE], true)
            || ($route === self::HISTORY_ROUTE && $permission !== 'READ')) {
            throw new RuntimeException('INTRA_DISCOUNTS_ROUTE_PERMISSION_DENIED', 403);
        }
        $raw = $user->getRols();
        if (!is_array($raw) || $raw === [] || count($raw) > 32) {
            throw new RuntimeException('INTRA_DISCOUNTS_CURRENT_ROLES_REQUIRED', 403);
        }
        $roles = [];
        foreach ($raw as $item) {
            $role = trim((string) $item);
            if (preg_match('/^(0|[1-9][0-9]{0,9})$/D', $role) !== 1
                || (float) $role > 2147483647) {
                throw new RuntimeException('INTRA_DISCOUNTS_CURRENT_ROLES_INVALID', 403);
            }
            $roles[$role] = $role;
        }

        require_once __DIR__ . '/ConnexioIntranet.php';
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            if (in_array(getenv('SIF_ENV'),['preproduction','production'],true)) {
                $identity=$db->connexio->query('SELECT DATABASE()');
                if (!$identity instanceof mysqli_result || ($identity->fetch_row()[0]??null)!==
                    (getenv('SIF_ENV')==='preproduction'?'intra_pre':'intranet_prisma'))
                    throw new RuntimeException('INTRA_DISCOUNTS_DATABASE_MISMATCH',503);
                $identity->free();
            }
            $stmt = $db->prepare(
                'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2'
            );
            $stmt->bind_param('s', $route);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('INTRA_DISCOUNTS_ROUTE_POLICY_MISSING', 403);
            }
            $stmt->bind_result($readAcl, $writeAcl);
            if (!$stmt->fetch()) {
                throw new RuntimeException('INTRA_DISCOUNTS_ROUTE_POLICY_UNAVAILABLE', 503);
            }
            $db->closeStmt();

            $allowed = static function (mixed $acl) use ($roles): bool {
                if (!is_string($acl) || trim($acl) === '') return false;
                $permitted = [];
                foreach (explode('|', $acl) as $entry) {
                    $token = trim($entry);
                    // Legacy apartats allows a trailing |; empty entries grant nothing.
                    if ($token === '') continue;
                    if (preg_match('/^(0|[1-9][0-9]{0,9})$/D', $token) !== 1
                        || (float) $token > 2147483647) return false;
                    $permitted[$token] = true;
                }
                return array_intersect_key($roles, $permitted) !== [];
            };

            if (!$allowed($readAcl) || ($permission === 'WRITE' && !$allowed($writeAcl))) {
                throw new RuntimeException('INTRA_DISCOUNTS_ROUTE_PERMISSION_DENIED', 403);
            }
        } finally {
            if (isset($db->connexio) && $db->connexio instanceof mysqli) {
                $db->desconectarBD();
            }
        }
    }
}

