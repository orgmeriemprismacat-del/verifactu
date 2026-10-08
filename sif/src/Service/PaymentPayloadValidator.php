<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class PaymentPayloadValidator
{
    public function validateIdempotencyKey(array $payload): string
    {
        if (!array_key_exists('idempotency_key', $payload)) {
            throw SifException::validation('Missing payment field idempotency_key');
        }

        if (!is_string($payload['idempotency_key'])) {
            throw SifException::validation('Invalid payment field idempotency_key');
        }

        $key = trim($payload['idempotency_key']);
        if ($key === '' || mb_strlen($key, 'UTF-8') > 120) {
            throw SifException::validation('Invalid payment field idempotency_key');
        }

        return $key;
    }

    public function validate(array $payload): array
    {
        $payload['idempotency_key'] = $this->validateIdempotencyKey($payload);

        foreach (['movement_type', 'method', 'source_channel', 'amount', 'movement_date', 'allocations'] as $key) {
            if (!array_key_exists($key, $payload)) {
                throw SifException::validation("Missing payment field {$key}");
            }
        }

        foreach (['source_channel', 'movement_date'] as $key) {
            if (!is_string($payload[$key]) || trim($payload[$key]) === '') {
                throw SifException::validation("Invalid payment field {$key}");
            }
        }

        $sourceChannel = strtoupper(trim($payload['source_channel']));
        if (mb_strlen($sourceChannel, 'UTF-8') > 30
            || !in_array($sourceChannel, [
                'INTRANET',
                'ECOMMERCE',
                'WEB',
                'STUDENT_PORTAL',
                'ALUMNE',
                'PAY_PRISMA',
                'PAY.PRISMA.CAT',
                'SIF_PANEL',
                'SIF_API',
                'REDSYS_CALLBACK',
                'REDSYS_WORKER',
                'REDSYS',
                'CLI',
                'SCHEDULED_PROCESS',
                'RECONCILIATION',
                'TPV',
                'LEGACY_SYNC',
                'MIGRATION',
                'ADMIN_TOOL',
            ], true)
        ) {
            throw SifException::validation('Invalid payment field source_channel');
        }
        $payload['source_channel'] = $sourceChannel;

        if (!in_array($payload['movement_type'], ['CHARGE', 'REFUND', 'COMPENSATION'], true)) {
            throw SifException::validation('Invalid movement type');
        }

        if (!in_array($payload['method'], ['REDSYS', 'TRANSFERENCIA', 'COMPENSACIO', 'MANUAL'], true)) {
            throw SifException::validation('Invalid payment method');
        }

        $payload['movement_date'] = $this->movementDate(
            $payload['movement_date']
        );

        foreach ([
            'provider_ref' => 80,
            'ds_order' => 40,
            'reference' => 120,
            'bank' => 120,
        ] as $field => $maxLength) {
            if (!array_key_exists($field, $payload)
                || $payload[$field] === null
                || $payload[$field] === ''
            ) {
                continue;
            }
            if (!is_string($payload[$field])
                || mb_strlen(trim($payload[$field]), 'UTF-8') > $maxLength
            ) {
                throw SifException::validation('Invalid payment field ' . $field);
            }
        }

        $paymentCents = $this->positiveMoneyToCents($payload['amount'], 'Invalid payment amount');

        if (!is_array($payload['allocations']) || count($payload['allocations']) < 1) {
            throw SifException::validation('Payment requires at least one allocation');
        }

        $allocatedCents = 0;
        $installmentAllocationCount = 0;
        foreach ($payload['allocations'] as $index => $allocation) {
            if (!is_array($allocation)) {
                throw SifException::validation("Invalid payment allocation {$index}");
            }

            foreach (['uuid_factura', 'amount', 'allocation_type'] as $key) {
                if (!array_key_exists($key, $allocation)) {
                    throw SifException::validation("Missing payment allocation field {$key}");
                }
            }

            if (!is_string($allocation['uuid_factura']) || trim($allocation['uuid_factura']) === '') {
                throw SifException::validation('Invalid payment allocation invoice');
            }

            if (!is_string($allocation['allocation_type'])
                || trim($allocation['allocation_type']) === ''
                || mb_strlen(trim($allocation['allocation_type']), 'UTF-8') > 30
            ) {
                throw SifException::validation('Invalid payment allocation type');
            }

            if (strtoupper(trim($allocation['allocation_type'])) === 'INSTALLMENT_PAYMENT') {
                $installmentAllocationCount++;
            }

            $allocatedCents += $this->positiveMoneyToCents(
                $allocation['amount'],
                'Invalid payment allocation amount'
            );
        }

        if ($allocatedCents !== $paymentCents) {
            throw SifException::validation('Payment allocations must equal payment amount');
        }

        $hasEnrollmentPlan = array_key_exists('enrollment_allocations', $payload);
        if ($hasEnrollmentPlan && !is_array($payload['enrollment_allocations'])) {
            throw SifException::validation('Invalid payment enrollment_allocations');
        }

        $enrollmentPlan = $hasEnrollmentPlan
            ? $payload['enrollment_allocations']
            : [];

        if ($enrollmentPlan !== []
            && $payload['movement_type'] !== 'CHARGE'
        ) {
            throw SifException::validation(
                'Enrollment fund allocations require a CHARGE payment'
            );
        }

        if ($installmentAllocationCount > 0) {
            if ($installmentAllocationCount !== 1
                || count($payload['allocations']) !== 1
            ) {
                throw SifException::validation(
                    'Installment payment requires exactly one invoice allocation'
                );
            }

            $this->positiveInteger(
                $payload['inscription_id'] ?? null,
                'Installment payment requires inscription_id'
            );

            if ($enrollmentPlan !== []) {
                throw SifException::validation(
                    'Installment payment cannot include enrollment_allocations'
                );
            }
        }

        return $payload;
    }

    private function movementDate(mixed $value): string
    {
        if (!is_string($value)) {
            throw SifException::validation('Invalid payment field movement_date');
        }

        $raw = trim($value);
        $timezoneName = trim((string) (
            getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'
        ));

        try {
            $timezone = new \DateTimeZone($timezoneName);
        } catch (\Throwable) {
            throw new \RuntimeException('Invalid SIF business timezone');
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat(
                '!' . $format,
                $raw,
                $timezone
            );
            if (!$date instanceof \DateTimeImmutable
                || $date->format($format) !== $raw
            ) {
                continue;
            }

            $normalized = $format === 'Y-m-d'
                ? $date->format('Y-m-d 00:00:00')
                : $date->format('Y-m-d H:i:s');

            $movement = new \DateTimeImmutable($normalized, $timezone);
            $todayEnd = (new \DateTimeImmutable('today', $timezone))
                ->setTime(23, 59, 59);

            if ($movement > $todayEnd) {
                throw SifException::validation(
                    'Payment movement date cannot be in the future'
                );
            }

            return $normalized;
        }

        throw SifException::validation('Invalid payment field movement_date');
    }

    private function positiveInteger(mixed $value, string $message): int
    {
        if (is_int($value)) {
            if ($value > 0) {
                return $value;
            }

            throw SifException::validation($message);
        }

        if (!is_string($value)) {
            throw SifException::validation($message);
        }

        $raw = trim($value);
        if (preg_match('/^[1-9]\d*$/D', $raw) !== 1) {
            throw SifException::validation($message);
        }

        $max = (string) PHP_INT_MAX;
        if (strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)
        ) {
            throw SifException::validation($message);
        }

        return (int) $raw;
    }

    private function positiveMoneyToCents(mixed $value, string $message): int
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw SifException::validation($message);
        }

        $raw = trim((string) $value);
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation($message);
        }

        [$whole, $decimal] = array_pad(explode('.', $raw, 2), 2, '0');
        $decimal = str_pad($decimal, 2, '0');
        $cents = ((int) $whole * 100) + (int) $decimal;

        if ($cents <= 0) {
            throw SifException::validation($message);
        }

        return $cents;
    }
}
