<?php
declare(strict_types=1);

// Private CLI intake. STDIN contains an externally signed envelope, not a
// commercial approval generated from an operator form. No private key here.
if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development') {http_response_code(404);exit(1);}
require_once dirname(__DIR__).'/app/IntranetCourseChangePreparationEvidence.php';
try {
    if ($argc===2&&$argv[1]==='publish') {
        $raw=stream_get_contents(STDIN,134001);
        if (!is_string($raw)||strlen($raw)>134000) throw new DomainException('Invalid intake');
        $packet=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        $r=$packet['request']??null;$signed=$packet['record']??null;
        if (!is_array($packet)||count($packet)!==2||!is_array($r)||count($r)!==5||!is_array($signed)
            ||!is_int($r['source_id']??null)||$r['source_id']<=0
            ||!is_int($r['source_idpag']??null)||$r['source_idpag']<=0
            ||!is_string($r['actor']??null)||trim($r['actor'])===''||strlen($r['actor'])>120
            ||!is_string($r['operation_key']??null)||!is_string($r['input_hash']??null)
            ||preg_match('/^[a-f0-9]{64}$/D',$r['input_hash'])!==1) throw new DomainException('Invalid scope');
        $digest=IntranetCourseChangePreparationEvidence::publish($r,$signed);
        fwrite(STDOUT,"PUBLISHED ".$digest.PHP_EOL);
    } elseif ($argc===3&&$argv[1]==='withdraw') {
        IntranetCourseChangePreparationEvidence::withdraw($argv[2]);
        fwrite(STDOUT,"WITHDRAWN".PHP_EOL);
    } else throw new DomainException('Invalid command');
} catch (Throwable $e) {fwrite(STDERR,"REVIEW: publication refused".PHP_EOL);exit(1);}
