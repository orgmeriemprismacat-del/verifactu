<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\VerifiedCourseIntentRetirementService;
use Prisma\Sif\Tests\Support\Assert;

/** Actual service, repository and lock code; transaction/rows simulated, no bank/MySQL. */
final class Uc112VerifiedCourseIntentRetirementTest
{
    public function testPreviewValidatesWithoutMutations(): void
    {
        $db = new Uc112RetirementPdo();
        $before = $db->state();
        $result = $this->service()->retire($db, $this->proof(), 'finance-test');
        Assert::same(['eligible' => true, 'retired' => false, 'dry_run' => true], $result);
        Assert::same($before, $db->state());
        Assert::same(0, $db->writes);
        Assert::same([], $db->locks);
    }

    public function testApplyPreservesSnapshotAndEnrollmentIdentity(): void
    {
        $db = new Uc112RetirementPdo();
        $snapshot = $db->intent['SNAPSHOT_JSON'];
        $this->apply($db);
        Assert::same('CANCELLED', $db->intent['STATUS']);
        Assert::same($snapshot, $db->intent['SNAPSHOT_JSON']);
        Assert::same(42, $db->intent['IDPAG']);
        Assert::same('123', $db->intent['SOURCE_ID']);
        Assert::same(null, $db->operation['UUID_INTENT']);
        Assert::same('READY_FOR_PAYMENT', $db->operation['STATUS']);
        Assert::same(hash('sha256', $snapshot), $db->retired['SNAPSHOT_SHA256']);
        Assert::same([], $db->locks);
        Assert::same(3, $db->writes);
    }

    public function testUsocStudentMayRetireWithoutChangingEntityShare(): void
    {
        $db = new Uc112RetirementPdo();
        $db->intent['SOURCE_TYPE'] = 'USOC_ALUMNE';
        $this->apply($db);
        Assert::same('USOC_ALUMNE', $db->retired['SOURCE_TYPE']);
        Assert::same('CANCELLED', $db->intent['STATUS']);
    }

    public function testSameEvidenceReplaysWithoutAdditionalWrites(): void
    {
        $db = new Uc112RetirementPdo();
        $this->apply($db);
        $before = $db->state();
        Assert::same(['retired' => true, 'idempotency_reused' => true], $this->apply($db));
        Assert::same(3, $db->writes);
        Assert::same($before, $db->state());
    }

    /** A matching proof must not silently hide a later callback or bank payment. */
    public function testLateBankOutcomeBlocksIdenticalRetirementReplay(): void
    {
        foreach ([
            'redsys_signed_callback_evidence',
            'redsys_notifications',
            'payment_transaction',
            'course_payment_fiscal_link',
            'payment_external_receipt_claim',
            'redsys_callback_queue',
        ] as $table) {
            $db = new Uc112RetirementPdo();
            $this->apply($db);
            $db->blocked = $table;
            $this->rejects($db);
            Assert::same(3, $db->writes);
            Assert::same('CANCELLED', $db->intent['STATUS']);
        }
    }

    /** An existing ledger row belongs to exactly one bank intent and operation. */
    public function testReplayCannotAcceptAlteredRetirementLedgerScope(): void
    {
        foreach ([
            'DS_ORDER' => '9999Wrong',
            'UUID_OPERATION' => '33333333-3333-4333-8333-333333333333',
            'IDPAG' => 99,
            'SOURCE_TYPE' => 'GRUP',
            'SOURCE_ID' => '999',
        ] as $column => $invalid) {
            $db = new Uc112RetirementPdo();
            $this->apply($db);
            $db->retired[$column] = $invalid;
            $this->rejects($db);
            Assert::same(3, $db->writes);
        }
    }

    public function testDivergentEvidenceReplayIsConflict(): void
    {
        $db = new Uc112RetirementPdo();
        $this->apply($db);
        $proof = $this->proof(); $proof['evidence_sha256'] = str_repeat('b', 64);
        $this->rejects($db, $proof);
    }

