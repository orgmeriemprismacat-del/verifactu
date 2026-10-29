<?php

declare(strict_types=1);

/**
 * UC-069: decode only known legacy session types and bind the Intranet
 * identity to the separately revalidated Usuari session identity.
 *
 * The session bootstrap is still responsible for credential/role freshness.
 * This is a serialization boundary, not an authorization replacement.
 */
final class SifUc004SessionContext
{
    private const MAX_SERIALIZED_BYTES = 2097152;

    /** @return array{0: Usuari, 1: Intranet} */
    public static function decode(array $session): array
    {
        $user = self::decodeTyped(
            $session['usuari'] ?? null,
            Usuari::class,
            [Usuari::class, Text::class]
        );
        $intranet = self::decodeTyped(
            $session['intranet'] ?? null,
            Intranet::class,
            [Intranet::class, Usuari::class, Text::class, Date::class]
        );

        // Intranet::consultaRolsUsuari() queries roles using its OWN cached
        // embedded user. Never consult those roles for a different principal
        // than the one independently authenticated by comprovarSessio.php.
        try {
            $embedded = (new ReflectionProperty(Intranet::class, 'usuari'))->getValue($intranet);
            if (!is_object($embedded) || get_class($embedded) !== Usuari::class) {
                throw new RuntimeException('Mismatched Intranet session principal', 401);
            }
            $left = $user->getUsuari();
            $right = $embedded->getUsuari();
            if (!$left instanceof Text || !$right instanceof Text) {
                throw new RuntimeException('Invalid Intranet session principal', 401);
            }
            $authenticatedId = trim((string) $left->get());
            $embeddedId = trim((string) $right->get());
            if ($authenticatedId === '' || strlen($authenticatedId) > 120
                || preg_match('/[\x00-\x1f\x7f]/', $authenticatedId) === 1
                || !hash_equals($authenticatedId, $embeddedId)) {
                throw new RuntimeException('Intranet session principal differs from authenticated user', 401);
            }
        } catch (Throwable $error) {
            throw new RuntimeException('Intranet session principal cannot be verified', 401, $error);
        }

        return [$user, $intranet];
    }

    private static function decodeTyped(mixed $value, string $requiredClass, array $allowedClasses): object
    {
        if (is_string($value)) {
            if ($value === '' || strlen($value) > self::MAX_SERIALIZED_BYTES) {
                throw new RuntimeException('Invalid UC004 serialized session size', 401);
            }
            // Allow only classes actually needed by the legacy authorization
            // graph. Unknown nested classes become inert incomplete objects.
            $value = @unserialize($value, [
                'allowed_classes' => $allowedClasses,
                'max_depth' => 64,
            ]);
        }

        if (!is_object($value) || get_class($value) !== $requiredClass) {
            throw new RuntimeException('Invalid UC004 session class', 401);
        }

        return $value;
    }
}
