<?php
declare(strict_types=1);

// Static-only release fence; never invokes any fiscal writer/HTTP/MySQL.
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
$root=dirname(__DIR__);
$read=static function(string $rel)use($root):string {
    $p=$root.'/'.$rel;
    if (!is_file($p) || is_link($p)) throw new RuntimeException('Unsafe source '.$rel);
    return (string)file_get_contents($p);
};
$http=$read('public/api/payments/uc023-first-manual-settlement.php');
$service=$read('src/Service/Uc023FirstManualSettlementDispatcher.php');
$gate=$read('src/Service/ManualFirstFractionTrustedReceiptGate.php');
$issuer=$read('src/Service/ManualFirstFractionApprovedSettlement.php');
$manifest=json_decode($read('config/pay-domain-deployment.json'),true,512,JSON_THROW_ON_ERROR);
$proposal=$read('src/Service/Uc023FiscalApprovalProposal.php');
$atGate=strpos($http,"ManualLinkedRuntime::writeEnabled('UC023'");
$atAuth=strpos($http,'->authenticate(');
$atAdmission=strpos($http,'ManualLinkedRuntime::begin(');
$atDispatch=strpos($http,'->execute(');
$checks=[
 'endpoint checks explicit operation before HMAC and current workspace ACL before dispatch'=>
    $atGate!==false && $atAuth!==false && $atAdmission!==false && $atDispatch!==false
    && $atGate<$atAuth && $atAuth<$atAdmission && $atAdmission<$atDispatch,
 'only the canonical first and later workspace actions are accepted'=>
    str_contains($http,"['CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL']")
    && !str_contains($http,"'ISSUE_FIRST_MANUAL_F1'"),
 'separate fiscal and bank flags still OFF by default'=>
    str_contains($service,"getenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED') !== '1'")
    && str_contains($service,"getenv('SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED') !== '1'"),
 'review and fiscal rows loaded by ID without side effects'=>
    str_contains($service,'FROM manual_bank_human_review')
    && str_contains($service,'FROM uc023_fiscal_approval'),
 'fiscal PREVIEW denies unsupported SIF commercial/tax sources'=>
    str_contains($proposal,
        'Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation(')
    && str_contains($proposal,
        'UC023 commercial contract cannot be fiscally approved'),
 'approval hash is rechecked before settlement'=>
    str_contains($service,'Uc023FrozenFiscalApprovalRepository::digest($fiscal)')
    && str_contains($gate,'assertApprovedLocked($sif, $scope, $receipt, $fiscal)'),
 'human review audit remains locked by canonical reader'=>
    str_contains($issuer,'withConfiguredHumanReviewedSource')
    && str_contains($issuer,'ManualFirstFractionAtomicHandoff'),
 'single canonical first-F1 issuer invoked, no duplicate writer'=>
    str_contains($service,'(new ManualFirstFractionApprovedSettlement())->executeHumanReviewed(')
    && !str_contains($service,'createPayment(')
    && !str_contains($service,'createInvoiceGraph('),
 'postcommit uses existing WEB projector and never retries CHARGE'=>
    str_contains($service,'(new Uc023WebPaymentProjectionRuntime())->afterCommit(')
    && str_contains($service,"'status'=>'PENDING'")
    && str_contains($service,"'retry_payment'=>false")
    && str_contains($service,"'safe_to_repeat_settlement'=>false"),
 'UC047 versioned invoice summary precedes notice enqueue'=>
    str_contains($service,'(new Uc047PostcommitInvoiceSummaryRuntime())->afterCommit(')
    && strpos($service,'(new Uc047PostcommitInvoiceSummaryRuntime())->afterCommit(')
        < strpos($service,'(new Uc023PostcommitManualNoticeRuntime())->afterCommit(')
    && str_contains($service,"'web_summary_status'=>"),
 'postcommit notice is separate SMTP-free queue'=>
    str_contains($service,'(new Uc023PostcommitManualNoticeRuntime())->afterCommit(')
    && str_contains($service,"'smtp_attempted'=>false"),
 'PAY manifest has both new sources without duplication'=>
    is_array($manifest['sifFiles']??null)
    && count($manifest['sifFiles'])===count(array_unique($manifest['sifFiles']))
    && in_array('public/api/payments/uc023-first-manual-settlement.php',$manifest['sifFiles'],true)
    && in_array('src/Service/Uc023FirstManualSettlementDispatcher.php',$manifest['sifFiles'],true)
];
$failed=array_keys(array_filter($checks,static fn(bool $x):bool=>!$x));
echo json_encode([
 'uc'=>'UC-002/UC-023/UC-047/UC-058',
 'status'=>$failed===[]?'STAGED_GATE_STRUCTURALLY_PRESENT_NO_GO':'FAIL',
 'checks'=>$checks,'failed'=>$failed,
 'php_suite_executed'=>false,'mysql_tested'=>false,'http_tested'=>false,
 'aeat_tested'=>false,'smtp_tested'=>false,'release_authorized'=>false
],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed===[]?0:1);
