<?php
declare(strict_types=1);

/** Deterministic transaction fault injection, not a MySQL concurrency model. */
final class Uc116LifecycleFakePdo extends PDO
{
    public array $validation=[],$evidence=[],$works=[],$grants=[];
    public ?array $hold=null;
    public int $commits=0;
    public ?int $failCommitAt=null;
    public bool $active=false;
    public ?Closure $afterCommit=null;
    private array $saved=[];
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool
    {
        if($this->active)throw new LogicException('Nested transaction');
        $this->active=true;$this->saved=[$this->validation,$this->evidence,$this->works];return true;
    }
    public function commit():bool
    {
        if(!$this->active)throw new LogicException('No transaction');
        $this->commits++;
        if($this->failCommitAt===$this->commits)throw new RuntimeException('Injected commit failure');
        $this->active=false;if($this->afterCommit!==null){$hook=$this->afterCommit;$this->afterCommit=null;$hook($this);}return true;
    }
    public function rollBack():bool
    {[$this->validation,$this->evidence,$this->works]=$this->saved;$this->active=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {return new Uc116LifecycleStatement($this,preg_replace('/\s+/',' ',trim($query)));}
}

final class Uc116LifecycleStatement extends PDOStatement
{
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc116LifecycleFakePdo $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        $p=$params??[];$q=$this->sql;$d=$this->db;$this->rows=[];$this->affected=0;
        if(str_contains($q,'FROM discount_evidence_access_grant')) {
            if(isset($d->grants[$p[0].'|'.$p[2]])&&$p[1]===$d->validation['UUID_VALIDATION']
                &&$p[3]===$d->validation['UUID_OPERATION']&&$p[4]===$d->validation['SUBJECT_PARTY_KEY'])
                $this->rows=[['UUID_VALIDATION'=>$p[1]]];
        }elseif(str_starts_with($q,'SELECT')&&str_contains($q,'FROM discount_validation')) {
            if($p[0]===$d->validation['UUID_VALIDATION'])$this->rows=[str_starts_with($q,'SELECT STATUS')?['STATUS'=>$d->validation['STATUS']]:$d->validation];
        }elseif(str_starts_with($q,'SELECT')&&str_contains($q,'FROM discount_evidence_hold')) {
            if($d->hold!==null)$this->rows=[$d->hold];
        }elseif(str_starts_with($q,'SELECT')&&str_contains($q,"WHERE WORK_KIND='REVIEW' AND UUID_VALIDATION=?")) {
            foreach($d->works as $work) {
                if($work['WORK_KIND']==='REVIEW' && $work['UUID_VALIDATION']===$p[0]) {
                    $this->rows[]=['UUID_EVIDENCE'=>$work['UUID_EVIDENCE'],'STATUS'=>$work['STATUS']];
                }
            }
            $this->rows=array_slice($this->rows,0,2);
        }elseif(str_starts_with($q,'SELECT')&&str_contains($q,'FROM discount_evidence_work')) {
            if(isset($d->works[$p[0]]))$this->rows=[$d->works[$p[0]]];
        }elseif(str_starts_with($q,'SELECT STORAGE_REF')) {
            if($p[0]===$d->evidence['UUID_EVIDENCE']&&$p[1]===$d->evidence['UUID_VALIDATION'])$this->rows=[['STORAGE_REF'=>$d->evidence['STORAGE_REF']]];
        }elseif(str_starts_with($q,'SELECT UUID_VALIDATION FROM discount_evidence')) {
            if($p[0]===$d->evidence['UUID_EVIDENCE'])$this->rows=[['UUID_VALIDATION'=>$d->evidence['UUID_VALIDATION']]];
        }elseif(str_starts_with($q,'SELECT')&&str_contains($q,'FROM discount_evidence')) {
            $key=str_contains($q,'WHERE UUID_VALIDATION=')?'UUID_VALIDATION':'UUID_EVIDENCE';
            if($p[0]===$d->evidence[$key]&&(!str_contains($q,'DELETED_AT IS NULL')||$d->evidence['DELETED_AT']===null))$this->rows=[$d->evidence];
        }elseif(str_starts_with($q,'INSERT INTO discount_evidence_work')) {
            if(!$d->active)throw new LogicException('Insert without transaction');
            $kind=str_contains($q,"'REVIEW'")?'REVIEW':'ERASURE';
            foreach($d->works as $w)if($w['REQUEST_ID']===$p[0]||$w['UUID_EVIDENCE']===$p[2]&&$w['WORK_KIND']===$kind)throw new RuntimeException('Duplicate work');
            $d->works[$p[0]]=['REQUEST_ID'=>$p[0],'WORK_KIND'=>$kind,'UUID_VALIDATION'=>$p[1],'UUID_EVIDENCE'=>$p[2],
                'ACTOR_ID'=>$p[3],'PAYLOAD_HASH'=>$p[4],'PAYLOAD_JSON'=>$p[5],'STATUS'=>$kind==='REVIEW'?'PENDING_PROJECTION':'PREPARED'];
            $this->affected=1;
        }elseif(str_starts_with($q,'UPDATE discount_validation')) {
            if($d->validation['STATUS']==='PENDING'&&$p[4]===$d->validation['UUID_VALIDATION']) {
                $d->validation=array_replace($d->validation,['STATUS'=>$p[0],'VALIDATED_AT'=>$p[1],'VALIDATED_BY'=>$p[2],'REJECTION_REASON'=>$p[3]]);$this->affected=1;
            }
        }elseif(str_starts_with($q,'UPDATE discount_evidence SET DELETE_AFTER=')) {
            if($p[1]===$d->evidence['UUID_EVIDENCE']&&$d->evidence['STORAGE_STATUS']==='READY'&&$d->evidence['DELETED_AT']===null){$d->evidence['DELETE_AFTER']=$p[0];$this->affected=1;}
        }elseif(str_starts_with($q,"UPDATE discount_evidence SET STORAGE_STATUS='DELETED'")) {
            if($p[2]===$d->evidence['UUID_EVIDENCE']&&$d->evidence['STORAGE_STATUS']==='READY') {
                $d->evidence=array_replace($d->evidence,['STORAGE_STATUS'=>'DELETED','DELETED_AT'=>$p[0],'DELETION_PROOF_HASH'=>$p[1]]);$this->affected=1;
            }
        }elseif(str_starts_with($q,"UPDATE discount_evidence_work SET STATUS='DONE'")) {
            if(($d->works[$p[1]]['STATUS']??null)==='PREPARED'){$d->works[$p[1]]['STATUS']='DONE';$d->works[$p[1]]['COMPLETED_AT']=$p[0];$this->affected=1;}
        }else throw new LogicException('Unhandled UC116 SQL: '.$q);
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return isset($this->rows[0])?(array_values($this->rows[0])[$column]??false):false;}
    public function rowCount():int{return $this->affected;}
}
