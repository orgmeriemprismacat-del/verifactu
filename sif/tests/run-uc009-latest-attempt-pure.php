<?php

declare(strict_types=1);

/**
 * Pure latest-attempt identity contract; no MySQL/HTTP/AEAT required.
 * Run: php sif/tests/run-uc009-latest-attempt-pure.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatLatestSubmissionAttemptGuard;

$uuid = 'abcdefab-cdef-4abc-8def-abcdefabcdef';
$selected = ['ID' => '0015', 'ATTEMPT_NO' => '02', 'UUID_ATTEMPT' => $uuid];
$latest = ['ID' => 15, 'ATTEMPT_NO' => 2, 'UUID_ATTEMPT' => strtoupper($uuid)];
$passed = 0;
$failed = 0;

$case = static function (string $name, bool $allowed, array $selectedRow, array $latestRow)
    use (&$passed, &$failed): void {
    try {
        AeatLatestSubmissionAttemptGuard::assertIdentity($selectedRow, $latestRow);
        if (!$allowed) {
            throw new RuntimeException('An outdated AEAT attempt was accepted');
        }
        ++$passed;
        echo "[PASS] {$name}\n";
    } catch (Throwable $error) {
        if (!$allowed && $error instanceof SifException && $error->getCode() === 409) {
            ++$passed;
            echo "[PASS] {$name} blocked (409)\n";
            return;
        }
        ++$failed;
        fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
    }
};

$case('latest row normalizes MySQL integers and UUID letter case', true, $selected, $latest);
$case('same attempt number, newer row ID must block older row', false, $selected, array_replace($latest, ['ID' => 16]));
$case('same attempt number, different UUID must block', false, $selected, array_replace($latest, [
    'UUID_ATTEMPT' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'
]));
$case('higher attempt number must block', false, $selected, array_replace($latest, ['ATTEMPT_NO' => 3]));
$case('lower attempt number is not the selected row', false, $selected, array_replace($latest, ['ATTEMPT_NO' => 1]));
$case('no selected ID', false, ['ATTEMPT_NO' => 2, 'UUID_ATTEMPT' => $uuid], $latest);
$case('no latest ID', false, $selected, ['ATTEMPT_NO' => 2, 'UUID_ATTEMPT' => $uuid]);
$case('zero attempt ID', false, $selected, array_replace($latest, ['ID' => 0]));
$case('zero attempt number', false, $selected, array_replace($latest, ['ATTEMPT_NO' => 0]));
$case('malformed nondecimal row ID', false, $selected, array_replace($latest, ['ID' => '1e1']));
$case('float attempt number is forbidden', false, $selected, array_replace($latest, ['ATTEMPT_NO' => 2.0]));
$case('missing latest UUID', false, $selected, array_replace($latest, ['UUID_ATTEMPT' => '']));


// Exercise the REAL assertLatest() SQL route with PDO-driver-independent doubles.
final class Uc009LatestAttemptFakeStatement extends PDOStatement
{
    public ?array $bound = null;
    private int $fetchCount = 0;
    public function __construct(private mixed $row, private mixed $runnerUp = false) {}
    public function execute(?array $params = null): bool
    {
        $this->bound = $params;
        return true;
    }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        ++$this->fetchCount;
        return ($this->fetchCount === 1 ? $this->row : $this->runnerUp) ?? false;
    }
}

final class Uc009LatestAttemptFakePdo extends PDO
{
    public string $sql = '';
    public ?Uc009LatestAttemptFakeStatement $stmt = null;
    public function __construct(private mixed $row, private bool $failSql = false, private mixed $runnerUp = false) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql = $query;
        if ($this->failSql) {
            throw new PDOException('SYNTHETIC_AEAT_DB_FAILURE');
        }
        $this->stmt = new Uc009LatestAttemptFakeStatement($this->row, $this->runnerUp);
        return $this->stmt;
    }
}

$dbCase = static function (string $name, ?string $exceptionType, callable $call)
    use (&$passed, &$failed): void {
    try {
        $call();
        if ($exceptionType !== null) {
            throw new RuntimeException('Expected failure did not occur');
        }
        ++$passed;
        echo "[PASS] {$name}\n";
    } catch (Throwable $error) {
        if ($exceptionType !== null && $error instanceof $exceptionType) {
            ++$passed;
            echo "[PASS] {$name} blocked (" . get_class($error) . ")\n";
            return;
        }
        ++$failed;
        fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
    }
};

$dbCase('selects latest row under lock with bound queue ID', null, static function () use ($selected, $latest): void {
    $db = new Uc009LatestAttemptFakePdo($latest);
    AeatLatestSubmissionAttemptGuard::assertLatest($db, 51, $selected);
    if (!str_contains($db->sql, 'ORDER BY ATTEMPT_NO DESC, ID DESC')
        || !str_contains($db->sql, 'FOR UPDATE')
        || $db->stmt?->bound !== [51]
    ) {
        throw new RuntimeException('Missing deterministic locking/parameterized latest-attempt SELECT');
    }
});
$dbCase('locked latest row with tied number and newer ID refuses older attempt', SifException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo(array_replace($latest, ['ID' => 16])), 51, $selected
    ));
$dbCase('no latest row refuses reconciliation', SifException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo(false), 51, $selected
    ));
$dbCase('PDO query error propagates unchanged, not recast as fiscal conflict', PDOException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo(false, true), 51, $selected
    ));

$dbCase('distinct lower-number runner-up is permitted', null,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertUnambiguousMaximum(
        $latest, ['ID' => 14, 'ATTEMPT_NO' => 1]
    ));
$dbCase('pure tie at maximum number is rejected', SifException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertUnambiguousMaximum(
        $latest, ['ID' => 14, 'ATTEMPT_NO' => 2]
    ));
$dbCase('real locking query blocks even selected newest row if runner-up ties', SifException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo($latest, false, ['ID' => 14, 'ATTEMPT_NO' => 2]),
        51, $selected
    ));
$dbCase('real locking query accepts distinct lower-number runner-up', null,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo($latest, false, ['ID' => 14, 'ATTEMPT_NO' => 1]),
        51, $selected
    ));

$dbCase('missing runner-up number fails closed', SifException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo($latest, false, ['ID' => 14, 'ATTEMPT_NO' => null]),
        51, $selected
    ));
$dbCase('nondecimal runner-up number fails closed', SifException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo($latest, false, ['ID' => 14, 'ATTEMPT_NO' => '2e0']),
        51, $selected
    ));
$dbCase('runner-up number greater than head fails closed', SifException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo($latest, false, ['ID' => 14, 'ATTEMPT_NO' => 3]),
        51, $selected
    ));
$dbCase('zero runner-up number fails closed', SifException::class,
    static fn (): mixed => AeatLatestSubmissionAttemptGuard::assertLatest(
        new Uc009LatestAttemptFakePdo($latest, false, ['ID' => 14, 'ATTEMPT_NO' => 0]),
        51, $selected
    ));

echo "UC-009 latest attempt pure: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 24 ? 0 : 1);
