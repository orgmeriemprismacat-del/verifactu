<?php
declare(strict_types=1);

/** Durable uncertainty before HTTP, with no PHP session lock held over the network. */
final class Uc076SubsanationSessionTransport
{
    public static function send(Uc076SubsanationWorkflow $workflow, string $actor, array $roles,
        array $payload, callable $remote): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) throw new RuntimeException('Sessió no disponible', 401);
        $user = $_SESSION['usuari'] ?? null;
        $id = $_SESSION[Uc076SubsanationWorkflow::SESSION_KEY]['operation_id'] ?? null;
        if (!session_write_close()) throw new RuntimeException('No es pot conservar la recuperació', 503);
        try { return $remote($actor, $roles, $payload); }
        finally {
            if (!session_start()) throw new RuntimeException('No es pot recuperar la sessió', 503);
            $current = $_SESSION[Uc076SubsanationWorkflow::SESSION_KEY] ?? null;
            if (($_SESSION['usuari'] ?? null) !== $user || ($current['operation_id'] ?? null) !== $id
                || ($id !== null && ($current['actor_id'] ?? null) !== $actor)) {
                throw new RuntimeException('La sessió ha canviat durant l’operació', 401);
            }
            $workflow->rebindSession($_SESSION);
        }
    }
}
