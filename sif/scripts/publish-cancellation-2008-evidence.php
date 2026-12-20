<?php
declare(strict_types=1);

use Prisma\Sif\Service\EnrollmentCancellationEvidenceCustody;

// Private DEV-only intake. No signature creation, ACL grant or fiscal act.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$op=$argv[1]??'';
$request=$argv[2]??'';
if (!preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)) exit(2);
try {
    require dirname(__DIR__).'/src/autoload.php';
    $config=require dirname(__DIR__).'/config/sif.php';
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development'
        || getenv('SIF_CANCELLATION_2008_PAID')!=='1'
        || getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL')!=='1') exit(2);
    $custody=new EnrollmentCancellationEvidenceCustody(dirname(__DIR__).'/private/cancellation-evidence');
    if ($op==='publish' && ($argc===5 || $argc===6)
        && preg_match('/^[A-Za-z0-9._@-]{1,120}$/D',$argv[3])
        && preg_match('/^[1-9][0-9]{0,9}$/D',$argv[4]) && (int)$argv[4]<=2147483647) {
        $raw=stream_get_contents(STDIN,6291457);
        if (!is_string($raw)) exit(2);
        $result=$custody->publish($request,$argv[3],(int)$argv[4],$raw,$argv[5]??null);
    } elseif ($op==='withdraw' && $argc===4) {
        $result=$custody->withdraw($request,$argv[3]);
    } else exit(2);
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable) { fwrite(STDERR,"REVIEW_REQUIRED\n"); exit(1); }
