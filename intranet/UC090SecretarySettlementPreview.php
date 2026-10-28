<?php

declare(strict_types=1);

/** Internal staff confirmation of an invitation, never a payer's financial choice. */
final class UC090SecretarySettlementPreview
{
    public static function safeResult(array $result, string $case, string $invoice, string $action): array
    {
        $preview = $action === 'settlement-preview';
        if (!in_array($action, ['settlement-preview','open-choice'], true)
            || ($result['case_id'] ?? null) !== $case || ($result['invoice_uuid'] ?? null) !== $invoice
            || ($result['customer_consent_verified'] ?? null) !== false
            || ($result['financial_effect_authorized'] ?? null) !== false
            || ($result['notification_dispatched_by_this_call'] ?? null) !== false
            || !self::sha($result['reconciliation_fingerprint'] ?? null)) {
            throw new RuntimeException('UC090_SETTLEMENT_ACK_INVALID', 503);
        }
        foreach (['available_surplus_cents','remaining_debt_cents','paid_cents','after_net_cents'] as $field) {
            if (!is_int($result[$field] ?? null) || $result[$field] < 0 || $result[$field] > 999999999999) {
                throw new RuntimeException('UC090_SETTLEMENT_AMOUNT_INVALID', 503);
            }
        }
        if (!is_bool($result['choice_case_exists'] ?? null)
            || ($result['choice_case_exists'] && !in_array($result['choice_status'] ?? null,
                ['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'], true))
            || (!$result['choice_case_exists'] && ($result['choice_status'] ?? null) !== null)) {
            throw new RuntimeException('UC090_EXISTING_CHOICE_STATE_INVALID', 503);
        }
        $positive = $result['available_surplus_cents'] > 0;
        $status = $result['status'] ?? null;
        if ($result['available_surplus_cents'] !== max(0, $result['paid_cents'] - $result['after_net_cents'])
            || $result['remaining_debt_cents'] !== max(0, $result['after_net_cents'] - $result['paid_cents'])
            || (!$positive && $result['choice_case_exists'])
            || (!$preview && $positive && (!$result['choice_case_exists'] || $result['choice_status'] !== $status))
            || (!$positive && $status !== 'FISCAL_CORRECTION_RECORDED_NO_SURPLUS')
            || ($positive && $preview && $status !== 'SURPLUS_VERIFIED_CHOICE_PREVIEW')
            || ($positive && !$preview && !in_array($status, ['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'], true))
            || ($result['choice_case_opened'] ?? null) !== ($positive && !$preview)
            || ($result['notification_queued'] ?? null) !== ($positive && !$preview)) {
            throw new RuntimeException('UC090_SETTLEMENT_STATE_INVALID', 503);
        }
        if ($positive && !$preview && (!is_bool($result['reused'] ?? null)
            || !in_array($result['notification_status'] ?? null, ['PENDING','SENDING','SENT','REVIEW_REQUIRED'], true))) {
            throw new RuntimeException('UC090_SETTLEMENT_OPEN_ACK_INVALID', 503);
        }
        return [
            'status'=>$status,'available_surplus_cents'=>$result['available_surplus_cents'],
            'remaining_debt_cents'=>$result['remaining_debt_cents'],
            'paid_cents'=>$result['paid_cents'],'after_net_cents'=>$result['after_net_cents'],
            'choice_case_opened'=>$result['choice_case_opened'],
            'choice_case_exists'=>$result['choice_case_exists'],'choice_status'=>$result['choice_status'] ?? null,
            'notification_queued'=>$result['notification_queued'],
            'notification_status'=>$result['notification_status'] ?? null,
            'reused'=>$result['reused'] ?? false,
            'customer_consent_verified'=>false,'financial_effect_authorized'=>false,
            'notification_dispatched_by_this_call'=>false,
        ];
    }

    public static function remember(array &$session, string $sourceHash, array $result, int $now): void
    {
        if (!self::sha($sourceHash) || !self::sha($result['reconciliation_fingerprint'] ?? null) || $now < 1) {
            throw new RuntimeException('UC090_SETTLEMENT_PREVIEW_INVALID', 503);
        }
        // Caller already validated safeResult() for this exact case and action.
        if (($result['status'] ?? null) !== 'SURPLUS_VERIFIED_CHOICE_PREVIEW'
            || ($result['choice_status'] ?? null) === 'CHOICE_RECORDED_PENDING_SETTLEMENT'
            || !is_int($result['available_surplus_cents'] ?? null) || $result['available_surplus_cents'] < 1) {
            unset($session['uc090_settlement_displayed_preview']);
            return;
        }
        $session['uc090_settlement_displayed_preview'] = [
            'source_hash'=>$sourceHash,'at'=>$now,'fingerprint'=>$result['reconciliation_fingerprint'],
        ];
    }

    public static function proofForOpen(array $session, string $sourceHash, mixed $confirmed, int $now): string
    {
        $saved = $session['uc090_settlement_displayed_preview'] ?? null;
        if ($confirmed !== '1' || !self::sha($sourceHash) || !is_array($saved)
            || ($saved['source_hash'] ?? null) !== $sourceHash || !is_int($saved['at'] ?? null)
            || $now < 1 || $saved['at'] < 1 || $saved['at'] > $now || $now - $saved['at'] > 1800
            || !self::sha($saved['fingerprint'] ?? null)) {
            throw new RuntimeException('UC090_DISPLAYED_SETTLEMENT_REQUIRED', 409);
        }
        return $saved['fingerprint'];
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value) === 1;
    }
}
