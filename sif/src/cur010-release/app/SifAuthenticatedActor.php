<?php

final class SifAuthenticatedActor
{
    /**
     * Legacy session bytes are not trusted input, even after comprovarSessio.
     * Never instantiate arbitrary PHP classes while reading an actor.
     */
    public static function fromSerializedSession(mixed $serialized): Usuari
    {
        if (!is_string($serialized) || $serialized === '' || strlen($serialized) > 65536) {
            throw new RuntimeException('Invalid authenticated session', 401);
        }
        try {
            $user = @unserialize($serialized, [
                'allowed_classes' => [Usuari::class, Text::class],
                'max_depth' => 64,
            ]);
        } catch (Throwable $error) {
            throw new RuntimeException('Invalid authenticated session', 401, $error);
        }
        if (!$user instanceof Usuari) {
            throw new RuntimeException('Invalid authenticated session', 401);
        }
        return $user;
    }

    public static function fromUser($user): array
    {
        if (!is_object($user)
            || !method_exists($user, 'getUsuari')
            || !method_exists($user, 'getRols')) {
            throw new RuntimeException('Context d’usuari no vàlid', 401);
        }

        $actor = $user->getUsuari();
        $actorId = is_object($actor) && method_exists($actor, 'get')
            ? trim((string) $actor->get())
            : trim((string) $actor);

        $roles = $user->getRols();
        if ($actorId === '' || !is_array($roles) || $roles === []) {
            throw new RuntimeException('Identitat o rols d’usuari no disponibles', 401);
        }

        return [$actorId, $roles];
    }
}
