<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceDuplicateAnnotationPolicy as Policy;
use Prisma\Sif\Service\HistoricalInvoiceDuplicateReadModel as ReadModel;

$checks=0;
function check(bool $ok,string $label): void { global $checks;$checks++;if(!$ok)throw new RuntimeException($label); }
function rejects(callable $call,string $label): void {
    try{$call();}catch(Throwable){check(true,$label);return;}check(false,$label);
}
check(PHP_SAPI==='cli','CLI_TEST_REQUIRED');
rejects(fn()=>Policy::fromJson('{}',str_repeat('0',64)),'unreviewed digest rejected');
rejects(fn()=>Policy::fromJson('{}','invalid'),'invalid digest rejected');
rejects(fn()=>Policy::assertApprovedSourceBinding(['members'=>[]]),'unreviewed group rejected');
check(Policy::hash(['b'=>2,'a'=>['y'=>true,'x'=>1]])===Policy::hash(['a'=>['x'=>1,'y'=>true],'b'=>2]),'canonical object hashing');
check(Policy::hash(['a'=>[1,2]])!==Policy::hash(['a'=>[2,1]]),'member order remains material');
check(json_encode(Policy::canonical(['b'=>2,'a'=>['d'=>4,'c'=>3]]))==='{"a":{"c":3,"d":4},"b":2}',
    'operational snapshot canonical serialization');

function invoice(string $uuid,string $amount,?array $annotation=null,bool $historical=true,bool $rectifying=true): array {
    return ['invoice'=>['uuid_factura'=>$uuid,'is_historical'=>$historical,'is_rectificative'=>$rectifying,
        'totals'=>['total'=>$amount],'historical_annulment'=>$annotation]];
}
function annotation(string $group,bool $included,string $amount): array {
    return ['classification'=>'SAME_HISTORICAL_ANNULMENT','group_reference'=>$group,
        'counted_in_historical_annulment'=>$included,'raw_document_total'=>$amount,
        'historical_effective_annulment_amount'=>$included?$amount:'0.00','bank_refund_inferred'=>false];
}
$views=[invoice('one','-50.00',annotation('group',true,'-50.00')),
    invoice('two','-50.00',annotation('group',false,'-50.00')),invoice('three','-30.00'),
    invoice('live','-90.00',null,false),invoice('ordinary','125.00',null,true,false),invoice('zero','0.00')];
$r=ReadModel::summarizeAuthorizedInvoices($views);
check($r['raw_historical_rectification_document_total']==='-130.00','raw signed documents preserved');
check($r['historical_effective_annulment_total']==='-80.00','repeated annulment counted once');
check($r['document_count']===4&&$r['annotated_document_count']===2,'zero and every raw historical R retained');
check($r['bank_refund_total_inferred']===false,'documentary sum is not a bank refund');
check($r['scope']==='AUTHORIZED_DOCUMENTS_ONLY','authorization scope retained');
check($views[1]['invoice']['totals']['total']==='-50.00','duplicate raw total never zeroed');
check(ReadModel::summarizeAuthorizedInvoices([])['historical_effective_annulment_total']==='0.00','empty view');
check(ReadModel::summarizeAuthorizedInvoices([['invoice'=>['is_historical'=>true,'is_rectificative'=>true]]])['document_count']===0,
    'minimal projection without amounts does not expose totals');
rejects(fn()=>ReadModel::summarizeAuthorizedInvoices([$views[0],$views[0]]),'same UUID not counted twice');
rejects(fn()=>ReadModel::summarizeAuthorizedInvoices([invoice('a','-50.00',annotation('g',true,'-50.00')),
    invoice('b','-50.00',annotation('g',true,'-50.00'))]),'two representatives rejected');
$bad=annotation('g',false,'-50.00');$bad['historical_effective_annulment_amount']='-50.00';
rejects(fn()=>ReadModel::summarizeAuthorizedInvoices([invoice('b','-50.00',$bad)]),'forged duplicate contribution rejected');
$bad=annotation('g',false,'-50.00');$bad['bank_refund_inferred']=true;
rejects(fn()=>ReadModel::summarizeAuthorizedInvoices([invoice('b','-50.00',$bad)]),'bank inference rejected');
$bad=annotation('g',false,'-40.00');
rejects(fn()=>ReadModel::summarizeAuthorizedInvoices([invoice('b','-50.00',$bad)]),'changed raw amount rejected');
rejects(fn()=>ReadModel::summarizeAuthorizedInvoices([invoice('x','1e3')]),'exponential amount rejected');

// Optional private qualification of the exact reviewed artifact; never a DB call.
if(count($argv)!==1) {
    check(count($argv)===3&&str_starts_with($argv[1],'--artifact-file=')&&str_starts_with($argv[2],'--artifact-sha256='),
        'exact private test arguments');
    $path=substr($argv[1],16);$sha=substr($argv[2],18);
    check(realpath($path)===$path&&is_file($path)&&!is_link($path)&&(fileperms($path)&0077)===0,
        'actual private regular file');
    $bytes=file_get_contents($path);check(is_string($bytes),'private artifact bytes');
    $policy=Policy::fromJson($bytes,$sha);
    check(count($policy->groups())===4&&count($policy->documents())===13,'real four groups and thirteen reviewed source documents');
    check(count(Policy::APPROVED_MEMBER_IDENTITY_SHA256)===9,'exact nine documentary annotations');
    foreach($policy->groups() as $group) {
        Policy::assertApprovedSourceBinding(Policy::sourceBinding($group,$policy->documents()));check(true,'real reviewed group binding');
    }
    $changed=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);$changed['groups'][0]['representative_legacy_id']=123456789;
    $changed=json_encode($changed,JSON_THROW_ON_ERROR);
    rejects(fn()=>Policy::fromJson($changed,hash('sha256',$changed)),'altered reviewed representative rejected despite rehash');
}
echo json_encode(['status'=>'PASS','checks'=>$checks,'PDO_loaded'=>class_exists('PDO',false),
    'SQL_executed'=>false,'artifact_qualified'=>count($argv)!==1],JSON_THROW_ON_ERROR),"\n";
