<?php
declare(strict_types=1);
// UC088 / UC1764: execute the exact PHP view boundary and both actual hidden
// field fragments, without loading the checkout (no DB, OTP, SMTP, HTTP or TPV).
$root = dirname(__DIR__, 2);
$relative = 'pagina_confirmar_facturacio_receptor.php';
$web = file_get_contents($root.'/web/public/'.$relative);
$pay = file_get_contents($root.'/sif/private/checkout-release/'.$relative);
$manifest = json_decode(file_get_contents($root.'/sif/private/checkout-release/release-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$gateway = file_get_contents($root.'/sif/public/pay-web.php');
$client = file_get_contents($root.'/web/app/inc/SifRecipientPaymentIntentClient.php');
$cases = 0;
function check(bool $valid, string $label): void {
    global $cases;
    if (!$valid) throw new LogicException($label);
    ++$cases;
}
check($web === $pay, 'WEB/PAY template parity');
$record = array_values(array_filter($manifest['files'], static fn($f) => $f['path'] === $relative));
check(count($record) === 1 && hash('sha256', $pay) === $record[0]['sha256'], 'Exactly one current private release hash');
$start = strpos($pay, '// The PAY gateway has revalidated this proof');
$end = strpos($pay, '$errorMessage = null;', $start);
check($start !== false && $end !== false && $end > $start, 'Actual template boundary exists');
$boundary = substr($pay, $start, $end - $start);
$pattern = '~<\?php if \(\$freshAuthorization !== null\): \?>\s*<input type="hidden" name="fresh_authorization" value="<\?= \$escape\(\$freshAuthorization\) \?>">\s*<\?php endif; \?>~';
check(preg_match_all($pattern, $pay, $fields) === 2, 'Exactly two protected proof fields');
foreach (['recipient-billing-entry-form', 'recipient-billing-final-form'] as $form) {
    $pos = strpos($pay, 'id="'.$form.'"');
    $formEnd = strpos($pay, '</form>', $pos);
    check($pos !== false && $formEnd !== false && preg_match($pattern, substr($pay, $pos, $formEnd - $pos)) === 1, 'Proof in '.$form);
}
check(str_contains($pay, 'name="recipient_edit" value="1"'), 'Edit uses the same final form and proof');
$proof = str_repeat('a', 64);
$access = static fn(string $source, int $idpag): array => ['source'=>'PAY_ACCESS_FRESH_ENROLLMENT','source_type'=>$source,'idpag'=>$idpag];
$run = static function(string $sourceType, array $post, mixed $verified, mixed $verifiedGate) use ($boundary, $fields): array {
    $_POST = $post;
    $GLOBALS['prisma_payment_verified_payer'] = $verified;
    $GLOBALS['prisma_grouped_payment_otp_verified'] = $verifiedGate;
    $escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    // These fragments are trusted versioned source from the two actual forms,
    // never POST or external input. Test only; production does not use eval.
    eval($boundary);
    $rendered = [];
    foreach ($fields[0] as $fragment) {
        ob_start();
        try { eval('?>'.$fragment); $rendered[] = trim((string)ob_get_contents()); }
        finally { ob_end_clean(); }
    }
    return $rendered;
};
$expected = '<input type="hidden" name="fresh_authorization" value="'.$proof.'">';
foreach (['PACK','GRUP'] as $source) {
    $post = ['idPag'=>'3000069','fresh_authorization'=>$proof];
    $verified = $access($source, 3000069);
    foreach ([$post, $post+['billing_csrf'=>str_repeat('b', 64),'recipient_confirm'=>'1'],
        $post+['billing_csrf'=>str_repeat('b',64),'recipient_edit'=>'1']] as $phase) {
        check($run($source,$phase,$verified,true) === [$expected,$expected], $source.' valid fresh proof on entry/review/edit');
    }
    foreach ([
        ['ordinary OTP', $post, ['source'=>'PAY_ACCESS_OTP','source_type'=>$source,'idpag'=>3000069],true],
        ['no verification', $post, $verified,false],
        ['nonboolean verification', $post, $verified,'1'],
        ['no payer', $post,null,true],
        ['wrong source', $post,$access($source === 'PACK' ? 'GRUP' : 'PACK',3000069),true],
        ['wrong IDPAG', $post,$access($source,3000070),true],
        ['not integer server IDPAG', $post,array_replace($verified,['idpag'=>'3000069']),true],
        ['missing IDPAG', ['fresh_authorization'=>$proof],$verified,true],
        ['array IDPAG', array_replace($post,['idPag'=>['3000069']]),$verified,true],
        ['noncanonical IDPAG', array_replace($post,['idPag'=>'03000069']),$verified,true],
        ['missing proof', ['idPag'=>'3000069'],$verified,true],
        ['array proof', array_replace($post,['fresh_authorization'=>[$proof]]),$verified,true],
        ['malformed proof', array_replace($post,['fresh_authorization'=>strtoupper($proof)]),$verified,true],
        ['short proof', array_replace($post,['fresh_authorization'=>substr($proof,1)]),$verified,true],
    ] as [$label,$input,$payer,$gate]) {
        check($run($source,$input,$payer,$gate) === ['',''], $source.' rejects '.$label);
    }
}
check($run('CURS',['idPag'=>'3000069','fresh_authorization'=>$proof],$access('CURS',3000069),true) === ['',''], 'No unrelated source admitted');
check(str_contains($gateway, '$fresh->authorizeCheckout(')
    && str_contains($gateway, '$service->verifiedPayer($token)')
    && str_contains($gateway, "['source_type'] !== \$source")
    && str_contains($gateway, "\$GLOBALS['prisma_grouped_payment_otp_verified'] = true;"), 'Gateway still owns signed fresh or ordinary OTP authority');
check(str_contains($client, "['grouped_payment_access']") && str_contains($client, "['payment_access']"), 'SIF internal scope/intent proof retained');
echo "UC088 PACK/GRUP fresh billing handoff: $cases PASS (PHP fragments; no DB/HTTP/TPV).\n";
