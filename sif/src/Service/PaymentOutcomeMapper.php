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
        if ($this->isRetryableInfrastructureError($exception)) {
            return 503;
        }

        $code = $exception->getCode();

        return is_int($code) && $code >= 400 && $code <= 599
            ? $code
            : 500;
    }

    private function isRetryableInfrastructureError(\Throwable $exception): bool
    {
        if (!$exception instanceof \PDOException) {
            return false;
        }

        $sqlState = strtoupper(trim((string) $exception->getCode()));
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '40001'
            || in_array($driverCode, [1205, 1213, 2006, 2013], true)
            || in_array((int) $exception->getCode(), [1205, 1213, 2006, 2013], true);
    }

    public function publicMessage(\Throwable $exception): string
    {
        return $this->status($exception) >= 500
            ? 'Internal server error'
            : $exception->getMessage();
    }
}
