<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class AeatInvoiceQrUrlBuilder
{
    public function __construct(
        private string $baseUrl,
        private string $specVersion = '0.5.0'
    ) {
        $this->baseUrl = rtrim(trim($this->baseUrl), '?&');
        $this->specVersion = trim($this->specVersion);

        if (
            $this->baseUrl === ''
            || filter_var($this->baseUrl, FILTER_VALIDATE_URL) === false
            || !str_starts_with(strtolower($this->baseUrl), 'https://')
            || str_contains($this->baseUrl, '?')
        ) {
            throw new \RuntimeException('AEAT invoice QR base URL is not configured safely');
        }

        if ($this->specVersion === '' || strlen($this->specVersion) > 20) {
            throw new \RuntimeException('AEAT invoice QR specification version is invalid');
        }
    }

    public function build(
        string $issuerNif,
        string $invoiceNumber,
        string|\DateTimeInterface $issuedAt,
        string|int|float $total
    ): array {
        $issuerNif = strtoupper(trim($issuerNif));
        $invoiceNumber = trim($invoiceNumber);

        if (
            strlen($issuerNif) !== 9
            || preg_match('/^[A-Z0-9]{9}$/D', $issuerNif) !== 1
        ) {
            throw SifException::validation('Invalid issuer NIF for AEAT invoice QR');
        }

        if (
            $invoiceNumber === ''
            || !$this->isValidUtf8($invoiceNumber)
            || $this->characterLength($invoiceNumber) > 60
            || preg_match('/[\\p{Cc}\\p{Cf}]/u', $invoiceNumber) === 1
        ) {
            throw SifException::validation('Invalid invoice number for AEAT invoice QR');
        }

        $date = $this->date($issuedAt);
        $amount = $this->amount($total);

        $parameters = [
            'nif' => $issuerNif,
            'numserie' => $invoiceNumber,
            'fecha' => $date,
            'importe' => $amount,
        ];

        return [
            'url' => $this->baseUrl
                . '?'
                . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986),
            'parameters' => $parameters,
            'spec_version' => $this->specVersion,
            'error_correction' => 'M',
            'size_mm_min' => 30,
            'size_mm_max' => 40,
            'label' => 'QR tributario:',
            'verifactu_legend' => 'VERI*FACTU',
        ];
    }

    private function date(string|\DateTimeInterface $issuedAt): string
    {
        // A DateTimeInterface already represents a valid date. Validate its
        // formatted value with the same strict rules as a persisted SQL date.
        $value = $issuedAt instanceof \DateTimeInterface
            ? $issuedAt->format('Y-m-d H:i:s')
            : $issuedAt;

        if (preg_match(
            '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})(?: ([0-9]{2}):([0-9]{2}):([0-9]{2}))?\z/',
            $value,
            $parts
        ) !== 1
            || (int) $parts[1] < 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || (isset($parts[4]) && (
                (int) $parts[4] > 23
                || (int) $parts[5] > 59
                || (int) $parts[6] > 59
            ))
        ) {
            throw SifException::validation('Invalid issue date for AEAT invoice QR');
        }

        return $parts[3] . '-' . $parts[2] . '-' . $parts[1];
    }

    private function amount(string|int|float $total): string
    {
        // Floats are not an exact representation of the issued fiscal total.
        // Only plain decimal strings (or integers) may cross the QR boundary.
        if (is_float($total)
            || preg_match('/\A(-?)([0-9]{1,12})(?:\.([0-9]{1,2}))?\z/', (string) $total, $parts) !== 1
        ) {
            throw SifException::validation('Invalid exact total for AEAT invoice QR');
        }

        $integer = ltrim($parts[2], '0');
        $integer = $integer === '' ? '0' : $integer;
        $fraction = rtrim(str_pad($parts[3] ?? '', 2, '0'), '0');

        $negative = $parts[1] === '-'
            && ($integer !== '0' || $fraction !== '');
        return ($negative ? '-' : '') . $integer . ($fraction === '' ? '' : '.' . $fraction);
    }

    private function isValidUtf8(string $value): bool
    {
        return preg_match('//u', $value) === 1;
    }

    private function characterLength(string $value): int
    {
        return function_exists('mb_strlen')
            ? mb_strlen($value, 'UTF-8')
            : strlen($value);
    }
}
