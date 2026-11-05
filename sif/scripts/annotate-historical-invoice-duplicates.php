<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Service\HistoricalInvoiceDuplicateAnnotationPolicy as Policy;
use Prisma\Sif\Service\HistoricalInvoiceDuplicateAnnotationService;
use Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard;

require dirname(__DIR__).'/src/autoload.php';

if(PHP_SAPI!=='cli') { http_response_code(404);exit(1); }
$connected=false;
try {
    $options=[];
    foreach(array_slice($argv,1) as $arg) {
        Policy::need(preg_match('/^--(mode|artifact-file|artifact-sha256|expected-server-uuid|confirm)=(.+)$/D',$arg,$m)===1
            &&!isset($options[$m[1]]),'HISTORICAL_ANNULMENT_EXPLICIT_ARGUMENTS_REQUIRED');$options[$m[1]]=$m[2];
    }
    foreach(['mode','artifact-file','artifact-sha256'] as $name)Policy::need(isset($options[$name]),'HISTORICAL_ANNULMENT_ARGUMENT_REQUIRED');
    Policy::need(in_array($options['mode'],['qualify-artifact','dry-run','apply'],true),'HISTORICAL_ANNULMENT_MODE_REQUIRED');
    $bytes=HistoricalInvoicePrivateInputGuard::readBytes($options['artifact-file'],dirname(__DIR__,2),dirname(__DIR__).'/public',2097152);
    $policy=Policy::fromJson($bytes,$options['artifact-sha256']);
    if($options['mode']==='qualify-artifact') {
        Policy::need(count($options)===3,'HISTORICAL_ANNULMENT_QUALIFICATION_ARGUMENTS_CHANGED');
        echo json_encode(['status'=>'QUALIFIED_SOURCE_ONLY','groups'=>4,'annotated_documents'=>9,
            'historical_documents_imported_by_this_tool'=>0,'database_connections'=>0,'application_allowed'=>false],JSON_THROW_ON_ERROR),"\n";exit(0);
    }
    Policy::need(isset($options['expected-server-uuid'])&&HistoricalInvoiceDuplicateAnnotationService::uuid($options['expected-server-uuid']),
        'HISTORICAL_ANNULMENT_EXPECTED_SERVER_UUID_REQUIRED');
    if($options['mode']==='apply')Policy::need(($options['confirm']??null)==='ANNOTATE_REVIEWED_HISTORICAL_ANNULMENTS_TO_SIF_DEV',
        'HISTORICAL_ANNULMENT_EXPLICIT_APPLY_CONFIRMATION_REQUIRED');
    else Policy::need(!isset($options['confirm']),'HISTORICAL_ANNULMENT_DRY_RUN_CONFIRMATION_UNEXPECTED');
    $config=require dirname(__DIR__).'/config/sif.php';
    Policy::need(in_array(strtolower((string)($config['env']??'')),['dev','development'],true)
        &&preg_match('/(?:^|;)dbname=sif_dev(?:;|$)/D',(string)($config['db']['dsn']??''))===1,
        'HISTORICAL_ANNULMENT_CONTROLLED_DEV_REQUIRED');
    $db=ConnectionFactory::make($config);$connected=true;
    $identity=HistoricalInvoiceDuplicateAnnotationService::rows($db,'SELECT DATABASE() AS selected_schema,@@server_uuid AS server_uuid',[]);
    Policy::need($identity===[['selected_schema'=>'sif_dev','server_uuid'=>$options['expected-server-uuid']]],
        'HISTORICAL_ANNULMENT_ACTUAL_TARGET_CHANGED');
    $service=new HistoricalInvoiceDuplicateAnnotationService(new TransactionRunner($db));
    $context=['request_id'=>'UC011-HISTORICAL-ANNULMENT-'.bin2hex(random_bytes(16)),
        'correlation_id'=>'UC011-HISTORICAL-ANNULMENT-'.bin2hex(random_bytes(16)),
        'source_environment'=>'DEV','actor_id'=>'reviewed-historical-migration'];
    $result=$options['mode']==='apply'?$service->annotate($policy,$context):$service->plan($policy,$context);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";
} catch(Throwable $error) {
    $code=$error->getMessage();if(preg_match('/^[A-Z0-9_]{3,100}$/D',$code)!==1)$code='HISTORICAL_ANNULMENT_REJECTED';
    fwrite(STDERR,json_encode(['status'=>'REVIEW','code'=>$code,'database_connections'=>$connected?1:0,
        'historical_documents_imported_by_this_tool'=>0,'automatic_repair'=>false],JSON_THROW_ON_ERROR)."\n");exit(2);
}
