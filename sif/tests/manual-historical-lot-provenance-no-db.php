<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository as L;
use Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot as F;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $f):void{try{$f();}catch(\DomainException|\Prisma\Sif\Exception\SifException){return;}throw new RuntimeException('Unexpected acceptance');}
$m='11111111-1111-4111-8111-111111111111';
$a=L::lotUuid($m,11);$b=L::lotUuid($m,12);
check($a!==$b&&$a!==$m&&$a===L::lotUuid($m,11),'stable and separate logical roots');
check(preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$a)===1,'logical UUID');
reject(fn()=>L::lotUuid($m,0));
$rootA=['root_movement_uuid'=>$a,'uuid_payment'=>$m];
$rootB=['root_movement_uuid'=>$b,'uuid_payment'=>$m];
check(F::singleReceiptRoot(3000,[['cents'=>3000,'root'=>$rootA]])===$rootA,'exact root');
reject(fn()=>F::singleReceiptRoot(3000,[['cents'=>1000,'root'=>$rootA],['cents'=>2000,'root'=>$rootB]]));
$credits=[$a=>3000,$b=>6500];$debits=['exit'=>3000];
$edges=[['source'=>$a,'debit'=>'exit','cents'=>3000]];
$r=F::residualLots($credits,$debits,$edges,6500);
check(($r[$b]??0)===6500&&($r[$a]??0)===0,'other fiscal slice remains unchanged');
reject(fn()=>F::residualLots($credits,['exit'=>3001],[['source'=>$a,'debit'=>'exit','cents'=>3001]],6499));
$row=['UUID_MOVEMENT'=>$m,'IMPORT'=>'95.00'];
check(L::stableRow($row+['ORIGINAL_UUID_MOVEMENT'=>$m,'SOURCE_FISCAL_LINE_ID'=>null])===$row,'preserve old journal fingerprint');
$split=['UUID_MOVEMENT'=>$a,'ORIGINAL_UUID_MOVEMENT'=>$m,'SOURCE_FISCAL_LINE_ID'=>11,'IMPORT'=>'30.00'];
check(L::stableRow($split)===$split,'retain proof of physical receipt');
echo "PASS exact logical fiscal lots, conservation, provenance and stable legacy journal\n";
