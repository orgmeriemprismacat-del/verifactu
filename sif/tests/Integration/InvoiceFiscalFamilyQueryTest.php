<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\InvoiceVisibilityPolicyInterface;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceFiscalFamilyQueryTest
{
    public function testEnrollmentSearchIncludesHistoricalRectificationThroughFiscalFamily(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|RECTIFICATION|FAMILY|ORIGINAL',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
                'factura_relacionada' => 501,
                'idpag' => 201,
                'ds_order' => 'QUERYRECT001',
                'visible_alumne' => 1,
            ]],
        ]));

        $rectification = (new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ]);

        $db->prepare(
            "DELETE FROM fact_rels
             WHERE UUID_FACTURA = ?
               AND RELATION_TYPE = 'RECTIFICATION_SCOPE'"
        )->execute([$rectification['uuid_factura']]);

        $query = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());
        $byEnrollment = $query->search(
            ['actor_id' => 'operator-test'],
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [10]]
        );
        $byLegacyRelation = $query->search(
            ['actor_id' => 'operator-test'],
            ['factura_relacionada' => 501]
        );

        Assert::same(2, $byEnrollment['count']);
        Assert::same(2, $byLegacyRelation['count']);

        $expected = [$original['uuid_factura'], $rectification['uuid_factura']];
        sort($expected);

        $enrollmentUuids = array_column($byEnrollment['results'], 'uuid_factura');
        sort($enrollmentUuids);
        Assert::same($expected, $enrollmentUuids);

        $legacyUuids = array_column($byLegacyRelation['results'], 'uuid_factura');
        sort($legacyUuids);
        Assert::same($expected, $legacyUuids);
    }

    public function testMultiParticipantRectificationSearchStillHonoursResolvedInvoiceScope(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|RECTIFICATION|MULTI|ORIGINAL',
            'billing' => [
                'name' => 'Escola Exemple SL',
                'nif' => 'B12345678',
                'email' => 'administracio@escola.example.test',
            ],
            'relations' => [
                [
                    'source_type' => 'GRUP',
                    'source_id' => 900,
                    'idpag' => 300,
                    'visible_alumne' => 0,
                ],
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 10,
                    'factura_relacionada' => 601,
                    'idpag' => 300,
                    'visible_alumne' => 0,
                ],
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'factura_relacionada' => 602,
                    'idpag' => 300,
                    'visible_alumne' => 0,
                ],
            ],
        ]));

        $rectification = (new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-40.00',
            'reason' => 'AJUST_GRUP',
            'mode' => 'DIFERENCIES',
        ]);

        $operatorQuery = new InvoiceQueryService(
            $db,
            new InvoiceReadRepository(),
            $this->allowAllPolicy()
        );
        $originalView = $operatorQuery->view(
            ['actor_id' => 'operator-test'],
            $original['uuid_factura']
        );
        $rectificationView = $operatorQuery->view(
            ['actor_id' => 'operator-test'],
            $rectification['uuid_factura']
        );

        Assert::same(
            $rectification['uuid_factura'],
            $originalView['rectifications'][0]['UUID_FACTURA_RECTIFICATIVA']
        );
        Assert::same(
            $original['uuid_factura'],
            $rectificationView['rectifications'][0]['UUID_FACTURA_RECTIFICADA']
        );
        Assert::same('Escola Exemple SL', $originalView['invoice']['billing']['name']);

        $query = new InvoiceQueryService(
            $db,
            new InvoiceReadRepository(),
            new ResolvedInvoiceVisibilityPolicy()
        );

        $actor = [
            'actor_id' => 'participant-scope-test',
            'invoice_scope' => [
                'invoices' => [
                    $rectification['uuid_factura'] => 'MINIMAL',
                ],
            ],
        ];

        $result = $query->search(
            $actor,
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [10]]
        );

        Assert::same(1, $result['count']);
        Assert::same($rectification['uuid_factura'], $result['results'][0]['uuid_factura']);
        Assert::same(false, array_key_exists('billing', $result['results'][0]));
        Assert::same(false, array_key_exists('totals', $result['results'][0]));

        // Scope is resolved through the fiscal family, without copying
        // participant relations or granting direct document visibility.
        $copiedScopes = $db->query(
            "SELECT COUNT(*)
             FROM fact_rels
             WHERE UUID_FACTURA = " . $db->quote($rectification['uuid_factura']) . "
               AND SOURCE_TYPE = 'INSCRIPCIO'
               AND RELATION_TYPE = 'RECTIFICATION_SCOPE'"
        )->fetchColumn();
        Assert::same(0, (int) $copiedScopes);
    }

    private function allowAllPolicy(): InvoiceVisibilityPolicyInterface
    {
        return new class implements InvoiceVisibilityPolicyInterface {
            public function canView(array $actor, array $invoice, array $relations): bool
            {
                return true;
            }

            public function project(array $actor, array $view): array
            {
                return $view;
            }
        };
    }
}
