<?php
declare(strict_types=1);

/** Exact browser projection; reject newly added sensitive SIF fields. */
final class LegacyPaymentRecoveryPublicView
{
    private const COUNTS = [
        'enrollments','pack_entries','legacy_invoice_refs',
        'unexpected_legacy_statuses','sif_intents','sif_notifications',
        'validated_signed_notifications','sif_invoice_relations',
        'sif_payment_transactions','sif_callback_jobs','sif_before_payment_claims',
        'sif_enrollment_fund_movements','sif_enrollment_cancellation_cases'
    ];
    private const REASONS = [
        'V1_URL_NOT_AUTHORIZATION','BILLING_CONFIRMATION_REQUIRED',
        'SIF_RECONCILIATION_REQUIRED','MULTIPLE_ENROLLMENTS',
        'LEGACY_STATUS_REVIEW','CALLBACK_SIGNATURE_REVIEW',
        'EXISTING_FISCAL_OR_PAYMENT_EVIDENCE','ENROLLMENT_LIFECYCLE_REVIEW'
    ];
    public static function filter(array $data): array
    {
        $keys = array_keys($data);
        $expected = [
            'ok','status','payment_authorized','billing_confirmed',
            'may_create_intent','idpag','evidence','reason_codes'
        ];
        sort($keys); sort($expected);
        if ($keys !== $expected || $data['ok'] !== true
            || $data['status'] !== 'REVIEW_REQUIRED'
            || $data['payment_authorized'] !== false
            || $data['billing_confirmed'] !== false
            || $data['may_create_intent'] !== false
            || !is_int($data['idpag']) || $data['idpag'] < 1
            || $data['idpag'] > 2147483647) {
            throw new RuntimeException('Unsafe V1 recovery response', 502);
        }
        $stats = $data['evidence'];
        if (!is_array($stats)) throw new RuntimeException('Missing V1 evidence', 502);
        $actual = array_keys($stats); $wanted = self::COUNTS;
        sort($actual); sort($wanted);
        if ($actual !== $wanted) throw new RuntimeException('Unapproved V1 evidence keys', 502);
        foreach ($stats as $value) {
            if (!is_int($value) || $value < 0 || $value > 1000000) {
                throw new RuntimeException('Invalid V1 evidence count', 502);
            }
        }
        $reasons = $data['reason_codes'];
        if (!is_array($reasons) || !array_is_list($reasons)
            || count($reasons) < 3 || count($reasons) > count(self::REASONS)) {
            throw new RuntimeException('Invalid V1 reasons', 502);
        }
        $seenReasons = [];
        foreach ($reasons as $reason) {
            if (!is_string($reason) || !in_array($reason, self::REASONS, true)
                || isset($seenReasons[$reason])) {
                throw new RuntimeException('Unapproved or duplicated V1 reason', 502);
            }
            $seenReasons[$reason] = true;
        }
        foreach (array_slice(self::REASONS, 0, 3) as $mandatory) {
            if (!in_array($mandatory, $reasons, true)) {
                throw new RuntimeException('Missing mandatory V1 review reason', 502);
            }
        }
        return [
            'ok'=>true,'status'=>'REVIEW_REQUIRED',
            'payment_authorized'=>false,'billing_confirmed'=>false,
            'may_create_intent'=>false,
            'evidence'=>$stats,'reason_codes'=>$reasons,
        ];
    }
}
