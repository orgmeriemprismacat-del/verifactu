<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * UC-112 specialised PACK reuse: exact UTC deadline, frozen terms and
 * notification/idempotency guards. This is an offline regression expected
 * GREEN after the selective owner-derived UTC integration.
 * No real MySQL, Redsys or fiscal checkout is exercised.
 */
final class Uc112PackIntentReuseExpiryTest
{
    public function testInvalidCalendarDateIsRejected(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuse('2099-02-31 10:00:00'), 409);
    }

    public function testUtcDeadlineIsIndependentOfHostTimezone(): void
    {
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('Asia/Tokyo');
            $result = $this->reuse(gmdate('Y-m-d H:i:s', time() + 3600));
            Assert::same(true, $result['idempotency_reused']);
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testFutureDeadlineReusesFrozenTerms(): void
    {
        $result = $this->reuse('2099-12-31 23:59:59');
        Assert::same('pack-existing', $result['uuid_intent']);
        Assert::same('2026UC112P1', $result['ds_order']);
        Assert::same(true, $result['idempotency_reused']);
        Assert::same(42, $result['idpag']);
        Assert::same('PACK', $result['source_type']);
        Assert::same('13', $result['source_id']);
        Assert::same('12.30', $result['expected_amount']);
        Assert::same('EUR', $result['currency']);
        Assert::same('1', $result['terminal']);
    }

    public function testPastDeadlineIsRejected(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuse('2000-01-01 00:00:00'), 409);
    }

    public function testHistoricalNullDeadlineRemainsCompatible(): void
    {
        Assert::same(true, $this->reuse(null)['idempotency_reused']);
    }

    public function testExplicitBlankOrWhitespaceExpiryNeverMeansLegacyNull(): void
    {
        foreach (['', ' ', '2099-12-31 23:59:59 ', ' 2099-12-31 23:59:59', '2099-12-31T23:59:59Z'] as $expiry) {
            Assert::throws(SifException::class, fn () => $this->reuse($expiry), 409);
        }
    }

    public function testMissingExpiryColumnCannotMasqueradeAsHistoricalNull(): void
    {
        Assert::throws(SifException::class,
            fn () => $this->reuse(null, 'PENDING', null, false, true),
            409
        );
    }

    public function testMalformedFrozenBankOrderNeverReopensPack(): void
    {
        foreach (['', ' ', ' 2026UC112P1', '2026UC112P1 ', 'ABCD5678', '2026-112P1', '2026UC112P12345'] as $order) {
            Assert::throws(SifException::class,
                fn () => $this->reuse(null, 'PENDING', null, false, false, $order), 409);
        }
    }

    public function testReviewIntentCannotBeReused(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuse('2099-12-31 23:59:59', 'REVIEW'), 409);
    }

    public function testDivergentSnapshotCannotBeReused(): void
    {
        Assert::throws(
            SifException::class,
            fn () => $this->reuse('2099-12-31 23:59:59', 'PENDING', ['reference' => 'changed']),
            409
        );
    }

    public function testNotifiedIntentRequiresReconciliation(): void
    {
        Assert::throws(
            SifException::class,
            fn () => $this->reuse('2099-12-31 23:59:59', 'PENDING', null, true),
            409
        );
    }

    public function testSignedJournalWithoutNotificationNeverReusesPack(): void
    {
        Assert::throws(
            SifException::class,
            fn () => $this->reuse('2099-12-31 23:59:59', 'PENDING', null, false, false,
                null, 'redsys_signed_callback_evidence'),
            409
        );
    }

    public function testOtherDurableBankEvidenceRejectsPackReuse(): void
    {
        foreach ([
            'payment_transaction',
            'payment_external_receipt_claim',
            'redsys_callback_queue',
        ] as $table) {
            Assert::throws(
                SifException::class,
                fn () => $this->reuse('2099-12-31 23:59:59', 'PENDING', null,
                    false, false, null, $table),
                409
            );
        }
    }

    public function testMissingCustodyTableFailsClosed(): void
    {
        Assert::throws(
            \PDOException::class,
            fn () => $this->reuse('2099-12-31 23:59:59', 'PENDING', null,
                false, false, null, null, true)
        );
    }

    public function testReuseNeedsExistingTransaction(): void
    {
        Assert::throws(
            SifException::class,
            fn () => $this->reuse('2099-12-31 23:59:59', 'PENDING', null,
                false, false, null, null, false, false),
            409
        );
    }

    private function reuse(
        ?string $expiry,
        string $status = 'PENDING',
        ?array $snapshotOverride = null,
        bool $hasNotification = false,
        bool $omitExpiry = false,
        ?string $overrideOrder = null,
        ?string $bankEvidence = null,
        bool $missingTable = false,
        bool $transactionOpen = true
    ): array {
        $notificationRepository = new RedsysNotificationRepository();
        $service = (new \ReflectionClass(RedsysPackPaymentIntentService::class))
            ->newInstanceWithoutConstructor();
        (new \ReflectionProperty(RedsysPackPaymentIntentService::class, 'notifications'))
            ->setValue($service, $notificationRepository);

        $originalSnapshot = ['reference' => 'uc112-pack'];
        $intent = [
            'UUID_INTENT' => 'pack-existing',
            'DS_ORDER' => $overrideOrder ?? '2026UC112P1',
            'STATUS' => $status,
            'IDPAG' => 42,
            'SOURCE_TYPE' => 'PACK',
            'SOURCE_ID' => '13',
            'EXPECTED_AMOUNT' => '12.30',
            'CURRENCY' => 'EUR',
            'TERMINAL' => '1',
            'SNAPSHOT_JSON' => json_encode($originalSnapshot, JSON_THROW_ON_ERROR),
            'EXPIRES_AT' => $expiry,
        ];
        if ($omitExpiry) unset($intent['EXPIRES_AT']);
        $db = new Uc112PackReusePDO();
        $db->bankEvidence = $bankEvidence;
        $db->missingTable = $missingTable;
        $db->transactionOpen = $transactionOpen;
        if ($hasNotification) {
            $db->notification = ['STATUS' => 'VALIDATED'];
        }

        return (new \ReflectionMethod(RedsysPackPaymentIntentService::class, 'existingIntentResult'))
            ->invoke(
                $service,
                $db,
                $intent,
                [],
                42,
                13,
                '12.30',
                '1',
                $snapshotOverride ?? $originalSnapshot,
                ['uuid_operation' => 'operation-pack', 'line_uuids_by_ordinal' => [1 => 'line-pack']]
            );
    }
}

