<?php
declare(strict_types=1);
use Prisma\Sif\Service\StudentWalletFiscalHandoff as Fiscal;
use Prisma\Sif\Service\StudentWalletDirectTransfer as Wallet;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void{global $n;if(!$b)throw new RuntimeException('Unexpected FAC044 fiscal result '.($n+1));$n++;}
function reject(Closure $f):void{try{$f();}catch(DomainException $e){ck(true);return;}throw new RuntimeException('Expected REVIEW');}
function u(int $id):string{return sprintf('11111111-1111-4111-8111-%012d',$id);}
$l1=u(1);$l2=u(2);$l3=u(3);$o1=u(4);$o2=u(5);$r1=u(6);$r2=u(7);$f1=u(8);$f2=u(9);$cl1=u(10);$cl2=u(11);$request=u(12);
$a=['schema'=>Fiscal::APPROVAL,'request_id'=>$request,'actor_id'=>'actor','origin'=>42,'destination'=>43,
    'fiscal_resolved'=>true,'scope_sha256'=>str_repeat('a',64),'approval_ref'=>'REF',
    'valid_from'=>'2026-12-27 00:00:00.000000','valid_until'=>'2026-12-29 00:00:00.000000',
    'parts'=>[$l1=>1100,$l2=>900,$l3=>500],'destinations'=>[$l1=>$f1,$l2=>$f2,$l3=>$f2],
    'requires_invoice_scope'=>true,'fiscal_documents'=>['corrections'=>[
        $o1=>['rectification_invoice_uuid'=>$r1,'classification_event_uuid'=>$cl1],
        $o2=>['rectification_invoice_uuid'=>$r2,'classification_event_uuid'=>$cl2]]]];
$now='2026-12-28 00:00:00.000000';
$a=Wallet::approval($a,$request,'actor',42,43,$now);
$scope=['parts'=>$a['parts'],'attributions'=>[$l1=>['current_invoice_uuid'=>$o1],$l2=>['current_invoice_uuid'=>$o1],$l3=>['current_invoice_uuid'=>$o2]]];
$p=Fiscal::partition($a,$scope);
ck($p['original_cents']===[$o1=>2000,$o2=>500]);
ck($p['replacement_cents']===[$f1=>1100,$f2=>1400]);ck($p['pairs']===[$o1=>[$f1,$f2],$o2=>[$f2]]);
reject(fn()=>Fiscal::partition(array_replace($a,['parts'=>[$l1=>1100]]),$scope));
reject(fn()=>Fiscal::partition(array_replace($a,['destinations'=>[$l1=>$r1,$l2=>$f2,$l3=>$f2]]),$scope));
reject(fn()=>Fiscal::partition(array_replace($a,['fiscal_documents'=>['corrections'=>[$o1=>$a['fiscal_documents']['corrections'][$o1]]]]),$scope));
reject(fn()=>Fiscal::envelope(['corrections'=>[$o1=>['rectification_invoice_uuid'=>$r1,'classification_event_uuid'=>$cl1],
    $o2=>['rectification_invoice_uuid'=>$r1,'classification_event_uuid'=>$cl2]]]));
