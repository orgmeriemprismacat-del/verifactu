<?php
declare(strict_types=1);
spl_autoload_register(static function(string $name):void {
    $prefix='Prisma\\Sif\\';
    if(str_starts_with($name,$prefix)){
        $f=__DIR__.'/../src/'.str_replace('\\','/',substr($name,strlen($prefix))).'.php';
        if(is_file($f))require_once $f;
    }
});
use Prisma\Sif\Service\TransitionalCourseChangeFiscalProducer as P;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('UC071 producer regression');}
function reject(callable $fn):void{try{$fn();}catch(DomainException|InvalidArgumentException){return;}throw new RuntimeException('Unsafe plan accepted');}
$id=[];for($i=1;$i<=20;$i++)$id[$i]=sprintf('00000000-0000-4000-8000-%012d',$i);
$f1=static fn(string $amount):array=>['series'=>'A','type'=>'F1','source_channel'=>'INTRANET','billing'=>['nif'=>'TEST'],
    'totals'=>['total'=>$amount],'lines'=>[['source_type'=>'INSCRIPCIO','source_id'=>'2','total'=>$amount]],
    'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>'2','relation_type'=>'ORIGIN','idpag'=>22]]];
$a=['approved'=>true,'fiscal_resolved'=>false,'fiscal_action'=>'RECTIFY_AND_REISSUE','requires_invoice_scope'=>true,
    'actor'=>'actor','actor_role'=>'role','origin'=>1,'destination'=>2,'origin_kind'=>'COURSE_CHANGE','uuid_operation'=>$id[1],
    'operation_key'=>'TEST-UC071','amounts'=>['paid'=>5000,'price'=>10000,'fee'=>0,'refund'=>0,'due'=>5000,'treatment'=>''],
    'baseline'=>[1=>['before_cents'=>5000,'idpag'=>11],2=>['before_cents'=>0,'idpag'=>22]],
    'parts'=>[$id[10]=>2000,$id[11]=>3000],'roots'=>[$id[10]=>$id[10],$id[11]=>$id[11]],
    'fiscal_issue_plan'=>['schema'=>P::SCHEMA,'corrections'=>[
        $id[2]=>['case_uuid'=>$id[3],'proposal_fingerprint'=>str_repeat('a',64),'confirmed'=>true],
        $id[4]=>['case_uuid'=>$id[5],'proposal_fingerprint'=>str_repeat('b',64),'confirmed'=>true]],
        'replacements'=>[$id[6]=>$f1('60.00'),$id[7]=>$f1('40.00')],
        'by_lot'=>[$id[10]=>['source_invoice'=>$id[2],'destination_invoice'=>$id[6]],
            $id[11]=>['source_invoice'=>$id[4],'destination_invoice'=>$id[7]]]]];
check(P::plan($a)===$a['fiscal_issue_plan']);
foreach([
    fn($x)=>array_replace($x,['fiscal_resolved'=>true]),
    fn($x)=>array_replace($x,['invoice_scope'=>[]]),
    fn($x)=>array_replace_recursive($x,['fiscal_issue_plan'=>['corrections'=>[$id[2]=>['confirmed'=>false]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_issue_plan'=>['corrections'=>[$id[4]=>['case_uuid'=>$id[3]]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_issue_plan'=>['replacements'=>[$id[6]=>['payment'=>['amount'=>'60.00']]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_issue_plan'=>['replacements'=>[$id[6]=>['billing'=>['nif'=>'OTHER']]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_issue_plan'=>['replacements'=>[$id[6]=>['relations'=>[['idpag'=>11]]]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_issue_plan'=>['replacements'=>[$id[6]=>['totals'=>['total'=>'59.99']]]]]),
    fn($x)=>array_replace_recursive($x,['fiscal_issue_plan'=>['by_lot'=>[$id[11]=>['destination_invoice'=>$id[6]]]]]),
] as $change)reject(fn()=>P::plan($change($a)));
echo "PASS UC071 producer: explicit approved cases, unique slots, holder, dedicated scope, exact price, no payment or arbitrary effects\n";
