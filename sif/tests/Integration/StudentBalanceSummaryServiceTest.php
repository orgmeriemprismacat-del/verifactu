<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\StudentBalanceSummaryService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class StudentBalanceSummaryServiceTest
{
    public function testShowsMonetaryCreditWithoutInventingPromotionalCash(): void
    {
        $db = TestDatabase::fresh();
        $uuid = (new UuidGenerator())->generate();

        $db->prepare(
            "INSERT INTO credit_balance
             (UUID_CREDIT, HOLDER_TYPE, HOLDER_ID, HOLDER_NIF_CIF, HOLDER_NOM_RAO,
              IMPORT_ORIGINAL, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
              REVIEW_AFTER, ESTAT)
             VALUES (?, 'STUDENT', 10, '12345678Z', 'Persona Exemple',
                     '80.00', '50.00', 'BAIXA', 44, '2031-06-12', 'ACTIVE')"
        )->execute([$uuid]);

        $summary = (new StudentBalanceSummaryService())->byIdentity($db, '12.345.678-Z');

        Assert::same('50.00', $summary['total_available_amount']);
        Assert::same('50.00', $summary['monetary_available_amount']);
        Assert::same('0.00', $summary['promotional_available_amount']);
        Assert::same(1, count($summary['details']['monetary_credits']));
        Assert::same(0, count($summary['details']['promotional_rights']));

        $credit = $summary['details']['monetary_credits'][0];
        Assert::same('MONETARY_CREDIT', $credit['kind']);
        Assert::same('BAIXA', $credit['source_type']);
        Assert::same('44', $credit['source_id']);
        Assert::same('80.00', $credit['original_amount']);
        Assert::same('50.00', $credit['available_amount']);
        Assert::same('SOURCE_POLICY', $credit['refundability']);

        $json = json_encode($summary, JSON_THROW_ON_ERROR);
        Assert::same(false, str_contains($json, $uuid));
        Assert::same(false, str_contains($json, '12345678Z'));
    }
}
