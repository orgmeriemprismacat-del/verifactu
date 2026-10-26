<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;

/** Real status service/repositories, read-only PDO double; no MySQL or bank. */
final class Uc112CoursePaymentStatusExpiryTest
{
    public function testExpiredUnnotifiedIntentRequiresReview(): void
    {
        $this->assertResult($this->database('2000-01-01 00:00:00'), 'REVIEW');
    }

    public function testImpossibleCalendarDateRequiresReview(): void
    {
        $this->assertResult($this->database('2099-02-31 00:00:00'), 'REVIEW');
    }

    public function testMalformedExpiryRequiresReview(): void
    {
        $this->assertResult($this->database('2099-01-01T00:00:00Z'), 'REVIEW');
    }

    public function testFutureUnnotifiedIntentIsPending(): void
    {
        $this->assertResult($this->database('2099-01-01 00:00:00'), 'PENDING');
    }

    public function testHistoricalNullHasNoInventedExpiry(): void
    {
        $this->assertResult($this->database(null), 'PENDING');
    }

    public function testEmptyExplicitDeadlineRequiresReview(): void
    {
        $this->assertResult($this->database(''), 'REVIEW');
    }

    public function testUtcDoesNotFollowHostTimezone(): void
    {
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('Asia/Tokyo');
            $this->assertResult($this->database(gmdate('Y-m-d H:i:s', time() + 3600)), 'PENDING');
            $this->assertResult($this->database(gmdate('Y-m-d H:i:s', time() - 3600)), 'REVIEW');
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testCaseInsensitiveSqlMatchDoesNotDiscloseOtherOrder(): void
    {
        $db = $this->database(null);
        $db->intent['DS_ORDER'] = '1120StatusA';
        Assert::throws(SifException::class,
            fn () => $this->service()->status($db, '1120Statusa', 42), 404);
        Assert::same(1, count($db->queries));
    }

    public function testWhitespaceIsNotStrippedFromSignedOrder(): void
    {
        $db = $this->database(null);
        Assert::throws(SifException::class,
            fn () => $this->service()->status($db, ' 1120StatusA ', 42), 422);
        Assert::same([], $db->queries);
    }

    public function testMismatchedIdpagDoesNotDiscloseOrder(): void
    {
        $db = $this->database(null);
        Assert::throws(SifException::class,
            fn () => $this->service()->status($db, '1120StatusA', 99), 404);
    }

    public function testWrongSourceDoesNotDiscloseOrder(): void
    {
        $db = $this->database(null);
        $db->intent['SOURCE_TYPE'] = 'USOC_ENTITAT';
        Assert::throws(SifException::class,
            fn () => $this->service()->status($db, '1120StatusA', 42), 404);
    }

    public function testStudentUsocUsesTheSameStatusCapability(): void
    {
        $db = $this->database(null); $db->intent['SOURCE_TYPE'] = 'USOC_ALUMNE';
        $this->assertResult($db, 'PENDING');
    }

    public function testCancelledWithoutNotificationStaysCancelled(): void
    {
        $db = $this->database('2000-01-01 00:00:00');
        $db->intent['STATUS'] = 'CANCELLED';
        $this->assertResult($db, 'CANCELLED');
    }

    public function testReviewWithoutNotificationStaysReview(): void
    {
        $db = $this->database('2099-01-01 00:00:00');
        $db->intent['STATUS'] = 'REVIEW';
        $this->assertResult($db, 'REVIEW');
    }

    public function testAuthorizedBeforeExpiryStillConfirmsAfterExpiry(): void
    {
        $db = $this->notified('VALIDATED');
        $db->job = ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-1', 'UUID_PAYMENT' => 'payment-1',
            'RESULT_JSON' => '{"ok":true,"uuid_factura":"invoice-1","uuid_payment":"payment-1"}'];
        $result = $this->assertResult($db, 'CONFIRMED');
        Assert::same('invoice-1', $result['uuid_factura']);
        Assert::same('payment-1', $result['uuid_payment']);
    }

    public function testValidatedUnqueuedReceiptRemainsProcessing(): void
    {
        $this->assertResult($this->notified('VALIDATED'), 'PROCESSING');
    }

    public function testValidatedQueuedReceiptRemainsProcessing(): void
    {
        $db = $this->notified('VALIDATED');
        $db->job = ['STATUS' => 'QUEUED'];
        $this->assertResult($db, 'PROCESSING');
    }

    public function testLateAuthorizationReviewIsNotReopened(): void
    {
        $this->assertResult($this->notified('REVIEW'), 'REVIEW');
    }

    public function testBankRejectionRemainsAuthoritativeAfterExpiry(): void
    {
        $this->assertResult($this->notified('ERROR'), 'REJECTED');
    }

