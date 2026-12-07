<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/Uc002PostcommitAckGuard.php';
use Prisma\Sif\Service\Uc002PostcommitAckGuard;
use Prisma\Sif\Exception\SifException;
$baseline = ['ok'=>true,'uuid_payment'=>'22222222-2222-4222-8222-222222222222','idempotency_reused'=>false];
$cases = [
  'minimal internal receipt' => [[], true],
  'explicit positive outcome' => [['command_confirmed'=>true,'recovery_required'=>false,'mutation_performed'=>true,'_http_status'=>201,'retry_payment'=>false], true],
  'idempotent replay' => [['idempotency_reused'=>true,'mutation_performed'=>false], true],
  'explicit HTTP 200' => [['_http_status'=>200], true],
  'contradictory negative confirmed' => [['command_confirmed'=>false], false],
  'unconfirmed string' => [['command_confirmed'=>'true'], false],
  'recovery required' => [['recovery_required'=>true], false],
  'recovery string' => [['recovery_required'=>'false'], false],
  'first mutation not performed' => [['mutation_performed'=>false], false],
  'replay with second mutation' => [['idempotency_reused'=>true,'mutation_performed'=>true], false],
  'no mutation verdict string' => [['mutation_performed'=>'true'], false],
  'accepted-not-committed HTTP 202' => [['_http_status'=>202], false],
  'empty HTTP 204' => [['_http_status'=>204], false],
  'numeric status as string' => [['_http_status'=>'200'], false],
  'remote error HTTP 502' => [['_http_status'=>502], false],
  'retry allowed flag true' => [['retry_payment'=>true], false],
  'missing UUID' => [['uuid_payment'=>null], false],
  'malformed UUID' => [['uuid_payment'=>'bogus'], false],
  'missing replay verdict' => [['idempotency_reused'=>null], false],
  'false ok' => [['ok'=>false], false],
];
$passed=0;
foreach($cases as $label => [$changes,$ok]) {
  $input=array_replace($baseline,$changes);
  try { Uc002PostcommitAckGuard::assertCoherent($input); $actual=true; }
  catch (SifException $e) { $actual=false; if ($e->getCode()!==409) throw $e; }
  if ($actual!==$ok) { echo "FAIL $label\n"; exit(1); }
  ++$passed; echo "PASS $label\n";
}
echo "UC002 postcommit ACK guard: $passed/".count($cases)." PASS\n";
