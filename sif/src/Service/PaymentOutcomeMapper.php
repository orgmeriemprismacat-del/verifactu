<?php

namespace Prisma\Sif\Service;

final class PaymentOutcomeMapper
{
    public function success(array $result): string
    {
        return ($result['idempotency_reused'] ?? false) === true
            ? 'REUSED'
            : 'CREATED';
    }

    public function failure(\Throwable $exception): string
    {
        return match ($this->status($exception)) {
            409 => 'CONFLICT',
            503 => 'PENDING_RETRY',
            default => 'ERROR',
        };
    }

    public function status(\Throwable $exception): int
    {
        $code = $exception->getCode();

        return is_int($code) && $code >= 400 && $code <= 599
            ? $code
            : 500;
    }

    public function publicMessage(\Throwable $exception): string
    {
        return $this->status($exception) >= 500
            ? 'Internal server error'
            : $exception->getMessage();
    }
}
