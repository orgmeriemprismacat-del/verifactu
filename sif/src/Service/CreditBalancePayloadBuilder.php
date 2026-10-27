<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class CreditBalancePayloadBuilder
{
    public function forCreditBalance(array $input): array
    {
        if (array_key_exists('currency', $input)
            && (!is_string($input['currency']) || strtoupper(trim($input['currency'])) !== 'EUR')
        ) {
            throw SifException::validation('Credit balance supports EUR only');
        }

        $payload = [
            'holder_type' => strtoupper($this->requiredString($input, ['holder_type', 'tipus_titular'], 'holder_type')),
            'holder_name' => $this->requiredString($input, ['holder_name', 'holder_nom', 'nom_titular'], 'holder_name'),
            'amount' => $this->amount($this->required($input, ['amount', 'import'], 'credit amount')),
            'source_type' => strtoupper($this->requiredString($input, ['source_type', 'origen'], 'source_type')),
        ];

        foreach ([
            'holder_id' => ['holder_id', 'id_titular'],
            'source_id' => ['source_id', 'id_origen'],
            'source_enrollment_id' => ['source_enrollment_id', 'id_insc_origin', 'id_insc_origen'],
        ] as $key => $keys) {
            $value = $this->optional($input, $keys);
            if ($value !== null && $value !== '') {
                if ((!is_string($value) && !is_int($value))
                    || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
                    || filter_var($value, FILTER_VALIDATE_INT) === false
                ) {
                    throw SifException::validation('Invalid credit identifier ' . $key);
                }
                $payload[$key] = (int) $value;
            }
        }

        foreach ([
            'idempotency_key' => ['idempotency_key'],
            'holder_nif_cif' => ['holder_nif_cif', 'nif_cif', 'nif'],
            'uuid_factura_origen' => ['uuid_factura_origen', 'invoice_origin_uuid'],
            'uuid_factura_rectificativa' => ['uuid_factura_rectificativa', 'rectification_invoice_uuid'],
            'review_after' => ['review_after', 'revisar_despres'],
            'correlation_id' => ['correlation_id'],
            'uuid_operation' => ['uuid_operation'],
        ] as $key => $keys) {
            $value = $this->optionalString($input, $keys);
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        if (isset($payload['review_after'])) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $payload['review_after']);
            if ($date === false || $date->format('Y-m-d') !== $payload['review_after']) {
                throw SifException::validation('Invalid credit review date');
            }
        }

        if (isset($payload['idempotency_key']) && mb_strlen($payload['idempotency_key'], 'UTF-8') > 160) {
            throw SifException::validation('Credit idempotency key is too long');
        }

        if (isset($payload['source_enrollment_id']) && $payload['source_enrollment_id'] <= 0) {
            throw SifException::validation('Invalid source enrollment ID for credit balance');
        }

        if (isset($payload['correlation_id']) && mb_strlen($payload['correlation_id'], 'UTF-8') > 120) {
            throw SifException::validation('Credit correlation ID is too long');
        }

        return $payload;
    }

    public function forCompensation(string $uuidCredit, string $uuidFactura, array $input, array $invoice): array
    {
        $uuidCredit = trim($uuidCredit);
        $uuidFactura = trim($uuidFactura);

        if ($uuidCredit === '') {
            throw SifException::validation('Missing credit UUID');
        }

        if ($uuidFactura === '') {
            throw SifException::validation('Missing compensation invoice UUID');
        }

        $amount = $this->amount($this->required($input, ['amount', 'import'], 'compensation amount'));
        $movementDate = $this->movementDate(
            $this->requiredString($input, ['movement_date', 'data_moviment', 'data'], 'movement_date')
        );
        $invoiceRef = trim((string) ($invoice['NUM_VISIBLE'] ?? $uuidFactura));

        $explicitIdempotencyKey = $this->optionalString($input, ['idempotency_key']);
        $payload = [
            'idempotency_key' => $explicitIdempotencyKey
                ?? ('COMPENSACIO|UUID_CREDIT:' . $uuidCredit . '|FACT:' . $invoiceRef . '|IMPORT:' . $amount),
            'movement_type' => 'COMPENSATION',
            'method' => 'COMPENSACIO',
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => $movementDate,
            'provider_ref' => $uuidCredit,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => $this->optionalString($input, ['allocation_type'], 'CREDIT_COMPENSATION'),
            ]],
        ];

        $notes = $this->optionalString($input, ['notes', 'obs', 'observations']);
        if ($notes !== null) {
            $payload['notes'] = $notes;
        }

        $targetEnrollmentId = $this->optional(
            $input,
            ['target_enrollment_id', 'id_insc_dest', 'id_insc_desti']
        );
        if ($targetEnrollmentId !== null && $targetEnrollmentId !== '') {
            if (!is_numeric($targetEnrollmentId) || (int) $targetEnrollmentId <= 0) {
                throw SifException::validation('Invalid target enrollment ID for compensation');
            }
            $payload['target_enrollment_id'] = (int) $targetEnrollmentId;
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

        if (mb_strlen((string) $payload['idempotency_key'], 'UTF-8') > 160) {
            throw SifException::validation('Compensation idempotency key is too long');
        }

        if (isset($payload['correlation_id'])
            && mb_strlen((string) $payload['correlation_id'], 'UTF-8') > 120
        ) {
            throw SifException::validation('Compensation correlation ID is too long');
        }

        return $payload;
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
                throw SifException::validation('Compensation movement date cannot be in the future');
            }

            return $normalized;
        }

        throw SifException::validation('Invalid compensation movement date');
    }

    private function amount(mixed $value): string
    {
        return ManualCliMoneyAmount::normalize($value);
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
}
