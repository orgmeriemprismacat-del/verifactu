<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\SensitiveDiscountLegacyStateInspector;
$limit=200;
if(count($argv)>2||(isset($argv[1])&&preg_match('/^--limit=([1-9][0-9]{0,2})$/D',$argv[1],$match)!==1)){
    fwrite(STDERR,"Usage: php inspect-uc020b-legacy-projections.php [--limit=1..500]\n");exit(64);
}
if(isset($match[1]))$limit=(int)$match[1];
if($limit>500){fwrite(STDERR,"Inspection limit must be 1..500.\n");exit(64);}
try{
    if(getenv('SIF_ENV')!=='development')throw new RuntimeException('DEV inspection only.');
    $config=require dirname(__DIR__).'/config/sif.php';
    $sif=ConnectionFactory::make($config);$web=ConnectionFactory::makeLegacy($config);
    if($sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')throw new RuntimeException('DEV schemas required.');
    echo json_encode((new SensitiveDiscountLegacyStateInspector())->inspect($sif,$web,$limit),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
}catch(Throwable){fwrite(STDERR,"UC020b legacy inspection configuration or sources unavailable.\n");exit(2);}
