<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
$identity = dirname(__DIR__) . '/tools/uc082/RunIdentity.php';
if (!is_file($identity) || !class_exists(\Prisma\Sif\Service\LegacyDivergenceSnapshotInspector::class)) {
    fwrite(STDERR, "UC082_TEST_DEPENDENCIES_MISSING (#926/#918)\n"); exit(2);
}
require $identity;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\LegacyReconciliationRunRepository;
use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;
use Prisma\Sif\Service\LegacyReconciliationBatchPlan;
use Prisma\Sif\Service\LegacyReconciliationBatchService;
use Prisma\Sif\Service\LegacyReconciliationSnapshotCapture;
use Prisma\Sif\Tools\Uc082\RunIdentity;

/** SQL contract fixture, not a MySQL/locking/transaction-isolation test. */
final class Uc082Pdo extends PDO
{
    public array $runs = [], $items = [], $events = [], $queries = [];
    public array $sourceRelations = [], $sourceInvoices = [], $sourceWeb = [];
    public array $sourceLineInvoices = [];
    public array $tableEngines = [];
    public array $incidents = [], $incidentActions = [];
    public array $rechecks = [];
    public bool $failIncident = false;
    private int $lastId = 0;
    public ?int $failAtItem = null;
    public bool $failAudit = false, $failCommit = false, $failRead = false;
    private bool $inside = false;
    private array $backup = [];
    public function __construct(public string $name = 'sif_dev') {}
    public function setAttribute(int $attribute, mixed $value): bool { return true; }
    public function beginTransaction(): bool {
        if ($this->inside) return false;
        $this->backup = [$this->runs,$this->items,$this->events,$this->incidents,$this->incidentActions,$this->rechecks]; $this->inside = true; return true;
    }
    public function commit(): bool {
        if ($this->failCommit) return false;
        $this->inside = false; return true;
    }
    public function rollBack(): bool {
        [$this->runs,$this->items,$this->events,$this->incidents,$this->incidentActions,$this->rechecks] = $this->backup;
        $this->inside = false; return true;
    }
    public function inTransaction(): bool { return $this->inside; }
    public function lastInsertId(?string $name = null): string|false { return (string)$this->lastId; }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new Uc082Statement($this,$query); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
        $s = $this->prepare($query); $s->execute(); return $s;
    }
    public function exec(string $statement): int|false { $this->queries[] = $statement; return 0; }
    public function dispatch(string $sql, array $args): array {
        $this->queries[] = $sql;
        if ($sql === 'SELECT DATABASE()') return [[$this->name]];
        if(str_contains($sql,'FROM sif_audit_event')) {
            // New economics history is a separate append-only audit action.
            // This legacy fixture contains only UC082_RECHECK events.
            if(str_contains($sql,"ACTION='UC082_ECONOMIC_REVIEW'")) return [];
            $rows=array_values(array_filter($this->rechecks,fn($r)=>$r['RESOURCE_ID']===$args[0]
                && (!isset($args[1]) || json_decode($r['CHANGESET_JSON'],true)['revalidated_run']===$args[1])));
            return array_slice(array_reverse($rows),0,101);
        }
        if (str_contains($sql,'INSERT INTO errors_verifactu')) {
            if($this->failIncident)throw new RuntimeException('synthetic incident failure');
            $id=count($this->incidents)+1;$this->lastId=$id;
            $this->incidents[$id]=['ID'=>$id,'UUID_INCIDENT'=>$args[0],'RESOURCE_ID'=>$args[4],
                'SOURCE_ID'=>$args[6],'SEVERITY'=>$args[8],'CORRELATION_ID'=>$args[9],
                'IDEMPOTENCY_KEY'=>$args[10],'IDEMPOTENCY_PAYLOAD_HASH'=>$args[11],
                'REASON_CODE'=>$args[12],'DETAILS'=>$args[13],'ESTAT'=>'OPEN'];return [];
        }
        if (str_contains($sql,'FROM errors_verifactu')) {
            if(str_contains($sql,'IDEMPOTENCY_KEY'))return array_values(array_filter($this->incidents,fn($r)=>$r['IDEMPOTENCY_KEY']===$args[0]));
            return isset($this->incidents[$args[0]])?[$this->incidents[$args[0]]]:[];
        }
        if (str_contains($sql,'INSERT INTO sif_incident_action')) {
            $id=count($this->incidentActions)+1;$this->lastId=$id;
            $this->incidentActions[$id]=['ID'=>$id,'UUID_ACTION'=>$args[0],'IDEMPOTENCY_KEY'=>$args[1],'PAYLOAD_HASH'=>$args[2]];return [];
        }
        if (str_contains($sql,'FROM sif_incident_action')) {
            return array_values(array_filter($this->incidentActions,fn($r)=>$r['IDEMPOTENCY_KEY']===$args[0]));
        }
        if (str_contains($sql,'FROM information_schema.TABLES')) {
            $rows = [];
            foreach ($args as $table) {
                $engine = $this->tableEngines[$table] ?? 'InnoDB';
                if ($engine !== 'MISSING') $rows[] = ['TABLE_NAME' => $table, 'ENGINE' => $engine];
            }
            return $rows;
        }
        if (str_contains($sql,'FROM fact_rels')) {
            if ($this->failRead) throw new RuntimeException('synthetic read failure');
            return $this->sourceRelations;
        }
        if (str_contains($sql,'FROM factura WHERE')) return $this->sourceInvoices;
        if (str_contains($sql,'FROM factura_linia')) return $this->sourceLineInvoices;
        if (str_contains($sql,'FROM inscripcions')) {
            if ($this->failRead) throw new RuntimeException('synthetic WEB failure');
            return $this->sourceWeb;
        }
        if (str_contains($sql,'INSERT INTO reconciliation_run')) {
            [$uuid,$type,$source,$hash,$key,$actor,$corr,$summary] = $args;
            $this->runs[$uuid] = ['ID'=>count($this->runs)+1,'STARTED_AT'=>'2026-10-16 10:00:00','FINISHED_AT'=>null,
                'UUID_RUN'=>$uuid,'RECONCILIATION_TYPE'=>$type,'SOURCE_SYSTEM'=>$source,
                'INPUT_HASH'=>$hash,'IDEMPOTENCY_KEY'=>$key,'STATUS'=>'RUNNING','STARTED_BY'=>$actor,
                'CORRELATION_ID'=>$corr,'SUMMARY_JSON'=>$summary]; return [];
        }
        if (str_contains($sql,'FROM reconciliation_run')) {
            if(str_contains($sql,'RECONCILIATION_TYPE=?')) {
                $rows=array_values(array_filter($this->runs,fn($r)=>$r['RECONCILIATION_TYPE']===$args[0]
                    && $r['SOURCE_SYSTEM']===$args[1] && json_decode($r['SUMMARY_JSON'],true)['environment']===$args[2]
                    && $r['ID']>$args[3]));
                usort($rows,fn($a,$b)=>$a['ID']<=>$b['ID']);preg_match('/LIMIT (\d+)$/',$sql,$limit);
                return array_slice($rows,0,(int)$limit[1]);
            }
            if (str_contains($sql,'IDEMPOTENCY_KEY=?')) return array_values(array_filter($this->runs,
                fn($r)=>$r['IDEMPOTENCY_KEY']===$args[0]));
            return isset($this->runs[$args[0]]) ? [$this->runs[$args[0]]] : [];
        }
        if (str_contains($sql,'INSERT INTO reconciliation_item')) {
            if ($this->failAtItem !== null && count($this->items) >= $this->failAtItem) throw new RuntimeException('synthetic item failure');
            [$uuid,$run,$reference,$code,$json] = $args;
            $this->items[$uuid] = ['UUID_ITEM'=>$uuid,'UUID_RUN'=>$run,'SOURCE_REFERENCE'=>$reference,
                'ITEM_TYPE'=>'LEGACY_IDENTITY','DIFFERENCE_CODE'=>$code,'DIFFERENCE_JSON'=>$json,
                'RESOLUTION_STATUS'=>'PENDING','RESOLUTION_ACTION'=>'UC053_REVIEW']; return [];
        }
        if (str_contains($sql,'FROM reconciliation_item')) {
            $rows = array_values(array_filter($this->items, fn($r)=>$r['UUID_RUN']===$args[0]
                && (!isset($args[1]) || $r['SOURCE_REFERENCE']===$args[1])));
            usort($rows,fn($a,$b)=>$a['SOURCE_REFERENCE']<=>$b['SOURCE_REFERENCE']); return $rows;
        }
        if (str_contains($sql,'UPDATE reconciliation_run')) {
            $this->runs[$args[1]]['STATUS']='COMPLETED'; $this->runs[$args[1]]['SUMMARY_JSON']=$args[0]; return [];
        }
        if (str_contains($sql,'INSERT INTO sif_audit_event')) {
            if ($this->failAudit) throw new RuntimeException('synthetic audit failure');
            if(str_contains($sql,"'UC082_RECHECK'"))$this->rechecks[]=['UUID_EVENT'=>$args[0],
                'RESOURCE_ID'=>$args[3],'CHANGESET_JSON'=>$args[8]];
            $this->events[]=$args; return [];
        }
        throw new RuntimeException('Unmodelled SQL');
    }
}
final class Uc082Statement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private Uc082Pdo $db, private string $sql) {}
    public function execute(?array $params=null): bool { $this->rows=$this->db->dispatch($this->sql,$params??[]); return true; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT, int $orientation=PDO::FETCH_ORI_NEXT, int $offset=0): mixed { return array_shift($this->rows)??false; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column=0): mixed { return array_values($this->rows[0]??[])[$column]??false; }
}

