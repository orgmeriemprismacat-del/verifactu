<?php
declare(strict_types=1);
namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Contract\FactRelationMaintenanceStore;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FactRelationMaintenancePolicy as Policy;

/** Two local commits with an immutable WEB receipt, never a distributed transaction. */
final class PdoFactRelationMaintenanceStore implements FactRelationMaintenanceStore
{
    public function __construct(private PDO $sif, private PDO $web, private string $environment) {}

    public function snapshot(string $uuid): array
    {
        $this->assertPair();
        return $this->readSnapshot($uuid,false);
    }

    public function history(string $uuid, ?string $beforeItem = null): array
    {
        $this->assertPair();
        $where='';$args=[$uuid];
        if ($beforeItem!==null) {
            $cursor=$this->rows($this->sif,
                'SELECT CREATED_AT FROM fact_relation_maintenance_command WHERE UUID_FACTURA=? AND UUID_ITEM=?',[$uuid,$beforeItem]);
            if (count($cursor)!==1) throw SifException::notFound('UC044_HISTORY_CURSOR_INVALID');
            $where=' AND (CREATED_AT < ? OR (CREATED_AT = ? AND UUID_ITEM < ?))';
            array_push($args,$cursor[0]['CREATED_AT'],$cursor[0]['CREATED_AT'],$beforeItem);
        }
        $items=$this->rows($this->sif,
            'SELECT UUID_RUN,UUID_ITEM,STATUS,INTENT_JSON,RESULT_JSON,CREATED_AT,FINISHED_AT
             FROM fact_relation_maintenance_command WHERE UUID_FACTURA=?'.$where.' ORDER BY CREATED_AT DESC,UUID_ITEM DESC LIMIT 51',$args);
        $more=count($items)>50;$items=array_slice($items,0,50);
        foreach ($items as &$item) {
            $intent=json_decode($item['INTENT_JSON'],true,64,JSON_THROW_ON_ERROR);
            $result=$item['RESULT_JSON']===null?[]:json_decode($item['RESULT_JSON'],true,64,JSON_THROW_ON_ERROR);
            unset($item['INTENT_JSON'],$item['RESULT_JSON']);
            $item['ACTOR_ID']=$intent['actor_id'];$item['ACTOR_ROLE']=$intent['actor_role'];
            $item['REASON_CODE']=$intent['reason'];$item['OPERATION']=$intent['operation'];
            $item['BEFORE']=$result['before']??null;$item['AFTER']=$result['after']??null;
            $item['CORRELATION_ID']=$intent['correlation_id'];
        }
        unset($item);
        return ['items'=>$items,'next_cursor'=>$more?$items[count($items)-1]['UUID_ITEM']:null];
    }

    public function prepare(array $intent): array
    {
        $this->assertReady();
        $key=Policy::hash(['actor'=>$intent['actor_id'],'key'=>$intent['idempotency_key']]);
        $run=(new UuidGenerator())->generate();
        $item=(new UuidGenerator())->generate();
        $this->begin($this->sif);
        try {
            $invoice=$this->rows($this->sif,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? LIMIT 2',[$intent['uuid_factura']]);
            if (count($invoice)!==1) throw SifException::notFound('UC044_INVOICE_NOT_FOUND');
            $this->statement($this->sif,
                "INSERT INTO fact_relation_maintenance_command
                 (UUID_RUN,UUID_ITEM,KEY_HASH,UUID_FACTURA,INPUT_HASH,INTENT_JSON,STATUS)
                 VALUES (?,?,?,?,?,?,'PREPARED') ON DUPLICATE KEY UPDATE STATUS=STATUS",
                [$run,$item,$key,$intent['uuid_factura'],$intent['input_hash'],Policy::json($intent)]);
            $rows=$this->rows($this->sif,'SELECT * FROM fact_relation_maintenance_command WHERE KEY_HASH=? FOR UPDATE',[$key]);
            if (count($rows)!==1 || !hash_equals((string)$rows[0]['INPUT_HASH'],$intent['input_hash'])) {
                throw SifException::conflict('UC044_IDEMPOTENCY_CONFLICT');
            }
            $command=$rows[0];
            if ($command['UUID_ITEM']===$item) $this->audit($command,$intent,'PREPARED',null,null);
            $this->commit($this->sif);
            return $command;
        } catch (\Throwable $error) {
            $this->rollback($this->sif);
            throw $error;
        }
    }

    public function execute(array $command, callable $decide): array
    {
        $this->assertReady();
        // READ COMMITTED makes each revalidation fresh after obtaining WEB locks.
        $this->sif->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->web->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->begin($this->sif);
        $webCommitted=false;
        try {
            $commands=$this->rows($this->sif,'SELECT * FROM fact_relation_maintenance_command WHERE UUID_ITEM=? FOR UPDATE',[$command['UUID_ITEM']]);
            if (count($commands)!==1 || !hash_equals((string)$commands[0]['INPUT_HASH'],(string)$command['INPUT_HASH'])) {
                throw SifException::conflict('UC044_COMMAND_NOT_FOUND');
            }
            $command=$commands[0];
            $intent=json_decode($command['INTENT_JSON'],true,64,JSON_THROW_ON_ERROR);
            if ($command['STATUS']!=='PREPARED') {
                $result=json_decode((string)$command['RESULT_JSON'],true,64,JSON_THROW_ON_ERROR);
                if (!is_array($result)
                    || !in_array($command['STATUS'],['APPLIED','NO_CHANGE','REVIEW_REQUIRED'],true)
                    || ($result['status']??null)!==$command['STATUS']
                    || ($result['uuid_run']??null)!==$command['UUID_RUN']
                    || ($result['uuid_item']??null)!==$command['UUID_ITEM']
                    || ($result['ok']??null)!==($command['STATUS']!=='REVIEW_REQUIRED')) {
                    throw SifException::conflict('UC044_STORED_RESULT_CONFLICT');
                }
                $this->commit($this->sif);
                $result['replayed']=true;
                $result['result_is_historical']=true;
                return $result;
            }
            $this->begin($this->web);
            // A receipt is historical proof. Recover it before reading current
            // origins: a later academic change must not strand a committed repair.
            $receipts=$this->rows($this->web,
                'SELECT * FROM fact_relation_maintenance_event WHERE UUID_ITEM=?',[$command['UUID_ITEM']]);
            if ($receipts!==[]) {
                $receipt=$receipts[0];
                if (!hash_equals((string)$receipt['INPUT_HASH'],$intent['input_hash'])
                    || (string)$receipt['UUID_ITEM'] !== (string)$command['UUID_ITEM']
                    || (string)$receipt['UUID_RUN'] !== (string)$command['UUID_RUN']
                    || strtolower((string)$receipt['UUID_FACTURA']) !== $intent['uuid_factura']) {
                    // A receipt must belong to the exact persisted command, not merely
                    // share a material hash. Never finalize another invoice's event.
                    throw SifException::conflict('UC044_RECEIPT_CONFLICT');
                }
                $result=json_decode($receipt['RESULT_JSON'],true,64,JSON_THROW_ON_ERROR);
                $receiptBefore=json_decode((string)$receipt['BEFORE_JSON'],true,64,JSON_THROW_ON_ERROR);
                $receiptAfter=json_decode((string)$receipt['AFTER_JSON'],true,64,JSON_THROW_ON_ERROR);
                if (!is_array($result) || ($result['ok']??null)!==true
                    || !in_array($result['status']??null,['APPLIED','NO_CHANGE'],true)
                    || ($result['uuid_run']??null)!==$command['UUID_RUN']
                    || ($result['uuid_item']??null)!==$command['UUID_ITEM']
                    || ($result['operation']??null)!==$intent['operation']
                    || !is_array($receiptBefore) || !is_array($receiptAfter)
                    || ($result['before']??null)!==$receiptBefore
                    || ($result['after']??null)!==$receiptAfter
                    || ($result['fiscal_mutation_authorized']??null)!==false
                    || ($result['payment_authorized']??null)!==false
                    || ($result['individual_invoice_access_authorized']??null)!==false) {
                    // Result and before/after receipt snapshots must describe the
                    // exact same WEB commit; an inconsistent receipt needs review.
                    throw SifException::conflict('UC044_RECEIPT_CONFLICT');
                }
                $result['recovered_from_web_receipt']=true;
                $result['result_is_historical']=true;
            } else {
                // Shared source locks block concurrent edits without granting this
                // mapping-only account UPDATE on fiscal invoices or enrollments.
                // Match the existing writer's enrollment -> group -> link order.
                $snapshot=$this->readSnapshot($intent['uuid_factura'],true);
                $plan=$decide($snapshot);
                $before=$plan['before'];
                $after=$plan['after'];
                if ($before!==$after) {
                    $stmt=$this->statement($this->web,
                        'UPDATE fact_rels SET FACTURA_RELACIONADA=?, SYNC_STATE=?
                         WHERE ID=? AND LOWER(SIF_UUID_FACTURA)=? AND FACTURA_RELACIONADA=? AND SYNC_STATE=?',
                        [$after['FACTURA_RELACIONADA'],$after['SYNC_STATE'],$before['ID'],
                            $intent['uuid_factura'],$before['FACTURA_RELACIONADA'],$before['SYNC_STATE']]);
                    if ($stmt->rowCount()!==1) throw SifException::conflict('UC044_WEB_UPDATE_NOT_APPLIED');
                }
                $read=$this->rows($this->web,
                    'SELECT ID,FACTURA_RELACIONADA,SIF_UUID_FACTURA,TIPUS_DOCUMENT,SYNC_STATE,IDEMPOTENCY_KEY
                     FROM fact_rels WHERE ID=? FOR UPDATE',[$before['ID']]);
                if (count($read)!==1 || Policy::link($read[0])!==$after) {
                    throw SifException::conflict('UC044_POSTCONDITION_FAILED');
                }
                $result=['ok'=>true,'status'=>$before===$after?'NO_CHANGE':'APPLIED',
                    'uuid_run'=>$command['UUID_RUN'],'uuid_item'=>$command['UUID_ITEM'],
                    'operation'=>$intent['operation'],'before'=>$before,'after'=>$after,
                    'fiscal_mutation_authorized'=>false,'payment_authorized'=>false,
                    'individual_invoice_access_authorized'=>false,'cross_database_atomic_snapshot'=>false];
                // The receipt and mapping commit together on the WEB server.
                $this->statement($this->web,
                    'INSERT INTO fact_relation_maintenance_event
                     (UUID_ITEM,UUID_RUN,UUID_FACTURA,INPUT_HASH,ACTOR_ID,ACTOR_ROLE,REASON_CODE,
                      CORRELATION_ID,BEFORE_JSON,AFTER_JSON,RESULT_JSON) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$command['UUID_ITEM'],$command['UUID_RUN'],$intent['uuid_factura'],$intent['input_hash'],
                        $intent['actor_id'],$intent['actor_role'],$intent['reason'],$intent['correlation_id'],
                        Policy::json($before),Policy::json($after),Policy::json($result)]);
            }
            $this->commit($this->web);
            $webCommitted=true;
            $this->finish($command,$intent,$result);
            $this->commit($this->sif);
            return $result;
        } catch (\Throwable $error) {
            $this->rollback($this->web);
            // Never record rejection after an applied WEB commit. Its receipt
            // is recovered by the same command after SIF/HTTP failure.
            if (!$webCommitted && isset($intent) && $error instanceof SifException
                && in_array($error->getCode(),[404,409,422],true) && $this->sif->inTransaction()) {
                try {
                    $result=['ok'=>false,'status'=>'REVIEW_REQUIRED','reason_code'=>$error->getMessage(),
                        'uuid_run'=>$command['UUID_RUN'],'uuid_item'=>$command['UUID_ITEM'],
                        'fiscal_mutation_authorized'=>false,'payment_authorized'=>false,
                        'individual_invoice_access_authorized'=>false];
                    $this->finish($command,$intent,$result);
                    $this->commit($this->sif);
                    return $result;
                } catch (\Throwable $auditError) {
                    $this->rollback($this->sif);
                    throw $auditError;
                }
            }
            $this->rollback($this->sif);
            throw $error;
        }
    }

    private function readSnapshot(string $uuid, bool $lock): array
    {
        $invoices=$this->rows($this->sif,
            'SELECT UUID_FACTURA,TIPUS_FACTURA,ESTAT_FACTURA,ESTAT_AEAT,SOURCE_CHANNEL
             FROM factura WHERE UUID_FACTURA=? LIMIT 2' . ($lock?' FOR SHARE':''),[$uuid]);
        if (count($invoices)!==1) throw SifException::notFound('UC044_INVOICE_NOT_FOUND');
        $relations=(new InvoiceReadRepository())->findResolvedRelations($this->sif,$uuid);
        if (count($relations)>200) throw SifException::conflict('UC044_TOO_MANY_RELATIONS');
        usort($relations,static fn(array $a,array $b): int => [$a['UUID_FACTURA'],(int)$a['ID']]<=>[$b['UUID_FACTURA'],(int)$b['ID']]);
        $ids=[];$lineIds=[];
        foreach ($relations as $r) {
            if (($r['SOURCE_TYPE']??'')==='INSCRIPCIO') {
                // Keep malformed/absent origins in the snapshot so that an
                // operator may quarantine an existing WEB link. Validation
                // remains strict in FactRelationMaintenancePolicy for
                // VERIFY_LINK and REPAIR_GROUP; never invent a source ID.
                $sourceId=self::lookupId($r['SOURCE_ID']??null);
                if ($sourceId!==null) $ids[$sourceId]=true;
                $lineId=self::lookupId($r['ID_FACTURA_LINIA']??null);
                if ($lineId!==null) $lineIds[$lineId]=true;
            }
        }
        $lines=[];
        if ($lineIds!==[]) {
            $keys=array_keys($lineIds);sort($keys,SORT_NUMERIC);
            $lines=$this->rows($this->sif,'SELECT ID,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID IN (' . $this->marks($keys) . ') ORDER BY ID', $keys);
        }
        $enrollments=[];
        if ($ids!==[]) {
            $keys=array_keys($ids);sort($keys,SORT_NUMERIC);
            $sources=$this->rows($this->web,
                'SELECT ID,FACTURA_RELACIONADA,`ANY`,ENTITAT FROM inscripcions WHERE ID IN (' . $this->marks($keys) . ') ORDER BY ID' . ($lock?' FOR SHARE':''),$keys);
            $groups=[];
            foreach ($sources as $s) {
                $group=self::lookupId($s['FACTURA_RELACIONADA']??null);
                if ($group!==null) $groups[$group]=true;
                // Missing/invalid groups stay in $sources for quarantine.
                // They cannot be VERIFIED or REPAIRED by the strict planner.
            }
            if ($groups!==[]) {
                $keys=array_keys($groups);sort($keys,SORT_NUMERIC);
                $enrollments=$this->rows($this->web,
                    'SELECT ID,FACTURA_RELACIONADA,`ANY`,ENTITAT FROM inscripcions WHERE FACTURA_RELACIONADA IN (' . $this->marks($keys) . ') ORDER BY FACTURA_RELACIONADA,ID LIMIT 5001' . ($lock?' FOR SHARE':''),$keys);
                if (count($enrollments)>5000) throw SifException::conflict('UC044_TOO_MANY_GROUP_MEMBERS');
            }
            // Missing/NULL-group sources remain visible in the fingerprint.
            $seen=array_column($enrollments,null,'ID');
            foreach ($sources as $s) if (!isset($seen[$s['ID']])) $enrollments[]=$s;
            usort($enrollments,static fn(array $a,array $b): int => (int)$a['ID']<=>(int)$b['ID']);
        }
        $links=$this->rows($this->web,
            'SELECT ID,FACTURA_RELACIONADA,SIF_UUID_FACTURA,TIPUS_DOCUMENT,SYNC_STATE,IDEMPOTENCY_KEY,UPDATED_AT
             FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)=? ORDER BY ID LIMIT 501' . ($lock?' FOR UPDATE':''),[$uuid]);
        if (count($links)>500) throw SifException::conflict('UC044_TOO_MANY_LINKS');
        return ['invoice'=>$invoices[0],'relations'=>$relations,'lines'=>$lines,'enrollments'=>$enrollments,'links'=>$links];
    }

    private function finish(array $command, array $intent, array $result): void
    {
        $this->audit($command,$intent,$result['status'],$result['before']??null,$result['after']??null);
        $stmt=$this->statement($this->sif,
            "UPDATE fact_relation_maintenance_command SET STATUS=?,RESULT_JSON=?,FINISHED_AT=NOW(6)
             WHERE UUID_ITEM=? AND STATUS='PREPARED'",[$result['status'],Policy::json($result),$command['UUID_ITEM']]);
        if ($stmt->rowCount()!==1) throw SifException::conflict('UC044_COMMAND_STATE_CONFLICT');
    }

    private function audit(array $command, array $intent, string $status, ?array $before, ?array $after): void
    {
        (new SifAuditEventRepository())->append($this->sif,[
            'request_id'=>$intent['request_id'],'correlation_id'=>$intent['correlation_id'],
            'action'=>'FACT_RELATION_MAINTENANCE','result'=>$status,'resource_type'=>'WEB_FACT_RELS',
            'resource_id'=>(string)$intent['link_id'],'source_environment'=>$this->environment,
            'source_channel'=>'INTERNAL_API','actor_type'=>'USER','actor_id'=>$intent['actor_id'],
            'actor_role'=>$intent['actor_role'],'reason_code'=>$intent['reason'],
            'before_snapshot'=>$before,'after_snapshot'=>$after,
            'changeset'=>['uuid_run'=>$command['UUID_RUN'],'uuid_item'=>$command['UUID_ITEM'],
                'input_hash'=>$intent['input_hash'],'operation'=>$intent['operation']]]);
        (new OperationalEventRepository(new UuidGenerator()))->append($this->sif,[
            'operation_type'=>'FACT_RELATION_MAINTENANCE','source_type'=>'WEB_FACT_RELS',
            'source_id'=>$intent['link_id'],'uuid_factura'=>$intent['uuid_factura'],
            'fiscal_impact'=>'NONE','economic_impact'=>'NONE','status'=>$status,'reason_code'=>$intent['reason'],
            'before_snapshot'=>$before,'after_snapshot'=>$after,'actor_type'=>'USER',
            'actor_id'=>$intent['actor_id'],'actor_role'=>$intent['actor_role'],'source_channel'=>'INTERNAL_API',
            'correlation_id'=>$intent['correlation_id'],'occurred_at'=>(new \DateTimeImmutable())->format('Y-m-d H:i:s.u')]);
    }

    private function assertPair(): void
    {
        $pairs=['development'=>['sif_dev','web_dev'],'preproduction'=>['sif_pre','web_pre'],'production'=>['factures',null]];
        if ($this->environment === 'production') {
            if (getenv('SIF_ENV') !== 'production') throw SifException::unavailable('UC044_DATABASE_PAIR_INVALID');
            $pairs['production'][1]=\Prisma\Sif\Service\TransitionalBusinessRuntime::schema('web');
        }
        $sif=$this->sif->query('SELECT DATABASE()')->fetchColumn();
        $web=$this->web->query('SELECT DATABASE()')->fetchColumn();
        if (!isset($pairs[$this->environment]) || [$sif,$web]!==$pairs[$this->environment]) {
            throw SifException::unavailable('UC044_DATABASE_PAIR_INVALID');
        }
    }

    private function assertReady(): void
    {
        if ($this->sif->inTransaction() || $this->web->inTransaction()) throw SifException::conflict('UC044_OWNED_TRANSACTIONS_REQUIRED');
        $this->assertPair();
        foreach ([[$this->sif,['fact_relation_maintenance_command','sif_audit_event','operational_event','factura','fact_rels','factura_linia','factura_rectificacio']],
            [$this->web,['fact_relation_maintenance_event','fact_rels','inscripcions']]] as [$db,$tables]) {
            foreach ($tables as $table) {
                $r=$this->rows($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
                if (count($r)!==1 || strtoupper((string)$r[0]['ENGINE'])!=='INNODB') {
                    throw SifException::unavailable('UC044_INNODB_SCHEMA_REQUIRED');
                }
            }
        }
        // MySQL hides trigger definitions from accounts without TRIGGER rights.
        // Never grant the application permission to drop its history guards:
        // DBA verification of triggers/column-level grants is a release check.
    }

    private static function lookupId(mixed $value): ?int
    {
        try { return Policy::id($value); }
        catch (SifException $error) { return null; }
    }

    private function marks(array $values): string { return implode(',',array_fill(0,count($values),'?')); }
    private function rows(PDO $db,string $sql,array $args): array { return $this->statement($db,$sql,$args)->fetchAll(PDO::FETCH_ASSOC); }
    private function statement(PDO $db,string $sql,array $args): \PDOStatement
    {
        $stmt=$db->prepare($sql);
        if (!$stmt->execute($args)) throw SifException::unavailable('UC044_DATABASE_OPERATION_FAILED');
        return $stmt;
    }
    private function commit(PDO $db): void { if (!$db->commit()) throw SifException::unavailable('UC044_COMMIT_UNCERTAIN'); }
    private function begin(PDO $db): void { if (!$db->beginTransaction()) throw SifException::unavailable('UC044_TRANSACTION_REQUIRED'); }
    private function rollback(PDO $db): void { if ($db->inTransaction()) $db->rollBack(); }
}
