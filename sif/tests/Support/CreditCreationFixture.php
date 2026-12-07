<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Tests\Integration\IssueInvoiceTest;

final class CreditCreationFixture
{
    public static function config(): array
    {
        return ['env' => 'test', 'credit_creation' => ['enabled' => true, 'write_roles' => ['GESTIO']]];
    }
    public static function actor(string $name = 'secretaria'): array
    {
        return ['actor_id' => $name, 'roles' => ['GESTIO'], 'request_id' => (new UuidGenerator())->generate()];
    }
    public static function create(PDO $db, string $paid = '120.00', string $reduction = '-80.00'): array
    {
        $order = 'UC029-RECEIPT';
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC029-ORIGIN',
            'payment' => ['idempotency_key' => 'UC029-PAID', 'movement_type' => 'CHARGE', 'method' => 'REDSYS',
                'source_channel' => 'REDSYS', 'amount' => $paid, 'movement_date' => '2026-10-04 01:00:00',
                'ds_order' => $order, 'idpag' => 910],
            'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 10, 'idpag' => 910,
                'ds_order' => $order, 'visible_alumne' => 1]],
        ]));
        (new CourseEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator())))->allocate(
            $db, $order, ['inscription' => ['ID' => 10], 'payment' => ['amount' => $paid]], $invoice
        );
        $rectification = (new ManualRectificationService(new ManualPaymentInvoiceRepository(), new RectificationRepository(),
            new ManualRectificationPayloadBuilder(), IssueInvoiceTest::serviceFor($db)))->issueByUuid($db, $invoice['uuid_factura'], [
                'amount' => $reduction, 'reason' => 'BAIXA', 'mode' => 'DIFERENCIES', 'type' => 'R1', 'reference' => 'UC029-RELEASE',
            ]);
        return ['action' => 'preview_credit', 'uuid_factura_origen' => $invoice['uuid_factura'],
            'uuid_factura_rectificativa' => $rectification['uuid_factura'], 'source_enrollment_id' => 10,
            'amount' => '80.00', 'holder_type' => 'ENTITY', 'holder_name' => 'Empresa pagadora acreditada',
            'holder_nif_cif' => 'B12345678', 'ownership_basis' => 'THIRD_PARTY',
            'ownership_evidence_ref' => 'COMPTABILITAT-UC029-001', 'consent_evidence_ref' => 'ACORD-CLIENT-UC029-001',
            'reason' => 'El pagador conserva els diners alliberats', 'ownership_confirmed' => true, 'consent_confirmed' => true];
    }
}
