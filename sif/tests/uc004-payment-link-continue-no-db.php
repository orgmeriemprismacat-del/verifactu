<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePaymentLinkService as Link;
use Prisma\Sif\Service\InvoicePaymentLinkDiagnostic as Diagnostic;
use Prisma\Sif\Service\ManualInvoiceMailCronReport as Report;
use Prisma\Sif\Service\Uc004MultilineInvoiceLinkScope as Scope;
use Prisma\Sif\Service\ManualWorkspaceInvoiceMail as Mail;

function check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS $label\n";
}
function conflict(callable $run,string $label):void{
    try{$run();}catch(SifException $e){check($e->getCode()===409,$label);return;}
    throw new RuntimeException('Unexpected success: '.$label);
}
$invoice='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$targets=['M:12'=>['kind'=>'MEMBER','id_insc'=>12,'idpag'=>101,'total'=>4000],
    'M:24'=>['kind'=>'MEMBER','id_insc'=>24,'idpag'=>102,'total'=>6000]];
$scope=['kind'=>Scope::KIND,'uuid_factura'=>$invoice,'fiscal_document'=>$invoice,'replacement_preflight_ready'=>true,
    'bank_review_required'=>false,'pending_cents'=>10000,'members'=>[
        ['id_insc'=>12,'idpag'=>101,'pending_cents'=>4000,'bank_review_required'=>false],
        ['id_insc'=>24,'idpag'=>102,'pending_cents'=>6000,'bank_review_required'=>false]],
    'target_allocations'=>['M:12'=>4000,'M:24'=>6000]];
check(Link::hasCurrentOriginalProjection($invoice,$targets,$scope),'exact original member projection proves fast path');
foreach(['kind'=>'GRUP','uuid_factura'=>'other','fiscal_document'=>'other','replacement_preflight_ready'=>false,
    'bank_review_required'=>true,'pending_cents'=>9999,'partial_coverage'=>true,'installment_excluded'=>true,
    'target_allocations'=>['M:12'=>3999,'M:24'=>6001],'members'=>[]] as $field=>$bad)
    check(!Link::hasCurrentOriginalProjection($invoice,$targets,array_replace($scope,[$field=>$bad])),'reject '.$field.' drift');
$bad=$scope;$bad['members'][0]['idpag']=999;
check(!Link::hasCurrentOriginalProjection($invoice,$targets,$bad),'reject another original IDPAG');
$bad=$scope;$bad['members'][1]=$bad['members'][0];
check(!Link::hasCurrentOriginalProjection($invoice,$targets,$bad),'reject duplicate original member');
$bad=$targets;$bad['E:2']=['kind'=>'ENTITY','total'=>100];
check(!Link::ordinaryOriginalTargets($bad),'entity line retains specialist sync');
$bad=$targets;$bad['M:24']['idpag']=101;
check(!Link::ordinaryOriginalTargets($bad),'shared IDPAG retains specialist sync');

// Exercise actual control flow with a fake scope owner only: no DB, HTTP,
// SMTP, bank reservation, token or fiscal document is created by this test.
$route=new ReflectionMethod(Link::class,'publishCurrentOrRecover');
$trace=[];
$locked=function(callable $f)use(&$trace,$scope):array{$trace[]='scope';return $f($scope,static fn()=>null);};
$sync=function()use(&$trace):array{$trace[]='sync';return [];};
$publish=function(array $s,callable $checkpoint)use(&$trace):array{$trace[]='publish';$checkpoint();return ['state'=>'ACTIVE'];};
check($route->invoke(null,$invoice,$targets,$locked,$sync,$publish)===['state'=>'ACTIVE']&&$trace===['scope','publish'],'complete ACK publishes with one locked scope and no extra projection');
$trace=[];$n=0;
$missing=function(callable $f)use(&$trace,&$n,$scope):array{$trace[]='scope';if(++$n===1)throw SifException::conflict('UC004 WEB projection needs recovery');return $f($scope,static fn()=>null);};
check($route->invoke(null,$invoice,$targets,$missing,$sync,$publish)===['state'=>'ACTIVE']&&$trace===['scope','sync','scope','publish'],'missing ACK runs existing projection once then validates again');
$trace=[];
$busy=function(callable $f)use(&$trace):array{$trace[]='scope';throw SifException::conflict('Enrollment projection already busy');};
conflict(fn()=>$route->invoke(null,$invoice,$targets,$busy,$sync,$publish),'bank or lock conflict does not trigger a projection retry');
check($trace===['scope'],'no actions after unrelated conflict');
$trace=[];
$collision=function()use(&$trace):array{$trace[]='publish';throw SifException::conflict('Original link has another cancellation owner');};
conflict(fn()=>$route->invoke(null,$invoice,$targets,$locked,$sync,$collision),'custody conflict in publication preserved');
check($trace===['scope','publish'],'never retry publication after entering its callback');
$trace=[];
$uncertain=function()use(&$trace):array{$trace[]='publish';throw SifException::conflict('UC004 WEB projection needs recovery');};
conflict(fn()=>$route->invoke(null,$invoice,$targets,$locked,$sync,$uncertain),'even ACK-looking error after publication is not retried');
check($trace===['scope','publish'],'no replay on potentially uncertain outcome');
$trace=[];$n=0;
$changed=function(callable $f)use(&$trace,&$n,$scope):array{$trace[]='scope';$s=$scope;if(++$n===1)$s['pending_cents']=9000;return $f($s,static fn()=>null);};
check($route->invoke(null,$invoice,$targets,$changed,$sync,$publish)===['state'=>'ACTIVE']&&$trace===['scope','sync','scope','publish'],'non-original economic scope retains normal projection and validation');

