<?php
declare(strict_types=1);

require_once __DIR__ . '/SifAuthenticatedActor.php';
require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
require_once __DIR__ . '/IntranetMutationCsrf.php';

final class DeveloperInvoiceAssignmentAccess
{
    public const ROUTE = '/developer/assignar-factura-inscripcions/';
    public const CSRF = 'developer_invoice_assignment';
    private const OWNER = 'meriem_developer';

    public static function permitted(string $actor, array $roles, string $roleId, string $view, string $edit): bool
    {
        if ($actor !== self::OWNER || preg_match('/^[1-9][0-9]{0,9}$/D', $roleId) !== 1) return false;
        // Exact ACLs: adding an unrelated role must not open this tool.
        if ($view !== $roleId || $edit !== $roleId) return false;
        foreach ($roles as $role) {
            if ((is_int($role) || is_string($role)) && (string)$role === $roleId) return true;
        }
        return false;
    }

    public static function visible(mysqli $db, string $actor, array $roles): bool
    {
        if ($actor !== self::OWNER || getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_DEVELOPER_INVOICE_ASSIGNMENT_READ_ENABLED') !== '1') return false;
        try {
            // Validate the actual private DEV database, not just a role ID.
            $path = dirname(__DIR__) . '/private/config/intra-dev-access.json';
            if (!is_file($path) || is_link($path)) return false;
            $scope = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
            $identity = $db->query('SELECT DATABASE(), @@server_uuid')->fetch_row();
            if (($scope['format'] ?? null) !== 'PRISMA_INTRA_DEV_ACCESS_V2'
                || !is_string($scope['server_uuid'] ?? null)
                || $identity !== ['intra_dev', $scope['server_uuid']]) return false;
            // Do not infer the role from the Developer menu or SUPERADMIN.
            $role = $db->query("SELECT ID FROM rols WHERE UPPER(TRIM(ROL))='DEVELOPER' LIMIT 2");
            if ($role->num_rows !== 1) return false;
            $roleId = (string)$role->fetch_row()[0];
            $stmt = $db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
            $route = self::ROUTE;
            try {
                $stmt->bind_param('s', $route);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows !== 1) return false;
                $stmt->bind_result($view, $edit);
                return $stmt->fetch() && self::permitted($actor, $roles, $roleId, (string)$view, (string)$edit);
            } finally { $stmt->close(); }
        } catch (Throwable) { return false; }
    }

    public static function open(): array
    {
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV') !== 'development' || getenv('INTRA_DEVELOPER_INVOICE_ASSIGNMENT_READ_ENABLED') !== '1'
            || !in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat','intranet-dev.prisma.cat:443'], true)) {
            throw new RuntimeException('Disponible només a DEV', 404);
        }
        $root = dirname(__DIR__);
        if (!chdir($root)) throw new RuntimeException('Runtime indisponible', 503);
        $configOk = false;
        require $root . '/app/inc/comprovarSessio.php';
        $seen = $_SESSION['dev_seen_at'] ?? null;
        if (!$configOk || session_status() !== PHP_SESSION_ACTIVE || !is_int($seen)
            || $seen > time() || time() - $seen > 1800) throw new RuntimeException('Sessió no vàlida', 401);
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        $reader = new ConnexioIntranet();
        try {
            $reader->connectarBD();
            if (!$reader->connexio instanceof mysqli || !self::visible($reader->connexio, $actor, $roles)) {
                throw new RuntimeException('Accés denegat', 403);
            }
        } finally { $reader->desconectarBD(); }
        $_SESSION['dev_seen_at'] = time();
        return [$user, $actor, $roles];
    }

    /** Exact PAY DEV endpoints. Do not send signed actor or fiscal data to PROD. */
    public static function assertReadEndpoint(mixed $url, mixed $signedPath, string $expectedPath): void
    {
        if (!is_string($url) || $url !== 'https://pay-dev.prisma.cat'.$expectedPath
            || $signedPath !== $expectedPath) throw new RuntimeException('Ruta SIF DEV no verificada',503);
    }

    public static function assertPost(array $server, array $post, string $token): void
    {
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($server['HTTP_ORIGIN'] ?? '') !== 'https://intranet-dev.prisma.cat'
            || strtolower(trim(explode(';', (string)($server['CONTENT_TYPE'] ?? ''))[0])) !== 'application/x-www-form-urlencoded'
            || (int)($server['CONTENT_LENGTH'] ?? 0) > 16000
            || !is_string($post['csrf'] ?? null) || !hash_equals($token, $post['csrf'])) {
            throw new RuntimeException('Petició no autoritzada', 403);
        }
    }
}
