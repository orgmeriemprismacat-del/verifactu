<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Cur010ActivationPendingEffects.php';

function eq(mixed $actual, mixed $expected, string $case): void {
    if ($actual !== $expected) {
        throw new RuntimeException($case . ': unexpected result');
    }
}
final class Cur010TestPDO extends PDO {
    public array $steps;
    public array $executed = [];
    public bool $transaction = true;
    public function __construct(array $steps) { $this->steps = $steps; }
    public function inTransaction(): bool { return $this->transaction; }
    public function getAttribute(int $attribute): mixed { return PDO::ERRMODE_EXCEPTION; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $step = array_shift($this->steps);
        if (!is_array($step) || !str_contains($query, $step[0])) {
            throw new RuntimeException('Unexpected SQL: ' . $query);
        }
        $this->executed[] = $query;
        return new Cur010TestStatement($step);
    }
    public function commit(): bool { throw new RuntimeException('Service must not commit'); }
    public function rollBack(): bool { throw new RuntimeException('Service must not rollback caller transaction'); }
}
final class Cur010TestStatement extends PDOStatement {
    public function __construct(private array $step) {}
    public function execute(?array $params = null): bool {
        eq($params, $this->step[1], 'SQL parameters');
        if (($this->step[4] ?? false) === true) { throw new PDOException('synthetic failure'); }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        return $this->step[2] ?? [];
    }
    public function rowCount(): int { return $this->step[3] ?? 0; }
}
$c = Cur010ActivationPendingEffects::class;
$ed = [2026, '12', 'ABC'];
$locked = ['SELECT ESTAT, ID_AULA FROM curs', $ed, [['ESTAT'=>'1','ID_AULA'=>7]]];
$db = new Cur010TestPDO([
    $locked,
    ['SELECT codi_udg FROM cursos', $ed, [['codi_udg'=>null]]],
    ['JOIN rel_cuho', [7], [['DNI'=>'T1','NOM'=>'Tutor']]],
    ['UPDATE curs SET ESTAT=', ['P', ...$ed,'1'], [], 1],
    ['UPDATE cursos SET codi_udg=', ['#', ...$ed, '#'], [], 1],
]);
$notices = [];
$result = $c::stage($db,'evt-p',...array_merge($ed,['1','P',function (PDO $tx, array $notice) use (&$notices,$db): void {
    eq($tx,$db,'shared transaction');
    $notices[]=$notice;
}]));
eq($result,['changed'=>true,'notices'=>1],'pending stage');
eq($notices[0]['type'],'TUTOR_PENDING','notice type');
eq($notices[0]['previous_state'],'1','original state carried to planner');
$c::validateIntent($notices[0]);
try { $c::validateIntent(array_replace($notices[0],['tutor_id'=>'OTHER'])); throw new RuntimeException('tampered intent accepted'); } catch (InvalidArgumentException $e) { eq($e->getMessage(),'CUR010_INTENT_INVALID','key binding'); }
eq($db->steps,[],'no extra writes');
$noop = new Cur010TestPDO([$locked]);
eq($c::stage($noop,'evt-noop',...array_merge($ed,['1','1',function (): void {
    throw new RuntimeException('No-op enqueued notice');
}])),['changed'=>false,'notices'=>0],'noop');
$drift = new Cur010TestPDO([$locked,['SELECT codi_udg FROM cursos',$ed,[['codi_udg'=>'REAL-UDG']]]]);
try {
    $c::stage($drift,'evt-drift',...array_merge($ed,['1','P',fn()=>null]));
    throw new RuntimeException('Drift must reject');
} catch (DomainException $e) { eq($e->getMessage(),'CUR010_LEGACY_REVIEW','UDG preserved'); }
$notice=$notices[0];
$pLocked=['SELECT ESTAT, ID_AULA FROM curs',$ed,[['ESTAT'=>'P','ID_AULA'=>7]]];
$qa=new Cur010TestPDO([$pLocked]);
eq($c::stageAcceptedNotice($qa,$notice,fn()=>false),'REVIEW','QA or stale ACK no write');
eq(count($qa->executed),1,'QA no flag write');
$shared=new Cur010TestPDO([$pLocked,['SELECT `ANY`, MES, CURS FROM curs WHERE ID_AULA=',[7],[[],[]]]]);
eq($c::stageAcceptedNotice($shared,$notice,fn()=>true),'REVIEW','shared classroom no flag');
$real=new Cur010TestPDO([
    $pLocked,
    ['SELECT `ANY`, MES, CURS FROM curs WHERE ID_AULA=',[7],[['ANY'=>2026,'MES'=>'12','CURS'=>'ABC']]],
    ['SELECT avisar_tutor FROM cursos',$ed,[['avisar_tutor'=>0]]],
    ['SELECT avisar_tutor FROM aula',[7],[['avisar_tutor'=>0]]],
    ['UPDATE cursos SET avisar_tutor=1',$ed,[],1],
    ['UPDATE aula SET avisar_tutor=1',[7],[],1],
]);
eq($c::stageAcceptedNotice($real,$notice,fn()=>true),'APPLIED','real accepted tutor batch');
eq($real->steps,[],'tutor flag writes only');
$student=$c::noticePlan('evt-a','1',[],[['ID'=>9,'INSC CURS'=>'0','correu_pendent_inici_gen'=>'1']])[0]
    + ['year'=>2026,'month'=>'12','course'=>'ABC','previous_state'=>'P','target_state'=>'1','classroom_id'=>7];
