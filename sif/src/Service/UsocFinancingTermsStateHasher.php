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

        $canonical = json_encode([
            'ID' => (int) $legacy['ID'],
            'IDPAG' => (int) $legacy['IDPAG'],
            'ANY' => (int) $legacy['ANY'],
            'MES' => (string) $legacy['MES'],
            'CURS' => (string) $legacy['CURS'],
            'TIPUS_DESC' => (int) $legacy['TIPUS_DESC'],
            'VALID_DESC' => (int) $legacy['VALID_DESC'],
            'A_PAGAR' => $amount,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return hash('sha256', $canonical);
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
