<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\CoursePaymentNotificationService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Pure fail-closed notification contract; a PDO sentinel forbids all SQL.
 * Run only in a test executor when the deferred UC-014 tests are authorised.
 */
final class CoursePaymentNotificationContractTest
{
    public function testNonCanonicalPaymentAndEnrollmentIdsFailBeforeOutbox(): void
    {
        foreach (['12.9', 12.9, '1.2e1', '012', true, [], '999999999999999999999999'] as $invalid) {
            foreach (['payment', 'enrollment', 'snapshot_payment', 'snapshot_enrollment'] as $field) {
                [$snapshot, $invoice, $legacy] = $this->fixture();
                if ($field === 'payment') $legacy['idpag'] = $invalid;
                if ($field === 'enrollment') $legacy['id_insc'] = $invalid;
                if ($field === 'snapshot_payment') $snapshot['payment']['idpag'] = $invalid;
                if ($field === 'snapshot_enrollment') $snapshot['inscription']['ID'] = $invalid;
                $this->assertFailsBeforeSql('1234Course01', $snapshot, $invoice, $legacy);
            }
        }
    }

    public function testNonCanonicalAmountsFailBeforeOutbox(): void
    {
        foreach ([10.25, true, [], '10.001', '-10.00', '1e1'] as $invalid) {
            foreach (['payment', 'contract', 'projected', 'confirmed'] as $field) {
                [$snapshot, $invoice, $legacy] = $this->fixture();
                if ($field === 'payment') $snapshot['payment']['amount'] = $invalid;
                if ($field === 'contract') $snapshot['inscription']['A_PAGAR'] = $invalid;
                if ($field === 'projected') $legacy['projected_payment'] = $invalid;
                if ($field === 'confirmed') $legacy['confirmed_amount'] = $invalid;
                $this->assertFailsBeforeSql('1234Course01', $snapshot, $invoice, $legacy);
            }
        }
    }

    public function testInvalidOrdersFailBeforeOutbox(): void
    {
        foreach (['', 'ORDER01234', '123', '1234___', '1234Course0001', '1234 course'] as $order) {
            [$snapshot, $invoice, $legacy] = $this->fixture();
            $this->assertFailsBeforeSql($order, $snapshot, $invoice, $legacy);
        }
    }

    public function testMissingOrMalformedFiscalIdentifiersFailBeforeOutbox(): void
    {
        foreach (['', 'garbage', '11111111-1111-1111-1111', [], 123, null] as $bad) {
            foreach (['uuid_factura', 'uuid_payment'] as $key) {
                [$snapshot, $invoice, $legacy] = $this->fixture();
                $invoice[$key] = $bad;
                $this->assertFailsBeforeSql('1234Course01', $snapshot, $invoice, $legacy);
            }
        }
    }

    public function testCanonicalInternalContractProceedsToExistingRepository(): void
    {
        [$snapshot, $invoice, $legacy] = $this->fixture();
        $snapshot['payment']['idpag'] = '12';
        $snapshot['inscription']['ID'] = '34';
        $snapshot['inscription']['A_PAGAR'] = '100.00';
        $snapshot['payment']['amount'] = '10,00'; // Existing input normalisation.
        $db = new CourseNotificationNoSqlPdo();
        try {
            $this->service()->enqueue($db, '1234Course01', $snapshot, $invoice, $legacy);
            throw new \LogicException('Expected PDO sentinel did not run');
        } catch (\LogicException $error) {
            Assert::same('UNIT_DB_SENTINEL', $error->getMessage());
        }
        Assert::same(1, $db->queries);
    }

