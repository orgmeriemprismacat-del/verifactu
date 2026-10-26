<?php
declare(strict_types=1);
namespace Prisma\Intranet\Uc130;
require_once __DIR__ . '/CommercialService.php';

/** Resumable association of an ALREADY CREATED UC107 enrollment.
 * No token is read, academic row created/cancelled, ID changed or payment made.
 * GET_LOCK serializes this INTRA bookkeeping workflow only; it is not a SIF fence.
 */
final class Uc107CommercialAssociation
{
    public function __construct(private \PDO $intranet, private \PDO $web,
        private CommercialService $commercial, private CommercialSources $sources)
    {
        foreach ([$intranet, $web] as $db) {
            $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $db->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
        }
    }

    public function register(string $actor, array $cmd): array
    {
        $groupId=CommercialValue::text($cmd['group_id']??null,36);
        $request=CommercialValue::text($cmd['request_id']??null);
        $id=CommercialValue::integer($cmd['enrollment_id']??null,1);
        $payload=CommercialValue::hash(['group_id'=>$groupId,'enrollment_id'=>$id]);
        return $this->locked($groupId,function()use($actor,$groupId,$request,$id,$payload):array {
            $detail=$this->commercial->detail($actor,$groupId);
            $this->operation($groupId,$actor,$request,'association_register',$payload);
            $existing=$this->query('SELECT * FROM uc130_uc107_association WHERE group_id=? AND actor=? AND register_request_id=?',[$groupId,$actor,$request])->fetch(\PDO::FETCH_ASSOC);
            if ($existing) {
                if (!hash_equals($existing['register_payload_hash'],$payload)) throw new Uc130Error('UC130_REQUEST_PAYLOAD_CONFLICT',409);
                return ['association'=>$this->dto($existing,$detail)];
            }
            $receipt=$this->receipt($actor,$detail,$id);
            $association=CommercialValue::uuid('UC130:UC107:'.$actor.':'.$groupId.':'.$request);
            $this->transaction(function()use($association,$groupId,$actor,$id,$request,$payload,$receipt,$detail):void {
                $this->query("INSERT INTO uc130_uc107_association (association_id,group_id,actor,enrollment_id,register_request_id,register_payload_hash,uc107_request_hash,uc107_payload_hash,uc107_channel,origin_idpag,state) VALUES (?,?,?,?,?,?,?,?,?,?,'READY')",[
                    $association,$groupId,$actor,$id,$request,$payload,$receipt['REQUEST_HASH'],$receipt['PAYLOAD_HASH'],$receipt['CHANNEL'],$receipt['IDPAG']]);
                $this->audit($groupId,$actor,'UC107_ASSOCIATION_READY',$detail,['association_id'=>$association,'enrollment_id'=>$id,'action'=>'association_register','payload_hash'=>$payload],$request);
            });
            return ['association'=>$this->dto($this->row($association,$actor,$groupId),$detail)];
        });
    }

