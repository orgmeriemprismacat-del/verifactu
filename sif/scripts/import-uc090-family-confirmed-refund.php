<?php

declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\LateDiscountFamilyRefundAttestationImporter;
use Prisma\Sif\Service\LateDiscountExternalRefundAttestation;

try{
    require dirname(__DIR__).'/config/load-runtime-secrets.php';
    if(getenv('SIF_ENV')!=='development'
        ||getenv('SIF_UC090_FAMILY_REFUND_IMPORT_DEV_ENABLED')!=='1'){
        throw new LogicException('UC090 family refund import disabled.');
    }
    $args=array_slice($argv,1);
    if(count($args)!==1
        ||preg_match('/^--file=([A-Za-z0-9_-]{8,100}\.json)$/D',$args[0],$m)!==1){
        throw new InvalidArgumentException('UC090 expected one allowlisted bank file.');
    }
    $root=getenv('SIF_UC090_REFUND_IMPORT_DIRECTORY');
    $directory=is_string($root)?realpath($root):false;
    $public=realpath(dirname(__DIR__).'/public');
    if(!is_string($directory)||$directory==='/'||!is_dir($directory)
        ||($public!==false&&($directory===$public||str_starts_with($directory,$public.'/')))){
        throw new LogicException('UC090 bank evidence cannot reside below DocumentRoot.');
    }
    $file=$directory.'/'.$m[1];
    if(is_link($file)||!is_file($file)||!is_readable($file)
        ||realpath($file)!==$file||filesize($file)>10240){
        throw new LogicException('UC090 external evidence missing.');
    }
    $raw=file_get_contents($file);
    if(!is_string($raw)||strlen($raw)>10240)throw new LogicException('UC090 evidence too large.');
    $data=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
    if(!is_array($data)||array_keys($data)!==['evidence','external_signature']
        ||!is_array($data['evidence'])||!is_string($data['external_signature'])){
        throw new InvalidArgumentException('UC090 signed evidence envelope invalid.');
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    $result=(new LateDiscountFamilyRefundAttestationImporter())->import(
        $db,$data['evidence'],$data['external_signature'],
        LateDiscountExternalRefundAttestation::configuration(),
        (string)(getenv('SIF_UC090_REFUND_IMPORT_ACTOR')?:''));
    echo json_encode(['ok'=>true,'case_id'=>$result['case_id'],
        'evidence_id'=>$result['evidence_id'],'reused'=>$result['reused'],
        'payment_registered'=>false],JSON_THROW_ON_ERROR)."\n";
}catch(\Throwable){
    fwrite(STDERR,"UC090_FAMILY_REFUND_INDEPENDENT_EVIDENCE_REVIEW_REQUIRED\n");
    exit(1);
}