function check082(bool $value, string $name): void { if (!$value) throw new RuntimeException('FAIL '.$name); echo 'PASS '.$name.PHP_EOL; }
function rejects082(callable $work, string $name): void {
    try {$work();} catch (DomainException|InvalidArgumentException|RuntimeException $e) {echo 'PASS '.$name.PHP_EOL;return;}
    throw new RuntimeException('FAIL '.$name);
}
function bundle082(): array {
    $uuid='aaaaaaaa-1111-4111-8111-000000000001';
    $base=['scope_ids'=>['101','102'],'environment'=>'development','captured_at'=>'2026-10-16T10:00:00.123456Z',
        'read_finished_at'=>'2026-10-16T10:00:02.123456Z'];
    $sif=$base+['system'=>'SIF','sif_invoices'=>[['uuid_factura'=>$uuid]],'sif_relations'=>[
        ['uuid_factura'=>$uuid,'source_type'=>'INSCRIPCIO','source_id'=>'101','relation_type'=>'ORIGIN'],
        ['uuid_factura'=>$uuid,'source_type'=>'INSCRIPCIO','source_id'=>'102','relation_type'=>'ORIGIN']]];
    $web=$base+['system'=>'WEB','legacy_inscriptions'=>[['id'=>'101']]];
    $s=json_encode($sif,JSON_THROW_ON_ERROR);$w=json_encode($web,JSON_THROW_ON_ERROR);
    $m=['scope_key'=>'development:INSCRIPCIO:'.hash('sha256',json_encode($base['scope_ids'])),'rule_version'=>'UC082-IDENTITY-V1','idempotency_key'=>'synthetic-key',
        'actor_id'=>'synthetic','correlation_id'=>'capture-request','sources'=>[]];
    foreach(['SIF'=>$s,'WEB'=>$w] as $name=>$bytes) $m['sources'][$name]=['captured_at'=>$base['captured_at'],
        'cursor'=>hash('sha256',$bytes),'scope_complete'=>true];
    return [$m,$s,$w];
}
$actor=['actor_id'=>'local-test','role'=>'TECHNICAL_RECONCILER','environment'=>'development',
    'request_id'=>'request-1','correlation_id'=>'correlation-1'];
