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
        if ($issuedAt instanceof \DateTimeInterface) {
            if (preg_match('/^[0-9]{4}$/D', $issuedAt->format('Y')) !== 1 || $issuedAt->format('Y') === '0000') {
                throw SifException::validation('Invalid issue date for AEAT invoice QR');
            }
            return $issuedAt->format('d-m-Y');
        }

        $value = $issuedAt;
        $format = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) === 1
            ? 'Y-m-d'
            : (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value) === 1
                ? 'Y-m-d H:i:s' : null);
        if ($format === null) {
            throw SifException::validation('Invalid issue date for AEAT invoice QR');
        }

        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
        $errors = \DateTimeImmutable::getLastErrors();

        if (
            !$date instanceof \DateTimeImmutable
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format($format) !== $value
            || $date->format('Y') === '0000'
        ) {
            throw SifException::validation('Invalid issue date for AEAT invoice QR');
        }

        return $date->format('d-m-Y');
    }

    private function amount(string|int|float $total): string
    {
        // A binary float cannot preserve the caller's exact decimal input.
        if (is_float($total)) {
            throw SifException::validation('Invalid total for AEAT invoice QR');
        }

        if (preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D', (string) $total, $parts) !== 1) {
            throw SifException::validation('Invoice total exceeds AEAT QR format');
        }

        $integer = ltrim($parts[2], '0');
        $integer = $integer === '' ? '0' : $integer;
        $decimals = rtrim($parts[3] ?? '', '0');
        $canonical = $integer . ($decimals === '' ? '' : '.' . $decimals);

        return $parts[1] === '-' && $canonical !== '0' ? '-' . $canonical : $canonical;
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
