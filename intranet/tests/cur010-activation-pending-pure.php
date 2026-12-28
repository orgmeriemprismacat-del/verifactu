<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Cur010ActivationPendingEffects.php';
function check(bool $ok, string $case): void {
    if (!$ok) { throw new RuntimeException($case); }
}
function rejected(callable $fn): bool {
    try { $fn(); } catch (DomainException|InvalidArgumentException $e) { return true; }
    return false;
}
$c = Cur010ActivationPendingEffects::class;
check($c::stateChange('1','P') === ['changed'=>true,'estat'=>'P','codi_udg'=>'#'], 'pending');
check($c::stateChange('P','1') === ['changed'=>true,'estat'=>'1','codi_udg'=>null], 'activation');
check($c::stateChange('1','1')['changed'] === false, 'noop');
check($c::stateChange('0','1') === ['changed'=>true,'estat'=>'1','codi_udg'=>null], 'cancelled edition academic activation');
check($c::stateChange('0','P') === ['changed'=>true,'estat'=>'P','codi_udg'=>'#'], 'cancelled edition academic pending');
check(rejected(fn() => $c::stateChange('P','0')), 'cancellation elsewhere');
$tutors = [['DNI'=>'T1','NOM'=>'Tutor'],['DNI'=>'T1','NOM'=>'Tutor'],['DNI'=>'T2','NOM'=>'PENDENT']];
$students = [
    ['ID'=>1,'INSC CURS'=>'0','correu_pendent_inici'=>'1'],
    ['ID'=>2,'INSC CURS'=>'0','correu_pendent_inici_gen'=>'1'],
    ['ID'=>3,'INSC CURS'=>'0','correu_pendent_inici'=>'0'],
    ['ID'=>4,'INSC CURS'=>'B','correu_pendent_inici'=>'1'],
    ['ID'=>5,'INSC CURS'=>'1','correu_pendent_inici'=>'1'],
    ['ID'=>6,'INSC CURS'=>'M','correu_pendent_inici_gen'=>'1'],
];
$p = $c::noticePlan('evt-1','P',$tutors,$students);
check(count($p) === 1 && $p[0]['type'] === 'TUTOR_PENDING', 'pending tutor only');
$fallback=$c::noticePlan('evt-1','P',[], $students);
check(count($fallback)===1 && $fallback[0]['type']==='ARCHIVE_PENDING','one internal notice without tutor');
check($fallback===$c::noticePlan('evt-1','P',[['DNI'=>'PLACEHOLDER','NOM'=>'PENDENT']],[]),'placeholder same fallback');
check(!isset($fallback[0]['tutor_id'],$fallback[0]['enrollment_id']) && $fallback[0]['key']!==$p[0]['key'],'no fictitious recipient');
check(count($c::noticePlan('evt-1','P',[['DNI'=>'T1','NOM'=>'Tutor'],['DNI'=>'T2','NOM'=>'Segon']],[]))===2,'two original tutor lots, no added archive');
check($c::noticePlan('evt-1','1',[],[])===[],'activation unchanged');
$intent=$fallback[0]+['target_state'=>'P','previous_state'=>'1'];
$c::validateIntent($intent);
check(rejected(fn()=>$c::validateIntent($intent+['tutor_id'=>'fake'])),'cannot add tutor to internal notice');
check(rejected(fn()=>$c::validateIntent(array_replace($intent,['previous_state'=>'P']))),'no repeat pending notice');
$a = $c::noticePlan('evt-2','1',$tutors,$students);
check(count($a) === 3 && array_column(array_slice($a,1),'enrollment_id') === [1,2], 'only legacy eligible');
check($a === $c::noticePlan('evt-2','1',$tutors,$students), 'stable replay keys');
check($a[0]['key'] !== $p[0]['key'], 'different event');
check($a[1]['payment_link_policy'] === 'RESOLVE_AUTHORIZED_AT_SEND', 'no bearer in outbox');
check(rejected(fn() => $c::noticePlan('','1',[],[])), 'event invalid');
check(rejected(fn() => $c::noticePlan('evt','1',[],[['ID'=>0,'INSC CURS'=>'0','correu_pendent_inici'=>'1']])), 'invalid enrollment');
echo "CUR010 pure contract OK\n";
