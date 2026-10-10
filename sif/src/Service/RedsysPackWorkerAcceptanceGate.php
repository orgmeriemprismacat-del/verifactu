<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-015 non-mutating decision gate for targeted Redsys queue acceptance.
 * Does not install, run or substitute the shared UC-003 worker.
 */
final class RedsysPackWorkerAcceptanceGate
{
    public static function supportsTargetedWorker(string $workerScriptPath): bool
    {
        if (!method_exists(RedsysCallbackWorker::class, 'runOneForDsOrder')) {
            return false;
        }

        $source = @file_get_contents($workerScriptPath);
        return is_string($source)
            && str_contains($source, "'--ds-order='")
            && str_contains($source, 'runOneForDsOrder(');
    }

    public static function validDsOrder(string $dsOrder): bool
    {
        return preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) === 1;
    }

    /** @return array<string, bool> */
    public static function workerChecks(array $worker, string $dsOrder, int $exitCode): array
    {
        return [
            'worker_exit_zero' => $exitCode === 0,
            'worker_ok' => ($worker['ok'] ?? false) === true,
            'worker_targeted' => ($worker['targeted'] ?? false) === true
                && (string) ($worker['ds_order'] ?? '') === $dsOrder,
            'worker_claimed_one' => ($worker['claimed'] ?? null) === 1,
            'worker_processed_one' => ($worker['processed'] ?? null) === 1,
            'worker_no_retries' => ($worker['retried'] ?? null) === 0,
            'worker_no_incidents' => ($worker['incidents'] ?? null) === 0,
        ];
    }
}
