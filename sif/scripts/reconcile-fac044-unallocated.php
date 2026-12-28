<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\RedsysCustodyEnrollmentAssignment;
use Prisma\Sif\Service\ManualLinkedRuntime;
use Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;
use Prisma\Sif\Service\RedsysUnallocatedReceiptOwner as Owner;

if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require dirname(__DIR__).'/src/autoload.php';
try {
    $cronStatus = ($argv[1]??null)==='--cron'
        && ($fac044ReconcileStatus??null) instanceof \Prisma\Sif\Service\Fac044CronStatus
        ? $fac044ReconcileStatus : null;
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (!Owner::enabled()) {$cronStatus?->report('DISABLED','existing_gate');echo "DISABLED\n";exit(0);}
    $cron=($argv[1]??null)==='--cron';
    $apply=$cron||($argv[1]??null)==='--apply';
    if (!in_array($argv[1]??null,['--apply','--preview','--cron'],true) || $argc>3 || ($cron&&$argc!==2)
        || !preg_match('/^(0|[1-9][0-9]{0,17})$/D',$argv[2]??'0')) throw new RuntimeException('Invalid invocation');
    // Provision separately and restrict to the technical owner. No API or
    // automated impersonation, no roster derived from enrollment/payer data.
    $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__).'/private/fac044-intake');
    $grants=json_decode(RefundRegistrationEvidenceSource::readPrivateFile($dir.'/unallocated-review-grants.json',32768),true,5,JSON_THROW_ON_ERROR);
    $grants=Owner::roster($grants);
    $after=(int)($argv[2]??'0');
    // Private cursor prevents starvation behind a page of ambiguous receipts.
    // The database remains the authority. A lost cursor simply replays reads.
    $cursor=null;
    if ($cron) {
        $path=$dir.'/unallocated-review.cursor';
        if (is_link($path)) throw new RuntimeException('Unsafe cursor');
        $mask=umask(0077);
        try {$cursor=fopen($path,'c+b');} finally {umask($mask);}
        if ($cursor===false) throw new RuntimeException('Cursor unavailable');
        $open=fstat($cursor);$current=lstat($path);
        if (!is_array($open)||!is_array($current)||$open['ino']!==$current['ino']||$open['dev']!==$current['dev']
            ||($open['mode']&0170000)!==0100000||($open['mode']&0077)!==0||$open['nlink']!==1)
            throw new RuntimeException('Unsafe cursor');
        if (!flock($cursor,LOCK_EX|LOCK_NB)) {$cronStatus?->report('ALREADY_RUNNING','cursor_lock');echo "ALREADY_RUNNING\n";exit(0);}
        $raw=stream_get_contents($cursor,32);
        if (is_string($raw)&&preg_match('/^(0|[1-9][0-9]{0,17})$/D',trim($raw))) $after=(int)trim($raw);
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    if (!$db->beginTransaction()) throw new RuntimeException('Candidate read unavailable');
    try {$page=Owner::candidates($db,$after);}
    finally {if (!$db->inTransaction() || !$db->rollBack()) throw new RuntimeException('Candidate cleanup uncertain');}
    $counts=['READY'=>0,'CREATED'=>0,'REUSED'=>0,'REVIEW'=>0,'ASSIGNMENT_READY'=>0,'ASSIGNMENT_RECORDED'=>0,'WAITING_DISPOSITION'=>0,'DISPOSITION_READY'=>0,'DISPOSITION_LINKED'=>0,'ENROLLMENT_DISPOSITION_READY'=>0,'ENROLLMENT_PROJECTION_PENDING'=>0,'SPECIALIST_RESERVATION_READY'=>0];
    $owner=new Owner();$web=null;
    foreach ($page['rows'] as $row) {
        try {$out=$owner->process($db,(int)$row['ID'],$row['DS_ORDER'],$grants,$apply);
            if (in_array($out,['ENROLLMENT_DISPOSITION_READY','ENROLLMENT_PROJECTION_PENDING'],true)&&$apply&&ManualLinkedRuntime::fenceEnabled()) {
                // The intake owner has released its SIF transaction and order lock.
                // Reopen with the separate physical WEB writer and the complete leases.
                $web??=ConnectionFactory::makeLegacy(Uc002WebPaymentProjectionRuntime::writerConfig($config));
                $out=RedsysCustodyEnrollmentAssignment::run($db,$web,$row['DS_ORDER'],true)['status'];
            }
            if ($out==='SPECIALIST_RESERVATION_READY'&&$apply&&ManualLinkedRuntime::fenceEnabled()) {
                $web??=ConnectionFactory::makeLegacy(Uc002WebPaymentProjectionRuntime::writerConfig($config));
                $out=\Prisma\Sif\Service\RedsysSpecialistExcessReservation::run($db,$web,(int)$row['ID'],$row['DS_ORDER'],$grants);
            }
            ++$counts[$out];}
        catch (DomainException) {++$counts['REVIEW'];}
    }
    if ($cursor!==null) {
        $next=(string)($page['next_after']??0)."\n";
        if (!rewind($cursor)||!ftruncate($cursor,0)||fwrite($cursor,$next)!==strlen($next)||!fflush($cursor))
            throw new RuntimeException('Cursor persistence unavailable');
        fclose($cursor);
    }
    echo json_encode(['counts'=>$counts,'next_after'=>$page['next_after']],JSON_THROW_ON_ERROR)."\n";
    $cronStatus?->report($counts['REVIEW']>0?'REVIEW_REQUIRED':'COMPLETED','batch_finished',$counts);
    exit($counts['REVIEW']>0?1:0);
} catch (Throwable) {
    try {($cronStatus??null)?->fail('FAC044_UNALLOCATED_REVIEW_REQUIRED');}
    catch (Throwable) {fwrite(STDERR,"FAC044_STATUS_UNAVAILABLE\n");}
    fwrite(STDERR,"FAC044_UNALLOCATED_REVIEW_REQUIRED\n");exit(1);
}
