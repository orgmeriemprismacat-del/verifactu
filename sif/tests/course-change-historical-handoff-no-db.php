<?php
declare(strict_types=1);
// No database/financial effects. Test the historical representation, exact
// completed-event admission and the normal, strict current fiscal verifier.
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\TransitionalCourseChangeFiscalHandoff as Handoff;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;

function uuidHistory(int $n):string {return sprintf('00000000-0000-4000-8000-%012d',$n);}
function equalHistory(mixed $a,mixed $b):void {if($a!==$b)throw new RuntimeException('Historical fixture differs');}
function rejectHistory(callable $fn):void {
    try {$fn();} catch (DomainException|JsonException|InvalidArgumentException) {return;}
    throw new RuntimeException('Unsafe historical fixture accepted');
}
$original=['UUID_FACTURA'=>uuidHistory(1),'TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'RECTIFIED',
    'TOTAL'=>'100.00','BILLING_NIF_CIF'=>'TEST-001','NUM_VISIBLE'=>'TEST-A1','snapshot_hash'=>str_repeat('a',64)];
$rect=array_replace($original,['UUID_FACTURA'=>uuidHistory(2),'TIPUS_FACTURA'=>'R1','ESTAT_FACTURA'=>'ISSUED',
    'TOTAL'=>'-100.00','NUM_VISIBLE'=>'TEST-R1','snapshot_hash'=>str_repeat('b',64)]);
$replacement=array_replace($original,['UUID_FACTURA'=>uuidHistory(3),'ESTAT_FACTURA'=>'ISSUED',
    'TOTAL'=>'85.00','NUM_VISIBLE'=>'TEST-A2','snapshot_hash'=>str_repeat('c',64)]);
$now=array_replace($replacement,['ESTAT_FACTURA'=>'RECTIFIED']);
$nextRect=array_replace($rect,['UUID_FACTURA'=>uuidHistory(4),'TOTAL'=>'-85.00','NUM_VISIBLE'=>'TEST-R2','snapshot_hash'=>str_repeat('d',64)]);
// A fiscal replacement genuinely rectified later must not be collectible.
// Its prior immutable state can still reproduce the ORIGINAL digest.
Handoff::assertFullDifference($original,$rect,$replacement,8500);
rejectHistory(fn()=>Handoff::assertFullDifference($original,$rect,$now,8500));
$historical=Handoff::sealedReplacementDocument($now,$nextRect);
equalHistory($replacement,$historical);
equalHistory('RECTIFIED',$now['ESTAT_FACTURA']);
$oldDigest=Binding::digest([$original,$rect,$replacement]);
equalHistory($oldDigest,Binding::digest([$original,$rect,$historical]));
foreach([
    ['TOTAL'=>'-84.99'],['BILLING_NIF_CIF'=>'TEST-OTHER'],['ESTAT_FACTURA'=>'RECTIFIED'],
    ['TIPUS_FACTURA'=>'F1'],['UUID_FACTURA'=>$now['UUID_FACTURA']],['snapshot_hash'=>'']
] as $patch) rejectHistory(fn()=>Handoff::sealedReplacementDocument($now,array_replace($nextRect,$patch)));
rejectHistory(fn()=>Handoff::sealedReplacementDocument($replacement,$nextRect));
$altered=Handoff::sealedReplacementDocument(array_replace($now,['snapshot_hash'=>str_repeat('e',64)]),$nextRect);
if(Binding::digest([$original,$rect,$altered])===$oldDigest)throw new RuntimeException('ALTA digest mutation concealed');
$sealed=['original_invoice_uuid'=>$original['UUID_FACTURA'],'rectification_invoice_uuid'=>$rect['UUID_FACTURA'],
    'replacement_invoice_uuid'=>$replacement['UUID_FACTURA'],'documents_sha256'=>$oldDigest];
$decision=['mode'=>'TRANSITIONAL_2007','invoice_scope'=>'UC071_EXISTING_INVOICE_SCOPE_V1','fiscal_documents'=>$sealed];
$row=['STATUS'=>'COMPLETED','ACADEMIC_COMPLETED_AT'=>'2026-12-30 12:00:00','ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS','FISCAL_ACTION'=>'RECTIFY_AND_REISSUE',
    'SOURCE_ENROLLMENT_ID'=>18,'TARGET_ENROLLMENT_ID'=>19,'DECISION_JSON'=>json_encode($decision,JSON_THROW_ON_ERROR)];
Handoff::assertHistoricalEvent($row,18,19,$sealed);
foreach(['STATUS'=>'ACADEMIC_PENDING','ACADEMIC_COMPLETED_AT'=>null,'FISCAL_ACTION'=>'NONE','ECONOMIC_ACTION'=>'OTHER',
    'SOURCE_ENROLLMENT_ID'=>17,'TARGET_ENROLLMENT_ID'=>20] as $key=>$value) {
    rejectHistory(fn()=>Handoff::assertHistoricalEvent(array_replace($row,[$key=>$value]),18,19,$sealed));
}
foreach(['mode'=>'OTHER','invoice_scope'=>'OTHER','fiscal_documents'=>array_replace($sealed,['documents_sha256'=>str_repeat('f',64)])] as $key=>$value) {
    $changed=array_replace($decision,[$key=>$value]);
    rejectHistory(fn()=>Handoff::assertHistoricalEvent(array_replace($row,['DECISION_JSON'=>json_encode($changed,JSON_THROW_ON_ERROR)]),18,19,$sealed));
}
echo "PASS historical complete UC071 seal, exact F1/rectification holder and amount, status isolation and unchanged ALTA digest\n";

