<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/support/Uc111FaultPdo.php';

use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NoviceSecretaryNotificationMessage;
use Prisma\Sif\Exception\SifException;

// Exercise the exact worker composition with real context/payment/template
// services. PDO plans are synthetic reads; no transport is constructed.
$saved=getenv('SIF_ENV');putenv('SIF_ENV=development');
$passed=0;
$check=static function(bool $ok,string $reason)use(&$passed):void{
    if(!$ok)throw new RuntimeException($reason);++$passed;
};
$base=['ID'=>77,'IDPAG'=>707,'ANY'=>2026,'MES'=>'NOV','NOM'=>'Joana','COGNOMS'=>'Prova',
    'DNI'=>'TEST0001','CORREU'=>'student@example.test','TELEFON'=>'000000000','ADRECA'=>'Carrer Sintètic 1',
    'Codi_Postal'=>'00000','Poblacio'=>'Proves','PERFIL'=>'Docent','Titulacio'=>'Magisteri',
    'A_PAGAR'=>'80.00','FRACCIONAT'=>'0','INSC_MAILING'=>'1','USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT',
    'INSC CURS'=>'1','TIPUS_INSC'=>'I'];
$makeWeb=static function(array $row,int $novice):Uc111FaultPdo{
    return new Uc111FaultPdo([
        ['sql'=>'FROM inscripcions i','rows'=>[$row]],
        ['sql'=>'FROM curs c','rows'=>[['NOM_CURS'=>'Curs sintètic','DATAI'=>'2027-01-11','DATAF'=>'2027-02-01',
            'HORES'=>'30','ID_PREU'=>2,'DATA_RESOL'=>'2026-01-01','CURS_ESCOLAR'=>'2026-2027']]],
        ['sql'=>'FROM recent_titulat','rows'=>[['ID'=>9,'VALIDAT'=>$novice]]],
        ['sql'=>'FROM preu','rows'=>[]],
        ['sql'=>'FROM params','rows'=>[]],
        ['sql'=>'SELECT * FROM inscripcions','rows'=>[$row]],
        ['sql'=>'WHERE IDPAG=?','rows'=>[['ID'=>77]]],
        ['sql'=>'FROM recent_titulat','rows'=>[['ID'=>9,'ID_INSC'=>77,'VALIDAT'=>$novice]]],
    ]);
};
try{
    foreach(['JASOM','ALTRE'] as $course){
        foreach(['VALIDATED'=>1,'REJECTED'=>2] as $decision=>$state){
            foreach([0,4,5,6,7,8] as $type){
                $pending=$type!==0;
                $source=$base+['CURS'=>$course,'TIPUS_DESC'=>$type,'VALID_DESC'=>$pending?0:1,
                    'PAGAMENT'=>$pending?'0.00':'80.00'];
                $plan=(new NovicePromotionSecretaryNotificationPlan())->build(
                    '11111111-1111-4111-8111-111111111111',77,$decision,
                    $source['CORREU'],'resguard.secretaria@formacio.prisma.cat',$course);
                $destinations=[];
                foreach($plan as $notice){
                    $web=$makeWeb($source,$state);$sif=new Uc111FaultPdo([]);
                    $row=['PAYLOAD_JSON'=>json_encode($notice['payload'],JSON_THROW_ON_ERROR),
                        'TEMPLATE_CODE'=>$notice['template_code'],'RECIPIENT_TYPE'=>$notice['recipient_type'],
                        'RECIPIENT_HASH'=>$notice['recipient_hash']];
                    $message=NoviceSecretaryNotificationMessage::compose($sif,$web,$row,
                        'resguard.secretaria@formacio.prisma.cat',['from_email'=>'secretaria@example.test']);
                    $destinations[]=$message['to'];
                    $check($web->plans===[] && count($sif->queries)===0,'real context and payment access complete only their planned reads');
                    $check($web->commits===1 && !$web->inTransaction(),'context commits before payment access');
                    $check($message['subject']==='Inscripció al curs Curs sintètic','original subject through worker composition');
                    $check(!str_contains($message['html'],'/pagament/#'),'no payment URL for other pending validation or paid enrollment');
                    $check(!$pending || !str_contains($message['html'],'80 euros'),'pending validation hides payable amount');
                    $check(hash('sha256',$message['to'])===$notice['recipient_hash'],'actual destination equals durable hash');
                    $check($message['reply_to']===($notice['recipient_type']==='ALUMNE'
                        ?'secretaria@example.test':'student@example.test'),'actual per-role Reply-To');
                }
                sort($destinations);
                $check($destinations===['resguard.secretaria@formacio.prisma.cat','student@example.test'],'both original recipients exactly once');
            }
        }
    }
    $source=$base+['CURS'=>'ALTRE','TIPUS_DESC'=>5,'VALID_DESC'=>0,'PAGAMENT'=>'0.00'];
    $row=['PAYLOAD_JSON'=>json_encode(['inscription_id'=>77,'course_code'=>'ALTRE','decision'=>'VALIDATED']),
        'TEMPLATE_CODE'=>'NOVICE_DECISION_VALIDATED_ALUMNE','RECIPIENT_TYPE'=>'ALUMNE','RECIPIENT_HASH'=>str_repeat('0',64)];
    $refused=false;
    try{NoviceSecretaryNotificationMessage::compose(new Uc111FaultPdo([]),$makeWeb($source,1),$row,
        'resguard.secretaria@formacio.prisma.cat',['from_email'=>'secretaria@example.test']);}
    catch(SifException $error){$refused=$error->getCode()===409;}
    $check($refused,'changed recipient refuses before any SMTP');
    $worker=(string)file_get_contents(dirname(__DIR__).'/scripts/process-uc111-secretary-outbox.php');
    $check(substr_count($worker,'NoviceSecretaryNotificationMessage::compose(')===2,
        'tested composition is used before and after the worker claim');
    echo "UC111 real worker message composition: {$passed} PASS / 0 FAIL (synthetic PDO, no SMTP).\n";
}finally{putenv($saved===false?'SIF_ENV':'SIF_ENV='.$saved);}
