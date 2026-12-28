<?php
declare(strict_types=1);
// Pure contracts; no WEB connection, cancellation, email or fiscal operation.
require_once __DIR__.'/../app/Cur010IntranetBatchOwner.php';
function ok(bool $v,string $label):void {if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(Closure $f,string $reason,string $label):void {
    try {$f();} catch (IntranetCancellationValidation $e) {
        ok(Cur010CommandDiagnostics::classify($e)===$reason,$label);
        $source=Cur010CommandDiagnostics::source($e);
        ok(is_string($source)&&$source!=='IntranetCancellationCommand.php:35'&&$source!=='IntranetCancellationCommand.php:45'
            &&preg_match('/^IntranetCancellationCommand\.php:[0-9]+$/D',$source)===1,'Actual validation source: '.$source);
        return;
    }
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
$binding=['edition_id'=>'2027:01:LOGO'];
foreach ([null,'','0','A'] as $group) {
    $row=['ANY'=>2027,'MES'=>1,'CURS'=>'LOGO','Grup'=>$group];
    ok(IntranetCancellationCommand::batchMailEditionScope($row,$binding)===['2027','01','LOGO'],'Parent edition independent of individual classroom '.var_export($group,true));
}
reject(fn()=>IntranetCancellationCommand::batchMailEditionScope(['ANY'=>2027,'MES'=>2,'CURS'=>'LOGO'],$binding),'CUR010_UC006_MAIL_EDITION_UNVERIFIED','No foreign edition');
reject(fn()=>IntranetCancellationCommand::batchMailEditionScope(['ANY'=>2027,'MES'=>1,'CURS'=>'ALT'],$binding),'CUR010_UC006_MAIL_EDITION_UNVERIFIED','No foreign course');
$parent=['TITOL'=>'Curs de prova','DATAI'=>'2027-01-05'];
ok(IntranetCancellationCommand::batchMailEditionProjection([$parent])===$parent,'Exact original private snapshot serialization');
reject(fn()=>IntranetCancellationCommand::batchMailEditionProjection([]),'CUR010_UC006_MAIL_EDITION_UNVERIFIED','Parent absence fails closed');
reject(fn()=>IntranetCancellationCommand::batchMailEditionProjection([$parent,$parent]),'CUR010_UC006_MAIL_EDITION_UNVERIFIED','Duplicate parent fails closed');
reject(fn()=>IntranetCancellationCommand::batchMailEditionProjection([array_replace($parent,['DATAI'=>'0000-00-00'])]),'CUR010_UC006_MAIL_EDITION_UNVERIFIED','Invalid original date not invented');
reject(fn()=>IntranetCancellationCommand::batchMailEditionProjection([array_replace($parent,['TITOL'=>''])]),'CUR010_UC006_MAIL_EDITION_UNVERIFIED','Invalid title not invented');
try {IntranetCancellationCommand::batchPaymentObservation(['PAGAMENT'=>'0.00','A_PAGAR'=>'100.00'],null,null);throw new RuntimeException('unexpected acceptance');}
catch(IntranetCancellationValidation $e) {
    ok(Cur010CommandDiagnostics::classify($e)==='CUR010_UC006_PAYMENT_UNVERIFIED','Specific existing reason preserved');
    Cur010CommandDiagnostics::actor('meriem_developer');
    $d=Cur010CommandDiagnostics::developerDiagnostic($e,str_repeat('a',16))['developer_diagnostic'];
    ok($d['source']===$e->validationSource&&$d['source']!==basename($e->getFile()).':'.$e->getLine(),'Developer sees failed ensure caller not helper');
    Cur010CommandDiagnostics::actor('secretaria');
    ok(Cur010CommandDiagnostics::developerDiagnostic($e,str_repeat('a',16))===[],'Ordinary actor cannot read private diagnostics');
}
$cmd=file_get_contents(__DIR__.'/../app/IntranetCancellationCommand.php');
ok(str_contains($cmd,'SELECT NOM_CURS AS TITOL,DATAI FROM curs WHERE')&&str_contains($cmd,'$course=self::batchMailEdition($db,$row,$batch)'),'Live batch exact parent query wired');
ok(str_contains($cmd,'IntranetEnrollmentAcademicReader::CANCELLATION_EDITION_SQL'),'Individual classroom query preserved');
ok(substr_count($cmd,"self::mailContext(\$db,\$row,\$user,\$intent['notices'],\$batch)")===4,'Prepare, resume and confirm share batch snapshot');
ok(Cur010CommandDiagnostics::classify(new IntranetCancellationValidation('arbitrary private text'))==='CUR010_UC006_VALIDATION_FAILED','No raw validation messages exposed');

require_once __DIR__.'/../app/Usuari.php';
require_once __DIR__.'/../app/Text.php';
require_once __DIR__.'/../app/SifAuthenticatedActor.php';
$operator=new ReflectionMethod(IntranetCancellationCommand::class,'operatorText');
ok($operator->invoke(null,null)==='','Unset legacy profile field remains optional');
ok($operator->invoke(null,'Secretaria')==='Secretaria','Existing profile bytes preserved');
$signature=new ReflectionMethod(IntranetCancellationCommand::class,'operatorSignature');
$user=new Usuari();$user->setUsuari('test_operator');$user->setRols('Developer');
reject(fn()=>$signature->invoke(null,$user,false),'CUR010_UC006_OPERATOR_PROFILE_UNVERIFIED','Individual notice still requires author name');
ok($signature->invoke(null,$user,true)===['author'=>'test_operator','department'=>''],'Suppressed batch notice records actual authenticated actor');
$user->setNom('Test');
ok($signature->invoke(null,$user,false)===['author'=>'Test','department'=>''],'Existing individual optional surname and department preserved');
ok(str_contains($cmd,"if (\$batch!==null && \$paid>0 && getenv('INTRA_CANCELLATION_2008_PAID')!=='1')
                    throw new DomainException('CUR010_OWNER_UC006_PAID_DISABLED',409);"),'Recovered paid root retains and identifies existing release gate');
