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

    public function testFundedStudentNoticeCannotDescribeWholeCourseOrEntityBalanceBeforeSql(): void
    {
        foreach (['contract','payment','confirmed','projected','status'] as $changed) {
            [$snapshot,$invoice,$legacy] = $this->fixture();
            $snapshot['usoc_checkout_model'] = 'ENTITY_FINANCING';
            $snapshot['inscription']['A_PAGAR'] = '10.00';
            $legacy['status'] = 'PAID';
            if ($changed === 'contract') { $snapshot['inscription']['A_PAGAR'] = '100.00'; $legacy['status']='PARTIALLY_PAID'; }
            if ($changed === 'payment') $snapshot['payment']['amount'] = '90.00';
            if ($changed === 'confirmed') $legacy['confirmed_amount'] = '90.00';
            if ($changed === 'projected') $legacy['projected_payment'] = '100.00';
            if ($changed === 'status') $legacy['status'] = 'PARTIALLY_PAID';
            $this->assertFailsBeforeSql('1234Course01',$snapshot,$invoice,$legacy);
        }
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
                'inscription' => ['ID' => 34, 'IDPAG' => 12, 'CORREU' => 'course@example.test',
                    'A_PAGAR' => '100.00', 'CURS' => 'TEST'],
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