$studentAck=new Cur010TestPDO([
    $locked,
    ['SELECT `INSC CURS`, correu_pendent_inici',[9,...$ed],[['INSC CURS'=>'0','correu_pendent_inici'=>'0','correu_pendent_inici_gen'=>'1']]],
    ["UPDATE inscripcions SET correu_pendent_inici='X'",[9,...$ed],[],1],
]);
eq($c::stageAcceptedNotice($studentAck,$student,fn()=>true),'APPLIED','student marker after real ACK');
$withdrawn=new Cur010TestPDO([
    $locked,
    ['SELECT `INSC CURS`, correu_pendent_inici',[9,...$ed],[['INSC CURS'=>'B','correu_pendent_inici'=>'1']]],
]);
eq($c::stageAcceptedNotice($withdrawn,$student,fn()=>true),'REVIEW','withdrawn not modified');
$replay=new Cur010TestPDO([
    $locked,
    ['SELECT `INSC CURS`, correu_pendent_inici',[9,...$ed],[['INSC CURS'=>'0','correu_pendent_inici'=>'X','correu_pendent_inici_gen'=>'1']]],
]);
eq($c::stageAcceptedNotice($replay,$student,fn()=>true),'ALREADY_APPLIED','student ACK replay');
$reopen = new Cur010TestPDO([
    ['SELECT ESTAT, ID_AULA FROM curs', $ed, [['ESTAT'=>'0','ID_AULA'=>7]]],
    ['SELECT codi_udg FROM cursos', $ed, [['codi_udg'=>''],['codi_udg'=>null]]],
    ['JOIN rel_cuho', [7], [['DNI'=>'T2','NOM'=>'PENDENT']]],
    ['SELECT ID, `INSC CURS`', $ed, []],
    ['UPDATE curs SET ESTAT=', ['1', ...$ed,'0'], [], 1],
    ['UPDATE cursos SET codi_udg=', [null, ...$ed, null], [], 1],
]);
eq($c::stage($reopen,'evt-reopen',...array_merge($ed,['0','1',function (): void {
    throw new RuntimeException('Unexpected notification');
}])),['changed'=>true,'notices'=>0],'reopen edition only');
eq($reopen->steps,[],'no enrollment or financial updates');
echo "CUR010 fake PDO contract OK\n";
