<?php
declare(strict_types=1);
// Unit contract: real assembler, validation and mail rendering. No DB, payment, SMTP or fiscal issuance.
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../intranet/app/SifUc004IssueRequestValidator.php';
use Prisma\Sif\Service\{Uc004MultilineModel as Model,Uc004InvoicePresentation as Presentation,InvoiceBeforePaymentServerPayloadAssembler as Assembler,InvoiceBeforePaymentPayloadBuilder as Builder,ManualWorkspaceInvoiceMail as Mail,PayloadIdempotencyValidator as Hash};
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$base=['INSC_CURS'=>'0','FACTURA_RELACIONADA'=>null,'PAGAMENT'=>'0.00','A_PAGAR'=>'77.00','ANY'=>2027,
    'MES'=>'01','CURS'=>'C01','NOM_CURS'=>'Formació de prova unitària','HORES'=>'30'];
$rows=[['ID'=>11,'IDPAG'=>50,'NOM'=>'Participant','COGNOMS'=>'A']+$base,
    ['ID'=>22,'IDPAG'=>50,'NOM'=>'Participant','COGNOMS'=>'B']+$base];
$billing=['entity_id'=>7,'name'=>'Entitat de prova','nif'=>'12345678Z','address'=>'Carrer de prova 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'unit@example.invalid'];
$draft=['course_discount'=>'0.00','free_lines'=>[],'course_text'=>['concept'=>'Curs editat','detail'=>'Detall editat per Gestió']];
$context=['additional_detail'=>'','fiscal_year'=>2027,'multiline'=>$draft,'group_original_pricing'=>[
    ['id_insc'=>11,'base'=>'90.00','discount'=>'13.00','net'=>'77.00'],['id_insc'=>22,'base'=>'90.00','discount'=>'13.00','net'=>'77.00']]];
check(Model::normalize($draft)===SifUc004IssueRequestValidator::normalizeMultiline($draft),'Intranet and PAY normalize identical signed course text');
$p=(new Builder())->build((new Assembler())->buildInput($rows,$billing,$context));
$display=Presentation::freeze($p);
check(count($p['lines'])===1&&$p['lines'][0]['total']==='154.00'&&$p['lines'][0]['concept']==='Curs editat','Immutable course capacity remains net and edited wording is fiscal');
check(count($display['lines'])===2&&$display['lines'][0]['quantity']==='2.00'&&$display['lines'][0]['unit_price']==='90.00'&&$display['lines'][0]['total']==='180.00'&&$display['lines'][1]['total']==='-26.00','Document two original units and separate discount');
check($display['participants']===['Participant A','Participant B'],'Individual participants derive from source rows, not edited detail');
$bad=$p;$bad['lines'][0]['detail']='Other';
try{Model::validate($bad);throw new LogicException('Unaccepted edited detail allowed');}catch(\Prisma\Sif\Exception\SifException $e){check(true,'Tampered fiscal line rejected');}
$prepared=['payload'=>$p,'fingerprint'=>(new Hash())->calculateHash($p)];
$m=Mail::directDrafts($prepared)['CONTACT'];
check($m['subject']==='Factura de formació · PrisMa'&&str_contains($m['html'],'<li>Participant A</li><li>Participant B</li>')&&!str_contains($m['html'],'Import de la línia:'),'Correct mail subject and one participant per list row');
check(str_contains($m['html'],'Departament de Gestió')&&str_contains($m['html'],'Beneficiari:')&&!str_contains($m['html'],'href=\'[')&&!str_contains($m['html'],'href="https://pay'),'Shared bank template and no preview bearer');
$frozen=['billing'=>$p['billing'],'lines'=>$p['lines'],'totals'=>$p['totals'],'uc004_presentation'=>$display];
$method=new ReflectionMethod(Mail::class,'confirmDirectSelection');
$choice=$method->invoke(null,$frozen,['destination'=>'CONTACT','fingerprint'=>$m['fingerprint']]);
check($choice['recipient_hash']===hash('sha256','unit@example.invalid'),'Frozen ALTA reproduces the exact reviewed mail digest');
$version=(new ReflectionMethod(Mail::class,'directVersion'))->invoke(null,$frozen,$choice);
check($version==='v7','New delivery version selected without changing old v5 hashes');
