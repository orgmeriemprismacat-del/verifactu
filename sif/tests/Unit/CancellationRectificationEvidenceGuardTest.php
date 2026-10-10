<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CancellationRectificationEvidenceGuard;
use Prisma\Sif\Tests\Support\Assert;

final class CancellationRectificationEvidenceGuardTest
{
    public function testAcceptsMatchingApprovedRectification(): void
    {
        (new CancellationRectificationEvidenceGuard())->assertApproved(
            $this->event(),
            'source-invoice',
            $this->invoice(),
            'DIFERENCIES'
        );
        Assert::same('R1', $this->invoice()['TIPUS_FACTURA']);
    }

    public function testRejectsNoEffectEventInsteadOfRectificationApproval(): void
    {
        $event = $this->event(['decision' => 'NO_FISCAL_EFFECT']);
        Assert::throws(SifException::class, static fn () =>
            (new CancellationRectificationEvidenceGuard())->assertApproved(
                $event, 'source-invoice', $this->invoice(), 'DIFERENCIES'
            ), 409);
    }

    public function testRejectsWrongOriginTypeOrMode(): void
    {
        $invalid = [
            [$this->event(), 'other-invoice', $this->invoice(), 'DIFERENCIES'],
            [$this->event(), 'source-invoice', array_replace($this->invoice(), ['TIPUS_FACTURA' => 'R4']), 'DIFERENCIES'],
            [$this->event(), 'source-invoice', $this->invoice(), 'SUBSTITUCIO'],
            [$this->event(), 'source-invoice', array_replace($this->invoice(), ['TIPUS_SERIE' => 'A']), 'DIFERENCIES'],
            [$this->event(), 'source-invoice', array_replace($this->invoice(), ['TIPUS_FACTURA' => 'R5']), 'DIFERENCIES'],
        ];
        foreach ($invalid as [$event, $uuid, $invoice, $mode]) {
            Assert::throws(SifException::class, static fn () =>
                (new CancellationRectificationEvidenceGuard())->assertApproved(
                    $event, $uuid, $invoice, $mode
                ), 409);
        }
    }

    public function testRejectsMissingImmutableClassificationEvidence(): void
    {
        $event = $this->event();
        $event['CHANGESET_JSON'] = json_encode([
            'classification' => [
                'decision' => 'RECTIFICATION',
                'source_uc' => 'UC-74',
                'reason_code' => 'AMOUNT_DECREASE',
                'policy_version' => '2026-10',
                'invoice_type' => 'R1',
                'rectification_mode' => 'DIFERENCIES',
            ],
        ], JSON_THROW_ON_ERROR);
        Assert::throws(SifException::class, static fn () =>
            (new CancellationRectificationEvidenceGuard())->assertApproved(
                $event, 'source-invoice', $this->invoice(), 'DIFERENCIES'
            ), 409);
    }

    private function event(array $overrides = []): array
    {
        $classification = array_replace([
            'decision' => 'RECTIFICATION',
            'source_uc' => 'UC-74',
            'reason_code' => 'AMOUNT_DECREASE',
            'policy_version' => '2026-10',
            'invoice_type' => 'R1',
            'rectification_mode' => 'DIFERENCIES',
        ], $overrides);
        return [
            'ACTION' => 'FISCAL_CORRECTION_CLASSIFIED',
            'RESULT' => 'SUCCEEDED',
            'RESOURCE_TYPE' => 'FACTURA',
            'RESOURCE_ID' => 'source-invoice',
            'CHANGESET_JSON' => json_encode([
                'classification' => $classification,
                'source_fingerprint' => 'source-fingerprint',
            ], JSON_THROW_ON_ERROR),
        ];
    }

    private function invoice(): array
    {
        return ['TIPUS_FACTURA' => 'R1', 'TIPUS_SERIE' => 'R'];
    }
}
