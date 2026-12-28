<?php
declare(strict_types=1);
// Joint suite: requires the canonical #2192 file, not a copied implementation.
// Run after composing the two branches in a QA worktree; no real BD or SMTP.
require_once __DIR__.'/../app/IntranetCourseStateManager.php';
require_once __DIR__.'/../app/Cur010ActivationPendingEffects.php';

function eq(mixed $actual,mixed $expected,string $label): void {
    if ($actual!==$expected) throw new RuntimeException('FAIL '.$label);
}
final class CourseStateCompositionStmt extends PDOStatement {
    public function __construct(private array $step) {}
    public function execute(?array $params=null): bool {
        eq($params,$this->step[1],'parameters');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        return $this->step[2]??[];
    }
    public function rowCount(): int { return $this->step[3]??0; }
    public function fetchColumn(int $column=0): mixed { return 'web_dev'; }
}
final class CourseStateCompositionDb extends PDO {
    public bool $tx=false;
    public array $events=[];
    public function __construct(public array $steps) {}
    public function getAttribute(int $attribute): mixed {
        return match($attribute) { PDO::ATTR_DRIVER_NAME=>'mysql',
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,default=>throw new LogicException('Attribute') };
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        eq($query,'SELECT DATABASE()','schema query');
        return new CourseStateCompositionStmt([]);
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        $s=array_shift($this->steps);
        if (!is_array($s)||!str_contains($query,$s[0])) throw new LogicException('Unexpected SQL: '.$query);
        if (str_contains($query,'FOR UPDATE') || str_starts_with($query,'UPDATE')) eq($this->tx,true,'transaction held');
        $this->events[]=$s[0];
        return new CourseStateCompositionStmt($s);
    }
    public function inTransaction(): bool { return $this->tx; }
    public function beginTransaction(): bool { eq($this->tx,false,'begin');$this->tx=true;$this->events[]='BEGIN';return true; }
    public function commit(): bool { eq($this->tx,true,'commit');$this->tx=false;$this->events[]='COMMIT';return true; }
    public function rollBack(): bool { eq($this->tx,true,'rollback');$this->tx=false;$this->events[]='ROLLBACK';return true; }
}
$ed=['any'=>'2026','mes'=>'12','curs'=>'ABC'];$id=str_repeat('b',32);
$e=array_values($ed);$legacy=[2026,'12','ABC'];
$engines=['information_schema.TABLES',[],array_fill_keys(['curs','cursos','aula','inscripcions'],'InnoDB')];
$state=fn(string $s)=>['SELECT '.chr(96).'ANY'.chr(96).',MES,CURS,ESTAT',$e,[['ANY'=>2026,'MES'=>'12','CURS'=>'ABC','ESTAT'=>$s]]];
$stage=fn(string $s)=>['SELECT ESTAT, ID_AULA FROM curs',$legacy,[['ESTAT'=>$s,'ID_AULA'=>7]]];
$tutor=['JOIN rel_cuho',[7],[['DNI'=>'TEST_TUTOR','NOM'=>'Fixture']]];
$pendingSteps=[$engines,$state('1'),$stage('1'),['SELECT codi_udg FROM cursos',$legacy,[['codi_udg'=>null]]],$tutor,
    ['UPDATE curs SET ESTAT=', ['P',...$legacy,'1'],[],1],
    ['UPDATE cursos SET codi_udg=', ['#',...$legacy,'#'],[],1]];
