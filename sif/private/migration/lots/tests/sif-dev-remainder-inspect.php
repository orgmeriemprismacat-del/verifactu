<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require_once dirname(__DIR__).'/sif-dev-transfer.php';
require_once dirname(__DIR__).'/sif-dev-remainder-inspect-cron.php';
$C=SifDevRemainderInspect::class;$n=0;
function test(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('contract');$n++;}
function reject(callable $f,string $reason):void{try{$f();}catch(DomainException $e){test($e->getMessage()===$reason);return;}throw new RuntimeException('accepted '.$reason);}
$child='11111111-1234-1234-1234-111111111111';$parent='22222222-1234-1234-1234-222222222222';
$d=$C::detail(json_encode(['original_uuid'=>$parent,'rectificativa_uuid'=>$child,'note'=>'PRIVATE RAW VALUE','lines'=>[['id'=>1,'amount'=>'25.00']],'12345678X'=>'PERSONAL DATA']),['child_uuid'=>$child,'parent_uuid'=>$parent]);
test($d['kind']==='STRUCTURED'&&$d['fields']['$.original_uuid:PARENT_UUID']===1&&$d['fields']['$.rectificativa_uuid:CHILD_UUID']===1);
test(isset($d['fields']['$.lines[]:OBJECT'],$d['fields']['$.lines[].id:INTEGER'],$d['fields']['$.<other-key>:STRING']));
test(!str_contains(json_encode($d),$child)&&!str_contains(json_encode($d),$parent)&&!str_contains(json_encode($d),'PRIVATE RAW VALUE')&&!str_contains(json_encode($d),'PERSONAL DATA')&&!str_contains(json_encode($d),'12345678X'));
test($C::detail(null,[])['kind']==='ABSENT');
test($C::detail('Text original',[])['kind']==='TEXT_PRESERVABLE');
test($C::detail('Original UUID '.$parent,[])['kind']==='TEXT_REVIEW');
test($C::detail('{invalid}',[])['kind']==='INVALID_JSON');
test($C::detail('['.implode(',',array_fill(0,350,'1')).']',[])['kind']==='STRUCTURE_LIMIT');
test($C::scalar('UUID '.$parent,[])==='OTHER_OR_EMBEDDED_UUID');
test($C::scalar('A2024/11',[])==='DOCUMENT_NUMBER');
test($C::scalar('2024-01-01',[])==='DATE_STRING');
$link=['family'=>88,'idpag'=>7];
test($C::memberRelation(['FACTURA_RELACIONADA'=>55,'IDPAG'=>7],$link,55)==='SOURCE_FAMILY_IDPAG_MATCH');
test($C::memberRelation(['FACTURA_RELACIONADA'=>88,'IDPAG'=>9],$link,55)==='LINK_FAMILY_IDPAG_DIFFERS');
test($C::memberRelation(null,$link,55)==='ABSENT');
test($C::familySide(0,88)==='SOURCE_ZERO_LINK_POSITIVE');
$p=['table'=>'factura','entries'=>[['status'=>'CANDIDATE_REVIEW'],['status'=>'SUPPLEMENT_PRIOR_SELECTED'],['status'=>'TRANSFER_LINK_EXTRA'],['status'=>'LEGACY_INVOICE']]];
test(array_column($C::targets($p),'status')===['TRANSFER_LINK_EXTRA','LEGACY_INVOICE']);
$c=$C::emptyCounts();$c['entries']=['TRANSFER_LINK_EXTRA'=>1,'LEGACY_INVOICE'=>1];
$m=['counts'=>['factura'=>['TRANSFER_LINK_EXTRA'=>1,'LEGACY_INVOICE'=>1,'CANDIDATE_REVIEW'=>5,'SUPPLEMENT_PRIOR_SELECTED'=>193]]];
$C::reconcile($c,$m);test(true);
$c['entries']['TRANSFER_LINK_EXTRA']=2;reject(fn()=>$C::reconcile($c,$m),'REMAINDER_INSPECT_COUNT');
echo "SIF DEV REMAINDER INSPECT $n checks PASS\n";
