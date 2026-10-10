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

        return self::hasTargetedCliImplementation($workerScriptPath);
    }

    /**
     * Fail closed if the flag and directed invocation only appear in comments
     * or string literals. This is a lexical guard, not proof of CLI behavior.
     */
    public static function hasTargetedCliImplementation(string $workerScriptPath): bool
    {
        $source = @file_get_contents($workerScriptPath);
        if (!is_string($source)) {
            return false;
        }

        $active = [];
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)) {
                continue;
            }
            $active[] = $token;
        }

        $hasFlag = false;
        $hasDirectedCall = false;
        foreach ($active as $index => $token) {
            if (!is_array($token)) {
                continue;
            }

            if ($token[0] === T_CONSTANT_ENCAPSED_STRING
                && $token[1] === "'--ds-order='"
            ) {
                $hasFlag = true;
            }

            if ($token[0] === T_STRING && $token[1] === 'runOneForDsOrder') {
                $previous = $active[$index - 1] ?? null;
                $next = $active[$index + 1] ?? null;
                if (is_array($previous) && $previous[0] === T_OBJECT_OPERATOR && $next === '(') {
                    $hasDirectedCall = true;
                }
            }
        }

        return $hasFlag && $hasDirectedCall;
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
