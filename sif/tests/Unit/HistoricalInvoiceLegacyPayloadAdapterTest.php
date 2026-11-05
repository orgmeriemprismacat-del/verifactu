<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceLegacyPayloadAdapter;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoiceLegacyPayloadAdapterTest
{
    public function testPreparesHistoricalPayloadWithNoInventedPaymentsOrEnrollments(): void
    {
        $proposal = $this->adapter()->prepare($this->invoice(), $this->links(), $this->evidence());
        $payload = $proposal['payload'];

        Assert::same(true, $proposal['read_only']);
        Assert::same('HISTORICAL', $payload['invoice_status']);
        Assert::same('NO_VERIFACTU', $payload['aeat_status']);
        Assert::same('MIGRACIO', $payload['source_channel']);
        Assert::same('UNKNOWN', $payload['payment_status']);
        Assert::same(1, $payload['legacy_e_fact']);
        Assert::same(0, $payload['emesa_abans_cobrament']);
        Assert::same('HISTORIC|LEGACY:ASSO:9123', $payload['idempotency_key']);
        Assert::same(1, count($payload['relations']));
        Assert::same('HISTORIC_WEB_FACTURES', $payload['relations'][0]['source_type']);
        Assert::same(9123, $payload['relations'][0]['source_id']);
        Assert::same(0, $payload['relations'][0]['visible_alumne']);
        Assert::same(0, $proposal['source']['explicit_inscription_count']);
        Assert::same(true, $proposal['source']['document_custody_pending']);
        Assert::same(false, $proposal['source']['document_evidence_supplied']);
        Assert::same([54], $proposal['source']['legacy_relation_ids']);
    }

    public function testRejectsNonGeneratedAndPotentialVerifactuRelations(): void
    {
        foreach (['no_generada', 'verifactu', 'unexpected'] as $state) {
            $links = $this->links();
            $links[0]['ESTAT'] = $state;
            Assert::throws(
                SifException::class,
                fn (): array => $this->adapter()->prepare($this->invoice(), $links, $this->evidence()),
                422
            );
        }

        // A second contradictory link blocks the whole invoice.
        $links = $this->links();
        $links[] = array_merge($links[0], ['ID' => 55, 'ESTAT' => 'verifactu']);
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $links, $this->evidence()),
            422
        );
    }

    public function testRejectsMissingOrAmbiguousOriginalDocumentRelation(): void
    {
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), [], $this->evidence()),
            422
        );
        foreach ([
            ['ANY' => 2023],
            ['ENTITAT' => 'Alt'],
            ['FACTURA_RELACIONADA' => 701],
        ] as $change) {
            $links = $this->links();
            $links[0] = array_replace($links[0], $change);
            Assert::throws(
                SifException::class,
                fn (): array => $this->adapter()->prepare($this->invoice(), $links, $this->evidence()),
                422
            );
        }
        $links = $this->links();
        $links[] = $links[0];
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $links, $this->evidence()),
            422
        );
    }

    public function testRejectsUnverifiedTaxTypeFiscalTotalsAndTiming(): void
    {
        foreach (['non_verifactu_verified', 'original_invoice_verified', 'fiscal_details_verified'] as $flag) {
            $evidence = $this->evidence();
            $evidence[$flag] = false;
            Assert::throws(
                SifException::class,
                fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
                422
            );
        }

        $evidence = $this->evidence();
        unset($evidence['emesa_abans_cobrament']);
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
            422
        );

        $evidence = $this->evidence();
        $evidence['fiscal_type'] = '';
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
            422
        );

        $evidence = $this->evidence();
        $evidence['totals']['total'] = '99.99';
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
            422
        );
    }

    public function testRequiresReviewActorAndDocumentedEvidenceReference(): void
    {
        foreach (['reviewer_id', 'review_reference'] as $missingField) {
            $evidence = $this->evidence();
            unset($evidence[$missingField]);
            Assert::throws(
                SifException::class,
                fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
                422
            );
        }

        $proposal = $this->adapter()->prepare($this->invoice(), $this->links(), $this->evidence());
        Assert::same('uc011-reviewer-test', $proposal['payload']['created_by']);
        Assert::same('HUMAN', $proposal['payload']['actor_type']);
        Assert::same(
            hash('sha256', 'TEST-LEGACY-9123-EVIDENCE'),
            $proposal['source']['review_reference_sha256']
        );
    }

    public function testRequiresVerifiedIssuerAndRecipientIdentityMapping(): void
    {
        $evidence = $this->evidence();
        $evidence['issuer_mapping_verified'] = false;
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
            422
        );

        $evidence = $this->evidence();
        $evidence['issuer_legacy_entity'] = 'OTHER';
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
            422
        );

        $evidence = $this->evidence();
        $evidence['billing']['nif'] = '87654321X';
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
            422
        );
    }

    public function testNeverDeducesInscriptionOriginsFromGroupMembership(): void
    {
        $evidence = $this->evidence();
        $evidence['verified_inscription_ids'] = [8123];
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
            422
        );

        $evidence['per_document_inscriptions_verified'] = true;
        $proposal = $this->adapter()->prepare($this->invoice(), $this->links(), $evidence);
        Assert::same(2, count($proposal['payload']['relations']));
        Assert::same('INSCRIPCIO', $proposal['payload']['relations'][1]['source_type']);
        Assert::same(8123, $proposal['payload']['relations'][1]['source_id']);
        Assert::same(0, $proposal['payload']['relations'][1]['visible_alumne']);
    }

    public function testBeforePaymentRequiresExplicitVerifiedInscriptionOrigins(): void
    {
        $evidence = $this->evidence();
        $evidence['emesa_abans_cobrament'] = 1;
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), $this->links(), $evidence),
            422
        );

        $evidence['verified_inscription_ids'] = [8123];
        $evidence['per_document_inscriptions_verified'] = true;
        $proposal = $this->adapter()->prepare($this->invoice(), $this->links(), $evidence);
        Assert::same(1, $proposal['payload']['emesa_abans_cobrament']);
        Assert::same(1, $proposal['source']['explicit_inscription_count']);
    }

    public function testMultipleLinksWithinOneGroupAreAllowedWithoutInventingStudents(): void
    {
        $links = $this->links();
        $links[] = array_merge($links[0], ['ID' => 55]);
        $proposal = $this->adapter()->prepare($this->invoice(), $links, $this->evidence());
        Assert::same([54, 55], $proposal['source']['legacy_relation_ids']);
        Assert::same(1, count($proposal['payload']['relations']));
        Assert::same(0, $proposal['source']['explicit_inscription_count']);
    }

    public function testHistoricalRectificationRequiresReviewedFiscalSubtype(): void
    {
        $invoice = $this->invoice();
        $invoice['tipus'] = 'R';
        $invoice['num'] = 'R2024/000123';
        $links = $this->links();
        $links[0]['TIPUS'] = 'R';

        $evidence = $this->evidence();
        $evidence['fiscal_type'] = 'F1';
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($invoice, $links, $evidence),
            422
        );

        $evidence['fiscal_type'] = 'R4';
        $error = Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($invoice, $links, $evidence),
            422
        );
        Assert::stringContainsString('reviewed original', $error->getMessage());
    }

    public function testHistoricalRWithReviewedOriginalModeBuildsTheCorrectPayload(): void
    {
        $invoice = $this->invoice();
        $invoice['tipus'] = 'R';
        $invoice['num'] = 'R2024/000123';
        $links = $this->links();
        $links[0]['TIPUS'] = 'R';
        $review = $this->evidence();
        $review['fiscal_type'] = 'R4';
        $review['rectification'] = [
            'original_link_verified' => true,
            'mode_verified' => true,
            'reason_verified' => true,
            'original_legacy_id' => 9122,
            'original_uuid_factura' => '11111111-2222-3333-4444-555555555555',
            'original_num_visible' => 'A2024/000122',
            'mode' => 'DIFERENCIES',
            'reason' => 'RETORN_PARCIAL',
            'review_reference' => 'UC011-REVIEW-SYNTHETIC-9123',
        ];
        $payload = $this->adapter()->prepare($invoice, $links, $review)['payload'];
        Assert::same('R4', $payload['type']);
        Assert::same(9122, $payload['rectification']['original_legacy_id']);
        Assert::same('DIFERENCIES', $payload['rectification']['mode']);
        Assert::same('RETORN_PARCIAL', $payload['rectification']['reason']);
        Assert::same('UNKNOWN', $payload['payment_status']);
    }

    public function testHistoricalSourcePaymentDateIsNotAPaymentConfirmation(): void
    {
        $invoice = $this->invoice();
        $invoice['data_pagament'] = '2024-03-16 13:25:00';
        $payload = $this->adapter()->prepare($invoice, $this->links(), $this->evidence())['payload'];
        Assert::same('2024-03-16 13:25:00', $payload['payment_date']);
        Assert::same('UNKNOWN', $payload['payment_status']);

        $invoice['data_pagament'] = '0000-00-00 00:00:00';
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($invoice, $this->links(), $this->evidence()),
            422
        );
    }

    public function testEmptyLegacyFactsRelsRequiresIndependentVerifiedOrigin(): void
    {
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($this->invoice(), [], $this->evidence()),
            422
        );
        $evidence = $this->evidence();
        $evidence['legacy_relation_absence_verified'] = true;
        $evidence['independent_document_source_reviewed'] = true;
        $evidence['source_dump_sha256'] = str_repeat('a', 64);
        $proposal = $this->adapter()->prepare($this->invoice(), [], $evidence);
        Assert::same([], $proposal['source']['legacy_relation_ids']);
        Assert::same(1, count($proposal['payload']['relations']));
        Assert::same('UNKNOWN', $proposal['payload']['payment_status']);
    }

    public function testOriginalDocumentEvidenceIsNotFalselyArchivedByFiscalImporter(): void
    {
        $evidence = $this->evidence();
        $evidence['document'] = [
            'type' => 'PDF',
            'path' => '/old-private/path/not-proven.pdf',
            'hash' => str_repeat('a', 64),
            'status' => 'ARCHIVED',
        ];
        $proposal = $this->adapter()->prepare($this->invoice(), $this->links(), $evidence);
        Assert::same(true, $proposal['source']['document_custody_pending']);
        Assert::same(true, $proposal['source']['document_evidence_supplied']);
        Assert::same(false, array_key_exists('document', $proposal['payload']));
        Assert::same('HISTORICAL', $proposal['payload']['invoice_status']);
        Assert::same('UNKNOWN', $proposal['payload']['payment_status']);
    }

    public function testInvalidOriginalDocumentEvidenceIsRejected(): void
    {
        $evidence = $this->evidence();
        $evidence['document'] = 'not-a-document';
        Assert::throws(SifException::class, function () use ($evidence): void {
            $this->adapter()->prepare($this->invoice(), $this->links(), $evidence);
        }, 422);
    }

    public function testRejectsLegacyAndReviewedMoneyThatCannotFitSifDecimalPrecision(): void
    {
        foreach (['100.001', '100.004', '10000000000.00',
            '999999999999999999999.00', '1e2'] as $invalid) {
            $invoice = $this->invoice();
            $invoice['import'] = $invalid;
            Assert::throws(SifException::class, function () use ($invoice): void {
                $this->adapter()->prepare($invoice, $this->links(), $this->evidence());
            }, 422);
        }
        $evidence = $this->evidence();
        $evidence['totals']['total'] = '10000000000.00';
        Assert::throws(SifException::class, function () use ($evidence): void {
            $this->adapter()->prepare($this->invoice(), $this->links(), $evidence);
        }, 422);
    }

    public function testRejectsInvoiceNumberMismatchAndLegacyElectronicUncertainty(): void
    {
        $invoice = $this->invoice();
        $invoice['ordre'] = 122;
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($invoice, $this->links(), $this->evidence()),
            422
        );

        $invoice = $this->invoice();
        $invoice['E_FACT'] = null;
        Assert::throws(
            SifException::class,
            fn (): array => $this->adapter()->prepare($invoice, $this->links(), $this->evidence()),
            422
        );
    }

    private function adapter(): HistoricalInvoiceLegacyPayloadAdapter
    {
        return new HistoricalInvoiceLegacyPayloadAdapter();
    }

    private function invoice(): array
    {
        return [
            'id' => 9123,
            'num' => 'A2024/000123',
            'tipus' => 'A',
            'any' => 2024,
            'ordre' => 123,
            'entitat' => 'Asso',
            'factura_relacionada' => 700,
            'data' => '2024-03-15 10:00:00',
            'import' => '100.00',
            'cif' => '12345678Z',
            'E_FACT' => 1,
        ];
    }

    private function links(): array
    {
        return [[
            'ID' => 54,
            'TIPUS' => 'A',
            'ANY' => 2024,
            'ORDRE' => 123,
            'ENTITAT' => 'Asso',
            'FACTURA_RELACIONADA' => 700,
            'ESTAT' => 'generada',
        ]];
    }

    private function evidence(): array
    {
        return [
            'original_invoice_verified' => true,
            'non_verifactu_verified' => true,
            'fiscal_details_verified' => true,
            'reviewer_id' => 'uc011-reviewer-test',
            'review_reference' => 'TEST-LEGACY-9123-EVIDENCE',
            'issuer_mapping_verified' => true,
            'issuer_legacy_entity' => 'Asso',
            'emesa_abans_cobrament' => 0,
            'fiscal_type' => 'F1',
            'issuer' => ['nif' => 'G12345678', 'name' => 'Emissor test'],
            'billing' => ['name' => 'Client Historic', 'nif' => '12345678Z', 'country' => 'ES'],
            'totals' => [
                'import_base' => '100.00',
                'discount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
            ],
            'lines' => [[
                'concept' => 'Factura històrica validada',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
            ]],
        ];
    }
}