    public function testMissingFinalClosureNeverTouchesDatabase(): void
    {
        $db = new Uc112RetirementPdo(); $proof = $this->proof(); $proof['bank_final_closed'] = false;
        $this->rejects($db, $proof, 422);
        Assert::same([], $db->queries);
    }

    public function testMissingUnpaidVerificationIsRejected(): void
    {
        $proof = $this->proof(); $proof['bank_verified_unpaid'] = false;
        $this->rejects(new Uc112RetirementPdo(), $proof, 422);
    }

    public function testEvidenceDigestAndReferenceAreMandatory(): void
    {
        foreach (['evidence_sha256', 'bank_reference'] as $key) {
            $proof = $this->proof(); $proof[$key] = '';
            $this->rejects(new Uc112RetirementPdo(), $proof, 422);
        }
    }

    public function testFutureVerificationIsRejected(): void
    {
        $proof = $this->proof(); $proof['verified_at'] = '2099-01-01 00:00:00';
        $this->rejects(new Uc112RetirementPdo(), $proof, 422);
    }

    public function testVerificationBeforeExpiryCannotRetire(): void
    {
        $proof = $this->proof(); $proof['verified_at'] = '1999-01-01 00:00:00';
        $this->rejects(new Uc112RetirementPdo(), $proof);
    }

    public function testNullOrMalformedDeadlineRequiresReconciliation(): void
    {
        foreach ([null, '2099-02-31 00:00:00', 'bad'] as $expiry) {
            $db = new Uc112RetirementPdo(); $db->intent['EXPIRES_AT'] = $expiry;
            $this->rejects($db);
        }
    }

    public function testUnexpiredAttemptCannotRetire(): void
    {
        $db = new Uc112RetirementPdo(); $db->intent['EXPIRES_AT'] = '2099-01-01 00:00:00';
        $this->rejects($db);
    }

