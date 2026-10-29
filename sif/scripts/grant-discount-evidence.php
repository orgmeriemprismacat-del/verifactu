<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\DiscountEvidenceGrantAdminService;
try{
    $raw=[];
    foreach(array_slice($argv,1) as $item){
        if($item==='--apply'||$item==='--revoke'){
            if(isset($raw[$item]))throw new InvalidArgumentException('Duplicate switch');
            $raw[$item]=true;continue;
        }
        if(!preg_match('/^--(validation|actor|role|action|hours)=(.+)$/D',$item,$m)
            ||isset($raw[$m[1]]))throw new InvalidArgumentException('Invalid grant option');
        $raw[$m[1]]=$m[2];
    }
    foreach(['validation','actor','role','action','hours'] as $key)if(!isset($raw[$key]))throw new InvalidArgumentException('Missing grant parameter');
    if(!ctype_digit($raw['hours']))throw new InvalidArgumentException('Invalid grant hours');
} catch(Throwable){fwrite(STDERR,"Usage: php grant-discount-evidence.php --validation=UUID --actor=ACTOR --role=ROLE --action=READ_EVIDENCE|DECIDE_DISCOUNT|PURGE_EVIDENCE|configured-UC020B-code --hours=1..720 [--revoke] [--apply]\n");exit(64);}
try {
    $env=(string)(getenv('SIF_ENV')?:'');$apply=isset($raw['--apply']);
    if(!in_array($env,['development','test','preproduction'],true)
        ||($apply&&getenv('SIF_UC116_GRANT_ADMIN_ENABLED')!=='1'))
        throw new RuntimeException('UC116 grant operations are disabled.');
    $admin=(string)(getenv('SIF_UC116_GRANT_ADMIN_ACTOR')?:'');
    if($admin==='')throw new RuntimeException('UC116 grant administrator is not configured.');
    $policy=require dirname(__DIR__).'/config/discount-evidence.php';
    // Optional action map for UC020b; still controlled by the same explicitly
    // configured administrator and apply gate. No default staff grants.
    if(str_starts_with($raw['action'],'UC020B_')){
        $byAction=json_decode(getenv('SIF_UC020B_PROJECTION_ROLES_JSON')?:'{}',true,16,JSON_THROW_ON_ERROR);
        $codes=json_decode(getenv('SIF_UC020B_PROJECTION_GRANT_CODES_JSON')?:'{}',true,16,JSON_THROW_ON_ERROR);
        if(!is_array($byAction)||!is_array($codes))throw new RuntimeException('Invalid projection role map.');
        new \Prisma\Sif\Service\SensitiveDiscountProjectionCaseAuthority($byAction,$codes);
        foreach($codes as $action=>$code)$policy['roles_by_action'][$code]=$byAction[$action];
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    $result=(new DiscountEvidenceGrantAdminService())->change($db,$policy['roles_by_action'],
        $admin,$raw['validation'],$raw['actor'],$raw['role'],$raw['action'],(int)$raw['hours'],
        $apply,isset($raw['--revoke']));
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable){fwrite(STDERR,"UC116 grant case/configuration requires review.\n");exit(2);}
