<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || count($argv)!==4) exit(2);
try {
    $code=$argv[1];
    require $code.'/sif/src/autoload.php';
    $read=static function(array $ref) use($code): array {
        $raw=Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard::readBytes($ref['file'],$code,$code.'/sif/public',16777216);
        if (!hash_equals($ref['sha256'],hash('sha256',$raw))) throw new RuntimeException('SOURCE_CONTROL_CHANGED');
        return json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    };
    $controls=$read(['file'=>$argv[2],'sha256'=>$argv[3]]);
    $documentary=$read($controls['documentary33_control']);
    $sources=Prisma\Sif\Service\WebInvoiceHistoricalPlanPreparation::readSources(
        $documentary['source']['file'],$documentary['source']['sha256'],$documentary['handoff_zip']['file']);
    if (count($sources['cases'])!==33) throw new RuntimeException('DOCUMENTARY_SOURCE_SCOPE_CHANGED');
    echo json_encode(['status'=>'CANONICAL_DOCUMENTARY33_SOURCES_VERIFIED','cases'=>33,
        'database_connections'=>0,'SQL_executed'=>false,'ready_for_cutover'=>false],JSON_THROW_ON_ERROR),"\n";
} catch (Throwable) {
    echo "{\"status\":\"SOURCE_REVIEW_REQUIRED\",\"database_connections\":0}\n";
    exit(2);
}
