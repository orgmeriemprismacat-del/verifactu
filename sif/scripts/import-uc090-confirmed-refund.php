<?php

declare(strict_types=1);

/**
 * UC090 private CLI importer: only an independently Ed25519-signed bank refund.
 * E.g. php sif/scripts/import-uc090-confirmed-refund.php --file=refund-uuid.json
 * The external signer must have already verified the actual bank transfer.
 * No money moved by this command; no HTTP surface or private-key in PAY.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\LateDiscountExternalRefundAttestation;
use Prisma\Sif\Service\LateDiscountRefundAttestationImporter;

try {
    require dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (getenv('SIF_ENV') !== 'development'
        || getenv('SIF_UC090_REFUND_IMPORT_DEV_ENABLED') !== '1') {
        throw new \LogicException('UC090 external evidence importer disabled.');
    }
    $args=array_slice($argv,1);
    if (count($args)!==1 || preg_match('/^--file=([A-Za-z0-9_-]{8,100}\.json)$/D',
            $args[0],$m)!==1) {
        throw new \InvalidArgumentException('UC090 independent importer expects one private filename.');
    }
    $root=getenv('SIF_UC090_REFUND_IMPORT_DIRECTORY');
    if (!is_string($root) || !str_starts_with($root,'/')) {
        throw new \LogicException('UC090 private importer directory missing.');
    }
    $directory=realpath($root);
    $public=realpath(dirname(__DIR__).'/public');
    if (!is_string($directory) || $directory==='/' || !is_dir($directory)
        || ($public!==false && ($directory===$public
            || str_starts_with($directory,$public.'/')))) {
        throw new \LogicException('UC090 independent evidence may not reside below DocumentRoot.');
    }
    $source=$directory.'/'.$m[1];
    if (is_link($source) || !is_file($source) || !is_readable($source)
        || realpath($source)!==$source || filesize($source)>10240) {
        throw new \LogicException('UC090 independent evidence file is unavailable.');
    }
    $json=file_get_contents($source);
    if (!is_string($json) || strlen($json)>10240) {
        throw new \LogicException('UC090 evidence bytes exceed bounded input.');
    }
    $envelope=json_decode($json,true,24,JSON_THROW_ON_ERROR);
    if (!is_array($envelope)
        || array_keys($envelope)!==['evidence','external_signature']
        || !is_array($envelope['evidence'])
        || !is_string($envelope['external_signature'])) {
        throw new \InvalidArgumentException('UC090 external bank evidence envelope malformed.');
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    if (($config['env']??null)!=='development') {
        throw new \LogicException('UC090 bank evidence must be imported to DEV.');
    }
    $actor=getenv('SIF_UC090_REFUND_IMPORT_ACTOR');
    $db=ConnectionFactory::make($config);
    $ack=(new LateDiscountRefundAttestationImporter())->import(
        $db,$envelope['evidence'],$envelope['external_signature'],
        LateDiscountExternalRefundAttestation::configuration(),
        is_string($actor)?$actor:''
    );
    // No payer details, bank references, NIF, contacts or evidence content.
    echo json_encode(['ok'=>true,'evidence_id'=>$ack['evidence_id'],
        'reused'=>$ack['reused'],'payment_registered'=>false],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
} catch (\Throwable) {
    fwrite(STDERR,"UC090_REFUND_EXTERNAL_CONFIRMATION_REVIEW_REQUIRED\n");
    exit(1);
}
