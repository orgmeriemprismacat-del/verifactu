<?php
declare(strict_types=1);

require_once __DIR__ . '/SifAuthenticatedActor.php';

/**
 * Canonical payment-link backoffice permission in intra_dev.apartats.
 *
 * Never infer a WRITE grant from a menu link, an environment role allowlist,
 * a session-stored Intranet object, or a browser-provided role.
 */
final class IntranetPaymentLinkAuthorization
{
    public const ROUTE = '/facturacio-sif-bloquejar-enllac.php';

    /**
     * This is NOT a user role. It is a signed internal-API assertion issued
     * only after the current INTRA database grants VIEW + EDIT to the actor.
     * SIF verifies this assertion in the HMAC-protected roles header.
     */
    public const SIGNED_PERMISSION = 'INTRANET_PAYMENT_LINK_REVOCATION_GRANTED';

    public static function open(): Usuari
    {
        $root = dirname(__DIR__);
        if (!@chdir($root)) {
            throw new RuntimeException('Arrel privada de la intranet no disponible', 503);
        }

        // The bootstrap revalidates the credential and reloads current roles.
        $configOk = false;
        $level = ob_get_level();
        ob_start();
        try {
            require $root . '/app/inc/comprovarSessio.php';
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        if (!$configOk || session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Sessió de la intranet no autoritzada', 401);
        }
        $lastSeen = $_SESSION['dev_seen_at'] ?? null;
        if (!is_int($lastSeen) || $lastSeen > time()
            || time() - $lastSeen > 1800) {
            throw new RuntimeException('La sessió DEV ha caducat', 401);
        }
        $serialized = $_SESSION['usuari'] ?? null;
        $user = SifAuthenticatedActor::fromSerializedSession($serialized);
        self::assertCanWrite($user);
        return $user;
    }

    /** Fixed DEV origin is part of the trusted host contract, not a role flag. */
    public static function assertSameOrigin(): void
    {
        if (!in_array((string) ($_SERVER['HTTP_HOST'] ?? ''), [
            'intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'
        ], true)) {
            throw new RuntimeException('Origen de la intranet no autoritzat', 403);
        }
        if (strtolower(trim((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')))
            !== 'xmlhttprequest') {
            throw new RuntimeException('Petició AJAX requerida', 403);
        }
        $expected = 'https://intranet-dev.prisma.cat';
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        if ($origin === '' && $referer === '') {
            throw new RuntimeException('Origen de la petició no identificat', 403);
        }
        if ($origin !== '' && !hash_equals($expected, $origin)) {
            throw new RuntimeException('Origen de la petició no autoritzat', 403);
        }
        if ($referer !== '') {
            $parts = parse_url($referer);
            if (!is_array($parts)
                || ($parts['scheme'] ?? null) !== 'https'
                || ($parts['host'] ?? null) !== 'intranet-dev.prisma.cat'
                || isset($parts['user']) || isset($parts['pass'])
                || (isset($parts['port']) && $parts['port'] !== 443)
                || isset($parts['fragment'])) {
                throw new RuntimeException('Referència de la petició no autoritzada', 403);
            }
        }
    }

    public static function assertCanWrite(object $user): void
    {
        if (!method_exists($user, 'getRols')) {
            throw new RuntimeException('Identitat no vàlida', 401);
        }
        $roles = $user->getRols();
        if (!is_array($roles) || $roles === []) {
            throw new RuntimeException('Usuari sense rols vigents', 403);
        }

        require_once __DIR__ . '/ConnexioIntranet.php';
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            $query = $db->prepare(
                'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2'
            );
            $route = self::ROUTE;
            $query->bind_param('s', $route);
            $query->execute();
            $query->store_result();
            if ($query->num_rows !== 1) {
                throw new RuntimeException('Apartat de pagaments no registrat o duplicat', 503);
            }
            $query->bind_result($view, $edit);
            if (!$query->fetch()) {
                throw new RuntimeException('Permisos de l’apartat no disponibles', 503);
            }
            if (!self::canWrite($roles, (string) $view, (string) $edit)) {
                throw new RuntimeException('No tens permís per anul·lar enllaços de pagament', 403);
            }
        } finally {
            try { $db->closeStmt(); } catch (Throwable) {}
            $db->desconectarBD();
        }
    }

    /** Pure ACL policy for unit tests; never a substitute for querying DB. */
    public static function canWrite(array $roles, string $view, string $edit): bool
    {
        return self::matches($roles, $view) && self::matches($roles, $edit);
    }

    private static function matches(array $currentRoles, string $acl): bool
    {
        $current = [];
        foreach ($currentRoles as $role) {
            $role = (string) $role;
            if (preg_match('/^[1-9][0-9]{0,9}$/D', $role) === 1) {
                $current[$role] = true;
            }
        }
        foreach (explode('|', $acl) as $allowed) {
            $allowed = trim($allowed);
            if (preg_match('/^[1-9][0-9]{0,9}$/D', $allowed) === 1
                && isset($current[$allowed])) {
                return true;
            }
        }
        return false;
    }

    public static function signedRolesFor(object $user): array
    {
        self::assertCanWrite($user);
        [, $roles] = SifAuthenticatedActor::fromUser($user);
        $roles[] = self::SIGNED_PERMISSION;
        return array_values(array_unique($roles));
    }
}
