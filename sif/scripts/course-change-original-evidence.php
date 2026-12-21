<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeOriginalApproval as Approval;

// Private CLI only. Two independent public keys; no signing or DB writes.
if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development') {http_response_code(404);exit(1);}
require_once dirname(__DIR__).'/src/autoload.php';
try {
    if ($argc===2&&$argv[1]==='publish') {
        $raw=stream_get_contents(STDIN,2100001);
        if (!is_string($raw)||strlen($raw)>2100000) throw new DomainException('Invalid intake');
        $packet=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($packet)||count($packet)!==3||!is_string($packet['operation_key']??null)
            ||!is_string($packet['actor']??null)||trim($packet['actor'])===''||strlen($packet['actor'])>120
            ||!is_array($packet['record']??null)) throw new DomainException('Invalid scope');
        $digest=Approval::publish($packet['operation_key'],$packet['actor'],$packet['record']);
        fwrite(STDOUT,"PUBLISHED ".$digest.PHP_EOL);
    } elseif ($argc===3&&$argv[1]==='withdraw') {
        Approval::withdraw($argv[2]);
        fwrite(STDOUT,"WITHDRAWN".PHP_EOL);
    } else throw new DomainException('Invalid command');
} catch (Throwable $e) {fwrite(STDERR,"REVIEW: publication refused".PHP_EOL);exit(1);}
