<?php

declare(strict_types=1);

// UC-088: obsolete N fiscal recipients / one bank CHARGE planner is RETIRED.
// Verify the owned main implementation never reaches PDO, even if stale
// pre-merge branches or flags would otherwise claim a preview is permissible.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackMultiRecipientLockedCoverageRepository;

final class Uc088RetiredPlanRejectSqlPdo extends PDO
{
    public int $queries = 0;
    public function __construct() {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        throw new RuntimeException('Retired multi-recipient bank plan reached PDO');
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        ++$this->queries;
        throw new RuntimeException('Retired multi-recipient bank plan queried PDO');
    }
}

$passed = 0;
$source = file_get_contents(dirname(__DIR__) . '/src/Repository/PackMultiRecipientLockedCoverageRepository.php');
if (!is_string($source)) throw new RuntimeException('Missing exact repository source');
$methodStart = strpos($source, 'public function planLocked(');
$guard = strpos($source, "throw SifException::conflict(\n            'PACK multi-recipient one-charge planner retired; split payment per fiscal recipient'");
$firstDb = strpos($source, 'if (!$db->inTransaction())', $methodStart === false ? 0 : $methodStart);
if ($methodStart === false || $guard === false || $firstDb === false
    || !($methodStart < $guard && $guard < $firstDb)) {
    throw new RuntimeException('UC-088 obsolete one-charge planner is not retired before any SQL');
}
++$passed;

$oldEnv = getenv('SIF_ENV');
$oldFlag = getenv('SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED');
try {
    foreach ([
        ['DEVELOPMENT', '1'], ['TEST', '1'],
        ['PRODUCTION', '1'], ['DEVELOPMENT', '0'],
    ] as [$env, $flag]) {
        putenv('SIF_ENV=' . $env);
        putenv('SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED=' . $flag);
        $db = new Uc088RetiredPlanRejectSqlPdo();
        try {
            (new PackMultiRecipientLockedCoverageRepository())->planLocked(
                $db, '11111111-1111-4111-8111-111111111111', '123456789012'
            );
        } catch (SifException $exception) {
            if ($exception->getCode() === 409
                && str_contains($exception->getMessage(), 'split payment per fiscal recipient')
                && $db->queries === 0) {
                ++$passed;
                continue;
            }
            throw new RuntimeException('Retired planner wrong denial', 0, $exception);
        }
        throw new RuntimeException('Retired planner unexpectedly accepted an obsolete one-charge route');
    }
} finally {
    putenv($oldEnv === false ? 'SIF_ENV' : 'SIF_ENV=' . $oldEnv);
    putenv($oldFlag === false
        ? 'SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED'
        : 'SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED=' . $oldFlag);
}
echo "UC-088 retired N-recipients/one-CHARGE: {$passed} PASS, 0 FAIL (PDO stub, no SQL)\n";