    public function testAnySignedEvidenceBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->blocked = 'redsys_signed_callback_evidence';
        $this->rejects($db);
    }

    public function testAnyCallbackBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->blocked = 'redsys_notifications';
        $this->rejects($db);
    }

    public function testRecordedPaymentBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->blocked = 'payment_transaction';
        $this->rejects($db);
    }

    public function testCourseFiscalLinkBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->blocked = 'course_payment_fiscal_link';
        $this->rejects($db);
    }

    public function testExternalReceiptClaimBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->blocked = 'payment_external_receipt_claim';
        $this->rejects($db);
    }

    public function testQueuedJobBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->blocked = 'redsys_callback_queue';
        $this->rejects($db);
    }

    public function testOtherUnresolvedAttemptBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->ambiguous = true;
        $this->rejects($db);
    }

    public function testMissingOrInvoicedOperationBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->operation['UUID_FACTURA'] = 'issued-invoice';
        $this->rejects($db);
        $db = new Uc112RetirementPdo(); $db->operation = [];
        $this->rejects($db);
    }

    public function testPaidButUninvoicedOperationCannotRetire(): void
    {
        foreach (['CURS', 'USOC_ALUMNE'] as $sourceType) {
            $db = new Uc112RetirementPdo();
            $db->intent['SOURCE_TYPE'] = $sourceType;
            $db->operation['UUID_PAYMENT'] = 'already-confirmed-payment';
            $this->rejects($db);
            Assert::same('already-confirmed-payment', $db->operation['UUID_PAYMENT']);
            Assert::same(null, $db->retired);
            Assert::same(0, $db->writes);
        }
    }

    public function testUnpaidRetirementReleaseRequiresPaymentCas(): void
    {
        $db = new Uc112RetirementPdo();
        $this->apply($db);
        Assert::same(true, (bool) array_filter($db->queries,
            static fn (string $query): bool =>
                str_starts_with($query, 'UPDATE commercial_operation')
                && str_contains($query, 'UUID_FACTURA IS NULL')
                && str_contains($query, 'UUID_PAYMENT IS NULL')
                && str_contains($query, "STATUS = 'INTENT_CREATED'")));
    }

    public function testChangedOperationLinkBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->operation['UUID_INTENT'] = 'different-intent';
        $this->rejects($db);
    }

    public function testReviewAndUnverifiedCancelledStayBlocked(): void
    {
        foreach (['REVIEW', 'CANCELLED', 'PAID'] as $status) {
            $db = new Uc112RetirementPdo(); $db->intent['STATUS'] = $status;
            $this->rejects($db);
        }
    }

    public function testCaseMismatchIsRejected(): void
    {
        $db = new Uc112RetirementPdo(); $db->intent['DS_ORDER'] = '1120RETIRED';
        $this->rejects($db);
    }

    public function testGroupAndPackNeedTheirOwnRecovery(): void
    {
        foreach (['GRUP', 'PACK', 'REGAL'] as $type) {
            $db = new Uc112RetirementPdo(); $db->intent['SOURCE_TYPE'] = $type;
            $this->rejects($db);
        }
    }

    public function testFailedOperationReleaseRollsBackAllThreeWrites(): void
    {
        $db = new Uc112RetirementPdo(); $db->failRelease = true;
        $this->rejects($db);
        Assert::same(null, $db->retired);
        Assert::same('PENDING', $db->intent['STATUS']);
    }

    public function testSourceLockFailureHasNoTransactionOrWrites(): void
    {
        $db = new Uc112RetirementPdo(); $db->failSourceLock = true;
        $this->rejects($db);
        Assert::same(0, $db->begins);
    }

    public function testOrderLockFailureReleasesSourceLock(): void
    {
        $db = new Uc112RetirementPdo(); $db->failOrderLock = true;
        Assert::throws(\RuntimeException::class, fn () => $this->apply($db));
        Assert::same([], $db->locks);
        Assert::same(0, $db->writes);
    }

    public function testOnlyVerifiedCancelledAttemptIsFilteredForNextCheckout(): void
    {
        $db = new Uc112RetirementPdo();
        $repo = new RedsysPaymentIntentRepository();
        Assert::same(1, count($repo->findUnnotifiedBySource($db, 'CURS', '123', true)));
        $this->apply($db);
        Assert::same([], $repo->findUnnotifiedBySource($db, 'CURS', '123', true));
        // Other callers preserve the historical conservative contract.
        Assert::same(1, count($repo->findUnnotifiedBySource($db, 'CURS', '123')));
        $db->intent['SNAPSHOT_JSON'] = '{}';
        Assert::same(1, count($repo->findUnnotifiedBySource($db, 'CURS', '123', true)));
    }

    public function testMissingMigrationPreservesBlockingRead(): void
    {
        $db = new Uc112RetirementPdo(); $db->missingTable = true;
        Assert::same(1, count((new RedsysPaymentIntentRepository())->findUnnotifiedBySource($db, 'CURS', '123', true)));
    }

    public function testNonTransactionalOrMissingWritableTableBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->engine = 'MyISAM';
        $this->rejects($db);
        Assert::same(0, $db->begins);
        Assert::same(0, $db->writes);
    }

    public function testMissingEnrollmentCoordinationRowBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->missingEnrollmentLock = true;
        $this->rejects($db);
    }

    public function testConcurrentPreissuedCoverageBlocksRetirement(): void
    {
        $db = new Uc112RetirementPdo(); $db->blocked = 'invoice_before_payment_coverage';
        $this->rejects($db);
    }

    /**
     * Source lock acquisition is deliberately the race seam in this PDO double.
     * A legacy/foreign writer may alter the intent after its first read.
     * Bank-verified retirement must not release commercial state if frozen
     * terms differ on the authoritative locked reread.
     */
    public function testFrozenCourseTermsDriftingBeforeLockedReadFailClosed(): void
    {
        $snapshot = json_encode(['operation' => ['uuid' => '22222222-2222-4222-8222-222222222222'],
            'price_snapshot' => ['net' => '180.00']], JSON_THROW_ON_ERROR);
        foreach ([
            ['SNAPSHOT_JSON' => $snapshot],
            ['EXPIRES_AT' => '2000-01-02 00:00:00'],
            ['EXPECTED_AMOUNT' => '180.00'],
            ['CURRENCY' => 'USD'],
            ['TERMINAL' => '2'],
        ] as $change) {
            $db = new Uc112RetirementPdo();
            $db->intent['EXPECTED_AMOUNT'] = '150.00';
            $db->intent['CURRENCY'] = 'EUR';
            $db->intent['TERMINAL'] = '1';
            $db->concurrentIntentChangeOnSourceLock = $change;
            Assert::throws(SifException::class, fn () => $this->apply($db), 409);
            Assert::same(0, $db->writes);
            Assert::same(null, $db->retired);
            Assert::same([], $db->locks);
            Assert::same(false, $db->inTransaction());
        }
    }

    private function service(): VerifiedCourseIntentRetirementService { return new VerifiedCourseIntentRetirementService(); }
    private function proof(): array
    {
        return ['ds_order' => '1120Retired', 'bank_verified_unpaid' => true, 'bank_final_closed' => true,
            'evidence_sha256' => str_repeat('a', 64), 'bank_reference' => 'SYNTHETIC-FINAL-UNPAID',
            'verified_at' => '2001-01-01 00:00:00'];
    }
    private function apply(Uc112RetirementPdo $db): array { return $this->service()->retire($db, $this->proof(), 'finance-test', true); }
    private function rejects(Uc112RetirementPdo $db, ?array $proof = null, int $code = 409): void
    {
        $before = $db->state();
        Assert::throws(SifException::class,
            fn () => $this->service()->retire($db, $proof ?? $this->proof(), 'finance-test', true), $code);
        Assert::same($before, $db->state());
        Assert::same([], $db->locks);
        Assert::same(false, $db->inTransaction());
    }
}

