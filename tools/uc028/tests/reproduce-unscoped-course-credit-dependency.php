<?php

declare(strict_types=1);
/** Separate preexisting main #739/#927 consumer limitation; no refund is created. */
if (PHP_SAPI !== 'cli') { http_response_code(404); return; }
$ledger = $argv[1] ?? '';
if (count($argv) !== 2 || !is_file($ledger)) { fwrite(STDERR, "Usage: php reproduce-unscoped-course-credit-dependency.php /reviewed/main-ledger.php\n"); exit(2); }
$bytes = file_get_contents($ledger); $blob = sha1('blob ' . strlen($bytes) . "\0" . $bytes);
if ($blob !== '2f11eb5ad5c4a9cbc4e9aa67749afb0614e7a3d5') { fwrite(STDERR, "Requires the exact reviewed main ledger; owner #903 has a different baseline.\n"); exit(2); }
require_once $ledger;
require_once dirname(__DIR__, 3) . '/sif/tests/bootstrap.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RefundWorkflowPdo;
use Prisma\Sif\Tests\Unit\RefundRegistrationWorkflowTest;
set_error_handler(static function(int $severity,string $message,string $file,int $line):bool { if (!(error_reporting() & $severity)) return false; throw new ErrorException($message,0,$severity,$file,$line); });
$tests = new RefundRegistrationWorkflowTest();
function fixtureMethod(RefundRegistrationWorkflowTest $tests,string $name,mixed ...$args):mixed { return (new ReflectionMethod($tests,$name))->invoke($tests,...$args); }
$passed=0; $failed=0;
$run=static function(string $name,callable $test) use (&$passed,&$failed):void {
    try { $test(); ++$passed; echo "[PASS] {$name}: expected409, no refund, 100.00 before, no new commit, rollback unchanged\n"; }
    catch(Throwable $e) { ++$failed; echo "[FAIL] {$name}: ", $e->getMessage(), "\n"; }
};
$run('baseline:unscoped_uc071_scoped_credit_is_rejected_even_without_any_refund', static function () use ($tests): void {
    $f = fixtureMethod($tests, 'courseChangeFixture', 'NONE');
    Assert::same(0, count(array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] === 'REFUND_EXIT')));
    Assert::same(0, count(array_filter($f->db->state['payments'], static fn ($r) => $r['TIPUS_MOVIMENT'] === 'REFUND')));
    $repo = new EnrollmentFundMovementRepository(new UuidGenerator());
    Assert::same('100.00', $repo->availableAmountForInscription($f->db, 29));
    $f->db->state['credits'][RefundWorkflowPdo::CREDIT] = ['UUID_CREDIT' => RefundWorkflowPdo::CREDIT,
        'HOLDER_TYPE' => 'PERSON', 'HOLDER_ID' => 'PERSON-PRIVATE-28', 'HOLDER_NIF_CIF' => null,
        'HOLDER_NOM_RAO' => 'Synthetic Beneficiary', 'UUID_FACTURA_ORIGEN' => RefundWorkflowPdo::INVOICE,
        'IMPORT_ORIGINAL' => '90.00', 'IMPORT_DISPONIBLE' => '90.00', 'ESTAT' => 'ACTIVE', 'SOURCE_TYPE' => 'RECTIFICATION'];
    $before = $f->db->state; $commits = $f->db->transactionCalls['commit'];
    $f->db->beginTransaction();
    Assert::throws(SifException::class, static fn () => $repo->insertOrReuseCreditCreate($f->db, [
        'idempotency_key' => 'SYNTHETIC-UC071-SCOPED-CREDIT-CONTROL', 'order' => 1, 'id_insc_origin' => 29,
        'uuid_credit' => RefundWorkflowPdo::CREDIT, 'uuid_factura' => RefundWorkflowPdo::INVOICE,
        'amount' => '90.00', 'correlation_id' => 'SYNTHETIC-UC071-SCOPED-CONTROL']), 409);
    $f->db->rollBack(); Assert::same($commits, $f->db->transactionCalls['commit']); Assert::same($before, $f->db->state);
});

echo json_encode(['main_ledger_git_blob'=>$blob,'pass'=>$passed,'fail'=>$failed,
    'scope'=>'Real canonical CourseChangeEconomicExecutionService::executeTransfer and real EnrollmentFundMovementRepository, SQL-simulated PDO. No REFUND, database, network or owner patch application.',
    'classification'=>'Expected main scopedCredit rejection is a preexisting #739/#927 consumer contract, not caused by UC028; do not infer older #903 contains this newer main filter.'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
exit($failed===0 && $passed===1 ? 0 : 1);
