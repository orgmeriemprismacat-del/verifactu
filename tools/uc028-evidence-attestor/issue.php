<?php
declare(strict_types=1);

// External machine / trusted attestor only. Not a PAY/WEB/INTRANET endpoint,
// no DB, runtime flags, bank calls, automatic authorizations or secret loading
// from SIF config. Deploy neither this tool nor its key on PAY.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/sif/src/autoload.php';
require __DIR__.'/ReviewedRefundEvidence.php';
require __DIR__.'/PrivateAttestorFiles.php';

use Prisma\ExternalAttestor\ReviewedRefundEvidence as Reviewed;
use Prisma\ExternalAttestor\PrivateAttestorFiles as Files;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier as Verifier;
use Prisma\Sif\Service\RefundRegistrationEvidenceIntake as Intake;

$mode=$argv[1]??'';
if(!in_array($mode,['--prepare','--sign','--attach'],true)||count($argv)!==($mode==='--prepare'?6:8)){
    fwrite(STDERR,"Usage (external attestor, absolute private paths):\n"
        ."php issue.php --prepare REVIEW.json RECEIPT PUBLIC_KEYS.json OUTPUT_DIR\n"
        ."php issue.php --sign REVIEW.json RECEIPT PUBLIC_KEYS.json OUTPUT_DIR REVIEWED_PAYLOAD_SHA256 SECRET_KEY.hex\n"
        ."php issue.php --attach REVIEW.json RECEIPT PUBLIC_KEYS.json OUTPUT_DIR REVIEWED_PAYLOAD_SHA256 SIGNATURE.base64\n");
    exit(2);
}
umask(0077);
$secret=null;$hex=null;
try {
    $review=Files::json($argv[2],262144);
    $source=Files::read($argv[3],4*1024*1024);
    $keys=Files::json($argv[4],65536);
    $dir=Files::privateOutputDirectory($argv[5]);
    $payload=Reviewed::build($review,$source);
    $verifier=new Verifier(['env'=>'development','refund_registration'=>['evidence_keys'=>$keys]]);
    $verifier->authorizedPublicKey($payload);
    $canonical=Verifier::canonicalJson($payload);
    $digest=hash('sha256',$canonical);
    $summary=Intake::selectorSummary($payload);
    if($mode==='--prepare'){
        Files::publish($dir,$digest.'.payload.json',$canonical."\n");
        Files::publish($dir,$digest.'.message',Verifier::signingMessage($payload));
        echo json_encode(['ok'=>true,'state'=>'UNSIGNED_REVIEW_ONLY','payload_sha256'=>$digest,'selectors'=>$summary,
            'creates_payment'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
        exit(0);
    }
    if(!preg_match('/^[a-f0-9]{64}$/D',$argv[6])||!hash_equals($digest,$argv[6]))
        throw SifException::conflict('Reviewed canonical payload changed');
    if($mode==='--sign'){
        if(!function_exists('sodium_memzero'))throw SifException::unavailable('Independent signer requires Sodium');
        $hex=trim(Files::read($argv[7],160));
        if(!preg_match('/^[a-f0-9]{128}$/Di',$hex))throw SifException::validation('Invalid private Ed25519 secret key file');
        $secret=hex2bin($hex);
        if($secret===false)throw SifException::validation('Invalid private Ed25519 secret key file');
        $signed=Reviewed::sign($payload,$source,$verifier,$secret);
    }else{
        $signature=trim(Files::read($argv[7],128));
        $raw=base64_decode($signature,true);
        if($raw===false||strlen($raw)!==64||base64_encode($raw)!==$signature)
            throw SifException::validation('Invalid canonical detached Ed25519 signature');
        $signed=Reviewed::attach($payload,$source,$verifier,$signature);
    }
    $id=$signed['evidence_id'];
    // Staging receives a complete source first, then its verified envelope.
    Files::publish($dir,$id.'.source',$source);
    Files::publish($dir,$id.'.json',Verifier::canonicalJson($signed['document'])."\n");
    echo json_encode(['ok'=>true,'state'=>'SIGNED_EXTERNAL_EVIDENCE','payload_sha256'=>$digest,'evidence_id'=>$id,
        'selectors'=>$summary,'creates_payment'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
    $exit=0;
}catch(\Throwable $e){
    // No original receipt data, private key, filesystem path or signature
    // in the terminal diagnostics. Error codes are not evidence of settlement.
    fwrite(STDERR,json_encode(['ok'=>false,'state'=>'ATTESTOR_REVIEW_REQUIRED','code'=>$e instanceof SifException?$e->getCode():0,
        'creates_payment'=>false],JSON_THROW_ON_ERROR).PHP_EOL);
    $exit=1;
}finally{
    if(is_string($secret)&&function_exists('sodium_memzero'))sodium_memzero($secret);
    if(is_string($hex)&&function_exists('sodium_memzero'))sodium_memzero($hex);
}
exit($exit);
