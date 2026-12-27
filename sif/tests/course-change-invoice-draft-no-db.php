<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeInvoiceDraft as Draft;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution as Fiscal;
use Prisma\Sif\Service\ManualWorkspaceUc004Command as Workspace;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Exception\SifException;

require_once __DIR__.'/../src/autoload.php';

$n=0;
$ok=static function(bool $value)use(&$n):void{
    if (!$value) throw new RuntimeException('Unexpected UC071 fiscal draft');
    ++$n;
};
$reject=static function(Closure $f)use(&$n):void{
    try {$f();} catch (DomainException|SifException|JsonException) {++$n;return;}
    throw new RuntimeException('Unsafe UC071 fiscal draft accepted');
};

$actor='secretaria';$key='cc2007:'.str_repeat('a',48);
$uuid='11111111-1111-4111-8111-111111111111';
$fixture=static function(int $paid,int $fee,int $prior,bool $invoice)use($actor,$key,$uuid):array{
    $course=10000;$total=$course+$fee;$price=12000;
    $target=['year'=>2026,'month'=>'12','course'=>'DEST'];
    $draft=['price'=>$course,'fee'=>$fee,'paid'=>$paid,'expected'=>[$course,$fee,$price],'reason'=>'Fixture','why'=>''];
    ksort($draft,SORT_STRING);
    $input=['target'=>$target,'draft'=>$draft];
    $hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,10,101,$input],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    $amounts=['price'=>$course,'fee'=>$fee,'paid'=>$paid,'destination_paid'=>min($paid,$total),
        'reserved_at_origin'=>max(0,$paid-$total),'refund'=>0,'pending'=>max(0,$total-$paid),
        'excess'=>max(0,$paid-$total),'due'=>$total-$paid,'treatment'=>'','adjustment'=>0];
    if ($fee>0) $amounts+=['fee_prior'=>$prior,'fee_increment'=>$fee-$prior];
    $request=['source_id'=>10,'source_idpag'=>101,'actor'=>$actor,'operation_key'=>$key,'input_hash'=>$hash,
        'sif_attempted_at'=>null,'reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),
        'reviewed_amounts'=>json_encode($amounts,JSON_THROW_ON_ERROR)];
    $scope=['schema'=>$paid===0?'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1':'PAID_COURSE_CHANGE_PREPARATION_V1',
        'origin'=>10,'actor'=>$actor,'operation_key'=>$key,'approval_ref'=>'test-preparation',
        'fiscal_evidence_ref'=>'test-fiscal','source_idpag'=>101,'paid_cents'=>$paid,
        'source_price_cents'=>$price,'destination_price_cents'=>$total,'source_edition'=>[2026,'11','ORIG'],
        'target_edition'=>[2026,'12','DEST'],'requires_invoice_scope'=>true,
        'fiscal_plan'=>$paid>0?'MANUAL_REPLACEMENT':($invoice?'MANUAL_UNPAID_REPLACEMENT':'MANUAL_UNPAID_NEW')];
    if ($paid===0) $scope['source_invoice']=$invoice?$uuid:null;
    if ($fee>0) $scope+=['fee_prior_cents'=>$prior,'fee_increment_cents'=>$fee-$prior];
    $snapshot=str_repeat('b',64);$requestHash=Binding::digest($scope);
    $reservation=['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$key,'origin'=>10,'actor'=>$actor,
        'source_idpag'=>101,'reserved_idpag'=>202,'request_hash'=>$requestHash,'snapshot_hash'=>$snapshot];
    $proof=['schema'=>'UC071_STAGE_PROOF_V1','destination'=>20,'destination_idpag'=>202,
        'reservation_sha256'=>Binding::digest($reservation),'evidence_ref'=>'test-proof'];
    $job=['phase'=>'PAID_DESTINATION_STAGED','source_id'=>10,'target_id'=>20,'old_idpag'=>101,'new_idpag'=>202,
        'actor'=>$actor,'request_hash'=>$requestHash,'snapshot_hash'=>$snapshot,
        'paid_preparation'=>json_encode(['scope'=>$scope,'reserved_idpag'=>202],JSON_THROW_ON_ERROR),
        'paid_stage'=>json_encode($proof,JSON_THROW_ON_ERROR)];
    $o=['ID'=>10,'IDPAG'=>101,'DNI'=>'TEST-PERSON','ANY'=>2026,'MES'=>'11','CURS'=>'ORIG','TIPUS_INSC'=>'I',
        'state'=>'0','DATA_BAIXA'=>null,'A_PAGAR'=>'120.00','PAGAMENT'=>sprintf('%d.%02d',intdiv($paid,100),$paid%100),
        'FACTURA_RELACIONADA'=>$invoice?'1':'0'];
    $d=['ID'=>20,'IDPAG'=>202,'DNI'=>'TEST-PERSON','ANY'=>2026,'MES'=>'12','CURS'=>'DEST','TIPUS_INSC'=>'I',
        'state'=>'0','DATA_BAIXA'=>null,'PAGAMENT'=>'0.00','A_PAGAR'=>sprintf('%d.%02d',intdiv($total,100),$total%100),
        'FACTURA_RELACIONADA'=>'0'];
    return [$job,$request,$o,$d];
};
[$job,$request,$o,$d]=$fixture(0,1500,500,false);
$stage=Draft::stage($job,$request,$o,$d);
$ok($stage['course_cents']===10000&&$stage['fee_prior_cents']===500&&$stage['fee_increment_cents']===1000
    &&$stage['total_cents']===11500&&$stage['destination_idpag']===202);
