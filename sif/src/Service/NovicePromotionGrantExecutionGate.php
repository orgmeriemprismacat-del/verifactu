<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-111 A111-04: read-only policy for a controlled, operator-triggered
 * post-payment promotional grant batch. Does not open PDO or perform grants.
 * A flag alone NEVER executes a batch: CLI --execute is also required.
 */
final class NovicePromotionGrantExecutionGate
{
    private const TARGETS = [
        'development' => 'sif_dev',
        'preproduction' => 'sif_pre',
        'production' => 'factures',
    ];

    /** @param list<string> $arguments
     *  @return array{execute:bool,limit:int,environment:string}
     */
    public static function plan(
        array $arguments,
        string $environment,
        bool $enabled,
        bool $productionEnabled
    ): array {
        if (!in_array($environment, ['test', 'development', 'preproduction', 'production'], true)) {
            throw new \DomainException('UC111_GRANT_ENVIRONMENT_NOT_ALLOWED', 503);
        }
        $limit = 100;
        $limitSeen = false;
        $execute = false;
        $modeSeen = false;
        foreach ($arguments as $argument) {
            if ($argument === '--execute' || $argument === '--preview') {
                if ($modeSeen) {
                    throw new \InvalidArgumentException('UC111_GRANT_DUPLICATE_MODE', 422);
                }
                $modeSeen = true;
                $execute = $argument === '--execute';
                continue;
            }
            if (is_string($argument) && preg_match('/^--limit=([1-9][0-9]{0,2})$/D', $argument, $match) === 1) {
                if ($limitSeen || (int)$match[1] > 500) {
                    throw new \InvalidArgumentException('UC111_GRANT_LIMIT_NOT_ALLOWED', 422);
                }
                $limitSeen = true;
                $limit = (int)$match[1];
                continue;
            }
            throw new \InvalidArgumentException('UC111_GRANT_ARGUMENT_NOT_ALLOWED', 422);
        }
        // Pure preview may not connect to DB or infer actual readiness.
        if ($execute && (!$enabled || ($environment === 'production' && !$productionEnabled))) {
            throw new \DomainException('UC111_GRANT_NOT_APPROVED', 503);
        }
        return ['execute' => $execute, 'limit' => $limit, 'environment' => $environment];
    }

    public static function assertActualDatabase(string $environment, string $database): void
    {
        if ($database === '' || trim($database) !== $database) {
            throw new \DomainException('UC111_GRANT_DATABASE_MISMATCH', 503);
        }
        if ($environment === 'test') {
            if (preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $database) === 1) {
                return;
            }
        } elseif (($expected = self::TARGETS[$environment] ?? null) !== null && $database === $expected) {
            return;
        }
        throw new \DomainException('UC111_GRANT_DATABASE_MISMATCH', 503);
    }

    /**
     * Emit only aggregate counts, not UUIDs, personal data or SQL errors.
     * @return array{candidates:int,issued:int,reused:int,conflicts:int,errors:int,ok:bool}
     */
    public static function safeSummary(array $result): array
    {
        $counts = [];
        foreach (['candidates','issued','reused','conflicts','errors'] as $key) {
            if (!array_key_exists($key, $result) || !is_int($result[$key]) || $result[$key] < 0) {
                throw new \DomainException('UC111_GRANT_RESULT_UNTRUSTED', 503);
            }
            $counts[$key] = $result[$key];
        }
        if ($counts['issued'] + $counts['reused'] + $counts['conflicts'] + $counts['errors'] !== $counts['candidates']) {
            throw new \DomainException('UC111_GRANT_RESULT_INCONSISTENT', 503);
        }
        return $counts + ['ok' => $counts['conflicts'] === 0 && $counts['errors'] === 0];
    }
}
