<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\GroupPricingSnapshotRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class GroupPricingSnapshotRepositoryTest
{
    public function testCreateOrReuseKeepsOneImmutablePricingSnapshotPerInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC016|PRICING|INVOICE1',
            ])
        );

        $repository = new GroupPricingSnapshotRepository();
        $pricing = $this->pricing('100.00');

        $first = $repository->createOrReuse(
            $db,
            $invoice['uuid_factura'],
            950,
            $pricing
        );
        $second = $repository->createOrReuse(
            $db,
            $invoice['uuid_factura'],
            950,
            $pricing
        );

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['rule_hash'], $second['rule_hash']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM group_pricing_snapshot'
        )->fetchColumn());
    }

    public function testRejectsPricingDriftForExistingInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC016|PRICING|INVOICE2',
            ])
        );

        $repository = new GroupPricingSnapshotRepository();
        $repository->createOrReuse(
            $db,
            $invoice['uuid_factura'],
            950,
            $this->pricing('100.00')
        );

        Assert::throws(SifException::class, function () use ($db, $invoice, $repository): void {
            $repository->createOrReuse(
                $db,
                $invoice['uuid_factura'],
                950,
                $this->pricing('90.00')
            );
        }, 409);

        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM group_pricing_snapshot'
        )->fetchColumn());
    }

    public function testRejectsTamperedRuleHashBeforeInsert(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC016|PRICING|INVOICE3',
            ])
        );
        $pricing = $this->pricing('100.00');
        $pricing['rule_hash'] = str_repeat('0', 64);

        Assert::throws(SifException::class, function () use ($db, $invoice, $pricing): void {
            (new GroupPricingSnapshotRepository())->createOrReuse(
                $db,
                $invoice['uuid_factura'],
                950,
                $pricing
            );
        }, 409);

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM group_pricing_snapshot'
        )->fetchColumn());
    }

    private function pricing(string $groupAmount): array
    {
        $pricing = [
            'source' => 'descomptes_grup',
            'id_preu' => 33,
            'participant_count' => 2,
            'tier_min' => 2,
            'tier_max' => 5,
            'unit_base_amount' => '120.00',
            'unit_group_amount' => $groupAmount,
            'group_created_from' => '2026-10-01 10:00:00',
            'group_created_to' => '2026-10-01 10:00:02',
            'base_valid_from' => '2026-09-01 00:00:00',
            'base_valid_to' => null,
            'tier_valid_from' => '2026-09-01 00:00:00',
            'tier_valid_to' => null,
        ];
        $hashPayload = $pricing;
        ksort($hashPayload, SORT_STRING);
        $pricing['rule_hash'] = hash(
            'sha256',
            json_encode(
                $hashPayload,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR
            )
        );

        return $pricing;
    }
}