$planner=new LegacyReconciliationBatchPlan(new RunIdentity(),new LegacyDivergenceSnapshotInspector());
$db=new Uc082Pdo();$store=new LegacyReconciliationRunRepository($db,new UuidGenerator());
$service=new LegacyReconciliationBatchService($planner,$store);
[$m,$s,$w]=bundle082();
$db->failAtItem=2;
rejects082(fn()=>$service->run($m,$s,$w,$actor),'interruption surfaces after two committed items');
check082(count($db->runs)===1 && count($db->items)===2 && current($db->runs)['STATUS']==='RUNNING','partial run remains resumable');
check082(count($db->incidents)===1 && count($db->incidentActions)===1,'partial run has one UC081 incident and opening journal');
$firstItem=array_key_first($db->items);$db->items[$firstItem]['RESOLUTION_STATUS']='RESOLVED';
$db->items[$firstItem]['RESOLVED_BY']='uc053';
$db->failAtItem=null;$result=$service->run($m,$s,$w,$actor);$run=$result['uuid_run'];
check082(count($db->items)===3 && count($db->runs)===1 && $result['status']==='COMPLETED','retry completes same run without duplicate items');
check082($db->items[$firstItem]['RESOLUTION_STATUS']==='RESOLVED' && $db->items[$firstItem]['RESOLVED_BY']==='uc053','confirmed UC053 resolution preserved');
$again=$service->run($m,$s,$w,$actor);
check082($again['uuid_run']===$run && count($db->items)===3,'completed replay idempotent');
check082(count($db->incidents)===1 && $again['summary']['incident_id']===1,'completed replay preserves original incident reference');
$db->incidents[1]['ESTAT']='RESOLVED';$service->run($m,$s,$w,$actor);
check082($db->incidents[1]['ESTAT']==='RESOLVED','replay never reopens a closed UC081 incident');
$unchangedSummary=$db->runs[$run]['SUMMARY_JSON'];
$alteredSummary=json_decode($unchangedSummary,true,64,JSON_THROW_ON_ERROR);
$alteredSummary['source_evidence']['SIF']['read_finished_at']='2026-10-16T10:00:03.123456+00:00';
$db->runs[$run]['SUMMARY_JSON']=json_encode($alteredSummary,JSON_THROW_ON_ERROR);
rejects082(fn()=>$service->run($m,$s,$w,$actor),
    'replay rejects modified frozen source end time with unchanged input hash');
