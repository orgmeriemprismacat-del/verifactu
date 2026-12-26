<?php

final class LegacyInvoiceReadContext
{
    public static function open(string $page = '/alumnes/factura/'): array
    {
        $intranetRoot = dirname(__DIR__);
        if (!chdir($intranetRoot)) {
            throw new RuntimeException('No es pot resoldre l’arrel de la intranet', 500);
        }

        if (!is_file($intranetRoot . '/app/inc/comprovarSessio.php') || !is_file($intranetRoot . '/app/Intranet.php')) {
            throw new RuntimeException('Dependencies de sessio no disponibles', 503);
        }
        $bufferLevel = ob_get_level();
        $configOk = false;
        ob_start();
        try {
            require $intranetRoot . '/app/inc/comprovarSessio.php';
        } catch (Throwable $exception) {
            throw new RuntimeException('No es pot validar la sessio', 503, $exception);
        } finally {
            while (ob_get_level() > $bufferLevel) ob_end_clean();
        }

        if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'])) {
            throw new RuntimeException('Sessió no autoritzada', in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
                && ($intraSessionFailureStatus ?? 401) === 503 ? 503 : 401);
        }

        require_once $intranetRoot . '/app/Intranet.php';
        require_once $intranetRoot . '/app/LegacyInvoiceReadAuthorization.php';

        $rawUser = $_SESSION['usuari'];
        $dev = ($intraSessionDevIdentity ?? null) !== null;
        $rawIntranet = $_SESSION['intranet'] ?? null;
        if (!is_string($rawUser) || strlen($rawUser) > 65536
            || (!$dev && (!is_string($rawIntranet) || strlen($rawIntranet) > 4194304))) {
            throw new RuntimeException('Sessió no vàlida', 401);
        }
        try {
            $user = @unserialize($rawUser, ['allowed_classes' => ['Usuari', 'Text'], 'max_depth' => 64]);
            $intranet = $dev ? null : @unserialize($rawIntranet, ['allowed_classes' => ['Intranet', 'Usuari', 'Text'], 'max_depth' => 64]);
        } catch (Throwable $exception) {
            throw new RuntimeException('Sessio no valida', 401, $exception);
        }
        if (!$user instanceof Usuari || (!$dev && !$intranet instanceof Intranet)) {
            throw new RuntimeException('Sessio no valida', 401);
        }

        $page = trim($page);
        if ($page === '' || !str_starts_with($page, '/')) {
            throw new InvalidArgumentException('Ruta d’autorització no vàlida', 500);
        }

        LegacyInvoiceReadAuthorization::assertCanView($user, $page);

        // A DEV page can be opened directly from home, without a previous
        // legacy page having cached an Intranet object or its old roles.
        if ($dev) {
            $intranet = new Intranet($rawUser);
            $intranet->setUrl($page);
        }
        return [$user, $intranet, $intranetRoot];
    }

    public static function persist($user, $intranet): void
    {
        if ($user instanceof Usuari) {
            $_SESSION['usuari'] = serialize($user);
        }
        if ($intranet instanceof Intranet) {
            $_SESSION['intranet'] = serialize($intranet);
        }
    }
}
