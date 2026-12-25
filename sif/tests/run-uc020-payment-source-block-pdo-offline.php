<?php

declare(strict_types=1);

// Isolate the source-block predicate from the independently-owned group payer
// guard. The fake does not test the group-school policy or open any SQL.
namespace Prisma\Sif\Service {
    final class GroupSchoolPayerTakeoverGuard
    {
        public static int $checks = 0;
        public static bool $deny = false;
        public function assertOriginalIndividualCheckoutAllowed(\PDO $db, int $idInsc, int $idpag): void
        {
            self::$checks++;
            if (self::$deny) {
                throw \Prisma\Sif\Exception\SifException::conflict('Original individual link transferred to school');
            }
        }
    }
}
namespace {
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/PaymentLinkSourceBlockGuard.php';
require __DIR__ . '/../src/Service/PaymentLinkRevocationNotice.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentLinkSourceBlockGuard;
use Prisma\Sif\Service\GroupSchoolPayerTakeoverGuard;

final class Uc020SourceBlockStmt extends \PDOStatement
{
    public array $params = [];
    public function __construct(private array $spec)
    {
    }
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (($this->spec['execute_throw'] ?? false) === true) {
            throw new \PDOException('PRIVATE_BLOCK_SQL_EXECUTE');
        }
        return ($this->spec['execute_false'] ?? false) !== true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (($this->spec['fetch_throw'] ?? false) === true) {
            throw new \PDOException('PRIVATE_BLOCK_SQL_FETCH');
        }
        return $this->spec['row'] ?? false;
    }
    public function errorCode(): ?string
    {
        if (($this->spec['state_throw'] ?? false) === true) {
            throw new \PDOException('PRIVATE_BLOCK_SQL_STATE');
        }
        return array_key_exists('sqlstate', $this->spec) ? $this->spec['sqlstate'] : '00000';
    }
}
final class Uc020SourceBlockDb extends \PDO
{
    public array $queries = [];
    public array $statements = [];
    public function __construct(private array $spec = [])
    {
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query;
        if (($this->spec['prepare_throw'] ?? false) === true) {
            throw new \PDOException('PRIVATE_BLOCK_SQL_PREPARE');
        }
        if (($this->spec['prepare_false'] ?? false) === true) {
            return false;
        }
        return $this->statements[] = new Uc020SourceBlockStmt($this->spec);
    }
}

$passed = 0;
$failed = 0;
function check(string $name, bool $ok): void
{
    global $passed, $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? ++$passed : ++$failed;
}
function throwsStatus(callable $operation, int $status): bool
{
    try {
        $operation();
        return false;
    } catch (\Throwable $error) {
        return $error instanceof SifException && $error->getCode() === $status
            && !str_contains($error->getMessage(), 'PRIVATE_BLOCK_SQL');
    }
}
function configure(bool $enabled): void
{
    putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . ($enabled ? '1' : '0'));
}

$policy = new PaymentLinkSourceBlockGuard();
configure(false);
foreach ([['idInsc' => 0, 'idpag' => 700], ['idInsc' => 41, 'idpag' => 0],
    ['idInsc' => -1, 'idpag' => 700]] as $bad) {
    $db = new Uc020SourceBlockDb();
    $before = GroupSchoolPayerTakeoverGuard::$checks;
    check('invalid-source-scope-422', throwsStatus(
        fn() => $policy->assertCourseLinkUsable($db, $bad['idInsc'], $bad['idpag']), 422
    ) && $db->queries === [] && GroupSchoolPayerTakeoverGuard::$checks === $before);
}
$db = new Uc020SourceBlockDb(['prepare_false' => true]);
$before = GroupSchoolPayerTakeoverGuard::$checks;
$policy->assertCourseLinkUsable($db, 41, 700);
check('flag-off-honors-existing-boundary-without-query', $db->queries === []
    && GroupSchoolPayerTakeoverGuard::$checks === $before + 1);
GroupSchoolPayerTakeoverGuard::$deny = true;
check('group-school-denial-still-precedes-source-flag', throwsStatus(
    fn() => $policy->assertCourseLinkUsable(new Uc020SourceBlockDb(), 41, 700), 409
));
GroupSchoolPayerTakeoverGuard::$deny = false;
configure(true);
foreach (['00000', '02000'] as $state) {
    $db = new Uc020SourceBlockDb(['row' => false, 'sqlstate' => $state]);
    $policy->assertCourseLinkUsable($db, 41, 700);
    check('valid-absent-revocation-' . $state, count($db->queries) === 1
        && str_contains($db->queries[0], "SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')")
        && $db->statements[0]->params === ['41', 700]);
}
foreach ([1, '1'] as $found) {
    $db = new Uc020SourceBlockDb(['row' => $found]);
    check('revoked-course-link-stays-blocked-' . gettype($found), throwsStatus(
        fn() => $policy->assertCourseLinkUsable($db, 41, 700), 409
    ) && count($db->queries) === 1);
}
foreach (['prepare_false', 'execute_false', 'prepare_throw', 'execute_throw',
    'fetch_throw', 'state_throw'] as $mode) {
    $db = new Uc020SourceBlockDb([$mode => true]);
    check('source-block-query-' . $mode . '-503', throwsStatus(
        fn() => $policy->assertCourseLinkUsable($db, 41, 700), 503
    ) && count($db->queries) === 1);
}
foreach ([null, '', 'HY000', '23000'] as $state) {
    $db = new Uc020SourceBlockDb(['sqlstate' => $state]);
    check('ambiguous-source-block-state-' . var_export($state, true) . '-503', throwsStatus(
        fn() => $policy->assertCourseLinkUsable($db, 41, 700), 503
    ));
}
configure(false);
echo "UC-020 source-block PDO: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
}