$ready=function(PDO $tx,array $command) use($id,$ed): bool {
    eq($tx->inTransaction(),true,'readiness under lock');
    eq(end($tx->events),'SELECT '.chr(96).'ANY'.chr(96).',MES,CURS,ESTAT','edition read first');
    eq($command['request_id'],$id,'request identity');eq($command['edition'],$ed,'edition identity');
    $tx->events[]='READY';return true;
};
$notices=[];
$notice=function(PDO $tx,array $command,array $rows) use (&$notices):array {
    eq($tx->inTransaction(),false,'delivery outside transaction');
    eq(end($tx->events),'COMMIT','delivery after commit');
    $notices=$rows;$tx->events[]='NOTICES_DELIVERED';
    return ['accepted'=>0,'qa'=>count($rows),'review'=>0,'not_sent'=>0];
};
$db=new CourseStateCompositionDb([...$pendingSteps,$state('P')]);
$m=new IntranetCourseStateManager($db,$notice,$ready);
$result=$m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null);
eq($result,['status'=>'ACADEMIC_APPLIED','state'=>'PENDENT','changed'=>true,'communications'=>['selected'=>1,'accepted'=>0,'qa'=>1,'review'=>0,'not_sent'=>0],'request_id'=>$id],'pending result');
eq($db->steps,[],'pending SQL consumed');eq(end($db->events),'NOTICES_DELIVERED','delivered after commit');
eq($notices[0]['type'],'TUTOR_PENDING','notice type');eq($notices[0]['event_id'],$id,'notice correlation');

$noTutorSteps=$pendingSteps;
$noTutorSteps[4]=['JOIN rel_cuho',[7],[['DNI'=>'PLACEHOLDER','NOM'=>'PENDENT']]];
$db=new CourseStateCompositionDb([...$noTutorSteps,$state('P')]);
$m=new IntranetCourseStateManager($db,$notice,$ready);
$result=$m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null);
eq($result['communications'],['selected'=>1,'accepted'=>0,'qa'=>1,'review'=>0,'not_sent'=>0,'archive_only'=>true],'pending archive-only result');
eq(array_column($notices,'type'),['ARCHIVE_PENDING'],'one internal intent after commit');
eq($db->steps,[],'no other academic writes');
$activeSteps=[$engines,$state('P'),$stage('P'),['SELECT codi_udg FROM cursos',$legacy,[['codi_udg'=>'#']]],$tutor,
    ['SELECT ID, ', $legacy,[['ID'=>9,'INSC CURS'=>'0','correu_pendent_inici'=>'1','correu_pendent_inici_gen'=>'0']]],
    ['UPDATE curs SET ESTAT=', ['1',...$legacy,'P'],[],1],
    ['UPDATE cursos SET codi_udg=', [null,...$legacy,null],[],1],$state('1')];
$db=new CourseStateCompositionDb($activeSteps);$notices=[];
$m=new IntranetCourseStateManager($db,$notice,$ready);
$result=$m->confirm('operator',$ed,'PENDENT','ACTIU','',$id,null);
eq($result['communications']['selected'],2,'active count');eq(array_column($notices,'type'),['TUTOR_ACTIVATED','STUDENT_ACTIVATED'],'active notices');
eq($db->steps,[],'active SQL consumed');eq(end($db->events),'NOTICES_DELIVERED','active commit and delivery');

// The existing approved academic reopening uses the SAME handler.
// No cancelled enrollment is revived. An X row never enters the notice selector.
foreach (['1'=>'ACTIU','P'=>'PENDENT'] as $target=>$label) {
    $target=(string)$target;
    $steps=[$engines,$state('0'),$stage('0'),['SELECT codi_udg FROM cursos',$legacy,[['codi_udg'=>null]]],$tutor];
    if ($target==='1') $steps[]=['SELECT ID, ', $legacy,[]];
    $steps[]=['UPDATE curs SET ESTAT=', [$target,...$legacy,'0'],[],1];
    if ($target==='P') $steps[]=['UPDATE cursos SET codi_udg=', ['#',...$legacy,'#'],[],1];
    $steps[]=$state($target);
    $db=new CourseStateCompositionDb($steps);$notices=[];
    $m=new IntranetCourseStateManager($db,$notice,$ready);
    $result=$m->confirm('operator',$ed,'ANUL·LAT',$label,'',$id,null);
    eq($result['state'],$label,'reopen state');
    eq(count($notices),1,'only tutor when no eligible students');
    eq($notices[0]['previous_state'],'0','real cancelled origin');
    eq($notices[0]['target_state'],$target,'reopen target');
    eq($db->steps,[],'reopen uses only expected academic SQL');
    eq(end($db->events),'NOTICES_DELIVERED','reopen committed');
}