    public function resume(string $actor, array $cmd): array
    {
        $groupId=CommercialValue::text($cmd['group_id']??null,36);
        $association=CommercialValue::text($cmd['association_id']??null,36);
        $request=CommercialValue::text($cmd['request_id']??null);
        $clientHash=CommercialValue::hash(['group_id'=>$groupId,'association_id'=>$association,
            'group_version'=>$cmd['group_version']??null,'draft_version'=>$cmd['draft_version']??null,'draft_id'=>$cmd['draft_id']??null]);
        return $this->locked($groupId,function()use($actor,$cmd,$groupId,$association,$request,$clientHash):array {
            $detail=$this->commercial->detail($actor,$groupId);
            $row=$this->row($association,$actor,$groupId);
            $operation=$this->operation($groupId,$actor,$request,'association_resume',$clientHash);
            if ($operation!==null && $operation['event_type']==='UC107_ASSOCIATION_STAGED') {
                return ['association'=>$this->dto($row,$detail),'detail'=>$detail];
            }
            // A prior timeout is resolved before any new stage request. The
            // commercial journal itself synchronizes with in-flight group writes.
            if ($row['last_stage_request_id']!==null) {
                $outcome=$this->commercial->journal($actor,$groupId,$row['last_stage_request_id']);
                if ($outcome['state']==='COMMITTED') {
                    $detail=$this->commercial->detail($actor,$groupId);
                    if ($this->contains($detail,(int)$row['enrollment_id'])) {
                        $this->staged($row,$detail,$request,$clientHash);
                        return ['association'=>$this->dto($this->row($association,$actor,$groupId),$detail),'detail'=>$detail];
                    }
                } elseif ($outcome['state']!=='NOT_FOUND') throw new Uc130Error('UC130_UC107_ASSOCIATION_REVIEW',503);
            }
            $receipt=$this->receipt($actor,$detail,(int)$row['enrollment_id']);
            if (!hash_equals($row['uc107_request_hash'],$receipt['REQUEST_HASH'])
                || !hash_equals($row['uc107_payload_hash'],$receipt['PAYLOAD_HASH'])
                || (string)$row['origin_idpag']!==(string)$receipt['IDPAG']) throw new Uc130Error('UC130_UC107_RECEIPT_CHANGED',409);
            $ids=$detail['draft']['enrollment_ids']??array_column($detail['group']['members'],'id_insc');
            if (!in_array((int)$row['enrollment_id'],$ids,true)) $ids[]=(int)$row['enrollment_id'];
            $stage=['group_id'=>$groupId,'draft_id'=>$cmd['draft_id']??null,
                'group_version'=>$cmd['group_version']??null,'draft_version'=>$cmd['draft_version']??null,
                'enrollment_ids'=>CommercialValue::ids($ids),
                'request_id'=>'uc107-assoc-'.hash('sha256',$association.':'.$request)];
            $stageHash=CommercialValue::hash($stage);
            if ($row['last_client_request_id']===$request && $row['last_stage_payload_hash']!==null
                && !hash_equals($row['last_stage_payload_hash'],$stageHash)) throw new Uc130Error('UC130_REQUEST_PAYLOAD_CONFLICT',409);
            // Durable BEFORE invoking the commercial stage. If academic creation
            // already succeeded and staging fails, this record remains resumable.
            if ($operation===null) {
                $this->transaction(function()use($request,$stage,$stageHash,$association,$groupId,$actor,$detail,$clientHash):void {
                    $this->query("UPDATE uc130_uc107_association SET state='STAGING',last_client_request_id=?,last_stage_request_id=?,last_stage_payload_hash=?,last_error=NULL,error_status=NULL WHERE association_id=?",[$request,$stage['request_id'],$stageHash,$association]);
                    $this->audit($groupId,$actor,'UC107_ASSOCIATION_STAGE_REQUESTED',$detail,['association_id'=>$association,'action'=>'association_resume','payload_hash'=>$clientHash,'stage_request_id'=>$stage['request_id']],$request);
                });
            }
            try {
                $detail=$this->commercial->stage($actor,$stage);
                $row=$this->row($association,$actor,$groupId);
                $this->staged($row,$detail,$request,$clientHash);
                return ['association'=>$this->dto($this->row($association,$actor,$groupId),$detail),'detail'=>$detail];
            } catch (\Throwable $error) {
                $code=$error instanceof Uc130Error ? $error->errorCode : 'UC130_UC107_STAGE_UNCERTAIN';
                $status=in_array($error->getCode(),[403,409,422,503],true)?$error->getCode():503;
                // A failed/unknown commercial COMMIT never deletes the academic
                // enrollment. If this write also fails, STAGING remains durable.
                try {
                    $this->transaction(function()use($association,$code,$status,$groupId,$actor,$detail,$request,$clientHash,$stage):void {
                        $this->query("UPDATE uc130_uc107_association SET state='REVIEW',last_error=?,error_status=? WHERE association_id=?",[$code,$status,$association]);
                        $this->audit($groupId,$actor,'UC107_ASSOCIATION_REVIEW',$detail,['association_id'=>$association,'error'=>$code,'action'=>'association_resume','payload_hash'=>$clientHash,'stage_request_id'=>$stage['request_id']],$request);
                    });
                } catch (\Throwable) {}
                throw $error;
            }
        });
    }

