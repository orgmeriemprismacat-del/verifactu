<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-087: offline mathematical control only. It does NOT establish that the
 * identifier exists, belongs to the recipient, is active in the AEAT census,
 * or is acceptable for a particular transaction/tax treatment.
 *
 * Deliberately not wired into invoice issuance or checkout. The current
 * fiscal policy decision has not authorized mandatory NIF checksum rejection.
 */
final class SpanishNifControlDiagnostic
{
    private const PERSON_LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE';
    private const ENTITY_LETTERS = 'JABCDEFGHI';

    /**
     * @return array{family: string, control: string, census: string}
     * family: DNI | NIE | ENTITY | UNCLASSIFIED
     * control: MATCH | MISMATCH | NOT_CHECKED
     * census: NOT_CHECKED (always; this method does no network access).
     */
    public static function inspect(mixed $input): array
    {
        $result = ['family' => 'UNCLASSIFIED',
            'control' => 'NOT_CHECKED', 'census' => 'NOT_CHECKED'];

        // Only canonical 9-character ASCII identifiers enter this
        // diagnostic; the owning SIF guard remains the format authority.
        if (!is_string($input) || preg_match('/^[A-Z0-9]{9}$/D', $input) !== 1) {
            return $result;
        }

        if (preg_match('/^[0-9]{8}[A-Z]$/D', $input) === 1) {
            $number = (int) substr($input, 0, 8);
            return self::checked('DNI', $input[8],
                self::PERSON_LETTERS[$number % 23]);
        }

        if (preg_match('/^[XYZ][0-9]{7}[A-Z]$/D', $input) === 1) {
            $prefix = ['X' => '0', 'Y' => '1', 'Z' => '2'][$input[0]];
            $number = (int) ($prefix . substr($input, 1, 7));
            return self::checked('NIE', $input[8],
                self::PERSON_LETTERS[$number % 23]);
        }

        // The letter category states only that the identifier resembles an
        // entity NIF under Orden EHA/451/2008. Whether a specific class
        // requires numeric versus alphabetic control is a separate policy.
        if (preg_match('/^[ABCDEFGHJNPQRSUVW][0-9]{7}[A-Z0-9]$/D', $input) === 1) {
            $sum = 0;
            for ($position = 1; $position <= 7; ++$position) {
                $digit = (int) $input[$position];
                if ($position % 2 === 0) {
                    $sum += $digit;
                } else {
                    $doubled = $digit * 2;
                    $sum += intdiv($doubled, 10) + ($doubled % 10);
                }
            }
            $control = (10 - ($sum % 10)) % 10;
            $character = $input[8];
            $matches = $character === (string) $control
                || $character === self::ENTITY_LETTERS[$control];
            return ['family' => 'ENTITY',
                'control' => $matches ? 'MATCH' : 'MISMATCH',
                'census' => 'NOT_CHECKED'];
        }

        // K/L/M and any less common Spanish taxpayer identifiers need their
        // dedicated policy. Not checked never means invalid.
        return $result;
    }

    private static function checked(
        string $family,
        string $provided,
        string $expected
    ): array {
        return ['family' => $family,
            'control' => hash_equals($expected, $provided) ? 'MATCH' : 'MISMATCH',
            'census' => 'NOT_CHECKED'];
    }
}