// Exercise the actual locked fiscal reader with strict SQL fixtures. The
// genuine UC074 fingerprint class and repository are used, not mocks of
// the decision logic. Every SQL operation must be an expected read.
final class HistoryStatement extends PDOStatement {
    public function __construct(private array $rows,private array $expected){}
    public function execute(?array $params=null):bool {
        if(($params??[])!==$this->expected)throw new LogicException('Historical query parameters changed');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchColumn(int $column=0):mixed{return array_values($this->rows[0]??[])[$column]??false;}
}
final class HistoryPdo extends PDO {
    public string $dbName='sif_dev';
    public bool $transaction=true;
    public array $source;
    public array $rect;
    public array $record;
    public array $classification;
    public array $terminal;
    public array $op;
    public array $links;
    public array $inverse;
    public array $nextLinks=[];
    public function __construct(array $source,array $rect){
        $this->source=$source;
        $this->rect=$rect;
        $s=$source['UUID_FACTURA'];$r=$rect['UUID_FACTURA'];
        $this->links=[['UUID_FACTURA_RECTIFICATIVA'=>$r,'MODE_RECTIFICACIO'=>'DIFERENCIES']];
        $this->inverse=[['UUID_FACTURA_RECTIFICADA'=>$s]];
        $this->record=['FISCAL_ORDER'=>$source['ISSUE_ORDER'],'TIPUS_REGISTRE'=>'ALTA',
            'HASH_FACT'=>$source['snapshot_hash'],'PAYLOAD_JSON'=>'{"fixture":"immutable"}'];
        $fingerprint=(new Prisma\Sif\Service\FiscalCorrectionSourceFingerprint())->calculate($source,$this->record);
        $correction=str_repeat('e',64);
        $c=uuidHistory(31);$t=uuidHistory(32);$o=uuidHistory(33);
        $decision=['decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'FIXTURE',
            'invoice_type'=>$rect['TIPUS_FACTURA'],'rectification_mode'=>'DIFERENCIES'];
        $this->classification=['UUID_EVENT'=>$c,'ACTION'=>'FISCAL_CORRECTION_CLASSIFIED','RESULT'=>'SUCCEEDED',
            'RESOURCE_TYPE'=>'FACTURA','RESOURCE_ID'=>$s,'SOURCE_ENVIRONMENT'=>'DEV','REASON_CODE'=>'FIXTURE',
            'CORRELATION_ID'=>'test-correlation','CHANGESET_JSON'=>json_encode(['classification'=>$decision,
                'correction_fingerprint'=>$correction,'source_fingerprint'=>$fingerprint],JSON_THROW_ON_ERROR)];
        $this->terminal=['UUID_EVENT'=>$t,'ACTION'=>'RECTIFICATION_CONFIRM','RESULT'=>'SUCCEEDED','RESOURCE_TYPE'=>'FACTURA',
            'RESOURCE_ID'=>$r,'SOURCE_ENVIRONMENT'=>'DEV','REASON_CODE'=>'FIXTURE','CORRELATION_ID'=>'test-correlation',
            'CHANGESET_JSON'=>json_encode(['classification'=>$decision+['decision_event_uuid'=>$c,
                'correction_fingerprint'=>$correction,'source_fingerprint'=>$fingerprint,'source_fingerprints'=>[$s=>$fingerprint]]],JSON_THROW_ON_ERROR)];
        $this->op=['UUID_OPERATIONAL_EVENT'=>$o,'OPERATION_TYPE'=>'RECTIFICATION','UUID_FACTURA'=>$r,'REASON_CODE'=>'FIXTURE',
            'STATUS'=>'COMMITTED','CORRELATION_ID'=>'test-correlation','AFTER_SNAPSHOT_JSON'=>json_encode([
                'uuid_factura_rectificada'=>$s,'uuid_factura_rectificativa'=>$r,'mode'=>'DIFERENCIES','total'=>$rect['TOTAL']],JSON_THROW_ON_ERROR)];
    }
    public function inTransaction():bool{return $this->transaction;}
    public function getAttribute(int $attribute):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        if($query!=='SELECT DATABASE()')throw new LogicException('Unexpected historical scalar');
        return new HistoryStatement([[$this->dbName]],[]);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $sql=preg_replace('/\s+/',' ',trim($query));
        $s=$this->source['UUID_FACTURA'];$r=$this->rect['UUID_FACTURA'];
        if(str_starts_with($sql,'SELECT f.UUID_FACTURA,f.ESTAT_FACTURA,')){
            // Both the original and the correction use the exact same
            // locked query. Resolve its parameter in a strict statement.
            return new class($this->source,$this->rect) extends PDOStatement {
                private array $rows=[];
                public function __construct(private array $source,private array $rect){}
                public function execute(?array $params=null):bool{
                    $this->rows=match($params){[$this->source['UUID_FACTURA']]=>[$this->source],
                        [$this->rect['UUID_FACTURA']]=>[$this->rect],default=>throw new LogicException('Unexpected fiscal identity')};
                    return true;
                }
                public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
            };
        }
        if($sql==='SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE')
            return new HistoryStatement(array_map(fn($x)=>['UUID_FACTURA_RECTIFICATIVA'=>$x['UUID_FACTURA_RECTIFICATIVA']],$this->links),[$s]);
        if($sql==='SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE')
            return new HistoryStatement($this->links,[$s]);
        if($sql==='SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 2 FOR UPDATE')
            return new HistoryStatement($this->inverse,[$r]);
        if($sql==='SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE')
            return new HistoryStatement($this->nextLinks,[$r]);
        if(str_contains($sql,"ACTION='RECTIFICATION_CONFIRM' AND RESOURCE_TYPE='FACTURA'"))
            return new HistoryStatement([$this->terminal+['evidence_status'=>'SUCCEEDED']],[$r]);
        if(str_contains($sql,"OPERATION_TYPE='RECTIFICATION' AND UUID_FACTURA=? AND CORRELATION_ID=?"))
            return new HistoryStatement([$this->op+['evidence_status'=>'COMMITTED']],[$r,$this->terminal['CORRELATION_ID']]);
        if(str_starts_with($sql,'SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,')){
            return new class($this->classification,$this->terminal) extends PDOStatement {
                private array $rows=[];
                public function __construct(private array $classification,private array $terminal){}
                public function execute(?array $params=null):bool{
                    $this->rows=match($params){[$this->classification['UUID_EVENT']]=>[$this->classification],
                        [$this->terminal['UUID_EVENT']]=>[$this->terminal],default=>throw new LogicException('Unexpected audit identity')};
                    return true;
                }
                public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
            };
        }
        if(str_starts_with($sql,'SELECT UUID_OPERATIONAL_EVENT,OPERATION_TYPE,UUID_FACTURA,'))
            return new HistoryStatement([$this->op],[$this->op['UUID_OPERATIONAL_EVENT']]);
        if($sql==='SELECT * FROM factura WHERE UUID_FACTURA = ? FOR UPDATE')return new HistoryStatement([$this->source],[$s]);
        if($sql==='SELECT * FROM factura_registres WHERE UUID_FACTURA = ? ORDER BY FISCAL_ORDER DESC LIMIT 1 FOR UPDATE')
            return new HistoryStatement([$this->record],[$s]);
        throw new LogicException('Unexpected historical SQL: '.$sql);
    }
}
$fixture=static fn()=>new HistoryPdo($now+['TIPUS_SERIE'=>'A','DATA_EMISSIO'=>'2026-12-30','ISSUE_ORDER'=>20],
    $nextRect+['TIPUS_SERIE'=>'R','DATA_EMISSIO'=>'2026-12-31','ISSUE_ORDER'=>21]);