$db->runs[$run]['SUMMARY_JSON']=$unchangedSummary;
$status=$service->status($run,$actor);
check082(count($status['items'])===3 && isset($status['items'][0]['evidence']), 'authorized status includes evidence for UC053 handoff');
check082(!$again['financially_verified'] && !$again['uc082_complete'] && !$again['can_resolve_items'],'completion never asserts economic resolution');
$changed=$m;$changed['scope_key']='another-scope';
rejects082(fn()=>$service->run($changed,$s,$w,$actor),'same key different scope rejected');
check082(count($db->runs)===1 && count($db->items)===3,'conflict preserves original run');
$newKey=$m;$newKey['idempotency_key']='new-key';$service->run($newKey,$s,$w,$actor);
check082(count($db->runs)===2 && count($db->items)===6,'new key preserves old history');
$denied=$actor;$denied['role']='VIEWER';$before=count($db->queries);
rejects082(fn()=>$service->run($m,$s,$w,$denied),'unauthorized role rejected');
check082(count($db->queries)===$before,'permission checked before persistence');
$wrongEnv=$actor;$wrongEnv['environment']='preproduction';
rejects082(fn()=>$service->run($m,$s,$w,$wrongEnv),'cross environment run rejected');
rejects082(fn()=>$service->status($run,$wrongEnv),'cross environment status rejected');
$partial=$m;$partial['sources']['WEB']['scope_complete']=false;
rejects082(fn()=>$service->run($partial,$s,$w,$actor),'incomplete capture rejected before run');
$precision=$m;$precision['sources']['SIF']['captured_at']='2026-10-16T10:00:00.1234561Z';
rejects082(fn()=>$service->run($precision,$s,$w,$actor),'consumer rejects unsupported submicrosecond precision');
$badTime=json_decode($s,true,64,JSON_THROW_ON_ERROR);
$badTime['read_finished_at']='2026-02-30T10:00:02Z';
$badTimeBytes=json_encode($badTime,JSON_THROW_ON_ERROR);
$badTimeManifest=$m;$badTimeManifest['sources']['SIF']['cursor']=hash('sha256',$badTimeBytes);
rejects082(fn()=>$service->run($badTimeManifest,$badTimeBytes,$w,$actor),
    'normalized nonexistent read completion date is rejected');
$badTime['read_finished_at']='2026-10-16T09:59:59Z';
$badTimeBytes=json_encode($badTime,JSON_THROW_ON_ERROR);
$badTimeManifest['sources']['SIF']['cursor']=hash('sha256',$badTimeBytes);
rejects082(fn()=>$service->run($badTimeManifest,$badTimeBytes,$w,$actor),
    'read completion before its start is rejected');
