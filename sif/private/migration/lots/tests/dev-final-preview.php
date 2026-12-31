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
    DevMigrationWebScope::assertWriteShape(DevMigrationWebScope::catalog($map),$C::SQL,['DNI','ES','2025-01-03 12:00:00','17']);
    $C::save($root.'/status.json',['status'=>'RUNNING','go'=>'NO_GO']);
    pYes(json_decode(file_get_contents($root.'/status.json'),true)['go']==='NO_GO');
    $bad=$ref;$bad['document_job']['sha256']=str_repeat('f',64);
    pReject(fn()=>$C::firstJob($root,$root.'/evidence',$p,$bad),'PREPARATION_HASH');
    // Live data contract in a fake SELECT-only PDO, no real queries or writes.
    $source=new FinalPreviewPDO([[$a]]);
    $target=new FinalPreviewPDO([[$a],[['ID'=>'17']+$before]]);
    [$counts,$args]=$C::rows(['gestio'=>$source,'web_dev'=>$target],['inscripcions'=>$m],$j);
    pYes($counts===['rows'=>1,'empty_or_consistent_before'=>1,'already_classified'=>0]&&$args===['DNI','ES','2025-01-03 12:00:00','17']);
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
