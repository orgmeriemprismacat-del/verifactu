<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\GiftEntitlementIssuerService;
use Prisma\Sif\Service\HistoricalGiftEntitlementBackfillService;
use Prisma\Sif\Service\HistoricalGiftEvidenceRecoveryService;
use Prisma\Sif\Service\PrivateDocumentWriter;

if (PHP_SAPI !== 'cli') exit(1);
try {
    $options = [];
    foreach (array_slice($argv,1) as $arg) {
        if (!preg_match('/^--(gift-id|kind|sha256|source-sha256|reviewer|confirm)=(.+)$/D', $arg,$m)
            || array_key_exists($m[1],$options)) throw new InvalidArgumentException();
        $options[$m[1]]=$m[2];
    }
    foreach (['gift-id','kind','sha256','source-sha256','reviewer'] as $required) {
        if (!isset($options[$required])) throw new InvalidArgumentException();
    }
    if (!preg_match('/^[1-9][0-9]{0,9}$/D',$options['gift-id']) || (float)$options['gift-id']>2147483647
        || (isset($options['confirm']) && $options['confirm']!=='IMPORT_REVIEWED_EVIDENCE_ONLY')) {
        throw new InvalidArgumentException();
    }
} catch (Throwable) {
    fwrite(STDERR,"Usage: php sif/scripts/recover-historical-gift-evidence.php --gift-id=123 --kind=pdf|personalization --sha256=HASH --source-sha256=HASH --reviewer=OPERATOR [--confirm=IMPORT_REVIEWED_EVIDENCE_ONLY]\n");
    exit(1);
}
try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (($config['env']??null)!==getenv('SIF_ENV')
        || !in_array($config['env'],['development','test','preproduction'],true)) {
        throw new RuntimeException();
    }
    $repo = new CommercialEntitlementRepository(new UuidGenerator());
    $history = new HistoricalGiftEntitlementBackfillService(
        $repo,new GiftEntitlementIssuerService(new UuidGenerator(),$repo)
    );
    $service = new HistoricalGiftEvidenceRecoveryService(
        $history,
        new PrivateDocumentWriter((string)($config['documents']['root']??''),20971520,dirname(__DIR__).'/public'),
        new SifAuditEventRepository()
    );
    $report = $service->recover(ConnectionFactory::make($config),ConnectionFactory::makeLegacy($config),
        (int)$options['gift-id'],$options['kind'],$options['sha256'],$options['source-sha256'],
        $options['reviewer'],isset($options['confirm']));
    echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR,"Historical evidence recovery unavailable; review private evidence, environment and audit.\n");
    exit(1);
}
