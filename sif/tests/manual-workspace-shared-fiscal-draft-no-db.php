<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualWorkspaceSharedFiscalDraft as Draft;
use Prisma\Sif\Exception\SifException;
function assertThat(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn):void{try{$fn();}catch(SifException){return;}throw new RuntimeException('Unexpected acceptance');}
$scope=['kind'=>'PACK','idpag'=>27,'member_ids'=>[11,12],'paid'=>'0.00','net'=>'150.00'];
$plan=['mode'=>'NONE','action'=>'PREINVOICE_CANDIDATE','new_invoice_amount'=>'150.00','receipt'=>null,'invoice_allocations'=>[]];
$obs=['coverage_state'=>'RECONCILED_OBSERVATION','scope'=>$scope,'plan'=>$plan];
assertThat(Draft::scope($obs)===$scope,'full scope');
$price=static fn($id)=>['enrollment_id'=>$id,'original_price'=>'100.00','discount'=>'25.00','net'=>'75.00'];
$pricing=['state'=>'VERIFIED_ORIGINAL_PRICE','kind'=>'PACK','idpag'=>27,'members'=>[$price(11),$price(12)]];
$tax=['iva_regim'=>'EXEMPT','exemption_reason'=>'E1'];
$line=static fn($id)=>['source_id'=>$id,'source_type'=>'INSCRIPCIO','import_base'=>'100.00','discount_amount'=>'25.00','total'=>'75.00','detail'=>'Convocatòria 2026']+$tax;
$canonical=['source_type'=>'PACK','lines'=>[$line(11),$line(12)],'totals'=>['import_base'=>'200.00','discount'=>'50.00','total'=>'150.00']];
$draft=Draft::compose($scope,$pricing,$canonical,[11=>'Curs A',12=>'Curs B']);
assertThat(array_column($draft['lines'],'total')===['100.00','100.00','-50.00'],'separate lines');
assertThat(!isset($draft['lines'][2]['source_id'])&&array_column($draft['shares'],'net')===['75.00','75.00'],'attribution stays net');
assertThat($draft['total']==='150.00','net fiscal total');
reject(fn()=>Draft::compose($scope,$pricing,$canonical,[11=>'Curs A']));
reject(fn()=>Draft::compose($scope,array_replace($pricing,['members'=>[$price(11),$price(11)]]),$canonical,[11=>'A',12=>'B']));
reject(fn()=>Draft::scope(array_replace($obs,['scope'=>array_replace($scope,['paid'=>'10.00'])])));
reject(fn()=>Draft::scope(array_replace($obs,['plan'=>array_replace($plan,['new_invoice_amount'=>'75.00'])])));
$group=Draft::compose(array_replace($scope,['kind'=>'GRUP']),array_replace($pricing,['kind'=>'GRUP']),array_replace($canonical,['source_type'=>'GRUP']),[11=>'A',12=>'B']);
assertThat($group['lines'][2]['concept']==='Descompte del grup','group discount');
echo "PASS shared manual fiscal draft\n";

use Prisma\Sif\Service\ManualWorkspaceSharedFiscalCommand as Cmd;
$op='645025fc-10d7-4e44-8000-1151265bfccd';
$frozen=['fiscal'=>['uuid_operation'=>$op,'source_type'=>'PACK','issued_coverage'=>[],'paid_before'=>'0.00','contract_total'=>'150.00'],
    'recipient_key'=>'NIF:12345678Z','lines'=>[]];
foreach([11,12] as $idx=>$id)$frozen['lines'][]=['id_insc'=>$id,'uuid_line'=>sprintf('645025fc-10d7-4e44-8000-1151265bfc%02d',$idx),
    'gross_amount'=>'100.00','discount_amount'=>'25.00','net_amount'=>'75.00','covered_before'=>'0.00',
    'discount_materialized_before'=>'0.00','recipient_key'=>'NIF:12345678Z','tax_regime'=>'EXEMPT','exemption_reason'=>'E1'];
$payload=['uuid_operation'=>$op,'billing'=>['nif'=>'12345678Z'],'lines'=>$draft['lines'],'totals'=>$canonical['totals']];
$bound=Cmd::bindFullCoverage($payload,$scope,$draft['shares'],$frozen);
assertThat(array_column($bound['shared_net_line_links'],'net_amount')===['75.00','75.00'],'exact shared net links');
assertThat(!isset($bound['lines'][2]['uuid_operation_line']),'discount not assigned');
$bad=$frozen;$bad['lines'][0]['covered_before']='1.00';reject(fn()=>Cmd::bindFullCoverage($payload,$scope,$draft['shares'],$bad));
$bad=$frozen;$bad['lines'][0]['discount_amount']='24.00';reject(fn()=>Cmd::bindFullCoverage($payload,$scope,$draft['shares'],$bad));
$bad=$frozen;$bad['lines'][0]['recipient_key']='NIF:OTHER';reject(fn()=>Cmd::bindFullCoverage($payload,$scope,$draft['shares'],$bad));
assertThat(!Cmd::enabled(['env'=>'development']),'terminal release off');
echo "PASS shared manual full graph and fail closed policy\n";

$transfer=['mode'=>'TRANSFER','owner'=>'SHARED_RECEIPT','action'=>'ISSUE_INVOICE_FOR_UNBILLED_RECEIPT',
    'receipt'=>null,'invoice_allocations'=>[],'collection_amount'=>'50.00','new_invoice_amount'=>'50.00'];
