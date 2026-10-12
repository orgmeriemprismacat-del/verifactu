<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/LegacyPaymentRecoveryPublicView.php';
$stats = array_fill_keys([
    'enrollments','pack_entries','legacy_invoice_refs','unexpected_legacy_statuses',
    'sif_intents','sif_notifications','validated_signed_notifications',
    'sif_invoice_relations','sif_payment_transactions','sif_callback_jobs',
    'sif_before_payment_claims','sif_enrollment_fund_movements','sif_enrollment_cancellation_cases'
],0);
$reasons = ['V1_URL_NOT_AUTHORIZATION','BILLING_CONFIRMATION_REQUIRED',
            'SIF_RECONCILIATION_REQUIRED'];
$valid=['ok'=>true,'status'=>'REVIEW_REQUIRED','payment_authorized'=>false,
        'billing_confirmed'=>false,'may_create_intent'=>false,'idpag'=>41,
        'evidence'=>$stats,'reason_codes'=>$reasons];
$good=LegacyPaymentRecoveryPublicView::filter($valid);
if ($good['payment_authorized'] !== false || count($good['evidence']) !== 13) exit(1);
if (array_key_exists('idpag', $good)) { fwrite(STDERR, 'Internal IDPAG leaked to browser'.PHP_EOL); exit(1); }

$bad=[
    array_merge($valid,['dni'=>'SECRET']),
    array_merge($valid,['billing_nif'=>'PRIVATE']),
    array_replace($valid,['payment_authorized'=>true]),
    array_replace($valid,['status'=>'READY']),
    array_replace($valid,['idpag'=>'41']),
    array_replace($valid,['evidence'=>array_merge($stats,['email'=>'PRIVATE'])]),
    array_replace($valid,['evidence'=>array_replace($stats,['enrollments'=>-1])]),
    array_replace($valid,['reason_codes'=>['V1_URL_NOT_AUTHORIZATION']]),
    array_replace($valid,['reason_codes'=>array_merge($reasons,['OTHER'])]),
    array_replace($valid,['reason_codes'=>array_merge($reasons,[$reasons[0]])]),
    array_replace($valid,['reason_codes'=>[$reasons[0],[], $reasons[1], $reasons[2]]]),
    array_replace($valid,['reason_codes'=>[$reasons[0],null, $reasons[1], $reasons[2]]]),
    array_replace($valid,['reason_codes'=>[0=>$reasons[0],2=>$reasons[1],3=>$reasons[2]]]),
    array_replace($valid,['evidence'=>array_replace($stats,['enrollments'=>1.0])]),
    array_replace($valid,['evidence'=>array_replace($stats,['enrollments'=>1000001])]),
    array_replace($valid,['idpag'=>2147483648]),
];
foreach($bad as $index=>$value) {
    try { LegacyPaymentRecoveryPublicView::filter($value); }
    catch(RuntimeException $e) { continue; }
    fwrite(STDERR, "Unsafe browser response accepted: $index\n");
    exit(1);
}
echo "PASS: V1 response privacy allowlist, no payment authorization (pure PHP)\n";
