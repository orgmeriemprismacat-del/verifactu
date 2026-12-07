<?php

final class LegacyInvoiceReadContext
{
    public static function open(string $page = '/alumnes/factura/'): array
    {
        $root = dirname(__DIR__);
        if (!chdir($root)) {
            throw new RuntimeException('No es pot resoldre l’arrel de la intranet', 500);
        }

        if (!is_file($root . '/app/inc/comprovarSessio.php') || !is_file($root . '/app/Intranet.php')) {
            throw new RuntimeException('Dependencies de sessio no disponibles', 503);
        }
        $bufferLevel = ob_get_level();
        $configOk = false;
        ob_start();
        try {
            require $root . '/app/inc/comprovarSessio.php';
        } catch (Throwable $exception) {
            throw new RuntimeException('No es pot validar la sessio', 503, $exception);
        } finally {
            while (ob_get_level() > $bufferLevel) ob_end_clean();
        }

        if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari']) || !isset($_SESSION['intranet'])) {
            throw new RuntimeException('Sessió no autoritzada', 401);
        }

        require_once $root . '/app/Intranet.php';
        require_once $root . '/app/LegacyInvoiceReadAuthorization.php';

        $rawUser = $_SESSION['usuari'];
        $rawIntranet = $_SESSION['intranet'];
        if (!is_string($rawUser) || !is_string($rawIntranet) || strlen($rawUser) > 65536
            || strlen($rawIntranet) > 4194304) {
            throw new RuntimeException('Sessió no vàlida', 401);
        }
        try {
            $user = @unserialize($rawUser, ['allowed_classes' => ['Usuari', 'Text'], 'max_depth' => 64]);
            $intranet = @unserialize($rawIntranet, ['allowed_classes' => ['Intranet', 'Usuari', 'Text'], 'max_depth' => 64]);
        } catch (Throwable $exception) {
            throw new RuntimeException('Sessio no valida', 401, $exception);
        }
        if (!$user instanceof Usuari || !$intranet instanceof Intranet) {
            throw new RuntimeException('Sessio no valida', 401);
        }

        $page = trim($page);
        if ($page === '' || !str_starts_with($page, '/')) {
            throw new InvalidArgumentException('Ruta d’autorització no vàlida', 500);
        }

        LegacyInvoiceReadAuthorization::assertCanView($user, $page);

        return [$user, $intranet, $root];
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
