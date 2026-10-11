<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Two physical MySQL connections; no network calls, pcntl or child processes.
 * SIF_ENV=test and an isolated localhost sif_test* database are mandatory.
 */
final class Uc002ConcurrentPaymentIdentityTest
{
    public function testConcurrentSameIdempotencyKeyCannotCreateTwoCharges(): void
    {
        $this->assertContendedRetry(false);
    }

    public function testConcurrentSameBankReceiptWithDistinctKeysCannotCreateTwoCharges(): void
    {
        $this->assertContendedRetry(true);
    }

    public function testConcurrentAllReferencesWithDistinctKeysCannotCreateTwoCharges(): void
    {
        $this->assertContendedRetry(true, true);
    }

    private function assertContendedRetry(bool $newKey, bool $multipleReferences = false): void
    {
        $firstDb = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($firstDb)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC002|CONCURRENT|INVOICE',
                'emesa_abans_cobrament' => 1,
            ])
        );

        $invoiceId = (string) $invoice['uuid_factura'];
        $reference = $newKey ? 'UC002-CONCURRENT-RECEIPT' : 'UC002-CONCURRENT-KEY';
        $payload = $this->payload($invoiceId, $reference);
        if ($multipleReferences) {
            $payload['ds_order'] = '657000000002';
            $payload['provider_ref'] = 'UC002-CONCURRENT-PSP';
        }
        $contender = $payload;
        if ($newKey) {
            $contender['idempotency_key'] = 'UC002|CONCURRENT|ALTERNATIVE-KEY';
        }

        $secondDb = TestDatabase::connect();
        $secondDb->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $first = null;
        try {
            $firstDb->beginTransaction();
            $first = $this->registerInTransaction($firstDb, $payload);
            Assert::same(false, $first['idempotency_reused']);

            // First transaction has not committed its payment, receipt and
            // ledger movement. A second writer must not silently create one.
            $secondDb->beginTransaction();
            $blocked = false;
            try {
                $this->registerInTransaction($secondDb, $contender);
            } catch (\PDOException $exception) {
                $mysqlError = (int) ($exception->errorInfo[1] ?? 0);
                if (!in_array($mysqlError, [1205, 1213], true)) {
                    throw $exception;
                }
                $blocked = true;
            }
            Assert::same(true, $blocked);
            $secondDb->rollBack();

            $firstDb->commit();

            $retried = $this->registerInNewTransaction($secondDb, $contender);
            Assert::same((string) $first['uuid_payment'], (string) $retried['uuid_payment']);
            Assert::same(true, $retried['idempotency_reused']);
            Assert::same(1, (int) $secondDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $secondDb->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
            Assert::same($multipleReferences ? 3 : 1, (int) $secondDb->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
            Assert::same(1, (int) $secondDb->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
            )->fetchColumn());
        } finally {
            if ($secondDb->inTransaction()) {
                $secondDb->rollBack();
            }
            if ($firstDb->inTransaction()) {
                $firstDb->rollBack();
            }
        }
    }

    private function registerInNewTransaction(\PDO $db, array $payload): array
    {
        $db->beginTransaction();
        try {
            $result = $this->registerInTransaction($db, $payload);
            $db->commit();
            return $result;
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function registerInTransaction(\PDO $db, array $payload): array
    {
        $funds = new CourseEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
        return RegisterPaymentTest::paymentServiceFor($db)->registerPaymentInTransaction(
            $db,
            $payload,
            static function (\PDO $txDb, array $savedPayload, array $result) use ($funds): void {
                $funds->allocate($txDb, (string) $savedPayload['reference'],
                    ['inscription'=>['ID'=>10], 'payment'=>['amount'=>$savedPayload['amount']]],
                    $result + ['uuid_factura'=>$savedPayload['allocations'][0]['uuid_factura']]);
            }
        );
    }

    private function payload(string $uuidFactura, string $reference): array
    {
        return [
            'idempotency_key' => 'UC002|CONCURRENT|' . $reference,
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '120.00',
            'movement_date' => '2026-10-10 10:00:00',
            'reference' => $reference,
            'bank' => 'Banc Test',
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => '120.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
            'enrollment_allocations' => [[
                'uuid_factura' => $uuidFactura,
                'inscription_id' => 10,
                'amount' => '120.00',
                'order' => 1,
            ]],
        ];
    }
}

