<?php

declare(strict_types=1);

// Real append-only evidence repository; synthetic PDO, never MySQL.
namespace Prisma\Sif\Domain {
    class UuidGenerator { public function generate(): string {return 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';} }
}
namespace Prisma\Sif\Service {
    class LegacyReconciliationBatchService {
        public static function authorize(array $actor,bool $write=true):void {
            if (($actor['role']??null)!=='TECHNICAL_RECONCILER')throw new \DomainException('UC082_FORBIDDEN');
        }
    }
}
namespace {
    use Prisma\Sif\Repository\LegacyReconciliationEconomicEvidenceRepository;
    use Prisma\Sif\Domain\UuidGenerator;

    final class SyntheticStatement extends \PDOStatement {
        public array $rows=[];
        private int $index=0;
        public function __construct(private SyntheticPDO $db,private string $sql) {}
        public function execute(?array $params=null): bool {
            $this->rows=$this->db->queryRows($this->sql,$params??[]);
            return true;
        }
        public function fetch(int $mode=\PDO::FETCH_DEFAULT,int $cursorOrientation=\PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {
            return $this->rows[$this->index++]??false;
        }
        public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    }
    final class SyntheticPDO extends \PDO {
        public bool $active=false;
        public int $commits=0;
        public int $rollbacks=0;
        public array $audit=[];
        public array $sentinel=[['RESOLUTION_STATUS'=>'PENDING']];
        public array $record=[];
        public function __construct() {}
        public function beginTransaction():bool {
            if($this->active)throw new \RuntimeException('Nested');$this->active=true;return true;
        }
        public function commit():bool {$this->active=false;++$this->commits;return true;}
        public function rollBack():bool {$this->active=false;++$this->rollbacks;return true;}
        public function inTransaction():bool {return $this->active;}
        public function prepare(string $query,array $options=[]):\PDOStatement|false {
            return new SyntheticStatement($this,$query);
        }
        public function queryRows(string $sql,array $args):array {
            if (str_contains($sql,'FROM reconciliation_run')) return [$this->record];
            if (str_contains($sql,'FROM reconciliation_item')) return $this->sentinel;
            if (str_contains($sql,"FROM sif_audit_event")) {
                if(str_contains($sql,'AFTER_HASH=?'))return array_values(array_filter($this->audit,
                    static fn($a)=>$a['AFTER_HASH']===$args[1]&&$a['RESOURCE_ID']===$args[0]));
                return $this->audit;
            }
            if (str_contains($sql,'INSERT INTO sif_audit_event')) {
                if(count($args)!==12)throw new \RuntimeException('Wrong INSERT placeholders');
                $this->audit[]=['UUID_EVENT'=>$args[0], 'RESOURCE_ID'=>$args[3],
                    'BEFORE_HASH'=>$args[9], 'AFTER_HASH'=>$args[10],
                    'CHANGESET_JSON'=>$args[11], 'REASON_CODE'=>$args[8],
                    'RESULT'=>'RECORDED'];
                return [];
            }
            throw new \RuntimeException('Unexpected query: '.$sql);
        }
    }
    require dirname(__DIR__).'/src/Repository/LegacyReconciliationEconomicEvidenceRepository.php';
    $uuid='11111111-1111-4111-8111-111111111111';
    $scopeHash=str_repeat('a',64);$planHash=str_repeat('b',64);
    $source=['SIF'=>['sha256'=>str_repeat('c',64)],'WEB'=>['sha256'=>str_repeat('d',64)]];
    $summary=['environment'=>'development','plan_hash'=>$planHash,'scope_hash'=>$scopeHash,
        'source_evidence'=>$source,'rule_version'=>'UC082-IDENTITY-V2',
        'inventory_mode'=>'FULL','coverage'=>'IDENTITY_ONLY',
        'financially_verified'=>false,'uc082_complete'=>false];
    $db=new SyntheticPDO();
    $db->record=['UUID_RUN'=>$uuid,'RECONCILIATION_TYPE'=>'SIF_LEGACY_IDENTITY','SOURCE_SYSTEM'=>'SIF_WEB',
        'INPUT_HASH'=>str_repeat('e',64),'STATUS'=>'COMPLETED','SUMMARY_JSON'=>json_encode($summary)];
    $read=['uuid_run'=>$uuid,'status'=>'COMPLETED','summary'=>$summary];
    $evidence=['version'=>'UC082-ECONOMIC-REVIEW-V1',
        'uuid_run'=>$uuid,'scope_hash'=>$scopeHash,'plan_hash'=>$planHash,
        'source_sha256'=>['SIF'=>$source['SIF']['sha256'],'WEB'=>$source['WEB']['sha256']],
        'view'=>['status'=>'COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW',
            'code'=>'UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW',
            'covered_enrollments'=>3,'scoped_enrollments'=>3,'claimed_paid_total'=>'110.00'],
        'proofs'=>[['idpag'=>777,'source_type'=>'GRUP',
            'uuid_operation'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'required_uuid_payment'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            'sha256'=>str_repeat('1',64)]]];
    $view=['status'=>'COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW',
        'code'=>'UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW',
        'covered_enrollments'=>3,'scoped_enrollments'=>3,
        'uc082_complete'=>false,'financially_verified_globally'=>false,
        'can_resolve_economic_sentinel'=>false,'proof_source_authenticated'=>false];
    $actor=['actor_id'=>'operator','role'=>'TECHNICAL_RECONCILER','request_id'=>'case-1',
        'correlation_id'=>'case-1','environment'=>'development','source_channel'=>'CLI'];
    $repo=new LegacyReconciliationEconomicEvidenceRepository($db,new UuidGenerator());
    $tests=[];
    $tests['writes technical audit bound to same UUID_RUN and no other data']=static function()use($repo,$uuid,$read,$view,$evidence,$actor,$db):void{
        $x=$repo->record($uuid,$read,$view,$evidence,$actor);
        if(!$x['recorded']||$x['reused']||$x['uuid_run']!==$uuid
            ||count($db->audit)!==1||$db->active)throw new \RuntimeException('Failed to record one audit');
        $c=json_decode($db->audit[0]['CHANGESET_JSON'],true);
        if($c['uuid_run']!==$uuid||$c['scope_hash']!==$evidence['scope_hash']
            ||$c['uc082_complete']!==false||$c['can_resolve_economic_sentinel']!==false
            ||isset($c['proofs']))throw new \RuntimeException('Audit payload unexpected');
    };
    $tests['same proof replay reuses event']=static function()use($repo,$uuid,$read,$view,$evidence,$actor,$db):void{
        $x=$repo->record($uuid,$read,$view,$evidence,$actor);
        if(!$x['reused']||count($db->audit)!==1)throw new \RuntimeException('Replay duplicated audit');
    };
    $tests['status history shows bound event']=static function()use($repo,$uuid,$summary):void{
        $x=$repo->history($uuid,$summary,str_repeat('e',64));
        if($x['more']||count($x['reviews'])!==1
            ||$x['reviews'][0]['can_resolve_economic_sentinel']!==false
            ||$x['reviews'][0]['code']!=='UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW')
            throw new \RuntimeException('Readback corrupted');
    };
    $reject=static function(string $expected, array $read,array $view,array $evidence,array $actor)use($repo,$uuid,$db):void{
        $n=count($db->audit);$r=$db->rollbacks;
        try{$repo->record($uuid,$read,$view,$evidence,$actor);}catch(\Throwable $x){
            if($x->getMessage()!==$expected||count($db->audit)!==$n||$db->rollbacks!==$r+1)
                throw new \RuntimeException('Did not safely rollback '.$expected.' '.$x->getMessage());
            return;
        }
        throw new \RuntimeException('Expected conflict: '.$expected);
    };
    $tests['rejects read run with foreign UUID']=static function()use($read,$view,$evidence,$actor,$reject):void{
        $x=$read;$x['uuid_run']='22222222-2222-4222-8222-222222222222';
        $reject('UC082_ECONOMIC_RUN_BINDING_CONFLICT',$x,$view,$evidence,$actor);
    };
    $tests['rejects swapped source digests']=static function()use($read,$view,$evidence,$actor,$reject):void{
        $x=$evidence;$x['source_sha256']['WEB']=str_repeat('0',64);
        $reject('UC082_ECONOMIC_RUN_BINDING_CONFLICT',$read,$view,$x,$actor);
    };
    $tests['refuses previously resolved sentinel']=static function()use($db,$read,$view,$evidence,$actor,$reject):void{
        $db->sentinel=[['RESOLUTION_STATUS'=>'RESOLVED']];
        $reject('UC082_ECONOMIC_SENTINEL_NOT_PENDING',$read,$view,$evidence,$actor);
        $db->sentinel=[['RESOLUTION_STATUS'=>'PENDING']];
    };
    $tests['refuses to record a globally verified result']=static function()use($read,$view,$evidence,$actor,$reject):void{
        $x=$view;$x['financially_verified_globally']=true;
        $reject('UC082_ECONOMIC_STATUS_NOT_ADVISORY',$read,$x,$evidence,$actor);
    };
    $tests['rejects foreign evidence status despite matching hashes']=static function()use($read,$view,$evidence,$actor,$reject):void{
        $x=$evidence;$x['view']['status']='REVIEW_REQUIRED';
        $reject('UC082_ECONOMIC_EVIDENCE_INVALID',$read,$view,$x,$actor);
    };
    $tests['rejects duplicate or forged payment identity in evidence']=static function()use($read,$view,$evidence,$actor,$reject):void{
        $x=$evidence;$x['proofs'][0]['uuid_operation']='not-a-uuid';
        $reject('UC082_ECONOMIC_EVIDENCE_INVALID',$read,$view,$x,$actor);
    };
    $tests['idempotent replay rejects corrupt stored scope rather than reusing']=static function()use($db,$read,$view,$evidence,$actor,$reject):void{
        $original=$db->audit[0]['CHANGESET_JSON'];
        try{
            $change=json_decode($original,true);$change['scope_hash']=str_repeat('f',64);
            $db->audit[0]['CHANGESET_JSON']=json_encode($change);
            $reject('UC082_ECONOMIC_EXISTING_EVIDENCE_CONFLICT',$read,$view,$evidence,$actor);
        }finally{$db->audit[0]['CHANGESET_JSON']=$original;}
    };
    $tests['idempotent replay refuses a changed audit reason code']=static function()use($db,$read,$view,$evidence,$actor,$reject):void{
        $original=$db->audit[0]['REASON_CODE'];
        try{
            $db->audit[0]['REASON_CODE']='UC082_FOREIGN_DIAGNOSTIC';
            $reject('UC082_ECONOMIC_EXISTING_EVIDENCE_CONFLICT',$read,$view,$evidence,$actor);
        }finally{$db->audit[0]['REASON_CODE']=$original;}
    };
    $tests['idempotent replay refuses duplicate economic audit rows']=static function()use($db,$read,$view,$evidence,$actor,$reject):void{
        $cloned=$db->audit[0];
        $cloned['UUID_EVENT']='ffffffff-ffff-4fff-8fff-ffffffffffff';
        $db->audit[]=$cloned;
        try{
            $reject('UC082_ECONOMIC_EXISTING_EVIDENCE_CONFLICT',$read,$view,$evidence,$actor);
        }finally{array_pop($db->audit);}
    };
    $tests['idempotent replay rejects corrupt stored input hash']=static function()use($db,$read,$view,$evidence,$actor,$reject):void{
        $original=$db->audit[0]['CHANGESET_JSON'];
        try{
            $change=json_decode($original,true);$change['identity_input_hash']=str_repeat('9',64);
            $db->audit[0]['CHANGESET_JSON']=json_encode($change);
            $reject('UC082_ECONOMIC_EXISTING_EVIDENCE_CONFLICT',$read,$view,$evidence,$actor);
        }finally{$db->audit[0]['CHANGESET_JSON']=$original;}
    };
    $tests['history rejects event with another frozen plan']=static function()use($repo,$uuid,$summary):void{
        $wrong=$summary;$wrong['plan_hash']=str_repeat('f',64);
        try{$repo->history($uuid,$wrong,str_repeat('e',64));}
        catch(\DomainException $e){if($e->getMessage()==='UC082_ECONOMIC_HISTORY_CORRUPTED')return;throw $e;}
        throw new \RuntimeException('Foreign frozen plan accepted by history');
    };
    $tests['history rejects a forged stored identity input hash']=static function()use($db,$repo,$uuid,$summary):void{
        $original=$db->audit[0]['CHANGESET_JSON'];
        try{
            $change=json_decode($original,true,64,JSON_THROW_ON_ERROR);
            $change['identity_input_hash']=str_repeat('9',64);
            $db->audit[0]['CHANGESET_JSON']=json_encode($change,JSON_THROW_ON_ERROR);
            try{$repo->history($uuid,$summary,str_repeat('e',64));}
            catch(\DomainException $e){if($e->getMessage()==='UC082_ECONOMIC_HISTORY_CORRUPTED')return;throw $e;}
            throw new \RuntimeException('Corrupt persisted identity hash accepted on readback');
        }finally{$db->audit[0]['CHANGESET_JSON']=$original;}
    };
    $tests['history rejects mismatch with authoritative run input hash']=static function()use($repo,$uuid,$summary):void{
        try{$repo->history($uuid,$summary,str_repeat('9',64));}
        catch(\DomainException $e){if($e->getMessage()==='UC082_ECONOMIC_HISTORY_CORRUPTED')return;throw $e;}
        throw new \RuntimeException('Foreign run identity hash accepted on readback');
    };
    $tests['history requires valid input hash even without events']=static function()use($repo,$uuid,$summary):void{
        try{$repo->history($uuid,$summary,'bad-hash');}
        catch(\DomainException $e){if($e->getMessage()==='UC082_ECONOMIC_HISTORY_CORRUPTED')return;throw $e;}
        throw new \RuntimeException('Malformed run input hash accepted');
    };
    $tests['history rejects manipulated before hash']=static function()use($db,$repo,$uuid,$summary):void{
        $original=$db->audit[0]['BEFORE_HASH'];
        try{
            $db->audit[0]['BEFORE_HASH']=str_repeat('f',64);
            try{$repo->history($uuid,$summary,str_repeat('e',64));}
            catch(\DomainException $e){if($e->getMessage()==='UC082_ECONOMIC_HISTORY_CORRUPTED')return;throw $e;}
            throw new \RuntimeException('Tampered before hash accepted');
        }finally{$db->audit[0]['BEFORE_HASH']=$original;}
    };
    $tests['history rejects manipulated result code']=static function()use($db,$repo,$uuid,$summary):void{
        $original=$db->audit[0]['REASON_CODE'];
        try{
            $db->audit[0]['REASON_CODE']='UC082_FOREIGN_DIAGNOSTIC';
            try{$repo->history($uuid,$summary,str_repeat('e',64));}
            catch(\DomainException $e){if($e->getMessage()==='UC082_ECONOMIC_HISTORY_CORRUPTED')return;throw $e;}
            throw new \RuntimeException('Tampered reason accepted');
        }finally{$db->audit[0]['REASON_CODE']=$original;}
    };
    $pass=0;$fail=0;
    foreach($tests as $name=>$test)try{$test();++$pass;echo "PASS $name\n";}
        catch(\Throwable $x){++$fail;echo "FAIL $name: {$x->getMessage()}\n";}
    echo "UC082 ECONOMIC EVIDENCE REPOSITORY: $pass PASS / $fail FAIL (PDO doubles, no MySQL)\n";
    exit($fail===0?0:1);
}
