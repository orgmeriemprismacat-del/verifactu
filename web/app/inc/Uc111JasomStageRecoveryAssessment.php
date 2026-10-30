<?php
declare(strict_types=1);

/**
 * UC-111: operator-only interpretation of #1018 PAY recovery lookup.
 * Never acknowledges, resubmits, edits a queue, or grants promotional value.
 */
final class Uc111JasomStageRecoveryAssessment
{
    public static function classify(array $recovery, string $webStatus, ?string $webAck): string
    {
        if (!self::keys($recovery,['found','ack_eligible','manual_review'],['operation'])
            || !in_array($webStatus, ['PENDING','PROCESSING','ACKNOWLEDGED','REVIEW_REQUIRED','FAILED'], true)
            || !is_bool($recovery['found'] ?? null)
            || !is_bool($recovery['ack_eligible'] ?? null)
            || !is_bool($recovery['manual_review'] ?? null)) {
            throw new RuntimeException('UC111_RECOVERY_UNTRUSTED');
        }
        $found=$recovery['found'];
        $eligible=$recovery['ack_eligible'];
        $manual=$recovery['manual_review'];
        $hasOperation=array_key_exists('operation',$recovery);
        if (!$found || !$eligible || $manual) {
            if ($eligible || !$manual || $hasOperation) {
                throw new RuntimeException('UC111_RECOVERY_UNTRUSTED');
            }
            return $found ? 'PAY_ADVANCED_MANUAL_REVIEW' : 'PAY_ABSENT_MANUAL_REVIEW';
        }
        if (!$hasOperation || !is_array($recovery['operation'])) {
            throw new RuntimeException('UC111_RECOVERY_UNTRUSTED');
        }
        $op=$recovery['operation'];
        if (!self::keys($op,['uuid_operation','uuid_validation','status','idempotency_reused'])
            || ($op['status']??null)!=='PENDING_VALIDATION'
            || ($op['idempotency_reused']??null)!==true
            || !self::uuid($op['uuid_operation']??null)
            || !self::uuid($op['uuid_validation']??null)) {
            throw new RuntimeException('UC111_RECOVERY_UNTRUSTED');
        }
        if ($webStatus==='ACKNOWLEDGED') {
            if ($webAck===null || !self::uuid($webAck)
                || !hash_equals($op['uuid_operation'],$webAck)) {
                return 'WEB_PAY_ACK_CONFLICT_MANUAL_REVIEW';
            }
            return 'ALREADY_ACKNOWLEDGED_NO_ACTION';
        }
        if ($webAck!==null) {
            return 'WEB_PAY_ACK_CONFLICT_MANUAL_REVIEW';
        }
        // A PAY operation can exist without WEB's ACK. Even when confirmed,
        // an operator must validate source/context and the history of claims.
        return 'PAY_FOUND_WEB_UNCERTAIN_MANUAL_REVIEW';
    }

    private static function keys(array $row,array $required,array $optional=[]): bool
    {
        foreach($required as $key) if(!array_key_exists($key,$row)) return false;
        foreach(array_keys($row) as $key) if(!in_array($key,$required,true) && !in_array($key,$optional,true)) return false;
        return true;
    }

    private static function uuid(mixed $id): bool
    {
        return is_string($id)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$id)===1;
    }
}
