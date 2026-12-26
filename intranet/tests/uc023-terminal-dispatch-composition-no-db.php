<?php
declare(strict_types=1);

// Static source-only release fence. Never exercises HMAC/HTTP/MySQL/AEAT/SMTP.
if (PHP_SAPI !== 'cli') exit(2);
$root=dirname(__DIR__,2);
$read=static function(string $p)use($root):string {
    $file=$root.'/'.$p;
    if (!is_file($file)||is_link($file)) throw new RuntimeException('Missing/unsafe '.$p);
    return (string)file_get_contents($file);
};
$intra=$read('intranet/app/ajax/alumnes/uc023FirstManualSettlement.php');
$pay=$read('sif/public/api/payments/uc023-first-manual-settlement.php');
$client=$read('intranet/app/SifInternalApiClient.php');
$session=$read('intranet/app/Uc023FirstManualSettlementSessionJournal.php');
$page=$read('intranet/app/pages/alumnes-pagaments.php');
$js=$read('intranet/public/js/uc023-first-manual-settlement.js');
$checks=[
 'Intranet terminal hard-503 before session and money'=>
    strpos($intra,'http_response_code(503);')!==false
    && strpos($intra,'http_response_code(503);')<
        strpos($intra,"require_once \$root.'/app/Uc002PaymentAccess.php';"),
 'PAY terminal requires explicit operation, HMAC and live workspace ACL'=>
    strpos($pay,"ManualLinkedRuntime::writeEnabled('UC023'")!==false
    && strpos($pay,"ManualLinkedRuntime::writeEnabled('UC023'")<strpos($pay,'->authenticate(')
    && strpos($pay,'->authenticate(')<strpos($pay,'ManualLinkedRuntime::begin(')
    && strpos($pay,'ManualLinkedRuntime::begin(')<strpos($pay,'->execute('),
 'Intranet always checks editor role, CSRF and origin'=>
    str_contains($intra,'Uc002PaymentAccess::open(true)')
    && str_contains($intra,'IntranetMutationCsrf::assertValid')
    && str_contains($intra,'LegacyInvoiceMutationAuthorization::assertSameOrigin()'),
 'browser supplies only persisted review UUID'=>
    str_contains($js,"action:'ISSUE_FIRST_MANUAL_F1',uuid_review:review")
    && !str_contains($js,'registerPayment('),
 'HMAC envelope uses separate signed terminal path'=>
    str_contains($client,'settleUc023FirstManual')
    && str_contains($client,"'/api/payments/uc023-first-manual-settlement.php'"),
 'session preserves one original request before dispatch'=>
    str_contains($session,'DISPATCH_UNCONFIRMED')
    && strpos($intra,'Uc023FirstManualSettlementSessionJournal::reserve(')<
        strpos($intra,'session_write_close()')
    && strpos($intra,'session_write_close()')<
        strpos($intra,'->settleUc023FirstManual('),
 'ambiguous commit is never declared to have failed'=>
    str_contains($intra,"'payment_registered'=>\$attempted?null:false")
    && str_contains($intra,"'retry_payment'=>false")
    && str_contains($js,'attempted=true;'),
 'page gated and links only to canonical manual workspace'=>
    str_contains($page,'Uc002PaymentAccess::devEntryEnabled()')
    && strpos($page,'Uc002PaymentAccess::open(true)')<strpos($page,'Location: /facturacio/factures/crear-factura-manual/')
    && !str_contains($page,'uc023-first-manual-settlement.js'),
];
foreach ($checks as $name=>$ok) {
    if (!$ok) {fwrite(STDERR,'FAIL '.$name.PHP_EOL);exit(1);}
    echo 'STAGED '.$name.PHP_EOL;
}
echo count($checks).' static fences described; no native suites or acceptance'.PHP_EOL;
