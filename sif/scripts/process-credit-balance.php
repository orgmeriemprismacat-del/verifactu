<?php

declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CreditCreationWorkflow;

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (($config['env'] ?? 'local') === 'production') throw SifException::forbidden('Refusing CLI credit creation with SIF_ENV=production');
    $input=[];
    foreach (array_slice($argv,1) as $arg) {
        if (preg_match('/^--([a-z][a-z-]*)(?:=(.*))?$/D',$arg,$matches)!==1) throw SifException::validation('Use named UC029 workflow arguments');
        $key=str_replace('-','_',$matches[1]);
        if (array_key_exists($key,$input)) throw SifException::validation('Duplicate credit argument');
        if (in_array($key,['ownership_confirmed','consent_confirmed'],true)) {
            $input[$key]=!isset($matches[2]) || in_array($matches[2],['1','true'],true);
        } else {
            if (!isset($matches[2])) throw SifException::validation('Credit argument requires a value');
            $input[$key]=$matches[2];
        }
    }
    $actorId=getenv('SIF_CREDIT_CREATION_CLI_ACTOR_ID');
    $roles=array_values(array_filter(array_map('trim',explode(',',getenv('SIF_CREDIT_CREATION_CLI_ROLES')?:''))));
    if (!is_string($actorId) || trim($actorId)==='' || $roles===[]) throw SifException::forbidden('Configured CLI accountant identity and roles required');
    $db=ConnectionFactory::make($config);
    $result=(new CreditCreationWorkflow($db,$config))->run(['actor_id'=>trim($actorId),'roles'=>$roles,
        'request_id'=>(new UuidGenerator())->generate()],$input,'CLI');
    unset($result['payment_audit_changeset']);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    $code=in_array((int)$e->getCode(),[401,403,404,409,422],true)?(int)$e->getCode():503;
    echo json_encode(['ok'=>false,'code'=>$code,'error'=>$code===503?'Credit workflow unavailable; consult the case before retrying':$e->getMessage()],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
    exit(1);
}
