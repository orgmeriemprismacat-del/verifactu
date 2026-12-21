<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/CanviCursMail.php';
function comprova(bool $ok): void { if (!$ok) throw new RuntimeException('Prova fallida'); }
$fi = new DateTimeImmutable('2026-12-01',new DateTimeZone('Europe/Madrid'));
$d = ['NOM'=>'Laia','COGNOMS'=>'Ferrer','ARTICLE'=>'el ','TUTOR'=>'Anna','AULA'=>'A','INICI'=>'1 de novembre de 2026',
      'ORIGEN'=>'Curs A','DESTI'=>'Curs B','CORREU'=>'laia@example.org','DOCUMENT'=>'EXEMPLE','TELEFON'=>'-',
      'DATES_ORIGEN'=>'novembre','DATES_DESTI'=>'febrer','CODI'=>'AC','MES'=>'02'];
$pay = static fn($id,$mail) => 'https://example.invalid/pay?a=1&b=2';
foreach (['M','1','X','C','0'] as $estat) {
    foreach ([-1,0,15,16] as $dies) {
        $ara = $fi->modify("$dies days");
        $jobs = CanviCursMail::preparar('id',$d,$estat,$fi,$ara,false,2,8000,0,8000,'',0,$pay);
        comprova(count($jobs)===(in_array($estat,['M','1'],true) && $dies<=15 ? 2 : 0));
    }
}
$jobs = CanviCursMail::preparar('id',$d,'1',$fi,$fi,true,4,8000,1500,3000,'',0,$pay);
comprova(count($jobs)===5 && str_contains($jobs['id:alumne']['html'],'65,00 €'));
comprova(str_contains($jobs['id:alumne']['text'],'?a=1&b=2'));
comprova(!str_contains($jobs['id:tutor-origen']['html'],'65,00 €'));
$fake=[];
CanviCursMail::encuar($jobs,static function($key,$job) use (&$fake) { $fake[$key]=$job; return true; });
comprova($jobs===$fake);
$jobs = CanviCursMail::preparar('id',$d,'0',$fi,$fi,true,2,6200,0,8000,'reserva',0,$pay);
comprova(str_contains($jobs['id:alumne']['html'],'diferència dels imports'));
echo "OK\n";
$preview = CanviCursMail::preparar('id',$d,'1',$fi,$fi,true,4,8000,1500,3000,'',0,null);
comprova(!str_contains($preview['id:alumne']['html'],'href='));
$blocked=false;
try { CanviCursMail::encuar($preview,static fn()=>true); }
catch (LogicException $e) { $blocked=$e->getMessage()==='PREVIEW_ONLY'; }
comprova($blocked);
