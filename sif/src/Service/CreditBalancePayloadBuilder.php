<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Domain\StrictMoneyCents;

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

        $rawAmount = $this->required($input, ['amount', 'import'], 'compensation amount');
        if (!is_string($rawAmount) && !is_int($rawAmount)) {
            throw SifException::validation('Compensation amount must be an exact decimal');
        }
        $cents = StrictMoneyCents::parse((string) $rawAmount);
        if ($cents <= 0 || $cents > 999999999999) {
            throw SifException::validation('Invalid compensation amount');
        }
        $amount = intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
        $movementDate = $this->movementDate(
            $this->requiredString($input, ['movement_date', 'data_moviment', 'data'], 'movement_date')
        );
        $invoiceRef = trim((string) ($invoice['NUM_VISIBLE'] ?? $uuidFactura));

        $explicitIdempotencyKey = $this->optionalString($input, ['idempotency_key']);
        $applicationKey = $explicitIdempotencyKey
            ?? ('COMPENSACIO|UUID_CREDIT:' . $uuidCredit . '|FACT:' . $invoiceRef . '|IMPORT:' . $amount);
        $payload = [
            'idempotency_key' => $applicationKey,
            'movement_type' => 'COMPENSATION',
            'method' => 'COMPENSACIO',
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => $movementDate,
            // A credit can fund several independent applications. The receipt
            // identifies this application; UUID_CREDIT remains in the fund trail.
            'provider_ref' => CreditCompensationReceiptIdentity::reference($uuidCredit, $applicationKey),
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => $this->optionalString($input, ['allocation_type'], 'CREDIT_COMPENSATION'),
            ]],
        ];

        if (array_key_exists('credit_review_confirmed', $input)) {
            if (!is_bool($input['credit_review_confirmed'])) {
                throw SifException::validation('Credit review confirmation must be boolean');
            }
            $payload['credit_review_confirmed'] = $input['credit_review_confirmed'];
        }
        if (array_key_exists('expected_context_hash', $input)) {
            if (!is_string($input['expected_context_hash']) || preg_match('/^[a-f0-9]{64}$/D', $input['expected_context_hash']) !== 1) {
                throw SifException::validation('Invalid compensation review context');
            }
            $payload['expected_context_hash'] = $input['expected_context_hash'];
        }

        $notes = $this->optionalString($input, ['notes', 'obs', 'observations']);
        if ($notes !== null) {
            $payload['notes'] = $notes;
        }

        $targetEnrollmentId = $this->optional(
            $input,
            ['target_enrollment_id', 'id_insc_dest', 'id_insc_desti']
        );
        if ($targetEnrollmentId !== null && $targetEnrollmentId !== '') {
            if ((!is_int($targetEnrollmentId) && !is_string($targetEnrollmentId))
                || preg_match('/^[1-9][0-9]*$/D', (string) $targetEnrollmentId) !== 1
                || strlen((string) $targetEnrollmentId) > strlen((string) PHP_INT_MAX)
                || (strlen((string) $targetEnrollmentId) === strlen((string) PHP_INT_MAX)
                    && strcmp((string) $targetEnrollmentId, (string) PHP_INT_MAX) > 0)
            ) {
                throw SifException::validation('Invalid target enrollment ID for compensation');
            }
            $payload['target_enrollment_id'] = (int) $targetEnrollmentId;
        }

        if (isset($input['target_invoice_line_id']) && $input['target_invoice_line_id'] !== '') {
            $line=filter_var($input['target_invoice_line_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if((!is_string($input['target_invoice_line_id'])&&!is_int($input['target_invoice_line_id']))||!preg_match('/^[1-9][0-9]*$/D',(string)$input['target_invoice_line_id'])||$line===false||isset($payload['target_enrollment_id']))
                throw SifException::validation('Invalid independent compensation line');
            $payload['target_invoice_line_id']=$line;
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
        if (!is_string($value)) {
            throw SifException::validation("Invalid {$label}");
        }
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

        if (!is_string($value)) {
            throw SifException::validation('Invalid string field: ' . $keys[0]);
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
