<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc049DevQaSendRequest;
use Prisma\Sif\Exception\SifException;

$passed=0;$failed=0;
$check = static function(bool $good, string $label) use (&$passed,&$failed): void {
    if($good){++$passed;echo "PASS $label\n";}else{++$failed;fwrite(STDERR,"FAIL $label\n");}
};
$uuid='11111111-2222-4333-8444-555555555555';
$base=['document_id'=>7,'command_id'=>$uuid,'confirmation'=>'SEND_DEV_TEST_ONLY'];
$valid=Uc049DevQaSendRequest::parse($base);
$check($valid===['document_id'=>7,'command_id'=>$uuid],'valid exact command');
$changed=$base;$changed['command_id']=strtoupper($uuid);
$check(Uc049DevQaSendRequest::parse($changed)['command_id']===$uuid,'canonical UUID case');
$changed=$base;$changed['document_id']='2147483647';
$check(Uc049DevQaSendRequest::parse($changed)['document_id']===2147483647,'upper document boundary');
$failures=[
    'no confirmation'=>['confirmation'=>null],
    'wrong confirmation'=>['confirmation'=>'SEND_REAL_CLIENT'],
    'extra recipient'=>['to'=>'external@example.test'],
    'extra bcc'=>['bcc'=>'external@example.test'],
    'extra attachment'=>['attachment'=>'/etc/passwd'],
    'extra subject'=>['subject'=>'x'],
    'id zero'=>['document_id'=>0],
    'id negative'=>['document_id'=>-1],
    'id too high'=>['document_id'=>'2147483648'],
    'id leading zero'=>['document_id'=>'007'],
    'id float'=>['document_id'=>7.0],
    'id array'=>['document_id'=>[7]],
    'id boolean'=>['document_id'=>true],
    'command missing'=>['command_id'=>null],
    'command array'=>['command_id'=>[$uuid]],
    'command version 1'=>['command_id'=>'11111111-2222-1333-8444-555555555555'],
    'command not uuid'=>['command_id'=>'bad'],
];
foreach($failures as $label=>$overrides){
    $candidate=array_replace($base,$overrides);
    try{Uc049DevQaSendRequest::parse($candidate);$check(false,$label);}catch(SifException $e){$check($e->getCode()===422,$label);}catch(Throwable $e){$check(false,$label.' unexpected');}
}
$missing=$base;unset($missing['command_id']);
try{Uc049DevQaSendRequest::parse($missing);$check(false,'missing command id denied');}catch(SifException $e){$check($e->getCode()===422,'missing command id denied');}
$check($passed>=21,'case matrix executed');
echo "UC049 DEV input: $passed PASS / $failed FAIL\n";
exit($failed?1:0);