reject(fn()=>Wallet::approval(array_replace($a,['schema'=>'FAC044_FREE_SCOPED_APPROVAL_V1']),$request,'actor',42,43,$now));
reject(fn()=>Wallet::approval(array_replace($a,['fiscal_resolved'=>false]),$request,'actor',42,43,$now));
reject(fn()=>Wallet::approval($a,$request,'actor',43,42,$now));
$orig=['TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'RECTIFIED','BILLING_NIF_CIF'=>'TEST','TOTAL'=>'50.00'];
$r=['TIPUS_FACTURA'=>'R1','ESTAT_FACTURA'=>'ISSUED','BILLING_NIF_CIF'=>'TEST','TOTAL'=>'-20.00'];
$f=['TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','BILLING_NIF_CIF'=>'TEST','TOTAL'=>'11.00'];
Fiscal::assertDocuments($orig,$r,$f,2000,1100);ck(true);
Fiscal::assertDocuments(array_replace($orig,['ESTAT_FACTURA'=>'ISSUED']),$r,$f,2000,1100);ck(true);
reject(fn()=>Fiscal::assertDocuments($orig,array_replace($r,['TOTAL'=>'-50.00']),$f,2000,1100));
reject(fn()=>Fiscal::assertDocuments($orig,$r,array_replace($f,['TOTAL'=>'11.01']),2000,1100));
reject(fn()=>Fiscal::assertDocuments($orig,$r,array_replace($f,['BILLING_NIF_CIF'=>'ALIEN']),2000,1100));
reject(fn()=>Fiscal::assertDocuments($orig,$r,array_replace($f,['ESTAT_FACTURA'=>'RECTIFIED']),2000,1100));
if(in_array('sqlite',PDO::getAvailableDrivers(),true)){
    $db=new class('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]) extends PDO{
        public function prepare(string $sql,array $opts=[]):PDOStatement|false
        {return parent::prepare(str_replace(' FOR UPDATE','',$sql),$opts);}
    };
    $db->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,REQUEST_ID TEXT,CORRELATION_ID TEXT,CAUSATION_ID TEXT,
        ACTION TEXT,RESULT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,SOURCE_ENVIRONMENT TEXT,SOURCE_CHANNEL TEXT,ACTOR_TYPE TEXT,
        ACTOR_ID TEXT,ACTOR_ROLE TEXT,REASON_CODE TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT,ERROR_CODE TEXT,OCCURRED_AT TEXT)');
    $audit=['request_id'=>$request,'correlation_id'=>$request,'source_environment'=>'DEVELOPMENT','source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>'actor'];
    $d=u(99);
    $db->beginTransaction();Fiscal::record($db,$request,$p,$d,$audit);Fiscal::verify($db,$request,$p,$d);ck(true);
    ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===6);
    reject(fn()=>Fiscal::record($db,u(13),$p,u(98),$audit));
    reject(fn()=>Fiscal::verify($db,$request,array_replace($p,['replacement_cents'=>[$f1=>1101,$f2=>1399]]),$d));
    reject(fn()=>Fiscal::verify($db,u(13),$p,$d));
    $db->rollBack();ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);
    $db->beginTransaction();Fiscal::record($db,$request,$p,$d,$audit);$db->commit();
    $db->beginTransaction();Fiscal::verify($db,$request,$p,$d);ck(true);$db->rollBack();
}
echo "FAC044 fiscal handoff: $n assertions PASS\n";

$lines=[['member'=>42,'line_id'=>101,'cents'=>5000],['member'=>44,'line_id'=>102,'cents'=>6000]];
$proof=['schema'=>'SPECIALIST_LINE_CHAIN_V1','original'=>$o1,'history'=>str_repeat('a',64),'mode'=>'DIFERENCIES',
    'before'=>['50.00','60.00'],'after'=>['30.00','60.00'],'scope'=>[['line_index'=>1,'final_amount'=>'30.00']]];
$family=[42=>'2027:01:TEST',44=>'2027:02:TEST'];
Fiscal::assertSharedReduction($o1,42,$family,$lines,$proof,[101=>2000],2000);ck(true);
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,array_replace($proof,['after'=>['40.00','50.00']]),[101=>2000],2000));
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,$proof,[102=>2000],2000));
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,array_replace($proof,['before'=>['49.00','61.00']]),[101=>2000],2000));
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,array_replace($proof,['scope'=>[['line_index'=>2,'final_amount'=>'30.00']]]),[101=>2000],2000));
echo "FAC044 shared native line correction: $n assertions PASS (cumulative)\n";

use Prisma\Sif\Service\FiscalCorrectionCaseSource as CaseSource;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Exception\SifException;
$native=['schema'=>'SPECIALIST_LINE_CHAIN_V1','original'=>$o1,'history'=>str_repeat('a',64),'scope'=>$proof['scope'],'mode'=>'DIFERENCIES','type'=>'R1'];
$correction=['reason'=>'SPECIALIST_LINE_CORRECTION','specialist_line_scope'=>$native];
ck(CaseSource::rectificationReference($request,$o1,$correction)==='SPECIALIST-CHAIN:'.(new PayloadIdempotencyValidator())->calculateHash($native));
ck(CaseSource::rectificationReference($request,$o1,['reason'=>'DOCUMENTED_MANUAL_RECTIFICATION'])==='UC074:'.$request);
try{CaseSource::rectificationReference($request,$o2,$correction);throw new RuntimeException('Swapped native scope accepted');}
catch(SifException $ex){ck(true);}
echo "FAC044 shared native correction and UC074 case reference: $n assertions PASS (cumulative)\n";