foreach(['IDPAG'=>101,'DNI'=>'OTHER','CURS'=>'OTHER','A_PAGAR'=>'115.01','PAGAMENT'=>'0.01','state'=>'1',
    'FACTURA_RELACIONADA'=>'123','DATA_BAIXA'=>'2026-12-22'] as $field=>$value)
    $reject(fn()=>Draft::stage($job,$request,$o,array_replace($d,[$field=>$value])));
foreach(['phase'=>'PAID_PAY_BLOCKED','new_idpag'=>203,'actor'=>'other','snapshot_hash'=>str_repeat('d',64)] as $field=>$value)
    $reject(fn()=>Draft::stage(array_replace($job,[$field=>$value]),$request,$o,$d));
$reject(fn()=>Draft::stage($job,array_replace($request,['input_hash'=>str_repeat('f',64)]),$o,$d));
$reject(fn()=>Draft::stage($job,array_replace($request,['sif_attempted_at'=>'2026-12-22']),$o,$d));

$billing=['name'=>'Synthetic Test','nif'=>'12345678Z','address'=>'Test 1','city'=>'Test','cp'=>'08001','province'=>'Barcelona','country'=>'ES'];
$choice=['billing_mode'=>'ORIGINAL'];
$policy=['schema'=>'UC071_FEE_FISCAL_CLASSIFICATION_V1','iva_regim'=>'EXEMPT','iva_pct'=>'0.00',
    'exemption_reason'=>'E1','approval_ref'=>'synthetic-fixture-not-a-real-approval'];
$contract=['context'=>['inscription'=>['ID'=>20,'IDPAG'=>202,'CURS'=>'DEST','ANY'=>2026,'MES'=>'12'],
    'course'=>['NOM_CURS'=>'Curs de prova','DATAI'=>'2026-12-01','DATAF'=>'2026-12-31']],
    'price'=>['gross'=>'120.00','discount'=>'20.00','components'=>[
        ['origin'=>'ALUMNE_PRISMA','amount'=>'20.00','text'=>'Descompte Alumne PrisMa']],
        'source'=>'fixture'],'source_sha256'=>str_repeat('c',64)];
$hashes=new PayloadIdempotencyValidator();
$build=new InvoiceBeforePaymentPayloadBuilder();
$compose=static function(array $s,array $source,?array $p,array $b)use($contract,$choice):array{
    $scope=['kind'=>'CURS','member_ids'=>[20],'idpag'=>202,'paid'=>'0.00',
        'net'=>sprintf('%d.%02d',intdiv($s['total_cents'],100),$s['total_cents']%100)];
    return Draft::compose($scope,$contract,$b,$choice,'fiscal-operator',$s,$source,$p);
};
foreach([[0,1500,500,false],[0,1500,0,true],[0,0,0,true],[8000,1500,500,true],
    [12000,1500,0,true],[12000,0,0,true]] as [$paid,$fee,$prior,$invoice]){
    $s=Draft::stage(...$fixture($paid,$fee,$prior,$invoice));
    $source=['original_invoice'=>$invoice?$uuid:null,'billing_nif'=>$invoice?'12345678Z':null,
        'rectification_ready'=>true,'rectification'=>$invoice?['fixture'=>'verified']:null];
    $input=$compose($s,$source,$fee>0?$policy:null,$billing);
    $payload=$build->build($input);
    $ok(!isset($payload['payment'])&&$payload['emesa_abans_cobrament']===1
        &&$payload['relations']===[['source_type'=>'INSCRIPCIO','source_id'=>20,'idpag'=>202,
            'relation_type'=>'ORIGIN','visible_alumne'=>1]]
        &&$payload['idempotency_key']==='INTRANET|FACTURA_ABANS_COBRAR|WORKSPACE:20:202');
    $ok($payload['totals']['discount']==='20.00'&&$payload['lines'][0]['total']==='120.00'
        &&$payload['lines'][1]['total']==='-20.00'&&count($payload['lines'])===($fee>0?3:2));
    $ok($payload['totals']['total']===sprintf('%d.%02d',intdiv(10000+$fee,100),(10000+$fee)%100));
    // Run the same persisted-line economic verifier that UC071 uses after issue.
    $lines=[];
    foreach($payload['lines'] as $i=>$l)$lines[]=['ID'=>$i+1,'CONCEPTE'=>$l['concept'],'TOTAL'=>$l['total'],
        'DESC_IMPORT'=>$l['discount_amount'],'IMPORT_BASE'=>$l['import_base'],'SOURCE_TYPE'=>$l['source_type']??null,
        'SOURCE_ID'=>$l['source_id']??null];
    $ok(($fee>0?Fiscal::assertFeeLines($lines,20,10000,$fee,3,true):Fiscal::assertCourseOnlyLine($lines,20,10000))===1);
    $ok($hashes->calculateHash($payload)===$hashes->calculateHash($build->build($compose($s,$source,$fee>0?$policy:null,$billing))));
    if ($fee>0) {
        $ok(!array_key_exists('source_id',$payload['lines'][2])&&$payload['lines'][2]['total']===sprintf('%d.%02d',intdiv($fee,100),$fee%100));
        $reject(fn()=>$compose($s,$source,null,$billing));
        foreach(['schema'=>'unknown','iva_regim'=>'TAXABLE','iva_pct'=>'21.00','exemption_reason'=>'E2','approval_ref'=>''] as $f=>$v)
            $reject(fn()=>$compose($s,$source,array_replace($policy,[$f=>$v]),$billing));
        $changed=$build->build($compose($s,$source,array_replace($policy,['approval_ref'=>'different-test-policy']),$billing));
        $ok($hashes->calculateHash($changed)!==$hashes->calculateHash($payload));
    }
    if ($invoice) {
        $reject(fn()=>$compose($s,$source,$fee>0?$policy:null,array_replace($billing,['nif'=>'00000000T'])));
        $waiting=$build->build($compose($s,array_replace($source,['rectification_ready'=>false,'rectification'=>null]),$fee>0?$policy:null,$billing));
        $ok($hashes->calculateHash($waiting)!==$hashes->calculateHash($payload));
    }
}
$ap=['gross'=>'120.00','discount'=>'20.00','components'=>[
    ['origin'=>'ALUMNE_PRISMA','amount'=>'20.00','text'=>'Descompte Alumne PrisMa']],
    'source'=>'LEGACY_AP_TARIFF_AT_ENROLLMENT_V1','source_snapshot'=>['id_preu'=>1]];
