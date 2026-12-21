<?php

declare(strict_types=1);

require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/Usuari.php';
require_once __DIR__ . '/SifAuthenticatedActor.php';
require_once __DIR__ . '/ConnexioIntranet.php';

/**
 * Autorització comuna dels apartats generals de la intranet.
 *
 * La política de permisos es defineix a la taula apartats:
 *
 * - ROLS_VISUALITZAR: permís de lectura.
 * - ROLS_EDITAR: permís d'escriptura.
 *
 * No substitueix les autoritzacions específiques de VeriFactu.
 */
final class IntranetSectionAccess
{
    public const READ = 'READ';
    public const WRITE = 'WRITE';

    /**
     * Comprova la sessió i autoritza l'accés a un apartat.
     *
     * La ruta ha d'estar definida pel controlador PHP.
     * Mai s'ha de recuperar directament de GET o POST.
     */
    public static function authorize(
        bool $sessionRechecked,
        string $route,
        string $permission = self::READ
    ): Usuari {

        // Validem el tipus de permís sol·licitat.
        if (!in_array(
            $permission,
            [self::READ, self::WRITE],
            true
        )) {
            throw new InvalidArgumentException(
                'INTRANET_PERMISSION_UNKNOWN'
            );
        }

        // Validem el format de la ruta.
        if (
            strlen($route) > 255 ||
            preg_match(
                '~^/(?:[a-zA-Z0-9_-]+/)+$~D',
                $route
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'INTRANET_ROUTE_INVALID'
            );
        }

        // Exigim una sessió activa i revalidada.
        if (
            !$sessionRechecked ||
            session_status() !== PHP_SESSION_ACTIVE
        ) {
            throw new RuntimeException(
                'INTRANET_SESSION_REQUIRED',
                401
            );
        }

        // Reutilitzem la deserialització segura existent.
        $user = SifAuthenticatedActor::fromSerializedSession(
            $_SESSION['usuari'] ?? null
        );

        // Recuperem la identitat i els rols actuals.
        [, $rawRoles] = SifAuthenticatedActor::fromUser($user);

        $roles = self::normalizeRoles($rawRoles);

        // Consultem els permisos de l'apartat.
        [$readAcl, $writeAcl] = self::loadPolicy($route);

        // Totes les operacions requereixen lectura.
        if (!self::hasPermission($roles, $readAcl)) {
            throw new RuntimeException(
                'INTRANET_READ_PERMISSION_DENIED',
                403
            );
        }

        // Les operacions d'escriptura també requereixen edició.
        if (
            $permission === self::WRITE &&
            !self::hasPermission($roles, $writeAcl)
        ) {
            throw new RuntimeException(
                'INTRANET_WRITE_PERMISSION_DENIED',
                403
            );
        }

        return $user;
    }

    /**
     * Normalitza i valida els rols de l'usuari.
     */
    private static function normalizeRoles(array $rawRoles): array
    {
        if ($rawRoles === [] || count($rawRoles) > 32) {
            throw new RuntimeException(
                'INTRANET_CURRENT_ROLES_REQUIRED',
                403
            );
        }

        $roles = [];

        foreach ($rawRoles as $item) {

            if (!is_string($item) && !is_int($item)) {
                throw new RuntimeException(
                    'INTRANET_CURRENT_ROLES_INVALID',
                    403
                );
            }

            $role = trim((string) $item);

            if (!self::isValidRole($role)) {
                throw new RuntimeException(
                    'INTRANET_CURRENT_ROLES_INVALID',
                    403
                );
            }

            $roles[$role] = true;
        }

        return $roles;
    }

    /**
     * Valida un identificador de rol.
     */
    private static function isValidRole(string $role): bool
    {
        return preg_match(
            '/^(0|[1-9][0-9]{0,9})$/D',
            $role
        ) === 1 && (float) $role <= 2147483647;
    }

    /**
     * Recupera la política de permisos des de la BD.
     *
     * La connexió existent selecciona la BD segons l'entorn.
     */
    private static function loadPolicy(string $route): array
    {
        $db = new ConnexioIntranet();

        try {

            $db->connectarBD();

            $stmt = $db->prepare(
                'SELECT ROLS_VISUALITZAR, ROLS_EDITAR
                 FROM apartats
                 WHERE BINARY URL = BINARY ?
                 LIMIT 2'
            );

            if (
                !$stmt->bind_param('s', $route) ||
                !$stmt->execute() ||
                !$stmt->store_result()
            ) {
                throw new RuntimeException(
                    'INTRANET_ROUTE_POLICY_UNAVAILABLE',
                    503
                );
            }

            // La ruta ha de tenir una única configuració.
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException(
                    'INTRANET_ROUTE_POLICY_INVALID',
                    403
                );
            }

            if (
                !$stmt->bind_result($readAcl, $writeAcl) ||
                !$stmt->fetch()
            ) {
                throw new RuntimeException(
                    'INTRANET_ROUTE_POLICY_UNAVAILABLE',
                    503
                );
            }

            return [$readAcl, $writeAcl];

        } finally {

            // Tanquem la connexió encara que hi hagi un error.
            $db->desconectarBD();
        }
    }

    /**
     * Comprova si algun rol de l'usuari està autoritzat.
     */
    private static function hasPermission(
        array $roles,
        mixed $acl
    ): bool {

        if (!is_string($acl) || trim($acl) === '') {
            return false;
        }

        $permitted = [];

        foreach (explode('|', $acl) as $entry) {

            $role = trim($entry);

            // Compatibilitat amb el separador final del sistema antic.
            if ($role === '') {
                continue;
            }

            // Una configuració incorrecta denega l'accés.
            if (!self::isValidRole($role)) {
                return false;
            }

            $permitted[$role] = true;
        }

        return array_intersect_key(
            $roles,
            $permitted
        ) !== [];
    }
}
