<?php

declare(strict_types=1);

// Experimental owner-patch assessment only. Never applies a patch to the repo.
if (PHP_SAPI !== 'cli') { http_response_code(404); return; }
$ledger = $argv[1] ?? '';
if (count($argv) !== 2 || !is_file($ledger)) { fwrite(STDERR, "Usage: php test-owner-handoff-903.php /temporary/reviewed-owner-patched-ledger.php\n"); exit(2); }
$bytes = file_get_contents($ledger);
$blob = sha1('blob ' . strlen($bytes) . "\0" . $bytes);
$candidates = [
    '20ba6e18edf8d7678cae4e45aa379731df1dba90' => ['kind' => 'MAIN_PRESERVING',
        'source_git_blob' => '2f11eb5ad5c4a9cbc4e9aa67749afb0614e7a3d5', 'patch' => 'tools/uc028/owner-handoff-903-main.patch'],
    'f67067b419d7d3e52c92fa1db4ef21e0fc91d295' => ['kind' => 'OLDER_OWNER_903_BASELINE',
        'source_git_blob' => 'dba44f416f728ae7948878738a4a38b66056f0d8', 'patch' => 'tools/uc028/owner-handoff-903.patch'],
];
if (!isset($candidates[$blob])) {
    fwrite(STDERR, "This assay requires an exact documented temporary candidate; it does not apply or accept another patch.\n"); exit(2);
}
$candidate = $candidates[$blob];
require_once $ledger;
require_once dirname(__DIR__, 3) . '/sif/tests/bootstrap.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier;
use Prisma\Sif\Service\RefundRegistrationJournal;
use Prisma\Sif\Service\RefundRegistrationMonetaryLineage;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RefundWorkflowPdo;
use Prisma\Sif\Tests\Unit\RefundRegistrationWorkflowTest;

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$tests = new RefundRegistrationWorkflowTest();
function fixtureMethod(RefundRegistrationWorkflowTest $tests, string $name, mixed ...$arguments): mixed
{
    return (new ReflectionMethod($tests, $name))->invoke($tests, ...$arguments);
}

function completedTransfer(RefundRegistrationWorkflowTest $tests): stdClass
{
    $f = fixtureMethod($tests, 'transferFixture');
    unset($f->db->state['funds'][$f->transferTwo]);
    $f->db->state['funds'][$f->transferOne]['ID_INSC_DESTI'] = 30;
    $f->db->state['funds'][$f->transferOne]['DESTINATION_UUID_FACTURA'] = $f->invoiceThree;
    $f->db->state['funds'][$f->transferOne]['IMPORT'] = '100.00';
    $f->db->state['invoices'][$f->invoiceThree]['TOTAL'] = '100.00';
    $f->db->state['provenance'] = array_values(array_filter($f->db->state['provenance'], static fn ($r) => $r['UUID_MOVEMENT'] === $f->transferOne));
    foreach ($f->db->state['provenance'] as &$edge) {
        if ($edge['UUID_SOURCE_MOVEMENT'] === RefundWorkflowPdo::SOURCE_TWO) $edge['IMPORT'] = '80.00';
    }
    unset($edge);
    // Real signature verifier, with an ephemeral fixture identity. No signing
    // material is persisted; the workflow receives the verifier's actual output.
    $source = 'Synthetic source for the isolated owner interoperability assay';
    $pair = sodium_crypto_sign_keypair(); $secret = sodium_crypto_sign_secretkey($pair);
    $document = $f->evidence; unset($document['evidence_id']);
    $document['source_evidence_sha256'] = hash('sha256', $source);
    $f->config['refund_registration']['evidence_keys'] = ['SYNTHETIC' => [
        'public_key_hex' => bin2hex(sodium_crypto_sign_publickey($pair)), 'environment' => 'test',
        'methods' => ['TRANSFERENCIA'], 'providers' => ['SYNTHETIC-BANK']]];
    $document['signature'] = base64_encode(sodium_crypto_sign_detached(RefundRegistrationEvidenceVerifier::signingMessage($document), $secret));
    sodium_memzero($secret); sodium_memzero($pair);
    $f->evidence = (new RefundRegistrationEvidenceVerifier($f->config))->verify($document, $source);
    $f->preview = fixtureMethod($tests, 'preview', $f);
    $f->result = fixtureMethod($tests, 'confirm', $f, $f->preview);
    Assert::same('COMPLETED', $f->result['state']);
    Assert::same('10.00', $f->result['proposal']['amount']);
    $repo = new EnrollmentFundMovementRepository(new UuidGenerator());
    Assert::same('90.00', $repo->availableAmountForInscription($f->db, 30));
    $f->db->state['credits'][RefundWorkflowPdo::CREDIT] = [
        'UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'HOLDER_TYPE' => 'PERSON', 'HOLDER_ID' => 'PERSON-PRIVATE-28',
        'HOLDER_NIF_CIF' => null, 'HOLDER_NOM_RAO' => 'Synthetic Beneficiary', 'UUID_FACTURA_ORIGEN' => $f->invoiceThree,
        'IMPORT_ORIGINAL' => '90.00', 'IMPORT_DISPONIBLE' => '90.00', 'ESTAT' => 'ACTIVE', 'SOURCE_TYPE' => 'RECTIFICATION'];
    return $f;
}

