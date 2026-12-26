<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\GroupedUc004Coverage;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\OrderedEnrollmentPaymentPlan;
use Prisma\Sif\Exception\SifException;
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(callable $fn,string $label):void {try{$fn();}catch(SifException $e){check(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
$rows=[];
foreach([[11,'Anna','Garcia','150.00'],[22,'Pol','Fernandez','120.00'],[33,'Marta','López','180.00']] as [$id,$n,$c,$amount])
    $rows[]=['ID'=>$id,'INSC_CURS'=>'0','FACTURA_RELACIONADA'=>null,'PAGAMENT'=>'0.00','A_PAGAR'=>$amount,'ANY'=>2027,'MES'=>1,'CURS'=>'TEL','NOM_CURS'=>'Dificultats de la lectoescriptura','NOM'=>$n,'COGNOMS'=>$c,'IDPAG'=>$id+100];
$b=['entity_id'=>7,'name'=>'Entitat','nif'=>'12345678Z','address'=>'Carrer','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'];
$a=new InvoiceBeforePaymentServerPayloadAssembler();$builder=new InvoiceBeforePaymentPayloadBuilder();$hash=new PayloadIdempotencyValidator();
$build=static fn(array $selection,string $detail='')=>$builder->build($a->buildInput($selection,$b,['fiscal_year'=>2026,'additional_detail'=>$detail]));
$p=$build($rows);
check(count($p['lines'])===1 && $p['lines'][0]['concept']==='Dificultats de la lectoescriptura' && $p['lines'][0]['detail']==='Realitzat per: Anna Garcia, Pol Fernandez i Marta López.','one course line, automatic participants without edition');
check($p['lines'][0]['quantity']==='1.00' && $p['lines'][0]['unit_price']==='450.00' && $p['totals']['total']==='450.00','exact aggregate total');
check($p['uc004_context']['legacy_concept2']===null && !str_contains($p['lines'][0]['detail'],'Convocatòria'),'no visible edition');
$map=GroupedUc004Coverage::validate($p);
check(array_column($map,'amount')===['150.00','120.00','180.00'] && array_keys($map)===[11,22,33],'independent immutable amounts');
$changed=$build($rows,'Referència interna de l’entitat');
check($changed['lines'][0]['detail']===$p['lines'][0]['detail']."\nReferència interna de l’entitat" && $hash->calculateHash($changed)!==$hash->calculateHash($p) && $p['idempotency_key']===$changed['idempotency_key'],'additional detail changes signed preview not identity');
$single=$build([$rows[0]]);
check(count($single['lines'])===1 && $single['lines'][0]['source_id']===11 && $single['lines'][0]['detail']==='Realitzat per: Anna Garcia.','single member keeps direct anchor');
$old=$builder->build($a->buildInput($rows,$b,['fiscal_year'=>2026]));
check(count($old['lines'])===3 && GroupedUc004Coverage::validate($old)===null,'old contract remains unchanged');
$invalid=$p;$invalid['relations'][0]['uc004_amount']='450.00';reject(fn()=>GroupedUc004Coverage::validate($invalid),'cannot allocate total to a member');
$invalid=$p;$invalid['relations'][0]['source_id']=22;reject(fn()=>GroupedUc004Coverage::validate($invalid),'duplicate member rejected');
$wrong=$rows;$wrong[1]['MES']=2;reject(fn()=>$build($wrong),'different edition rejected');
reject(fn()=>$build($rows,'<unsafe>'),'unsafe extra text rejected');
$claims=[];$rels=[];
foreach($p['relations'] as $r){$claims[]=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$r['source_id'],'IDEMPOTENCY_KEY'=>$p['idempotency_key']];$rels[]=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$r['source_id'],'RELATION_TYPE'=>'ORIGIN','IDPAG'=>(string)$r['idpag'],'ID_FACTURA_LINIA'=>'99'];}
$bound=GroupedUc004Coverage::bind($map,$claims,$rels,['ID'=>'99','TOTAL'=>'450.00'],$p['idempotency_key']);
check(array_column($bound,'ID')===['99','99','99'] && array_column($bound,'TOTAL')===['150.00','120.00','180.00'],'same anchor with distinct caps');
$rels[1]['ID_FACTURA_LINIA']='100';reject(fn()=>GroupedUc004Coverage::bind($map,$claims,$rels,['ID'=>'99'],$p['idempotency_key']),'foreign anchor rejected');
check(GroupedUc004Coverage::belongsToMember(['MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','ID_INSC_DESTI'=>'22'],22) && !GroupedUc004Coverage::belongsToMember(['MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','ID_INSC_DESTI'=>'22'],11) && GroupedUc004Coverage::belongsToMember(['MOVEMENT_TYPE'=>'REFUND_EXIT','ID_INSC_ORIGEN'=>'22'],22),'shared funds isolated per member including refund');
$plan=OrderedEnrollmentPaymentPlan::distribute('uuid',[['id'=>11,'pending'=>15000],['id'=>22,'pending'=>12000],['id'=>33,'pending'=>18000]],20000);
check(array_column($plan,'amount')===['150.00','50.00'] && array_column($plan,'inscription_id')===[11,22],'partial receipt distributes capacity');
$wire=['contract_version'=>'UC004-V5','action'=>'preview','inscription_ids'=>[11,22,33],'entity_id'=>7,'e_fact'=>0,'billing_country'=>'ES','billing_id_type'=>'NIF','mail_review'=>true,'additional_detail'=>'extra'];
check(InvoiceBeforePaymentHttpInputValidator::normalize($wire)['context']['additional_detail']==='extra','V5 signed detail retained');
$wire['contract_version']='UC004-V4';reject(fn()=>InvoiceBeforePaymentHttpInputValidator::normalize($wire),'old signed contract cannot silently discard additional detail');
