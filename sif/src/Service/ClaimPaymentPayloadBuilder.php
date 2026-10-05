<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ClaimPaymentPayloadBuilder
{
    public function forExistingInvoice(string $uuidFactura, array $input): array
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing claim payment invoice UUID');
        }

        $amount = $this->amount($this->required($input, ['amount', 'import', 'pagament'], 'payment amount'));
        $movementDate = $this->movementDate(
            $this->requiredString($input, ['movement_date', 'data_pag', 'dataPag'], 'movement_date')
        );
        $method = $this->method($this->optionalString($input, ['method'], 'TRANSFERENCIA'));
        $externalReceiptId = $this->optionalString($input, ['external_receipt_id', 'receipt_id']);
        $externalReceiptType = $externalReceiptId !== null
            ? $this->externalReceiptType($this->optionalString($input, ['external_receipt_type']))
            : null;
        $reference = $externalReceiptId ?? $this->legacyReference($input);
        $bank = $this->optionalString($input, ['bank', 'banc']);
        $idpag = $this->optionalPositiveInt($input, ['idpag', 'IDPAG']);
        $createdBy = $this->optionalString($input, ['created_by', 'user', 'usuari']);

        $payload = [
            'idempotency_key' => $this->idempotencyKey(
                $uuidFactura,
                $input,
                $amount,
                $movementDate,
                $externalReceiptType,
                $externalReceiptId,
                $reference,
                $createdBy
            ),
            'movement_type' => 'CHARGE',
            'method' => $method,
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => $movementDate,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => 'CLAIM_PAYMENT',
            ]],
        ];

        foreach ([
            'reference' => $externalReceiptType === null || $externalReceiptType === 'BANK_REFERENCE'
                ? $reference
                : null,
            'ds_order' => $externalReceiptType === 'DS_ORDER' ? $externalReceiptId : null,
            'provider_ref' => $externalReceiptType === 'PROVIDER_REF' ? $externalReceiptId : null,
            'bank' => $externalReceiptId === null ? $bank : null,
            'idpag' => $idpag,
            'created_by' => $externalReceiptId === null ? $createdBy : null,
            'notes' => $this->optionalString($input, ['notes', 'obs', 'observations']),
        ] as $key => $value) {
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }

    private function legacyReference(array $input): ?string
    {
        return $this->optionalString($input, [
            'claim_reference',
            'reclamation_ref',
            'reclamacio_ref',
            'reference',
            'referencia',
            'referencia_bancaria',
        ]);
    }

    private function idempotencyKey(
        string $uuidFactura,
        array $input,
        string $amount,
        string $movementDate,
        ?string $externalReceiptType,
        ?string $externalReceiptId,
        ?string $reference,
        ?string $createdBy
    ): string {
        if ($externalReceiptId !== null) {
            return $this->receiptIdempotencyKey(
                $externalReceiptType,
                $externalReceiptId
            );
        }

        if ($reference !== null) {
            return 'CLAIM|REF:' . $this->keyPart($reference);
        }

        if ($createdBy === null) {
            throw SifException::validation('Claim payment without reference requires created_by');
        }

        $invoiceRef = $this->optionalString($input, ['num_visible', 'invoice_ref', 'num_fact', 'numFact'], $uuidFactura);
        $date = substr($movementDate, 0, 10);

        return 'CLAIM'
            . '|FACT:' . $this->keyPart((string) $invoiceRef)
            . '|DATA:' . $this->keyPart($date)
            . '|IMPORT:' . $amount
            . '|USUARI:' . $this->keyPart($createdBy);
    }

    private function receiptIdempotencyKey(
        ?string $externalReceiptType,
        string $externalReceiptId
    ): string {
        $prefix = 'CLAIM|RECEIPT';
        if ($externalReceiptType !== null) {
            $prefix .= ':' . $this->keyPart($externalReceiptType);
        }

        $readable = $prefix . ':' . $this->keyPart($externalReceiptId);
        if (strlen($readable) <= 120) {
            return $readable;
        }

        return $prefix . '|SHA256:' . hash('sha256', $externalReceiptId);
    }

    private function externalReceiptType(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $type = strtoupper(trim($value));
        if (!in_array($type, ['BANK_REFERENCE', 'DS_ORDER', 'PROVIDER_REF'], true)) {
            throw SifException::validation('Invalid external receipt type');
        }

        return $type;
    }

    private function method(?string $value): string
    {
        $method = strtoupper(trim((string) $value));
        if (!in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)) {
            throw SifException::validation('Invalid claim payment method');
        }

        return $method;
    }

    private function amount(mixed $value): string
    {
        $raw = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid payment amount');
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = ((int) $euros * 100)
            + (int) str_pad($decimals, 2, '0', STR_PAD_RIGHT);

        if ($cents <= 0) {
            throw SifException::validation('Invalid payment amount');
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function movementDate(string $value): string
    {
        foreach (['Y-m-d H:i:s', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat(
                '!' . $format,
                $value,
                new \DateTimeZone('Europe/Madrid')
            );
            $errors = \DateTimeImmutable::getLastErrors();

            if (
                $date instanceof \DateTimeImmutable
                && ($errors === false || (
                    ($errors['warning_count'] ?? 0) === 0
                    && ($errors['error_count'] ?? 0) === 0
                ))
                && $date->format($format) === $value
            ) {
                $today = new \DateTimeImmutable(
                    'today',
                    new \DateTimeZone('Europe/Madrid')
                );
                if ($date > $today->setTime(23, 59, 59)) {
                    throw SifException::validation(
                        'Claim payment movement_date cannot be future'
                    );
                }

                return $value;
            }
        }

        throw SifException::validation('Invalid movement_date');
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

    private function optionalPositiveInt(array $data, array $keys): ?int
    {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw SifException::validation('Invalid claim payment IDPAG');
        }

        return (int) $value;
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