// Successive lines must use the native current net, not the immutable gross.
$second=array_replace($proof,['before'=>['30.00','60.00'],'after'=>['10.00','60.00'],
    'scope'=>[['line_index'=>1,'final_amount'=>'10.00']]]);
Fiscal::assertSharedReduction($o1,42,$family,$lines,$second,[101=>2000],2000,[3000,6000]);ck(true);
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,$second,[101=>2000],2000,[5000,6000]));
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,$proof,[101=>2000],2000,[3000,6000]));
$members=[42=>['ID'=>101,'TOTAL'=>'50.00'],44=>['ID'=>101,'TOTAL'=>'60.00']];
$before=[42=>'30.00',44=>'60.00'];
$group=['schema'=>'UC004_MEMBER_CORRECTION_V1','original'=>$o1,'mode'=>'DIFERENCIES',
    'before'=>$before,'after'=>[42=>'10.00',44=>'60.00']];
Fiscal::assertGroupedReduction($o1,42,$members,$before,$group,[101=>2000],2000);ck(true);
reject(fn()=>Fiscal::assertGroupedReduction($o1,42,$members,$before,array_replace($group,['after'=>[42=>'20.00',44=>'50.00']]),[101=>2000],2000));
reject(fn()=>Fiscal::assertGroupedReduction($o1,42,$members,[42=>'50.00',44=>'60.00'],$group,[101=>2000],2000));
reject(fn()=>Fiscal::assertGroupedReduction($o1,42,$members,$before,$group,[102=>2000],2000));
reject(fn()=>Fiscal::assertGroupedReduction($o1,42,$members,$before,array_replace($group,['after'=>[42=>'10.00']]),[101=>2000],2000));
reject(fn()=>Fiscal::assertGroupedReduction($o1,42,$members,$before,array_replace($group,['after'=>[42=>'10.00',44=>'60.00',45=>'0.00']]),[101=>2000],2000));
echo "FAC044 successive and consolidated member reductions: $n assertions PASS (cumulative)\n";


// A single native handoff still needs the last correction. A signed parent
// may consume a complete suffix, in native order, never omit a later R.
$history=[u(90)=>['mode'=>'DIFERENCIES'],$r1=>['mode'=>'DIFERENCIES'],$r2=>['mode'=>'DIFERENCIES']];
$batch=[42=>$r1,44=>$r2];
ck(Fiscal::correctionPrefix($history,$r1,$batch)===[u(90)=>$history[u(90)]]);
ck(Fiscal::correctionPrefix($history,$r2,$batch)===array_slice($history,0,2,true));
ck(Fiscal::correctionPrefix($history,$r2)===array_slice($history,0,2,true));
reject(fn()=>Fiscal::correctionPrefix($history,$r1));
reject(fn()=>Fiscal::correctionPrefix($history,$r1,[42=>$r1,44=>u(90)]));
reject(fn()=>Fiscal::correctionPrefix($history+[u(91)=>['mode'=>'DIFERENCIES']],$r1,$batch));
reject(fn()=>Fiscal::correctionPrefix($history,$r1,[42=>$r1,44=>$r1]));
reject(fn()=>Fiscal::correctionPrefix($history,$r1,[42=>$r2,44=>u(90)]));
reject(fn()=>Fiscal::correctionPrefix(array_intersect_key($history,[$r1=>true]),$r1,$batch));
echo "FAC044 coordinated correction suffix: $n assertions PASS (cumulative)\n";

// A single joint R has two distinct native line/member reductions. Each
// child proves its own selected lots; unknown sibling reductions fail.
$jointProof=array_replace($proof,['after'=>['30.00','40.00'],'scope'=>[
    ['line_index'=>1,'final_amount'=>'30.00'],['line_index'=>2,'final_amount'=>'40.00']]]);
