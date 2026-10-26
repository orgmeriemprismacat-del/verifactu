<?php
declare(strict_types=1);
/** Throwaway MySQL8 fixture only. Explicit opt-in DSN required. Never hosting. */
require_once __DIR__.'/../uc130/CommercialService.php';
use Prisma\Intranet\Uc130\{CommercialService,CommercialRepository,CommercialSources,CommercialValue,Uc130Error};
$dsn=getenv('UC130_TEST_DSN')?:'';
if (!str_contains($dsn,'dbname=uc130_test')) { fwrite(STDERR,"UC130_TEST_DSN must name throwaway uc130_test database\n"); exit(2); }
function connection(): PDO { return new PDO(getenv('UC130_TEST_DSN'),getenv('UC130_TEST_USER'),getenv('UC130_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
if (!preg_match('/(?:^|;)host=(127\.0\.0\.1|localhost|uc130-test-mysql)(?:;|$)/',substr($dsn,6))) throw new RuntimeException('Local fixture host required');
$pdo=connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn()!=='uc130_test' || !str_starts_with((string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION),'8.')) throw new RuntimeException('Exact MySQL8 uc130_test fixture required');
foreach (['uc130_audit_event','uc130_confirmation_journal','uc130_commercial_draft','uc130_commercial_line','uc130_membership','uc130_commercial_group'] as $table) $pdo->exec('DROP TABLE IF EXISTS '.$table);
$sql=file_get_contents(__DIR__.'/../database/schema-candidates/uc130_commercial_groups_mysql8.sql');
$sql=preg_replace('/^--.*$/m','',$sql);
foreach (explode(';',$sql) as $statement) if (preg_match('/\bCREATE TABLE\b/',$statement)) $pdo->exec($statement);
final class FixtureSources implements CommercialSources
{
    public string $state='EDITABLE'; public bool $fence=true; public int $revision=1;
    public function assertCompanyAccess(string $actor,string $company):void { if ($actor!=='secretaria'||$company!=='SYNTHETIC') throw new Uc130Error('FORBIDDEN',403); }
    public function companies(string $actor,string $query):array { return $query===''||str_contains('Fixture school',$query)?[['company_reference'=>'SYNTHETIC']]:[]; }
    public function enrollments(string $actor,string $company,string $query):array { return []; }
    public function quote(string $actor,string $company,array $enrollmentIds,array $agreements):array {
        $lines=[];
        foreach ($enrollmentIds as $id) $lines[]=['id_insc'=>$id,'display_name'=>'Synthetic '.$id,'course_edition'=>$id%2?'A':'B',
            'source_reference'=>'fixture:'.$this->revision,'tariff_version'=>(string)$this->revision,'current_cents'=>8000,
            'candidate_cents'=>($agreements[$id]['cents']??8000),'price_basis'=>isset($agreements[$id])?'agreed':'tariff',
            'fiscal_coverage'=>'none','origin_idpag_reference'=>'ORIGIN-'.$id,'web_pending_cents'=>5000];
        return ['lines'=>$lines,'source_hash'=>CommercialValue::hash([$this->revision,$enrollmentIds])];
    }
    public function coverage(string $actor,string $company,array $enrollmentIds,bool $previouslyLocked):array { $state=$previouslyLocked?'LOCKED':$this->state;return ['state'=>$state,'can_edit'=>$state==='EDITABLE','reason'=>$state]; }
    public function withConfirmationFence(string $actor,string $company,array $ids,callable $operation):mixed { if (!$this->fence)throw new Uc130Error('NO_PAYMENT_FENCE',503);return $operation(); }
}
$sources=new FixtureSources(); $repo=new CommercialRepository($pdo);$service=new CommercialService($repo,$sources);$passed=0;
function check(bool $ok,string $name):void { global $passed;if (!$ok)throw new RuntimeException('FAIL '.$name);++$passed; }
function reject(callable $f,int $status,string $name):void { try {$f();}catch(Throwable $e){check($e->getCode()===$status,$name.' status '.$e->getCode());return;}throw new RuntimeException('Expected failure: '.$name); }
function command(array $detail,string $request,array $extra=[]):array { return array_merge(['group_id'=>$detail['group']['group_id'],'group_version'=>$detail['group']['commercial_version'],'draft_version'=>$detail['draft']['draft_version']??0,'draft_id'=>$detail['draft']['draft_id']??null,'request_id'=>$request],$extra); }
function confirm(CommercialService $service,array $detail,string $request):array { return $service->confirm('secretaria',command($detail,$request,['payload_hash'=>$detail['draft']['payload_hash']])); }
$create=['company_reference'=>'SYNTHETIC','label'=>'One member','enrollment_ids'=>[1],'request_id'=>'create-1'];
$d=$service->create('secretaria',$create);
check($d['group']['commercial_version']===0&&$d['group']['members']===[],'create is draft only');
check($d['draft']['enrollment_ids']===[1]&&$d['preview']['after_total_cents']===8000,'single member allowed');
check($service->create('secretaria',$create)==$d,'creation replay exact');
reject(fn()=>$service->create('secretaria',array_merge($create,['label'=>'changed'])),409,'creation replay payload mismatch');
$d=confirm($service,$d,'confirm-1');
check($d['group']['commercial_version']===1&&count($d['group']['members'])===1,'atomic initial confirm');
check($d['draft']===null,'draft closed');
$rows=$pdo->query('SELECT origin_idpag_reference FROM uc130_commercial_line')->fetchAll(PDO::FETCH_COLUMN);check($rows===['ORIGIN-1'],'historical IDPAG relation preserved');
$stageCmd=command($d,'stage-2',['enrollment_ids'=>[1,2]]);$d=$service->stage('secretaria',$stageCmd);
check(count($d['group']['members'])===1&&count($d['draft']['lines'])===2,'stage leaves effective members intact');
check($service->stage('secretaria',$stageCmd)==$d,'stage request replay');
reject(fn()=>$service->recalculate('secretaria',array_merge(command($d,'stale'),['draft_version'=>0])),409,'stale draft');
$d=$service->agreement('secretaria',command($d,'agreement-1',['id_insc'=>1,'cents'=>7501,'reason'=>'Synthetic negotiated price','valid_from'=>'2026-01-01','valid_until'=>'2030-01-01']));
check($d['draft']['lines'][0]['candidate_cents']===7501&&$d['group']['members'][0]['current_cents']===8000,'agreement proposal does not apply');
$d=confirm($service,$d,'confirm-2');
check(count($d['group']['members'])===2&&$d['group']['members'][0]['current_cents']===7501,'members and price commit together');
check($d['group']['members'][0]['agreement']['reason']==='Synthetic negotiated price','agreement provenance stored');
$d=$service->recalculate('secretaria',command($d,'recalc-1'));
check($d['draft']['lines'][0]['candidate_cents']===7501,'recalculation preserves agreement');
$stale=$d;$sources->revision++;
reject(fn()=>confirm($service,$stale,'tariff-changed'),409,'fresh tariff source hash mismatch');
check($service->detail('secretaria',$d['group']['group_id'])['group']['commercial_version']===2,'source conflict no version applied');
$d=$service->recalculate('secretaria',command($d,'recalc-2'));
$sources->fence=false;reject(fn()=>confirm($service,$d,'no-fence'),503,'missing payment fence closed');$sources->fence=true;
$d=$service->discard('secretaria',command($d,'discard-1'));
check($d['draft']===null&&count($d['group']['members'])===2,'discard leaves effective state');
$d=$service->stage('secretaria',command($d,'stage-remove',['enrollment_ids'=>[2]]));
check($d['preview']['changes'][0]['membership']==='REMOVED','removed line included in preview');
$d=confirm($service,$d,'confirm-remove');
check($repo->historicalIds($d['group']['group_id'])===[1,2],'coverage includes removed historical member');
check((int)$pdo->query('SELECT COUNT(*) FROM uc130_membership WHERE ended_at IS NOT NULL')->fetchColumn()===1,'membership history retained');
// Membership uniqueness is asserted by MySQL itself after an earlier insertion
// in the same transaction; both that insertion and all prices must roll back.
$other=$service->create('secretaria',['company_reference'=>'SYNTHETIC','label'=>'Other','enrollment_ids'=>[2,3],'request_id'=>'other']);
reject(fn()=>confirm($service,$other,'other-confirm'),409,'exclusive active membership');
check((int)$pdo->query('SELECT COUNT(*) FROM uc130_membership WHERE enrollment_id=3')->fetchColumn()===0,'duplicate rollback includes all new memberships');
check($service->detail('secretaria',$other['group']['group_id'])['group']['commercial_version']===0,'duplicate rollback keeps old group version');
check((int)$pdo->query("SELECT COUNT(*) FROM uc130_commercial_line WHERE group_id='".$other['group']['group_id']."'")->fetchColumn()===0,'duplicate rollback keeps prices absent');
$sources->state='LOCKED';reject(fn()=>$service->recalculate('secretaria',command($d,'first-receipt')),409,'first partial receipt blocks backend');
$sources->state='EDITABLE';check($service->detail('secretaria',$d['group']['group_id'])['editor']['state']==='LOCKED','lock survives refund/source reset');
reject(fn()=>$service->detail('intruder',$d['group']['group_id']),403,'company authorization');
$sources->state='REVIEW';reject(fn()=>$service->recalculate('secretaria',command($other,'source-outage')),503,'uncertain SIF no mutation');
check($service->journal('secretaria',$d['group']['group_id'],'confirm-2')['state']==='COMMITTED','durable journal recovery');
check(count($service->history('secretaria',$d['group']['group_id'])['events'])>=8,'append-only history populated');
check(count($service->search('secretaria')['groups'])===2,'real paginated search');
check(count($service->search('secretaria','%')['groups'])===0,'literal SQL wildcard escaped');
check(CommercialValue::hash(['b'=>2,'a'=>1])===CommercialValue::hash(['a'=>1,'b'=>2]),'canonical payload hash');
$pdo->exec('ALTER TABLE uc130_audit_event DROP FOREIGN KEY uc130_audit_group');
$pdo->exec('ALTER TABLE uc130_audit_event ENGINE=MyISAM');
$entered=false;
reject(function()use($repo,&$entered){$repo->transaction(function()use(&$entered){$entered=true;});},503,'mixed-engine installation rejected');
check(!$entered,'nontransactional installation rejected before any business write');
$pdo->exec('ALTER TABLE uc130_audit_event ENGINE=InnoDB');
$pdo->exec('ALTER TABLE uc130_audit_event ADD CONSTRAINT uc130_audit_group FOREIGN KEY (group_id) REFERENCES uc130_commercial_group(group_id)');
echo json_encode(['passed'=>$passed,'failed'=>0,'scope'=>'MySQL 8 throwaway fixture, real repository/service, synthetic authoritative adapters','mysql'=>$pdo->getAttribute(PDO::ATTR_SERVER_VERSION)],JSON_PRETTY_PRINT)."\n";
