<?php
declare(strict_types=1);

// Static composition only, no full PHP suites or database/SMTP side-effects.
// Explicitly not a release authorization or an executed HTTP integration test.
if (PHP_SAPI !== 'cli') exit(2);
$repo=dirname(__DIR__,2);
$read=static function (string $path) use ($repo): string {
    $file=$repo.'/'.$path;
    if (!is_file($file) || is_link($file)) {
        throw new RuntimeException('Missing/unsafe UC023 source '.$path);
    }
    return (string) file_get_contents($file);
};
$pay=$read('sif/public/api/payments/uc023-fiscal-approval.php');
$intra=$read('intranet/app/ajax/alumnes/uc023FiscalApproval.php');
$writer=$read('sif/src/Service/Uc023FiscalApprovalRecorder.php');
$proposal=$read('sif/src/Service/Uc023FiscalApprovalProposal.php');
$journal=$read('intranet/Uc023FiscalApprovalSessionJournal.php');
$js=$read('intranet/js/uc023-fiscal-approval.js');
$gate=$read('sif/src/Service/ManualFirstFractionTrustedReceiptGate.php');
$manifest=json_decode($read('sif/config/pay-domain-deployment.json'),true,512,JSON_THROW_ON_ERROR);
$pay503=strpos($pay,'http_response_code(503);');
$payRequire=strpos($pay,"require dirname(__DIR__,3) . '/src/autoload.php';");
$intra503=strpos($intra,'http_response_code(503);');
$intraRequire=strpos($intra, 'require_once $root.' . "'/Uc002PaymentAccess.php';");
$checks=[
    'PAY fiscal endpoint remains 503 before any HMAC/DB' =>
        $pay503!==false && $payRequire!==false && $pay503<$payRequire,
    'INTRANET fiscal endpoint remains 503 before session/WEB' =>
        $intra503!==false && $intraRequire!==false && $intra503<$intraRequire,
    'Intranet authenticates editor/CSRF and reads WEB IDPAG'=>
        str_contains($intra,'Uc002PaymentAccess::open(true)')
        && str_contains($intra,'IntranetMutationCsrf::assertValid')
        && str_contains($intra,'LegacyInvoiceMutationAuthorization::assertSameOrigin')
        && str_contains($intra,'Uc023WebEnrollmentIdpagReader'),
    'SIF uses independent WEB/INTRANET sources and tax snapshot'=>
        str_contains($proposal,'LegacyCourseSnapshotRepository')
        && str_contains($proposal,'InvoiceBeforePaymentBillingPartyRepository')
        && str_contains($proposal,"'TAX_SNAPSHOT_JSON'")
        && str_contains($proposal,"'LIVA_20_UNO_9'"),
    'SIF confirmation checks exact preview hash before insert'=>
        str_contains($writer,'hash_equals($digest, $expectedFingerprint)')
        && str_contains($writer,'INSERT INTO uc023_fiscal_approval')
        && str_contains($writer,"'CONFIRM_UC023_FISCAL_RECEIVER'"),
    'Fiscal approval and audit share owned transaction'=>
        str_contains($writer,'$sif->beginTransaction()')
        && str_contains($writer,'SifAuditEventRepository')
        && str_contains($writer,'$sif->commit()'),
    'First F1 requires separate locked persisted fiscal approval'=>
        str_contains($gate,'Uc023FrozenFiscalApprovalRepository')
        && str_contains($gate,'assertApprovedLocked($sif, $scope, $receipt, $fiscal)'),
    'Session prevents second request on ambiguous fiscal ACK'=>
        str_contains($journal,'DISPATCH_UNCONFIRMED')
        && str_contains($journal,'Fiscal approval pending SIF reconciliation')
        && str_contains($intra,'session_write_close()'),
    'UI separately previews and explicitly confirms without money'=>
        str_contains($js,"action:'PREVIEW'")
        && str_contains($js,"action:'CONFIRM'")
        && str_contains($js,'dispatchUncertain=true;')
        && !str_contains($js,'registerPayment(')
        && !str_contains($js,'issueInvoice('),
    'PAY manifest includes all three fiscal approval sources'=>
        is_array($manifest['sifFiles']??null)
        && count($manifest['sifFiles'])===count(array_unique($manifest['sifFiles']))
        && in_array('public/api/payments/uc023-fiscal-approval.php',$manifest['sifFiles'],true)
        && in_array('src/Service/Uc023FiscalApprovalProposal.php',$manifest['sifFiles'],true)
        && in_array('src/Service/Uc023FiscalApprovalRecorder.php',$manifest['sifFiles'],true)
];
foreach ($checks as $label=>$ok) {
    if (!$ok) {fwrite(STDERR,'FAIL '.$label.PHP_EOL);exit(1);}
    echo 'STAGED '.$label.PHP_EOL;
}
echo count($checks).' source checks described (not executed MySQL/HTTP/PHP suites)'.PHP_EOL;