$never=fn()=>throw new LogicException('Unexpected port call');
foreach (['P'=>'ALREADY_TARGET','0'=>'STALE_EDITION'] as $s=>$status) {
    $db=new CourseStateCompositionDb([$engines,$state((string)$s)]);
    $m=new IntranetCourseStateManager($db,$never,$never);
    eq($m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null)['status'],$status,'replay or stale');
    eq($db->steps,[],'no further SQL');eq(end($db->events),'ROLLBACK','no change');
}
$db=new CourseStateCompositionDb([...$pendingSteps,$state('P')]);
$m=new IntranetCourseStateManager($db,fn()=>throw new RuntimeException('SMTP uncertain'),$ready);
$result=$m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null);
eq($result['changed'],true,'SMTP failure preserves academic change');
eq($result['communications'],['selected'=>1,'accepted'=>0,'qa'=>0,'review'=>1,'not_sent'=>0],'uncertain result');
eq(end($db->events),'COMMIT','no rollback after SMTP failure');
eq($db->steps,[],'all academic SQL consumed');

$db=new CourseStateCompositionDb([...$pendingSteps,$state('P')]);
$m=new IntranetCourseStateManager($db,null,$ready);
$result=$m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null);
eq($result['changed'],true,'missing sender does not block');
eq($result['communications'],['selected'=>1,'accepted'=>0,'qa'=>0,'review'=>0,'not_sent'=>1],'not sent');
eq(end($db->events),'COMMIT','academic commit without sender');

$db=new CourseStateCompositionDb([...$pendingSteps,$state('P')]);
$m=new IntranetCourseStateManager($db,fn()=>['accepted'=>2,'qa'=>0,'review'=>0,'not_sent'=>0],$ready);
$result=$m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null);
eq($result['communications']['review'],1,'invalid sender report is review');
eq(end($db->events),'COMMIT','invalid report preserves commit');

// No external readiness adapter or notification registry is necessary.
$db=new CourseStateCompositionDb([...$pendingSteps,$state('P')]);
$m=new IntranetCourseStateManager($db,$notice);
$result=$m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null);
eq($result['changed'],true,'no mandatory external fence');
eq($result['communications']['qa'],1,'postcommit result without registry');
eq(end($db->events),'NOTICES_DELIVERED','ordinary path still completes');

$db=new CourseStateCompositionDb([$engines,$state('1')]);
$m=new IntranetCourseStateManager($db,$never,fn()=>false);
try { $m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null); throw new LogicException('Expected rejection'); }
catch (RuntimeException $ex) { eq($ex->getCode(),503,'stale identity/fence rejected'); }
eq(end($db->events),'ROLLBACK','readiness failure rollback');eq($db->steps,[],'no handler SQL');
$db=new CourseStateCompositionDb([...$pendingSteps,$state('P')]);
$checkpoints=0;
$m=new IntranetCourseStateManager($db,$never,static function()use(&$checkpoints):bool{return ++$checkpoints===1;});
try {$m->confirm('operator',$ed,'ACTIU','PENDENT','',$id,null);throw new LogicException('Expected precommit rejection');}
catch (RuntimeException $ex) {eq($ex->getCode(),503,'lost lease before commit rejected');}
eq($checkpoints,2,'lease rechecked after staging');
eq(end($db->events),'ROLLBACK','lost lease rolled back before sending');
eq($db->steps,[],'staged SQL consumed but not committed');
echo "12 composition scenarios PASS (fake PDO; no DB or SMTP)\n";
