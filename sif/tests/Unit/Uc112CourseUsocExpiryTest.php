<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * UC-112: three CURS/USOC reuse gates share an exact UTC calendar check.
 * Reflection reaches the real service boundary without a database or bank.
 * The canonical PAY wrapper gate requires expiry; the historical internal
 * CURS/USOC specialised readers still allow an explicitly absent expiry.
 */
final class Uc112CourseUsocExpiryTest
{
    public function testPrePayRejectsImpossibleCalendarDate(): void
    {
        $this->rejectPrePay('2099-02-31 10:00:00');
    }

    public function testPrePayRejectsExpiredDeadline(): void
    {
        $this->rejectPrePay('2000-01-01 00:00:00');
    }

    public function testPrePayRejectsMissingDeadline(): void
    {
        $this->rejectPrePay(null);
    }

    public function testPrePayRejectsReviewState(): void
    {
        Assert::throws(SifException::class, fn () => $this->invokePrePay(
            $this->record('CURS', '2099-12-31 23:59:59', 'REVIEW')
        ), 409);
    }

    public function testPrePayRejectsBankIncompatibleOrder(): void
    {
        Assert::throws(SifException::class, fn () => $this->invokePrePay(
            $this->record('CURS', '2099-12-31 23:59:59', 'PENDING', 'BAD-ORDER')
        ), 409);
    }

    public function testPrePayPreservesValidUtcDeadlineWithNonUtcHost(): void
    {
        $this->withTimezone('Asia/Tokyo', function (): void {
            $valid = gmdate('Y-m-d H:i:s', time() + 3600);
            $this->invokePrePay($this->record('CURS', $valid));
        });
    }

    public function testPrePayRejectsUnnormalizedIsoTimestamp(): void
    {
        $this->rejectPrePay('2099-12-31T23:59:59Z');
    }