// Homogeneous native PACK/GRUP, one shared IDPAG, one F1, one
// physical course line split into its signed member amounts.
$sharedTargets=$targets;$sharedTargets['M:24']['idpag']=101;
$identity=['kind'=>'GRUP','uuid_operation'=>'operation-fixture','shared_idpag'=>101,'ids'=>[12,24]];
$sharedScope=['uuid_factura'=>$invoice,'kind'=>'GRUP','uuid_operation'=>'operation-fixture','shared_idpag'=>101,
    'shared_native'=>true,'replacement_preflight_ready'=>true,'bank_review_required'=>false,'pending_cents'=>10000,
    'recipient_key'=>'fixture','issue_order'=>5,'members'=>[
        ['id_insc'=>12,'idpag'=>101,'line_id'=>15,'pending_cents'=>4000,'bank_review_required'=>false],
        ['id_insc'=>24,'idpag'=>101,'line_id'=>15,'pending_cents'=>6000,'bank_review_required'=>false]],
    'shared_invoices'=>[['uuid_factura'=>$invoice,'covered_amount'=>'100.00','allocated_before'=>'0.00','issue_order'=>5,'recipient_key'=>'fixture']],
    'shared_lines'=>[
        ['uuid_factura'=>$invoice,'invoice_line_id'=>15,'id_insc'=>12,'total'=>'40.00','line_total'=>'100.00','paid_before'=>'0.00'],
        ['uuid_factura'=>$invoice,'invoice_line_id'=>15,'id_insc'=>24,'total'=>'60.00','line_total'=>'100.00','paid_before'=>'0.00']]];
check(Link::hasCurrentSharedOriginalProjection($invoice,$sharedTargets,$identity,$sharedScope),'exact native group original may reuse ACK');
check(Link::hasCurrentSharedOriginalProjection($invoice,$sharedTargets,array_replace($identity,['kind'=>'PACK']),array_replace($sharedScope,['kind'=>'PACK'])),'exact native pack original may reuse ACK');
foreach(['bank_review_required'=>true,'shared_native'=>false,'partial_coverage'=>true,'installment_excluded'=>true,'shared_prior_receipts'=>['foreign'],
    'pending_cents'=>9000,'shared_idpag'=>999,'uuid_operation'=>'foreign','shared_invoices'=>[]] as $field=>$bad)
    check(!Link::hasCurrentSharedOriginalProjection($invoice,$sharedTargets,$identity,array_replace($sharedScope,[$field=>$bad])),'shared rejects '.$field.' drift');
check(!Link::sharedOriginalTargets($targets,$identity),'different IDPAG is not a shared original');
$wrong=$sharedScope;$wrong['shared_lines'][0]['total']='39.00';
conflict(fn()=>Link::hasCurrentSharedOriginalProjection($invoice,$sharedTargets,$identity,$wrong),'shared frozen physical line must conserve amount');
$trace=[];
$lockedShared=function(callable $f)use(&$trace,$sharedScope):array{$trace[]='scope';return $f($sharedScope,static fn()=>null);};
$proof=fn(array $s):bool=>Link::hasCurrentSharedOriginalProjection($invoice,$sharedTargets,$identity,$s);
check($route->invoke(null,$invoice,$sharedTargets,$lockedShared,$sync,$publish,$proof)===['state'=>'ACTIVE']&&$trace===['scope','publish'],'shared ACK proof publishes without redundant projection');
$trace=[];
$missingProof=static function():bool{throw SifException::conflict('UC004 specialist WEB projection needs recovery');};
check($route->invoke(null,$invoice,$sharedTargets,$lockedShared,$sync,$publish,$missingProof)===['state'=>'ACTIVE']&&$trace===['scope','sync','scope','publish'],'shared ACK missing invokes canonical sync only once');
$trace=[];
conflict(fn()=>$route->invoke(null,$invoice,$sharedTargets,$lockedShared,$sync,$uncertain,$proof),'shared uncertain publication cannot retry');
check($trace===['scope','publish'],'shared custody is never replayed');

