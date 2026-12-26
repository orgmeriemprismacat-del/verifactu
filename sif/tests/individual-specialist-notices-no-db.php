<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\IndividualSpecialistCancellationNotices as Notices;
function need(bool $ok):void{if(!$ok)throw new RuntimeException('Unexpected specialist notice');}
function hashApproval(array $a):string{return hash('sha256',json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
$a=['binding'=>['enrollment_id'=>17],'request'=>'SPECIALIST-'.str_repeat('a',32),'intent'=>['skip'=>false],
    'identity'=>['CORREU'=>'ExAmple@example.test'],'notice'=>['notices'=>['tutor_hash'=>str_repeat('b',64)]]];
$m=Notices::messages($a,hashApproval($a));
need(array_keys($m)===['RESGUARD','INSCRIPCIONS','ALUMNE','TUTOR','RESGUARD_TUTOR']);
need($m['ALUMNE']['recipient_hash']===hash('sha256','example@example.test'));
need($m['TUTOR']['template_code']==='INTRA_SPECIALIST_BAIXA_TUTOR'&&count($m['TUTOR']['payload'])===4);
$a['intent']['skip']=true;
$m=Notices::messages($a,hashApproval($a));
need(!isset($m['ALUMNE'])&&count($m)===4);
$a['notice']['notices']['tutor_hash']=null;
need(count(Notices::messages($a,hashApproval($a)))===2);
try{Notices::messages($a,str_repeat('f',64));throw new RuntimeException('Accepted modified approval');}catch(DomainException){}
echo "OK specialist notice targets, privacy and approval binding\n";
