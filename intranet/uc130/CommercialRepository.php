<?php
declare(strict_types=1);
namespace Prisma\Intranet\Uc130;
require_once __DIR__.'/Domain.php';

/** All writes are confined to the six additive UC130 commercial tables. */
final class CommercialRepository
{
    private const CORE_TABLES=['uc130_commercial_group','uc130_membership','uc130_commercial_line',
        'uc130_commercial_draft','uc130_confirmation_journal','uc130_audit_event'];
    public function __construct(private \PDO $pdo, private string $sourceSystem = 'WEB', private array $transactionTables=[],
        private int $timeoutSeconds=5)
    {
        CommercialValue::text($sourceSystem,64);
        if($timeoutSeconds<1||$timeoutSeconds>30)throw new Uc130Error('UC130_COMMERCIAL_TIMEOUT_CONFIG',503);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
    }
    private function query(string $sql, array $args = []): \PDOStatement
    { $q=$this->pdo->prepare($sql); $q->execute($args); return $q; }
    public function transaction(callable $callback): mixed
    {
        if ($this->pdo->inTransaction()) throw new Uc130Error('UC130_NESTED_TRANSACTION',503);
        $oldTimeouts=null; $committed=false;
        try {
            $oldTimeouts=$this->pdo->query('SELECT @@SESSION.innodb_lock_wait_timeout AS row_timeout, '
                .'@@SESSION.lock_wait_timeout AS metadata_timeout')->fetch(\PDO::FETCH_ASSOC);
            if(!is_array($oldTimeouts))throw new Uc130Error('UC130_COMMERCIAL_TIMEOUT_UNAVAILABLE',503);
            // Confirmation may already retain the SIF/WEB locks. Do not let
            // inherited INTRA row or metadata limits stall those other writers.
            $this->pdo->exec('SET SESSION innodb_lock_wait_timeout='.$this->timeoutSeconds);
            $this->pdo->exec('SET SESSION lock_wait_timeout='.$this->timeoutSeconds);
            // Coherence is provided by the group locking read and unique indexes.
            // Avoid stale RR read views being opened by installation attestation.
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $this->pdo->beginTransaction();
            try {
                self::assertInnoDb($this->pdo,array_merge(self::CORE_TABLES,$this->transactionTables));
                $result=$callback();
            }
            catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                if ($e instanceof \PDOException && (string)$e->getCode()==='23000') throw new Uc130Error('UC130_MEMBERSHIP_CONFLICT',409);
                if ($e instanceof \PDOException&&in_array((int)($e->errorInfo[1]??0),[1205,1213],true))
                    throw new Uc130Error('UC130_COMMERCIAL_LOCK_REVIEW',503);
                throw $e;
            }
            try { if (!$this->pdo->commit()) throw new \RuntimeException('commit'); }
            catch (\Throwable $e) {
                // Outcome may be unknown; a new request/connection must consult the
                // durable request journal with the SAME request id before replay.
                try { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); } catch (\Throwable) {}
                throw new Uc130Error('UC130_COMMIT_UNKNOWN',503);
            }
            $committed=true;
            return $result;
        } finally {
            $restoreFailed=false;
            if(is_array($oldTimeouts))foreach([
                'innodb_lock_wait_timeout'=>'row_timeout','lock_wait_timeout'=>'metadata_timeout'
            ] as $variable=>$key){
                try { $this->pdo->exec('SET SESSION '.$variable.'='.(int)$oldTimeouts[$key]); }
                catch(\Throwable) { $restoreFailed=true; }
            }
            // Do not replace an existing business exception or a known COMMIT
            // with a cleanup error that could encourage a blind replay.
            if($restoreFailed)error_log('UC130_COMMERCIAL_TIMEOUT_RESTORE_REVIEW; consult commercial journal; result_known='.($committed?'1':'0'));
        }
    }
    private static function assertInnoDb(\PDO $db,array $tables): void
    {
        if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql'
            || !preg_match('/^8\./',(string)$db->query('SELECT VERSION()')->fetchColumn()))
            throw new Uc130Error('UC130_COMMERCIAL_ENGINE_UNVERIFIED',503);
        foreach (array_unique($tables) as $table) {
            if (!is_string($table)||!preg_match('/^uc130_[a-z0-9_]+$/D',$table)) throw new Uc130Error('UC130_COMMERCIAL_ENGINE_UNVERIFIED',503);
            // Retain metadata locks until COMMIT/ROLLBACK, so engine/table DDL
            // cannot invalidate this attestation halfway through the write.
            $db->query('SELECT 1 FROM `'.$table.'` LIMIT 0')->closeCursor();
            $q=$db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $q->execute([$table]);
            if ($q->fetchColumn()!=='InnoDB') throw new Uc130Error('UC130_COMMERCIAL_ENGINE_UNVERIFIED',503);
        }
    }
    public function group(string $id, bool $lock = false): array
    {
        $row=$this->query('SELECT * FROM uc130_commercial_group WHERE group_id = ?'.($lock?' FOR UPDATE':''),[$id])->fetch(\PDO::FETCH_ASSOC);
        if (!$row) throw new Uc130Error('UC130_GROUP_NOT_FOUND',404);
        $row['commercial_version']=(int)$row['commercial_version']; return $row;
    }
    public function create(string $id,string $company,string $label,string $responsible,string $actor): void
    { $this->query('INSERT INTO uc130_commercial_group (group_id,company_reference,label,responsible_reference,created_by) VALUES (?,?,?,?,?)',[$id,$company,$label,$responsible,$actor]); }
    /** Company ACL values are resolved on the server before querying. */
    public function search(array $companies,string $query,?string $cursor,int $limit,array $matchingCompanyRefs=[]): array
    {
        if ($companies===[]) return ['groups'=>[],'next_cursor'=>null];
        $limit=max(1,min(50,$limit));
        $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$query).'%';
        $sql='SELECT g.*, (SELECT COUNT(*) FROM uc130_membership m WHERE m.group_id=g.group_id AND m.ended_at IS NULL) AS member_count FROM uc130_commercial_group g WHERE g.company_reference IN ('.implode(',',array_fill(0,count($companies),'?')).") AND (g.label LIKE ? ESCAPE '!' OR g.company_reference LIKE ? ESCAPE '!' OR g.group_id LIKE ? ESCAPE '!' OR g.responsible_reference LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM uc130_commercial_line l WHERE l.group_id=g.group_id AND l.commercial_version=g.commercial_version AND (l.course_edition_reference LIKE ? ESCAPE '!' OR CAST(l.enrollment_id AS CHAR)=?)))";
        $args=array_merge($companies,[$pattern,$pattern,$pattern,$pattern,$pattern,$query]);
        if ($matchingCompanyRefs!==[]) {
            $sql=substr($sql,0,-1).' OR g.company_reference IN ('.implode(',',array_fill(0,count($matchingCompanyRefs),'?')).'))';
            $args=array_merge($args,$matchingCompanyRefs);
        }
        if ($cursor!==null) { $sql.=' AND g.group_id > ?'; $args[]=$cursor; }
        $rows=$this->query($sql.' ORDER BY g.group_id LIMIT '.($limit+1),$args)->fetchAll(\PDO::FETCH_ASSOC);
        $more=count($rows)>$limit; $rows=array_slice($rows,0,$limit);
        foreach ($rows as &$row) { $row['commercial_version']=(int)$row['commercial_version']; $row['member_count']=(int)$row['member_count']; }
        return ['groups'=>$rows,'next_cursor'=>$more?end($rows)['group_id']:null];
    }
    public function members(array $group): array
    {
        if (!$group['commercial_version']) return [];
        $rows=$this->query('SELECT * FROM uc130_commercial_line WHERE group_id=? AND commercial_version=? ORDER BY enrollment_id',[$group['group_id'],$group['commercial_version']])->fetchAll(\PDO::FETCH_ASSOC);
        return array_map(static function(array $r):array {
            $line=['id_insc'=>(int)$r['enrollment_id'],'display_name'=>$r['display_name'],'course_edition'=>$r['course_edition_reference'],
                'source_reference'=>$r['source_reference'],'tariff_version'=>$r['tariff_version'],'price_basis'=>$r['price_basis'],
                'current_cents'=>(int)$r['commercial_cents'],'candidate_cents'=>(int)$r['commercial_cents'],
                'commercial_cents'=>(int)$r['commercial_cents'],'fiscal_coverage'=>'unknown','origin_idpag_reference'=>$r['origin_idpag_reference']];
            if ($r['price_basis']==='agreed') $line['agreement']=['cents'=>(int)$r['commercial_cents'],'reason'=>$r['agreement_reason'],
                'actor'=>$r['agreement_actor'],'valid_from'=>$r['agreement_valid_from'],'valid_until'=>$r['agreement_valid_until']];
            return $line;
        },$rows);
    }
    public function historicalIds(string $groupId): array
    { return array_map('intval',$this->query('SELECT DISTINCT enrollment_id FROM uc130_membership WHERE group_id=? ORDER BY enrollment_id',[$groupId])->fetchAll(\PDO::FETCH_COLUMN)); }
    public function draft(string $groupId,string $actor,?string $draftId=null,bool $lock=false): ?array
    {
        $args=[$groupId,$actor]; $sql="SELECT * FROM uc130_commercial_draft WHERE group_id=? AND actor=? AND state='DRAFT'";
        if ($draftId!==null) { $sql.=' AND draft_id=?'; $args[]=$draftId; }
        $row=$this->query($sql.' ORDER BY created_at DESC,draft_id DESC LIMIT 1'.($lock?' FOR UPDATE':''),$args)->fetch(\PDO::FETCH_ASSOC);
        if (!$row) return null;
        $row['base_version']=(int)$row['base_version']; $row['draft_version']=(int)$row['draft_version'];
        $snapshot=json_decode($row['proposed_snapshot'],true,512,JSON_THROW_ON_ERROR);
        unset($row['proposed_snapshot']); return array_merge($row,$snapshot);
    }
    public function saveDraft(string $groupId,string $actor,?array $previous,array $snapshot): array
    {
        $id=$previous['draft_id']??CommercialValue::uuid(); $version=($previous['draft_version']??0)+1;
        $hash=CommercialValue::hash($snapshot);
        if ($previous===null) $this->query("INSERT INTO uc130_commercial_draft (draft_id,group_id,base_version,draft_version,payload_hash,proposed_snapshot,state,actor,expires_at) VALUES (?,?,?,?,?,?,'DRAFT',?,DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 1 DAY))",[$id,$groupId,$snapshot['base_version'],$version,$hash,CommercialValue::json($snapshot),$actor]);
        else $this->query('UPDATE uc130_commercial_draft SET draft_version=?,payload_hash=?,proposed_snapshot=?,expires_at=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 1 DAY) WHERE draft_id=?',[$version,$hash,CommercialValue::json($snapshot),$id]);
        return $this->draft($groupId,$actor,$id,true)??throw new Uc130Error('UC130_DRAFT_MISSING',503);
    }
    public function closeDraft(string $id,string $state): void
    {
        if (!in_array($state,['DISCARDED','CONFIRMED'],true)) throw new \LogicException('draft state');
        $this->query('UPDATE uc130_commercial_draft SET state=? WHERE draft_id=?',[$state,$id]);
    }
    public function journal(string $groupId,string $requestId,bool $lock=false): ?array
    {
        $row=$this->query('SELECT * FROM uc130_confirmation_journal WHERE group_id=? AND request_id=?'.($lock?' FOR UPDATE':''),[$groupId,$requestId])->fetch(\PDO::FETCH_ASSOC);
        if (!$row) return null;
        $row['result']=$row['result_json']===null?null:json_decode($row['result_json'],true,512,JSON_THROW_ON_ERROR); unset($row['result_json']); return $row;
    }
    public function recordResult(string $groupId,string $requestId,string $actor,string $hash,array $result,int $version): void
    { $this->query("INSERT INTO uc130_confirmation_journal (group_id,request_id,actor,payload_hash,state,result_version,result_json) VALUES (?,?,?,?,'COMMITTED',?,?)",[$groupId,$requestId,$actor,$hash,$version,CommercialValue::json($result)]); }
    public function audit(string $groupId,string $actor,string $type,int $version,array $details,?string $requestId=null): void
    { $this->query('INSERT INTO uc130_audit_event (group_id,actor,event_type,commercial_version,details,request_id) VALUES (?,?,?,?,?,?)',[$groupId,$actor,$type,$version,CommercialValue::json($details),$requestId]); }
    public function history(string $groupId,?string $cursor,int $limit): array
    {
        $limit=max(1,min(100,$limit)); $last=$cursor===null?0:(int)$cursor;
        $rows=$this->query('SELECT event_id,actor,event_type,commercial_version,details,created_at,request_id FROM uc130_audit_event WHERE group_id=? AND event_id>? ORDER BY event_id LIMIT '.($limit+1),[$groupId,$last])->fetchAll(\PDO::FETCH_ASSOC);
        $more=count($rows)>$limit; $rows=array_slice($rows,0,$limit);
        foreach ($rows as &$row) { $row['details']=json_decode($row['details'],true,512,JSON_THROW_ON_ERROR); $row['commercial_version']=(int)$row['commercial_version']; }
        return ['events'=>$rows,'next_cursor'=>$more?(string)end($rows)['event_id']:null];
    }
    public function publish(array $group,array $lines): int
    {
        $id=$group['group_id']; $version=$group['commercial_version']+1;
        $active=$this->query('SELECT enrollment_id FROM uc130_membership WHERE group_id=? AND ended_at IS NULL FOR UPDATE',[$id])->fetchAll(\PDO::FETCH_COLUMN);
        $new=array_column($lines,'id_insc');
        foreach ($active as $old) if (!in_array((int)$old,$new,true)) $this->query('UPDATE uc130_membership SET ended_at=UTC_TIMESTAMP(6),ended_version=? WHERE group_id=? AND enrollment_id=? AND ended_at IS NULL',[$version,$id,$old]);
        $active=array_map('intval',$active);
        // Global unique (source_system,active_enrollment_id) serializes additions
        // to different groups; duplicate-key aborts the entire commercial commit.
        foreach ($new as $insc) if (!in_array($insc,$active,true)) $this->query('INSERT INTO uc130_membership (group_id,source_system,enrollment_id,started_version) VALUES (?,?,?,?)',[$id,$this->sourceSystem,$insc,$version]);
        foreach ($lines as $line) {
            $a=$line['agreement']??null;
            $this->query('INSERT INTO uc130_commercial_line (group_id,commercial_version,source_system,enrollment_id,display_name,course_edition_reference,origin_idpag_reference,commercial_cents,price_basis,source_reference,tariff_version,agreement_reason,agreement_actor,agreement_valid_from,agreement_valid_until) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$version,$this->sourceSystem,$line['id_insc'],$line['display_name']??'', $line['course_edition'],$line['origin_idpag_reference']??null,$line['candidate_cents'],$line['price_basis'],$line['source_reference'],$line['tariff_version'],$a['reason']??null,$a['actor']??null,$a['valid_from']??null,$a['valid_until']??null]);
        }
        $this->query("UPDATE uc130_commercial_group SET commercial_version=?,editor_state='ACTIVE' WHERE group_id=?",[$version,$id]);
        return $version;
    }
    public function lockForReceipt(string $groupId): void
    { $this->query("UPDATE uc130_commercial_group SET editor_state='LOCKED' WHERE group_id=? AND editor_state<>'LOCKED'",[$groupId]); }
}
