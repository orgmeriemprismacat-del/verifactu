<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/IntranetEnrollmentWalletReader.php';
$base=['intent'=>'REFUND','kind'=>'EXCESS','payment'=>'TPV-18','duplicate_of'=>null,'cents'=>2310,
    'reason'=>'Sol·licitud de prova','name'=>'Ignored','action'=>'authorize','enrollment_id'=>99];
$make=static fn(array $patch,bool $confirm=false)=>IntranetEnrollmentWalletReader::operatorCommand(42,'Operador',$patch+$base,$confirm);
$preview=$make([]);
if ($preview['enrollment_id']!==42||$preview['name']!=='Operador'||$preview['action']!=='preview_operator_request'
    ||count($preview)!==9||$preview['intent']!=='RETURN_REQUESTED'||!str_starts_with($preview['reason'],'Sol·licitud de devolució')) throw new LogicException();
$cmd=$make(['kind'=>'DUPLICATE','duplicate_of'=>'TPV-17','intent'=>'REVIEW','review_token'=>str_repeat('a',64)],true);
if ($cmd['action']!=='create_operator_request'||count($cmd)!==10||$cmd['intent']!=='DECIDE_LATER'||$cmd['duplicate_of']!=='TPV-17'
    ||!str_starts_with($cmd['reason'],'Decisió ajornada')) throw new LogicException();
foreach ([['intent'=>'KEEP'],['payment'=>''],['reason'=>' '],['cents'=>0],['cents'=>'12'],['cents'=>2147483648],
    ['kind'=>'DUPLICATE'],['kind'=>'DUPLICATE','duplicate_of'=>'TPV-18'],['duplicate_of'=>'unexpected'],
    ['kind'=>'OTHER'],['review_token'=>'invalid']] as $bad) {
    try {$make($bad,isset($bad['review_token']));} catch(RuntimeException $e){if($e->getCode()===422)continue;throw $e;}
    throw new LogicException('Expected invalid request');
}
echo "OK FAC044 wallet operator request\n";
