<?php
declare(strict_types=1);

/**
 * Per-session once-only terminal first-F1/CHARGE dispatch fence. The review
 * UUID is only a lookup hint; the SIF independently verifies reviewed funds
 * and immutable fiscal approval before it can create money or a document.
 */
final class Uc023FirstManualSettlementSessionJournal
{
    private const KEY = 'uc023_first_manual_settlement_v1';

    public static function reserve(
        array &$session, string $actorId, string $reviewUuid
    ): void {
        if (!is_string($actorId) || $actorId === ''
            || trim($actorId) !== $actorId || strlen($actorId) > 120
            || !is_string($reviewUuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
                $reviewUuid) !== 1) {
            throw new InvalidArgumentException('UC023 original review identity invalid',422);
        }
        $hash = hash('sha256', $actorId . "\n" . strtolower($reviewUuid));
        $rows = $session[self::KEY] ?? [];
        if (!is_array($rows) || count($rows)>64) {
            throw new RuntimeException('UC023 settlement session journal corrupt',409);
        }
        if (isset($rows[$hash])) {
            throw new RuntimeException('La primera F1 pot estar confirmada; concilia el SIF, no repeteixis',409);
        }
        $rows[$hash]=[
            'review_hash'=>hash('sha256',strtolower($reviewUuid)),
            'status'=>'DISPATCH_UNCONFIRMED',
            'created_at'=>time()
        ];
        $session[self::KEY]=$rows;
    }
}
