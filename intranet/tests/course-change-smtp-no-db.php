<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeSmtp.php';
use IntranetCourseChangeSmtp as Smtp;
$key='11111111-1111-4111-8111-111111111111:alumne';
$manifest=str_repeat('a',64);
$job=['preview'=>false,'role'=>'alumne','subject'=>'Confirmació canvi de curs','html'=>'<p>Text</p>','text'=>'Text'];
Smtp::assertMessage($key,$manifest,$job,'alumne@example.org','qa@example.org');
$reject=static function(Closure $f):void {
    try{$f();}catch(DomainException){return;}
    throw new RuntimeException('Unsafe SMTP envelope accepted');
};
foreach (['preview'=>true,'role'=>'tutor-origen','subject'=>"a\nb",'html'=>''] as $k=>$v)
    $reject(fn()=>Smtp::assertMessage($key,$manifest,array_replace($job,[$k=>$v]),'alumne@example.org','qa@example.org'));
$reject(fn()=>Smtp::assertMessage($key,$manifest,$job,'QA@example.org','qa@example.org'));
$reject(fn()=>Smtp::assertMessage($key,'bad',$job,'alumne@example.org','qa@example.org'));
$reject(fn()=>Smtp::assertMessage('other',$manifest,$job,'alumne@example.org','qa@example.org'));
echo "PASS DEV course change SMTP envelope\n";