    public function pending(string $actor,string $groupId): array
    {
        $detail=$this->commercial->detail($actor,$groupId);
        $rows=$this->query('SELECT * FROM uc130_uc107_association WHERE group_id=? AND actor=? ORDER BY created_at,association_id LIMIT 201',[$groupId,$actor])->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)>200) throw new Uc130Error('UC130_UC107_ASSOCIATIONS_LIMIT',503);
        return ['associations'=>array_map(fn(array $row):array=>$this->dto($row,$detail),$rows)];
    }

    public function journal(string $actor,string $groupId,string $requestId,string $originalAction): array
    {
        CommercialValue::text($requestId);
        if (!in_array($originalAction,['association_register','association_resume'],true)) throw new Uc130Error('UC130_ACTION_INVALID');
        return $this->locked($groupId,function()use($actor,$groupId,$requestId,$originalAction):array {
            $detail=$this->commercial->detail($actor,$groupId);
            $operation=$this->operation($groupId,$actor,$requestId,$originalAction);
            if ($operation===null) return ['state'=>'NOT_FOUND','retry_same_request_id'=>true];
            $row=$this->row($operation['details']['association_id'],$actor,$groupId);
            if ($originalAction==='association_register') return ['state'=>'COMMITTED','request_id'=>$requestId,'result'=>['association'=>$this->dto($row,$detail)]];
            if ($operation['event_type']==='UC107_ASSOCIATION_STAGED') return ['state'=>'COMMITTED','request_id'=>$requestId,'result'=>['association'=>$this->dto($row,$detail),'detail'=>$detail]];
            $stageRequest=$operation['details']['stage_request_id']??null;
            if (!is_string($stageRequest)) throw new Uc130Error('UC130_UC107_ASSOCIATION_REVIEW',503);
            $commercial=$this->commercial->journal($actor,$groupId,$stageRequest);
            if ($commercial['state']==='COMMITTED') {
                $detail=$this->commercial->detail($actor,$groupId);
                if ($row['last_stage_request_id']===$stageRequest) $this->staged($row,$detail,$requestId,$operation['details']['payload_hash']);
                return ['state'=>'COMMITTED','request_id'=>$requestId,'result'=>['association'=>$this->dto($this->row($row['association_id'],$actor,$groupId),$detail),'detail'=>$detail]];
            }
            return ['state'=>'REVIEW','association'=>$this->dto($row,$detail),'commercial_state'=>$commercial['state']];
        });
    }

    private function receipt(string $actor,array $detail,int $id): array
    {
        // Existing ordinary associations do not call this class and do not need
        // a UC107 receipt. Only the explicit new-enrollment return flow does.
        $scope=$this->sources->enrollments($actor,$detail['group']['company_reference'],(string)$id);
        if (!in_array($id,array_column($scope,'id_insc'),true)) throw new Uc130Error('UC130_UC107_ENROLLMENT_SCOPE',403);
        $rows=$this->web->prepare('SELECT r.REQUEST_HASH,r.PAYLOAD_HASH,r.CHANNEL,r.STATUS,r.ID_INSC,r.IDPAG,i.IDPAG AS ACTUAL_IDPAG FROM uc107_enrollment_receipt r JOIN inscripcions i ON i.ID=r.ID_INSC WHERE r.ID_INSC=? ORDER BY r.CREATED_AT LIMIT 2');
        $rows->execute([$id]); $rows=$rows->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['STATUS']!=='COMMITTED'
            || !in_array($rows[0]['CHANNEL'],['CURS','USOC','TALLER','PACK','GRUP'],true)
            || !preg_match('/^[a-f0-9]{64}$/D',$rows[0]['REQUEST_HASH'])
            || !preg_match('/^[a-f0-9]{64}$/D',$rows[0]['PAYLOAD_HASH'])
            || (int)$rows[0]['IDPAG']<1 || (string)$rows[0]['IDPAG']!==(string)$rows[0]['ACTUAL_IDPAG']) throw new Uc130Error('UC130_UC107_RECEIPT_REVIEW',503);
        return $rows[0];
    }
    private function row(string $id,string $actor,string $group): array
    {
        $row=$this->query('SELECT * FROM uc130_uc107_association WHERE association_id=? AND actor=? AND group_id=?',[$id,$actor,$group])->fetch(\PDO::FETCH_ASSOC);
        return $row?:throw new Uc130Error('UC130_UC107_ASSOCIATION_NOT_FOUND',404);
    }
    private function contains(array $detail,int $id): bool
    { return in_array($id,$detail['draft']['enrollment_ids']??[],true) || in_array($id,array_column($detail['group']['members'],'id_insc'),true); }
    private function dto(array $row,array $detail): array
    {
        $allowed=['association_id','group_id','enrollment_id','state','register_request_id','last_client_request_id','last_stage_request_id','staged_draft_id','last_error','error_status','created_at','updated_at'];
        $dto=array_intersect_key($row,array_flip($allowed));
        $dto['enrollment_id']=(int)$row['enrollment_id'];
        $dto['error_status']=$row['error_status']===null?null:(int)$row['error_status'];
        $dto['request_id']=$row['last_client_request_id']??$row['register_request_id'];
        $dto['effective']=in_array((int)$row['enrollment_id'],array_column($detail['group']['members'],'id_insc'),true);
        $dto['commercial_version']=$detail['group']['commercial_version'];
        return $dto;
    }
    private function staged(array $row,array $detail,string $request,string $clientHash): void
    {
        $operation=$this->operation($row['group_id'],$row['actor'],$request,'association_resume',$clientHash);
        if ($operation!==null && $operation['event_type']==='UC107_ASSOCIATION_STAGED') return;
        $this->transaction(function()use($row,$detail,$request,$clientHash):void {
            $this->query("UPDATE uc130_uc107_association SET state='STAGED',last_client_request_id=?,staged_draft_id=?,last_error=NULL,error_status=NULL WHERE association_id=?",[$request,$detail['draft']['draft_id']??null,$row['association_id']]);
            $this->audit($row['group_id'],$row['actor'],'UC107_ASSOCIATION_STAGED',$detail,['association_id'=>$row['association_id'],'enrollment_id'=>(int)$row['enrollment_id'],'action'=>'association_resume','payload_hash'=>$clientHash,'stage_request_id'=>$row['last_stage_request_id']],$request);
        });
    }
    private function operation(string $group,string $actor,string $request,string $action,?string $hash=null): ?array
    {
        $row=$this->query("SELECT event_type,details FROM uc130_audit_event WHERE group_id=? AND actor=? AND request_id=? AND event_type IN ('UC107_ASSOCIATION_READY','UC107_ASSOCIATION_STAGE_REQUESTED','UC107_ASSOCIATION_STAGED','UC107_ASSOCIATION_REVIEW') ORDER BY event_id DESC LIMIT 1",[$group,$actor,$request])->fetch(\PDO::FETCH_ASSOC);
        if (!$row) return null;
        $row['details']=json_decode($row['details'],true,32,JSON_THROW_ON_ERROR);
        if (($row['details']['action']??null)!==$action || ($hash!==null && !hash_equals($row['details']['payload_hash']??'',$hash))) throw new Uc130Error('UC130_REQUEST_PAYLOAD_CONFLICT',409);
        return $row;
    }
    private function audit(string $group,string $actor,string $type,array $detail,array $details,?string $request): void
    { $this->query('INSERT INTO uc130_audit_event (group_id,actor,event_type,commercial_version,details,request_id) VALUES (?,?,?,?,?,?)',[$group,$actor,$type,$detail['group']['commercial_version'],CommercialValue::json($details),$request]); }
    private function query(string $sql,array $args=[]): \PDOStatement
    { $q=$this->intranet->prepare($sql);$q->execute($args);return $q; }
    private function transaction(callable $work): void
    {
        $repository=new CommercialRepository($this->intranet,'WEB',['uc130_uc107_association']);
        $repository->transaction($work);
    }
    private function locked(string $groupId,callable $work): mixed
    {
        CommercialValue::text($groupId,36);
        $key='uc130-assoc:'.substr(hash('sha256',$groupId),0,48);
        if ((int)$this->query('SELECT GET_LOCK(?, 2)',[$key])->fetchColumn()!==1) throw new Uc130Error('UC130_UC107_ASSOCIATION_BUSY',503);
        try { return $work(); }
        finally { try {$this->query('SELECT RELEASE_LOCK(?)',[$key]);}catch(\Throwable){} }
    }
}
