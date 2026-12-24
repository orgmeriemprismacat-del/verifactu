<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\BankReceiptPaymentService;
use Prisma\Sif\Service\ManualSharedIntranetReceiptAdapter;
use Prisma\Sif\Tests\Support\Assert;
use ReflectionClass;

final class ManualSharedIntranetReceiptAdapterTest
{
    public function testRejectsBrowserDefinedAllocationsAndOwnershipBeforeSql(): void
    {
        foreach (['allocations', 'attributions', 'fund_allocations', 'owner_ref',
            'ownership_basis', 'evidence_ref', 'created_by'] as $key) {
            $receipt = $this->receipt();
            $receipt[$key] = [];
            Assert::throws(SifException::class, fn () =>
                $this->adapter()->register(new ManualSharedIntranetNoSqlPdo(), $receipt, ['actor_id' => 'operator-1'])
            , 422);
        }
    }

    public function testRecordedPayerCannotBeGuessedFromFiscalRecipient(): void
    {
        foreach ([
            null, [],
            ['type' => 'PERSON', 'ref' => ''],
            ['type' => 'OTHER', 'ref' => 'PERSON:2'],
        ] as $candidate) {
            $receipt = $this->receipt();
            $receipt['recorded_payer'] = $candidate;
            Assert::throws(SifException::class, fn () =>
                $this->adapter()->register(new ManualSharedIntranetNoSqlPdo(), $receipt, ['actor_id' => 'operator-1'])
            , 422);
        }
    }

    public function testRejectsOversizedScopeAndUnexpectedPayerFields(): void
    {
        $receipt = $this->receipt();
        $receipt['invoice_uuids'] = array_fill(0, 51, $receipt['invoice_uuids'][0]);
        Assert::throws(SifException::class, fn () =>
            $this->adapter()->register(new ManualSharedIntranetNoSqlPdo(), $receipt, ['actor_id' => 'operator-1'])
        , 422);

        $receipt = $this->receipt();
        $receipt['recorded_payer']['bank_account'] = 'NOT-TRUSTED';
        Assert::throws(SifException::class, fn () =>
            $this->adapter()->register(new ManualSharedIntranetNoSqlPdo(), $receipt, ['actor_id' => 'operator-1'])
        , 422);

        $receipt = $this->receipt();
        $receipt['allocations_by_enrollment'] = ['501' => '80.00'];
        Assert::throws(SifException::class, fn () =>
            $this->adapter()->register(new ManualSharedIntranetNoSqlPdo(), $receipt, ['actor_id' => 'operator-1'])
        , 422);
    }

    public function testMissingSignedActorAndFiscalScopeFailsClosed(): void
    {
        $receipt = $this->receipt();
        Assert::throws(SifException::class, fn () =>
            $this->adapter()->register(new ManualSharedIntranetNoSqlPdo(), $receipt, ['actor_id' => ''])
        , 422);
        $receipt['uuid_operation'] = 'not-an-operation';
        Assert::throws(SifException::class, fn () =>
            $this->adapter()->register(new ManualSharedIntranetNoSqlPdo(), $receipt, ['actor_id' => 'operator-1'])
        , 422);
    }

    public function testSignedApiAndIntranetBoundaryKeepPayerSourceAndAudit(): void
    {
        $root = dirname(__DIR__, 2);
        $api = (string) file_get_contents($root . '/public/api/payments/bank-receipt.php');
        $intranet = (string) file_get_contents(dirname($root) . '/intranet/app/ajax/alumnes/sifCobramentCompartit.php');
        $adapter = (string) file_get_contents($root . '/src/Service/ManualSharedIntranetReceiptAdapter.php');
        $schema = (string) file_get_contents($root . '/database/migrations/2026_10_12_000008_manual_shared_receipt_payer_source.sql');
        foreach (['InternalApiAuthenticator', 'PaymentActionGateway', 'ManualSharedIntranetReceiptAdapter',
            "ordered_shared", 'reconcile_roles'] as $token) {
            Assert::stringContainsString($token, $api);
        }
        foreach (['LegacyInvoiceMutationAuthorization::assertCanEdit',
            "IntranetMutationCsrf::assertValid('shared_receipt'", 'SifAuthenticatedActor::fromUser',
            'registerOrderedSharedReceipt'] as $token) {
            Assert::stringContainsString($token, $intranet);
        }
        foreach (['FOR UPDATE', 'RECORDED_BY', 'registerOrderedShared',
            'Recorded transfer payer or fiscal identity changed'] as $token) {
            Assert::stringContainsString($token, $adapter);
        }
        Assert::stringContainsString('PRIMARY KEY (RECEIPT_TYPE, RECEIPT_ID)', $schema);
        if (str_contains($adapter, 'PROVIDER_VERIFIED') || str_contains($adapter, 'ACCOUNTING_APPROVED')) {
            Assert::fail('Operator declaration cannot become fabricated external verification');
        }
    }

    private function adapter(): ManualSharedIntranetReceiptAdapter
    {
        $bank = (new ReflectionClass(BankReceiptPaymentService::class))->newInstanceWithoutConstructor();
        return new ManualSharedIntranetReceiptAdapter($bank);
    }

    private function receipt(): array
    {
        return [
            'source_type' => 'PACK',
            'uuid_operation' => '22222222-2222-4222-8222-222222222222',
            'idpag' => 95,
            'external_receipt_type' => 'BANK_REFERENCE',
            'external_receipt_id' => 'BANK-TRANSFER-001',
            'amount' => '80.00',
            'movement_date' => '2026-10-12 08:00:00',
            'invoice_uuids' => ['11111111-1111-4111-8111-111111111111'],
            'recorded_payer' => ['type' => 'PERSON', 'ref' => 'PERSON:1'],
        ];
    }
}

final class ManualSharedIntranetNoSqlPdo extends PDO
{
    public function __construct() {}

    public function inTransaction(): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        throw new \LogicException('No SQL expected on malformed intranet receipts');
    }
}
