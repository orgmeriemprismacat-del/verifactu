<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/src/Service/StudentEnrollmentBalanceRead.php';
require_once dirname(__DIR__).'/src/Service/AcademicNoticePaymentRead.php';
require_once dirname(__DIR__,2).'/intranet/app/IntranetEnrollmentBalanceReader.php';
require_once dirname(__DIR__,2).'/intranet/app/IntranetEnrollmentWalletReader.php';
use Prisma\Sif\Service\StudentEnrollmentBalanceRead as Balance;
use Prisma\Sif\Service\AcademicNoticePaymentRead as Notice;
function checkBalance(bool $condition):void {if (!$condition) throw new LogicException('Balance proof failed');}
$row=['ID'=>42,'TIPUS_INSC'=>'I','INSC CURS'=>'0','GIFT'=>0,'A_PAGAR'=>'80.00','PAGAMENT'=>'20.00'];
$projection=Balance::projection($row);
checkBalance($projection===['id'=>42,'status'=>'WEB_ONLY','total_cents'=>8000,'paid_cents'=>2000,'pending_cents'=>6000]);
foreach (['P','G',''] as $type) checkBalance(Balance::projection(array_replace($row,['TIPUS_INSC'=>$type]))['pending_cents']===6000);
checkBalance(Balance::projection(array_replace($row,['PAGAMENT'=>'80.00']))['pending_cents']===0);
checkBalance(Balance::projection(array_replace($row,['PAGAMENT'=>'100.00']))['pending_cents']===0);
foreach (['X','C',null] as $state) checkBalance(Balance::projection(array_replace($row,['INSC CURS'=>$state]))['pending_cents']===null);
foreach ([null,'','1.001','-1','1,50',80.0] as $amount) checkBalance(Balance::projection(array_replace($row,['PAGAMENT'=>$amount]))['pending_cents']===null);
checkBalance(Balance::projection(array_replace($row,['GIFT'=>1]))['status']==='NOT_APPLICABLE');
foreach ([[1,1],['1'],[],[0],range(1,41)] as $ids) checkBalance(!Balance::validIds($ids)&&!IntranetEnrollmentBalanceReader::validIds($ids));
checkBalance(Balance::validIds([42,43])&&IntranetEnrollmentBalanceReader::validIds([42,43]));
foreach ([$row,array_replace($row,['TIPUS_INSC'=>'P','PAGAMENT'=>'0.00']),array_replace($row,['GIFT'=>1]),
    array_replace($row,['A_PAGAR'=>'2.333']),array_replace($row,['INSC CURS'=>'X']),array_replace($row,['PAGAMENT'=>'100.00'])] as $input)
    checkBalance(Balance::projection($input)===IntranetEnrollmentBalanceReader::webProjection($input));
foreach ([0,500,502,503,504] as $code) checkBalance(IntranetEnrollmentBalanceReader::transportUnavailable($code));
foreach ([401,403,409,422] as $code) checkBalance(!IntranetEnrollmentBalanceReader::transportUnavailable($code));

$member=['enrollment_id'=>42,'state'=>'1','price_cents'=>8000,'payment_cents'=>2000];
$source=['protected_cents'=>8000,'ledger_cents'=>2000,'web_cents'=>2000,'owner_verified'=>true,'receipts_verified'=>true];
$view=['status'=>'CALCULATED','held_cents'=>2000,'protected_cents'=>2000];
$verified=Balance::fromWallet(42,$member,$source,$view);
checkBalance($verified===array_replace($projection,['status'=>'SIF_VERIFIED']));
checkBalance(Balance::fromWallet(42,$member,array_replace($source,['protected_cents'=>2000]),$view)===null);
checkBalance(Balance::fromWallet(42,$member,array_replace($source,['owner_verified'=>false]),$view)===null);
checkBalance(Balance::fromWallet(42,array_replace($member,['state'=>'X']),$source,$view)===null);
$batch=['ok'=>true,'read_only'=>true,'coverage'=>'SELECTED_ENROLLMENT_BALANCES','rows'=>[$projection]];
checkBalance(IntranetEnrollmentBalanceReader::project($batch,[42])===$batch);
$scoped=IntranetEnrollmentBalanceReader::attachPaymentScopes($batch,[['ID'=>'42','IDPAG'=>'0']]);
checkBalance($scoped['rows'][0]['payment_scope_id']===0);
$scoped=IntranetEnrollmentBalanceReader::attachPaymentScopes($batch,[['ID'=>'42','IDPAG'=>'73']]);
checkBalance($scoped['rows'][0]['payment_scope_id']===73);
foreach ([null,-1,'abc',2147483648] as $invalidScope)
    checkBalance(IntranetEnrollmentBalanceReader::attachPaymentScopes($batch,[['ID'=>42,'IDPAG'=>$invalidScope]])['rows'][0]['payment_scope_id']===null);
try {IntranetEnrollmentBalanceReader::attachPaymentScopes($batch,[['ID'=>43,'IDPAG'=>73]]);checkBalance(false);}
catch (UnexpectedValueException) {checkBalance(true);}

foreach ([[$batch,[43]],[array_replace($batch,['rows'=>[$projection,$projection]]),[42,43]],
    [array_replace($batch,['rows'=>[$verified]]),[42]],
    [array_replace($batch,['rows'=>[array_replace($projection,['pending_cents'=>1])]]),[42]]] as [$bad,$ids]) {
    try { IntranetEnrollmentBalanceReader::project($bad,$ids);checkBalance(false); } catch (UnexpectedValueException) {checkBalance(true);}
}
$wallet=['ok'=>true,'id'=>42,'coverage'=>'SELECTED_ENROLLMENT_WALLET','read_only'=>true,'status'=>'CALCULATED',
    'metrics'=>['original'=>2000,'returned'=>0,'retained'=>2000,'available'=>0,'committed'=>0,'undecided'=>0],'payment_balance'=>$verified];
checkBalance(IntranetEnrollmentWalletReader::project($wallet,42)==$wallet);
try { IntranetEnrollmentWalletReader::project(array_replace($wallet,['payment_balance'=>array_replace($verified,['paid_cents'=>1000,'pending_cents'=>7000])]),42);checkBalance(false);}
catch (UnexpectedValueException) {checkBalance(true);}
$payment=['UUID_PAYMENT'=>'receipt','METODE'=>'MANUAL','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'20.00'];
$movement=['UUID_MOVEMENT'=>'fund','UUID_PAYMENT'=>'receipt','UUID_FACTURA'=>'invoice','ID_INSC_DESTI'=>42,'ID_FACTURA_LINIA'=>12,
    'IMPORT'=>'20.00','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null,'ID_INSC_ORIGEN'=>null];
$allocation=['UUID_PAYMENT'=>'receipt','UUID_FACTURA'=>'invoice','IMPORT_ASSIGNAT'=>'20.00'];
checkBalance(Notice::directReceipts([$row],[$movement],[$payment],[$allocation],true)['paid'][42]===2000);
try {Notice::directReceipts([$row],[$movement],[$payment],[$allocation]);checkBalance(false);} catch (RuntimeException) {checkBalance(true);}
try {Notice::directReceipts([$row],[$movement],[$payment],[$allocation,array_replace($allocation,['UUID_FACTURA'=>'foreign'])],true);checkBalance(false);} catch (RuntimeException) {checkBalance(true);}
echo "Student enrollment balances: exact WEB projection, native uncapped price, scope and receipt allocation PASS\n";
