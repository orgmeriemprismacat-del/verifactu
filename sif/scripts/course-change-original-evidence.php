<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeOriginalApproval as Approval;
use Prisma\Sif\Service\TransitionalCourseChangeEvidenceContext as Context;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;
use Prisma\Sif\Database\ConnectionFactory;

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
    } elseif ($argc===5&&in_array($argv[1],['context','generate'],true)) {
        // Private DEV job, never an HTTP callback or a browser DTO. The
        // existing provider config must hold the real independent authorities.
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$argv[2])||(int)$argv[2]>2147483647
            ||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$argv[3])||trim($argv[4])===''||strlen($argv[4])>120)
            throw new DomainException('Invalid scope');
        $config=require dirname(__DIR__).'/config/sif.php';
        $sif=ConnectionFactory::make($config);
        $web=ConnectionFactory::makeLegacy($config);
        $packet=Context::capture($sif,$web,(int)$argv[2],$argv[3],$argv[4]);
        // Release all DB locks before invoking an independent signer; the
        // original executor repeats all checks under its own transactions.
        unset($sif,$web);
        if ($argv[1]==='context') {
            fwrite(STDOUT,json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL);
        } else {
            if ($packet['status']!=='INDEPENDENT_APPROVAL_REQUIRED'||$packet['preparation_phase']!=='PAID_DESTINATION_STAGED'
                ||($packet['origin']['payment_cents']??0)<=0) throw new DomainException('Evidence not ready');
            $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__).'/private/config');
            $path=$directory.'/course-change-evidence-producer.php';
            if (!is_file($path)||is_link($path)||(fileperms($path)&0022)!==0||is_writable($directory)||is_writable($path))
                throw new RuntimeException('Independent producer not provisioned');
            $produce=(static fn(string $p)=>require $p)($path);
            if (!$produce instanceof Closure) throw new DomainException('Invalid independent producer');
            // No local private keys, no automatic approval booleans. This
            // callback returns both EXISTING independent authority signatures.
            $record=$produce($packet);
            if (!is_array($record)||count($record)!==3||!is_string($record['json']??null)
                ||!is_string($record['commercial']??null)||!is_string($record['ownership']??null))
                throw new DomainException('Invalid signed result');
            $one=getenv('SIF_DEV_COURSE_CHANGE_COMMERCIAL_PUBLIC_KEY');
            $two=getenv('SIF_DEV_COURSE_CHANGE_OWNERSHIP_PUBLIC_KEY');
            if (!is_string($one)||!is_string($two)) throw new DomainException('Missing independent keys');
            $a=Approval::verify($record['json'],$record['commercial'],$record['ownership'],$one,$two,$argv[3],$argv[4],time());
            Context::assertSignedCandidate($packet,$a);
            $digest=Approval::publish($argv[3],$argv[4],$record);
            fwrite(STDOUT,"PUBLISHED ".$digest.PHP_EOL);
        }
    } elseif ($argc===3&&$argv[1]==='withdraw') {
        Approval::withdraw($argv[2]);
        fwrite(STDOUT,"WITHDRAWN".PHP_EOL);
    } else throw new DomainException('Invalid command');
} catch (Throwable $e) {fwrite(STDERR,"REVIEW: publication refused".PHP_EOL);exit(1);}