function createRemainingCredit(stdClass $f): array
{
    return (new EnrollmentFundMovementRepository(new UuidGenerator()))->insertOrReuseCreditCreate($f->db, [
        'idempotency_key' => 'SYNTHETIC-OWNER-CREDIT-90', 'order' => 1, 'id_insc_origin' => 30,
        'uuid_credit' => RefundWorkflowPdo::CREDIT, 'uuid_factura' => $f->invoiceThree,
        'amount' => '90.00', 'correlation_id' => 'SYNTHETIC-OWNER-PROPOSAL']);
}

function alterLatestCase(stdClass $f, callable $alteration, bool $rehash = true): void
{
    $index = array_key_last($f->db->state['sif_audit']);
    $entry = json_decode($f->db->state['sif_audit'][$index]['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
    $alteration($entry['case']);
    if ($rehash) $entry['case_sha256'] = (new RefundRegistrationJournal())->hash($entry['case']);
    $f->db->state['sif_audit'][$index]['CHANGESET_JSON'] = json_encode($entry, JSON_THROW_ON_ERROR);
}

$passed = 0; $failed = 0; $result = [];
$run = static function (string $name, callable $test) use (&$passed, &$failed, &$result): void {
    try { $test(); ++$passed; $result[$name] = 'PASS'; echo "[PASS] {$name}\n"; }
    catch (Throwable $error) { ++$failed; $result[$name] = 'FAIL'; echo "[FAIL] {$name}: {$error->getMessage()}\n"; }
};

// Preserve all existing regressions whose expected result does not deliberately
// assert the unpatched shared-consumer blocker. Those expectations are
// replaced by the explicit positive/negative candidate tests below.
$replaced = ['testIndirectWorkflowRollsBackAtRealSharedCompatibilityGateWithoutCommittingJournal',
    'testAppliedCreditBridgeUsesCanonicalReceiptIdentityAndPreservesAncestorDebit',
    'testCanonicalCourseChangeUnscopedTransferHasVirtualScopeAndRealSharedRollback',
    'testCourseChangeAppliedCreditPreservesExplicitSignedBindingsAndStillRequiresSharedCompatibility',
    'testCanonicalCancellationTransferUsesUniqueTargetAndRealSharedRollback',
    'testCancellationAppliedCreditRequiresExplicitOwnershipAndRealSharedCompatibility'];
foreach ((new ReflectionClass($tests))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test') || in_array($method->getName(), $replaced, true)) continue;
    $run('existing:' . $method->getName(), static fn () => $method->invoke($tests));
}

$run('candidate:transfer100_refund10_completed_credit90', static function () use ($tests): void {
    $f = completedTransfer($tests);
    $beforeCommits = $f->db->transactionCalls['commit'];
    $f->db->beginTransaction();
    $credit = createRemainingCredit($f);
    Assert::same('90.00', $credit['amount']);
    Assert::same('0.00', (new EnrollmentFundMovementRepository(new UuidGenerator()))->availableAmountForInscription($f->db, 30));
    Assert::same(true, $f->db->commit());
    Assert::same($beforeCommits + 1, $f->db->transactionCalls['commit']);
    $f->db->beginTransaction();
    Assert::same(true, createRemainingCredit($f)['idempotency_reused']);
    $f->db->rollBack();
});

$run('candidate:applied_credit_completed_without_spending_ancestor_twice', static function () use ($tests): void {
    $f = fixtureMethod($tests, 'appliedCreditFixture');
    $before = $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'];
    $p = fixtureMethod($tests, 'preview', $f);
    $r = fixtureMethod($tests, 'confirm', $f, $p);
    Assert::same('COMPLETED', $r['state']);
    Assert::same($before, $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
    Assert::same($r['uuid_payment'], fixtureMethod($tests, 'confirm', $f, $p)['uuid_payment']);
});

function attestProducerFixture(stdClass $f, string $producer): void
{
    $source = 'Synthetic independent evidence for the canonical ' . $producer . ' owner-patch assessment';
    $pair = sodium_crypto_sign_keypair(); $secret = sodium_crypto_sign_secretkey($pair);
    $document = $f->evidence; unset($document['evidence_id']);
    $document['source_evidence_sha256'] = hash('sha256', $source);
    $f->config['refund_registration']['evidence_keys'] = ['SYNTHETIC' => [
        'public_key_hex' => bin2hex(sodium_crypto_sign_publickey($pair)), 'environment' => 'test',
        'methods' => ['TRANSFERENCIA'], 'providers' => ['SYNTHETIC-BANK']]];
    $document['signature'] = base64_encode(sodium_crypto_sign_detached(RefundRegistrationEvidenceVerifier::signingMessage($document), $secret));
    sodium_memzero($secret); sodium_memzero($pair);
    $f->evidence = (new RefundRegistrationEvidenceVerifier($f->config))->verify($document, $source);
}

foreach (['NONE', 'TRANSFER', 'APPLIED_CREDIT'] as $mode) {
    $run('candidate:canonical_uc071_' . strtolower($mode) . '_completed_replay_and_approved_helper', static function () use ($tests, $mode): void {
        $f = $mode === 'APPLIED_CREDIT' ? fixtureMethod($tests, 'courseChangeAppliedFixture') : fixtureMethod($tests, 'courseChangeFixture', $mode);
        attestProducerFixture($f, 'UC071');
        $creditsBefore = $f->db->state['credits'];
        $p = fixtureMethod($tests, 'preview', $f); $r = fixtureMethod($tests, 'confirm', $f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('10.00', $r['proposal']['amount']);
        Assert::same($creditsBefore, $f->db->state['credits']);
        $transfer = $f->db->state['funds'][$f->courseTransfer['uuid_movement']];
        Assert::same(null, $transfer['SOURCE_UUID_FACTURA']); Assert::same(null, $transfer['DESTINATION_UUID_FACTURA']);
        $money = fixtureMethod($tests, 'money', $f->db);
        Assert::same($r['uuid_payment'], fixtureMethod($tests, 'confirm', $f, $p)['uuid_payment']);
        Assert::same($money, fixtureMethod($tests, 'money', $f->db));
        Assert::same(1, $f->db->paymentInsertAttempts);
        $f->db->beginTransaction(); $approved = 0;
        foreach ($f->db->state['funds'] as $row) if ($row['MOVEMENT_TYPE'] === 'REFUND_EXIT' && $row['UUID_PAYMENT'] === $r['uuid_payment']) {
            Assert::same(true, RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $row['UUID_MOVEMENT'])); ++$approved;
        }
        Assert::same(1, $approved); $f->db->rollBack();
    });
}

foreach (['TRANSFER', 'APPLIED_CREDIT'] as $mode) {
    $run('candidate:canonical_cancellation_' . strtolower($mode) . '_completed_replay_and_approved_helper', static function () use ($tests, $mode): void {
        $f = $mode === 'APPLIED_CREDIT' ? fixtureMethod($tests, 'cancellationAppliedFixture') : fixtureMethod($tests, 'cancellationFixture', 'TRANSFER');
        attestProducerFixture($f, 'UC027');
        $creditsBefore = $f->db->state['credits'];
        $p = fixtureMethod($tests, 'preview', $f); $r = fixtureMethod($tests, 'confirm', $f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('10.00', $r['proposal']['amount']);
        Assert::same($creditsBefore, $f->db->state['credits']);
        if ($mode === 'TRANSFER') {
            $transfer = $f->db->state['funds'][$f->cancellationTransfer['uuid_movement']];
            Assert::same(null, $transfer['SOURCE_UUID_FACTURA']); Assert::same(null, $transfer['DESTINATION_UUID_FACTURA']);
        }
        $money = fixtureMethod($tests, 'money', $f->db);
        Assert::same($r['uuid_payment'], fixtureMethod($tests, 'confirm', $f, $p)['uuid_payment']);
        Assert::same($money, fixtureMethod($tests, 'money', $f->db)); Assert::same(1, $f->db->paymentInsertAttempts);
        $f->db->beginTransaction(); $approved = 0;
        foreach ($f->db->state['funds'] as $row) if ($row['MOVEMENT_TYPE'] === 'REFUND_EXIT' && $row['UUID_PAYMENT'] === $r['uuid_payment']) {
            Assert::same(true, RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $row['UUID_MOVEMENT'])); ++$approved;
        }
        Assert::same(1, $approved); $f->db->rollBack();
    });
}

foreach (['absent', 'previewed', 'case_hash', 'evidence_hash', 'plan', 'partial_provenance', 'actor', 'payment', 'receipt_claim_absent', 'receipt_claim_foreign'] as $defect) {
    $run('candidate:reject_' . $defect . '_without_new_commit', static function () use ($tests, $defect): void {
        $f = completedTransfer($tests);
        if ($defect === 'absent') $f->db->state['sif_audit'] = [];
        if ($defect === 'previewed') alterLatestCase($f, static function (&$case): void { $case['state'] = 'PREVIEWED'; });
        if ($defect === 'case_hash') alterLatestCase($f, static function (&$case): void { $case['reason'] = 'tampered'; }, false);
        if ($defect === 'evidence_hash') alterLatestCase($f, static function (&$case): void { $case['evidence_hash'] = str_repeat('0', 64); });
        if ($defect === 'plan') alterLatestCase($f, static function (&$case): void {
            $case['evidence']['allocations'][0]['amount'] = '9.00';
            $case['evidence_hash'] = (new RefundRegistrationJournal())->hash($case['evidence']);
        });
        if ($defect === 'partial_provenance') {
            foreach ($f->db->state['provenance'] as &$edge) {
                if ($f->db->state['funds'][$edge['UUID_MOVEMENT']]['MOVEMENT_TYPE'] === 'REFUND_EXIT') $edge['IMPORT'] = '9.00';
            }
            unset($edge);
        }
        if ($defect === 'actor') alterLatestCase($f, static function (&$case): void { $case['completed_by'] = 'unapproved-actor'; });
        if ($defect === 'payment') $f->db->state['payments'][$f->result['uuid_payment']]['IMPORT'] = '9.00';
        if ($defect === 'receipt_claim_absent') $f->db->state['claims'] = [];
        if ($defect === 'receipt_claim_foreign') foreach ($f->db->state['claims'] as &$claim) $claim['UUID_PAYMENT'] = RefundWorkflowPdo::CHARGE_TWO;
        unset($claim);
        $before = $f->db->state; $commits = $f->db->transactionCalls['commit'];
        $f->db->beginTransaction();
        Assert::throws(SifException::class, static fn () => createRemainingCredit($f), $defect === 'receipt_claim_absent' ? 503 : 409);
        $f->db->rollBack();
        Assert::same($commits, $f->db->transactionCalls['commit']);
        Assert::same($before, $f->db->state);
    });
}

echo json_encode(['owner_pr' => 903, 'owner_base_head' => '34b1f6907ce37698620e2a2b7a8b9590fe3537fe',
    'candidate' => $candidate, 'temporary_candidate_git_blob' => $blob, 'pass' => $passed, 'fail' => $failed,
    'scope' => 'Temporary owner candidate only; real workflow/gateway/journal/lineage and real signature verifier for transfer fixture; SQL-simulated PDO, synthetic notice, no DB/network or repository patch application',
    'separate_preexisting_limit' => 'The reviewed main ledger has a scopedCredit filter that rejects physically unscoped UC071 transfers before any refund; see reproduce-unscoped-course-credit-dependency.php. The older exact #903 candidate lacks that filter. This assay does not establish integration of newer main behavior into the owner branch.',
    'replaced_unpatched_expectations' => $replaced], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
