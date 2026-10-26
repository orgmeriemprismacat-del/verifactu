<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/Support/Uc020bProjectionFlowPdo.php';
use Prisma\Sif\Service\SensitiveDiscountProjectionBackend as Backend;
use Prisma\Sif\Service\SensitiveDiscountProjectionServiceFactory as Factory;
use Prisma\Sif\Service\SensitiveDiscountPaymentFence as Fence;
use Prisma\Sif\Service\DiscountEvidenceNoticeDeliverySource as NoticeSource;
use Prisma\Sif\Exception\SifException;

$pass=0;
function ok(bool $yes,string $message):void{global $pass;if(!$yes)throw new RuntimeException('FAIL '.$message);++$pass;echo "PASS $message\n";}
function blocked(int $code,callable $fn,string $message):void{try{$fn();}catch(SifException $e){ok($e->getCode()===$code,$message.' ('.$e->getCode().')');return;}throw new RuntimeException('ALLOWED '.$message);}
function fixture(string $outcome='APPROVED',bool $ap=false):array{
    $sif=new Uc020bProjectionFlowPdo('SIF');$web=new Uc020bProjectionFlowPdo('WEB');
    $actions=['inspect','bind-approved-amount','prepare','complete','reconcile','reconcile-notification'];
    $codes=[];foreach($actions as $key=>$action)$codes[$action]='UC020B_CANONICAL_'.$key;
    $sif->grants=array_fill_keys(array_values($codes),true);
    $policy=['roles_by_action'=>array_fill_keys($actions,['SECRETARY']),'grant_codes_by_action'=>$codes,
        'pending_operation_statuses'=>['PENDING_VALIDATION']];
    $sif->data['case']['STATUS']=$outcome;
    $sif->data['case']['REJECTION_REASON']=$outcome==='REJECTED'?'NOT_CONFIRMED':null;
    $review=json_decode($sif->data['review']['PAYLOAD_JSON'],true);$review['decision']=$outcome;
    $raw=json_encode($review,JSON_THROW_ON_ERROR);$sif->data['review']['PAYLOAD_JSON']=$raw;$sif->data['review']['PAYLOAD_HASH']=hash('sha256',$raw);
    if($ap)$web->data['catalogue']['history']=[['ID'=>5,'DATA_INSC'=>'2026-01-01 10:00:00','INSC_CURS'=>'1','A_PAGAR'=>'60.00','PAGAMENT'=>'10.00','GENERAT'=>0]];
    return [$sif,$web,$policy,(new Backend($web))->hooks()];
}
function action(array $f,string $action):array{
    [$sif,$web,$policy,$hooks]=$f;$actor=['actor_id'=>'operator','roles'=>['SECRETARY'],'source_channel'=>'INTERNAL_API'];
    $request=['action'=>$action,'request_id'=>'uc020b:canonical:request:01','uuid_validation'=>Uc020bProjectionFlowPdo::CASE_ID];
    return Factory::compose($sif,$web,$actor,$request,$policy,$hooks)->handle($sif,$web,$actor,$request);
}
foreach([['APPROVED',false,'80.00'],['REJECTED',false,'100.00'],['REJECTED',true,'90.00']] as [$outcome,$ap,$net]){
    $f=fixture($outcome,$ap);[$sif,$web]=$f;
    if($outcome==='APPROVED')action($f,'bind-approved-amount');
    $preview=action($f,'inspect');ok($preview['proposed_net']===$net,'real canonical backend prices '.$outcome.($ap?' AP':''));
    ok(action($f,'prepare')['status']==='READY_FOR_WEB','manual review prepares without consent');
    $sif->beginTransaction();
    try{
        blocked(409,fn()=>Fence::beforeIntent($sif,['source_type'=>'CURS','source_id'=>'712','idpag'=>901]),'bank entry blocked before SIF DONE');
        blocked(409,fn()=>Fence::beforePayment($sif,['movement_type'=>'CHARGE','idpag'=>901]),'direct payment blocked before SIF DONE');
        blocked(409,fn()=>Fence::lockAndAssertRelations($sif,[['source_type'=>'INSCRIPCIO','source_id'=>712]]),'invoice entry blocked before SIF DONE');
        $invoice=(new ReflectionClass(\Prisma\Sif\Repository\InvoiceRepository::class))->newInstanceWithoutConstructor();
        blocked(409,fn()=>$invoice->createInvoiceGraph($sif,['relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>712]]],1,[]),
            'real invoice repository rejects pending documentary source before graph persistence');
        $payment=new \Prisma\Sif\Service\PaymentService(new \Prisma\Sif\Database\TransactionRunner($sif),new \Prisma\Sif\Service\PaymentPayloadValidator(),
            new \Prisma\Sif\Repository\PaymentRepository(new \Prisma\Sif\Domain\UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator()));
        blocked(409,fn()=>$payment->registerPaymentInTransaction($sif,['idempotency_key'=>'synthetic:payment:01','movement_type'=>'CHARGE','idpag'=>901]),'real central PaymentService rejects pending documentary charge before persistence');
        $repository=new \Prisma\Sif\Repository\PaymentRepository(new \Prisma\Sif\Domain\UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator());
        blocked(409,fn()=>$repository->createPayment($sif,['movement_type'=>'COMPENSATION','idpag'=>901]),'direct repository compensation cannot bypass documentary fence');
        blocked(409,fn()=>(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->insert($sif,
            ['source_type'=>'CURS','source_id'=>'712','idpag'=>901,'snapshot_json'=>'{}']),'direct bank repository cannot persist a pending documentary order');
        $funds=new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator());
        blocked(409,fn()=>$funds->insertOrReuseExternalAllocation($sif,[
            'idempotency_key'=>'synthetic:allocation','order'=>1,'uuid_payment'=>'synthetic-payment','uuid_factura'=>'synthetic-invoice',
            'invoice_line_id'=>1,'id_insc'=>712,'amount'=>'1.00','correlation_id'=>'synthetic:correlation']),
            'fund allocation cannot credit a pending documentary enrollment');
    }finally{$sif->rollBack();}
    ok(action($f,'complete')['status']==='DONE','real provider/CAS/finalizer complete '.$outcome.($ap?' AP':''));
    ok($web->data['web']['A_PAGAR']===$net,'WEB persists exact canonical tariff');
    $sif->beginTransaction();
    try{
        Fence::beforeIntent($sif,['source_type'=>'CURS','source_id'=>'712','idpag'=>901]);ok(true,'bank fence opens only after durable SIF completion');
        if($outcome==='APPROVED'){
            $qualified=(new \Prisma\Sif\Service\SensitiveDiscountCheckoutProvenanceReader())->verifyIfPresent($sif,$web,$web->data['web']);
            $component=$qualified['public_discount'];
            ok($component['text']==='Descompte aplicat'&&$component['amount']==='20.00'&&$component['base']==='100.00',
                'canonical checkout reuses the existing safe public fiscal component');
            $snapshot=['inscription'=>$web->data['web']+['NOM'=>'Synthetic','COGNOMS'=>'Pupil'],
                'course'=>['NOM_CURS'=>'Synthetic course'],'discount'=>$component,
                'payment'=>['idpag'=>901,'amount'=>'80.00','contract_total'=>'80.00','paid_before'=>'0.00','fractional'=>false]];
            $invoice=(new \Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder())->build($snapshot);
            $lines=json_encode($invoice['lines']);
            ok($invoice['totals']['total']==='80.00'&&str_contains($lines,'Descompte aplicat')
                &&!str_contains($lines,Uc020bProjectionFlowPdo::CASE_ID)&&!str_contains($lines,'SOCIAL_DISCOUNT_PROOF'),
                'existing invoice builder preserves net total and hides documentary case details');
        }
    }
    finally{$sif->rollBack();}
    action($f,'reconcile-notification');$notice=array_values($sif->data['outbox'])[0];
    $delivered=(new NoticeSource())->load($sif,$web,$notice['UUID_NOTIFICATION']);
    ok($delivered['email']==='synthetic@example.test'&&$delivered['plan']['template_version']==='v2','existing delivery dispatcher verifies canonical UC020b outbox and recipient');
    $content=\Prisma\Sif\Service\DiscountEvidenceNoticeContent::build($delivered['email'],$delivered['review_result']);
    ok(str_contains($content['text'],$outcome==='APPROVED'?'s’ha validat':'No hem pogut validar')&&$content['attachments']===[],
        'mail communicates the actual review result without proof attachments or reacceptance');
    ok(!$sif->inTransaction()&&!$web->inTransaction(),'handoff validation releases read transactions');
    $web->data['web']['CORREU']='other@example.test';
    blocked(409,fn()=>(new NoticeSource())->load($sif,$web,$notice['UUID_NOTIFICATION']),'changed email cannot receive original notice');
    $web->data['web']['CORREU']='synthetic@example.test';
    $key=array_key_first($sif->data['outbox']);$originalNotice=$sif->data['outbox'][$key];
    foreach(['version','sent','recipient','private-payload'] as $change){
        $sif->data['outbox'][$key]=$originalNotice;
        if($change==='version')$sif->data['outbox'][$key]['TEMPLATE_VERSION']='unreviewed';
        if($change==='sent')$sif->data['outbox'][$key]['STATUS']='SENT';
        if($change==='recipient')$sif->data['outbox'][$key]['RECIPIENT_HASH']=str_repeat('f',64);
        if($change==='private-payload'){
            $payload=json_decode($originalNotice['PAYLOAD_JSON'],true);$payload['private_reason']='must never be sent';
            $sif->data['outbox'][$key]['PAYLOAD_JSON']=json_encode($payload);
        }
        blocked(409,fn()=>(new NoticeSource())->load($sif,$web,$notice['UUID_NOTIFICATION']),'handoff rejects changed '.$change);
        ok(!$sif->inTransaction()&&!$web->inTransaction(),'failed handoff releases owned read transactions');
    }
}
foreach([null,'',0,'0'] as $relation){$f=fixture();$f[1]->data['web']['FACTURA_RELACIONADA']=$relation;action($f,'bind-approved-amount');ok(action($f,'inspect')['proposed_net']==='80.00','canonical backend accepts documented absence marker');}
foreach([1,'1'] as $relation){$f=fixture();$f[1]->data['web']['FACTURA_RELACIONADA']=$relation;blocked(409,fn()=>action($f,'bind-approved-amount'),'legacy invoice blocks repricing');}
foreach(['abc','-7',' 0','9999999999999999999999999'] as $relation){$f=fixture();$f[1]->data['web']['FACTURA_RELACIONADA']=$relation;blocked(503,fn()=>action($f,'bind-approved-amount'),'invalid legacy relation fails closed');}
foreach(['missing','ambiguous','wrong-base','wrong-document','payer','identity','paid','fiscal','boolean-tariff','overflow-tariff'] as $kind){
    $f=fixture();
    if($kind==='missing')$f[1]->data['catalogue']['base']=[];
    if($kind==='ambiguous')$f[1]->data['catalogue']['base'][]=['IMPORT'=>'100.00'];
    if($kind==='wrong-base')$f[1]->data['catalogue']['base']=[['IMPORT'=>'101.00']];
    if($kind==='wrong-document')$f[1]->data['catalogue']['documentary']=[['PREU'=>'79.00']];
    if($kind==='payer')$f[1]->data['web']['IDPAG']=902;
    if($kind==='identity')$f[1]->data['web']['DNI']='OTHER';
    if($kind==='paid')$f[1]->data['web']['PAGAMENT']='0.01';
    if($kind==='fiscal')$f[1]->data['web']['GENERAT']=1;
    if($kind==='boolean-tariff')$f[1]->data['catalogue']['courses'][0]['ID_PREU']=true;
    if($kind==='overflow-tariff')$f[1]->data['catalogue']['courses'][0]['ID_PREU']='9223372036854775808';
    blocked(409,fn()=>action($f,'bind-approved-amount'),'canonical source rejects '.$kind);
    ok($f[0]->data['case']['RESULT_DISCOUNT_AMOUNT']===null&&$f[1]->writes===0,'rejected canonical source makes no commercial change');
}
foreach(['prepare','execute','fetchAll'] as $phase){
    $f=fixture('REJECTED',true);$f[1]->failSql='WHERE DNI';$f[1]->readFailure=$phase;
    blocked(503,fn()=>action($f,'inspect'),'AP history '.$phase.' failure is technical, never ordinary fallback');
}
$f=fixture();action($f,'bind-approved-amount');action($f,'prepare');$f[1]->data['catalogue']['documentary']=[['PREU'=>'79.00']];
blocked(409,fn()=>action($f,'complete'),'tariff drift between preview and write prevents CAS');
ok($f[1]->writes===0,'stale quote never changes WEB');
$f=fixture();action($f,'bind-approved-amount');action($f,'prepare');$f[0]->grants[$f[2]['grant_codes_by_action']['complete']]=false;
blocked(403,fn()=>action($f,'complete'),'owner revocation blocks concrete backend before price application');
ok($f[1]->writes===0,'revoked actor makes no WEB write');
foreach(['prepare','execute','fetchAll'] as $phase){
    $f=fixture();$f[0]->beginTransaction();$f[0]->failSql='SELECT o.* FROM commercial_operation';$f[0]->readFailure=$phase;
    try{blocked(503,fn()=>Fence::beforeIntent($f[0],['source_type'=>'CURS','source_id'=>'712','idpag'=>901]),'fence '.$phase.' failure never authorizes a bank entry');}
    finally{$f[0]->rollBack();}
}
echo "UC020b canonical backend / delivery / payment fence: $pass PASS / 0 FAIL (synthetic PDO, no network/DB)\n";
