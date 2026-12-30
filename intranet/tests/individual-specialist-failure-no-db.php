<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IndividualSpecialistCancellationBridge.php';
require_once __DIR__.'/../../sif/src/Service/IndividualSpecialistCancellationPreview.php';
function check($expected,Throwable $failure):void {
    if(IndividualSpecialistCancellationBridge::failureReason($failure)!==$expected)
        throw new RuntimeException('Unexpected safe specialist classification');
}
check([503,'SPECIALIST_WRITER_COVERAGE'],new DomainException('FAC044_WRITER_COVERAGE_UNVERIFIED'));
check([503,'SPECIALIST_SCHEMA'],new RuntimeException('Falten dependències de dades del circuit de baixa especialitzada. No s’ha iniciat cap nou efecte acadèmic en aquesta petició.',503));
check([409,'SPECIALIST_NATIVE_SCOPE'],new RuntimeException('Cal conciliar la baixa individual amb el propietari especialitzat.',409));
check([409,'SPECIALIST_RECEIPT_OWNER'],new DomainException('Missing approved payer and fund owner evidence for Redsys receipt'));
check([409,'SPECIALIST_PENDING_PAY'],new RuntimeException('CUR010 specialist original payment intent pending',409));
check([409,'SPECIALIST_BUSY'],new RuntimeException('Individual specialist payment scope busy',409));
check([409,'SPECIALIST_RECEIPT_SCOPE'],new RuntimeException('CUR010 specialist FAC044 evidence requires review',409));
check(null,new RuntimeException('unclassified internal detail',409));
check(null,new RuntimeException('unclassified internal detail',503));
$p=new PDOException('private statement');$p->errorInfo=['42S02',1146,'private'];check([503,'SPECIALIST_SCHEMA'],$p);
$p=new PDOException('private statement');$p->errorInfo=['HY000',1045,'private'];check(null,$p);
$src=file_get_contents(__DIR__.'/../app/ajax/alumnes/consulta.php');
if(!str_contains($src,'$fail(in_array($status,[403,409,422,503],true)?$status:409,$validation->getMessage());'))
    throw new RuntimeException('Safe HTTP status lost');
foreach(['GATE'=>'SPECIALIST_GATE','FACTORY_PIN'=>'SPECIALIST_FACTORY_PIN','FACTORY_PATH'=>'SPECIALIST_FACTORY_PATH','FACTORY_DIGEST'=>'SPECIALIST_FACTORY_DIGEST','unknown'=>'SPECIALIST_FACTORY'] as $input=>$reason)
    if(IndividualSpecialistCancellationBridge::prerequisiteReason($input)!==$reason)throw new RuntimeException('Invalid prerequisite reason');
$bridge=file_get_contents(__DIR__.'/../app/IndividualSpecialistCancellationBridge.php');
if(!str_contains($bridge,'if($action!==\'prepare\'||$finalTicket!==null)'))throw new RuntimeException('Missing owner still falls back on resume');
echo "18 specialist failure/prerequisite contracts PASS\n";