class Uc112RetirementPdo extends \PDO
{
    public array $intent;
    public array $operation;
    public ?array $retired = null;
    public array $queries = [];
    public array $locks = [];
    public string $blocked = '';
    public string $engine = 'InnoDB';
    public bool $missingEnrollmentLock = false;
    public string $missingEngineTable = '';
    public bool $ambiguous = false, $failRelease = false, $failSourceLock = false, $failOrderLock = false, $missingTable = false;
    public array $concurrentIntentChangeOnSourceLock = [];
    public int $writes = 0, $begins = 0;
    private bool $transaction = false;
    private array $saved = [];
    public function __construct()
    {
        $uuid = '11111111-1111-4111-8111-111111111111';
        $op = '22222222-2222-4222-8222-222222222222';
        $this->intent = ['UUID_INTENT' => $uuid, 'DS_ORDER' => '1120Retired', 'IDPAG' => 42,
            'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '123', 'STATUS' => 'PENDING',
            'EXPIRES_AT' => '2000-01-01 00:00:00', 'SNAPSHOT_JSON' => json_encode(['operation' => ['uuid' => $op]])];
        $this->operation = ['UUID_OPERATION' => $op, 'UUID_INTENT' => $uuid, 'UUID_FACTURA' => null, 'STATUS' => 'INTENT_CREATED'];
    }
    public function state(): array { return [$this->intent, $this->operation, $this->retired]; }
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool { ++$this->begins; $this->transaction = true; $this->saved = $this->state(); return true; }
    public function commit(): bool { $this->transaction = false; return true; }
    public function rollBack(): bool { [$this->intent, $this->operation, $this->retired] = $this->saved; $this->transaction = false; return true; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query;
        return new Uc112RetirementStatement($this, $query);
    }
}

