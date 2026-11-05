<?php
declare(strict_types=1);

// Annotation-only entrypoint. Parse/default-deny before autoload/configuration/PDO.
if(PHP_SAPI!=='cli'){exit(2);}
$options=[];
foreach(array_slice($argv,1)as $arg){
    if(preg_match('/^--(plan-file|plan-sha256|confirm)=(.+)$/D',$arg,$m)!==1||isset($options[$m[1]])){
        fwrite(STDERR,"UC011_LINEAGE_UNSUPPORTED_OR_DUPLICATE_ARGUMENT\n");exit(2);
    }
    $options[$m[1]]=$m[2];
}
if(!isset($options['plan-file'],$options['plan-sha256'])){
    fwrite(STDERR,"UC011_LINEAGE_PRIVATE_REVIEWED_PLAN_REQUIRED\n");exit(2);
}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard;
use Prisma\Sif\Service\HistoricalInvoiceLineageCorrectionPermit;
use Prisma\Sif\Service\HistoricalInvoiceLineageCorrectionService;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Database\ConnectionFactory;

try{
    $file=HistoricalInvoicePrivateInputGuard::resolvedFile($options['plan-file'],dirname(__DIR__,2),dirname(__DIR__).'/public',1048576);
    if((fileperms($file)&0077)!==0)throw new \RuntimeException('Private plan permissions required');
    $bytes=HistoricalInvoicePrivateInputGuard::readBytes($file,dirname(__DIR__,2),dirname(__DIR__).'/public',1048576);
    $permit=HistoricalInvoiceLineageCorrectionPermit::fromJson($bytes,$options['plan-sha256']);
    if(!isset($options['confirm'])){
        echo json_encode(['ok'=>true,'mode'=>'PURE_PLAN_ONLY','reviewed_annotations'=>3,'database_connections'=>0,
            'writer_invoked'=>false,'raw_edge_or_invoice_changes'=>0,'ready_for_application'=>false],JSON_THROW_ON_ERROR),PHP_EOL;exit(0);
    }
    if($options['confirm']!=='ANNOTATE_HISTORICAL_LINEAGE_ONLY_TO_SIF_DEV')throw new \RuntimeException('Explicit annotation confirmation required');
    $config=require dirname(__DIR__).'/config/sif.php';
    if(!in_array(strtolower(trim((string)($config['env']??''))),['dev','development'],true)
        ||preg_match('/(?:^|;)dbname=sif_dev(?:;|$)/D',(string)($config['db']['dsn']??''))!==1){
        throw new \RuntimeException('Only explicit SIF DEV annotation is supported');
    }
    $db=ConnectionFactory::make($config);
    $result=(new HistoricalInvoiceLineageCorrectionService(new TransactionRunner($db),$permit))->annotate();
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;exit(0);
}catch(\Throwable){
    // Never disclose source rows, database details or private file paths.
    echo json_encode(['ok'=>false,'error_code'=>'UC011_LINEAGE_ANNOTATION_REVIEW_REQUIRED','production_authorized'=>false],JSON_THROW_ON_ERROR),PHP_EOL;exit(1);
}
