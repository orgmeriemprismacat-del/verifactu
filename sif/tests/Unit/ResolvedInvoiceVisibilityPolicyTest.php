<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class ResolvedInvoiceVisibilityPolicyTest
{
    public function testMissingServerResolvedScopeFailsClosed(): void
    {
        $policy = new ResolvedInvoiceVisibilityPolicy();
        $invoice = ['UUID_FACTURA' => 'invoice-a'];

        Assert::same(false, $policy->canView([], $invoice, []));
    }

    public function testSpecificUuidScopeAllowsOnlyDeclaredInvoice(): void
    {
        $policy = new ResolvedInvoiceVisibilityPolicy();
        $actor = [
            'invoice_scope' => [
                'invoices' => [
                    'invoice-a' => 'FULL',
                ],
            ],
        ];

        Assert::same(true, $policy->canView($actor, ['UUID_FACTURA' => 'invoice-a'], []));
        Assert::same(false, $policy->canView($actor, ['UUID_FACTURA' => 'invoice-b'], []));
    }

    public function testMinimalProjectionRemovesFiscalDetailsAndDocuments(): void
    {
        $policy = new ResolvedInvoiceVisibilityPolicy();
        $actor = [
            'invoice_scope' => [
                'invoices' => [
                    'invoice-a' => 'MINIMAL',
                ],
            ],
        ];
        $view = [
            'ok' => true,
            'invoice' => [
                'uuid_factura' => 'invoice-a',
                'num_visible' => 'A2026/000001',
                'tipus_factura' => 'F1',
                'data_emissio' => '2026-09-29 10:00:00',
                'estat_factura' => 'ISSUED',
                'estat_cobrament' => 'PENDING',
                'estat_aeat' => 'PENDING',
                'billing' => ['nif' => '12345678Z'],
                'totals' => ['total' => '120.00'],
            ],
            'lines' => [['concept' => 'private']],
            'relations' => [['SOURCE_ID' => 10]],
            'payments' => [['UUID_PAYMENT' => 'p1']],
            'documents' => [['ID' => 1]],
        ];

        $result = $policy->project($actor, $view);

        Assert::same('invoice-a', $result['invoice']['uuid_factura']);
        Assert::same(false, array_key_exists('billing', $result['invoice']));
        Assert::same(false, array_key_exists('totals', $result['invoice']));
        Assert::same([], $result['lines']);
        Assert::same([], $result['relations']);
        Assert::same([], $result['payments']);
        Assert::same([], $result['documents']);
    }

    public function testAllScopeCanUseFullProjectionForTrustedInternalAdapter(): void
    {
        $policy = new ResolvedInvoiceVisibilityPolicy();
        $actor = [
            'invoice_scope' => [
                'all' => true,
                'projection' => 'FULL',
            ],
        ];
        $view = [
            'ok' => true,
            'invoice' => [
                'uuid_factura' => 'invoice-a',
                'billing' => ['nif' => '12345678Z'],
            ],
        ];

        Assert::same(true, $policy->canView($actor, ['UUID_FACTURA' => 'invoice-a'], []));
        Assert::same($view, $policy->project($actor, $view));
    }
    public function testFullProjectionStripsSensitiveDiscountReasonButKeepsFiscalAmounts(): void
    {
        $policy = new ResolvedInvoiceVisibilityPolicy();
        $actor = ['invoice_scope' => ['all' => true, 'projection' => 'FULL']];
        $view = [
            'ok' => true,
            'invoice' => ['uuid_factura' => 'invoice-a'],
            'lines' => [
                [
                    'CONCEPTE' => 'Descompte aplicat',
                    'DESC_TEXT_VISIBLE' => 'Descompte aplicat',
                    'DESC_MOTIU_INTERN' => 'Justificació estrictament privada',
                    'discount_internal_reason' => 'Altres dades privades',
                    'internal_reason' => 'Alias privat',
                    'TOTAL' => '-10.00',
                ],
                ['CONCEPTE' => 'Curs', 'TOTAL' => '100.00'],
            ],
        ];

        $result = $policy->project($actor, $view);

        Assert::same(false, array_key_exists('DESC_MOTIU_INTERN', $result['lines'][0]));
        Assert::same(false, array_key_exists('discount_internal_reason', $result['lines'][0]));
        Assert::same(false, array_key_exists('internal_reason', $result['lines'][0]));
        Assert::same('Descompte aplicat', $result['lines'][0]['DESC_TEXT_VISIBLE']);
        Assert::same('-10.00', $result['lines'][0]['TOTAL']);
        Assert::same('100.00', $result['lines'][1]['TOTAL']);
        Assert::same('Justificació estrictament privada', $view['lines'][0]['DESC_MOTIU_INTERN']);
    }

    public function testPerInvoiceFullProjectionRedactsCaseVariantWithoutLosingLineMetadata(): void
    {
        $policy = new ResolvedInvoiceVisibilityPolicy();
        $actor = ['invoice_scope' => ['invoices' => ['invoice-a' => 'FULL']]];
        $view = [
            'ok' => true,
            'invoice' => ['uuid_factura' => 'invoice-a'],
            'lines' => [
                [
                    'desc_motiu_intern' => 'No divulgable',
                    'DISCOUNT_INTERNAL_REASON' => 'No divulgable tampoc',
                    'DESC_IMPORT' => '7.50',
                    'CONCEPTE' => 'Descompte aplicat',
                ],
            ],
            'relations' => [['SOURCE_ID' => 7]],
        ];

        $result = $policy->project($actor, $view);

        Assert::same(false, array_key_exists('desc_motiu_intern', $result['lines'][0]));
        Assert::same(false, array_key_exists('DISCOUNT_INTERNAL_REASON', $result['lines'][0]));
        Assert::same('7.50', $result['lines'][0]['DESC_IMPORT']);
        Assert::same('Descompte aplicat', $result['lines'][0]['CONCEPTE']);
        Assert::same([['SOURCE_ID' => 7]], $result['relations']);
    }
    public function testFullProjectionRemovesNestedProtectedMetadata(): void
    {
        $policy = new ResolvedInvoiceVisibilityPolicy();
        $actor = ['invoice_scope' => ['all' => true, 'projection' => 'FULL']];
        $view = [
            'ok' => true,
            'invoice' => [
                'uuid_factura' => 'invoice-a',
                'internal_reason' => 'PRIVATE_A',
                'total' => '90.00',
            ],
            'lines' => [[
                'DESC_MOTIU_INTERN' => 'PRIVATE_B',
                'DESC_TEXT_VISIBLE' => 'Descompte aplicat',
                'TOTAL' => '-10.00',
            ]],
            'rectifications' => [[
                'DISCOUNT_INTERNAL_REASON' => 'PRIVATE_C',
                'MOTIU' => 'Correccio autoritzada',
            ]],
            'fiscal_record' => [
                'discount_evidence_storage_ref' => 'private/path',
                'ESTAT_AEAT' => 'PENDING',
            ],
            'documents' => [[
                'Sensitive_Evidence_Ref' => 'private-uuid',
                'ID' => 99,
            ]],
        ];
        $out = $policy->project($actor, $view);
        Assert::same(false, array_key_exists('internal_reason', $out['invoice']));
        Assert::same(false, array_key_exists('DESC_MOTIU_INTERN', $out['lines'][0]));
        Assert::same(false, array_key_exists('DISCOUNT_INTERNAL_REASON', $out['rectifications'][0]));
        Assert::same(false, array_key_exists('discount_evidence_storage_ref', $out['fiscal_record']));
        Assert::same(false, array_key_exists('Sensitive_Evidence_Ref', $out['documents'][0]));
        Assert::same('90.00', $out['invoice']['total']);
        Assert::same('Descompte aplicat', $out['lines'][0]['DESC_TEXT_VISIBLE']);
        Assert::same('-10.00', $out['lines'][0]['TOTAL']);
        Assert::same('PRIVATE_B', $view['lines'][0]['DESC_MOTIU_INTERN']);
    }

}