    public function testReplayedReceiptKeepsOriginalCumulativeSnapshotAfterLaterInstallment(): void
    {
        [$snapshot, $invoice, $legacy] = $this->fixture();
        $db = new CourseNotificationExistingRowPdo($this->persistedReceipt());
        // The second installment was later confirmed: a replay of the
        // original DS_ORDER must keep its first immutable notification.
        $legacy['confirmed_amount'] = '100.00';
        $legacy['projected_payment'] = '100.00';
        $legacy['status'] = 'PAID';
        $result = $this->service()->enqueue($db, '1234Course01', $snapshot, $invoice, $legacy);
        Assert::same(true, $result['idempotency_reused']);
        Assert::same('SENT', $result['status']);
        Assert::same('33333333-3333-4333-8333-333333333333', $result['uuid_notification']);
        Assert::same(2, $db->queries); // Existing lookup + strict outbox identity verification.
    }

    public function testReplayStillRejectsChangedImmutableReceiptIdentity(): void
    {
        foreach (['uuid_payment', 'payment_amount', 'recipient', 'course_title'] as $change) {
            [$snapshot, $invoice, $legacy] = $this->fixture();
            $legacy['confirmed_amount'] = '100.00';
            $legacy['projected_payment'] = '100.00';
            $legacy['status'] = 'PAID';
            if ($change === 'uuid_payment') {
                $invoice['uuid_payment'] = '44444444-4444-4444-8444-444444444444';
            } elseif ($change === 'payment_amount') {
                $snapshot['payment']['amount'] = '20.00';
            } elseif ($change === 'recipient') {
                $snapshot['confirmed_billing']['email'] = 'another-billing@example.test';
            } else {
                $snapshot['course']['NOM_CURS'] = 'Un altre curs';
            }
            $db = new CourseNotificationExistingRowPdo($this->persistedReceipt());
            Assert::throws(SifException::class, function () use ($db, $snapshot, $invoice, $legacy): void {
                $this->service()->enqueue($db, '1234Course01', $snapshot, $invoice, $legacy);
            });
            Assert::same(2, $db->queries);
        }
    }

    public function testAcademicEmailIsNotPaymentNotificationRecipient(): void
    {
        [$snapshot, $invoice, $legacy] = $this->fixture();
        unset($snapshot['inscription']['CORREU']);
        $db = new CourseNotificationExistingRowPdo($this->persistedReceipt());
        $result = $this->service()->enqueue(
            $db, '1234Course01', $snapshot, $invoice, $legacy
        );
        Assert::same('SENT', $result['status']);
        Assert::same(true, $result['idempotency_reused']);
        Assert::same(2, $db->queries);
    }

    public function testMissingOrInvalidFrozenBillingEmailFailsBeforeSql(): void
    {
        foreach ([null, '', 'not-an-email', [], "\nunsafe@example.test", "unsafe@example.test\r", "unsafe@example.test\r\n"] as $bad) {
            [$snapshot, $invoice, $legacy] = $this->fixture();
            if ($bad === null) {
                unset($snapshot['confirmed_billing']['email']);
            } else {
                $snapshot['confirmed_billing']['email'] = $bad;
            }
            $this->assertFailsBeforeSql('1234Course01', $snapshot, $invoice, $legacy);
        }
        [$snapshot, $invoice, $legacy] = $this->fixture();
        unset($snapshot['confirmed_billing']);
        $this->assertFailsBeforeSql('1234Course01', $snapshot, $invoice, $legacy);
    }

