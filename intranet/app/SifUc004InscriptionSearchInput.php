<?php

/**
 * UC-004: normalize an inscription search key at the intranet read boundary.
 * Search is read-only and must not accept SQL/HTML metacharacters or arrays.
 */
final class SifUc004InscriptionSearchInput
{
    /** Build the bound LIKE prefix only after validating the literal input. */
    public static function prefixPattern(mixed $raw): string
    {
        return self::normalize($raw) . '%';
    }

    public static function normalize(mixed $raw): string
    {
        if (!is_string($raw)) {
            throw new RuntimeException('Invalid NIF/NIE search', 422);
        }

        $dni = strtoupper(trim($raw));
        // Support a partial search key without permitting SQL metacharacters.
        if (preg_match('/^[A-Z0-9.\\-]{3,32}$/D', $dni) !== 1) {
            throw new RuntimeException('Invalid NIF/NIE search', 422);
        }

        return $dni;
    }
}
