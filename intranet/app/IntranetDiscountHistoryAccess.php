<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetDiscountSectionAccess.php';

/** Independent apartats READ policy for Dades > Històric > Validació de descomptes. */
final class IntranetDiscountHistoryAccess
{
    public const ROUTE = IntranetDiscountSectionAccess::HISTORY_ROUTE;

    /** @return array{0:string,1:list<string>} Current actor/roles; no SIF grants. */
    public static function actor(bool $sessionRechecked): array
    {
        if (!$sessionRechecked || session_status() !== PHP_SESSION_ACTIVE
            || !is_string($_SESSION['usuari'] ?? null)
            || strlen($_SESSION['usuari']) > 65536) {
            throw new RuntimeException('INTRA_HISTORY_SESSION_REQUIRED', 401);
        }
        require_once __DIR__ . '/Text.php';
        require_once __DIR__ . '/Usuari.php';
        require_once __DIR__ . '/SifAuthenticatedActor.php';
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
        [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
        IntranetDiscountSectionAccess::authorizeRoute($user, 'READ', self::ROUTE);
        return [$actor, $roles];
    }
}
