<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Read-only PDO fixture; does not simulate writes or claim MySQL validation.
 */
final class RedsysCancelledCourseStatusReadOnlyTest
{
    public function testCancelledWithoutCallbackIsNeverPending(): void
    {
        $value = $this->read('CANCELLED', null);
        Assert::same('CANCELLED', $value['status']);
        Assert::same(null, $value['uuid_payment']);
    }

    public function testLateAuthorizedCallbackOnCancelledIntentRequiresReview(): void
    {
        Assert::same('REVIEW', $this->read('CANCELLED', 'REVIEW')['status']);
    }

    public function testPreviouslyReviewedIntentIsNeverPending(): void
    {
        Assert::same('REVIEW', $this->read('REVIEW', null)['status']);
    }

    public function testPendingIntentWithoutCallbackRemainsPending(): void
    {
        Assert::same('PENDING', $this->read('PENDING', null)['status']);
    }

    public function testUnknownNonPendingIntentRequiresReview(): void
    {
        Assert::same('REVIEW', $this->read('FAILED', null)['status']);
    }

    private function read(string $status, ?string $notification): array
    {
        $service = new RedsysCoursePaymentStatusService(
            new RedsysPaymentIntentRepository(),
            new RedsysNotificationRepository(),
            new RedsysCallbackQueueRepository(new UuidGenerator())
        );
        return $service->status(
            new RevocationStatusFakePdo($status, $notification),
            '202610120001',
            950
        );
    }
}

final class RevocationStatusFakePdo extends PDO
{
    public function __construct(
        private string $status,
        private ?string $notification
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM redsys_payment_intent')) {
            return new RevocationStatusFakeStatement([
                'SOURCE_TYPE' => 'CURS',
                'DS_ORDER' => '202610120001', 'EXPIRES_AT' => null,
                'IDPAG' => 950,
                'STATUS' => $this->status,
            ]);
        }
        if (str_contains($query, 'FROM redsys_notifications')) {
            return new RevocationStatusFakeStatement(
                $this->notification === null ? null : [
                    'ID' => 1,
                    'DS_ORDER' => '202610120001', 'IDPAG' => 950, 'SIGNATURE_VALID' => 1,
                    'STATUS' => $this->notification,
                ]
            );
        }
        if (str_contains($query, 'FROM redsys_signed_callback_evidence')) {
            return new RevocationStatusFakeStatement(null);
        }
        throw new \RuntimeException('Unexpected SQL: status test would enter queue');
    }
}

final class RevocationStatusFakeStatement extends PDOStatement
{
    public function __construct(private ?array $row)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->row === null ? [] : [$this->row];
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->row ?? false;
    }
}
