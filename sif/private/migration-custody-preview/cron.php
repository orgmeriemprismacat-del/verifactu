<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$pay=dirname(__DIR__,2);$private=$pay.'/private';$db=[];$lock=null;$tmp=null;
require_once $private.'/migration-master/workflow.php';
require_once __DIR__.'/preview.php';
try{
    $old=$private.'/migration';require_once $old.'/lots/analysis-db.php';require_once $old.'/lots/initial-source.php';
    require_once $private.'/migration-coverage/audit-support.php';
    $cfgFile=__DIR__.'/custody.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfgFile);$cfg=require $cfgFile;MigrationCustodyPreview::config($cfg);
    $base=$private.'/migration-custody-preview-data';
    foreach([$base,$base.'/'.$cfg['run']] as $dir)MigrationCustodyPreview::need(!is_link($dir)&&(is_dir($dir)||mkdir($dir,0700))&&realpath($dir)===$dir&&(fileperms($dir)&0077)===0,'CUSTODY_PRIVATE_DIR');
    $root=$base.'/'.$cfg['run'];$p=$root.'/lock';
    MigrationCustodyPreview::need(!is_link($p)&&(!file_exists($p)||MigrationMasterWorkflow::privateFile($p)),'CUSTODY_LOCK');
    $lock=fopen($p,'c');MigrationCustodyPreview::need(is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB),'CUSTODY_LOCK');
    $report=$root.'/report.json';$prior=MigrationMasterWorkflow::json($report);
    $binding=hash('sha256',json_encode([$cfg,hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/preview.php')],JSON_THROW_ON_ERROR));
    if($prior){MigrationCustodyPreview::need(($prior['value']['binding']??null)===$binding&&($prior['value']['status']??null)==='FINISHED','CUSTODY_NEW_RUN_REQUIRED');echo "CUSTODY_PREVIEW_ALREADY_FINISHED\n";exit(0);}
    $sourceDir=$root.'/originals';
    MigrationCustodyPreview::need(realpath($sourceDir)===$sourceDir&&is_dir($sourceDir)&&(fileperms($sourceDir)&0077)===0,'CUSTODY_ORIGINALS_PRIVATE');
    require_once $pay.'/config/load-runtime-secrets.php';require_once $pay.'/src/autoload.php';
    $file=$old.'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($file);$engine=require $file;$runtime=require $pay.'/config/sif.php';
    MigrationCustodyPreview::need(is_array($engine)&&($engine['sif_root']??null)===$pay&&($engine['pins']['web']['schema']??'web')==='web','CUSTODY_PROD_PINS');
    [$db,$pins]=MigrationCoverageSupport::connect($engine,$runtime,$cfg,'UTC');
    $store=$runtime['documents']['root']??null;$max=(int)($runtime['documents']['max_bytes']??20971520);
    MigrationCustodyPreview::need(is_string($store)&&$store!==''&&$max>=1024&&$max<=20971520,'CUSTODY_STORE');
    $r=MigrationCustodyPreview::assess($cfg,$db,$sourceDir,$store,$max);
    $result=['format'=>MigrationCustodyPreview::FORMAT,'environment'=>'production','run'=>$cfg['run'],'status'=>'FINISHED','binding'=>$binding,'go'=>'NO_GO','database_writes'=>0,
        'apply_authorized'=>false,'production_custody_authorized'=>false,'updated_at'=>gmdate('c')]+$r;
    $tmp=tempnam($root,'custody-');$b=json_encode($result,JSON_THROW_ON_ERROR);
    MigrationCustodyPreview::need(is_string($tmp)&&chmod($tmp,0600)&&file_put_contents($tmp,$b,LOCK_EX)===strlen($b)&&rename($tmp,$report),'CUSTODY_REPORT');
    echo "CUSTODY_PREVIEW_FINISHED\n";$exit=0;
}catch(Throwable $e){$code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage())?$e->getMessage():'CUSTODY_ERROR';error_log('MIGRATION_CUSTODY '.$code);echo $code."\n";$exit=1;}
finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_string($tmp)&&is_file($tmp))unlink($tmp);if(is_resource($lock))fclose($lock);}
exit($exit);
