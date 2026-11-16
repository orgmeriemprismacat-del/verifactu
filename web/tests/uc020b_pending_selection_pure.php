<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__ . '/../app/inc/UC020bPendingSelectionGuard.php';

$passed = 0; $failed = 0;
function check(bool $good, string $label): void {
    global $passed,$failed;
    if ($good) { ++$passed; echo "[PASS] $label\n"; }
    else { ++$failed; fwrite(STDERR,"[FAIL] $label\n"); }
}
function blocks(int $expected, callable $fn, string $label): void {
    try { $fn(); check(false,$label); }
    catch (RuntimeException $e) { check($e->getCode()===$expected,$label); }
    catch (Throwable $e) { check(false,$label.' unexpected '.$e::class); }
}
function post(int $type=5): array {
    $flags=[5=>'checkDiscapacitat',6=>'checkFamNum',7=>'checkFamMono',8=>'checkVictViolencia'];
    $p=['promocioAplicada'=>'','promocioATrobadaplicada'=>'',
        'saldoSeleccionat'=>'','importSaldoSollicitat'=>'',
        'aplicarSaldo'=>'0','pagFrac'=>'no','novell'=>'no',
        'checkUSOC'=>'0','checkCarnet'=>'0','checkNovell'=>'0'];
    foreach($flags as $candidate=>$field) $p[$field]=$candidate===$type?'1':'0';
    return $p;
}
foreach([5,6,7,8] as $type){
    UC020bPendingSelectionGuard::assertCompatible(post($type),$type);
    check(true,'documentary type '.$type.' can request provisional enrollment');
}
foreach(['no','No','NO','0'] as $value){
    $p=post();$p['pagFrac']=$value;
    UC020bPendingSelectionGuard::assertCompatible($p,5);
    check(true,'supported nonfractional WEB value '.$value);
}
foreach(['no','No','NO','0'] as $value){
    $p=post();$p['novell']=$value;
    UC020bPendingSelectionGuard::assertCompatible($p,5);
    check(true,'no novice discount value '.$value);
}
foreach(['yes','Yes','YES','1'] as $value){
    $p=post();$p['pagFrac']=$value;
    UC020bPendingSelectionGuard::assertCompatible($p,5);
    check(UC020bPendingSelectionGuard::installmentRequested($p)===1,
        'fractional plan recorded without payment '.json_encode($value));
}
foreach([1,true,'',[],['yes'],'sí'] as $value){
    $p=post();$p['pagFrac']=$value;
    blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,5),
        'malformed installment value denied '.json_encode($value));
}
foreach(['yes','Yes','YES','1',1,true,''] as $value){
    $p=post();$p['novell']=$value;
    blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,5),
        'novice or ambiguous discount denied '.json_encode($value));
}
foreach(['promocioAplicada','promocioATrobadaplicada',
    'saldoSeleccionat','importSaldoSollicitat'] as $field){
    $p=post();$p[$field]='ACTIVE';
    blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,5),
        'promotion or credit claim denied '.$field);
}
foreach(['checkUSOC','checkCarnet','checkNovell'] as $field){
    $p=post();$p[$field]='1';
    blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,5),
        'other benefit cannot stack '.$field);
}
$flags=[5=>'checkDiscapacitat',6=>'checkFamNum',7=>'checkFamMono',8=>'checkVictViolencia'];
foreach($flags as $type=>$selected){
    $p=post($type);$p[$selected]='0';
    blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,$type),
        'missing documentary selection '.$type);
    $p=post($type);$another=$flags[$type===8?5:$type+1];$p[$another]='1';
    blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,$type),
        'two documentary types selected '.$type);
}
foreach([0,1,2,3,4,9,15] as $type){
    blocks(422,fn()=>UC020bPendingSelectionGuard::assertCompatible(post(),$type),
        'unrecognized sensitive category '.$type);
}
$p=post();$p['aplicarSaldo']='1';
blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,5),'credit application denied');
$p=post();$p['checkUSOC']=['malformed'];
blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,5),'non-scalar USOC claim denied');
$p=post();$p['pagFrac']=['no'];
blocks(409,fn()=>UC020bPendingSelectionGuard::assertCompatible($p,5),'malformed fraction claim denied');
echo "UC020b pending selection guard: $passed PASS / $failed FAIL\n";
exit($failed?1:0);
