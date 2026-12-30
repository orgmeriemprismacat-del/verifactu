<?php
declare(strict_types=1);
// htdocs/private/diagnostic-pay-dev.php · PHP CLI sense arguments.
// No inclou local.php ni cap motor de migració. No modifica flags ni dades.
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\FiscalRuntimeFlags;
if (PHP_SAPI !== 'cli' || ($argc ?? 0) !== 1 || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) exit(1);

// Only fixed reason codes, never raw exception messages or grant text.
function payDevDiagnosticReason(Throwable $error): array
{
    $reason = match ($error->getMessage()) {
        'Transitional database privilege boundary not verified' => 'WEB_GRANT_BOUNDARY',
        'Cross-channel fence not qualified; retry original operation' => 'FENCE_NOT_QUALIFIED',
        'HISTORICAL_GESTIO_READER_UNAVAILABLE' => 'HISTORY_READER_UNAVAILABLE',
        default => 'UNCLASSIFIED',
    };
    $result = ['reason'=>$reason];
    if ($error instanceof PDOException) {
        $state = $error->errorInfo[0] ?? $error->getCode();
        $errno = $error->errorInfo[1] ?? null;
        if (is_string($state) && preg_match('/^[A-Z0-9]{5}$/D', $state)) $result['sqlstate'] = $state;
        if (is_int($errno) && $errno > 0) {
            $result['mysql_errno'] = $errno;
            $result['reason'] = match ($errno) {
                1044, 1045, 1142, 1143, 1227, 1370 => 'ACCESS_DENIED',
                1049 => 'UNKNOWN_DATABASE',
                1146 => 'TABLE_NOT_FOUND',
                2002, 2003, 2005, 2006, 2013, 2026 => 'TRANSPORT_OR_TLS',
                default => 'MYSQL_ERROR',
            };
        }
    }
    return $result;
}

ini_set('display_errors','0');
umask(0077);
$base=dirname(__DIR__);
$report=['version'=>2,'utc'=>gmdate('c'),'files'=>[],'runtime'=>'PENDING','db'=>array_fill_keys(['sif_dev','web_dev','gestio_dev'],'NOT_CHECKED')];
$path=__DIR__.'/diagnostic-pay-dev.json';
foreach (['public/migracio.php','public/.htaccess','config/sif.php','config/load-runtime-secrets.php','src/autoload.php',
    'private/migration/lots/bootstrap.php','private/migration/lots/local.php','private/migration/lots/local.example.php',
    'private/migration/lots/control.php','private/migration/lots/model.php','private/migration/lots/view.php',
    'private/migration/lots/adapters.php','private/migration/incremental-dev/panell/local.example.php'] as $name){
    $p=$base.'/'.$name;
    $report['files'][$name]=!is_file($p)?'MISSING':(is_readable($p)?'OK':'UNREADABLE');
}
$report['alternate_files']=[];
foreach ([
    'sif/public/migracio.php','public/public/migracio.php','private/migration/lots/migracio.php',
    'private/migration/local.php','private/migration/lots/local.php.php',
    'private/migration/lots/local.php.txt','private/migration/lots/lots/local.php',
    'sif/private/migration/lots/local.php','private/local.php','public/local.php',
    'public/private/migration/lots/local.php',
] as $candidate) {
    if (is_file($base.'/'.$candidate)) $report['alternate_files'][]=$candidate;
}
$rules=(string)@file_get_contents($base.'/public/.htaccess');
$allow=preg_match('/^\h*'.preg_quote('RewriteRule ^migracio\.php$ - [END]', '/').'\h*\r?$/m',$rules,$match,PREG_OFFSET_CAPTURE)?$match[0][1]:false;
$fallback=preg_match('/^\h*'.preg_quote('RewriteRule ^ pay-web.php [END]', '/').'\h*\r?$/m',$rules,$match,PREG_OFFSET_CAPTURE)?$match[0][1]:false;
$report['route_in_file']=$allow!==false&&($fallback===false||$allow<$fallback)?'OK':'REVIEW';
$report['php']=PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
$report['pdo_mysql']=extension_loaded('pdo_mysql');
try{
    $cfg=(static function(string $root):array{
        require_once $root.'/src/autoload.php';
        return require $root.'/config/sif.php';
    })($base);
    if(getenv('SIF_ENV')!=='development'||($cfg['env']??'')!=='development'){
        $report['runtime']='NOT_DEV';
    }elseif(FiscalRuntimeFlags::aeatEnabled()||FiscalRuntimeFlags::qrEnabled()||getenv('SIF_AEAT_PRODUCTION_ENABLED')==='1'){
        $report['runtime']='TRANSITIONAL_CHECK_FAILED';
    }else{
        $report['runtime']='DEV_TRANSITIONAL';
        foreach(['sif_dev'=>['SIF_DB_','make','factura'],'web_dev'=>['SIF_LEGACY_DB_','makeLegacy','inscripcions'],
            'gestio_dev'=>['SIF_LEGACY_HISTORY_DB_','makeLegacyHistory','factures']] as $db=>[$prefix,$method,$table]){
            $missing=[];
            foreach(['DSN','USER','PASSWORD'] as $suffix)if((string)getenv($prefix.$suffix)==='')$missing[]=$suffix;
            if($missing){$report['db'][$db]='MISSING_'.implode('_',$missing);continue;}
            $dsn=(string)getenv($prefix.'DSN');
            preg_match_all('/(?:^|;)\s*dbname\s*=\s*([^;]*)/i',substr($dsn,6),$matches);
            if(!str_starts_with($dsn,'mysql:')||$matches[1]!==[$db]){$report['db'][$db]='DSN_MISMATCH';continue;}
            $stage='CONNECTION_OR_POLICY';
            $report['db_details'][$db]=['factory'=>$method];
            try{
                $pdo=ConnectionFactory::$method($cfg);
                $stage='SCHEMA';
                if($pdo->query('SELECT DATABASE()')->fetchColumn()!==$db)throw new RuntimeException('Unexpected database');
                $stage='READ';
                $pdo->query('SELECT 1 FROM `'.$table.'` LIMIT 1')->closeCursor();
                $report['db'][$db]='OK';
                $report['db_details'][$db]['connection']='OPEN_AND_READ_VERIFIED';
            }catch(Throwable $e){
                $report['db'][$db]=$stage.'_FAILED';
                $detail=payDevDiagnosticReason($e);
                $report['db_details'][$db]+=$detail;
                // Both these policy exceptions occur after makeFromConfig has connected.
                // This does not certify the grant boundary or the right to migrate.
                if ($db==='web_dev' && !isset($cfg['shared_dev_owner']) && $stage==='CONNECTION_OR_POLICY' &&
                    in_array($detail['reason'],['WEB_GRANT_BOUNDARY','FENCE_NOT_QUALIFIED'],true)) {
                    $report['db_details'][$db]['connection']='OPEN_POLICY_REJECTED';
                } elseif ($stage==='READ') {
                    $report['db_details'][$db]['connection']='OPEN_SCHEMA_VERIFIED';
                } else {
                    $report['db_details'][$db]['connection']='NOT_VERIFIED';
                }
            }finally{unset($pdo);}
        }
    }
}catch(Throwable $e){$report['runtime']='CONFIG_OR_BOOTSTRAP_FAILED';$report['runtime_detail']=payDevDiagnosticReason($e);}
$json=json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
$tmp=tempnam(__DIR__,'pay-check-');
if(!$tmp)exit(2);
if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path)){@unlink($tmp);exit(2);}
echo $json;