$bad=$m;$bad['sources']['WEB']['cursor']=str_repeat('0',64);
rejects082(fn()=>$service->run($bad,$s,$w,$actor),'descriptor cursor must bind real snapshot bytes');
$original=$db->items[$firstItem]['DIFFERENCE_JSON'];$db->items[$firstItem]['DIFFERENCE_JSON']='{}';
rejects082(fn()=>$service->run($m,$s,$w,$actor),'corrupted evidence prevents successful replay');
$db->items[$firstItem]['DIFFERENCE_JSON']=$original;
$removed=$db->items[$firstItem];unset($db->items[$firstItem]);
rejects082(fn()=>$service->run($m,$s,$w,$actor),'completed run missing an item is not silently repaired');
$db->items[$firstItem]=$removed;
$db->items['synthetic-duplicate']=$removed;
rejects082(fn()=>$service->run($m,$s,$w,$actor),'duplicate semantic item is detected without pretending schema uniqueness');
unset($db->items['synthetic-duplicate']);
$db2=new Uc082Pdo();$db2->failAudit=true;$store2=new LegacyReconciliationRunRepository($db2,new UuidGenerator());
rejects082(fn()=>$store2->open($planner->prepare($m,$s,$w),$actor),'audit failure blocks run creation');
check082($db2->runs===[],'audit and ledger creation share rollback');
check082($db2->incidents===[] && $db2->incidentActions===[],'audit failure also rolls back incident and opening journal');
$db2->failAudit=false;$db2->failCommit=true;
rejects082(fn()=>$store2->open($planner->prepare($m,$s,$w),$actor),'failed commit never reports success');
check082($db2->runs===[],'failed commit rolls back fixture');
$db2->failCommit=false;$db2->failIncident=true;
rejects082(fn()=>$store2->open($planner->prepare($m,$s,$w),$actor),'incident unavailable blocks untracked run');
check082($db2->runs===[] && $db2->incidents===[],'incident failure leaves no orphan run');
$source=new Uc082Pdo();$source->sourceRelations=json_decode($s,true)['sif_relations'];
$source->sourceInvoices=json_decode($s,true)['sif_invoices'];$webDb=new Uc082Pdo('web_dev');$webDb->sourceWeb=[['id'=>'101']];
$capture=new LegacyReconciliationSnapshotCapture();$bundle=$capture->capture($source,$webDb,[102,101],'development','capture-key',$actor);
$capturedPlan=$planner->prepare($bundle['manifest'],$bundle['sif'],$bundle['web']);
check082(count($capturedPlan['items'])===3,'real capture service composes with real dependency inspector');
check082(isset($capturedPlan['source_evidence']['SIF']['read_finished_at'])
    && isset($capturedPlan['source_evidence']['WEB']['read_finished_at']),
    'capture freezes both read completion instants');
$savedRelations=$source->sourceRelations;$source->sourceRelations=[];$source->sourceLineInvoices=$source->sourceInvoices;
$fromLines=$capture->capture($source,$webDb,[101,102],'development','line-source-key',$actor);
$fromLinePlan=$planner->prepare($fromLines['manifest'],$fromLines['sif'],$fromLines['web']);
check082(in_array('UNLINKED_SIF_INVOICE_REQUIRES_SCOPE_REVIEW',array_column($fromLinePlan['items'],'code'),true),
    'fiscal line origin exposes an invoice even when fact_rels bridge is absent');
$source->sourceRelations=$savedRelations;$source->sourceLineInvoices=[];
check082(!$source->inTransaction() && !$webDb->inTransaction(),'source transactions closed after capture');
check082(count(array_filter(array_merge($source->queries,$webDb->queries),fn($q)=>preg_match('/^(INSERT|UPDATE|DELETE)/',$q)))===0,'source capture executes no data mutations');
$source->tableEngines['fact_rels']='MyISAM';
rejects082(fn()=>$capture->capture($source,$webDb,[101],'development','key',$actor),
    'non-InnoDB SIF relations are denied before snapshots');
$source->tableEngines=['factura_linia'=>'MISSING'];
rejects082(fn()=>$capture->capture($source,$webDb,[101],'development','key',$actor),
    'missing SIF source table is denied before snapshots');
$source->tableEngines=[];
$webDb->tableEngines['inscripcions']='MyISAM';
rejects082(fn()=>$capture->capture($source,$webDb,[101],'development','key',$actor),
    'non-InnoDB WEB source is denied before snapshots');
$webDb->tableEngines=[];
check082(!$source->inTransaction() && !$webDb->inTransaction(),
    'failed table engine preflight opens no source transaction');
$webDb->failCommit=true;
rejects082(fn()=>$capture->capture($source,$webDb,[101],'development','commit-fail-key',$actor),
    'WEB read transaction commit failure cannot return a complete snapshot');
