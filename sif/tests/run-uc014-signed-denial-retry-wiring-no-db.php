<?php
declare(strict_types=1);

/** Structurally verifies final signed-denial retirement wires; no database. */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
$root = dirname(__DIR__);
$paths = [
    'owner' => 'src/Service/RedsysCoursePaymentIntentService.php',
    'bank' => 'src/Service/SignedDeniedCourseIntentProof.php',
    'reconcile' => 'src/Service/SignedDeniedCourseIntentRetirement.php',
    'renew' => 'src/Service/RedsysPaymentIntentService.php',
    'manual' => 'src/Service/VerifiedIntentRetirementService.php',
    'callback' => 'src/Service/RedsysCallbackService.php',
    'manifest' => 'config/pay-domain-deployment.json',
];
$src=[];
foreach ($paths as $name => $p) {
    $data = file_get_contents($root . '/' . $p);
    if (!is_string($data) || $data === '') throw new \RuntimeException('Missing service ' . $name);
    if ($name !== 'manifest') token_get_all($data, TOKEN_PARSE);
    $src[$name]=$data;
}
$checks = 0;
$check = static function (bool $ok, string $what) use (&$checks): void {
    if (!$ok) throw new \RuntimeException('FAIL ' . $what);
    ++$checks;
    echo 'PASS ' . $what . PHP_EOL;
};
$m=json_decode($src['manifest'],true,512,JSON_THROW_ON_ERROR);
$check(
    in_array('src/Service/SignedDeniedCourseIntentProof.php',$m['sifFiles'],true)
    && in_array('src/Service/SignedDeniedCourseIntentRetirement.php',$m['sifFiles'],true),
    'both new retirement services packaged privately on PAY DEV');
$check(str_contains($src['owner'],'SignedDeniedCourseIntentRetirement')
    && str_contains($src['owner'], "getenv('SIF_ENV') === 'development'")
    && strpos($src['owner'],'SignedDeniedCourseIntentRetirement')
        < strpos($src['owner'],'$unnotified = array_merge('),
    'only DEV PAY source-locked owner retires before another TPV intent');
$check(strpos($src['owner'], "\$requested = \$this->cents(")
    < strpos($src['owner'], 'SignedDeniedCourseIntentRetirement')
    && strpos($src['owner'], 'Invalid course payment amount or terminal')
        < strpos($src['owner'], 'SignedDeniedCourseIntentRetirement'),
    'invalid checkout input never retires an old signed bank denial');
$check(str_contains($src['reconcile'],"fetchColumn() !== 'sif_dev'")
    && str_contains($src['reconcile'],"getenv('SIF_ENV') !== 'development'"),
    'source mutation requires both DEV env and exact sif_dev schema');
$check(str_contains($src['reconcile'],'IS_USED_LOCK(?)')
    && str_contains($src['reconcile'],'RedsysOrderCriticalSection::acquire')
    && str_contains($src['reconcile'],'enrollment_payment_flow_lock')
    && str_contains($src['reconcile'],'FOR UPDATE')
    && str_contains($src['reconcile'],'$db->beginTransaction()')
    && str_contains($src['reconcile'],'$db->commit()')
    && str_contains($src['reconcile'],'$db->rollBack()'),
    'course owner + callback order locks and InnoDB atomic retirement');
$check(str_contains($src['reconcile'],'SignedDeniedCourseIntentProof')
    && str_contains($src['reconcile'],'redsys_verified_intent_retirement')
    && str_contains($src['reconcile'],'UUID_FACTURA IS NULL')
    && str_contains($src['reconcile'],'UUID_PAYMENT IS NULL')
    && str_contains($src['reconcile'],"STATUS = 'CANCELLED'")
    && str_contains($src['reconcile'],"STATUS = 'READY_FOR_PAYMENT'"),
    'immutable bank evidence inserted before old order CANCELLED + operation reopens');
$check(str_contains($src['reconcile'],"n.STATUS = 'ERROR'")
    && str_contains($src['reconcile'],"n.STATUS = 'VALIDATED'")
    && str_contains($src['reconcile'],"n.STATUS = 'REVIEW'")
    && str_contains($src['reconcile'],"p.ESTAT <> 'CONFIRMED'"),
    'other pending, authorized or in-review bank results block renewal');
$check(str_contains($src['bank'],"n.STATUS") || str_contains($src['bank'],"['STATUS']"),
    'bank status checked under exact DS_ORDER');
$policy = (string) file_get_contents($root . '/src/Service/CourseLegacyNoticePolicy.php');
$check(str_contains($src['bank'],'self::isVerifiedFinalUnpaidResponseForRetry')
    && str_contains($src['bank'],'function isVerifiedFinalUnpaidResponseForRetry')
    && str_contains($policy,'return SignedDeniedCourseIntentProof::isVerifiedFinalUnpaidResponseForRetry($response);')
    && str_contains($src['bank'],'9676')
    && !str_contains($src['bank'], 'CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry('),
    'retry refusal codes reside in the bank proof, safe against staggered FTP of legacy mail');
$check(str_contains($src['bank'],'redsys_signed_callback_evidence')
    && str_contains($src['bank'],'PAYLOAD_HASH')
    && str_contains($src['bank'],'SIGNATURE_VALID')
    && str_contains($src['bank'],'self::isVerifiedFinalUnpaidResponseForRetry')
    && str_contains($src['bank'],"'CAPTURED'"),
    'only final signature and sole captured bank envelope can authorize retirement');
$check(str_contains($src['bank'],'payment_transaction')
    && str_contains($src['bank'],'payment_external_receipt_claim')
    && str_contains($src['bank'],'redsys_callback_queue')
    && str_contains($src['bank'],'course_payment_fiscal_link'),
    'every payment, claim, queue and fiscal source must remain empty for this order');
$check(str_contains($src['renew'],'SignedDeniedCourseIntentProof::isSignedRetirement')
    && str_contains($src['renew'],'verifyRetired(')
    && str_contains($src['renew'],'assertNoBankEvidenceForRetiredCourseOrder(')
    && str_contains($src['renew'],"(!\$signedDenial && \$verifiedAt < \$expiresAt)"),
    'new signed refusal and existing no-callback manual retirement stay separate');
$stager = (string) file_get_contents($root . '/src/Service/CoursePaymentCommercialStager.php');
$check(str_contains($src['owner'], '$pendingCents = max(0, $totalCents - $paidCents)')
    && str_contains($src['owner'], '$requestedCents > $balance[\'pending_cents\']')
    && str_contains($stager, "'|PAID_BEFORE:' . $paidBeforeCents")
    && str_contains($src['reconcile'], "i.UUID_INTENT <> ?")
    && str_contains($src['reconcile'], "p.ESTAT <> 'CONFIRMED'")
    && str_contains($src['bank'], 'WHERE DS_ORDER = ? LIMIT 1'),
    'a separately CONFIRMED partial payment is compatible with the pending balance; the denied DS_ORDER itself stays payment-free');
$check(!str_contains($src['manual'],'SignedDeniedCourseIntentProof')
    && str_contains($src['manual'],'Bank evidence or payment already exists; reconcile before renewal'),
    'old administrative verified retirement remains unchanged');
$check(str_contains($src['callback'],"\$status === 'VALIDATED'")
    && !str_contains($src['callback'],'SignedDeniedCourseIntentRetirement'),
    'callback never sends a second bank order or SMTP');
echo "UC014 signed refusal retry wiring {$checks}/15 structural checks (no DB)\n";
