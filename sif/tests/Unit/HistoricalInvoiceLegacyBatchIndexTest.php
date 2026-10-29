<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\HistoricalInvoiceLegacyBatchIndex;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoiceLegacyBatchIndexTest
{
    public function testClassifiesGeneratedInvoiceOnlyForFurtherDocumentReview(): void
    {
        $result = $this->inspect([$this->invoice()], [$this->link()]);
        Assert::same(true, $result['read_only']);
        Assert::same(false, $result['ready_for_import']);
        Assert::same(1, $result['invoice_rows']);
        Assert::same(1, $result['relation_rows']);
        Assert::same('READY_FOR_DOCUMENT_REVIEW', $result['items'][0]['status']);
        Assert::same(false, $result['items'][0]['eligible_for_import']);
        Assert::same([54], $result['items'][0]['relation_ids']);
        Assert::same([], $result['orphan_relation_ids']);
        Assert::same(1, $result['status_counts']['READY_FOR_DOCUMENT_REVIEW']);
    }

    public function testQuarantinesVerifactuUnissuedAndUnknownStatuses(): void
    {
        $map = [
            'verifactu' => 'POSSIBLE_VERIFACTU_REVIEW',
            'no_generada' => 'NOT_GENERATED_REVIEW',
            'unexpected' => 'UNKNOWN_RELATION_STATUS',
        ];
        foreach ($map as $value => $status) {
            $link = $this->link();
            $link['ESTAT'] = $value;
            $result = $this->inspect([$this->invoice()], [$link]);
            Assert::same($status, $result['items'][0]['status']);
            Assert::same(false, $result['items'][0]['eligible_for_import']);
        }
    }

    public function testDetectsMissingOrOrphanRelations(): void
    {
        $result = $this->inspect([$this->invoice()], []);
        Assert::same('NO_MATCHING_RELATIONS', $result['items'][0]['status']);

        $link = $this->link();
        $link['ENTITAT'] = 'OTHER';
        $result = $this->inspect([$this->invoice()], [$link]);
        Assert::same('NO_MATCHING_RELATIONS', $result['items'][0]['status']);
        Assert::same([54], $result['orphan_relation_ids']);
    }

    public function testDetectsMismatchedGroupAndDuplicateRelationIds(): void
    {
        $link = $this->link();
        $link['FACTURA_RELACIONADA'] = 800;
        $result = $this->inspect([$this->invoice()], [$link]);
        Assert::same('GROUP_MISMATCH', $result['items'][0]['status']);

        $result = $this->inspect([$this->invoice()], [$this->link(), $this->link()]);
        Assert::same('DUPLICATE_OR_INVALID_RELATION_ID', $result['items'][0]['status']);
    }

    public function testDetectsGlobalFiscalNumberCollisionDespiteDifferentPadding(): void
    {
        $other = $this->invoice();
        $other['id'] = 9124;
        $other['entitat'] = 'Prsm';
        $other['num'] = 'A2024/123';
        $other['factura_relacionada'] = 701;
        $otherLink = $this->link();
        $otherLink['ID'] = 55;
        $otherLink['ENTITAT'] = 'Prsm';
        $otherLink['FACTURA_RELACIONADA'] = 701;
        $result = $this->inspect([$this->invoice(), $other], [$this->link(), $otherLink]);
        Assert::same('GLOBAL_NUMBER_COLLISION', $result['items'][0]['status']);
        Assert::same('GLOBAL_NUMBER_COLLISION', $result['items'][1]['status']);
    }

    public function testDetectsDuplicateLegacyIdAndDuplicateDocumentIdentity(): void
    {
        $result = $this->inspect([$this->invoice(), $this->invoice()], [$this->link()]);
        Assert::same('DUPLICATE_LEGACY_ID', $result['items'][0]['status']);

        $other = $this->invoice();
        $other['id'] = 9124;
        $result = $this->inspect([$this->invoice(), $other], [$this->link()]);
        Assert::same('DUPLICATE_DOCUMENT_IDENTITY', $result['items'][0]['status']);
    }

    public function testRejectsInvalidFiscalNumberAndComponentMismatch(): void
    {
        $inv = $this->invoice();
        $inv['num'] = 'A2024/x';
        $result = $this->inspect([$inv], [$this->link()]);
        Assert::same('INVALID_DOCUMENT_NUMBER', $result['items'][0]['status']);

        $inv = $this->invoice();
        $inv['num'] = 'A2024/124';
        $result = $this->inspect([$inv], [$this->link()]);
        Assert::same('NUMBER_COMPONENT_MISMATCH', $result['items'][0]['status']);
    }

    public function testRectificationsRemainBlockedEvenWhenGenerated(): void
    {
        $inv = $this->invoice();
        $inv['tipus'] = 'R';
        $inv['num'] = 'R2024/000123';
        $link = $this->link();
        $link['TIPUS'] = 'R';
        $result = $this->inspect([$inv], [$link]);
        Assert::same('RECTIFICATION_LINKAGE_REVIEW', $result['items'][0]['status']);
    }

    public function testDoesNotExposePersonalFieldsInBatchIndex(): void
    {
        $inv = $this->invoice();
        $inv['cif'] = '00000000X';
        $inv['rao'] = 'Sensitive Recipient Example';
        $link = $this->link();
        $link['OBS'] = 'Sensitive Note';
        $result = $this->inspect([$inv], [$link]);
        $json = json_encode($result);
        Assert::same(false, str_contains((string) $json, '00000000X'));
        Assert::same(false, str_contains((string) $json, 'Sensitive Recipient Example'));
        Assert::same(false, str_contains((string) $json, 'Sensitive Note'));
    }

    public function testQuarantinesOutOfRangeLegacySequenceAndIdentifiers(): void
    {
        $invoice = $this->invoice();
        $invoice['num'] = 'A2024/2147483648';
        $result = $this->inspect([$invoice], [$this->link()]);
        Assert::same('INVALID_DOCUMENT_NUMBER', $result['items'][0]['status']);

        $invoice = $this->invoice();
        $invoice['id'] = 2147483648;
        $result = $this->inspect([$invoice], [$this->link()]);
        Assert::same('INCOMPLETE_SOURCE_IDENTITY', $result['items'][0]['status']);

        $invoice = $this->invoice();
        $invoice['ordre'] = 2147483648;
        $result = $this->inspect([$invoice], [$this->link()]);
        Assert::same('INCOMPLETE_SOURCE_IDENTITY', $result['items'][0]['status']);
    }

    private function inspect(array $invoices, array $links): array
    {
        return (new HistoricalInvoiceLegacyBatchIndex())->inspect($invoices, $links);
    }

    private function invoice(): array
    {
        return [
            'id' => 9123,
            'tipus' => 'A',
            'any' => 2024,
            'ordre' => 123,
            'entitat' => 'Asso',
            'num' => 'A2024/000123',
            'factura_relacionada' => 700,
        ];
    }

    private function link(): array
    {
        return [
            'ID' => 54,
            'TIPUS' => 'A',
            'ANY' => 2024,
            'ORDRE' => 123,
            'ENTITAT' => 'Asso',
            'FACTURA_RELACIONADA' => 700,
            'ESTAT' => 'generada',
        ];
    }
}