check082(!$webDb->inTransaction(), 'failed WEB snapshot commit is rolled back');
$webDb->failCommit=false;
$webDb->failRead=true;
rejects082(fn()=>$capture->capture($source,$webDb,[101],'development','key',$actor),'second source failure returns no partial bundle');
check082(!$webDb->inTransaction(),'failed source capture rolled back');
rejects082(fn()=>$capture->capture($source,new Uc082Pdo('gestio'),[101],'development','key',$actor),'source database pair mismatch rejected');
rejects082(fn()=>LegacyReconciliationSnapshotCapture::scope([101,101]),'duplicate scope rejected');
rejects082(fn()=>LegacyReconciliationSnapshotCapture::scope([]),'empty scope rejected');
rejects082(fn()=>LegacyReconciliationSnapshotCapture::scope([2147483648]),'out of range enrollment rejected');
$outside=json_decode($w,true);$outside['legacy_inscriptions'][]=['id'=>'999'];$outsideBytes=json_encode($outside,JSON_THROW_ON_ERROR);
$outsideManifest=$m;$outsideManifest['sources']['WEB']['cursor']=hash('sha256',$outsideBytes);
rejects082(fn()=>$service->run($outsideManifest,$s,$outsideBytes,$actor),'out of scope WEB rows rejected');
$falseActor=$actor;$falseActor['environment']='production';
rejects082(fn()=>$service->run($m,$s,$w,$falseActor),'production actor rejected');
$laterManifest=$m;$laterManifest['idempotency_key']='later-recheck';
$later=[];
foreach(['SIF'=>$s,'WEB'=>$w] as $name=>$bytes){
    $data=json_decode($bytes,true);$data['captured_at']='2026-10-16T10:05:00.123456Z';
    $data['read_finished_at']='2026-10-16T10:05:02.123456Z';
    $later[$name]=json_encode($data,JSON_THROW_ON_ERROR);
    $laterManifest['sources'][$name]['captured_at']=$data['captured_at'];
    $laterManifest['sources'][$name]['cursor']=hash('sha256',$later[$name]);
}
$oldItems=array_filter($db->items,fn($i)=>$i['UUID_RUN']===$run);
$rechecked=$service->revalidate($run,$laterManifest,$later['SIF'],$later['WEB'],$actor);
check082($rechecked['current']['uuid_run']!==$run && !$rechecked['revalidation']['reused'],'later captures create a separately traced revalidation');
check082(array_filter($db->items,fn($i)=>$i['UUID_RUN']===$run)===$oldItems,'revalidation preserves all previous items and resolutions');
$sameRecheck=$service->revalidate($run,$laterManifest,$later['SIF'],$later['WEB'],$actor);
check082($sameRecheck['revalidation']['uuid_event']===$rechecked['revalidation']['uuid_event'] && count($db->rechecks)===1,'revalidation link is idempotent');

$recheckOriginal=$db->rechecks[0]['CHANGESET_JSON'];
$corrupt=json_decode($recheckOriginal,true,64,JSON_THROW_ON_ERROR);
$corrupt['previous_plan_hash']=str_repeat('0',64);
$db->rechecks[0]['CHANGESET_JSON']=json_encode($corrupt,JSON_THROW_ON_ERROR);
rejects082(fn()=>$store->linkRevalidation($run,$rechecked['current']['uuid_run'],$actor),
    'replay refuses a previous plan hash altered inside UC082_RECHECK event');
rejects082(fn()=>$service->status($run,$actor),
    'status refuses prior recheck audit event with altered plan hash');
$db->rechecks[0]['CHANGESET_JSON']=$recheckOriginal;
$corrupt=json_decode($recheckOriginal,true,64,JSON_THROW_ON_ERROR);
$corrupt['resolutions_preserved']=false;
$db->rechecks[0]['CHANGESET_JSON']=json_encode($corrupt,JSON_THROW_ON_ERROR);
rejects082(fn()=>$store->linkRevalidation($run,$rechecked['current']['uuid_run'],$actor),
    'replay refuses an event falsely claiming preservation of UC053 resolutions');
$db->rechecks[0]['CHANGESET_JSON']=$recheckOriginal;
check082($store->linkRevalidation($run,$rechecked['current']['uuid_run'],$actor)['reused'],
    'unchanged frozen event is still safely idempotent');
// Even direct repository calls must recheck chronology under run locks.
$beforeDirectLink=$db->runs[$run]['SUMMARY_JSON'];
$previousMeta=json_decode($beforeDirectLink,true,64,JSON_THROW_ON_ERROR);
$previousMeta['source_evidence']['WEB']['read_finished_at']='2026-10-16T10:05:01.123456+00:00';
$db->runs[$run]['SUMMARY_JSON']=json_encode($previousMeta,JSON_THROW_ON_ERROR);
rejects082(fn()=>$store->linkRevalidation($run,$rechecked['current']['uuid_run'],$actor),
    'direct store link rejects prior WEB completion overlapping new SIF read');