final class Uc112RetirementStatement extends \PDOStatement
{
    private array $params = [];
    private int $affected = 0;
    public function __construct(private Uc112RetirementPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if ($this->db->missingTable && str_contains($this->sql, 'redsys_verified_intent_retirement')) {
            $error = new \PDOException('Synthetic missing table'); $error->errorInfo = ['42S02', 1146, 'missing table']; throw $error;
        }
        if (str_contains($this->sql, 'GET_LOCK')) {
            $fail = str_contains($this->params[0], 'sif:uc014:') ? $this->db->failSourceLock : $this->db->failOrderLock;
            if (!$fail) {
                $this->db->locks[$this->params[0]] = true;
                if ((str_starts_with((string) $this->params[0], 'sif:uc014:course:')
                    || str_starts_with((string) $this->params[0], 'sif:uc112:shared:'))
                    && $this->db->concurrentIntentChangeOnSourceLock !== []) {
                    $this->db->intent = array_replace($this->db->intent, $this->db->concurrentIntentChangeOnSourceLock);
                    $this->db->concurrentIntentChangeOnSourceLock = [];
                }
            }
        } elseif (str_contains($this->sql, 'RELEASE_LOCK')) {
            unset($this->db->locks[$this->params[0]]);
        } elseif (str_starts_with($this->sql, 'INSERT INTO redsys_verified_intent_retirement')) {
            $columns = ['UUID_INTENT','DS_ORDER','UUID_OPERATION','IDPAG','SOURCE_TYPE','SOURCE_ID','SNAPSHOT_SHA256','BANK_REFERENCE','BANK_EVIDENCE_SHA256','BANK_VERIFIED_AT','VERIFIED_BY'];
            $this->db->retired = array_combine($columns, $this->params); ++$this->db->writes;
        } elseif (str_starts_with($this->sql, 'UPDATE redsys_payment_intent')) {
            $this->db->intent['STATUS'] = 'CANCELLED'; ++$this->db->writes; $this->affected = 1;
        } elseif (str_starts_with($this->sql, 'UPDATE commercial_operation')) {
            ++$this->db->writes;
            if (!$this->db->failRelease) {
                $this->db->operation['UUID_INTENT'] = null; $this->db->operation['STATUS'] = 'READY_FOR_PAYMENT'; $this->affected = 1;
            }
        } elseif (!str_starts_with($this->sql, 'SELECT')) {
            throw new \LogicException('Unexpected fiscal/enrollment write in retirement test');
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->sql, 'GET_LOCK')) return isset($this->db->locks[$this->params[0]]) ? 1 : 0;
        if (str_contains($this->sql, 'RELEASE_LOCK')) return 1;
        if (str_contains($this->sql, 'FROM enrollment_payment_flow_lock')) return $this->db->missingEnrollmentLock ? false : 123;
        return $this->db->blocked !== ''
            && preg_match('/FROM\s+' . preg_quote($this->db->blocked, '/') . '\s/', $this->sql) === 1 ? 1 : false;
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM redsys_verified_intent_retirement')) return $this->db->retired ?? false;
        if (str_contains($this->sql, 'FROM redsys_payment_intent')) return $this->db->intent;
        if (str_contains($this->sql, 'FROM commercial_operation')) return $this->db->operation ?: false;
        throw new \LogicException('Unexpected retirement row read');
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'information_schema.TABLES')) {
            preg_match_all("/'([a-z_]+)'/", $this->sql, $names);
            return array_map(fn ($name) => ['TABLE_NAME' => $name, 'ENGINE' => $this->db->engine],
                array_values(array_filter($names[1], fn ($name) => $name !== $this->db->missingEngineTable)));
        }
        if (!str_contains($this->sql, 'FROM redsys_payment_intent')) throw new \LogicException('Unexpected retirement list');
        $i = $this->db->intent;
        if ($i['SOURCE_TYPE'] !== $this->params[0] || $i['SOURCE_ID'] !== $this->params[1]) return [];
        $r = $this->db->retired;
        if (str_contains($this->sql, 'NOT EXISTS') && $i['STATUS'] === 'CANCELLED' && $r
            && $r['SNAPSHOT_SHA256'] === hash('sha256', $i['SNAPSHOT_JSON'])) return [];
        return $this->db->ambiguous ? [$i, array_replace($i, ['UUID_INTENT' => 'different-intent'])] : [$i];
    }
    public function rowCount(): int { return $this->affected; }
}
