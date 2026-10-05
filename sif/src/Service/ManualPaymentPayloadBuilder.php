<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ManualPaymentPayloadBuilder
{
    public function forExistingInvoice(string $uuidFactura, array $input): array
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing payment invoice UUID');
        }

        $amount = $this->amount($this->required($input, ['amount', 'import', 'pagament'], 'payment amount'));
        $movementDate = $this->movementDate(
            $this->requiredString($input, ['movement_date', 'data_pag', 'dataPag'], 'movement_date')
        );
        $method = $this->method($this->optionalString($input, ['method'], 'TRANSFERENCIA'));
        $reference = $this->optionalString($input, ['reference', 'referencia', 'referencia_bancaria']);
        $bank = $this->optionalString($input, ['bank', 'banc']);
        $externalBankEventId = $this->optionalString($input, ['external_bank_event_id', 'bank_event_id', 'provider_ref']);
        if ($externalBankEventId !== null && $bank !== null) {
            $bank = strtoupper($bank);
        }

        $canonicalReference = $externalBankEventId !== null
            ? $this->bankEventReference($bank, $externalBankEventId)
            : $reference;

        $payload = [
            'idempotency_key' => $this->idempotencyKey($method, $uuidFactura, $input, $amount, $movementDate, $reference, $bank, $externalBankEventId),
            'movement_type' => 'CHARGE',
            'method' => $method,
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => $movementDate,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => $this->optionalString($input, ['allocation_type'], 'INVOICE_PAYMENT'),
            ]],
        ];

        foreach (['provider_ref' => $externalBankEventId, 'reference' => $canonicalReference, 'bank' => $bank, 'notes' => $this->optionalString($input, ['notes', 'obs', 'observations'])] as $key => $value) {
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }

    private function bankEventReference(?string $bank, string $externalBankEventId): string
    {
        $hash = hash(
            'sha256',
            strtoupper(trim((string) ($bank ?? ''))) . "\n" . $externalBankEventId
        );

        return 'BANK_EVENT_SHA256:' . $hash;
    }

    private function idempotencyKey(
        string $method,
        string $uuidFactura,
        array $input,
        string $amount,
        string $movementDate,
        ?string $reference,
        ?string $bank,
        ?string $externalBankEventId
    ): string {
        if ($externalBankEventId !== null) {
            return $method . '|' . $this->bankEventReference($bank, $externalBankEventId);
        }

        if ($reference !== null) {
            return $method . '|REF:' . $this->keyPart($reference);
        }

        $invoiceRef = $this->optionalString($input, ['num_visible', 'invoice_ref', 'num_fact', 'numFact'], $uuidFactura);
        $date = substr($movementDate, 0, 10);

        return $method
            . '|FACT:' . $this->keyPart((string) $invoiceRef)
            . '|DATA:' . $this->keyPart($date)
            . '|IMPORT:' . $amount
            . '|BANC:' . $this->keyPart($bank ?? 'NULL');
    }

    private function method(?string $value): string
    {
        $method = strtoupper(trim((string) $value));
        if (!in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)) {
            throw SifException::validation('Invalid manual payment method');
        }

        return $method;
    }

    private function movementDate(string $value): string
    {
        $value = trim($value);
        $timezoneName = trim((string) (getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'));

        try {
            $timezone = new \DateTimeZone($timezoneName);
        } catch (\Throwable) {
            throw new \RuntimeException('Invalid SIF business timezone');
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value, $timezone);
            if (!$date instanceof \DateTimeImmutable || $date->format($format) !== $value) {
                continue;
            }

            $normalized = $format === 'Y-m-d'
                ? $date->format('Y-m-d 00:00:00')
                : $date->format('Y-m-d H:i:s');
            $movement = new \DateTimeImmutable($normalized, $timezone);
            $today = new \DateTimeImmutable('today', $timezone);

            if ($movement > $today->setTime(23, 59, 59)) {
                throw SifException::validation('Manual payment movement date cannot be in the future');
            }

            return $normalized;
        }

        throw SifException::validation('Invalid manual payment movement date');
    }

    private function amount(mixed $value): string
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw SifException::validation('Invalid payment amount');
        }

        $raw = trim(str_replace(',', '.', (string) $value));
        if (preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid payment amount');
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = ((int) $euros * 100) + (int) str_pad($decimals, 2, '0');
        if ($cents <= 0) {
            throw SifException::validation('Invalid payment amount');
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function requiredString(array $data, array $keys, string $label): string
    {
        $value = $this->required($data, $keys, $label);
        $string = trim((string) $value);
        if ($string === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $string;
    }

    private function required(array $data, array $keys, string $label): mixed
    {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $value;
    }

    private function optionalString(array $data, array $keys, ?string $default = null): ?string
    {
        $value = $this->optional($data, $keys);
        if ($value === null) {
            return $default;
        }

        $string = trim((string) $value);

        return $string === '' ? $default : $string;
    }

    private function optional(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                return $data[$key];
            }
        }

        return null;
    }

    private function keyPart(string $value): string
    {
        $part = trim($value);
        $part = preg_replace('/\s+/', '_', $part);

        if ($part === null || $part === '') {
            return 'NULL';
        }

        return $part;
    }
}