$db->runs[$run]['SUMMARY_JSON']=$beforeDirectLink;
$readerOnlyLink=$actor;$readerOnlyLink['role']='RECONCILIATION_READER';
rejects082(fn()=>$store->linkRevalidation($run,$rechecked['current']['uuid_run'],$readerOnlyLink),
    'direct store link denies read-only role');
$overlapManifest=$laterManifest;$overlapManifest['idempotency_key']='overlapping-recheck';
$overlap=[];
foreach(['SIF','WEB'] as $name) {
    $data=json_decode($later[$name],true,64,JSON_THROW_ON_ERROR);
    $data['captured_at']='2026-10-16T10:00:01.123456Z';
    $data['read_finished_at']='2026-10-16T10:00:03.123456Z';
    $overlap[$name]=json_encode($data,JSON_THROW_ON_ERROR);
    $overlapManifest['sources'][$name]['captured_at']=$data['captured_at'];
    $overlapManifest['sources'][$name]['cursor']=hash('sha256',$overlap[$name]);
}
rejects082(fn()=>$service->revalidate($run,$overlapManifest,$overlap['SIF'],$overlap['WEB'],$actor),
    'recheck cannot start before the previous capture has finished');
// SIF may start after old SIF ends, yet before old WEB ends:
// this must be blocked by the cross-source completion maximum.
$priorSummaryBeforeOverlap=$db->runs[$run]['SUMMARY_JSON'];
$db->runs[$run]['SUMMARY_JSON'] = (static function (string $summary): string {
    $value=json_decode($summary,true,64,JSON_THROW_ON_ERROR);
    $value['source_evidence']['WEB']['read_finished_at']='2026-10-16T10:00:04.123456+00:00';
    return json_encode($value,JSON_THROW_ON_ERROR);
})($db->runs[$run]['SUMMARY_JSON']);
$crossManifest=$laterManifest;$crossManifest['idempotency_key']='cross-source-overlap';
$cross=[];
foreach (['SIF','WEB'] as $name) {
    $data=json_decode($later[$name],true,64,JSON_THROW_ON_ERROR);
    if ($name==='SIF') {
        $data['captured_at']='2026-10-16T10:00:03.123456Z';
        $data['read_finished_at']='2026-10-16T10:00:06.123456Z';
    }
    $cross[$name]=json_encode($data,JSON_THROW_ON_ERROR);
    $crossManifest['sources'][$name]['captured_at']=$data['captured_at'];
    $crossManifest['sources'][$name]['cursor']=hash('sha256',$cross[$name]);
}
rejects082(fn()=>$service->revalidate($run,$crossManifest,$cross['SIF'],$cross['WEB'],$actor),
    'new SIF capture cannot overlap previous WEB completion');
$db->runs[$run]['SUMMARY_JSON']=$priorSummaryBeforeOverlap;
$db->runs[$run]['STATUS']='RUNNING';
$existingRechecks=count($db->rechecks);
rejects082(fn()=>$service->revalidate($run,$laterManifest,$later['SIF'],$later['WEB'],$actor),
    'RUNNING previous lot cannot be revalidated even when a later capture exists');
rejects082(fn()=>$store->linkRevalidation($run,$rechecked['current']['uuid_run'],$actor),
    'direct repository recheck rejects an incomplete previous lot');
check082(count($db->rechecks)===$existingRechecks,
    'rejecting an incomplete previous lot creates no recheck event');
$db->runs[$run]['STATUS']='COMPLETED';
check082($store->linkRevalidation($run,$rechecked['current']['uuid_run'],$actor)['reused'],
    'completed previous lot preserves idempotent recheck lookup');
$parentView=$service->status($run,$actor);
check082($parentView['revalidations'][0]['revalidated_run']===$rechecked['current']['uuid_run'],'status exposes subsequent capture history');
rejects082(fn()=>$service->revalidate($run,$m,$s,$w,$actor),'old captures cannot be presented as a fresh revalidation');
rejects082(fn()=>$store->linkRevalidation($run,$run,$actor),'a run cannot revalidate itself');
$reader=$actor;$reader['role']='RECONCILIATION_READER';$reader['source_channel']='SIF_PANEL';
$query=new \Prisma\Sif\Service\LegacyReconciliationQueryService($store);
$page=$query->page(0,1,$reader);
check082(count($page['runs'])===1 && $page['has_more'],'operator list uses bounded keyset pagination');
$secondPage=$query->page($page['next_after_id'],1,$reader);
check082($secondPage['runs'][0]['id']>$page['runs'][0]['id'],'next page does not repeat the preceding run');
check082($query->status($run,$reader)['uuid_run']===$run,'read role can inspect a run');
rejects082(fn()=>$service->run($m,$s,$w,$reader),'read role cannot create or resume a run');
$controller=new \Prisma\Sif\Http\LegacyReconciliationReadController($query);
$mapped=\Prisma\Sif\Http\LegacyReconciliationReadController::actor(['actor_id'=>'operator','roles'=>['AUDITOR']],
    ['AUDITOR'],'development','SIF_PANEL','panel-request');
