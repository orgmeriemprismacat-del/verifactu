<?php

declare(strict_types=1);

/** Explicit UC025/025a session/ACL boundary; never dispatches the legacy monolith. */
final class PaymentReconciliationContext
{
    public const TPV_ROUTE = '/alumnes/pagaments/';
    public const IDPAG_ROUTE = '/facturacio/comprovar-idpags/';

    public static function assertEnabled(): void
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $expected = strtolower(trim((string) getenv('INTRANET_RECONCILIATION_EXPECTED_HOST')));
        $environment = (string) getenv('SIF_ENV');
        $hosts = [
            'development' => 'intranet-dev.prisma.cat', 'test' => 'intranet-test.prisma.cat',
            'preproduction' => 'intranet-pre.prisma.cat', 'production' => 'intranet.prisma.cat',
        ];
        if (getenv('INTRANET_RECONCILIATION_ENABLED') !== '1'
            || !isset($hosts[$environment]) || $expected !== $hosts[$environment]
            || !hash_equals($expected, $host)) {
            throw new RuntimeException('Conciliació no disponible en aquest entorn', 503);
        }
    }

    public static function actor(string $page, bool $write = false): array
    {
        self::assertEnabled();
        if (!in_array($page, [self::TPV_ROUTE, self::IDPAG_ROUTE], true)) {
            throw new RuntimeException('Ruta no autoritzada', 403);
        }
        require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $configOk = false;
        $level = ob_get_level();
        ob_start();
        try {
            require __DIR__ . '/inc/comprovarSessio.php';
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        $raw = $_SESSION['usuari'] ?? null;
        if ($configOk !== true || !is_string($raw) || strlen($raw) > 65536) {
            throw new RuntimeException('Sessió no autoritzada', 401);
        }
        $user = @unserialize($raw, ['allowed_classes' => ['Usuari', 'Text'], 'max_depth' => 64]);
        if (!$user instanceof Usuari) throw new RuntimeException('Sessió no vàlida', 401);
        LegacyInvoiceReadAuthorization::assertCanView($user, $page);
        if ($write) self::assertEditor($user, $page);
        return SifAuthenticatedActor::fromUser($user);
    }

    private static function assertEditor(object $user, string $page): void
    {
        $connection = new ConnexioIntranet();
        try {
            $connection->connectarBD();
            $statement = $connection->prepare('SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2');
            if ($statement === false) throw new RuntimeException('Política d’edició no disponible', 503);
            $statement->bind_param('s', $page);
            if (!$statement->execute()) throw new RuntimeException('Política d’edició no disponible', 503);
            $statement->store_result();
            if ($statement->num_rows !== 1) throw new RuntimeException('Política d’edició absent o ambigua', 403);
            $statement->bind_result($roles);
            if (!$statement->fetch() || trim((string) $roles) === '' || !$user->tePermisVisualitzacio($roles)) {
                throw new RuntimeException('No tens permís per registrar una revisió TPV', 403);
            }
        } finally {
            try { $connection->closeStmt(); } catch (Throwable $ignored) {}
            try { $connection->desconectarBD(); } catch (Throwable $ignored) {}
        }
    }

    public static function csrf(): string
    {
        if (!isset($_SESSION['uc025_csrf'])) $_SESSION['uc025_csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['uc025_csrf'];
    }

    public static function assertPost(array $input): void
    {
        require_once __DIR__ . '/LegacyInvoiceMutationAuthorization.php';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('Mètode no admès', 405);
        LegacyInvoiceMutationAuthorization::assertSameOrigin();
        $token = $input['csrf_token'] ?? null;
        $stored = $_SESSION['uc025_csrf'] ?? null;
        if (!is_string($stored) || !is_string($token) || !hash_equals($stored, $token)) {
            throw new RuntimeException('La sessió del formulari ha caducat', 403);
        }
    }
}
