<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CancellationNoFiscalEffectEvidenceGuard;
use Prisma\Sif\Tests\Support\Assert;

final class CancellationNoFiscalEffectEvidenceGuardTest
{
    public function testRejectsUc74RectificationEventMisrepresentedAsNoFiscalEffect(): void
    {
        $event = $this->approvedEvent();
        $event['CHANGESET_JSON'] = json_encode([
            'classification' => [
                'decision' => 'RECTIFICATION',
                'source_uc' => 'UC-74',
                'reason_code' => 'AMOUNT_DECREASE',
                'policy_version' => '2026-10',
                'invoice_type' => 'R1',
                'rectification_mode' => 'DIFERENCIES',
            ],
            'source_fingerprint' => 'unchanged-original-fingerprint',
        ], JSON_THROW_ON_ERROR);
        Assert::throws(SifException::class, static function () use ($event): void {
            (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved($event, 'original-uuid');
        }, 409);
    }

    public function testRejectsEmptyMalformedOrWrongInvoiceEvidence(): void
    {
        foreach ([
            null,
            ['ACTION' => 'FISCAL_CORRECTION_CLASSIFIED'],
            array_replace($this->approvedEvent(), ['RESOURCE_ID' => 'other-uuid']),
            array_replace($this->approvedEvent(), ['CHANGESET_JSON' => '{broken']),
        ] as $event) {
            Assert::throws(SifException::class, static function () use ($event): void {
                (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved($event, 'original-uuid');
            }, 409);
        }
    }

    public function testRejectsNoEffectClassificationWithoutProvenanceOrWithRectificationFields(): void
    {
        $event = $this->approvedEvent();
        foreach ([
            ['source_fingerprint' => ''],
            ['classification' => ['decision' => 'NO_FISCAL_EFFECT']],
            ['classification' => ['decision' => 'RECTIFICATION']],
            ['classification' => [
                'decision' => 'NO_FISCAL_EFFECT',
                'source_uc' => 'UC-74',
                'reason_code' => 'NO_PRICE_OR_SERVICE_CHANGE',
                'policy_version' => '2026-10',
                'invoice_type' => 'R1',
            ]],
        ] as $override) {
            $valid = $this->validChangeset();
            $event['CHANGESET_JSON'] = json_encode(array_replace($valid, $override), JSON_THROW_ON_ERROR);
            Assert::throws(SifException::class, static function () use ($event): void {
                (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved($event, 'original-uuid');
            }, 409);
        }
    }

    public function testAcceptsOnlyExplicitSourceBoundNonFiscalDecision(): void
    {
        $event = $this->approvedEvent();
        (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved($event, 'original-uuid');
        Assert::same('FISCAL_CORRECTION_CLASSIFIED', $event['ACTION']);
    }

    private function validChangeset(): array
    {
        return [
            'classification' => [
                'decision' => 'NO_FISCAL_EFFECT',
                'source_uc' => 'UC-74',
                'reason_code' => 'NO_PRICE_OR_SERVICE_CHANGE',
                'policy_version' => '2026-10',
            ],
            'source_fingerprint' => 'original-fingerprint',
        ];
    }

    private function approvedEvent(): array
    {
        return [
            'ACTION' => 'FISCAL_CORRECTION_CLASSIFIED',
            'RESULT' => 'SUCCEEDED',
            'RESOURCE_TYPE' => 'FACTURA',
            'RESOURCE_ID' => 'original-uuid',
            'CHANGESET_JSON' => json_encode($this->validChangeset(), JSON_THROW_ON_ERROR),
        ];
    }
}