    public function testCorruptedHistoricalProjectionCannotBeReplayed(): void
    {
        [$snapshot, $invoice, $legacy] = $this->fixture();
        $row = $this->persistedReceipt();
        $payload = json_decode((string) $row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        unset($payload['remaining_after']);
        $row['PAYLOAD_JSON'] = json_encode($payload, JSON_THROW_ON_ERROR);
        $db = new CourseNotificationExistingRowPdo($row);
        Assert::throws(SifException::class, function () use ($db, $snapshot, $invoice, $legacy): void {
            $this->service()->enqueue($db, '1234Course01', $snapshot, $invoice, $legacy);
        });
        Assert::same(1, $db->queries);
    }

    private function persistedReceipt(): array
    {
        return [
            'UUID_NOTIFICATION' => '33333333-3333-4333-8333-333333333333',
            'IDEMPOTENCY_KEY' => 'NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:1234Course01',
            'TEMPLATE_CODE' => 'COURSE_PAYMENT_CONFIRMED',
            'TEMPLATE_VERSION' => 'v1',
            'RECIPIENT_TYPE' => 'ALUMNE',
            'RECIPIENT_HASH' => hash('sha256', 'billing@example.test'),
            'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
            'UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222',
            'STATUS' => 'SENT',
            'CORRELATION_ID' => 'REDSYS|1234Course01',
            'PAYLOAD_JSON' => json_encode([
                'source_type' => 'CURS',
                'ds_order' => '1234Course01',
                'idpag' => 12,
                'inscription_id' => 34,
                'course_code' => 'TEST',
                'course_title' => 'Curs de prova',
                'payment_amount' => '10.00',
                'confirmed_amount' => '10.00',
                'projected_payment' => '10.00',
                'contract_total' => '100.00',
                'remaining_after' => '90.00',
                'payment_status' => 'PARTIALLY_PAID',
                'num_visible' => 'F1-2026-123',
                'recipient_resolution' => \Prisma\Sif\Service\CoursePaymentBillingRecipient::RESOLUTION,
            ], JSON_THROW_ON_ERROR),
        ];
    }

    private function assertFailsBeforeSql(
        string $order,
        array $snapshot,
        array $invoice,
        array $legacy
    ): void {
        $db = new CourseNotificationNoSqlPdo();
        Assert::throws(SifException::class, function () use ($db, $order, $snapshot, $invoice, $legacy): void {
            $this->service()->enqueue($db, $order, $snapshot, $invoice, $legacy);
        });
        Assert::same(0, $db->queries);
    }

    private function service(): CoursePaymentNotificationService
    {
        return new CoursePaymentNotificationService(
            new NotificationOutboxRepository(new UuidGenerator())
        );
    }

    private function fixture(): array
    {
        return [
            [
                'inscription' => ['ID' => 34, 'IDPAG' => 12, 'CORREU' => 'academic@example.test',
                    'A_PAGAR' => '100.00', 'CURS' => 'TEST'],
                'confirmed_billing' => ['email' => 'billing@example.test', 'name' => 'Titular de prova'],
                'course' => ['NOM_CURS' => 'Curs de prova'],
                'payment' => ['idpag' => 12, 'amount' => '10.00'],
            ],
            ['uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'uuid_payment' => '22222222-2222-4222-8222-222222222222',
                'num_visible' => 'F1-2026-123'],
            ['idpag' => 12, 'id_insc' => 34, 'projected_payment' => '10.00',
                'confirmed_amount' => '10.00', 'status' => 'PARTIALLY_PAID'],
        ];
    }
}

/** Explicitly prevents these pure contract cases from accessing any database. */
final class CourseNotificationNoSqlPdo extends \PDO
{
    public int $queries = 0;

    public function __construct() {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries++;
        throw new \LogicException('UNIT_DB_SENTINEL');
    }
}

/** Two deterministic outbox lookups, with no MySQL or SMTP connection. */
final class CourseNotificationExistingRowPdo extends \PDO
{
    public int $queries = 0;

    public function __construct(private array $row) {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries++;
        if (!str_contains($query, 'FROM notification_outbox')) {
            throw new \LogicException('Unexpected SQL in replay contract');
        }
        return new CourseNotificationExistingRowStatement($this->row);
    }
}

final class CourseNotificationExistingRowStatement extends \PDOStatement
{
    private ?array $match = null;

    public function __construct(private array $row) {}

    public function execute(?array $params = null): bool
    {
        $this->match = ($params[0] ?? '') === $this->row['IDEMPOTENCY_KEY']
            ? $this->row : null;
        return true;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = $this->match === null ? [] : [$this->match];
        $this->match = null;
        return $rows;
    }

    public function errorCode(): ?string { return '00000'; }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->match ?? false;
    }
}
