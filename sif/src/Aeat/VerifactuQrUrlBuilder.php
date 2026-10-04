<?php

namespace Prisma\Sif\Aeat;

/** Builds the four-parameter AEAT VERI*FACTU QR validation URL from immutable invoice data. */
final class VerifactuQrUrlBuilder
{
    public function __construct(private ?AeatEnvironmentPolicy $environments = null)
    {
        $this->environments ??= new AeatEnvironmentPolicy();
    }

    public function build(
        string $environment,
        string $issuerNif,
        string $invoiceNumber,
        string $issueDate,
        mixed $total
    ): string {
        $issuerNif = strtoupper(trim($issuerNif));
        $invoiceNumber = trim($invoiceNumber);
        $issueDate = $this->date($issueDate);
        $amount = $this->amount($total);

        if (preg_match('/^[A-Z0-9]{9}$/D', $issuerNif) !== 1) {
            throw new \InvalidArgumentException('Invalid AEAT QR issuer NIF format.');
        }
        if ($invoiceNumber === '' || strlen($invoiceNumber) > 60
            || preg_match('/^[\x20-\x7E]+$/D', $invoiceNumber) !== 1) {
            throw new \InvalidArgumentException('Invalid AEAT QR invoice number.');
        }

        $params = [
            'nif' => $issuerNif,
            'numserie' => $invoiceNumber,
            'fecha' => $issueDate,
            'importe' => $amount,
        ];
        $encoded = [];
        foreach ($params as $key => $value) {
            $encoded[] = $key . '=' . rawurlencode($value);
        }

        return $this->environments->qrBaseUrl($environment) . '?' . implode('&', $encoded);
    }

    private function date(string $value): string
    {
        $value = trim($value);
        foreach (['!d-m-Y', '!Y-m-d', '!Y-m-d H:i:s', '!Y-m-d\\TH:i:sP'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false) {
                $errors = \DateTimeImmutable::getLastErrors();
                if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                    return $date->format('d-m-Y');
                }
            }
        }

        throw new \InvalidArgumentException('Invalid AEAT QR invoice issue date.');
    }

    private function amount(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException('Invalid AEAT QR invoice total.');
        }
        $number = (float) $value;
        if (!is_finite($number) || abs($number) >= 1000000000000) {
            throw new \InvalidArgumentException('AEAT QR invoice total exceeds the permitted format.');
        }

        return number_format($number, 2, '.', '');
    }
}
