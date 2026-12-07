<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Exception/SifException.php';
require_once __DIR__.'/../../src/Service/FiscalCorrectionDecisionGuard.php';

use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Exception\SifException;

$pass=0;
$ok=static function(bool $condition,string $name)use(&$pass):void {
    if (!$condition) throw new RuntimeException('FAIL '.$name);
    ++$pass;
};
$base=['decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'LATE_DISCOUNT',
    'policy_version'=>'UC074-v1','invoice_type'=>'R1','rectification_mode'=>'DIFERENCIES',
    'decision_event_uuid'=>'22222222-2222-4222-8222-222222222222','decision_recorded_at'=>'2026-10-27 08:00:00'];
$guard=new FiscalCorrectionDecisionGuard();
$input=['mode'=>'DIFERENCIES'];
$legacy=$guard->assertRectification($base,$input);
$ok(!array_key_exists('source_fingerprint',$legacy),'legacy does not invent a source hash');
$ok(!array_key_exists('correction_fingerprint',$legacy),'legacy does not invent a correction hash');
$verified=$base+['source_fingerprint'=>str_repeat('a',64),'correction_fingerprint'=>str_repeat('b',64)];
$first=$guard->assertRectification($verified,$input);
$ok($first['source_fingerprint']===str_repeat('a',64),'resolver source survives command normalization');
$ok($first['correction_fingerprint']===str_repeat('b',64),'approved correction survives normalization');
$ok($guard->assertRectification($first,$input)===$first,'normalization stable at commit');
$ok($first['decision_event_uuid']===$base['decision_event_uuid'],'human event preserved');
foreach (['source_fingerprint','correction_fingerprint'] as $key) {
    foreach ([null,false,[],123,'',str_repeat('a',63),str_repeat('a',65),str_repeat('G',64),str_repeat('A',64),str_repeat('a',64)."\n"] as $bad) {
        $mutated=$verified; $mutated[$key]=$bad;
        try { $guard->assertRectification($mutated,$input); }
        catch (SifException $e) { $ok($e->getCode()===422,'invalid source hash is validation error'); continue; }
        throw new RuntimeException('Invalid hash was silently stripped');
    }
}
$only=$base+['source_fingerprint'=>str_repeat('a',64)];
$ok($guard->assertRectification($only,$input)['source_fingerprint']===str_repeat('a',64),'optional known source retained');
foreach (['decision'=>'ANNULMENT','source_uc'=>'UC-090','rectification_mode'=>'SUBSTITUCIO'] as $key=>$value) {
    $mutated=$verified;$mutated[$key]=$value;
    try {$guard->assertRectification($mutated,$input);}
    catch (SifException) {$ok(true,'canonical fiscal gate unchanged');continue;}
    throw new RuntimeException('Canonical fiscal boundary bypassed');
}
echo "$pass PASS / 0 FAIL\n";
