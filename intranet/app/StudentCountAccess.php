<?php
declare(strict_types=1);
require_once __DIR__ . '/SifAuthenticatedActor.php';
require_once __DIR__ . '/LegacyInvoiceReadAuthorization.php';

final class StudentCountAccess
{
    public const ROUTE = '/dades/nombre-alumnes/';
    public static function actor(bool $sessionChecked): Usuari
    {
        if (!$sessionChecked || session_status() !== PHP_SESSION_ACTIVE || !is_string($_SESSION['usuari'] ?? null)) {
            throw new RuntimeException('STUDENT_COUNT_SESSION_REQUIRED', 401);
        }
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
        LegacyInvoiceReadAuthorization::assertCanView($user, self::ROUTE);
        return $user;
    }
}
