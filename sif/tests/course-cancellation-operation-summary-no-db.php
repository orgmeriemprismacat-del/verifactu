<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationOperationSummary as Summary;
function check(bool $ok):void {if(!$ok)throw new RuntimeException('FAIL summary evidence');}
$m=['operation_id'=>str_repeat('a',32),'event_uuid'=>'event','digest'=>'digest','edition_id'=>'2026:12:ABC',
    'children'=>[['enrollment_id'=>1,'child_key'=>'child1'],['enrollment_id'=>2,'child_key'=>'child2']]];
$f=['operation_id'=>$m['operation_id'],'event_uuid'=>'event','manifest_digest'=>'digest','edition_commit'=>'COMMITTED',
    'notifications'=>'STAGED','children'=>[
        1=>$m['children'][0]+['academic'=>'COMMITTED','reservation'=>'RESERVED','reservation_case_id'=>'case1','initial_reserved_cents'=>62500,'decision_pending'=>true],
        2=>$m['children'][1]+['academic'=>'COMMITTED','reservation'=>'FISCAL_ONLY','reservation_case_id'=>'case2','initial_reserved_cents'=>0]]];
$plan=[['key'=>'s1','role'=>'STUDENT'],['key'=>'s2','role'=>'STUDENT'],['key'=>'a1','role'=>'ARCHIVE'],
    ['key'=>'t1','role'=>'TUTOR_CORPORATE'],['key'=>'s2a','role'=>'ARCHIVE'],['key'=>'i1','role'=>'IT']];
$f['notice_groups']=Summary::noticeGroups($plan,['s1'=>'ACCEPTED','s2'=>'QA','a1'=>'ACCEPTED','t1'=>'PENDING','s2a'=>'REVIEW','i1'=>'QA']);
$s=Summary::fromFacts($m,$f);
check($s['academic']['enrollments_withdrawn']===2 && $s['money']['linked_cases']===2);
check($s['money']['pending_decision_cases']===1);
check($s['money']['initial_reserved_cents']===62500 && $s['money']['reserved_enrollments']===1);
check($s['communications']['groups']['students']===['accepted'=>1,'qa'=>1,'pending'=>0,'review'=>0]);
check($s['communications']['groups']['archives']['review']===1 && $s['communications']['groups']['tutors']['pending']===1);
check(!str_contains(json_encode($s,JSON_THROW_ON_ERROR),'case1') && !str_contains(json_encode($s,JSON_THROW_ON_ERROR),'child1'));
$bad=$f;$bad['children'][2]['academic']='UNKNOWN';$s=Summary::fromFacts($m,$bad);
check($s['academic']['enrollments_withdrawn']===1 && $s['money']['initial_reserved_cents']===null && $s['money']['children_to_review']===1 && $s['money']['linked_cases']===null);
$bad=$f;$bad['children'][1]['reservation_case_id']='case2';$s=Summary::fromFacts($m,$bad);
check($s['money']['linked_cases']===null && $s['money']['initial_reserved_cents']===null);
$bad=$f;$bad['manifest_digest']='wrong';$s=Summary::fromFacts($m,$bad);
check($s['academic']['enrollments_withdrawn']===0 && $s['academic']['edition_commit']==='UNKNOWN' && $s['communications']['groups']===null);
$bad=$f;$bad['notice_groups']['students']['accepted']=5;
check(Summary::fromFacts($m,$bad)['communications']['groups']===null);
$now=$f;$now['children'][1]['decision_pending']=false;
check(Summary::fromFacts($m,$now)['money']['pending_decision_cases']===0);
unset($now['children'][1]['decision_pending']);
check(Summary::fromFacts($m,$now)['money']['pending_decision_cases']===null);
function fac(string $state,int $requested,int $authorized,int $confirmed,int $reserved):array {
    return ['state'=>$state,'requested_cents'=>(string)$requested,'authorized_cents'=>(string)$authorized,
        'confirmed_cents'=>(string)$confirmed,'reserved_cents'=>(string)$reserved,'display_json'=>'{"enrollment_ids":[1]}'];
}
check(Summary::pendingFromCase(fac('DECISION_REQUIRED',62500,0,0,62500))===true);
check(Summary::pendingFromCase(fac('AUTHORIZED',62500,10000,0,62500))===true);
check(Summary::pendingFromCase(fac('PARTIAL',62500,20000,10000,52500))===true);
check(Summary::pendingFromCase(fac('AUTHORIZED',62500,62500,0,62500))===false);
check(Summary::pendingFromCase(fac('CANCELLED',62500,0,0,0))===false);
check(Summary::pendingFromCase(fac('COMPLETED',62500,62500,62500,0))===false);
check(Summary::pendingFromCase(fac('REVIEW',62500,0,0,62500))===null);
check(Summary::pendingFromCase(fac('DECISION_REQUIRED',62500,62500,0,62500))===null);
final class DecisionStmt extends PDOStatement {
    public function __construct(private DecisionDb $db){}
    public function execute(?array $params=null):bool {$this->db->params=$params;return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->db->rows;}
}
final class DecisionDb extends PDO {
    public array $params=[],$rows=[];public string $sql='';
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{$this->sql=$query;return new DecisionStmt($this);}
}
$db=new DecisionDb();$id='11111111-2222-4333-8444-555555555555';
$db->rows=[fac('DECISION_REQUIRED',62500,0,0,62500)];
check(Summary::decisionPending($db,'operator',1,$id)===true && $db->params===[$id,'operator']
    && str_contains($db->sql,'a.actor_id=?') && !str_contains($db->sql,'FOR UPDATE'));
check(Summary::decisionPending($db,'operator',2,$id)===null);
$db->rows=[];check(Summary::decisionPending($db,'no-access',1,$id)===null);
$db->rows=[fac('CANCELLED',62500,0,0,0)];check(Summary::decisionPending($db,'operator',1,$id)===false);
echo "PASS CUR010 operation summary: academic/economic/review, natural and QA counts, scope and privacy\n";