    public function testIncidentRemainsReview(): void
    {
        $db = $this->notified('VALIDATED');
        $db->job = ['STATUS' => 'INCIDENT'];
        $this->assertResult($db, 'REVIEW');
    }

    public function testIncompleteProcessedReceiptNeverConfirms(): void
    {
        $db = $this->notified('VALIDATED');
        $db->job = ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-1'];
        $this->assertResult($db, 'REVIEW');
    }

    public function testPublicCourseProducerRejectsWhitespaceBeforeReadingOrStaging(): void
    {
        $service = (new \ReflectionClass(RedsysCoursePaymentIntentService::class))->newInstanceWithoutConstructor();
        $db = $this->database(null);
        Assert::throws(SifException::class, fn () => $service->create($db, $db,
            ['idpag' => 42, 'terminal' => '1', 'ds_order' => ' 1120StatusA ']), 422);
        Assert::same([], $db->queries);
    }

    public function testBothProducersRejectMalformedOrdersBeforeOwnershipSql(): void
    {
        foreach (['create','createForPayCheckout'] as $entry) {
            foreach ([' 1120StatusA','1120StatusA ',12345678,false,'ABCD1234','1234-invalid','1234567890123'] as $order) {
                $service=(new \ReflectionClass(RedsysCoursePaymentIntentService::class))->newInstanceWithoutConstructor();
                $db=$this->database(null);
                Assert::throws(SifException::class,fn()=>$service->$entry($db,$db,
                    ['idpag'=>42,'terminal'=>'1','ds_order'=>$order]),422);
                Assert::same([],$db->queries);
            }
        }
    }

    private function service(): RedsysCoursePaymentStatusService
    {
        return new RedsysCoursePaymentStatusService(
            new RedsysPaymentIntentRepository(), new RedsysNotificationRepository(),
            new RedsysCallbackQueueRepository(new UuidGenerator())
        );
    }

    private function database(?string $expiry): Uc112StatusPdo
    {
        $db = new Uc112StatusPdo();
        $db->intent = ['DS_ORDER' => '1120StatusA', 'UUID_INTENT' => '11111111-1111-4111-8111-111111111111',
            'SOURCE_TYPE' => 'CURS', 'EXPECTED_AMOUNT' => '50.00',
            'CURRENCY' => 'EUR', 'TERMINAL' => '1',
            'IDPAG' => 42, 'STATUS' => 'PENDING', 'EXPIRES_AT' => $expiry];
        return $db;
    }

    private function notified(string $status): Uc112StatusPdo
    {
        $db = $this->database('2000-01-01 00:00:00');
        $db->notification = ['ID' => 7, 'STATUS' => $status, 'DS_ORDER' => '1120StatusA',
            'SIGNATURE_VALID' => 1, 'IMPORT' => '50.00', 'CURRENCY_CODE' => '978',
            'TERMINAL' => '1', 'RESPONSE_CODE' => $status === 'ERROR' ? '0190' : '0000'];
        return $db;
    }

    private function assertResult(Uc112StatusPdo $db, string $expected): array
    {
        $before = [$db->intent, $db->notification, $db->job];
        $result = $this->service()->status($db, '1120StatusA', 42);
        Assert::same($expected, $result['status']);
        Assert::same('1120StatusA', $result['ds_order']);
        Assert::same(42, $result['idpag']);
        Assert::same($before, [$db->intent, $db->notification, $db->job]);
        if ($expected !== 'CONFIRMED') {
            Assert::same(null, $result['uuid_factura']);
            Assert::same(null, $result['uuid_payment']);
        }
        return $result;
    }
}

final class Uc112StatusPdo extends \PDO
{
    public array $intent = [];
    public ?array $notification = null;
    public ?array $job = null;
    public array $queries = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (!preg_match('/^SELECT\b/', $query)) {
            throw new \LogicException('Status must not write or start recovery actions');
        }
        $this->queries[] = $query;
        return new Uc112StatusStatement($this, $query);
    }
}

final class Uc112StatusStatement extends \PDOStatement
{
    public function __construct(private Uc112StatusPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM redsys_signed_callback_evidence')) return [];
        throw new \LogicException('Unexpected status list query');
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'redsys_payment_intent')) return $this->db->intent ?: false;
        if (str_contains($this->sql, 'redsys_notifications')) return $this->db->notification ?? false;
        if (str_contains($this->sql, 'redsys_callback_queue')) return $this->db->job === null ? false
            : $this->db->job + ['UUID_INTENT' => $this->db->intent['UUID_INTENT'] ?? null,
                'NOTIFICATION_ID' => $this->db->notification['ID'] ?? null];
        throw new \LogicException('Unexpected status query');
    }
}
