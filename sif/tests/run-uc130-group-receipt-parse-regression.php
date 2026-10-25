<?php
declare(strict_types=1);
/** Real owner class load and strict signed-money guards; no DB or network. */
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Exception\SifException;
$reflection=new ReflectionClass(RedsysGroupInvoiceService::class);
$service=$reflection->newInstanceWithoutConstructor();
$amount=$reflection->getMethod('amount');$scope=$reflection->getMethod('assertFrozenReceiptBeforeStaging');
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);++$checks;};
$reject=static function(callable $operation,string $label)use($check):void{try{$operation();}catch(SifException){$check(true,$label);return;}throw new RuntimeException('Expected '.$label);};
foreach(['75.01','80.00','0.01','9999999999.99'] as $value)$check($amount->invoke($service,['IMPORT'=>$value])===$value,'exact owner decimal '.$value);
foreach([75.01,75,true,null,'0.00','75.001','075.01','75,01',' 75.01','75.01 ','7.501e1','+75.01','-75.01'] as $value)
    $reject(static fn()=>$amount->invoke($service,['IMPORT'=>$value]),'invalid signed decimal');
$notification=['IDPAG'=>'700','IMPORT'=>'75.01','STATUS'=>'VALIDATED','SIGNATURE_VALID'=>1,'RESPONSE_CODE'=>'0000','CURRENCY_CODE'=>'978'];
$snapshot=['payment'=>['idpag'=>700,'amount'=>'75.01']];
$scope->invoke($service,$notification,$snapshot);$check(true,'matching frozen original IDPAG and amount accepted');
foreach([['STATUS'=>'PENDING'],['SIGNATURE_VALID'=>0],['RESPONSE_CODE'=>'0100'],['CURRENCY_CODE'=>'840'],['IDPAG'=>'701'],['IMPORT'=>'75.02']] as $change)
    $reject(static fn()=>$scope->invoke($service,array_replace($notification,$change),$snapshot),'owner pre-staging contradiction');
foreach([700.0,true,'0700','7e2',0,-700] as $id)
    $reject(static fn()=>$scope->invoke($service,$notification,['payment'=>['idpag'=>$id,'amount'=>'75.01']]),'coerced historical IDPAG');
echo "UC130 existing group receipt parser: $checks PASS (actual class, no DB)\n";
