<?php
declare(strict_types=1);
// Unit contract fixture only: use the real PHP preparation and response
// serialization on already-read example values. No PDO, HTTP or business action.
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService as Preparation;
use Prisma\Sif\Service\InvoiceBeforePaymentCommandService as Command;
use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler as Assembler;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder as Builder;
use Prisma\Sif\Service\PayloadIdempotencyValidator as Fingerprint;

$prep=new Preparation(new InvoiceBeforePaymentSelectionRepository(),new InvoiceBeforePaymentBillingPartyRepository(),
    new Assembler(),new Builder(),new Fingerprint());
$assemble=new ReflectionMethod(Preparation::class,'assemblePrepared');
$recipient=['billing_country'=>'ES','billing_id_type'=>'NIF'];
$billing=['entity_id'=>7,'name'=>'Entitat de prova unitària','nif'=>'12345678Z','address'=>'Carrer de prova 1',
    'cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'test@example.invalid'];
$base=['INSC_CURS'=>'0','FACTURA_RELACIONADA'=>null,'PAGAMENT'=>'0.00','A_PAGAR'=>'77.00','ANY'=>2027,
    'MES'=>'01','CURS'=>'C01','NOM_CURS'=>'Curs de prova unitària','HORES'=>'30'];
$rows=[
    ['ID'=>11,'IDPAG'=>50,'NOM'=>'Participant','COGNOMS'=>'A']+$base,
    ['ID'=>22,'IDPAG'=>50,'NOM'=>'Participant','COGNOMS'=>'B']+$base
];
$group=['course_discount'=>'0.00','free_lines'=>[]];
$original=[['id_insc'=>11,'base'=>'90.00','discount'=>'13.00','net'=>'77.00'],
    ['id_insc'=>22,'base'=>'90.00','discount'=>'13.00','net'=>'77.00']];
$results=[];
foreach(['CURS','PACK','GRUP','GRUP_WITHOUT_QUOTE','USOC','GRUP_EXTRA','GRUP_EDITED','CURS_EDITED','GRUP_DISCOUNT_V2'] as $name){
    $kind=str_starts_with($name,'GRUP')?'GRUP':(str_starts_with($name,'CURS')?'CURS':$name);
    $selection=$rows;
    $context=['additional_detail'=>'','observations'=>'Factura abans de realitzar pagament','billing_province'=>'Barcelona','fiscal_year'=>2027];
    $requestRecipient=$recipient;
    $contact=null;$party=$billing;
    if($kind!=='CURS') {
        $context['multiline']=$requestRecipient['multiline']=$group;
    }
    if($kind==='GRUP'&&$name!=='GRUP_WITHOUT_QUOTE')$context['group_original_pricing']=$original;
    if($name==='GRUP_EXTRA'){
        $context['additional_detail']='Detall de la formació';
        $context['multiline']=$requestRecipient['multiline']=['course_discount'=>'10.00','free_lines'=>[
            ['concept'=>'Material','detail'=>'','amount'=>'20.00','discount'=>'0.00','tax'=>'IVA_21']]];
        $contact=['name'=>'Responsable','surname'=>'Unitari','email'=>'contact@example.invalid'];
        $requestRecipient['responsible_contact']=$contact;$party['email']=$contact['email'];$party['responsible']=$contact;
    }
    if(str_ends_with($name,'_EDITED')){
        $context['multiline']=$requestRecipient['multiline']=$group+['course_text'=>[
            'concept'=>'Curs de prova editat','detail'=>'Realitzat per: Participant A i Participant B.']];
    }
    if($name==='GRUP_DISCOUNT_V2'){
        $context['multiline']=$requestRecipient['multiline']=['course_discount'=>'10.00','free_lines'=>[],
            'course_text'=>['concept'=>'Curs de prova editat','detail'=>'Realitzat per: Participant A i Participant B.'],
            'presentation_version'=>2,'course_units'=>['quantity'=>2,'unit_price'=>'90.00']];
    }
    $prepared=$assemble->invoke($prep,$selection,$party,$context,$recipient,0,$contact);
    $response=Command::previewPayloadFields($prepared);unset($response['payload']);
    $response['contract_version']=isset($context['multiline'])?'UC004-V7':'UC004-V5';
    // No issue test here: a draft that is not authorized to issue remains a readable draft.
    $response['fiscal_confirmation_ready']=true;$response['issuance_ready']=false;
    $results[$name]=['response'=>$response,'expected'=>[
        'ids'=>[11,22],'entityId'=>7,'recipient'=>$requestRecipient,'province'=>'Barcelona','electronic'=>0,
        'additionalDetail'=>$context['additional_detail'],'observations'=>$context['observations'],
        'rows'=>array_map(static fn($r)=>['id'=>$r['ID'],'nom'=>$r['NOM'],'cognoms'=>$r['COGNOMS'],'apagar'=>$r['A_PAGAR'],
            'any'=>(string)$r['ANY'],'mes'=>$r['MES'],'curs'=>$r['CURS'],'titol'=>$r['NOM_CURS'],'kind'=>$kind],$selection),
    ]];
}
echo json_encode($results,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),PHP_EOL;
