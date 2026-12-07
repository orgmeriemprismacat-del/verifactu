<?php

declare(strict_types=1);

/** Offline deterministic gate checks: no PDO, CLI execution or DB mutation. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\NovicePromotionGrantExecutionGate as Gate;

$passed = 0;
function equal(mixed $want, mixed $got): void {
    global $passed;
    if ($want !== $got) throw new RuntimeException('Unexpected UC111 policy result');
    $passed++;
}
function denies(callable $callback): void {
    global $passed;
    try { $callback(); }
    catch (DomainException|InvalidArgumentException $error) { $passed++; return; }
    throw new RuntimeException('Expected UC111 guard failure');
}

foreach (['test','development','preproduction','production'] as $env) {
    equal(['execute'=>false,'limit'=>100,'environment'=>$env], Gate::plan([], $env, false, false));
    equal(['execute'=>false,'limit'=>500,'environment'=>$env], Gate::plan(['--preview','--limit=500'], $env, false, false));
}
foreach (['', 'local', 'DEV', 'production ', 'invalid', 'pre'] as $env) {
    denies(static fn () => Gate::plan([], $env, true, true));
}
foreach (['test','development','preproduction','production'] as $env) {
    denies(static fn () => Gate::plan(['--execute'], $env, false, true));
}
denies(static fn () => Gate::plan(['--execute'], 'production', true, false));
foreach (['test','development','preproduction','production'] as $env) {
    equal(true, Gate::plan(['--execute','--limit=1'], $env, true, true)['execute']);
}
foreach (['--limit=0','--limit=501','--limit=001','--limit=-1','--limit=2.0','--limit=2e1','--unknown','--execute=true'] as $option) {
    denies(static fn () => Gate::plan([$option], 'test', true, true));
}
foreach ([['--preview','--execute'],['--execute','--execute'],['--limit=1','--limit=2']] as $args) {
    denies(static fn () => Gate::plan($args,'test',true,true));
}
foreach (['sif_dev'=>'development','sif_pre'=>'preproduction','factures'=>'production', 'sif_test'=>'test','sif_test_fixture'=>'test'] as $db=>$env) {
    Gate::assertActualDatabase($env,$db); $passed++;
}
foreach (['factures','sif_pre','web_dev','gestio','sif_test','sif_test_','sif_test-mine',''] as $db) {
    denies(static fn () => Gate::assertActualDatabase('development',$db));
}
foreach ([['production','sif_pre'],['preproduction','factures'],['test','factures'],['test','sif_dev'],['test','web_dev']] as [$env,$db]) {
    denies(static fn () => Gate::assertActualDatabase($env,$db));
}
$aggregate=['candidates'=>3,'issued'=>1,'reused'=>1,'conflicts'=>1,'errors'=>0,'failed_operation_refs'=>['sensitive-uuid']];
$summary=Gate::safeSummary($aggregate);
equal(['candidates'=>3,'issued'=>1,'reused'=>1,'conflicts'=>1,'errors'=>0,'ok'=>false],$summary);
equal(false,array_key_exists('failed_operation_refs',$summary));
$aggregate['conflicts']=0;
// Reallocate the conflict to a successful result: every candidate must still
// have exactly one terminal outcome, including in the happy-path fixture.
$aggregate['issued']=2;
equal(true,Gate::safeSummary($aggregate)['ok']);
foreach (['candidates','issued','reused','conflicts','errors'] as $key) {
    $bad=$aggregate;
    unset($bad[$key]);
    denies(static fn () => Gate::safeSummary($bad));
    $bad=$aggregate; $bad[$key]='1';
    denies(static fn () => Gate::safeSummary($bad));
    $bad=$aggregate; $bad[$key]=-1;
    denies(static fn () => Gate::safeSummary($bad));
}
$bad=$aggregate; $bad['issued']=4;
denies(static fn () => Gate::safeSummary($bad));

// A partial loop or lost outcome must not look like a successful grant batch.
// The reconciler accounts for every selected candidate as issued, reused,
// conflict or error. A missing outcome is a 503 integrity failure.
$incomplete=['candidates'=>2,'issued'=>1,'reused'=>0,'conflicts'=>0,'errors'=>0];
denies(static fn () => Gate::safeSummary($incomplete));
$incomplete=['candidates'=>1,'issued'=>0,'reused'=>0,'conflicts'=>0,'errors'=>0];
denies(static fn () => Gate::safeSummary($incomplete));
equal(true, Gate::safeSummary([
    'candidates'=>0,'issued'=>0,'reused'=>0,'conflicts'=>0,'errors'=>0,
])['ok']);

echo "UC111 postpayment grant execution gates: {$passed} PASS / 0 FAIL; no DB/HTTP/SMTP.\n";