final class Uc112PackReusePDO extends \PDO
{
    public ?array $notification = null;
    public ?string $bankEvidence = null;
    public bool $missingTable = false;
    public bool $transactionOpen = true;
    public array $queries = [];

    public function __construct() {}

    public function inTransaction(): bool
    {
        return $this->transactionOpen;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc112PackReuseStatement($this, $query);
    }
}

final class Uc112PackReuseStatement extends \PDOStatement
{
    public function __construct(private Uc112PackReusePDO $db, private string $query) {}

    public function execute(?array $params = null): bool
    {
        $this->db->queries[] = ['sql' => $this->query, 'params' => $params ?? []];
        if (str_starts_with($this->query, 'SELECT * FROM redsys_notifications WHERE DS_ORDER = ?')) {
            if (!str_ends_with(trim($this->query), 'FOR UPDATE')) {
                throw new \LogicException('PACK notification reread must be locking');
            }
            return true;
        }
        foreach ([
            'redsys_signed_callback_evidence',
            'payment_transaction',
            'payment_external_receipt_claim',
            'redsys_callback_queue',
        ] as $table) {
            if (str_contains($this->query, 'FROM ' . $table)
                && str_ends_with(trim($this->query), 'FOR UPDATE')) {
                if ($this->db->missingTable) {
                    $e = new \PDOException('synthetic missing custody table');
                    $e->errorInfo = ['42S02', 1146, 'table unavailable'];
                    throw $e;
                }
                return true;
            }
        }
        throw new \LogicException('Unexpected SQL in UC-112 PACK fake PDO');
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->db->bankEvidence !== null
            && str_contains($this->query, 'FROM ' . $this->db->bankEvidence)
            ? 1 : false;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->db->notification ?: false;
    }
}
