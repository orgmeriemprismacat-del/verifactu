<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\FiscalCorrectionDecisionResolver;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\RectificationDecisionFingerprint;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Exercises the REAL strict UC-074 -> UC-005 resolver with SELECT-only FakePDO.
 * No actual MySQL/transactions and no HTTP authentication are exercised.
 */
final class FiscalCorrectionDecisionResolverFakePdoTest
{
    private const F_UUID = '22222222-2222-4222-8222-222222222222';
    private const DEC_UUID = '33333333-3333-4333-8333-333333333333';
    private const POLICY = 'DEC-AEAT-CORR-2026-10-04';

    private function input(): array
    {
        return ['mode' => 'DIFERENCIES', 'amount' => '-10.00'];
    }

    private function invoice(): array
    {
        return [
            'UUID_FACTURA' => self::F_UUID,
            'TIPUS_SERIE' => 'A',
            'TIPUS_FACTURA' => 'F1',
            'ESTAT_FACTURA' => 'ISSUED',
            'ESTAT_AEAT' => 'ACCEPTED',
            'BILLING_NOM_RAO' => 'Original',
            'TOTAL' => '100.00',
        ];
    }

    private function record(): array
    {
        return [
            'UUID_FACTURA' => self::F_UUID,
            'TIPUS_REGISTRE' => 'ALTA',
            'ESTAT_AEAT' => 'ACCEPTED',
            'HASH_FACT' => str_repeat('a', 64),
            'PAYLOAD_JSON' => '{"aeat":{"type":"F1"}}',
            'FISCAL_ORDER' => 1,
        ];
    }

    private function fixture(): Uc005ResolverFakePdo
    {
        $invoice = $this->invoice();
        $record = $this->record();
        $classification = [
            'decision' => 'RECTIFICATION',
            'source_uc' => 'UC-74',
            'reason_code' => 'AMOUNT_DECREASE',
            'policy_version' => self::POLICY,
            'invoice_type' => 'R1',
            'rectification_mode' => 'DIFERENCIES',
        ];
        $changeset = [
            'classification' => $classification,
            'source_fingerprint' => (new FiscalCorrectionSourceFingerprint())
                ->calculate($invoice, $record),
            'correction_fingerprint' => (new RectificationDecisionFingerprint())
                ->calculate($this->input()),
        ];
        return new Uc005ResolverFakePdo($invoice, $record, [
            'UUID_EVENT' => self::DEC_UUID,
            'ACTION' => 'FISCAL_CORRECTION_CLASSIFIED',
            'RESULT' => 'SUCCEEDED',
            'RESOURCE_TYPE' => 'FACTURA',
            'RESOURCE_ID' => self::F_UUID,
            'SOURCE_ENVIRONMENT' => 'TEST',
            'REASON_CODE' => 'AMOUNT_DECREASE',
            'RECORDED_AT' => '2026-10-09 10:00:00',
            'CHANGESET_JSON' => json_encode($changeset, JSON_THROW_ON_ERROR),
        ]);
    }

