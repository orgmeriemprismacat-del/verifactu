<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\RefundRegistrationSettlementProof as Proof;
use Prisma\Sif\Exception\SifException;

$case='11111111-1111-4111-8111-111111111111';
$payment='22222222-2222-4222-8222-222222222222';
$row=['case_id'=>$case,'uuid_payment'=>$payment,'cents'=>'6000','version'=>'2','action_name'=>'PARTIAL'];
$checks=0;
$accept=static function(?array $r,?int $v=1) use($case,$payment,&$checks):void {
    Proof::assertMatches($r,$case,$payment,6000,$v);
    ++$checks;
};
$reject=static function(?array $r,?int $v=1) use($case,$payment,&$checks):void {
    try { Proof::assertMatches($r,$case,$payment,6000,$v); }
    catch(SifException $e) { if($e->getCode()===409){++$checks;return;} throw $e; }
    throw new RuntimeException('Unexpected settlement acceptance');
};
$accept($row);
$accept(array_replace($row,['version'=>3,'cents'=>6000,'action_name'=>'COMPLETED']));
$accept($row,null); // Historical settlement read; strict baseline handoff still rejects missing proof.
$reject(null);
foreach ([
    ['case_id'=>'wrong'],['uuid_payment'=>'wrong'],['cents'=>5999],['cents'=>6000.0],
    ['cents'=>'06000'],['version'=>1],['version'=>0],['version'=>'02'],
    ['version'=>4294967296],['action_name'=>'INCIDENT'],['action_name'=>'AUTHORIZED'],
] as $change) $reject(array_replace($row,$change));
$missing=$row;unset($missing['action_name']);$reject($missing);
$reject($row,0);
$reject($row,2);
echo "PASS UC028 settlement event proof ($checks checks)\n";
