<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\InvoiceVisibilityPolicyInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentQueueService;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceQueryServiceTest
{
    public function testViewReturnsSeparatedReadModelWithoutMutatingFiscalOrEconomicState(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        (new DocumentRepository())->registerDocument(
            $db,
            $issued['uuid_factura'],
            'PDF',
            '/private/invoices/example.pdf',
            '%PDF-1.4 test'
        );

        $before = $this->stateCounts($db);
        $service = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());

        $result = $service->view(
            ['actor_id' => 'operator-test'],
            $issued['uuid_factura']
        );

        $after = $this->stateCounts($db);

        Assert::same(true, $result['ok']);
        Assert::same($issued['uuid_factura'], $result['invoice']['uuid_factura']);
        Assert::same($issued['num_visible'], $result['invoice']['num_visible']);
        Assert::same('ISSUED', $result['invoice']['estat_factura']);
        Assert::same('PENDING', $result['invoice']['estat_aeat']);
        Assert::same(1, count($result['lines']));
        Assert::same(1, count($result['relations']));
        Assert::same(1, count($result['documents']));
        Assert::same(false, array_key_exists('PATH_FITXER', $result['documents'][0]));
        Assert::same($before, $after);
    }

    public function testViewExposesPendingDocumentJobOnlyInFullProjection(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|DOC-JOB|PENDING',
        ]));

        (new InvoiceBeforePaymentDocumentQueueService(
            new TransactionRunner($db),
            new DocumentJobRepository(),
            'uc004-fiscal-pdf-v1'
        ))->ensurePdf(
            $issued['uuid_factura'],
            'INTRANET|FACTURA_ABANS_COBRAR|REF:QUERY-DOC'
        );

        $full = new InvoiceQueryService(
            $db,
            new InvoiceReadRepository(),
            $this->allowAllPolicy()
        );
        $fullView = $full->view(['actor_id' => 'operator-test'], $issued['uuid_factura']);

        Assert::same(1, count($fullView['document_jobs']));
        Assert::same('PDF', $fullView['document_jobs'][0]['DOCUMENT_TYPE']);
        Assert::same('PENDING', $fullView['document_jobs'][0]['STATUS']);
        Assert::same('PENDING', $fullView['invoice']['pdf_status']);
        Assert::same('uc004-fiscal-pdf-v1', $fullView['document_jobs'][0]['GENERATOR_VERSION']);
        Assert::same(false, array_key_exists('IDEMPOTENCY_KEY', $fullView['document_jobs'][0]));
        Assert::same(false, array_key_exists('STORAGE_KEY', $fullView['document_jobs'][0]));

        $minimal = new InvoiceQueryService(
            $db,
            new InvoiceReadRepository(),
            new ResolvedInvoiceVisibilityPolicy()
        );
        $minimalView = $minimal->view([
            'actor_id' => 'student-test',
            'invoice_scope' => [
                'invoices' => [
                    $issued['uuid_factura'] => 'MINIMAL',
                ],
            ],
        ], $issued['uuid_factura']);

        Assert::same([], $minimalView['document_jobs']);
        Assert::same('PENDING', $minimalView['invoice']['pdf_status']);
    }

    public function testViewFailsClosedWhenVisibilityPolicyDeniesInvoice(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        $service = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->denyAllPolicy());

        Assert::throws(
            SifException::class,
            static fn () => $service->view(['actor_id' => 'denied'], $issued['uuid_factura']),
            403
        );
    }

    public function testViewReturnsNotFoundForUnknownInvoice(): void
    {
        $db = TestDatabase::fresh();
        $service = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());

        Assert::throws(
            SifException::class,
            static fn () => $service->view(
                ['actor_id' => 'operator-test'],
                '11111111-1111-4111-8111-111111111111'
            ),
            404
        );
    }

    public function testSearchUsesExactCriteriaAndFiltersUnauthorizedRows(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        $allowed = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());
        $denied = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->denyAllPolicy());

        $byNumber = $allowed->search(
            ['actor_id' => 'operator-test'],
            ['num_visible' => $issued['num_visible']]
        );
        $wildcardLiteral = $allowed->search(
            ['actor_id' => 'operator-test'],
            ['billing_nif' => '%']
        );
        $deniedSearch = $denied->search(
            ['actor_id' => 'denied'],
            ['num_visible' => $issued['num_visible']]
        );

        Assert::same(1, $byNumber['count']);
        Assert::same($issued['uuid_factura'], $byNumber['results'][0]['uuid_factura']);
        Assert::same(0, $wildcardLiteral['count']);
        Assert::same(0, $deniedSearch['count']);
    }

    public function testSearchAppliesLimitAfterAuthorizationFiltering(): void
    {
        $db = TestDatabase::fresh();
        $issuer = IssueInvoiceTest::serviceFor($db);
        $issued = [];

        foreach ([1, 2, 3, 4] as $index) {
            $issued[$index] = $issuer->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'QUERY|AUTH-PAGE|' . $index,
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 200 + $index,
                    'factura_relacionada' => 600 + $index,
                    'idpag' => 300 + $index,
                    'ds_order' => 'QUERYAUTHPAGE' . $index,
                    'visible_alumne' => 1,
                ]],
            ]));
        }

        $query = new InvoiceQueryService(
            $db,
            new InvoiceReadRepository(),
            new ResolvedInvoiceVisibilityPolicy()
        );
        $actor = [
            'actor_id' => 'limited-reader',
            'invoice_scope' => [
                'invoices' => [
                    $issued[4]['uuid_factura'] => 'FULL',
                    $issued[1]['uuid_factura'] => 'FULL',
                ],
            ],
        ];

        $result = $query->search(
            $actor,
            ['billing_nif' => '12345678Z'],
            1
        );

        Assert::same(1, $result['count']);
        Assert::same($issued[4]['uuid_factura'], $result['results'][0]['uuid_factura']);
        Assert::same(
            true,
            $result['has_more']
        );
    }

    public function testSearchContinuesIntoNextBatchWhenFirstBatchIsNotVisible(): void
    {
        $db = TestDatabase::fresh();
        $issuer = IssueInvoiceTest::serviceFor($db);
        $issued = [];

        // 26 records exceed the minimum 25-candidate internal batch.
        foreach (range(1, 26) as $index) {
            $issued[$index] = $issuer->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'QUERY|AUTH-NEXT-BATCH|' . $index,
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 900 + $index,
                    'factura_relacionada' => 1900 + $index,
                    'idpag' => 2900 + $index,
                    'ds_order' => sprintf('QPAGE%06d', $index),
                    'visible_alumne' => 1,
                ]],
            ]));
        }

        $query = new InvoiceQueryService(
            $db,
            new InvoiceReadRepository(),
            new ResolvedInvoiceVisibilityPolicy()
        );
        $actor = [
            'actor_id' => 'limited-reader-next-batch',
            'invoice_scope' => [
                'invoices' => [$issued[1]['uuid_factura'] => 'FULL'],
            ],
        ];

        $result = $query->search($actor, ['billing_nif' => '12345678Z'], 1);

        Assert::same(1, $result['count']);
        Assert::same($issued[1]['uuid_factura'], $result['results'][0]['uuid_factura']);
        Assert::same(false, $result['has_more']);
    }

    public function testSearchByEnrollmentSourceIdsCanReturnMultipleInvoicesAndCombinesCriteriaWithAnd(): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);

        $first = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|ENROLLMENT|FIRST',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
                'factura_relacionada' => 501,
                'idpag' => 201,
                'ds_order' => 'QUERYENR001',
                'visible_alumne' => 1,
            ]],
        ]));
        $second = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|ENROLLMENT|SECOND',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
                'factura_relacionada' => 502,
                'idpag' => 202,
                'ds_order' => 'QUERYENR002',
                'visible_alumne' => 1,
            ]],
        ]));

        $query = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());
        $all = $query->search(
            ['actor_id' => 'operator-test'],
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [10]]
        );
        $one = $query->search(
            ['actor_id' => 'operator-test'],
            [
                'source_type' => 'INSCRIPCIO',
                'source_ids' => [10],
                'num_visible' => $first['num_visible'],
            ]
        );
        $none = $query->search(
            ['actor_id' => 'operator-test'],
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [999]]
        );
        $limited = $query->search(
            ['actor_id' => 'operator-test'],
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [10]],
            1
        );

        Assert::same(2, $all['count']);
        Assert::same(false, $all['has_more']);
        Assert::same(
            [$second['uuid_factura'], $first['uuid_factura']],
            array_column($all['results'], 'uuid_factura')
        );
        Assert::same(1, $one['count']);
        Assert::same($first['uuid_factura'], $one['results'][0]['uuid_factura']);
        Assert::same(false, $one['has_more']);
        Assert::same(0, $none['count']);
        Assert::same(false, $none['has_more']);
        Assert::same(1, $limited['count']);
        Assert::same(true, $limited['has_more']);
    }

    public function testViewKeepsPaymentsAndRectificationAsSeparateRelations(): void
    {
        $db = TestDatabase::fresh();
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|ORIGINAL|WITH_PAYMENT',
            'payment' => [
                'idempotency_key' => 'PAYMENT|QUERY|ORIGINAL',
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => '120.00',
                'movement_date' => '2026-09-29 10:00:00',
                'provider_ref' => 'QUERY-PAYMENT-1',
            ],
        ]);
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);

        $rectificationService = new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        );
        $rectification = $rectificationService->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio parcial',
        ]);

        $query = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());
        $originalView = $query->view(['actor_id' => 'operator-test'], $original['uuid_factura']);
        $rectificationView = $query->view(['actor_id' => 'operator-test'], $rectification['uuid_factura']);

        Assert::same('RECTIFIED', $originalView['invoice']['estat_factura']);
        Assert::same('PAID', $originalView['invoice']['estat_cobrament']);
        Assert::same(1, count($originalView['payments']));
        Assert::same(1, count($originalView['rectifications']));
        Assert::same($rectification['uuid_factura'], $originalView['rectifications'][0]['UUID_FACTURA_RECTIFICATIVA']);

        Assert::same('R', $rectificationView['invoice']['tipus_serie']);
        Assert::same(0, count($rectificationView['payments']));
        Assert::same(1, count($rectificationView['rectifications']));
        Assert::same($original['uuid_factura'], $rectificationView['rectifications'][0]['UUID_FACTURA_RECTIFICADA']);
    }

    public function testRectificationResolvesOriginalEnrollmentRelationsForStudentEconomicSearch(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|RECTIFICATION|ORIGINAL-RELATIONS',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 777,
                'factura_relacionada' => 90777,
                'idpag' => 80777,
                'ds_order' => 'RECTREL777',
                'visible_alumne' => 0,
            ]],
        ]));

        $rectification = (new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-20.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio amb origen resolt',
        ]);

        $query = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());

        $byEnrollment = $query->search(
            ['actor_id' => 'operator-test'],
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [777]]
        );
        $byLegacyRelation = $query->search(
            ['actor_id' => 'operator-test'],
            ['factura_relacionada' => 90777]
        );
        $rectificationView = $query->view(
            ['actor_id' => 'operator-test'],
            $rectification['uuid_factura']
        );

        Assert::same(2, $byEnrollment['count']);
        $foundUuids = array_column($byEnrollment['results'], 'uuid_factura');
        sort($foundUuids);
        $expectedUuids = [$rectification['uuid_factura'], $original['uuid_factura']];
        sort($expectedUuids);
        Assert::same($expectedUuids, $foundUuids);
        Assert::same(2, $byLegacyRelation['count']);

        // fact_rels remains normalized: the rectification owns only its direct RECTIFIES link.
        Assert::same(1, count($rectificationView['relations']));
        Assert::same('RECTIFICATIVA', $rectificationView['relations'][0]['SOURCE_TYPE']);
        Assert::same('RECTIFIES', $rectificationView['relations'][0]['RELATION_TYPE']);

        // The read model resolves the original participant relation without copying it.
        Assert::same(2, count($rectificationView['resolved_relations']));
        $resolvedEnrollment = array_values(array_filter(
            $rectificationView['resolved_relations'],
            static fn (array $relation): bool => ($relation['SOURCE_TYPE'] ?? '') === 'INSCRIPCIO'
        ));
        Assert::same(1, count($resolvedEnrollment));
        Assert::same(777, (int) $resolvedEnrollment[0]['SOURCE_ID']);
        Assert::same(0, (int) $resolvedEnrollment[0]['VISIBLE_ALUMNE']);
        Assert::same('RECTIFIED_ORIGIN', $resolvedEnrollment[0]['RELATION_RESOLUTION']);
        Assert::same($rectification['uuid_factura'], $resolvedEnrollment[0]['RESOLVED_FOR_UUID']);
        Assert::same($original['uuid_factura'], $resolvedEnrollment[0]['UUID_FACTURA']);
    }

    public function testNestedRectificationResolvesRootOriginRelations(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|RECTIFICATION|ROOT-RELATIONS',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 779,
                'factura_relacionada' => 90779,
                'idpag' => 80779,
                'ds_order' => 'RECTROOT779',
                'visible_alumne' => 1,
            ]],
        ]));

        $rectificationService = new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        );
        $first = $rectificationService->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-20.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Primera rectificacio',
        ]);
        $second = $rectificationService->issueByUuid($db, $first['uuid_factura'], [
            'amount' => '-5.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio de rectificativa',
        ]);

        $query = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());
        $view = $query->view(['actor_id' => 'operator-test'], $second['uuid_factura']);
        $byEnrollment = $query->search(
            ['actor_id' => 'operator-test'],
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [779]]
        );

        $resolvedEnrollment = array_values(array_filter(
            $view['resolved_relations'],
            static fn (array $relation): bool =>
                ($relation['SOURCE_TYPE'] ?? '') === 'INSCRIPCIO'
                && (int) ($relation['SOURCE_ID'] ?? 0) === 779
        ));

        Assert::same(1, count($resolvedEnrollment));
        Assert::same('RECTIFIED_ORIGIN', $resolvedEnrollment[0]['RELATION_RESOLUTION']);
        Assert::same($original['uuid_factura'], $resolvedEnrollment[0]['UUID_FACTURA']);
        Assert::same($second['uuid_factura'], $resolvedEnrollment[0]['RESOLVED_FOR_UUID']);
        Assert::same(2, count($view['rectifications']));
        Assert::same(
            [$first['uuid_factura'], $second['uuid_factura']],
            array_column($view['rectifications'], 'UUID_FACTURA_RECTIFICATIVA')
        );
        Assert::same(
            [$original['uuid_factura'], $first['uuid_factura']],
            array_column($view['rectifications'], 'UUID_FACTURA_RECTIFICADA')
        );
        Assert::same(
            true,
            in_array($second['uuid_factura'], array_column($byEnrollment['results'], 'uuid_factura'), true)
        );
    }

    public function testRectificationAuthorizationUsesInheritedParticipantVisibility(): void
    {
        $db = TestDatabase::fresh();
        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|RECTIFICATION|VISIBILITY',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 778,
                'visible_alumne' => 0,
            ]],
        ]));

        $rectification = (new ManualRectificationService(
            new ManualPaymentInvoiceRepository(),
            new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueByUuid($db, $original['uuid_factura'], [
            'amount' => '-10.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio factura grup no visible',
        ]);

        $participantPolicy = new class implements InvoiceVisibilityPolicyInterface {
            public function canView(array $actor, array $invoice, array $relations): bool
            {
                foreach ($relations as $relation) {
                    if (($relation['SOURCE_TYPE'] ?? '') === 'INSCRIPCIO'
                        && (int) ($relation['SOURCE_ID'] ?? 0) === 778
                        && (int) ($relation['VISIBLE_ALUMNE'] ?? 0) === 1
                    ) {
                        return true;
                    }
                }

                return false;
            }

            public function project(array $actor, array $view): array
            {
                return $view;
            }
        };

        $query = new InvoiceQueryService($db, new InvoiceReadRepository(), $participantPolicy);

        Assert::throws(
            SifException::class,
            static fn () => $query->view(
                ['actor_id' => 'student-778'],
                $rectification['uuid_factura']
            ),
            403
        );

        $search = $query->search(
            ['actor_id' => 'student-778'],
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [778]]
        );
        Assert::same(0, $search['count']);
    }

    public function testInvoiceProjectionClassifiesHistoricalRectificationAndBeforePaymentStates(): void
    {
        $db = TestDatabase::fresh();
        $query = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());

        $historical = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|HISTORICAL|CLASSIFICATION',
        ]));
        $stmt = $db->prepare(
            "UPDATE factura
             SET ESTAT_FACTURA = 'HISTORICAL',
                 ESTAT_AEAT = 'NO_VERIFACTU',
                 SOURCE_CHANNEL = 'MIGRACIO'
             WHERE UUID_FACTURA = ?"
        );
        $stmt->execute([$historical['uuid_factura']]);

        $beforePayment = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'QUERY|BEFORE-PAYMENT|CLASSIFICATION',
            'emesa_abans_cobrament' => 1,
        ]));

        $historicalView = $query->view(['actor_id' => 'operator-test'], $historical['uuid_factura']);
        $beforePaymentView = $query->view(['actor_id' => 'operator-test'], $beforePayment['uuid_factura']);

        Assert::same(true, $historicalView['invoice']['is_historical']);
        Assert::same('HISTORICAL', $historicalView['invoice']['estat_factura']);
        Assert::same('NO_VERIFACTU', $historicalView['invoice']['estat_aeat']);
        Assert::same(true, $beforePaymentView['invoice']['is_before_payment']);
        Assert::same(1, $beforePaymentView['invoice']['emesa_abans_cobrament']);
    }

    public function testResolvedScopePolicyReturnsMinimalProjectionForScopedInvoice(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        $service = new InvoiceQueryService(
            $db,
            new InvoiceReadRepository(),
            new ResolvedInvoiceVisibilityPolicy()
        );
        $actor = [
            'actor_id' => 'student-test',
            'invoice_scope' => [
                'invoices' => [
                    $issued['uuid_factura'] => 'MINIMAL',
                ],
            ],
        ];

        $result = $service->view($actor, $issued['uuid_factura']);

        Assert::same($issued['uuid_factura'], $result['invoice']['uuid_factura']);
        Assert::same(false, array_key_exists('billing', $result['invoice']));
        Assert::same(false, array_key_exists('totals', $result['invoice']));
        Assert::same([], $result['documents']);
        Assert::same([], $result['document_jobs']);
        Assert::same([], $result['payments']);
    }

    public function testSearchRejectsEmptyCriteriaAndInvalidLegacyRelation(): void
    {
        $db = TestDatabase::fresh();
        $service = new InvoiceQueryService($db, new InvoiceReadRepository(), $this->allowAllPolicy());

        Assert::throws(
            SifException::class,
            static fn () => $service->search(['actor_id' => 'operator-test'], []),
            422
        );

        Assert::throws(
            SifException::class,
            static fn () => $service->search(
                ['actor_id' => 'operator-test'],
                ['factura_relacionada' => '500 OR 1=1']
            ),
            422
        );

        Assert::throws(
            SifException::class,
            static fn () => $service->search(
                ['actor_id' => 'operator-test'],
                ['source_ids' => [10]]
            ),
            422
        );

        Assert::throws(
            SifException::class,
            static fn () => $service->search(
                ['actor_id' => 'operator-test'],
                ['source_type' => 'INSCRIPCIO']
            ),
            422
        );

        Assert::throws(
            SifException::class,
            static fn () => $service->search(
                ['actor_id' => 'operator-test'],
                ['unexpected' => 'value']
            ),
            422
        );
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

    private function denyAllPolicy(): InvoiceVisibilityPolicyInterface
    {
        return new class implements InvoiceVisibilityPolicyInterface {
            public function canView(array $actor, array $invoice, array $relations): bool
            {
                return false;
            }

            public function project(array $actor, array $view): array
            {
                return [];
            }
        };
    }

    private function stateCounts(\PDO $db): array
    {
        $tables = [
            'factura',
            'factura_linia',
            'factura_registres',
            'fiscal_queue',
            'payment_transaction',
            'payment_allocation',
            'factura_documents',
            'factura_rectificacio',
        ];
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        }

        return $counts;
    }
}
