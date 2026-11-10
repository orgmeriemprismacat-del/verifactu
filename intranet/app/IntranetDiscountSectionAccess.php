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
        $user = @unserialize($_SESSION['usuari'], [
            'allowed_classes' => [Usuari::class, Text::class], 'max_depth' => 64,
        ]);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        self::authorize($user, $permission);
        return [$actor, $roles];
    }

    /** Authorization is always server-side; never accept permission from POST. */
    public static function authorize(Usuari $user, string $permission): void
    {
        if (!in_array($permission, ['READ', 'WRITE'], true)) {
            throw new InvalidArgumentException('INTRA_DISCOUNTS_PERMISSION_UNKNOWN');
        }
        require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
        LegacyInvoiceReadAuthorization::assertCanView($user, self::ROUTE);
        if ($permission === 'READ') return;

        // Normalized lab policy is itself derived from apartats; no separate
        // environment role list is introduced for editing.
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__ . '/IntranetRbacAuthorization.php';
            IntranetRbacAuthorization::withConnection(
                static function (IntranetRbacAuthorization $reader) use ($user): void {
                    $reader->assertUsernameRoute(
                        IntranetRbacAuthorization::username($user), self::ROUTE, 'WRITE'
                    );
                }
            );
            return;
        }

        require_once __DIR__ . '/ConnexioIntranet.php';
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            $route = self::ROUTE;
            $stmt = $db->prepare(
                'SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2'
            );
            $stmt->bind_param('s', $route);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('INTRA_DISCOUNTS_EDIT_POLICY_MISSING', 403);
            }
            $stmt->bind_result($editRoles);
            if (!$stmt->fetch() || !is_string($editRoles) || trim($editRoles) === ''
                || !$user->tePermisVisualitzacio($editRoles)) {
                throw new RuntimeException('INTRA_DISCOUNTS_EDIT_NOT_GRANTED', 403);
            }
            $db->closeStmt();
        } finally {
            if (isset($db->connexio) && $db->connexio instanceof mysqli) {
                $db->desconectarBD();
            }
        }
    }
}
