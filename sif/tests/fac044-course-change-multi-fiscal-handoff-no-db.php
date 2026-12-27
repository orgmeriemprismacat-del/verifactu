<?php
declare(strict_types=1);
spl_autoload_register(static function(string $name):void {
    $prefix='Prisma\\Sif\\';
    if(str_starts_with($name,$prefix)){
        $f=__DIR__.'/../src/'.str_replace('\\','/',substr($name,strlen($prefix))).'.php';
        if(is_file($f))require_once $f;
    }
});
use Prisma\Sif\Service\TransitionalCourseChangeFiscalHandoff as H;
use Prisma\Sif\Service\TransitionalCourseChangeMultiFiscalHandoff as M;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as B;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('UC071 multi fiscal regression');}
function reject(callable $fn):void{try{$fn();}catch(DomainException){return;}throw new RuntimeException('Invalid multi fiscal scope accepted');}
$id=[];for($i=1;$i<=20;$i++)$id[$i]=sprintf('00000000-0000-4000-8000-%012d',$i);
$a=['fiscal_action'=>'RECTIFY_AND_REISSUE','requires_invoice_scope'=>true,'amounts'=>['price'=>10000],
    'fiscal_documents'=>['schema'=>M::SCHEMA,'corrections'=>[
        $id[1]=>['rectification_invoice_uuid'=>$id[2],'classification_event_uuid'=>$id[3]],
        $id[4]=>['rectification_invoice_uuid'=>$id[5],'classification_event_uuid'=>$id[6]]
    ],'replacements'=>[$id[7]=>10000]],
    'parts'=>[$id[9]=>2000,$id[10]=>3000],
    'invoice_scope'=>['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>[
        $id[9]=>['source_invoice'=>$id[1],'destination_invoice'=>$id[7]],
        $id[10]=>['source_invoice'=>$id[4],'destination_invoice'=>$id[7]]
    ]]];
$d=H::envelope($a);
check($d['pairs']===[$id[1]=>[$id[7]],$id[4]=>[$id[7]]]);
check(array_sum($d['replacements'])===10000);M::assertPair($d,$id[1],$id[7]);
$b=$a;$b['fiscal_documents']['corrections']=array_reverse($b['fiscal_documents']['corrections'],true);
check(B::digest(H::envelope($b))===B::digest($d));
M::assertEnvelope($d+['audits'=>[]],H::envelope($b));
$b=$a;$b['fiscal_documents']['replacements']=[$id[7]=>6000,$id[8]=>4000];
$b['parts'][$id[11]]=4000;$b['invoice_scope']['by_lot'][$id[11]]=['source_invoice'=>$id[1],'destination_invoice'=>$id[8]];
$d2=H::envelope($b);check($d2['pairs']===[$id[1]=>[$id[7],$id[8]],$id[4]=>[$id[7]]]);
reject(fn()=>M::assertPair($d2,$id[4],$id[8]));
reject(fn()=>M::assertEnvelope($d2,$d));
foreach([
    fn($x)=>array_replace_recursive($x,['fiscal_documents'=>['corrections'=>[$id[4]=>['rectification_invoice_uuid'=>$id[2]]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_documents'=>['corrections'=>[$id[4]=>['classification_event_uuid'=>$id[3]]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_documents'=>['corrections'=>[$id[4]=>['classification_event_uuid'=>$id[7]]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_documents'=>['replacements'=>[$id[7]=>9999]]]),
    fn($x)=>array_replace_recursive($x,['invoice_scope'=>['by_lot'=>[$id[10]=>['source_invoice'=>$id[1]]]]]),
    fn($x)=>array_replace_recursive($x,['invoice_scope'=>['by_lot'=>[$id[10]=>['destination_invoice'=>$id[8]]]]]),
    fn($x)=>array_replace_recursive($x,['parts'=>[$id[9]=>9000]]),
    fn($x)=>array_replace_recursive($x,['fiscal_documents'=>['replacements'=>[$id[7]=>0]]]),
    fn($x)=>array_replace_recursive($x,['parts'=>[$id[9]=>0]]),
] as $mutate)reject(fn()=>H::envelope($mutate($a)));
$bad=$b;$bad['invoice_scope']['by_lot'][$id[11]]['destination_invoice']=$id[7];reject(fn()=>H::envelope($bad));
$bad=$a;$bad['requires_invoice_scope']=false;reject(fn()=>H::envelope($bad));
$orig=['TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'RECTIFIED','BILLING_NIF_CIF'=>'TEST','TOTAL'=>'50.00'];
$r=['TIPUS_FACTURA'=>'R1','ESTAT_FACTURA'=>'ISSUED','BILLING_NIF_CIF'=>'TEST','TOTAL'=>'-50.00'];
$n=['TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','BILLING_NIF_CIF'=>'TEST','TOTAL'=>'100.00'];
H::assertFullDifference($orig,$r,$n,10000);
reject(fn()=>H::assertFullDifference($orig,array_replace($r,['TOTAL'=>'-49.99']),$n,10000));
reject(fn()=>H::assertFullDifference($orig,$r,array_replace($n,['BILLING_NIF_CIF'=>'OTHER']),10000));
echo "PASS UC071 multi fiscal scope: multiple originals/replacements, exact price, pair mapping, duplicate claims, classification and same-holder difference\n";
