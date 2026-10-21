<?php

declare(strict_types=1);

/** Strict JSON text boundary for optional UC-002 payment receipt metadata. */
final class Uc002PaymentInputFields
{
    /** @param array<int,string> $keys @return array<string,string> */
    public static function extract(array $input, array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            if (!is_string($input[$key])) {
                throw new InvalidArgumentException('Camp de cobrament no textual: ' . $key, 422);
            }
            $value = trim($input[$key]);
            if ($value === '') {
                continue;
            }
            // Bound optional fields at the intranet edge, before any SIF
            // dispatch. The same limits are already used by SIF audit/receipt
            // metadata and by the canonical form's notes control.
            $limit = match ($key) {
                'reference', 'bank', 'correlation_id' => 120,
                'notes' => 500,
                default => null,
            };
            if ($limit !== null && preg_match('/\\A.{1,' . $limit . '}\\z/us', $value) !== 1) {
                throw new InvalidArgumentException('Longitud o UTF-8 no vàlid al camp de cobrament: ' . $key, 422);
            }
            if (in_array($key, ['reference', 'bank', 'correlation_id'], true)
                && preg_match('/[\\x00-\\x1f\\x7f]/', $value) === 1
            ) {
                throw new InvalidArgumentException('Caràcters de control no admesos: ' . $key, 422);
            }
            $result[$key] = $value;
        }
        return $result;
    }
}
