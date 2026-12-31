<?php
declare(strict_types=1);
// This suite is also run with a pre-DOC_FIELDS base.php fixture removed of
// the three new executor helpers. The reader must not depend on them.
require_once dirname(__DIR__).'/dev-final-batches-cron.php';
function readerYes(bool $ok):void{if(!$ok)throw new RuntimeException('reader-only contract');}
$C=MigrationDevFinalBatches::class;
$src=['ID'=>'17','ANY'=>'2025','MES'=>'01','CURS'=>'1','DNI'=>'12345678Z','A_PAGAR'=>'90.00','PAGAMENT'=>'20.00','TIPUS_DESC'=>'0','IDPAG'=>'20','FACTURA_RELACIONADA'=>'30','TIPUS_INSC'=>'I','DATA_INSC'=>'2025-01-03 12:00:00'];
$blank=['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>'','PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null];
$m=['pk'=>['ID'],'cols'=>array_keys($src),'dest'=>'web_dev'];
$cmp=MigrationDevCompletion::compare($src,$src,$m);
$entry=$cmp+['projection'=>['lane'=>'ACTIVE_LEGACY_TERMS_REVIEW','terms'=>'ORIGINAL_PRICE_EVIDENCE_NOT_NECESSARILY_SNAPSHOT']];
$calc=$cmp+['fresh'=>true,'approved'=>false,'calculation'=>['format_hint'=>'DNI_CHECKSUM_HINT','observed_net_cents'=>9000,'observed_paid_cents'=>2000,'observed_difference_cents'=>7000]];
final class FinalReaderStatement extends PDOStatement{
    function __construct(private array $data){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
    public function closeCursor():bool{return true;}
}
final class FinalReaderPDO extends PDO{
    public array $queries=[];
    public function __construct(private array $data){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        readerYes(str_starts_with($query,'SELECT ')&&count($this->data)>0);
        $this->queries[]=$query;return new FinalReaderStatement(array_shift($this->data));
    }
}
$root=sys_get_temp_dir().'/dev-final-reader-'.bin2hex(random_bytes(5));mkdir($root,0700);mkdir($root.'/evidence',0700);
try{
    $source=new FinalReaderPDO([[$src],[]]);
    $target=new FinalReaderPDO([[$src],[['ID'=>'17']+$blank]]);
    $items=$C::page(['gestio'=>$source,'web_dev'=>$target],['inscripcions'=>$m],['direction'=>'source','entries'=>[$entry]],['table'=>'inscripcions','n'=>1],[$calc]);
    readerYes(count($items)===1&&count($source->queries)===2&&count($target->queries)===2);
    $item=$items[0];
    $batch=['file'=>'batch-0000000.json','sha256'=>str_repeat('a',64),'rows'=>1];
    $ref=$C::documentJob([$item],$batch,$root.'/evidence',$root,0);
    $sealed=$C::sealDocumentPlan([['document_job'=>$ref]],$root);
    readerYes($sealed['rows']===1&&$sealed['approved_apply']===false);
    $job=json_decode(trim(file_get_contents($root.'/'.$sealed['file'])),true,64,JSON_THROW_ON_ERROR);
    readerYes($job['documents'][0]['after']===['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES']);
    readerYes($job['documents'][0]['before']===['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>'']);
    $bad=$item;$bad['document']['dev_fill']['TIPUS_DOCUMENT']='NIE';
    try{$C::documentJob([$bad],$batch,$root.'/evidence',$root,1);throw new LogicException('not rejected');}
    catch(DomainException $e){readerYes($e->getMessage()==='FINAL_DOCUMENT_RECALCULATION');}
    foreach(['12345678Z','x1234567l','12345678A','',null] as $v)if(function_exists('migrationDocumentType'))
        readerYes($C::document(['DNI'=>$v],null,null)['prod_values']['TIPUS_DOCUMENT']===migrationDocumentType($v));
    echo 'DEV FINAL READER PASS helpers='.(function_exists('migrationDocumentType')?'present':'absent')."\n";
}finally{
    foreach(glob($root.'/evidence/*') as $f)unlink($f);rmdir($root.'/evidence');
    foreach(glob($root.'/*') as $f)unlink($f);rmdir($root);
}
