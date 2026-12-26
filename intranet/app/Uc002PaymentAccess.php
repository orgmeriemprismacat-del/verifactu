<?php
declare(strict_types=1);

/** Adapted from SifInvoiceReadContext; fixed UC-002 route, refreshed ACL, no Intranet object. */
final class Uc002PaymentAccess
{
    public const ROUTE = '/alumnes/pagaments/';
    public const CSRF_SCOPE = 'uc002_payments';

    /** DEV navigation only; no permission or payment effect is granted. */
    public static function devEntryEnabled(): bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED')==='1'
            && getenv('SIF_AEAT_ENABLED')==='0'
            && getenv('SIF_FISCAL_QR_ENABLED')==='0';
    }

    public static function open(bool $write = false): array
    {
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        require_once __DIR__ . '/ConnexioIntranet.php';
        $configOk = false;
        $buffer = ob_get_level();
        ob_start();
        try { require __DIR__ . '/inc/comprovarSessio.php'; }
        catch (Throwable $error) { throw new RuntimeException('No es pot validar la sessió', 503, $error); }
        finally { while (ob_get_level() > $buffer) ob_end_clean(); }
        if ($configOk !== true) throw new RuntimeException('Sessió no autoritzada', 401);
        $raw = $_SESSION['usuari'] ?? null;
        if (!is_string($raw) || strlen($raw) > 65536) throw new RuntimeException('Sessió no vàlida', 401);
        $user = @unserialize($raw, ['allowed_classes' => ['Usuari', 'Text'], 'max_depth' => 64]);
        if (!$user instanceof Usuari) throw new RuntimeException('Sessió no vàlida', 401);
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            [$readRoles, $writeRoles] = self::readRoutePolicy($db);
            self::assertPermissions($user, $readRoles, $writeRoles, $write);
            return [...SifAuthenticatedActor::fromUser($user),
                is_string($writeRoles) && trim($writeRoles) !== '' && $user->tePermisVisualitzacio($writeRoles)];
        } finally { $db->desconectarBD(); }
    }


    /**
     * Read exactly one current ACL row. An incomplete mysqli binding/result
     * is an infrastructure failure, never a successfully read authorization.
     * Private seam allows offline negative tests without sessions or SQL.
     */
    private static function readRoutePolicy(object $db): array
    {
        $route = self::ROUTE;
        $stmt = $db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2');
        if ($stmt->bind_param('s', $route) !== true) {
            throw new RuntimeException('No es pot vincular la ruta de permisos', 503);
        }
        if ($stmt->execute() !== true) {
            throw new RuntimeException('Política de pagaments no disponible', 503);
        }
        if ($stmt->store_result() !== true) {
            throw new RuntimeException('No es pot completar la consulta de permisos', 503);
        }
        if ($stmt->num_rows !== 1) {
            throw new RuntimeException('Política de pagaments absent o ambigua', 403);
        }
        if ($stmt->bind_result($readRoles, $writeRoles) !== true) {
            throw new RuntimeException('No es poden vincular els permisos actuals', 503);
        }
        if ($stmt->fetch() !== true) {
            throw new RuntimeException('Política de pagaments incompleta', 503);
        }
        return [$readRoles, $writeRoles];
    }

    public static function assertPermissions(object $user, mixed $read, mixed $edit, bool $write): void
    {
        if (!method_exists($user, 'tePermisVisualitzacio') || !is_string($read) || trim($read) === ''
            || !$user->tePermisVisualitzacio($read)
            || ($write && (!is_string($edit) || trim($edit) === '' || !$user->tePermisVisualitzacio($edit)))
        ) throw new RuntimeException('No tens permís per a aquesta operació de pagaments', 403);
    }

    public static function readJson(string $raw, string $contentType): array
    {
        if (strtolower(trim(explode(';', $contentType, 2)[0])) !== 'application/json') throw new InvalidArgumentException('Content-Type ha de ser JSON', 415);
        if (strlen($raw) > 16384) throw new InvalidArgumentException('Petició massa gran', 413);
        try { $input = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new InvalidArgumentException('JSON no vàlid', 400); }
        if (!is_array($input) || !str_starts_with(ltrim($raw), '{')) throw new InvalidArgumentException('Cal un objecte JSON', 400);
        return $input;
    }
}
