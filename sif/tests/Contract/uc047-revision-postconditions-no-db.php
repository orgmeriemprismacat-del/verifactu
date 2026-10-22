<?php

declare(strict_types=1);

// Real UC-047 revision cursor with in-memory PDO (no DB connection, flags or payment).
require dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/src/Repository/LegacySummaryRevisionRepository.php';
require dirname(__DIR__) . '/Support/Uc047JournalPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySummaryRevisionRepository;
use Prisma\Sif\Tests\Support\Uc047JournalPdo;

$repo = new LegacySummaryRevisionRepository();
$db = new Uc047JournalPdo();
$invoice = '11111111-1111-4111-8111-111111111111';
$number = 'A2026/7';
$passed = 0;
$failed = 0;
function uc047RevisionCheck(bool $ok, string $case): void {
    global $passed, $failed;
    if ($ok) { $passed++; echo "[PASS] {$case}\n"; }
    else { $failed++; fwrite(STDERR, "[FAIL] {$case}\n"); }
}
function uc047RevisionReject(callable $callback, int $code, string $case): void {
    try {
        $callback();
        uc047RevisionCheck(false, $case . ' accepted invalid cursor');
    } catch (SifException $e) {
        uc047RevisionCheck($e->getCode() === $code, $case . ' fails closed (' . $code . ')');
    }
}
$hashPaid = LegacySummaryRevisionRepository::hash($number, 'PAID');
$hashRefunded = LegacySummaryRevisionRepository::hash($number, 'REFUNDED');
$first = $repo->capture($db, $invoice, $number, 'PAID');
uc047RevisionCheck($first === ['revision'=>1,'snapshot_hash'=>$hashPaid], 'First observation allocates revision 1');
uc047RevisionCheck($db->revisions[$invoice] === ['VERSION_NO'=>1,'SNAPSHOT_HASH'=>$hashPaid],
    'First cursor and hash durably match the observed state');
$same = $repo->capture($db, $invoice, $number, 'PAID');
uc047RevisionCheck($same === $first, 'Repeated unchanged observation does not increment revision');
$second = $repo->capture($db, $invoice, $number, 'REFUNDED');
uc047RevisionCheck($second === ['revision'=>2,'snapshot_hash'=>$hashRefunded],
    'REFUNDED observation increments the revision');
uc047RevisionCheck($db->revisions[$invoice] === ['VERSION_NO'=>2,'SNAPSHOT_HASH'=>$hashRefunded],
    'Changed state is persisted before returning the revision');
$db->dropRevisionUpdate = true;
uc047RevisionReject(fn()=> $repo->capture($db, $invoice, $number, 'PAID'), 409,
    'Silent UPDATE cannot return a fabricated revision 3');
uc047RevisionCheck($db->revisions[$invoice] === ['VERSION_NO'=>2,'SNAPSHOT_HASH'=>$hashRefunded]
    && !$db->inTransaction(), 'Failed UPDATE keeps last confirmed revision and rolls back');
$db->dropRevisionUpdate = false;
$third = $repo->capture($db, $invoice, $number, 'PAID');
uc047RevisionCheck($third === ['revision'=>3,'snapshot_hash'=>$hashPaid],
    'Retry after restoring persistence advances once to revision 3');
$newInvoice = '22222222-2222-4222-8222-222222222222';
$db->dropRevisionUpdate = true;
uc047RevisionReject(fn()=> $repo->capture($db, $newInvoice, $number, 'PAID'), 409,
    'Silent initial UPDATE cannot leave a revision 0 cursor');
uc047RevisionCheck(!array_key_exists($newInvoice, $db->revisions),
    'Failed initial cursor allocation is rolled back entirely');
$db->dropRevisionUpdate = false;
$db->revisions[$newInvoice] = ['VERSION_NO'=>'INVALID', 'SNAPSHOT_HASH'=>''];
uc047RevisionReject(fn()=> $repo->capture($db, $newInvoice, $number, 'PAID'), 409,
    'Corrupt revision type is rejected before mutation');
uc047RevisionCheck($db->revisions[$newInvoice]['VERSION_NO'] === 'INVALID',
    'Corrupt cursor is not silently reset');
$db->revisions[$newInvoice] = ['VERSION_NO'=>1, 'SNAPSHOT_HASH'=>''];
uc047RevisionReject(fn()=> $repo->capture($db, $newInvoice, $number, 'REFUNDED'), 409,
    'Missing hash in existing cursor cannot invent a new revision');
$db->revisions[$newInvoice] = ['VERSION_NO'=>1, 'SNAPSHOT_HASH'=>str_repeat('Z', 64)];
uc047RevisionReject(fn()=> $repo->capture($db, $newInvoice, $number, 'REFUNDED'), 409,
    'Non-hex cursor hash cannot be silently rewritten');
$db->revisions[$newInvoice] = ['VERSION_NO'=>0, 'SNAPSHOT_HASH'=>str_repeat('a', 64)];
uc047RevisionReject(fn()=> $repo->capture($db, $newInvoice, $number, 'PAID'), 409,
    'Unallocated cursor must have the empty sentinel hash');
$db->revisions[$newInvoice] = ['VERSION_NO'=>0, 'SNAPSHOT_HASH'=>str_repeat(' ', 64)];
$fromPadded = $repo->capture($db, $newInvoice, $number, 'PAID');
uc047RevisionCheck($fromPadded === ['revision'=>1,'snapshot_hash'=>$hashPaid],
    'MySQL CHAR padding of the empty initial hash is accepted');
$db->active = true;
uc047RevisionReject(fn()=> $repo->capture($db, $invoice, $number, 'PAID'), 409,
    'Open SIF transaction cannot own a postcommit revision');
$db->active = false;
$db->failQuery = 'UPDATE sif_legacy_summary_revision SET VERSION_NO';
uc047RevisionReject(fn()=> $repo->capture($db, $invoice, $number, 'REFUNDED'), 503,
    'SQL update failure is sanitized');
uc047RevisionCheck(!$db->inTransaction() && $db->revisions[$invoice]['VERSION_NO'] === 3,
    'SQL failure transaction is rolled back');
$db->failQuery = null;

echo "UC-047 revision cursor postconditions: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