check082($controller->handle(['action'=>'status','uuid_run'=>$run],$mapped)['ok'],'authenticated operator controller returns authorized status');
rejects082(fn()=>$controller->handle(['action'=>'run'],$mapped),'read controller cannot route a write action');
rejects082(fn()=>$controller->handle(['action'=>'list','after_id'=>'0'],$mapped),'read controller rejects a string cursor');
rejects082(fn()=>\Prisma\Sif\Http\LegacyReconciliationReadController::actor(['actor_id'=>'operator','roles'=>['AUDITOR']],
    [],'development','SIF_PANEL','panel-request'),'empty read role configuration denies access');
$full=$m;$full['rule_version']='UC082-IDENTITY-V2';$full['idempotency_key']='full-inventory';
$unlinkedSif=json_decode($s,true);$unlinkedSif['sif_relations']=[];
$unlinkedBytes=json_encode($unlinkedSif,JSON_THROW_ON_ERROR);$full['sources']['SIF']['cursor']=hash('sha256',$unlinkedBytes);
$fullResult=$service->run($full,$unlinkedBytes,$w,$actor);
check082(count($fullResult['items'])===3,'V2 persists unlinked SIF invoice and WEB enrollment plus financial gap');
check082($fullResult['summary']['inventory_mode']==='FULL','full inventory coverage is explicit');
$legacyPlan=$planner->prepare($m,$s,$w);
check082($legacyPlan['inventory_mode']==='RELATIONS_ONLY','V1 input keeps historical comparator semantics');
check082(!\Prisma\Sif\Service\LegacyReconciliationBatchService::compatibleRecheckRules('UC082-IDENTITY-V2','UC082-IDENTITY-V1'),
    'revalidation cannot silently downgrade inventory coverage');
$upgrade=$laterManifest;$upgrade['rule_version']='UC082-IDENTITY-V2';$upgrade['idempotency_key']='upgrade-recheck';
$upgraded=$service->revalidate($run,$upgrade,$later['SIF'],$later['WEB'],$actor);
check082($upgraded['current']['summary']['rule_version']==='UC082-IDENTITY-V2','V1 lot can be revalidated by a new traced V2 lot');
$noPre=(new \Prisma\Sif\Service\LegacyReconciliationQueryService($store))->page(0,25,$wrongEnv);
check082($noPre['runs']===[],'operator page never includes another environment');
$freshLink=$laterManifest;$freshLink['idempotency_key']='recheck-link-recovery';
$unlinkedRun=$service->run($freshLink,$later['SIF'],$later['WEB'],$actor);
$db->runs[$run]['STATUS']='RUNNING';
$eventCount=count($db->rechecks);
rejects082(fn()=>$store->linkRevalidation($run,$unlinkedRun['uuid_run'],$actor),
    'direct repository rejects first-time recheck if previous lot is partial');
check082(count($db->rechecks)===$eventCount,
    'partial previous lot cannot insert an audit recheck even for a new pair');
$db->runs[$run]['STATUS']='COMPLETED';
$db->failAudit=true;
rejects082(fn()=>$store->linkRevalidation($run,$unlinkedRun['uuid_run'],$actor),'recheck audit failure is surfaced');
check082(count($db->rechecks)===$eventCount && $db->runs[$unlinkedRun['uuid_run']]['STATUS']==='COMPLETED',
    'failed recheck link preserves its independently completed capture');
$db->failAudit=false;$recoveredLink=$store->linkRevalidation($run,$unlinkedRun['uuid_run'],$actor);
check082(!$recoveredLink['reused'] && count($db->rechecks)===$eventCount+1,'recheck link can be recovered without another capture');
$history=current($db->runs);$history['RECONCILIATION_TYPE']='TPV_FILE';$db->runs[$run]=$history;
rejects082(fn()=>$service->run($m,$s,$w,$actor),'TPV run cannot be reused by UC082');
echo "UC082_LOCAL_FIXTURES_COMPLETE; MYSQL_AND_CROSS_HOST_NOT_EXECUTED\n";
