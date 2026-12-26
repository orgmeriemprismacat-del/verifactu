<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\FiscalInvoiceDocumentModelBuilder;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class FiscalInvoiceDocumentModelBuilderTest
{
    public function testBuildsDocumentOnlyFromPersistedSifInvoiceSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|DOCUMENT-MODEL|1',
                'billing' => [
                    'name' => 'Empresa Document SL',
                    'nif' => 'B12345678',
                    'address' => 'Carrer Document 1',
                    'cp' => '08001',
                    'city' => 'Barcelona',
                    'country' => 'ES',
                ],
            ])
        );

        $builder = new FiscalInvoiceDocumentModelBuilder(
            new InvoiceReadRepository(),
            new AeatInvoiceQrUrlBuilder(
                'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR',
                '0.5.0'
            ),
            'G00000000',
            'Associacio PrisMa'
        );

        $model = $builder->build($db, $issued['uuid_factura']);

        Assert::same('SIF_PERSISTED_INVOICE', $model['snapshot_source']);
        Assert::same($issued['uuid_factura'], $model['uuid_factura']);
        Assert::same($issued['num_visible'], $model['num_visible']);
        Assert::same(true, count($model['lines']) > 0);
        Assert::same('Empresa Document SL', $model['billing']['name']);
        Assert::same('B12345678', $model['billing']['nif']);
        Assert::same('120.00', $model['totals']['total']);
        Assert::same('G00000000', $model['issuer']['nif']);
        Assert::same(true, $model['fiscal_qr_enabled']);
        Assert::same('M', $model['qr']['error_correction']);
        Assert::same('0.5.0', $model['qr']['spec_version']);
        Assert::stringContainsString(
            'nif=G00000000',
            $model['qr']['url']
        );
        Assert::stringContainsString(
            'numserie=' . rawurlencode($issued['num_visible']),
            $model['qr']['url']
        );
        Assert::stringContainsString(
            'importe=120',
            $model['qr']['url']
        );
    }
    public function testTransitionalMailRequiresFrozenPauseAndAnUntouchedQueue(): void
    {
        $db = TestDatabase::fresh();
        require_once dirname(__DIR__, 2) . '/config/load-runtime-secrets.php';
        $oldAeat = getenv('SIF_AEAT_ENABLED');
        $oldQr = getenv('SIF_FISCAL_QR_ENABLED');
        $guard = \Prisma\Sif\Service\CoursePaymentFiscalMailAttachment::class;
        try {
            putenv('SIF_AEAT_ENABLED=1');
            putenv('SIF_FISCAL_QR_ENABLED=0');
            $old = IssueInvoiceTest::serviceFor($db)->issueInvoice(
                Fixtures::invoicePayload(['idempotency_key' => 'TEST|DOCUMENT-MODEL|AEAT-ON'])
            );
            putenv('SIF_AEAT_ENABLED=0');
            putenv('SIF_FISCAL_QR_ENABLED=1');
            $paused = IssueInvoiceTest::serviceFor($db)->issueInvoice(
                Fixtures::invoicePayload([
                    'idempotency_key' => 'TEST|DOCUMENT-MODEL|AEAT-OFF',
                    'lines' => [['source_id' => 11]],
                    'relations' => [[
                        'source_id' => 11, 'factura_relacionada' => 501,
                        'idpag' => 124, 'ds_order' => '999998',
                    ]],
                ])
            );
            Assert::same(false, $guard::canDeliverDuringPause($db, $old['uuid_factura'], 'PENDING'));
            Assert::same(true, $guard::canDeliverDuringPause($db, $paused['uuid_factura'], 'PENDING'));
            $attachment = new $guard();
            Assert::same(['ready' => false, 'reason' => 'WAIT_AEAT'],
                $attachment->prepare($db, $old['uuid_factura'], 'billing@example.test', ''));
            Assert::same(['ready' => false, 'reason' => 'WAIT_PDF'],
                $attachment->prepare($db, $paused['uuid_factura'], 'billing@example.test', ''));
            Assert::same(false, $guard::canDeliverDuringPause($db, $paused['uuid_factura'], 'REVIEW'));
            putenv('SIF_AEAT_ENABLED=1');
            Assert::same(false, $guard::canDeliverDuringPause($db, $paused['uuid_factura'], 'PENDING'));
            putenv('SIF_AEAT_ENABLED=0');
            $db->prepare('UPDATE fiscal_queue SET ATTEMPTS = 1 WHERE UUID_FACTURA = ?')
                ->execute([$paused['uuid_factura']]);
            Assert::same(false, $guard::canDeliverDuringPause($db, $paused['uuid_factura'], 'PENDING'));
            Assert::same(['ready' => false, 'reason' => 'WAIT_AEAT'],
                $attachment->prepare($db, $paused['uuid_factura'], 'billing@example.test', ''));
        } finally {
            putenv($oldAeat === false ? 'SIF_AEAT_ENABLED' : 'SIF_AEAT_ENABLED=' . $oldAeat);
            putenv($oldQr === false ? 'SIF_FISCAL_QR_ENABLED' : 'SIF_FISCAL_QR_ENABLED=' . $oldQr);
        }
    }

    public function testQrOptOutIsFrozenAndSurvivesRuntimeReactivation(): void
    {
        $db = TestDatabase::fresh();
        $old = getenv('SIF_FISCAL_QR_ENABLED');
        try {
            putenv('SIF_FISCAL_QR_ENABLED=0');
            $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
                Fixtures::invoicePayload(['idempotency_key' => 'TEST|DOCUMENT-MODEL|QR-OFF'])
            );
            putenv('SIF_FISCAL_QR_ENABLED=1');
            $builder = new FiscalInvoiceDocumentModelBuilder(
                new InvoiceReadRepository(),
                new AeatInvoiceQrUrlBuilder(
                    'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR', '0.5.0'
                ),
                'G00000000', 'Associacio PrisMa'
            );
            $model = $builder->build($db, $issued['uuid_factura']);
            Assert::same(false, $model['fiscal_qr_enabled']);
            Assert::same(null, $model['qr']);
            Assert::same($issued['num_visible'], $model['num_visible']);
        } finally {
            putenv($old === false ? 'SIF_FISCAL_QR_ENABLED' : 'SIF_FISCAL_QR_ENABLED=' . $old);
        }
    }
}
