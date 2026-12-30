<?php
declare(strict_types=1);

/** Single-IDPAG read-only DEV report. HTTP entry requires the existing
 * preflight authentication. CLI argument is an IDPAG, not a token. */
if (PHP_SAPI !== 'cli' && !defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED')) {
    http_response_code(404); exit(2);
}
require_once dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\HistoricalFractionDiagnostic;
use Prisma\Sif\Exception\SifException;

$sif=$web=null;$stage='CONFIG';$exit=0;
try {
    $config=require dirname(__DIR__).'/config/sif.php';
    if(($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development')
        throw SifException::forbidden('DEV only');
    $stage='IDPAG';
    $input=PHP_SAPI==='cli'?($argv[1]??null):($_POST['idpag']??null);
    $idpag=HistoricalFractionDiagnostic::idpag($input);
    $stage='CONNECT';
    $sif=ConnectionFactory::make($config);$web=ConnectionFactory::makeLegacy($config);
    // Engine-enforced read-only transaction in addition to the static SELECTs.
    foreach([$sif,$web] as $db) {
        if($db->exec('SET TRANSACTION READ ONLY')===false||!$db->beginTransaction())
            throw SifException::unavailable('Diagnostic read transaction unavailable');
    }
    $stage='READ';
    $answer=['ok'=>true,'report'=>HistoricalFractionDiagnostic::read($sif,$web,$idpag)];
} catch(Throwable $e) {
    $exit=1;
    // Do not return credentials, queries, error strings or private payloads.
    $answer=['ok'=>false,'error'=>'HISTORICAL_FRACTION_DIAGNOSTIC_UNAVAILABLE','stage'=>$stage,
        'code'=>$e instanceof SifException?$e->getCode():503];
} finally {
    foreach([$web,$sif] as $db) if($db instanceof PDO&&$db->inTransaction()) {
        try{if(!$db->rollBack())throw new RuntimeException('Read rollback failed');}
        catch(Throwable){$answer=['ok'=>false,'error'=>'READ_TRANSACTION_CLOSE_FAILED'];$exit=1;}
    }
}
echo json_encode($answer,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
if(PHP_SAPI==='cli')exit($exit);
