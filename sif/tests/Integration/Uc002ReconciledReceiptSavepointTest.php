<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\{Assert, Fixtures, TestDatabase};

final class Uc002ReconciledReceiptSavepointTest
{
    private function setup(): array
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $payload = [
            'idempotency_key' => 'UC002|RECONCILED|FIRST',
            'movement_type' => 'CHARGE', 'method' => 'MANUAL', 'source_channel' => 'INTRANET',
            'amount' => '40.00', 'movement_date' => '2026-10-10 10:00:00',
            'provider_ref' => 'RECONCILED-PSP',
            'allocations' => [['uuid_factura' => $invoice['uuid_factura'],
                'amount' => '40.00', 'allocation_type' => 'INVOICE_PAYMENT']],
        ];
        return [$db, RegisterPaymentTest::paymentServiceFor($db), $payload];
    }

    public function testSameKeyCannotBypassCorruptExternalClaim(): void
    {
        [$db, $service, $payload] = $this->setup();
        $service->registerPayment($payload);
        $other = $payload;
        $other['idempotency_key'] = 'UC002|RECONCILED|SECOND';
        $other['provider_ref'] = 'OTHER-PSP';
        $second = $service->registerPayment($other);
        $db->prepare("UPDATE payment_external_receipt_claim SET UUID_PAYMENT=?
            WHERE RECEIPT_KEY='PROVIDER_REF|RECONCILED-PSP'")->execute([$second['uuid_payment']]);
        Assert::throws(SifException::class, fn () => $service->registerPayment($payload), 409);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testInvalidEconomicsCannotClaimNewAliases(): void
    {
        [$db, $service, $payload] = $this->setup();
        $first = $service->registerPayment($payload);
        $retry = $payload;
        $retry['idempotency_key'] = 'UC002|RECONCILED|RETRY';
        $retry['reference'] = 'NEW-BANK-ALIAS';
        $retry['inscription_id'] = 10;
        $retry['allocations'][0]['allocation_type'] = 'INSTALLMENT_PAYMENT';
        $error = Assert::throws(SifException::class, fn () => $service->registerPayment($retry), 409);
        Assert::same('External receipt already exists with different invoice allocation semantics', $error->getMessage());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        $retry['allocations'][0]['allocation_type'] = 'INVOICE_PAYMENT';
        Assert::same($first['uuid_payment'], $service->registerPayment($retry)['uuid_payment']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    public function testLegacyV1ReplayValidatesEconomicsBeforeRestoringClaims(): void
    {
        [$db, $service, $payload] = $this->setup();
        $first = $service->registerPayment($payload);
        $legacy = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        $db->prepare('UPDATE payment_transaction SET PAYLOAD_HASH=?, PAYLOAD_HASH_VERSION=1')
            ->execute([hash('sha256', $legacy)]);
        $db->exec('DELETE FROM payment_external_receipt_claim');
        $db->exec('UPDATE payment_allocation SET IMPORT_ASSIGNAT=39.99');
        Assert::throws(SifException::class, fn () => $service->registerPayment($payload), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
        $db->exec('UPDATE payment_allocation SET IMPORT_ASSIGNAT=40.00');
        Assert::same($first['uuid_payment'], $service->registerPayment($payload)['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_external_receipt_claim')->fetchColumn());
    }

    public function testCallbackDuplicateIsNotRetriedAndOuterWorkSurvives(): void
    {
        [$db, $service, $payload] = $this->setup();
        $calls = 0;
        $db->exec('CREATE TEMPORARY TABLE uc002_outer_work (NOTE VARCHAR(80))');
        $db->exec("INSERT INTO uc002_outer_work VALUES ('initial')");
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE uc002_outer_work SET NOTE=?')->execute(['unrelated outer work']);
            Assert::throws(\PDOException::class, function () use ($db, $service, $payload, &$calls): void {
                $service->registerPaymentInTransaction($db, $payload,
                    function (\PDO $tx) use (&$calls): void {
                        ++$calls;
                        $tx->prepare('UPDATE uc002_outer_work SET NOTE=?')->execute(['partial callback']);
                        $error = new \PDOException("Duplicate entry 'K' for key 'IDEMPOTENCY_KEY'", 23000);
                        $error->errorInfo = ['23000', 1062, $error->getMessage()];
                        throw $error;
                    });
            });
            Assert::same(true, $db->inTransaction());
            $db->commit();
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
        Assert::same(1, $calls);
        foreach (['payment_transaction', 'payment_allocation', 'payment_external_receipt_claim'] as $table) {
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
        Assert::same('unrelated outer work', $db->query('SELECT NOTE FROM uc002_outer_work')->fetchColumn());
        Assert::same(false, $service->registerPayment($payload)['idempotency_reused']);
        Assert::same(true, $service->registerPayment($payload)['idempotency_reused']);
    }
}
