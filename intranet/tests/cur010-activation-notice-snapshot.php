<?php
declare(strict_types=1);
require_once __DIR__ . '/cur010-activation-pending-fakepdo.php';
require_once __DIR__ . '/../app/Cur010ActivationNoticeSnapshot.php';

$s=Cur010ActivationNoticeSnapshot::class;
$edition=['ANY'=>2026,'MES'=>'12','CURS'=>'ABC','ESTAT'=>'1','ID_AULA'=>7,'NOM_CURS'=>'Curs de prova','DATAI'=>'2026-12-20'];
$row=['ID'=>9,'ANY'=>2026,'MES'=>'12','CURS'=>'ABC','NOM'=>'Alumna','COGNOMS'=>'Prova','DNI'=>'TEST','CORREU'=>'alumna@example.invalid','TELEFON'=>'000000000','IDPAG'=>99,'TIPUS_INSC'=>'I','ENTITAT'=>'','INSC CURS'=>'0','correu_pendent_inici'=>'1','correu_pendent_inici_gen'=>'0'];
$intent=$c::noticePlan('evt-a','1',[],[$row])[0]+['year'=>2026,'month'=>'12','course'=>'ABC','previous_state'=>'P','target_state'=>'1','classroom_id'=>7];
$dates=['start_date'=>'2026-12-20','month_text'=>'de desembre','start_date_text'=>'el 20 de desembre del 2026','start_date_label'=>'20 de desembre del 2026','opening_text'=>'Divendres','decision_day'=>'divendres'];
$mail=['secretary'=>'secretaria@example.invalid','secretary_name'=>'Secretaria PrisMa','signature_name'=>'Operadora Prova','signature_department'=>'Secretaria','archive'=>'resguard@example.invalid','support'=>'suport@example.invalid','it'=>'it@example.invalid'];
$payment=['operation_id'=>'evt-a','edition_id'=>'2026ABC12','enrollment_id'=>'9','idpag'=>'99','enrollment_type'=>'I','paid_cents'=>4000,'total_cents'=>10000,'outstanding_cents'=>6000,'payment_method_label'=>'targeta de dèbit o crèdit'];
$editionRead=['SELECT `ANY`,MES,CURS,ESTAT', [2026,'12','ABC'], [$edition]];
$studentRead=['SELECT ID,`ANY`,MES,CURS', [9,2026,'12','ABC'], [$row]];
$db=new Cur010TestPDO([$editionRead,$studentRead]);
$read=$s::read($db,$intent,fn(PDO $tx,array $i)=>$tx===$db && $i===$intent);
$preview=$s::build($read,$dates,$mail,$payment);
eq($db->steps,[],'only two scoped reads');
eq($preview['students'][0]['id'],'9','student identity');
eq($preview['students'][0]['idpag'],'99','source IDPAG preserved');
eq($preview['students'][0]['enrollment_type'],'I','original enrollment type');
eq($preview['students'][0]['payment_enrollment_id'],'9','payment attribution');
eq($preview['students'][0]['outstanding_cents'],6000,'authoritative amount');
eq($preview['tutors'],[],'student preview does not include tutor');
eq($preview['previous_state'],'PENDENT','real previous state');
foreach (['enrollment_id'=>'10','idpag'=>'100','enrollment_type'=>'G','edition_id'=>'2026ABC11','operation_id'=>'evt-other','outstanding_cents'=>10001,'paid_cents'=>-1,'total_cents'=>9000] as $field=>$bad) {
    try { $s::build($read,$dates,$mail,array_replace($payment,[$field=>$bad])); throw new RuntimeException('invalid payment accepted'); }
    catch (DomainException $e) { eq($e->getMessage(),'CUR010_PAYMENT_SNAPSHOT_REVIEW','payment binding '.$field); }
}
$paid=$s::build($read,$dates,$mail,array_replace($payment,['paid_cents'=>10000,'outstanding_cents'=>0,'payment_method_label'=>'transferència bancària']));
$unpaid=$s::build($read,$dates,$mail,array_replace($payment,['paid_cents'=>0,'outstanding_cents'=>10000,'payment_method_label'=>'']));
eq($paid['students'][0]['outstanding_cents'],0,'full payment');
eq($unpaid['students'][0]['payment_method_label'],'','no method inherited from previous student');
try { $s::build($read,array_replace($dates,['start_date'=>'2026-12-21']),$mail,$payment); throw new RuntimeException('wrong date accepted'); }
catch (DomainException $e) { eq($e->getMessage(),'CUR010_DATE_REVIEW','date binding'); }
$stale=new Cur010TestPDO([$editionRead]);
try { $s::read($stale,$intent,fn()=>false); throw new RuntimeException('stale event accepted'); }
catch (DomainException $e) { eq($e->getMessage(),'CUR010_SNAPSHOT_REVIEW','current event fence'); }
$badrow=array_replace($row,['INSC CURS'=>'1']);
$changed=new Cur010TestPDO([$editionRead,['SELECT ID,`ANY`,MES,CURS',[9,2026,'12','ABC'],[$badrow]]]);
try { $s::read($changed,$intent,fn()=>true); throw new RuntimeException('changed enrollment accepted'); }
catch (DomainException $e) { eq($e->getMessage(),'CUR010_SNAPSHOT_REVIEW','eligibility rechecked'); }
$tutorIntent=$c::noticePlan('evt-reopen','P',[['DNI'=>'T1','NOM'=>'Tutor']],[])[0]+['year'=>2026,'month'=>'12','course'=>'ABC','previous_state'=>'0','target_state'=>'P','classroom_id'=>7];
$tutorEdition=array_replace($edition,['ESTAT'=>'P']);
$tutorDb=new Cur010TestPDO([['SELECT `ANY`,MES,CURS,ESTAT',[2026,'12','ABC'],[$tutorEdition]],['SELECT DISTINCT p.DNI',[7,'T1'],[['DNI'=>'T1','NOM'=>'Tutor','COGNOMS'=>'Prova','MAIL_PRISMA'=>'tutor@example.invalid','MAIL_PERSONAL'=>'personal@example.invalid']]]]);
$tutorRead=$s::read($tutorDb,$tutorIntent,fn()=>true);
$tutor=$s::build($tutorRead,$dates,$mail,null);
eq($tutor['previous_state'],'ANUL·LAT','reopening preserves origin');
eq($tutor['students'],[],'pending tutor only');
eq($tutor['tutors'][0]['id'],'T1','exact tutor');
eq($tutor['tutors'][0]['surname'],'Prova','original tutor surname');
// Recover the actual application context; no credentials are carried by the plan.
$intranet=new class {
    public function getDataObertura($date) { return '2026-12-20'; }
    public function getAuthSMTP_Secretaria() { return ['secretaria@example.invalid','synthetic-password','Secretaria PrisMa']; }
};
$operator=new class {
    private function value(string $v): object { return new class($v) {public function __construct(private string $v){} public function get(){return $this->v;}}; }
    public function getNom(){return $this->value('Operadora');}
    public function getCognom(){return $this->value('Prova');}
    public function getDepart(){return $this->value('Secretaria');}
};
$labels=$s::dates($read,$intranet,new DateTimeImmutable('2026-12-19T13:00:00+01:00'));
eq($labels['month_text'],'de desembre','original month article');
eq($labels['start_date_text'],'el 20 de desembre del 2026','original long date');
eq($labels['opening_text'],'Diumenge','Sunday correctly rendered');
eq($labels['decision_day'],'diumenge','original lowercase decision day');
eq($s::dates($read,$intranet,new DateTimeImmutable('2026-12-20T13:00:00+01:00'))['opening_text'],'En breu','same date');
$profile=$s::mailProfile($intranet,$operator);
eq($profile['signature_name'],'Operadora Prova','operator signature');
eq($profile['archive'],'resguard.secretaria@formacio.prisma.cat','original archive');
eq($profile['secretary_name'],'Secretaria PrisMa','original visible sender');
eq(str_contains(json_encode($profile,JSON_THROW_ON_ERROR),'synthetic-password'),false,'no credentials in snapshot');
echo "CUR010 scoped snapshot OK\n";