$normal=['gross'=>'100.00','discount'=>'0.00','components'=>[],'source'=>'WEB_EXPLICIT_ORDINARY_NO_DISCOUNT'];
$adjust=static fn(array $p,int $actual):array=>Draft::adjustedPrice($p,[
    'reviewed_target_cents'=>10000,'course_cents'=>$actual,'price_adjustment_cents'=>10000-$actual,
    'adjustment_reason_sha256'=>$actual===10000?null:str_repeat('a',64)]);
$ok($adjust($ap,10000)===$ap&&$adjust($normal,10000)===$normal);
$lower=$adjust($ap,8500);
$ok($lower['gross']==='120.00'&&$lower['discount']==='35.00'&&count($lower['components'])===2
    &&$lower['components'][0]['amount']==='20.00'&&$lower['components'][1]['amount']==='15.00'
    &&$lower['source_snapshot']['original']===$ap);
$upper=$adjust($ap,11000);
$ok($upper['gross']==='120.00'&&$upper['discount']==='10.00'&&count($upper['components'])===1
    &&$upper['components'][0]['text']==='Descompte Alumne PrisMa ajustat');
$full=$adjust($ap,12000);
$ok($full['discount']==='0.00'&&$full['components']===[]);
$discounted=$adjust($normal,8500);
$ok($discounted['gross']==='100.00'&&$discounted['discount']==='15.00'
    &&$discounted['components']===[['origin'=>'DESCOMPTE','amount'=>'15.00','text'=>'Ajust comercial canvi de curs']]);
$reject(fn()=>$adjust($ap,12001));
$reject(fn()=>$adjust($normal,10001));
$reject(fn()=>Draft::adjustedPrice($ap,['reviewed_target_cents'=>10000,'course_cents'=>9500,
    'price_adjustment_cents'=>500,'adjustment_reason_sha256'=>null]));
$reject(fn()=>$adjust(array_replace($ap,['source'=>'OTHER']),8500));
$reject(fn()=>Draft::adjustedPrice($ap,['reviewed_target_cents'=>9999,'course_cents'=>9500,
    'price_adjustment_cents'=>499,'adjustment_reason_sha256'=>str_repeat('a',64)]));
// Historical format: original F1 has an inline discount. Never
// accept it as a new destination line or ignore its commercial arithmetic.
$inline=['ID'=>77,'CONCEPTE'=>'Curs original','TOTAL'=>'100.00','DESC_IMPORT'=>'20.00',
    'IMPORT_BASE'=>'120.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>10];
$ok(Fiscal::assertOriginalCourseLine([$inline],10,10000)===77);
$reject(fn()=>Fiscal::assertCourseOnlyLine([$inline],10,10000));
foreach(['TOTAL'=>'99.99','DESC_IMPORT'=>'19.99','IMPORT_BASE'=>'120.01','SOURCE_ID'=>11,
    'CONCEPTE'=>'Despeses de gestió','SOURCE_TYPE'=>'ALTRE'] as $field=>$value)
    $reject(fn()=>Fiscal::assertOriginalCourseLine([array_replace($inline,[$field=>$value])],10,10000));
$ok(Workspace::TERMINAL_RELEASED===false);
echo "PASS $n UC071 fiscal draft binding/composition checks (synthetic no DB)\n";
