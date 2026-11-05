<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
$options=[];
foreach(array_slice($argv,1)as $arg){
    if(preg_match('/^--(bindings-file|bindings-sha256|profile-file|profile-sha256|inspect|output-file)=(.+)$/D',$arg,$m)!==1||isset($options[$m[1]])){fwrite(STDERR,"UC011_GLOBAL_UNSUPPORTED_OR_DUPLICATE_ARGUMENT\n");exit(2);}
    $options[$m[1]]=$m[2];
}
if(!isset($options['bindings-file'],$options['bindings-sha256'])){fwrite(STDERR,"UC011_GLOBAL_PRIVATE_SOURCE_BINDINGS_REQUIRED\n");exit(2);}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\HistoricalInvoiceGlobalPostflight;

function assertPrivateGlobalOutput(string $path): void
{
    $parent=dirname($path);$checkout=realpath(dirname(__DIR__,2));$public=realpath(dirname(__DIR__).'/public');
    if($path===''||$path[0]!=='/'||realpath($parent)!==$parent||!is_dir($parent)||(fileperms($parent)&0077)!==0
        ||preg_match('/^[A-Za-z0-9_.-]+$/D',basename($path))!==1||file_exists($path)||is_link($path))throw new RuntimeException('Private fresh output required');
    foreach([$checkout,$public]as $boundary)if(is_string($boundary)&&($parent===$boundary||str_starts_with($parent,$boundary.'/')))throw new RuntimeException('Private output outside checkout required');
}
function privateGlobalOutput(string $path,array $result): string
{
    assertPrivateGlobalOutput($path);
    $bytes=json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $f=fopen($path,'xb');if(!is_resource($f))throw new RuntimeException('Private output unavailable');
    try{if(!chmod($path,0600)||fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RuntimeException('Private output not durable');}finally{fclose($f);}
    return hash('sha256',$bytes);
}

try{
    $checkout=dirname(__DIR__,2);$public=dirname(__DIR__).'/public';
    $inspection=HistoricalInvoiceGlobalPostflight::readPrivateBindings($options['bindings-file'],$options['bindings-sha256'],$checkout,$public);
    if(!isset($options['inspect'])){
        $result=$inspection->preparationSummary();if(isset($options['output-file']))$result['report_sha256']=privateGlobalOutput($options['output-file'],$result);
        echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;exit(0);
    }
    if(!isset($options['profile-file'],$options['profile-sha256'],$options['output-file']))throw new RuntimeException('Explicit profile and private report required');
    assertPrivateGlobalOutput($options['output-file']);
    $inspection=$inspection->withTargetProfile($options['profile-file'],$options['profile-sha256'],$options['inspect']);
    $target=$inspection->target();
    // No config load, SET NAMES, transaction, writer, or implicit connection.
    // The already verified DSN supplies charset=utf8mb4.
    $sif=new PDO($target['dsn'],$target['user'],$target['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $result=$inspection->inspect($sif);$sha=privateGlobalOutput($options['output-file'],$result);
    echo json_encode(['status'=>$result['status'],'source_rows'=>$result['source_rows'],'target_claims'=>$result['target_claims'],
        'missing'=>$result['missing_count'],'extra'=>$result['extra_count'],'new_material_qualified'=>$result['new_material_qualified'],
        'report_sha256'=>$sha,'database_writes'=>false,'ready_for_cutover'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
    exit($result['status']==='QUALIFIED_SIF_SOURCE_AND_NEW_MATERIAL_SCOPE'?0:3);
}catch(Throwable){
    echo json_encode(['status'=>'REVIEW_REQUIRED','error_code'=>'UC011_GLOBAL_READONLY_POSTFLIGHT_REJECTED','database_writes'=>false,'ready_for_cutover'=>false],JSON_THROW_ON_ERROR),PHP_EOL;exit(1);
}
