<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/SifAuthenticatedActor.php';
require_once dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php';
require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';

final class SifSchoolPayerAdminAccess
{
    public static function open(): object
    {
        if (getenv('SIF_GROUP_SCHOOL_ADMIN_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true)) {
            throw new RuntimeException('Gestió del pagador escolar desactivada', 503);
        }
        $root = dirname(__DIR__);
        foreach (['app/inc/comprovarSessio.php', 'app/Usuari.php', 'app/Intranet.php'] as $path) {
            if (!is_file($root . '/' . $path)) {
                throw new RuntimeException('Dependències de sessió no disponibles', 503);
            }
        }
        chdir($root);
        ob_start();
        try {
            require $root . '/app/inc/comprovarSessio.php';
        } finally {
            ob_end_clean();
        }
        if (!isset($configOk) || !$configOk
            || !isset($_SESSION['usuari'], $_SESSION['intranet'])) {
            throw new RuntimeException('Sessió no autoritzada', 401);
        }
        require_once $root . '/app/Usuari.php';
        require_once $root . '/app/Intranet.php';
        $user = is_object($_SESSION['usuari']) ? $_SESSION['usuari']
            : unserialize((string) $_SESSION['usuari']);
        $intranet = is_object($_SESSION['intranet']) ? $_SESSION['intranet']
            : unserialize((string) $_SESSION['intranet']);
        try {
            LegacyInvoiceMutationAuthorization::assertCanEdit($user, $intranet, '/alumnes/factura/');
            [, $roles] = SifAuthenticatedActor::fromUser($user);
            $roles = array_map(static fn ($role): string => strtoupper(trim((string) $role)), $roles);
            $allowed = array_filter(array_map('trim', explode(',', strtoupper((string)
                (getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES') ?: '')))));
            if ($allowed === [] || array_intersect($allowed, $roles) === []
                || in_array('PAYMENT_CHANNEL', $roles, true)) {
                throw new RuntimeException('Permís financer requerit', 403);
            }
            return $user;
        } finally {
            if (is_object($user)) {
                $_SESSION['usuari'] = serialize($user);
            }
            if (is_object($intranet)) {
                $_SESSION['intranet'] = serialize($intranet);
            }
        }
    }
}