$oldEnv=getenv('SIF_ENV');putenv('SIF_ENV=development');
$read=static fn(HistoryPdo $db)=>Prisma\Sif\Service\TransitionalCourseChangeFiscalResolution::historicalCorrectionLocked($db,$now['UUID_FACTURA']);
try {
    $proof=$read($fixture());
    equalHistory($nextRect['UUID_FACTURA'],$proof['rectification_invoice_uuid']);
    equalHistory(uuidHistory(31),$proof['classification_event_uuid']);
    $mutations=[
        static fn($db)=>$db->dbName='sif_prod',
        static fn($db)=>$db->transaction=false,
        static fn($db)=>$db->links=[],
        static fn($db)=>$db->links[0]['MODE_RECTIFICACIO']='SUBSTITUCIO',
        static fn($db)=>$db->inverse=[],
        static fn($db)=>$db->nextLinks=[['UUID_FACTURA_RECTIFICATIVA'=>uuidHistory(90)]],
        static fn($db)=>$db->rect['TOTAL']='-84.99',
        static fn($db)=>$db->rect['ISSUE_ORDER']=19,
        static fn($db)=>$db->op['CORRELATION_ID']='different',
        static fn($db)=>$db->record['PAYLOAD_JSON']='{"fixture":"changed"}',
    ];
    foreach($mutations as $mutation){
        $db=$fixture();$mutation($db);
        try {$read($db);}catch(DomainException){continue;}catch(Prisma\Sif\Exception\SifException $e){equalHistory(409,$e->getCode());continue;}
        throw new RuntimeException('Invalid locked historical evidence accepted');
    }
} finally {putenv($oldEnv===false?'SIF_ENV':'SIF_ENV='.$oldEnv);}
echo "PASS strict PDO fixtures for original/future R relation, UC074/005 audits, chronological order and real source fingerprint\n";
