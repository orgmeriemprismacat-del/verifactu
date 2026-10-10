<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Service\UsocCaseReconciler;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class UsocCaseReconcilerTest
{
    public function testReconcilesEntityPendingPartialAndPaidStates(): void
    {
        $db = TestDatabase::fresh();
        $invoices = IssueInvoiceTest::serviceFor($db);
        $student = $invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:980|ORDER:ORDERUSOC980',
            'source_channel' => 'REDSYS',
            'totals' => [
                'import_base' => '75.00',
                'taxable_base' => '75.00',
                'total' => '75.00',
            ],
            'lines' => [[
                'unit_price' => '75.00',
                'base' => '75.00',
                'import_base' => '75.00',
                'taxable_base' => '75.00',
                'total' => '75.00',
            ]],
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 880,
                'idpag' => 980,
                'ds_order' => 'ORDERUSOC980',
                'visible_alumne' => 1,
            ]],
        ]));
        $entity = $invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'INTRANET|USOC_ENTITAT|ID_INSC:880|FACT_ALUMNE:' . $student['uuid_factura'],
            'source_channel' => 'INTRANET',
            'totals' => [
                'import_base' => '25.00',
                'taxable_base' => '25.00',
                'total' => '25.00',
            ],
            'lines' => [[
                'unit_price' => '25.00',
                'base' => '25.00',
                'import_base' => '25.00',
                'taxable_base' => '25.00',
                'total' => '25.00',
            ]],
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 880,
                'relation_type' => 'USOC_ENTITY',
                'idpag' => 980,
                'visible_alumne' => 0,
            ]],
        ]));

        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT = \'PAID\' WHERE UUID_FACTURA = ?')
            ->execute([$student['uuid_factura']]);

        $cases = new UsocFinancingCaseRepository(new UuidGenerator());
        $cases->recordStudentInvoice(
            $db,
            880,
            980,
            $student['uuid_factura'],
            '75.00',
            '25.00',
            'ORDERUSOC980'
        );
        $cases->recordEntityInvoice(
            $db,
            880,
            980,
            $student['uuid_factura'],
            $entity['uuid_factura'],
            '75.00',
            '25.00',
            'ORDERUSOC980'
        );

        $reconciler = new UsocCaseReconciler($cases);

        $pending = $reconciler->reconcile($db, 880, 980);
        Assert::same('ENTITY_INVOICED', $pending['STATUS']);
        Assert::same('PENDING', $pending['ENTITY_PAYMENT_STATUS']);

        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT = \'PARTIAL\' WHERE UUID_FACTURA = ?')
            ->execute([$entity['uuid_factura']]);
        $partial = $reconciler->reconcile($db, 880, 980);
        Assert::same('ENTITY_PARTIAL', $partial['STATUS']);
        Assert::same('PARTIAL', $partial['ENTITY_PAYMENT_STATUS']);

        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT = \'PAID\' WHERE UUID_FACTURA = ?')
            ->execute([$entity['uuid_factura']]);
        $paid = $reconciler->reconcile($db, 880, 980);
        Assert::same('FINANCING_RECONCILED', $paid['STATUS']);
        Assert::same('PAID', $paid['STUDENT_PAYMENT_STATUS']);
        Assert::same('PAID', $paid['ENTITY_PAYMENT_STATUS']);
    }

    public function testRequiresReviewWhenStudentInvoiceIsNoLongerPaid(): void
    {
        $db = TestDatabase::fresh();
        $invoices = IssueInvoiceTest::serviceFor($db);
        $student = $invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:981|ORDER:ORDERUSOC981',
            'source_channel' => 'REDSYS',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 881,
                'idpag' => 981,
                'ds_order' => 'ORDERUSOC981',
                'visible_alumne' => 1,
            ]],
        ]));

        $cases = new UsocFinancingCaseRepository(new UuidGenerator());
        $cases->recordStudentInvoice(
            $db,
            881,
            981,
            $student['uuid_factura'],
            '75.00',
            '25.00',
            'ORDERUSOC981'
        );

        $result = (new UsocCaseReconciler($cases))->reconcile($db, 881, 981);

        Assert::same('REVIEW_REQUIRED', $result['STATUS']);
        Assert::same('PENDING', $result['STUDENT_PAYMENT_STATUS']);
        Assert::same('PENDING', $result['ENTITY_PAYMENT_STATUS']);
    }

    public function testPaidStudentAmountMismatchBeforeEntityInvoiceRequiresReview(): void
    {
        $db = TestDatabase::fresh();
        $invoices = IssueInvoiceTest::serviceFor($db);
        $student = $invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:982|ORDER:ORDERUSOC982',
            'source_channel' => 'REDSYS',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 882,
                'idpag' => 982,
                'ds_order' => 'ORDERUSOC982',
                'visible_alumne' => 1,
            ]],
        ]));

        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT = \'PAID\' WHERE UUID_FACTURA = ?')
            ->execute([$student['uuid_factura']]);

        $cases = new UsocFinancingCaseRepository(new UuidGenerator());
        $cases->recordStudentInvoice(
            $db,
            882,
            982,
            $student['uuid_factura'],
            '119.99', // Invoice total is 120.00; frozen snapshot differs by one cent.
            '25.00',
            'ORDERUSOC982'
        );

        $result = (new UsocCaseReconciler($cases))->reconcile($db, 882, 982);

        Assert::same('PAID', $result['STUDENT_PAYMENT_STATUS']);
        Assert::same('PENDING', $result['ENTITY_PAYMENT_STATUS']);
        Assert::same('REVIEW_REQUIRED', $result['STATUS']);
    }

    public function testPaidStudentCorrectAmountCanWaitForEntityInvoice(): void
    {
        $db = TestDatabase::fresh();
        $invoices = IssueInvoiceTest::serviceFor($db);
        $student = $invoices->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:983|ORDER:ORDERUSOC983',
            'source_channel' => 'REDSYS',
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 883,
                'idpag' => 983,
                'ds_order' => 'ORDERUSOC983',
                'visible_alumne' => 1,
            ]],
        ]));

        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT = \'PAID\' WHERE UUID_FACTURA = ?')
            ->execute([$student['uuid_factura']]);

        $cases = new UsocFinancingCaseRepository(new UuidGenerator());
        $cases->recordStudentInvoice(
            $db,
            883,
            983,
            $student['uuid_factura'],
            '120.00',
            '25.00',
            'ORDERUSOC983'
        );

        $result = (new UsocCaseReconciler($cases))->reconcile($db, 883, 983);

        Assert::same('PAID', $result['STUDENT_PAYMENT_STATUS']);
        Assert::same('PENDING', $result['ENTITY_PAYMENT_STATUS']);
        Assert::same('PENDING_ENTITY_INVOICE', $result['STATUS']);
    }
}
