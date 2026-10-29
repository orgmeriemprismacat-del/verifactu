<?php
declare(strict_types=1);

/**
 * UC-088: the historical F-01 one-DS_ORDER / N-recipients planner is retired.
 * Check this even if a former test/DEV flag is enabled. No PDO statement
 * should execute and no payment or invoice can be written.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackMultiRecipientLockedCoverageRepository;

final class Uc088RetiredPlanPdo extends PDO
{
    public int $calls = 0;
    public function __construct() {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->calls;
        throw new RuntimeException('Retired planner must not prepare SQL');
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        ++$this->calls;
        throw new RuntimeException('Retired planner must not query SQL');
    }
}

$oldEnv = getenv('SIF_ENV');
$oldGate = getenv('SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED');
$checks = 0;
try {
    foreach ([
        ['DEVELOPMENT', '1'], ['TEST', '1'],
        ['PRODUCTION', '1'], ['DEVELOPMENT', '0'],
    ] as [$environment, $gate]) {
        putenv('SIF_ENV=' . $environment);
        putenv('SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED=' . $gate);
        $db = new Uc088RetiredPlanPdo();
        try {
            (new PackMultiRecipientLockedCoverageRepository())->planLocked(
                $db, '11111111-1111-4111-8111-111111111111', '123456789012'
            );
            throw new RuntimeException('FAIL: obsolete N recipients / 1 charge planner accepted');
        } catch (SifException $error) {
            if ($error->getCode() !== 409
                || !str_contains($error->getMessage(), 'split payment per fiscal recipient')
                || $db->calls !== 0) {
                throw new RuntimeException('FAIL: non-atomic retirement or wrong error', 0, $error);
            }
            ++$checks;
        }
    }
} finally {
    putenv($oldEnv === false ? 'SIF_ENV' : 'SIF_ENV=' . $oldEnv);
    putenv($oldGate === false
        ? 'SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED'
        : 'SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED=' . $oldGate);
}
echo "UC088 retired single-CHARGE multi-recipient planner: {$checks}/4 PASS (no SQL).\n";
