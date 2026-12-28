<?php
declare(strict_types=1);
// No database connection, environment changes or business writes.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Cur010SummaryWriteScope;

function check(bool $truth, string $label): void {
    if (!$truth) { fwrite(STDERR,"FAIL $label\n"); exit(1); }
}
foreach ([null,'',0,'0'] as $raw) check(Cur010SummaryWriteScope::giftEnrollment($raw)===null,'unredeemed');
foreach ([1,'1',2147483647,'2147483647'] as $raw)
    check(Cur010SummaryWriteScope::giftEnrollment($raw)===(int)$raw,'redeemed');
foreach (['00','01','-1','1x','1.0',' 1',true,1.0,[],2147483648,'2147483648'] as $raw) {
    try { Cur010SummaryWriteScope::giftEnrollment($raw); check(false,'malformed accepted'); }
    catch (SifException $e) { check($e->getCode()===409,'malformed conflict'); }
}
$src=dirname(__DIR__).'/src/Service/';
$summary=file_get_contents($src.'LegacySummaryRecoveryService.php');
$verifier=file_get_contents($src.'LegacySyncPostCommitVerifier.php');
$gift=file_get_contents($src.'LegacyGiftUsageReconciler.php');
$final=file_get_contents($src.'FinalDebtClaimExecution.php');
$reminder=file_get_contents($src.'DebtClaimReminderSource.php');
$scope=file_get_contents($src.'Cur010SummaryWriteScope.php');
check(str_contains($summary,'Cur010SummaryWriteScope::run(')
    && str_contains($summary,"\$revision + ['projection_key' => \$key], \$checkpoint")
    && substr_count($verifier,'$checkpoint?->__invoke();')===3,'summary before and after commit');
check(str_contains($scope,"SELECT ID, USAT FROM regal") && str_contains($scope," FOR UPDATE")
    && str_contains($scope,'Cur010ProjectionScope::run('),'gift-only and linked edition scopes');
check(str_contains($gift,'Cur010ProjectionScope::run(') && str_contains($gift,'self::assertConsumed(')
    && str_contains($gift,'GiftRightTransferJournal::read(') && str_contains($gift,'enrollment_fund_movement'),'committed original gift');
check(str_contains($final,'Cur010ProjectionScope::run(') && str_contains($final,'finalEditionMembers(')
    && str_contains($final,'$editionCheckpoint();'),'independent FINAL family scope');
check(str_contains($reminder,'Cur010ProjectionScope::run(') && substr_count($reminder,'$this->editionCheckpoint?->__invoke();')===3,'independent reminder writer');
$root=dirname(__DIR__,2);
$release=json_decode(file_get_contents($root.'/sif/private/checkout-release/release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
foreach (['RegalCurs.php','PagamentRegalAutomatic.php'] as $file) {
    $web=file_get_contents($root.'/web/app/'.$file); $mirror=$root.'/sif/private/checkout-release/'.$file;
    check(str_contains($web,'TransitionalCourseLegacyGuard::permitsCheckout(')
        &&str_contains(file_get_contents($mirror),'TransitionalCourseLegacyGuard::permitsCheckout('),'gift checkout guard '.$file);
    $sha=null;
    foreach ($release['files'] as $row) if ($row['path']===$file) $sha=$row['sha256'];
    check($sha===hash_file('sha256',$mirror),'PAY manifest '.$file);
}
echo "PASS CUR010 independent summary, gift, FINAL and direct checkout contracts\n";
