<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class UsocFinancingTermsStateHasher
{
    public function hash(array $legacy): string
    {
        foreach (['ID', 'IDPAG', 'ANY', 'MES', 'CURS', 'TIPUS_DESC', 'VALID_DESC', 'A_PAGAR'] as $field) {
            if (!array_key_exists($field, $legacy) || $legacy[$field] === '' || $legacy[$field] === null) {
                throw SifException::validation(
                    'Missing legacy USOC financing terms field ' . $field
                );
            }
        }

        $amount = $this->canonicalAmount($legacy['A_PAGAR']);

        // Preserve exact identity: PHP's (int) cast saturates decimal strings
        // greater than PHP_INT_MAX. Two distinct enrollment IDs would then
        // produce the same financing-state fingerprint.
        $canonical = json_encode([
            'ID' => $this->decimalInteger($legacy['ID'], 'ID', false),
            'IDPAG' => $this->decimalInteger($legacy['IDPAG'], 'IDPAG', false),
            'ANY' => $this->decimalInteger($legacy['ANY'], 'ANY', false),
            'MES' => (string) $legacy['MES'],
            'CURS' => (string) $legacy['CURS'],
            'TIPUS_DESC' => $this->decimalInteger($legacy['TIPUS_DESC'], 'TIPUS_DESC', true),
            'VALID_DESC' => $this->decimalInteger($legacy['VALID_DESC'], 'VALID_DESC', true),
            'A_PAGAR' => $amount,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return hash('sha256', $canonical);
    }

    /** Decimal-only, range-checked SQL integer. Keep historical JSON/hashes stable. */
    private function decimalInteger(mixed $value, string $field, bool $allowZero): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid legacy USOC financing terms field ' . $field);
        }

        $raw = (string) $value;
        if ($raw === '' || strlen($raw) > 32 || preg_match('/^[0-9]+$/D', $raw) !== 1) {
            throw SifException::validation('Invalid legacy USOC financing terms field ' . $field);
        }
        $digits = ltrim($raw, '0');
        if ($digits === '') {
            $digits = '0';
        }
        $max = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::validation('Out-of-range legacy USOC financing terms field ' . $field);
        }
        $integer = (int) $digits;
        if (!$allowZero && $integer === 0) {
            throw SifException::validation('Invalid legacy USOC financing terms field ' . $field);
        }
        return $integer;
    }

    /**
     * Build an exact DECIMAL string. No float casts or silent rounding of a
     * legacy amount are permitted in a financing-state fingerprint.
     */
    private function canonicalAmount(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid legacy USOC A_PAGAR amount');
        }
        $raw = trim((string) $value);
        if (preg_match('/^-?\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid legacy USOC A_PAGAR amount');
        }
        $negative = str_starts_with($raw, '-');
        $digits = $negative ? substr($raw, 1) : $raw;
        [$whole, $fraction] = array_pad(explode('.', $digits, 2), 2, '');
        $whole = ltrim($whole, '0');
        if ($whole === '') $whole = '0';
        $fraction = str_pad($fraction, 2, '0');
        $minus = $negative && ($whole !== '0' || $fraction !== '00') ? '-' : '';
        return $minus . $whole . '.' . $fraction;
    }
}
