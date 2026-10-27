<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentActionRepository;

/** Inactive by default. Metadata-only reservation and atomic append-only receipt. */
final class IncidentCommandReceipt
{
    private const VERSION = 'UC008_REQUEST_V1';
    private const TYPES = ['open'=>'OPEN','assign'=>'ASSIGN','evidence'=>'ADD_EVIDENCE',
        'resolve'=>'RESOLVE','dismiss'=>'DISMISS','reopen'=>'REOPEN'];

    public function __construct(private \PDO $db, private array $manageRoles) {}

    public static function enabled(): bool
    {
        return getenv('SIF_UC008_ATOMIC_RECOVERY_ENABLED') === '1'
            && getenv('SIF_UC008_DURABLE_PREPARE_ENABLED') !== '1'
            && in_array(strtolower((string)getenv('SIF_ENV')), ['test','development','dev'], true);
    }

    public function prepare(array $actor, array $command): array
    {
        $this->available();
        $actorId = $this->authorize($actor);
        [$action,$incidentId,$hash] = $this->fingerprint($actorId,$command);
        return $this->transaction(function() use ($actorId,$command,$action,$incidentId,$hash): array {
            $this->actorLock($actorId);
            $existing = $this->row('SELECT * FROM sif_incident_atomic_command WHERE IDEMPOTENCY_KEY=? FOR UPDATE', [$command['idempotency_key']]);
            if ($existing !== null) {
                $this->matches($existing,$actorId,$command,$action,$incidentId,$hash);
                return ['ok'=>true,'prepared'=>true,'reused'=>true,'dispatch_authorized'=>false,
                    'command_id'=>$existing['UUID_COMMAND']];
            }
            $last=$this->latest($actorId,true);
            if ($last!==null && !$this->terminalProof($last)) {
                throw SifException::conflict('An incident command requires review before a new action');
            }
            $uuid=(new UuidGenerator())->generate();
            $this->write('INSERT INTO sif_incident_atomic_command
                (UUID_COMMAND,ACTOR_ID,COMMAND_TYPE,REQUESTED_INCIDENT_ID,IDEMPOTENCY_KEY,CORRELATION_ID,REQUEST_VERSION,REQUEST_HASH,STATE)
                VALUES (?,?,?,?,?,?,?,?,?)',[$uuid,$actorId,$action,$incidentId,$command['idempotency_key'],
                    $command['correlation_id'],self::VERSION,$hash,'PREPARED']);
            return ['ok'=>true,'prepared'=>true,'reused'=>false,'dispatch_authorized'=>true,'command_id'=>$uuid];
        });
    }

    /** Persist only an uncertainty barrier. This is not a dispatch claim or a receipt. */
    public function beginAttempt(array $actor, string $action, ?int $incidentId, array $payload): array
    {
        $this->available();
        $actorId=$this->authorize($actor);
        $command=array_replace($payload,['action'=>$action,'incident_id'=>$incidentId]);
        [$type,$id,$hash]=$this->fingerprint($actorId,$command);
        return $this->transaction(function() use ($actorId,$command,$type,$id,$hash): array {
            $this->actorLock($actorId);
            $row=$this->row('SELECT * FROM sif_incident_atomic_command WHERE IDEMPOTENCY_KEY=? FOR UPDATE',[$command['idempotency_key']]);
            if ($row===null) throw SifException::conflict('Prepare the incident command before sending it');
            $this->matches($row,$actorId,$command,$type,$id,$hash);
            if ($row['STATE']!=='PREPARED' || $row['ATTEMPTED_AT']!==null) {
                throw SifException::conflict('This command has already been attempted; check its result');
            }
            $nonce=(new UuidGenerator())->generate();
            $this->write('UPDATE sif_incident_atomic_command SET ATTEMPT_NONCE=?,ATTEMPTED_AT=NOW(6)
                WHERE ID=? AND STATE=? AND ATTEMPTED_AT IS NULL',[$nonce,$row['ID'],'PREPARED']);
            $row['ATTEMPT_NONCE']=$nonce;
            return $row;
        });
    }

    /** Called only inside the same transaction as lifecycle and journal writes. */
    public function claim(\PDO $db, array $ticket): void
    {
        $this->ownedTransaction($db);
        // Use actor -> command -> incident in every writer, including this transaction.
        $this->actorLock((string)$ticket['ACTOR_ID']);
        $row=$this->row('SELECT * FROM sif_incident_atomic_command WHERE UUID_COMMAND=? FOR UPDATE',[$ticket['UUID_COMMAND']]);
        if ($row===null || $row['STATE']!=='PREPARED' || $row['ATTEMPTED_AT']===null
            || !hash_equals((string)$ticket['ATTEMPT_NONCE'],(string)$row['ATTEMPT_NONCE'])
            || !hash_equals($ticket['REQUEST_HASH'],$row['REQUEST_HASH'])) {
            throw SifException::conflict('Incident command cannot be claimed');
        }
        $this->write('UPDATE sif_incident_atomic_command SET STATE=? WHERE ID=? AND STATE=?',
            ['PROCESSING',$row['ID'],'PREPARED']);
    }

    public function complete(\PDO $db, array $ticket, array $result): array
    {
        $this->ownedTransaction($db);
        if (($result['reused']??true)!==false) {
            throw SifException::conflict('An older journal row cannot prove this prepared command');
        }
        $id=(int)($result['incident_id']??0);
        $key=$ticket['COMMAND_TYPE']==='open'
            ? 'INCIDENT|OPEN|'.hash('sha256',$ticket['IDEMPOTENCY_KEY']) : $ticket['IDEMPOTENCY_KEY'];
        $journal=$this->row('SELECT * FROM sif_incident_action WHERE INCIDENT_ID=? AND IDEMPOTENCY_KEY=? FOR UPDATE',[$id,$key]);
        if ($journal===null || !IncidentActionRepository::hasIntactPayload($journal) || !hash_equals($key,(string)$journal['IDEMPOTENCY_KEY'])
            || !hash_equals((string)$ticket['ACTOR_ID'],(string)$journal['ACTOR_ID'])
            || !hash_equals((string)$ticket['CORRELATION_ID'],(string)$journal['CORRELATION_ID'])
            || $journal['ACTION_TYPE']!==self::TYPES[$ticket['COMMAND_TYPE']]) {
            throw SifException::conflict('The new journal does not match the prepared command');
        }
        $this->write('INSERT INTO sif_incident_command_binding
            (UUID_COMMAND,ACTION_ID,INCIDENT_ID,REQUEST_VERSION,REQUEST_HASH,JOURNAL_KEY) VALUES (?,?,?,?,?,?)',
            [$ticket['UUID_COMMAND'],$journal['ID'],$id,self::VERSION,$ticket['REQUEST_HASH'],$key]);
        $this->write('UPDATE sif_incident_atomic_command SET STATE=?,INCIDENT_ID=?,COMPLETED_AT=NOW(6)
            WHERE UUID_COMMAND=? AND STATE=? AND ATTEMPT_NONCE=?',
            ['COMPLETED',$id,$ticket['UUID_COMMAND'],'PROCESSING',$ticket['ATTEMPT_NONCE']]);
        $result['uuid_action']=$journal['UUID_ACTION'];
        $result['command_recorded']=true;
        $result['command_id']=$ticket['UUID_COMMAND'];
        $result['command_action']=$ticket['COMMAND_TYPE'];
        $result['correlation_id']=$ticket['CORRELATION_ID'];
        return $result;
    }

    public function status(array $actor, ?array $expectedCommand = null): array
    {
        $this->available();
        $actorId=$this->authorize($actor);
        $latest=$this->latest($actorId,false);
        $actorReady=$latest===null || $this->terminalProof($latest);
        $row=$latest;
        if ($expectedCommand!==null) {
            [$type,$id,$hash]=$this->fingerprint($actorId,$expectedCommand);
            $row=$this->row('SELECT * FROM sif_incident_atomic_command WHERE IDEMPOTENCY_KEY=?',[$expectedCommand['idempotency_key']]);
            if ($row===null || !hash_equals($actorId,(string)$row['ACTOR_ID'])) return ['ok'=>true,'command_status'=>'REVIEW_REQUIRED','retry_authorized'=>false,'new_command_authorized'=>false];
            $this->matches($row,$actorId,$expectedCommand,$type,$id,$hash);
        }
        if ($row===null) return ['ok'=>true,'command_status'=>'READY','retry_authorized'=>false,'new_command_authorized'=>true];
        if (!$this->terminalProof($row)) {
            return ['ok'=>true,'command_status'=>'REVIEW_REQUIRED','command_id'=>$row['UUID_COMMAND'],
                'cancel_authorized'=>$row['STATE']==='PREPARED' && $row['ATTEMPTED_AT']===null,
                'retry_authorized'=>false,'new_command_authorized'=>false];
        }
        $response=['ok'=>true,'command_status'=>$row['STATE']==='COMPLETED'?'RECORDED':'READY','retry_authorized'=>false,'new_command_authorized'=>$actorReady];
        if ($row['STATE']==='COMPLETED') {
            $binding=$this->proof($row);
            $response+=['incident_id'=>(int)$binding['INCIDENT_ID'],'uuid_action'=>$binding['UUID_ACTION'],
                'command_action'=>$row['COMMAND_TYPE'],'command_id'=>$row['UUID_COMMAND'], 'correlation_id'=>$row['CORRELATION_ID']];
        }
        if ($row['STATE']==='CANCELLED') $response+=['cancelled'=>true,'command_id'=>$row['UUID_COMMAND']];
        return $response;
    }

    public function cancel(array $actor, string $commandId, string $reason): array
    {
        $this->available();
        $actorId=$this->authorize($actor);
        if (!preg_match('/^[0-9a-f-]{36}$/D',$commandId) || !preg_match('/^[A-Z][A-Z0-9_]{1,79}$/D',$reason)) {
            throw SifException::validation('Invalid command cancellation');
        }
        return $this->transaction(function() use ($actorId,$commandId,$reason): array {
            $this->actorLock($actorId);
            $row=$this->row('SELECT * FROM sif_incident_atomic_command WHERE UUID_COMMAND=? FOR UPDATE',[$commandId]);
            if ($row===null || !hash_equals($actorId,(string)$row['ACTOR_ID'])) throw SifException::forbidden('Command cancellation denied');
            if ($row['STATE']!=='PREPARED' || $row['ATTEMPTED_AT']!==null) throw SifException::conflict('An attempted command requires review');
            $this->write('UPDATE sif_incident_atomic_command SET STATE=?,CANCEL_CODE=?,CANCELLED_AT=NOW(6)
                WHERE ID=? AND STATE=? AND ATTEMPTED_AT IS NULL',['CANCELLED',$reason,$row['ID'],'PREPARED']);
            return ['ok'=>true,'command_status'=>'READY','retry_authorized'=>false];
        });
    }

    private function fingerprint(string $actorId, array $command): array
    {
        $action=$command['action']??null;
        if (!is_string($action) || !isset(self::TYPES[$action])) throw SifException::validation('Invalid incident command action');
        $id=$command['incident_id']??null;
        if (($action==='open' && $id!==null) || ($action!=='open' && (!is_int($id) || $id<1))) {
            throw SifException::validation('Invalid incident command identity');
        }
        $fields=match($action) {
            'open'=>['type','message','severity','reason_code','uuid_factura','uuid_payment','resource_type','resource_id'],
            'assign'=>['assignee_id','severity','reason_code','details','evidence'],
            'evidence'=>['reason_code','details','evidence'],
            'resolve','dismiss'=>['reason_code','closure_criteria','resolution_notes','evidence'],
            'reopen'=>['reason_code','details','evidence'],
        };
        $allowed=array_merge(['action','incident_id','idempotency_key','correlation_id'],
            $action === 'open' ? [] : ['expected_version'], $fields);
        if (array_key_exists('expected_version', $command)
            && (!is_string($command['expected_version']) || !preg_match('/^[a-f0-9]{64}$/D', $command['expected_version']))) {
            throw SifException::validation('Invalid incident command version');
        }
        foreach ($command as $field=>$value) {
            if (!in_array($field,$allowed,true)) throw SifException::validation('Unsupported incident command field');
            if ($field==='evidence') {
                if ($value!==null && !is_array($value)) throw SifException::validation('Invalid command evidence');
            } elseif ($field!=='incident_id' && $value!==null && !is_string($value)) {
                throw SifException::validation('Invalid incident command value');
            }
        }
        $required=match($action) {
            'open'=>['type'=>50,'message'=>60000],
            'assign'=>['assignee_id'=>120,'reason_code'=>80],
            'resolve','dismiss'=>['reason_code'=>80,'closure_criteria'=>4000,'resolution_notes'=>8000],
            default=>['reason_code'=>80],
        };
        foreach ($required as $field=>$max) {
            $value=$command[$field]??null;
            if (!is_string($value) || trim($value)==='' || strlen(trim($value))>$max) {
                throw SifException::validation('Invalid incident command field: '.$field);
            }
        }
        if (isset($command['severity']) && !in_array(strtoupper(trim($command['severity'])),['LOW','MEDIUM','HIGH','CRITICAL'],true)) {
            throw SifException::validation('Invalid incident command severity');
        }
        if (in_array($action,['evidence','resolve'],true) && (!is_array($command['evidence']??null) || $command['evidence']===[])) {
            throw SifException::validation('Command evidence is required');
        }
        $key=$command['idempotency_key']??null;
        $correlation=$command['correlation_id']??null;
        if (!is_string($key) || trim($key)==='' || $key!==trim($key) || strlen($key)>140
            || !is_string($correlation) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',$correlation)) {
            throw SifException::validation('Invalid incident command correlation or key');
        }
        // Nested command retains correlation; the legacy validator excludes only top-level trace fields.
        $command['incident_id']=$id;
        $hash=(new PayloadIdempotencyValidator())->calculateHash(['domain'=>self::VERSION,'actor_id'=>$actorId,'command'=>$command]);
        return [$action,$id,$hash];
    }

    private function authorize(array $actor): string
    {
        $id=$actor['actor_id']??null;
        $roles=array_map(static fn($r)=>strtoupper(trim((string)$r)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($r)=>strtoupper(trim((string)$r)),$this->manageRoles);
        if (!is_string($id) || trim($id)==='' || strlen($id)>120 || array_intersect($roles,$allowed)===[]) {
            throw SifException::forbidden('Incident command permission denied');
        }
        return $id;
    }

    private function matches(array $row,string $actorId,array $command,string $action,?int $id,string $hash): void
    {
        if (!hash_equals($actorId,(string)$row['ACTOR_ID']) || !hash_equals($command['idempotency_key'],(string)$row['IDEMPOTENCY_KEY'])
            || !hash_equals($command['correlation_id'],(string)$row['CORRELATION_ID'])
            || $row['COMMAND_TYPE']!==$action || ($row['REQUESTED_INCIDENT_ID']===null?null:(int)$row['REQUESTED_INCIDENT_ID'])!==$id
            || $row['REQUEST_VERSION']!==self::VERSION || !hash_equals($hash,(string)$row['REQUEST_HASH'])) {
            throw SifException::conflict('Incident command identity or content differs');
        }
    }

    private function latest(string $actorId,bool $lock): ?array
    {
        return $this->row('SELECT * FROM sif_incident_atomic_command WHERE ACTOR_ID=? ORDER BY ID DESC LIMIT 1'.($lock?' FOR UPDATE':''),[$actorId]);
    }

    private function terminalProof(array $row): bool
    {
        if ($row['STATE']==='CANCELLED') return $row['ATTEMPTED_AT']===null && $row['CANCELLED_AT']!==null && $row['CANCEL_CODE']!==null;
        return $row['STATE']==='COMPLETED' && $row['COMPLETED_AT']!==null && $this->proof($row)!==null;
    }

    private function proof(array $row): ?array
    {
        $proof=$this->row('SELECT b.*,a.UUID_ACTION,a.IDEMPOTENCY_KEY,a.ACTOR_ID,a.ACTION_TYPE,a.CORRELATION_ID,a.INCIDENT_ID AS JOURNAL_INCIDENT_ID,
                    a.NEW_STATUS,a.SEVERITY,a.ASSIGNEE_ID,a.ACTOR_ROLE,a.REASON_CODE,a.DETAILS,a.EVIDENCE_JSON,a.PAYLOAD_HASH
            FROM sif_incident_command_binding b JOIN sif_incident_action a ON a.ID=b.ACTION_ID
            WHERE b.UUID_COMMAND=?',[$row['UUID_COMMAND']]);
        if ($proof===null || !preg_match('/^[0-9a-f-]{36}$/iD',(string)($proof['UUID_ACTION']??'')) || $proof['REQUEST_VERSION']!==self::VERSION || $row['REQUEST_VERSION']!==self::VERSION
            || !hash_equals($row['REQUEST_HASH'],$proof['REQUEST_HASH'])
            || !hash_equals($row['ACTOR_ID'],(string)$proof['ACTOR_ID'])
            || !hash_equals($row['CORRELATION_ID'],(string)$proof['CORRELATION_ID'])
            || !hash_equals($proof['JOURNAL_KEY'],(string)$proof['IDEMPOTENCY_KEY'])
            || $proof['ACTION_TYPE']!==(self::TYPES[$row['COMMAND_TYPE']]??null)
            || (int)$row['INCIDENT_ID']!==(int)$proof['INCIDENT_ID']
            || (int)$proof['INCIDENT_ID']!==(int)$proof['JOURNAL_INCIDENT_ID']) return null;
        $actionRow=$proof; $actionRow['INCIDENT_ID']=$proof['JOURNAL_INCIDENT_ID'];
        if (!IncidentActionRepository::hasIntactPayload($actionRow)) return null;
        $expected=$row['COMMAND_TYPE']==='open'?'INCIDENT|OPEN|'.hash('sha256',$row['IDEMPOTENCY_KEY']):$row['IDEMPOTENCY_KEY'];
        return hash_equals($expected,$proof['JOURNAL_KEY'])?$proof:null;
    }

    private function actorLock(string $actorId): void
    {
        // IODKU takes an exclusive duplicate-row lock directly. INSERT IGNORE
        // takes a shared lock that can deadlock on two subsequent FOR UPDATE upgrades.
        $this->statement('INSERT INTO sif_incident_command_actor (ACTOR_ID) VALUES (?)
            ON DUPLICATE KEY UPDATE ACTOR_ID=ACTOR_ID',[$actorId]);
        $row=$this->row('SELECT ACTOR_ID FROM sif_incident_command_actor WHERE ACTOR_ID=? FOR UPDATE',[$actorId]);
        if ($row===null || !hash_equals($actorId,(string)$row['ACTOR_ID'])) throw SifException::conflict('Incident actor lock identity differs');
    }

    private function available(): void
    {
        if (!self::enabled() || $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql') throw SifException::unavailable('Atomic incident recovery is disabled');
        $name=(string)$this->db->query('SELECT DATABASE()')->fetchColumn();
        $env=strtolower((string)getenv('SIF_ENV'));
        if (($env==='test' && !preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D',$name)) || ($env!=='test' && $name!=='sif_dev')) {
            throw SifException::unavailable('Atomic incident recovery database mismatch');
        }
        $stmt=$this->statement('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN (?,?,?,?,?)',['sif_incident_command_actor','sif_incident_atomic_command','sif_incident_command_binding','sif_incident_action','errors_verifactu']);
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==5 || array_filter($rows,static fn($r)=>strtoupper((string)$r['ENGINE'])!=='INNODB')!==[]) {
            throw SifException::unavailable('Atomic incident recovery schema is unavailable');
        }
    }

    private function ownedTransaction(\PDO $db): void
    {
        if ($db!==$this->db || !$db->inTransaction()) throw SifException::unavailable('Atomic incident receipt requires the lifecycle transaction');
    }

    private function transaction(callable $fn): mixed
    {
        if ($this->db->inTransaction() || !$this->db->beginTransaction()) throw SifException::unavailable('Incident command transaction unavailable');
        try {
            $result=$fn();
            if (!$this->db->commit()) throw SifException::unavailable('Incident command commit unavailable');
            return $result;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function statement(string $sql,array $args): \PDOStatement
    {
        $stmt=$this->db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args)) throw SifException::unavailable('Incident command storage unavailable');
        return $stmt;
    }

    private function row(string $sql,array $args): ?array
    {
        $row=$this->statement($sql,$args)->fetch(\PDO::FETCH_ASSOC);
        return is_array($row)?$row:null;
    }

    private function write(string $sql,array $args): void
    {
        if ($this->statement($sql,$args)->rowCount()!==1) throw SifException::unavailable('Incident command write was not confirmed');
    }
}