    public function testCourseReuseRejectsImpossibleCalendarDate(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseCourse('2099-02-31 10:00:00'), 409);
    }

    public function testCourseReuseRejectsExpiredDeadline(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseCourse('2000-01-01 00:00:00'), 409);
    }

    public function testCourseReusePreservesHistoricalNullDeadline(): void
    {
        Assert::same(true, $this->reuseCourse(null)['idempotency_reused']);
    }

    public function testCourseReuseReturnsFrozenOperationReferences(): void
    {
        $result = $this->reuseCourse('2099-12-31 23:59:59');
        Assert::same('2026UC112C1', $result['ds_order']);
        Assert::same('course-operation', $result['uuid_operation']);
        Assert::same('course-line', $result['uuid_operation_line']);
    }

    public function testCourseReuseRejectsNotifiedIntent(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseCourse(
            '2099-12-31 23:59:59', 'PENDING', true
        ), 409);
    }

    public function testUsocReuseRejectsImpossibleCalendarDate(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseUsoc('2099-02-31 10:00:00'), 409);
    }

    public function testUsocReuseRejectsExpiredDeadline(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseUsoc('2000-01-01 00:00:00'), 409);
    }

    public function testUsocReusePreservesHistoricalNullDeadline(): void
    {
        Assert::same(true, $this->reuseUsoc(null)['idempotency_reused']);
    }

    public function testUsocReuseReturnsFrozenOrder(): void
    {
        $result = $this->reuseUsoc('2099-12-31 23:59:59');
        Assert::same('2026UC112U1', $result['ds_order']);
        Assert::same(true, $result['idempotency_reused']);
    }

    public function testUsocReuseRejectsSnapshotTampering(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseUsoc(
            '2099-12-31 23:59:59', 'PENDING', false, ['reference' => 'altered']
        ), 409);
    }

    public function testUsocReuseRejectsReviewState(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseUsoc(
            '2099-12-31 23:59:59', 'REVIEW'
        ), 409);
    }

    public function testUsocReuseRejectsExistingNotification(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseUsoc(
            '2099-12-31 23:59:59', 'PENDING', true
        ), 409);
    }

    public function testPrePayRejectsWhitespaceInStoredBankOrder(): void
    {
        Assert::throws(SifException::class, fn () => $this->invokePrePay(
            $this->record('CURS', '2099-12-31 23:59:59', 'PENDING', ' 2026UC112C1')
        ), 409);
    }

    public function testCourseReuseRejectsMalformedStoredBankOrder(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseCourse(
            '2099-12-31 23:59:59', 'PENDING', false, '2026UC112C1 '
        ), 409);
    }

    public function testUsocReuseRejectsMalformedStoredBankOrder(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuseUsoc(
            '2099-12-31 23:59:59', 'PENDING', false, null, ' 2026UC112U1'
        ), 409);
    }

    public function testCourseProducerDoesNotTrimSuppliedBankOrder(): void
    {
        Assert::throws(SifException::class, fn () => $this->requestedOrder(
            ' 2026UC112C1'
        ), 422);
        Assert::throws(SifException::class, fn () => $this->requestedOrder(
            '2026UC112C1 '
        ), 422);
    }

    public function testCourseProducerPreservesValidCaseExactOrder(): void
    {
        Assert::same('2026AbCd1234', $this->requestedOrder('2026AbCd1234'));
    }

    private function requestedOrder(string $value): string
    {
        $service = $this->service();
        return (new \ReflectionMethod(RedsysCoursePaymentIntentService::class, 'dsOrder'))
            ->invoke($service, $value);
    }

    public function testSpecializedReuseStillRejectsEveryBankCustodySource(): void
    {
        foreach (['redsys_signed_callback_evidence','redsys_notifications','payment_transaction','payment_external_receipt_claim','redsys_callback_queue'] as $table) {
            Assert::throws(SifException::class,fn()=> $this->reuseCourse('2099-12-31 23:59:59',evidenceTable:$table),409);
            Assert::throws(SifException::class,fn()=> $this->reuseUsoc('2099-12-31 23:59:59',evidenceTable:$table),409);
        }
    }

    private function rejectPrePay(?string $expiresAt): void
    {
        Assert::throws(SifException::class, fn () => $this->invokePrePay(
            $this->record('CURS', $expiresAt)
        ), 409);
    }

    private function invokePrePay(array $intent): void
    {
        $service = $this->service();
        (new \ReflectionMethod(RedsysCoursePaymentIntentService::class, 'assertPrePayIntentReusable'))
            ->invoke($service, $intent, (string) $intent['DS_ORDER']);
    }

    private function reuseCourse(
        ?string $expiresAt,
        string $status = 'PENDING',
        bool $notified = false,
        ?string $storedOrder = null,
        ?string $evidenceTable = null
    ): array {
        $db = new Uc112CourseUsocFakePdo();
        $db->evidenceTable = $evidenceTable;
        $db->notification = $notified ? ['STATUS' => 'VALIDATED'] : null;
        $service = $this->service();
        $db->intent = $this->record('CURS', $expiresAt, $status, $storedOrder);
        return (new \ReflectionMethod(RedsysCoursePaymentIntentService::class, 'existingIntentResult'))
            ->invoke(
                $service,
                $db,
                $this->record('CURS', $expiresAt, $status, $storedOrder),
                '',
                42,
                101,
                '12.30',
                '1',
                ['uuid_operation' => 'course-operation', 'uuid_operation_line' => 'course-line']
            );
    }

    private function reuseUsoc(
        ?string $expiresAt,
        string $status = 'PENDING',
        bool $notified = false,
        ?array $snapshotOverride = null,
        ?string $storedOrder = null,
        ?string $evidenceTable = null
    ): array {
        $db = new Uc112CourseUsocFakePdo();
        $db->evidenceTable = $evidenceTable;
        $db->notification = $notified ? ['STATUS' => 'VALIDATED'] : null;
        $service = $this->service();
        $frozen = ['reference' => 'usoc', 'course' => ['id' => 101]];
        $record = $this->record('USOC_ALUMNE', $expiresAt, $status, $storedOrder);
        $record['SNAPSHOT_JSON'] = json_encode($frozen, JSON_THROW_ON_ERROR);
        $db->intent = $record;
        return (new \ReflectionMethod(RedsysCoursePaymentIntentService::class, 'reuseUsocIntent'))
            ->invoke(
                $service, $db, $record, 42, 101, '12.30', '1', $snapshotOverride ?? $frozen
            );
    }

    private function record(
        string $sourceType,
        ?string $expiresAt,
        string $status = 'PENDING',
        ?string $dsOrder = null
    ): array {
        return [
            'UUID_INTENT' => 'intent-course-usoc',
            'DS_ORDER' => $dsOrder ?? ($sourceType === 'USOC_ALUMNE' ? '2026UC112U1' : '2026UC112C1'),
            'STATUS' => $status,
            'IDPAG' => 42,
            'SOURCE_TYPE' => $sourceType,
            'SOURCE_ID' => '101',
            'EXPECTED_AMOUNT' => '12.30',
            'CURRENCY' => 'EUR',
            'TERMINAL' => '1',
            'EXPIRES_AT' => $expiresAt,
            'SNAPSHOT_JSON' => '{"reference":"course"}',
        ];
    }

    private function service(): RedsysCoursePaymentIntentService
    {
        $service = (new \ReflectionClass(RedsysCoursePaymentIntentService::class))
            ->newInstanceWithoutConstructor();
        (new \ReflectionProperty(RedsysCoursePaymentIntentService::class, 'notifications'))
            ->setValue($service, new RedsysNotificationRepository());
        (new \ReflectionProperty(RedsysCoursePaymentIntentService::class, 'intents'))->setValue($service,
            new \Prisma\Sif\Service\RedsysPaymentIntentService(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),new \Prisma\Sif\Domain\UuidGenerator()));
        return $service;
    }

    private function withTimezone(string $timezone, callable $test): void
    {
        $old = date_default_timezone_get();
        try {
            date_default_timezone_set($timezone);
            $test();
        } finally {
            date_default_timezone_set($old);
        }
    }
}

final class Uc112CourseUsocFakePdo extends \PDO
{
    public ?array $notification = null;
    public ?array $intent = null;
    public ?string $evidenceTable = null;
    public function inTransaction(): bool { return true; }

    public function __construct() {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (preg_match('/^SELECT (?:\*|1) FROM (redsys_notifications|redsys_payment_intent|redsys_signed_callback_evidence|payment_transaction|payment_external_receipt_claim|redsys_callback_queue)\b/', $query) !== 1) {
            throw new \LogicException('Unexpected query in UC-112 course/USOC offline PDO');
        }
        return new Uc112CourseUsocFakeStatement($this,$query);
    }
}

final class Uc112CourseUsocFakeStatement extends \PDOStatement
{
    public function __construct(private Uc112CourseUsocFakePdo $db,private string $sql) {}

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchColumn(int $column = 0): mixed {
        return $this->db->evidenceTable !== null && str_contains($this->sql,'FROM '.$this->db->evidenceTable.' ') ? 1 : false;
    }
    public function errorCode(): ?string { return '00000'; }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return str_contains($this->sql,'FROM redsys_payment_intent ') ? ($this->db->intent ?: false) : ($this->db->notification ?: false);
    }
}