// Diagnostics must carry the actual fixed caller and phase but no exception
// text, token, UUID, or arbitrary payload fields, even in the private report.
$d=Diagnostic::failure('MAIL_PUBLISH',SifException::conflict('SENSITIVE_TOKEN_AND_ADDRESS'));
check($d['code']===409&&$d['source']===basename(__FILE__)&&$d['line']>0,'exact 409 source and stage');
check(!str_contains(json_encode($d,JSON_THROW_ON_ERROR),'SENSITIVE'),'exception text not persisted');
$ready=Mail::verifiedLinkPresentation(['uuid_factura'=>$invoice,'fiscal_document'=>$invoice,'state'=>'ACTIVE',
    'eligible'=>true,'shared_invoice_count'=>0,'pending_cents'=>10000,'url'=>'https://example.test/fixture'],$invoice,10000);
check($ready!==null&&$ready['pending']==='100.00','mail still requires verified active link');
$bad=Diagnostic::waiting('PRIVATE_TOKEN');check($bad['state']==='UNKNOWN','unknown wait state redacted');
$no=Diagnostic::normalize($d+['secret'=>'private']);check($no===$d,'diagnostic extra fields discarded');
check(Diagnostic::normalize(array_replace($d,['source'=>'/private/secrets.ini']))===null,'private path rejected');
check(Diagnostic::normalize(array_replace($d,['stage'=>'SENSITIVE']))===null,'unknown stage rejected');
$codes=['UC004_DIRECT_INVOICE_PRIMARY','UC004_DIRECT_INVOICE_COPY'];
$results=[['status'=>'WAIT_SETTLEMENT','sent'=>false,'link_wait'=>$d],['status'=>'WAIT_SETTLEMENT','sent'=>false,'link_wait'=>$d],
    ['status'=>'SENT','sent'=>true,'link_wait'=>Diagnostic::waiting('NOT_CREATED')]];
$report=Report::summarize($results,[['TEMPLATE_CODE'=>$codes[0],'STATUS'=>'PENDING','TOTAL'=>2,'DEFERRED'=>2]],$codes,$codes);
check($report['status']==='BATCH_DEFERRED'&&$report['processed']===1&&$report['wait_settlement']===2,'waiting remains pending and archive independent');
check($report['link_waits']===[$d+['count'=>2]],'aggregate 409 diagnostics without invoice identity');
$unsafe=[$d+['count'=>1,'private'=>'TOKEN'],array_replace($d,['source'=>'/private/token','count'=>1]),$d+['count'=>21]];
check(Diagnostic::sanitizeCounts($unsafe)===[$d+['count'=>1]],'recorder output whitelist and bounded counts');
$nested=Diagnostic::failure('MAIL_PUBLISH',new SifException('wrapper secret',409,new DomainException('private')));
check($nested['code']===409&&$nested['source']===basename(__FILE__)&&!str_contains(json_encode($nested),'private'),'nested conflict keeps original safe source and status');
$missing=Diagnostic::waiting('DIAGNOSTIC_MISSING');
check(Diagnostic::completeCounts(null,3)===[$missing+['count'=>3]],'missing deployment evidence explicitly classified');
check(Diagnostic::completeCounts([$d+['count'=>1,'secret'=>'private']],3)===[$d+['count'=>1],$missing+['count'=>2]],'partial diagnostics classified without payload');
check(Diagnostic::completeCounts([$d+['count'=>4]],3)===[$missing+['count'=>3]],'inconsistent reported counts not trusted');
check(Diagnostic::completeCounts([],0)===[],'no synthetic wait for completed batch');
$report=Report::summarize([['status'=>'WAIT_SETTLEMENT','sent'=>false]],[],$codes,$codes);
check($report['link_diagnostic_schema']===2&&$report['link_waits']===[$missing+['count'=>1]],'worker marks schema and preserves missing evidence');
echo "UC004 existing publication continuation and private mail diagnostics: PASS\n";