ck(Fiscal::assertSharedReduction($o1,42,$family,$lines,$jointProof,[101=>2000],2000,null,[42,44])===[42=>2000,44=>2000]);
ck(Fiscal::assertSharedReduction($o1,44,$family,$lines,$jointProof,[102=>2000],2000,null,[42,44])===[42=>2000,44=>2000]);
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,$jointProof,[101=>2000],2000));
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,$jointProof,[101=>2000],2000,null,[42,45]));
reject(fn()=>Fiscal::assertSharedReduction($o1,42,$family,$lines,$jointProof,[101=>1999],1999,null,[42,44]));
$jointGrouped=array_replace($group,['before'=>[42=>'50.00',44=>'60.00'],'after'=>[42=>'30.00',44=>'40.00']]);
ck(Fiscal::assertGroupedReduction($o1,42,$members,$jointGrouped['before'],$jointGrouped,[101=>2000],2000,[42,44])===[42=>2000,44=>2000]);
ck(Fiscal::assertGroupedReduction($o1,44,$members,$jointGrouped['before'],$jointGrouped,[101=>2000],2000,[42,44])===[42=>2000,44=>2000]);
reject(fn()=>Fiscal::assertGroupedReduction($o1,42,$members,$jointGrouped['before'],$jointGrouped,[101=>2000],2000));
reject(fn()=>Fiscal::assertGroupedReduction($o1,42,$members,$jointGrouped['before'],$jointGrouped,[101=>2000],2000,[42,45]));
ck(Fiscal::correctionPrefix($history,$r2,[42=>$r2,44=>$r2],true)===array_slice($history,0,2,true));
reject(fn()=>Fiscal::correctionPrefix($history,$r1,[42=>$r1,44=>$r1],true));
reject(fn()=>Fiscal::correctionPrefix($history,$r2,[42=>$r1,44=>$r2],true));

$batch=u(95);$request42=\Prisma\Sif\Service\StudentWalletMultiOriginTransfer::childRequest($batch,42);
$request44=\Prisma\Sif\Service\StudentWalletMultiOriginTransfer::childRequest($batch,44);
$joint=['parent_request'=>$batch,'owner_request'=>$request44,'rectification'=>$r1,'classification'=>$cl1,
    'member_cents'=>[42=>2000,44=>2000],'kind'=>'SPECIALIST_LINE_CHAIN_V1'];
$facts=[42=>['corrections'=>[$o1=>['rectification_invoice_uuid'=>$r1,'classification_event_uuid'=>$cl1]],
    'original_cents'=>[$o1=>2000],'replacement_cents'=>[$f1=>2000],'scoped_originals'=>[$o1],
    'batch_shared_originals'=>[$o1=>[42=>$r1,44=>$r1]],'joint_corrections'=>[$o1=>$joint]]];
$facts[44]=array_replace($facts[42],['replacement_cents'=>[$f2=>2000]]);
ck(Fiscal::jointClaims($facts[42],$request42,$batch)===[$o1=>$joint]);
reject(fn()=>Fiscal::jointClaims($facts[42],$request42,u(96)));
reject(fn()=>Fiscal::jointClaims($facts[42],u(96),$batch));
if(isset($db)){
    $db->exec('DELETE FROM sif_audit_event');
    $db->beginTransaction();
    Fiscal::record($db,$request42,$facts[42],u(96),$audit);
    Fiscal::verify($db,$request42,$facts[42],u(96));
    ck((int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FAC044_CLAIM_RECTIFICATION'")->fetchColumn()===0);
    Fiscal::record($db,$request44,$facts[44],u(97),$audit);
    Fiscal::verify($db,$request44,$facts[44],u(97));
    ck((int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FAC044_CLAIM_ORIGINAL'")->fetchColumn()===1);
    ck((int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FAC044_CLAIM_RECTIFICATION'")->fetchColumn()===1);
    ck((int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FAC044_CLAIM_REPLACEMENT'")->fetchColumn()===2);
    $db->rollBack();ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);
}
echo "FAC044 joint R per-member proof and exclusive claim: $n assertions PASS (cumulative)\n";
