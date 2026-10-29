<?php
declare(strict_types=1);

/**
 * Per-session UC-023 review-dispatch journal. Generates server-side command
 * UUID before the first remote HMAC call, never trusts a browser command ID.
 * Unknown ACK is a permanent hold pending SIF reconciliation, not retry.
 */
final class Uc023BankReviewSessionJournal
{
    private const SESSION_KEY = 'uc023_manual_bank_review_commands_v1';
    private const MAX_ROWS = 64;

    public static function reserve(array &$session, string $actorId, array $identity): string
    {
        if ($actorId === '' || trim($actorId) !== $actorId
            || strlen($actorId) > 120
            || !isset($identity['uuid_operation'], $identity['inscription_id'],
                $identity['idpag'], $identity['amount'], $identity['reference'],
                $identity['bank'], $identity['movement_date'])
            || !is_string($identity['uuid_operation'])
            || !is_int($identity['inscription_id'])
            || !is_int($identity['idpag'])) {
            throw new InvalidArgumentException('UC023 bank review identity missing', 422);
        }
        $canonical = [
            'actor_id'=>$actorId,
            'uuid_operation'=>$identity['uuid_operation'],
            'id_insc'=>$identity['inscription_id'],
            'idpag'=>$identity['idpag'],
            'amount'=>$identity['amount'],
            'reference'=>$identity['reference'],
            'bank'=>$identity['bank'],
            'movement_date'=>$identity['movement_date'],
        ];
        $json = json_encode($canonical,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $hash = hash('sha256',$json);
        $rows = $session[self::SESSION_KEY] ?? [];
        if (!is_array($rows)) {
            throw new RuntimeException('UC023 session journal inconsistent', 409);
        }
        if (isset($rows[$hash])) {
            // Even identical replay cannot prove whether the SIF committed.
            throw new RuntimeException('Revisió bancària anterior pendent de conciliació; no repetir',409);
        }
        if (count($rows) >= self::MAX_ROWS) {
            throw new RuntimeException('UC023 session has unresolved bank reviews', 409);
        }
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        $uuid = substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4)
            .'-'.substr($hex,16,4).'-'.substr($hex,20,12);
        $rows[$hash] = [
            'command_id'=>$uuid,
            'created_at'=>time(),
            'state'=>'DISPATCH_UNCONFIRMED',
        ];
        $session[self::SESSION_KEY] = $rows;
        return $uuid;
    }
}
