<?php

declare(strict_types=1);

/** Read-only browser-to-SIF identity boundary; no legacy Intranet object is needed. */
final class SifInvoiceReadContext
{
    /** @return array{0: string, 1: array} Authenticated SIF actor and refreshed roles. */
    public static function authenticate(string $page = '/alumnes/factura/'): array
    {
        if ($page !== '/alumnes/factura/') {
            throw new InvalidArgumentException('Ruta de consulta no autoritzada', 403);
        }

        $root = dirname(__DIR__);
        $bootstrap = $root . '/app/inc/comprovarSessio.php';
        if (!is_file($bootstrap)) {
            throw new RuntimeException('Validador de sessio no disponible', 503);
        }

        require_once $root . '/app/LegacyInvoiceReadAuthorization.php';
        require_once $root . '/app/SifAuthenticatedActor.php';

        // The bootstrap must refresh roles from the database before we inspect the actor.
        $configOk = false;
        $bufferLevel = ob_get_level();
        ob_start();
        try {
            require $bootstrap;  // Not require_once: revalidate on each request/call.
        } catch (Throwable $error) {
            throw new RuntimeException('No es pot validar la sessio', 503, $error);
        } finally {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
        }
        if ($configOk !== true || !isset($_SESSION['usuari'])) {
            throw new RuntimeException('Sessio no autoritzada', 401);
        }

        $raw = $_SESSION['usuari'];
        if (is_string($raw) && strlen($raw) > 65536) throw new RuntimeException('Sessio no valida', 401);
        $user = is_string($raw)
            ? @unserialize($raw, ['allowed_classes' => ['Usuari', 'Text'], 'max_depth' => 64])
            : $raw;
        if (!$user instanceof Usuari) {
            throw new RuntimeException('Sessio no valida', 401);
        }

        LegacyInvoiceReadAuthorization::assertCanView($user, $page);
        return SifAuthenticatedActor::fromUser($user);
    }
}
