<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeNoticeData.php';
use IntranetCourseChangeNoticeData as Data;
$zone=new DateTimeZone('Europe/Madrid');
$at=new DateTimeImmutable('2026-12-19 10:00:00',$zone);
$end=new DateTimeImmutable('2026-12-18',$zone);
$old=new DateTimeImmutable('2026-11-30',$zone);
$student='test@example.org';$tutor='tutor@example.org';
$check=static function(bool $ok):void {if(!$ok)throw new RuntimeException('Unexpected notice data');};
$s=Data::recipients('0',$end,$at,true,$student,null);
$check(array_keys($s)===['alumne','inscripcions','resguard-alumne']&&$s['alumne']===$student);
$check(Data::recipients('0',$end,$at,false,'',null)===[]);
$t=Data::recipients('1',$end,$at,false,'',$tutor);
$check(array_keys($t)===['tutor-origen','resguard-tutor']&&$t['tutor-origen']===$tutor);
$check(Data::recipients('1',$end,$at,true,$student,$tutor)===$t+$s);
$check(Data::recipients('1',$old,$at,true,$student,null)===$s);
foreach ([['1',false,'','invalid'],['0',true,'invalid',null]] as [$state,$send,$email,$tutorEmail]) {
    $ok=false;try{Data::recipients($state,$end,$at,$send,$email,$tutorEmail);}catch(DomainException){$ok=true;}
    $check($ok);
}
$fields=IntranetCourseChangePreview::noticeFields(
    ['NOM'=>'Laia','COGNOMS'=>'Ferrer','CORREU'=>$student,'TELEFON'=>'','DNI'=>'TEST'],
    ['start'=>'2026-12-01','end'=>'2026-12-18','title'=>'Origen'],
    ['start'=>'2027-01-11','end'=>'2027-01-28','title'=>'Destí','course'=>'B','month'=>'01'],'A','Anna');
$check($fields['ARTICLE']==='l’'&&$fields['DATES_ORIGEN']==='de l’1 al 18 de desembre de 2026'
    &&$fields['DATES_DESTI']==='de l’11 al 28 de gener de 2027'&&$fields['TUTOR']==='Anna');
$v=['kind'=>1,'send_student'=>true,'end'=>$end,'at'=>$at,'fields'=>$fields,'recipients'=>$t+$s];
$hash=CanviCursMail::authorizedDataDigest($v);
$v['recipients']['tutor-origen']='different@example.org';
$check($hash!==CanviCursMail::authorizedDataDigest($v));
echo "PASS canonical course change notice routing and data\n";
