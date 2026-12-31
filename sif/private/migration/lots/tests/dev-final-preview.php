<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/dev-completion-review-cron.php';
require_once dirname(__DIR__,2).'/incremental-dev/panell/runner.php';
require_once dirname(__DIR__).'/dev-final-preview-cron.php';
function pYes(bool $ok):void{if(!$ok)throw new RuntimeException('preview contract');}
function pReject(callable $f,string $code):void{
    try{$f();throw new LogicException('not rejected');}catch(DomainException $e){pYes($e->getMessage()===$code);}
}
final class FinalPreviewStatement extends PDOStatement{
    function __construct(private array $data){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
    public function closeCursor():bool{return true;}
}
final class FinalPreviewPDO extends PDO{
    function __construct(private array $data){}
    public function inTransaction():bool{return true;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        pYes(str_starts_with($sql,'SELECT ')&&count($this->data)>0);
        return new FinalPreviewStatement(array_shift($this->data));
    }
}

// Exact reproduction of errno 1792 at native prepare while session is READ ONLY.
// This fake permits only the reader setup and exact EXPLAIN; any DML fails.
final class PreviewExplainStatement extends PDOStatement{
    function __construct(private array $data,private ?array $expected=null){}
    public function execute(?array $params=null):bool{if($this->expected!==null)pYes($params===$this->expected);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
    public function fetchColumn(int $column=0):mixed{return $this->data[0][$column]??false;}
    public function closeCursor():bool{return true;}
}
final class PreviewExplainPDO extends PDO{
    const IDENTITY=[['host'=>'host','port'=>'3306','db'=>'web_dev','account'=>'web@host']];
    public bool $readOnly=true;
    public array $commands=[];
    function __construct(private bool $deny=false,private bool $transaction=false){}
    public function inTransaction():bool{return $this->transaction;}
    public function setAttribute(int $attribute,mixed $value):bool{pYes($attribute===PDO::ATTR_STRINGIFY_FETCHES&&$value===true);return true;}
    public function exec(string $statement):int|false{
        $this->commands[]=$statement;
        if($statement==='SET SESSION TRANSACTION READ ONLY')$this->readOnly=true;
        elseif($statement==='SET SESSION TRANSACTION READ WRITE')$this->readOnly=false;
        else pYes(in_array($statement,['SET NAMES utf8mb4','SET SESSION MAX_EXECUTION_TIME=2500','SET SESSION lock_wait_timeout=2'],true));
        return 0;
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $this->commands[]=$query;
        return new PreviewExplainStatement([[match($query){'SELECT @@session.transaction_read_only'=>$this->readOnly?'1':'0','SELECT DATABASE()'=>'web_dev',default=>throw new LogicException('unexpected query')}]]);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        $this->commands[]=$sql;
        if($sql==='SELECT @@hostname AS host,@@port AS port,DATABASE() AS db,CURRENT_USER() AS account')return new PreviewExplainStatement(self::IDENTITY);
        pYes($sql==='EXPLAIN '.MigrationDevFinalPreview::SQL);
        if($this->readOnly||$this->deny){$e=new PDOException('fake');$e->errorInfo=$this->readOnly?['25006',1792,'read only']:['42000',1142,'denied'];throw $e;}
        return new PreviewExplainStatement([],['DNI','ES','17']);
    }
}

// Exercise the real write guard with a PDO double; no database DML.
final class PreviewWriteStatement extends PDOStatement{
    function __construct(private mixed $result=false,private int $count=1){}
    public function execute(?array $params=null):bool{return true;}
    public function rowCount():int{return $this->count;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->result;}
    public function fetchColumn(int $column=0):mixed{return $this->result;}
    public function closeCursor():bool{return true;}
}
final class PreviewWritePDO extends PDO{
    public array $commands=[];
    public bool $emulated=false;
    public array $modes=[];
    function __construct(private mixed $warning=false,private int $count=1,private bool $diagnosticFails=false){}
    public function inTransaction():bool{return true;}
    public function getAttribute(int $attribute):mixed{
        pYes($attribute===PDO::ATTR_EMULATE_PREPARES);return $this->emulated;
    }
    public function setAttribute(int $attribute,mixed $value):bool{
        pYes($attribute===PDO::ATTR_EMULATE_PREPARES&&is_bool($value));
        $this->modes[]=$value;$this->emulated=$value;return true;
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        pYes(!$this->emulated);
        $this->commands[]=$sql;return new PreviewWriteStatement(false,$this->count);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $this->commands[]=$query;
        if($query==='SHOW WARNINGS'){
            if($this->diagnosticFails)return false;
            // Reproduce the native COM_STMT_PREPARE 1295 contaminating
            // diagnostics before PDO falls back to the text protocol.
            return new PreviewWriteStatement($this->emulated?$this->warning:['Error',1295,'unsupported prepared statement']);
        }
        return new PreviewWriteStatement(match($query){
            'SELECT DATABASE()'=>'web_dev','SELECT 1'=>1,
            default=>throw new LogicException('unexpected query')
        });
    }
}
$C=MigrationDevFinalPreview::class;
$m=['pk'=>['ID'],'cols'=>['ID','DNI','antibug'],'dest'=>'web_dev'];
$a=['ID'=>'17','DNI'=>'12345678Z','antibug'=>'2025-01-03 12:00:00'];$before=['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>''];
$doc=['key'=>['17'],'source_hash'=>MigrationDevCompletion::digest($a,$m),'before'=>$before,'after'=>['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES']];
$root=sys_get_temp_dir().'/preview-'.bin2hex(random_bytes(6));mkdir($root,0700);mkdir($root.'/evidence',0700);
try{
    $batch=['file'=>'batch-0000000.json','sha256'=>str_repeat('a',64),'table'=>'inscripcions','rows'=>1];
    $proof=['format'=>'DEV_CHECKSUM_DOCUMENT_FIELDS_V1','rule'=>'DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14','batch'=>$batch,'documents'=>[$doc],'apply_authorized'=>false];
    $bytes=json_encode($proof,JSON_THROW_ON_ERROR);$hash=hash('sha256',$bytes);file_put_contents($root.'/evidence/'.$hash,$bytes);
    $j=['kind'=>'DOC_FIELDS','clock'=>'UTC','documents'=>[$doc],'proof'=>$hash];$j['id']=MigrationDevCompletion::hash($j);
    $bytes=json_encode($j,JSON_THROW_ON_ERROR);$name='document-job-0000000.json';file_put_contents($root.'/'.$name,$bytes);
    $ref=$batch+['document_job'=>['file'=>$name,'sha256'=>hash('sha256',$bytes),'rows'=>1]];
    $line=$bytes."\n";$planSHA=hash('sha256',$line);$p=['file'=>'document-plan-'.$planSHA.'.jsonl','sha256'=>$planSHA,'jobs'=>1,'rows'=>1,'status'=>'PREVIEW_AND_PERMIT_REQUIRED','approved_apply'=>false];file_put_contents($root.'/'.$p['file'],$line);
    $binding=str_repeat('b',64);$manifest=MigrationDevCompletion::hash([$binding,[$ref]]);
    $r=['format'=>'DEV_FINAL_BATCH_PROPOSALS_V1','status'=>'FINISHED','go'=>'NO_GO','scope'=>['inscripcions','factures'],'binding'=>$binding,'source_manifest'=>str_repeat('c',64),'batch_manifest'=>$manifest,'pages'=>[$ref],'pages_processed'=>1,'pages_total'=>1,'document_plan'=>$p];
    $sealed=['format'=>$r['format'],'binding'=>$binding,'manifest'=>$manifest,'pages'=>[$ref],'approved'=>false,'go'=>'NO_GO'];
    pYes($C::finalMetadata($r,$sealed)===[$p,$ref]&&$C::firstJob($root,$root.'/evidence',$p,$ref)===$j);
    pReject(fn()=>$C::finalMetadata(array_replace($r,['status'=>'IN_PROGRESS']),$sealed),'PREVIEW_FINAL_REQUIRED');
    pReject(fn()=>$C::finalMetadata($r,array_replace($sealed,['manifest'=>str_repeat('d',64)])),'PREVIEW_MANIFEST');
    pReject(fn()=>$C::finalMetadata(array_replace($r,['document_plan'=>array_replace($p,['rows'=>2])]),$sealed),'PREVIEW_PLAN_COUNT');
    $engine=$C::executorPreviewConfig('/htdocs',$root,$root.'/evidence',$p,['web_dev'=>'w','gestio_dev'=>'g','sif_dev'=>'s'],[],[]);
    pYes($engine['start']===1&&$engine['limit']===1&&$engine['apply_digest']===null&&$engine['sha256']===$planSHA);
    $map=json_decode(file_get_contents(dirname(__DIR__,2).'/incremental-dev/panell/mapa.json'),true,64,JSON_THROW_ON_ERROR);
    DevMigrationWebScope::assertWriteShape(DevMigrationWebScope::catalog($map),$C::SQL,['DNI','ES','17']);
    $catalog=DevMigrationWebScope::catalog($map);
    pReject(fn()=>DevMigrationWebScope::assertWriteShape($catalog,str_replace('`antibug`=`antibug`','`antibug`=?',$C::SQL),['DNI','ES','2025-01-03 12:00:00','17']),'WEB_SCOPE_SQL');
    pReject(fn()=>DevMigrationWebScope::assertWriteShape($catalog,$C::SQL,['DNI','ES','0']),'WEB_SCOPE_SQL');
    $badCatalog=$catalog;unset($badCatalog['inscripcions']);
    pReject(fn()=>DevMigrationWebScope::assertWriteShape($badCatalog,$C::SQL,['DNI','ES','17']),'WEB_SCOPE_SQL');
    $env=getenv('SIF_ENV');putenv('SIF_ENV=development');
    try{
        $writer=new PreviewWritePDO();
        DevMigrationWebScope::registerWriter($writer,$map);
        execRow($writer,$C::SQL,['DNI','ES','17']);
        execRow($writer,$C::SQL,['NIE','ES','18']);
        pYes($writer->commands===['SELECT DATABASE()','EXPLAIN '.$C::SQL,'SELECT 1',$C::SQL,'SHOW WARNINGS',$C::SQL,'SHOW WARNINGS']);
        pYes($writer->modes===[true,false,true,false]&&!$writer->emulated);
        $probe1295=new PreviewWritePDO();
        pYes($probe1295->query('SHOW WARNINGS')->fetch(PDO::FETCH_NUM)[1]===1295);
        pYes(migrationLastWriteWarning($probe1295)===false&&!$probe1295->emulated);
        // A genuine database 1295 is NOT ignored if still returned through text mode.
        $writer=new PreviewWritePDO(['Error',1295,'genuine error']);
        pReject(fn()=>execRow($writer,$C::SQL,['DNI','ES','17']),'SQL_WARNING_DOC_FIELDS_UPDATE_ERROR_1295');
        pYes(!$writer->emulated&&$writer->modes===[true,false]);
        $writer=new PreviewWritePDO(false,1,true);
        pReject(fn()=>execRow($writer,$C::SQL,['DNI','ES','17']),'SQL_WARNING_UNAVAILABLE');
        pYes(!$writer->emulated&&$writer->modes===[true,false]);
        $writer=new PreviewWritePDO();$writer->emulated=true;
        pYes(migrationLastWriteWarning($writer)===false&&$writer->emulated&&$writer->modes===[]);
        echo "PDO NATIVE SHOW WARNINGS 1295 REGRESSION PASS\n";
        $writer=new PreviewWritePDO(['Warning',1292,'private data must not be exposed']);
        DevMigrationWebScope::registerWriter($writer,$map);
        pReject(fn()=>execRow($writer,$C::SQL,['DNI','ES','17']),'SQL_WARNING_DOC_FIELDS_UPDATE_WARNING_1292');
        pYes(!$writer->emulated&&$writer->modes===[true,false]);
        $ledger='INSERT INTO `prisma_migration_v3` (`job_key`) VALUES (?)';
        $writer=new PreviewWritePDO(['Note',1003,'private rewritten statement']);
        DevMigrationWebScope::registerWriter($writer,$map);
        pReject(fn()=>execRow($writer,$ledger,['private']),'SQL_WARNING_MIGRATION_LEDGER_INSERT_NOTE_1003');
        pReject(fn()=>execRow(new PreviewWritePDO(false,0),$C::SQL,['DNI','ES','17']),'WRITE_COUNT');
    }finally{putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);}
    echo "WRITE WARNING ISOLATION AND REDACTION CONTRACT PASS\n";
    $pin=hash('sha256',json_encode(PreviewExplainPDO::IDENTITY,JSON_THROW_ON_ERROR));
    $args=['DNI','ES','17'];$probe=new PreviewExplainPDO();
    try{$probe->prepare('EXPLAIN '.$C::SQL);throw new LogicException('1792 not reproduced');}
    catch(PDOException $e){pYes($e->errorInfo[1]===1792);}
    $probe->commands=[];$C::explain($probe,$map,$args,$pin);
    pYes($probe->readOnly&&array_slice($probe->commands,-3)===['SET SESSION TRANSACTION READ WRITE','EXPLAIN '.$C::SQL,'SET SESSION TRANSACTION READ ONLY']);
    $probe=new PreviewExplainPDO(true);
    try{$C::explain($probe,$map,$args,$pin);throw new LogicException('denial not propagated');}
    catch(PDOException $e){pYes($e->errorInfo[1]===1142&&$probe->readOnly&&end($probe->commands)==='SET SESSION TRANSACTION READ ONLY');}
    $probe=new PreviewExplainPDO();
    pReject(fn()=>$C::explain($probe,$map,$args,str_repeat('0',64)),'PREVIEW_PIN_CHANGED');
    pYes($probe->readOnly&&!in_array('SET SESSION TRANSACTION READ WRITE',$probe->commands,true));
    $probe=new PreviewExplainPDO(false,true);
    pReject(fn()=>$C::explain($probe,$map,$args,$pin),'PREVIEW_EXPLAIN_TRANSACTION');pYes($probe->commands===[]);
    $probe=new PreviewExplainPDO();
    pReject(fn()=>$C::explain($probe,$map,['PASSPORT','ES','17'],$pin),'WEB_SCOPE_SQL');pYes($probe->commands===[]);
    echo "EXPLAIN READ-ONLY 1792 REGRESSION PASS\n";
    $C::save($root.'/status.json',['status'=>'RUNNING','go'=>'NO_GO']);
    pYes(json_decode(file_get_contents($root.'/status.json'),true)['go']==='NO_GO');
    $bad=$ref;$bad['document_job']['sha256']=str_repeat('f',64);
    pReject(fn()=>$C::firstJob($root,$root.'/evidence',$p,$bad),'PREPARATION_HASH');
    // Live data contract in a fake SELECT-only PDO, no real queries or writes.
    $source=new FinalPreviewPDO([[$a]]);
    $target=new FinalPreviewPDO([[$a],[['ID'=>'17']+$before]]);
    [$counts,$args]=$C::rows(['gestio'=>$source,'web_dev'=>$target],['inscripcions'=>$m],$j);
    pYes($counts===['rows'=>1,'empty_or_consistent_before'=>1,'already_classified'=>0]&&$args===['DNI','ES','17']);
    $source=new FinalPreviewPDO([[array_replace($a,['DNI'=>'98765432M'])]]);
    $target=new FinalPreviewPDO([[$a],[['ID'=>'17']+$before]]);
    pReject(fn()=>$C::rows(['gestio'=>$source,'web_dev'=>$target],['inscripcions'=>$m],$j),'PREVIEW_LIVE_DRIFT');
    $source=new FinalPreviewPDO([[$a]]);
    $target=new FinalPreviewPDO([[$a],[['ID'=>'17','TIPUS_DOCUMENT'=>'NIE','PAIS_EMISSOR_DOCUMENT'=>'ES']]]);
    pReject(fn()=>$C::rows(['gestio'=>$source,'web_dev'=>$target],['inscripcions'=>$m],$j),'PREVIEW_DOCUMENT_DRIFT');
    echo "FIRST PREVIEW CONTRACT PASS\n";
}finally{
    foreach(glob($root.'/evidence/*') as $f)unlink($f);rmdir($root.'/evidence');
    foreach(glob($root.'/*') as $f)unlink($f);rmdir($root);
}