    private function resolver(?string $policy = self::POLICY, string $environment = 'TEST'): FiscalCorrectionDecisionResolver
    {
        return new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard(),
            null,
            $policy,
            $environment,
            true // Exact signed HTTP contract: the source fingerprint is mandatory
        );
    }

    private function changeset(Uc005ResolverFakePdo $db): array
    {
        return json_decode((string) $db->event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
    }

    private function saveChangeset(Uc005ResolverFakePdo $db, array $changeset): void
    {
        $db->event['CHANGESET_JSON'] = json_encode($changeset, JSON_THROW_ON_ERROR);
    }

    private function reject(Uc005ResolverFakePdo $db, ?FiscalCorrectionDecisionResolver $resolver = null, int $status = 409): void
    {
        Assert::throws(
            SifException::class,
            fn () => ($resolver ?? $this->resolver())->resolve(
                $db,
                self::DEC_UUID,
                self::F_UUID,
                $this->input()
            ),
            $status
        );
    }

    public function testAcceptsUnchangedFiscalSourceAndActivePolicy(): void
    {
        $value = $this->resolver()->resolve($this->fixture(), self::DEC_UUID, self::F_UUID, $this->input());
        Assert::same('R1', $value['invoice_type']);
        Assert::same('AMOUNT_DECREASE', $value['reason_code']);
        Assert::same(64, strlen($value['source_fingerprint']));
    }

    public function testStrictResolverRequiresExpectedPolicyVersion(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => new FiscalCorrectionDecisionResolver(
                new FiscalCorrectionDecisionRepository(),
                new FiscalCorrectionDecisionGuard(),
                null,
                null,
                'TEST',
                true
            )
        );
    }

    public function testStrictResolverRequiresExpectedEnvironment(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => new FiscalCorrectionDecisionResolver(
                new FiscalCorrectionDecisionRepository(),
                new FiscalCorrectionDecisionGuard(),
                null,
                self::POLICY,
                null,
                true
            )
        );
    }

    public function testRejectsApprovalWithoutSourceFingerprint(): void
    {
        $db = $this->fixture();
        $changeset = $this->changeset($db);
        unset($changeset['source_fingerprint']);
        $this->saveChangeset($db, $changeset);
        $this->reject($db);
    }

    public function testRejectsOriginalChangedAfterApproval(): void
    {
        $db = $this->fixture();
        $db->invoice['BILLING_NOM_RAO'] = 'Alterada';
        $this->reject($db);
    }

    public function testRejectsFiscalRecordHashChanged(): void
    {
        $db = $this->fixture();
        $db->record['HASH_FACT'] = str_repeat('b', 64);
        $this->reject($db);
    }

    public function testRejectsDifferentEnvironment(): void
    {
        $db = $this->fixture();
        $db->event['SOURCE_ENVIRONMENT'] = 'PRODUCTION';
        $this->reject($db);
    }

    public function testRejectsStaleFiscalPolicy(): void
    {
        $this->reject($this->fixture(), $this->resolver('DEC-AEAT-CORR-2026-10-09'));
    }

    public function testRejectsCorrectionPayloadMutation(): void
    {
        $db = $this->fixture();
        Assert::throws(
            SifException::class,
            fn () => $this->resolver()->resolve(
                $db,
                self::DEC_UUID,
                self::F_UUID,
                ['mode' => 'DIFERENCIES', 'amount' => '-100.00']
            ),
            409
        );
    }

    public function testRejectsUnsupportedR5ForOrdinaryF1(): void
    {
        $db = $this->fixture();
        $changeset = $this->changeset($db);
        $changeset['classification']['invoice_type'] = 'R5';
        $this->saveChangeset($db, $changeset);
        // The current main compatibility validator classifies R5/F1 as 422.
        $this->reject($db, null, 422);
    }

    public function testRejectsDecisionForAnotherInvoice(): void
    {
        $db = $this->fixture();
        $db->event['RESOURCE_ID'] = 'other-invoice';
        $this->reject($db);
    }

    public function testRejectsNonApprovalAuditEvent(): void
    {
        $db = $this->fixture();
        $db->event['ACTION'] = 'RECTIFICATION_PREVIEW';
        $this->reject($db);
    }

    public function testRejectsMissingFiscalRecord(): void
    {
        $db = $this->fixture();
        $db->record = null;
        $this->reject($db);
    }

    public function testRejectsMissingOriginalInvoice(): void
    {
        $db = $this->fixture();
        $db->invoice = null;
        $this->reject($db);
    }
}

final class Uc005ResolverFakePdo extends PDO
{
    public function __construct(
        public ?array $invoice,
        public ?array $record,
        public array $event
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM sif_audit_event')) {
            return new Uc005ResolverFakeStatement($this->event);
        }
        if (str_contains($query, 'FROM factura_registres')) {
            return new Uc005ResolverFakeStatement($this->record);
        }
        if (str_contains($query, 'FROM factura ')) {
            return new Uc005ResolverFakeStatement($this->invoice);
        }
        throw new \RuntimeException('Unexpected UC-074 SQL: ' . $query);
    }
}

final class Uc005ResolverFakeStatement extends PDOStatement
{
    public function __construct(private mixed $result)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->result ?? false;
    }
}
