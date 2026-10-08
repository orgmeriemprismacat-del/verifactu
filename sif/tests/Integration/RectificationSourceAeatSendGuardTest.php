<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\RectificationSourceAeatSendGuard;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RectificationSourceAeatSendGuardTest
{
    public function testAllowsAcceptedOriginal(): void
    {
        [$db, $original, $rectification] = $this->linkedInvoices();
        $this->setAeatState($db, $original['uuid_factura'], 'ACCEPTED');

        (new RectificationSourceAeatSendGuard())->assertSendable(
            $db,
            $rectification['uuid_factura']
        );
    }

    public function testAllowsAcceptedWithErrorsOriginal(): void
    {
        [$db, $original, $rectification] = $this->linkedInvoices();
        $this->setAeatState($db, $original['uuid_factura'], 'ACCEPTED_WITH_ERRORS');

        (new RectificationSourceAeatSendGuard())->assertSendable(
            $db,
            $rectification['uuid_factura']
        );
    }

    public function testRejectsRejectedOriginal(): void
    {
        [$db, $original, $rectification] = $this->linkedInvoices();
        $this->setAeatState($db, $original['uuid_factura'], 'REJECTED');

        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable(
                $db,
                $rectification['uuid_factura']
            ),
            409
        );
    }

    public function testRejectsDivergentOriginalAeatState(): void
    {
        [$db, $original, $rectification] = $this->linkedInvoices();
        $this->setAeatState($db, $original['uuid_factura'], 'ACCEPTED');

        $db->prepare(
            "UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED'
             WHERE UUID_FACTURA = ?"
        )->execute([$original['uuid_factura']]);

        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable(
                $db,
                $rectification['uuid_factura']
            ),
            409
        );
    }

    public function testRejectsSourceMutationAfterConfirmation(): void
    {
        [$db, $original, $rectification] = $this->linkedInvoices();
        $this->setAeatState($db, $original['uuid_factura'], 'ACCEPTED');

        $db->prepare(
            'UPDATE factura SET BILLING_NOM_RAO = ? WHERE UUID_FACTURA = ?'
        )->execute([
            'Mutacio posterior al confirm',
            $original['uuid_factura'],
        ]);

        Assert::throws(
            SifException::class,
            fn () => (new RectificationSourceAeatSendGuard())->assertSendable(
                $db,
                $rectification['uuid_factura']
            ),
            409
        );
    }

    public function testIgnoresInvoicesWithoutRectificationDependency(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC005|SEND-GUARD|UNRELATED',
            ])
        );

        (new RectificationSourceAeatSendGuard())->assertSendable(
            $db,
            $invoice['uuid_factura']
        );
    }

    private function linkedInvoices(): array
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);

        $original = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC005|SEND-GUARD|ORIGINAL',
        ]));
        $rectification = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC005|SEND-GUARD|RECTIFICATION',
        ]));

        $db->prepare(
            "INSERT INTO factura_rectificacio (
                UUID_FACTURA_RECTIFICATIVA,
                UUID_FACTURA_RECTIFICADA,
                MOTIU,
                MODE_RECTIFICACIO
             ) VALUES (?, ?, 'TEST', 'DIFERENCIES')"
        )->execute([
            $rectification['uuid_factura'],
            $original['uuid_factura'],
        ]);

        $invoices = new ManualPaymentInvoiceRepository();
        $invoice = $invoices->findByUuid($db, $original['uuid_factura']);
        $fiscalRecord = $invoices->findLatestFiscalRecordByUuid(
            $db,
            $original['uuid_factura']
        );
        if ($invoice === null || $fiscalRecord === null) {
            Assert::fail('Could not load original source evidence for send guard test');
        }

        $sourceFingerprint = (new FiscalCorrectionSourceFingerprint())->calculate(
            $invoice,
            $fiscalRecord
        );

        (new SifAuditEventRepository(new UuidGenerator()))->append($db, [
            'request_id' => 'uc005-send-guard-confirm',
            'correlation_id' => 'uc005-send-guard-confirm',
            'action' => 'RECTIFICATION_CONFIRM',
            'result' => 'SUCCEEDED',
            'resource_type' => 'FACTURA',
            'resource_id' => $rectification['uuid_factura'],
            'source_environment' => 'TEST',
            'source_channel' => 'INTERNAL_API',
            'actor_type' => 'INTERNAL_USER',
            'actor_id' => 'operator-test',
            'actor_role' => 'FACTURACIO',
            'reason_code' => 'TEST',
            'changeset' => [
                'classification' => [
                    'source_fingerprint' => $sourceFingerprint,
                ],
            ],
        ]);

        return [$db, $original, $rectification];
    }

    private function setAeatState(\PDO $db, string $uuid, string $status): void
    {
        $db->prepare('UPDATE factura SET ESTAT_AEAT = ? WHERE UUID_FACTURA = ?')
            ->execute([$status, $uuid]);
        $db->prepare(
            'UPDATE factura_registres SET ESTAT_AEAT = ? WHERE UUID_FACTURA = ?'
        )->execute([$status, $uuid]);
    }
}
