<?php

require_once __DIR__ . '/LegacyInvoiceMutationAuthorization.php';

final class ClaimLegacyMutationGuard
{
    public static function restoreSessionObjects(): void
    {
        if (!isset($_SESSION['usuari'], $_SESSION['intranet'])) {
            throw new RuntimeException('Sessió no vàlida.', 401);
        }

        $userRaw = $_SESSION['usuari'];
        $intranetRaw = $_SESSION['intranet'];

        if (!is_string($userRaw) || !is_string($intranetRaw)) {
            throw new RuntimeException('Sessió no vàlida.', 401);
        }

        $user = @unserialize($userRaw);
        $intranet = @unserialize($intranetRaw);

        if (!is_object($user) || !is_object($intranet)) {
            throw new RuntimeException('Sessió no vàlida.', 401);
        }

        $_SESSION['usuari'] = $user;
        $_SESSION['intranet'] = $intranet;
    }

    public static function persistSessionObjects(): void
    {
        if (is_object($_SESSION['usuari'] ?? null)) {
            $_SESSION['usuari'] = serialize($_SESSION['usuari']);
        }
        if (is_object($_SESSION['intranet'] ?? null)) {
            $_SESSION['intranet'] = serialize($_SESSION['intranet']);
        }
    }

    public static function assertAllowed($user, $intranet): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            throw new RuntimeException('Mètode no permès.', 405);
        }

        LegacyInvoiceMutationAuthorization::assertSameOrigin();

        $csrfSession = (string) ($_SESSION['csrf_claim_payment'] ?? '');
        $csrfReceived = (string) ($_POST['csrfToken'] ?? '');
        if (
            $csrfSession === ''
            || $csrfReceived === ''
            || !hash_equals($csrfSession, $csrfReceived)
        ) {
            throw new RuntimeException('Token CSRF no vàlid.', 403);
        }

        LegacyInvoiceMutationAuthorization::assertCanEdit(
            $user,
            $intranet,
            self::permissionPageFromReferer((string) ($_SERVER['HTTP_REFERER'] ?? ''))
        );
    }

    public static function positiveInscriptionId(mixed $value): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new RuntimeException('Inscripció no vàlida.', 422);
        }

        return (int) $value;
    }

    private static function permissionPageFromReferer(string $referer): string
    {
        $path = (string) parse_url($referer, PHP_URL_PATH);
        $map = [
            '/facturacio/primera-reclamacio/' => '/facturacio/primera-reclamacio/',
            '/facturacio-primera-reclamacio-pagament.php' => '/facturacio-primera-reclamacio-pagament.php',
            '/facturacio/recordatori-pagament/' => '/facturacio/recordatori-pagament/',
            '/facturacio-recordatori-pagament-final.php' => '/facturacio-recordatori-pagament-final.php',
            '/facturacio/reclamacio-final/' => '/facturacio/reclamacio-final/',
            '/facturacio-reclamacio-final.php' => '/facturacio-reclamacio-final.php',
            '/facturacio/morosos/' => '/facturacio/morosos/',
            '/facturacio-control-morosos.php' => '/facturacio-control-morosos.php',
        ];

        if (!isset($map[$path])) {
            throw new RuntimeException('Pàgina de reclamació no autoritzada.', 403);
        }

        return $map[$path];
    }
}
