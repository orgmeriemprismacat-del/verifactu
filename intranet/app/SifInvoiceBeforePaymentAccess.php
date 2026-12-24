<?php

final class SifInvoiceBeforePaymentAccess
{
    private const PAGE_URL = '/alumnes/genera-factura-abans-pagar/';
    private const CSRF_SESSION_KEY = 'sif_uc004_csrf';
    private const CSRF_CREATED_KEY = 'sif_uc004_csrf_created_at';
    private const CSRF_TTL_SECONDS = 7200;

    // A single operator-controlled switch; no implicit enablement from GET,
    // a legacy E_FACT value or the fiscal AEAT/QR flags.
    public static function devEnabled(): bool
    {
        try {
            require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
            IntranetRuntimeEnvironment::load();
            return getenv('SIF_ENV') === 'development'
                && getenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED') === '1'
                && in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true);
        } catch (Throwable) {
            return false;
        }
    }

    /** Authenticate via the prepared session, not a stale serialized Intranet. */
    public static function devUser(bool $edit = false): Usuari
    {
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        LegacyInvoiceReadAuthorization::assertCanView($user, self::PAGE_URL);
        if (!$edit) return $user;
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__ . '/IntranetRbacAuthorization.php';
            IntranetRbacAuthorization::withConnection(static function (IntranetRbacAuthorization $reader) use ($user): void {
                $reader->assertUsernameRoute(IntranetRbacAuthorization::username($user), self::PAGE_URL, 'EDIT');
            });
        } else {
            $connection = new ConnexioIntranet();
            try {
                $connection->connectarBD();
                $stmt = $connection->prepare('SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2');
                $route = self::PAGE_URL;
                $stmt->bind_param('s', $route);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows !== 1) throw new RuntimeException('UC004 edit policy missing or ambiguous', 403);
                $stmt->bind_result($roles);
                if (!$stmt->fetch() || !is_string($roles) || trim($roles) === '' || !$user->tePermisVisualitzacio($roles)) {
                    throw new RuntimeException('Invoice-before-payment edit permission denied', 403);
                }
            } finally {
                if (isset($connection->connexio) && $connection->connexio instanceof mysqli) {
                    $connection->closeStmt();
                    $connection->desconectarBD();
                }
            }
        }
        return $user;
    }

    public static function devActor(Usuari $user): array
    {
        [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);
        $roles = array_map(static fn(string $role): string => strtoupper(trim($role)), $roles);
        if ($actorId === '' || strlen($actorId) > 120 || preg_match('/[\x00-\x1F\x7F]/', $actorId)
            || $roles === [] || in_array('', $roles, true)) {
            throw new RuntimeException('Invalid UC004 actor', 401);
        }
        foreach ($roles as $role) {
            if (preg_match('/[\x00-\x1F\x7F,]/', $role)) throw new RuntimeException('Invalid UC004 role', 401);
        }
        return ['actor_id' => $actorId, 'roles' => array_values(array_unique($roles))];
    }

    public static function resolve(object $user, object $intranet): array
    {
        foreach (['getUsuari', 'getRols', 'tePermisVisualitzacio'] as $method) {
            if (!method_exists($user, $method)) {
                throw new RuntimeException('Authenticated user object is incomplete');
            }
        }

        foreach (['consultaRolsUsuari', 'consultaRolsEdiicio'] as $method) {
            if (!method_exists($intranet, $method)) {
                throw new RuntimeException('Intranet authorization object is incomplete');
            }
        }

        $currentRoles = trim((string) $intranet->consultaRolsUsuari());
        if (method_exists($user, 'replaceRols')) {
            $user->replaceRols($currentRoles);
        }

        $editRoles = trim((string) $intranet->consultaRolsEdiicio(self::PAGE_URL));
        if ($editRoles === '' || !$user->tePermisVisualitzacio($editRoles)) {
            throw new RuntimeException('Invoice-before-payment edit permission denied', 403);
        }

        $actorText = $user->getUsuari();
        $actorId = is_object($actorText) && method_exists($actorText, 'get')
            ? trim((string) $actorText->get())
            : '';

        $roles = $user->getRols();
        if ($actorId === '' || strlen($actorId) > 120
            || preg_match('/[\\x00-\\x1F\\x7F]/', $actorId) === 1
            || !is_array($roles) || $roles === []
        ) {
            throw new RuntimeException('Authenticated actor has no usable identity or roles', 401);
        }

        $normalizedRoles = [];
        foreach ($roles as $role) {
            if (!is_string($role)) {
                throw new RuntimeException('Authenticated actor role is not a string', 401);
            }
            $value = strtoupper(trim($role));
            if ($value !== '') {
                if (preg_match('/[\\x00-\\x1F\\x7F,]/', $value) === 1) {
                    throw new RuntimeException('Authenticated actor role contains unsafe characters', 401);
                }
                $normalizedRoles[$value] = true;
            }
        }

        if ($normalizedRoles === []) {
            throw new RuntimeException('Authenticated actor has no usable roles', 401);
        }

        return [
            'actor_id' => $actorId,
            'roles' => array_keys($normalizedRoles),
            'edit_roles' => $editRoles,
        ];
    }

    public static function csrfToken(): string
    {
        $token = (string) ($_SESSION[self::CSRF_SESSION_KEY] ?? '');
        $createdAt = (int) ($_SESSION[self::CSRF_CREATED_KEY] ?? 0);

        if (
            preg_match('/^[a-f0-9]{64}$/D', $token) !== 1
            || $createdAt <= 0
            || time() - $createdAt > self::CSRF_TTL_SECONDS
        ) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::CSRF_SESSION_KEY] = $token;
            $_SESSION[self::CSRF_CREATED_KEY] = time();
        }

        return $token;
    }

    public static function assertCsrf(array $server): void
    {
        $expected = (string) ($_SESSION[self::CSRF_SESSION_KEY] ?? '');
        $createdAt = (int) ($_SESSION[self::CSRF_CREATED_KEY] ?? 0);
        $received = strtolower(trim((string) ($server['HTTP_X_CSRF_TOKEN'] ?? '')));

        if (
            preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1
            || $createdAt <= 0
            || time() - $createdAt > self::CSRF_TTL_SECONDS
            || preg_match('/^[a-f0-9]{64}$/D', $received) !== 1
            || !hash_equals($expected, $received)
        ) {
            throw new RuntimeException('Invalid or expired CSRF token', 403);
        }
    }
}
