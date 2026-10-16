<?php
declare(strict_types=1);

/** Adapted from SifInvoiceReadContext; fixed UC-002 route, refreshed ACL, no Intranet object. */
final class Uc002PaymentAccess
{
    public const ROUTE = '/alumnes/pagaments/';
    public const CSRF_SCOPE = 'uc002_payments';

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
            $route = self::ROUTE;
            $stmt = $db->prepare('SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2');
            $stmt->bind_param('s', $route);
            if (!$stmt->execute()) throw new RuntimeException('Política de pagaments no disponible', 503);
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('Política de pagaments absent o ambigua', 403);
            $stmt->bind_result($readRoles, $writeRoles);
            if (!$stmt->fetch()) throw new RuntimeException('Política de pagaments incompleta', 503);
            self::assertPermissions($user, $readRoles, $writeRoles, $write);
            return [...SifAuthenticatedActor::fromUser($user),
                is_string($writeRoles) && trim($writeRoles) !== '' && $user->tePermisVisualitzacio($writeRoles)];
        } finally { $db->desconectarBD(); }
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
