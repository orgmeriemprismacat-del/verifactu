<?php

declare(strict_types=1);

require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/CourseInstallmentFamilyProjectionPlan.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseInstallmentFamilyProjectionPlan;

const I1='11111111-1111-4111-8111-111111111111';
const I2='22222222-2222-4222-8222-222222222222';
const P1='33333333-3333-4333-8333-333333333333';
const P2='44444444-4444-4444-8444-444444444444';

function fixture(): array {
    $invoice1=['uuid_factura'=>I1,'estat_factura'=>'ISSUED','tipus_serie'=>'A','tipus_factura'=>'F1','has_rectification'=>false,'billing_nif'=>'12345678Z','total'=>'40.00',
        'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>10,'relation_type'=>'ORIGIN']],
        'lines'=>[['id'=>101,'source_type'=>'INSCRIPCIO','source_id'=>10,'total'=>'45.00','desc_import'=>'0.00'],['id'=>102,'source_type'=>null,'source_id'=>null,'total'=>'-5.00','desc_import'=>'5.00']]];
    $invoice2=['uuid_factura'=>I2,'estat_factura'=>'ISSUED','tipus_serie'=>'A','tipus_factura'=>'F1','has_rectification'=>false,'billing_nif'=>'12345678Z','total'=>'50.00',
        'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>10,'relation_type'=>'ORIGIN']],
        'lines'=>[['id'=>103,'source_type'=>'INSCRIPCIO','source_id'=>10,'total'=>'60.00','desc_import'=>'0.00'],['id'=>104,'source_type'=>null,'source_id'=>null,'total'=>'-10.00','desc_import'=>'10.00']]];
    $p1=['uuid_payment'=>P1,'uuid_factura'=>I1,'amount'=>'40.00','allocation_type'=>'INSTALLMENT_PAYMENT',
        'payment_status'=>'CONFIRMED','movement_type'=>'CHARGE','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA',
        'idpag'=>15,'payment_amount'=>'40.00','movement_date'=>'2026-10-15 10:00:00'];
    $p2=['uuid_payment'=>P2,'uuid_factura'=>I2,'amount'=>'50.00','allocation_type'=>'INSTALLMENT_PAYMENT',
        'payment_status'=>'CONFIRMED','movement_type'=>'CHARGE','source_channel'=>'INTRANET','method'=>'MANUAL',
        'idpag'=>15,'payment_amount'=>'50.00','movement_date'=>'2026-10-16 12:00:00'];
    $f1=['uuid_payment'=>P1,'uuid_factura'=>I1,'id_factura_linia'=>101,'id_insc_desti'=>10,
        'id_insc_origen'=>null,'movement_type'=>'EXTERNAL_ALLOCATION','amount'=>'40.00','currency'=>'EUR'];
    $f2=['uuid_payment'=>P2,'uuid_factura'=>I2,'id_factura_linia'=>103,'id_insc_desti'=>10,
        'id_insc_origen'=>null,'movement_type'=>'EXTERNAL_ALLOCATION','amount'=>'50.00','currency'=>'EUR'];
    return [[$invoice1,$invoice2],[$p1,$p2],[$f1,$f2]];
}
$policy=new CourseInstallmentFamilyProjectionPlan();
$passed=0;$failed=0;
function check(string $label, callable $fn): void {global $passed,$failed;try{$fn();++$passed;echo "PASS $label\n";}catch(Throwable $e){++$failed;echo "FAIL $label: ".$e->getMessage()."\n";}}
function eq(mixed $a,mixed $b): void{if($a!==$b)throw new RuntimeException(var_export($a,true).' != '.var_export($b,true));}
function rejects(callable $mut): void{[$a,$b,$c]=fixture();$mut($a,$b,$c);try{(new CourseInstallmentFamilyProjectionPlan())->calculate(10,15,'90.00',$a,$b,$c);}catch(SifException $e){if($e->getCode()===409)return;throw $e;}throw new RuntimeException('Expected 409');}
check('40+50 two F1 paid matches full price and ledger',static function()use($policy){[$a,$b,$c]=fixture();$v=$policy->calculate(10,15,'90.00',$a,$b,$c);eq('90.00',$v['projected_payment']);eq('PAID',$v['status']);eq(2,$v['payment_count']);eq('2026-10-16 12:00:00',$v['last_movement_date']);});
check('40 first fraction is partial not false fully paid',static function()use($policy){[$a,$b,$c]=fixture();$v=$policy->calculate(10,15,'90.00',[$a[0]],[$b[0]],[$c[0]]);eq('40.00',$v['projected_payment']);eq('PARTIALLY_PAID',$v['status']);eq('40.00',$v['fiscal_coverage']);});
check('mixed same payment on old+new F1 exact reconciliation',static function()use($policy){[$a,$b,$c]=fixture();$a[0]['total']='30.00';$a[0]['lines'][0]['total']='35.00';$a[1]['total']='40.00';$a[1]['lines'][0]['total']='50.00';$b=[
['uuid_payment'=>P1,'uuid_factura'=>I1,'amount'=>'20.00','allocation_type'=>'INVOICE_PAYMENT','payment_status'=>'CONFIRMED','movement_type'=>'CHARGE','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA','idpag'=>15,'payment_amount'=>'20.00','movement_date'=>'2026-10-14 10:00:00'],
['uuid_payment'=>P2,'uuid_factura'=>I1,'amount'=>'10.00','allocation_type'=>'INSTALLMENT_PAYMENT','payment_status'=>'CONFIRMED','movement_type'=>'CHARGE','source_channel'=>'INTRANET','method'=>'MANUAL','idpag'=>15,'payment_amount'=>'50.00','movement_date'=>'2026-10-16 12:00:00'],
['uuid_payment'=>P2,'uuid_factura'=>I2,'amount'=>'40.00','allocation_type'=>'INSTALLMENT_PAYMENT','payment_status'=>'CONFIRMED','movement_type'=>'CHARGE','source_channel'=>'INTRANET','method'=>'MANUAL','idpag'=>15,'payment_amount'=>'50.00','movement_date'=>'2026-10-16 12:00:00']];
$c=[['uuid_payment'=>P1,'uuid_factura'=>I1,'id_factura_linia'=>101,'id_insc_desti'=>10,'id_insc_origen'=>null,'movement_type'=>'EXTERNAL_ALLOCATION','amount'=>'20.00','currency'=>'EUR'],['uuid_payment'=>P2,'uuid_factura'=>I1,'id_factura_linia'=>101,'id_insc_desti'=>10,'id_insc_origen'=>null,'movement_type'=>'EXTERNAL_ALLOCATION','amount'=>'10.00','currency'=>'EUR'],['uuid_payment'=>P2,'uuid_factura'=>I2,'id_factura_linia'=>103,'id_insc_desti'=>10,'id_insc_origen'=>null,'movement_type'=>'EXTERNAL_ALLOCATION','amount'=>'40.00','currency'=>'EUR']];$v=$policy->calculate(10,15,'90.00',$a,$b,$c);eq('70.00',$v['projected_payment']);eq('PARTIALLY_PAID',$v['status']);eq(2,$v['payment_count']);});
$mutations=[
'duplicate invoice'=>static function(&$a,&$b,&$c){$a[]=$a[0];},
'invoice corrected'=>static function(&$a,&$b,&$c){$a[0]['has_rectification']=true;},
'inactive fiscal invoice'=>static function(&$a,&$b,&$c){$a[0]['estat_factura']='RECTIFIED';},
'foreign invoice billing'=>static function(&$a,&$b,&$c){$a[1]['billing_nif']='OTHER';},
'foreign fiscal relation'=>static function(&$a,&$b,&$c){$a[1]['relations'][]=['source_type'=>'INSCRIPCIO','source_id'=>99,'relation_type'=>'ORIGIN'];},
'wrong relation type'=>static function(&$a,&$b,&$c){$a[0]['relations'][0]['relation_type']='RELATED';},
'invalid discount'=>static function(&$a,&$b,&$c){$a[0]['lines'][1]['desc_import']='3.00';},
'foreign discount owner'=>static function(&$a,&$b,&$c){$a[0]['lines'][1]['source_type']='INSCRIPCIO';},
'duplicate product'=>static function(&$a,&$b,&$c){$a[0]['lines'][]=['id'=>105,'source_type'=>'INSCRIPCIO','source_id'=>10,'total'=>'1.00'];},
'fiscal overcoverage'=>static function(&$a,&$b,&$c){$a[1]['total']='150.00';$a[1]['lines'][0]['total']='160.00';},
'unconfirmed payment'=>static function(&$a,&$b,&$c){$b[0]['payment_status']='PENDING';},
'wrong movement type'=>static function(&$a,&$b,&$c){$b[0]['movement_type']='REFUND';},
'outside IDPAG'=>static function(&$a,&$b,&$c){$b[0]['idpag']=100;},
'duplicate payment allocation'=>static function(&$a,&$b,&$c){$b[]=$b[0];},
'payment short allocation'=>static function(&$a,&$b,&$c){$b[0]['payment_amount']='42.00';},
'payment source mismatch'=>static function(&$a,&$b,&$c){$b[0]['source_channel']='TPV';},
'fund orphaned payment'=>static function(&$a,&$b,&$c){$c[0]['uuid_payment']=P2;},
'missing fund'=>static function(&$a,&$b,&$c){array_pop($c);},
'fund duplicate'=>static function(&$a,&$b,&$c){$c[]=$c[0];},
'fund misowned inscription'=>static function(&$a,&$b,&$c){$c[0]['id_insc_desti']=99;},
'fund wrong fiscal anchor'=>static function(&$a,&$b,&$c){$c[0]['id_factura_linia']=102;},
'fund wrong amount'=>static function(&$a,&$b,&$c){$c[0]['amount']='39.99';},
'fund wrong currency'=>static function(&$a,&$b,&$c){$c[0]['currency']='USD';},
'fund internal transfer'=>static function(&$a,&$b,&$c){$c[0]['movement_type']='INTERNAL_TRANSFER';},
'invalid movement date'=>static function(&$a,&$b,&$c){$b[0]['movement_date']='2026-02-30 12:00:00';},
'commercial price below invoice family'=>static function(&$a,&$b,&$c){$a[1]['total']='60.00';$a[1]['lines'][0]['total']='70.00';},
];
foreach($mutations as $label=>$mutation)check('rejects '.$label,static function()use($mutation){rejects($mutation);});
echo "Course installment pure plan: $passed PASS, $failed FAIL\n";
exit($failed===0?0:1);
