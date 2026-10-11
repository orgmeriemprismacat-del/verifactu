<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ManualRefundPayloadBuilder
{
    public function forExistingInvoice(string $uuidFactura, array $input): array
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing refund invoice UUID');
        }

        $amount = $this->amount($this->required($input, ['amount', 'import', 'refund'], 'refund amount'));
        $movementDate = $this->requiredString($input, ['movement_date', 'data_pag', 'dataPag'], 'movement_date');
        $method = $this->method($this->optionalString($input, ['method'], 'TRANSFERENCIA'));
        $reference = $this->optionalString($input, ['reference', 'referencia', 'referencia_bancaria']);
        $bank = $this->optionalString($input, ['bank', 'banc']);

        // REFUND allocation semantics are owned by this builder, not by a
        // caller-controlled generic payment classification.
        if (array_key_exists('allocation_type', $input)) {
            $requestedAllocationType = $input['allocation_type'];
            if (!is_string($requestedAllocationType)
                || strtoupper(trim($requestedAllocationType)) !== 'INVOICE_REFUND'
            ) {
                throw SifException::validation('Manual refund requires INVOICE_REFUND allocation type');
            }
        }

        $explicitIdempotencyKey = $this->optionalString($input, ['idempotency_key']);
        $payload = [
            'idempotency_key' => $explicitIdempotencyKey !== null
                ? $explicitIdempotencyKey
                : $this->idempotencyKey($uuidFactura, $input, $amount, $movementDate, $reference, $bank),
            'movement_type' => 'REFUND',
            'method' => $method,
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => $movementDate,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => 'INVOICE_REFUND',
            ]],
        ];

        foreach (['reference' => $reference, 'bank' => $bank, 'notes' => $this->optionalString($input, ['notes', 'obs', 'observations'])] as $key => $value) {
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        $sourceEnrollmentId = $this->optional(
            $input,
            ['source_enrollment_id', 'id_insc_origin', 'id_insc_origen']
        );
        $explicitEnrollmentSource = array_key_exists('source_enrollment_id', $input)
            || array_key_exists('id_insc_origin', $input)
            || array_key_exists('id_insc_origen', $input);
        if ($explicitEnrollmentSource) {
            if (!is_int($sourceEnrollmentId) && !is_string($sourceEnrollmentId)) {
                throw SifException::validation('Refund source enrollment ID must be an integer');
            }
            $literal = (string) $sourceEnrollmentId;
            if (preg_match('/^[1-9][0-9]{0,17}$/D', $literal) !== 1) {
                throw SifException::validation('Refund source enrollment ID must be an exact positive integer');
            }
            $sourceId = filter_var($literal, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if ($sourceId === false) {
                throw SifException::validation('Refund source enrollment ID is outside integer range');
            }
            $payload['source_enrollment_id'] = $sourceId;
        }

        foreach ([
            'correlation_id' => ['correlation_id'],
            'uuid_operation' => ['uuid_operation'],
        ] as $key => $keys) {
            $value = $this->optionalString($input, $keys);
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        if (mb_strlen((string) $payload['idempotency_key'], 'UTF-8') > 120) {
            throw SifException::validation('Refund idempotency key is too long');
        }

        if (isset($payload['correlation_id'])
            && mb_strlen((string) $payload['correlation_id'], 'UTF-8') > 120
        ) {
            throw SifException::validation('Refund correlation ID is too long');
        }

        return $payload;
    }

    private function idempotencyKey(
        string $uuidFactura,
        array $input,
        string $amount,
        string $movementDate,
        ?string $reference,
        ?string $bank
    ): string {
        if ($reference !== null) {
            return 'REFUND|REF:' . $this->keyPart($reference);
        }

        $invoiceRef = $this->optionalString($input, ['num_visible', 'invoice_ref', 'num_fact', 'numFact'], $uuidFactura);
        $date = substr($movementDate, 0, 10);

        return 'REFUND'
            . '|FACT:' . $this->keyPart((string) $invoiceRef)
            . '|DATA:' . $this->keyPart($date)
            . '|IMPORT:' . $amount
            . '|BANC:' . $this->keyPart($bank ?? 'NULL');
    }

    private function method(?string $value): string
    {
        $method = strtoupper(trim((string) $value));
        if (!in_array($method, ['TRANSFERENCIA', 'MANUAL', 'REDSYS'], true)) {
            throw SifException::validation('Invalid manual refund method');
        }

        return $method;
    }

    private function amount(mixed $value): string
    {
        // The refund amount is persisted, allocated and consumed from a fund
        // lot. Never silently round a third decimal or accept float/scientific
        // JSON amounts. Use the precise DECIMAL(12,2) wire contract.
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Refund amount must be an exact decimal string or integer');
        }
        $literal = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $literal) !== 1) {
            throw SifException::validation('Refund amount exceeds exact DECIMAL(12,2) precision');
        }
        [$whole, $fraction] = array_pad(explode('.', $literal, 2), 2, '');
        $amount = $whole . '.' . str_pad($fraction, 2, '0');
        if ($amount === '0.00') {
            throw SifException::validation('Refund amount must be positive');
        }
        return $amount;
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