assertThat(Draft::scope(array_replace($obs,['plan'=>$transfer]))===$scope,'first partial shared scope');
$first=Draft::fraction($scope,$draft,'50.00',null);
assertThat(array_column($first['lines'],'total')===['66.66','-16.66'],'first fraction cumulative rounding');
assertThat($first['shares']===[['enrollment_id'=>11,'net'=>'50.00','discount'=>'16.66']],'ordered net');
$firstPayload=['uuid_operation'=>$op,'billing'=>['nif'=>'12345678Z'],'lines'=>$first['lines'],'totals'=>$first['totals']];
$linked=Cmd::bindFraction($firstPayload,$scope,$draft,$frozen);
assertThat(array_column($linked['shared_net_line_links'],'net_amount')===['50.00'],'first partial immutable links');
$after=$frozen;$after['fiscal']['paid_before']='50.00';$after['lines'][0]['covered_before']='50.00';
$after['lines'][0]['discount_materialized_before']='16.66';$laterScope=array_replace($scope,['paid'=>'50.00']);
$second=Draft::fraction($laterScope,$draft,'100.00',$after);
assertThat(array_column($second['lines'],'total')===['33.34','100.00','-33.34'],'remaining discount cent and net close');
assertThat(array_column($second['shares'],'net')===['25.00','75.00'],'second fraction ordered across members');
$bad=$after;$bad['lines'][0]['discount_materialized_before']='16.67';reject(fn()=>Draft::fraction($laterScope,$draft,'100.00',$bad));
reject(fn()=>Draft::fraction($laterScope,$draft,'100.01',$after));
$mixed=array_replace($transfer,['action'=>'ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER','collection_amount'=>'100.00',
    'new_invoice_amount'=>'75.00','invoice_allocations'=>[['uuid_factura'=>$op,'amount'=>'25.00']]]);
assertThat(Draft::scope(array_replace($obs,['scope'=>$laterScope,'plan'=>$mixed]))===$laterScope,'mixed prior assignment and invoice');
reject(fn()=>Draft::scope(array_replace($obs,['scope'=>$laterScope,'plan'=>array_replace($mixed,['collection_amount'=>'99.99'])])));
echo "PASS shared manual fractions and mixed receipt\n";

use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository as RC;
$original=RC::billingIdentity(['nif'=>'12345678Z','name'=>'Persona original']);
$entity=RC::billingIdentity(['nif'=>'B12345678','name'=>'Entitat fiscal']);
assertThat(RC::canSelect($entity,$original,null),'first alternate recipient');
$empty=['recipient_identity'=>$original,'recipient_binding'=>null,'fiscal'=>['paid_before'=>'0.00','issued_coverage'=>[]]];
assertThat(RC::canSelect($entity,$original,$empty),'untouched operation alternate recipient');
$paid=$empty;$paid['fiscal']['paid_before']='0.01';assertThat(!RC::canSelect($entity,$original,$paid),'paid scope cannot adopt alternate recipient');
$issued=$empty;$issued['fiscal']['issued_coverage']=[['uuid_factura'=>$op]];
assertThat(!RC::canSelect($entity,$original,$issued),'issued recipient cannot change');
$bound=$issued;$bound['recipient_identity']=$entity;$bound['recipient_binding']=$entity;
assertThat(RC::canSelect($entity,$original,$bound),'same bound recipient later fraction');
assertThat(!RC::canSelect($original,$original,$bound),'no silent reversion to participant');
assertThat(!RC::canSelect(RC::billingIdentity(['nif'=>'B12345678','name'=>'Other name']),$original,$bound),'bound legal name must match');
echo "PASS shared manual fiscal receiver admission\n";
$binding=['uuid_operation'=>$op,'scope'=>$scope,'identity'=>array_reverse($entity,true)];
$dispatch=['scope'=>$scope,'prior_allocations'=>[],'recipient_identity'=>$entity];
assertThat(RC::validateRecipientBinding($op,$binding,$dispatch,'PACK_PAYMENT','IDPAG:27|PACK:44')===$entity,'JSON field order independent');
reject(fn()=>RC::validateRecipientBinding($op,$binding,$dispatch,'PACK_PAYMENT','IDPAG:28|PACK:44'));
reject(fn()=>RC::validateRecipientBinding($op,$binding,null,'PACK_PAYMENT','IDPAG:27|PACK:44'));
reject(fn()=>RC::validateRecipientBinding($op,$binding,array_replace($dispatch,['recipient_identity'=>$original]),'PACK_PAYMENT','IDPAG:27|PACK:44'));
use Prisma\Sif\Service\SharedReceiptCommercialParticipantPolicy as Participant;
$party=['PARTY_KEY'=>'pack-party','PARTY_ROLE'=>'PAYER','NIF_CIF'=>'12345678Z'];
$products=[];foreach([11,12] as $i)$products[]=['LINE_TYPE'=>'PRODUCT','PARTICIPANT_PARTY_KEY'=>'pack-party','PARTY_KEY'=>'pack-party','PARTY_ROLE'=>'PAYER','NET_AMOUNT'=>'75.00','SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$i])];
$fiscal=['source_type'=>'PACK','contract_total'=>'150.00','recipient_key'=>$entity['recipient_key']];
$resolved=(new Participant())->resolve($fiscal,'IDPAG:27|PACK:44',$party,$products,27,$entity['recipient_key']);
assertThat($resolved['recipient_key']===$entity['recipient_key']&&array_column($resolved['participants'],'id_insc')===[11,12],'separate fiscal choice leaves participants unchanged');
reject(fn()=>(new Participant())->resolve($fiscal,'IDPAG:27|PACK:44',$party,$products,27));
echo "PASS bound fiscal recipient journal and independent commercial participant validation\n";
