<?php

declare(strict_types=1);

/**
 * UC-111 direct journal/API ID boundary: no DB connection or HTTP side effects.
 * php sif/tests/run-uc111-journal-request-id-pure.php
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NoviceSecretaryDecisionJournalRepository;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;

final class Uc111NoSqlPdo extends PDO
{
    public int $transactions = 0;
    public int $queries = 0;

    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function beginTransaction(): bool
    {
        ++$this->transactions;
        throw new RuntimeException('Unexpected database transaction');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        throw new RuntimeException('Unexpected SQL query');
    }
}

$passed = 0;
$assert = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$passed;
};
$invalid = static function (callable $action, string $label) use (&$assert): void {
    try {
        $action();
    } catch (SifException $error) {
        $assert($error->getCode() === 422
            && $error->getMessage() === 'Invalid novice decision request id',
            $label);
        return;
    }
    throw new RuntimeException('Noncanonical ID accepted: ' . $label);
};

$repo = new NoviceSecretaryDecisionJournalRepository(
    new UuidGenerator(), new NoviceSecretaryDecisionJournalPolicy()
);
$db = new Uc111NoSqlPdo();
$owned = new ReflectionMethod(NoviceSecretaryDecisionJournalRepository::class, 'owned');
$uuid = '11111111-1111-4111-8111-111111111111';

foreach (['', ' ', "\nfoo", "foo\n", "foo\r\n", "foo\t", "foo\0",
    "foo\x7F", 'foo/bar', 'foo bar', 'é', str_repeat('x', 121)] as $i => $bad) {
    $invalid(static fn() => NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($bad),
        "policy bad {$i}");
    $invalid(static fn() => $repo->begin($db, $bad, $uuid, 17, 1, 'secretary'),
        "begin bad {$i}");
    $invalid(static fn() => $owned->invoke($repo, $db, $bad, 'secretary'),
        "replay bad {$i}");
    // These public phase boundaries must reject malformed IDs before any
    // SIF BEGIN or WEB read, not merely inside owned() after BEGIN.
    $invalid(static fn() => $repo->confirmLegacy($db, $db, $bad, 'secretary'),
        "confirmLegacy bad {$i}");
    $invalid(static fn() => $repo->confirmProjection($db, $db, $bad, 'secretary'),
        "confirmProjection bad {$i}");
    $invalid(static fn() => $repo->confirmOutbox($db, $db, $bad, 'secretary', 'secretary@example.invalid'),
        "confirmOutbox bad {$i}");
    $invalid(static fn() => $repo->requireManualReview($db, $bad, 'secretary', 'UC111_REVIEW'),
        "requireManualReview bad {$i}");
}

foreach ([null, true, false, 1, 1.0, [], ['x'], new stdClass()] as $i => $bad) {
    $invalid(static fn() => NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($bad),
        "no coercion {$i}");
}

foreach (['id', 'req-111', 'X_0:z', str_repeat('a', 120), ' req-111 '] as $i => $good) {
    $assert(NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($good)
        === trim($good), "canonical good {$i}");
}

// A valid ID reaches the normal transaction entry; the fixture then
// aborts deliberately before any SQL, without granting any success.
try {
    $repo->begin($db, 'req-111', $uuid, 17, 1, 'secretary');
    throw new RuntimeException('Valid ID returned success without database');
} catch (RuntimeException $error) {
    $assert($error->getMessage() === 'Unexpected database transaction',
        'valid ID can enter existing DB boundary');
}
$assert($db->transactions === 1 && $db->queries === 0,
    'invalid IDs never opened a transaction or SQL');
echo "UC111 journal request identity: {$passed} PASS / 0 FAIL; no DB/HTTP.\n";
