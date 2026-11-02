<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/RedsysExactMoney.php');

/**
 * Bind the SIF GRUP intent to the exact paid-before ledger state.
 * DS_ORDER may be reused for the same state, but a later installment must
 * carry a different SOURCE_ID. Neither browser POST nor a prefix match is safe.
 */
final class RedsysGroupIntentSourceIdGuard
{
    public static function assertMatches(int $idpag, array $intent): void
    {
        $sourceId = $intent['source_id'] ?? null;
        $paidBefore = $intent['paid_before'] ?? null;
        if ($idpag <= 0 || !is_string($sourceId) || !is_string($paidBefore)) {
            throw new RuntimeException('GROUP_INTENT_CONTRACT_MISMATCH');
        }

        try {
            $paidBeforeCents = RedsysExactMoney::cents($paidBefore);
        } catch (RuntimeException $exception) {
            throw new RuntimeException('GROUP_INTENT_CONTRACT_MISMATCH', 0, $exception);
        }

        $expected = 'IDPAG:' . $idpag . '|PAID_BEFORE:' . $paidBeforeCents;
        if ($sourceId !== $expected) {
            throw new RuntimeException('GROUP_INTENT_CONTRACT_MISMATCH');
        }
    }
}
