<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Approved UC004 policy for a future invoice-collection terminal.
 * Inputs are amounts attributable to the ORIGINAL link, not invoice total.
 * This pure contract does not authorize or mutate a payment link.
 * Monetary capacities and competing orders must be read under shared locks.
 */
final class InvoicePaymentLinkCoveragePolicy
{
    /** @return array{action:string,original_payable_cents:int,invoice_covered_cents:int} */
    public static function decide(
        int $originalPendingCents,
        int $invoiceCoveredOriginalCents,
        bool $replacementReady,
        bool $bankOutcomeUnresolved
    ): array {
        if ($originalPendingCents < 0 || $invoiceCoveredOriginalCents < 0
            || $invoiceCoveredOriginalCents > $originalPendingCents) {
            throw new \InvalidArgumentException('Invalid payment link coverage capacity');
        }
        // Entity-only USOC coverage contributes ZERO to the student's link.
        // Ordinary USOC affiliate discount is treated like any ordinary course.
        if ($invoiceCoveredOriginalCents === 0) {
            return ['action'=>$originalPendingCents===0?'NO_BALANCE':'KEEP',
                'original_payable_cents'=>$originalPendingCents,'invoice_covered_cents'=>0];
        }
        if ($bankOutcomeUnresolved || !$replacementReady) {
            // No mutation; the terminal must refuse competing orders until reviewed.
            return ['action'=>'REVIEW','original_payable_cents'=>0,
                'invoice_covered_cents'=>$invoiceCoveredOriginalCents];
        }
        $remainder=$originalPendingCents-$invoiceCoveredOriginalCents;
        return ['action'=>$remainder===0?'REVOKE':'RESTRICT',
            'original_payable_cents'=>$remainder,'invoice_covered_cents'=>$invoiceCoveredOriginalCents];
    }
}
