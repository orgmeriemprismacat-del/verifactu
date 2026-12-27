<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\WithdrawalDebtEligibilityPolicy;
use Prisma\Sif\Exception\SifException;

$policy=new WithdrawalDebtEligibilityPolicy();
$enrollment=['ID'=>27,'IDPAG'=>42,'ANY'=>'2026','MES'=>'10','CURS'=>'C1',
    'INSC CURS'=>'1','DATA_BAIXA'=>null,'A_PAGAR'=>'100.00'];
$uuid='12345678-1234-4234-8234-123456789abc';
$invoice=[['UUID_FACTURA'=>$uuid,'TOTAL'=>'100.00','TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','HAS_RECTIFICATION'=>0]];
$lines=[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'27','TOTAL'=>'100.00','IMPORT_BASE'=>'100.00','DESC_IMPORT'=>'0.00']];
$payments=[['UUID_PAYMENT'=>'charge-1','UUID_FACTURA'=>$uuid,'IMPORT_ASSIGNAT'=>'25.00','PAYMENT_IMPORT'=>'25.00','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE']];
$funds=[['UUID_PAYMENT'=>'charge-1','UUID_FACTURA'=>$uuid,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','ID_INSC_DESTI'=>27,'ID_INSC_ORIGEN'=>null,'IMPORT'=>'25.00']];
$evaluate=static fn(array $e,array $i,array $l,array $p,array $f,bool $block=false,bool $credit=false,bool $intent=false,bool $active=true)
    =>$policy->evaluate($e,$i,$l,$p,$f,$block,$credit,$intent,$active);
$expectConflict=static function(callable $fn):void {
    try {$fn();} catch(SifException $e) {if($e->getCode()===409)return;throw $e;}
    throw new RuntimeException('Unexpected authorization');
};
$result=$evaluate($enrollment,$invoice,$lines,$payments,$funds);
if($result['pending_cents']!==7500||$result['uuid_factura']!==$uuid) throw new RuntimeException('Wrong partial debt');
$expectConflict(fn()=>$evaluate(array_replace($enrollment,['A_PAGAR'=>'99.99']),$invoice,$lines,$payments,$funds));
$expectConflict(fn()=>$evaluate($enrollment,$invoice,$lines,$payments,[]));
$expectConflict(fn()=>$evaluate($enrollment,$invoice,$lines,$payments,$funds,true));
$expectConflict(fn()=>$evaluate($enrollment,$invoice,$lines,$payments,$funds,false,true));
$expectConflict(fn()=>$evaluate($enrollment,$invoice,$lines,$payments,$funds,false,false,true));
$expectConflict(fn()=>$evaluate($enrollment,$invoice,$lines,$payments,$funds,false,false,false,false));
$withdrawn=array_replace($enrollment,['INSC CURS'=>'M','DATA_BAIXA'=>'2026-12-22 10:00:00']);
if($evaluate($withdrawn,$invoice,$lines,$payments,$funds,true,false,false,false)['pending_cents']!==7500)
    throw new RuntimeException('Withdrawal regression');
$tz=new DateTimeZone('Europe/Madrid');
if(!\Prisma\Sif\Service\FinalDebtClaimExecution::tutorDue('2026-12-01',new DateTimeImmutable('2026-12-16 23:59:59',$tz))
    ||\Prisma\Sif\Service\FinalDebtClaimExecution::tutorDue('2026-12-01',new DateTimeImmutable('2026-12-17 00:00:00',$tz)))
    throw new RuntimeException('Original tutor day 15/16 boundary');
echo "FAC027 original F1 policy and tutor window PASS\n";

// The payable FINAL scope is separately opt-in. M retains the same fiscal
// fingerprint and the old link may not be revived after revocation.
$payable=static fn(array $e,bool $block=false)=>
    $policy->evaluate($e,$invoice,$lines,$payments,$funds,$block,false,false,true,true);
$from=$payable($enrollment);
$to=$payable($withdrawn);
if($from!==$to || $to['pending_cents']!==7500) throw new RuntimeException('M changed original due');
$expectConflict(fn()=>$payable($withdrawn,true));
$expectConflict(fn()=>$payable(array_replace($withdrawn,['INSC CURS'=>'X'])));
$expectConflict(fn()=>$evaluate($withdrawn,$invoice,$lines,$payments,$funds));
echo "FAC027 payable M same fiscal debt and no revival PASS\n";
