<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || count($argv)!==6) exit(2);
try {
    [$self,$code,$controlsFile,$controlsSha,$projectionFile,$readonlyFile]=$argv;
    require $code.'/sif/src/autoload.php';
    $env=static function(string $name):string {
        $value=getenv($name);
        if (!is_string($value) || $value==='') throw new RuntimeException('TARGET_PROFILE_VALUE_REQUIRED');
        return $value;
    };
    $targets=[
        'sif'=>['database'=>'sif_dev','server_uuid'=>$env('C51_SIF_SERVER_UUID'),
            'dsn'=>$env('SIF_DB_DSN'),'user'=>$env('SIF_DB_USER'),'password'=>$env('SIF_DB_PASSWORD')],
        'web'=>['database'=>'web_dev','server_uuid'=>$env('PRISMA_MIGRATION_WEB_DB_SERVER_UUID'),
            'dsn'=>$env('WEB_BRIDGE_READ_DSN'),'user'=>$env('WEB_BRIDGE_READ_USER'),'password'=>$env('WEB_BRIDGE_READ_PASSWORD')],
    ];
    Prisma\Sif\Service\WebSifInvoiceBridgePlanner::assertHistoricalTargetPair($targets);
    $write=static function(string $path,array $data) use($code):string {
        $parent=dirname($path);
        if (!str_starts_with($path,'/') || realpath($parent)!==$parent || (fileperms($parent)&0077)!==0
            || str_starts_with($path,$code.'/') || is_link($path) || file_exists($path)) throw new RuntimeException('PRIVATE_FRESH_PROFILE_REQUIRED');
        $raw=json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        $f=fopen($path,'xb');if (!$f) throw new RuntimeException('PROFILE_WRITE_FAILED');
        try { if (!chmod($path,0600) || fwrite($f,$raw)!==strlen($raw) || !fflush($f)) throw new RuntimeException('PROFILE_WRITE_FAILED'); }
        finally { fclose($f); }
        return hash('sha256',$raw);
    };
    $projectionSha=$write($projectionFile,['format'=>'PRISMA_WEB_HISTORICAL_TARGETS_V1','mode'=>'controlled-dev','targets'=>$targets]);
    Prisma\Sif\Service\WebInvoiceHistoricalPlanPreparation::readTargetProfile($projectionFile,$projectionSha);
    $readonlySha=$write($readonlyFile,['format'=>'PRISMA_UC011_READONLY_TARGET_PROFILE_V1','mode'=>'controlled-readonly','targets'=>$targets]);
    Prisma\Sif\Service\HistoricalInvoiceGlobalPostflight::readPrivateBindings($controlsFile,$controlsSha,$code,$code.'/sif/public')
        ->withTargetProfile($readonlyFile,$readonlySha,'CONTROLLED_DEV_READ_ONLY');
    echo json_encode(['status'=>'CANONICAL_TARGET_PROFILES_PREPARED','projection_profile_sha256'=>$projectionSha,
        'readonly_profile_sha256'=>$readonlySha,'database_connections'=>0,'target_verified'=>false],JSON_THROW_ON_ERROR),"\n";
} catch (Throwable $e) {
    echo json_encode(['status'=>'PROFILE_REVIEW_REQUIRED','reason'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():get_class($e),
        'database_connections'=>0,'target_verified'=>false],JSON_THROW_ON_ERROR),"\n";
    exit(2);
}
