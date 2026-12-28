<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\ManualLinkedRuntime;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;
use Prisma\Sif\Service\RedsysGiftBuyerPrincipalReturn as Owner;
use Prisma\Sif\Service\RedsysOrderCriticalSection;
use Prisma\Sif\Service\RedsysUnallocatedReceiptOwner as Gate;

if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/src/autoload.php';

function runGiftPrincipal(PDO $db,PDO $web,string $order,array $roster,string $mode):array
{
    Gate::identity($order);
    $lock=RedsysOrderCriticalSection::acquire($db,$order);
    try {
        $giftLock=Owner::acquireGiftLock($db,$order);
        try {
        try {
            if(!$db->beginTransaction()||!$web->beginTransaction())throw new RuntimeException('Context transaction unavailable');
            if($mode==='--context'){
                $context=Owner::nextContext($db,$web,$order);
                $result=['facts'=>$context['facts'],'custody_fingerprint'=>$context['fingerprint'],'bank_verified'=>false,'commercial_approved'=>false];
            }else{
                $result=Owner::confirm($db,$web,$order,$roster,$mode==='--apply');
            }
            if($mode==='--apply'){if(!$db->commit())throw new RuntimeException('SIF commit uncertain');}
            elseif(!$db->rollBack())throw new RuntimeException('SIF preview cleanup uncertain');
            return $result;
        }finally{
            if($db->inTransaction()&&!$db->rollBack())throw new RuntimeException('SIF cleanup uncertain');
            if($web->inTransaction()&&!$web->rollBack())throw new RuntimeException('WEB read cleanup uncertain');
        }
        }finally{Owner::releaseGiftLock($db,$giftLock);}
    }finally{RedsysOrderCriticalSection::release($db,$lock);}
}

try {
    $cronStatus = ($argv[1]??null)==='--cron'
        && ($fac044ReconcileStatus??null) instanceof \Prisma\Sif\Service\Fac044CronStatus
        ? $fac044ReconcileStatus : null;
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if(!Gate::enabled()||!ManualLinkedRuntime::fenceEnabled()){$cronStatus?->report('DISABLED','existing_gate');echo "DISABLED\n";exit(0);}
    $mode=$argv[1]??null;
    if(!in_array($mode,['--context','--preview','--apply','--cron'],true)||$argc!==($mode==='--cron'?2:3))
        throw new RuntimeException('Invalid invocation');
    $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__).'/private/fac044-intake');
    if($mode==='--cron'&&!file_exists($dir.'/gift-principal-disposition')&&!is_link($dir.'/gift-principal-disposition')){
        $cronStatus?->report('WAITING_DISPOSITION','no_authorized_disposition');echo "WAITING_DISPOSITION\n";exit(0);
    }
    $roster=Gate::roster(json_decode(RefundRegistrationEvidenceSource::readPrivateFile($dir.'/unallocated-review-grants.json',32768),true,5,JSON_THROW_ON_ERROR));
    $config=require dirname(__DIR__).'/config/sif.php';
    $db=ConnectionFactory::make($config);$web=ConnectionFactory::makeLegacy($config);
    if($mode!=='--cron'){
        echo json_encode(runGiftPrincipal($db,$web,$argv[2],$roster,$mode),JSON_THROW_ON_ERROR)."\n";exit(0);
    }
    // A normal successful gift is not a custody incident. Scan ordinary
    // processed REGAL receipts by bounded keyset, only consuming an explicitly
    // published pair. Cursor is operational only; database/claims are authority.
    $source=RefundRegistrationEvidenceSource::assertPrivateDirectory($dir.'/gift-principal-disposition');
    $path=$dir.'/gift-principal.cursor';
    if(is_link($path))throw new RuntimeException('Unsafe cursor');
    $mask=umask(0077);
    try{$cursor=fopen($path,'c+b');}finally{umask($mask);}
    if($cursor===false)throw new RuntimeException('Cursor unavailable');
    try{
        $open=fstat($cursor);$current=lstat($path);
        if(!is_array($open)||!is_array($current)||$open['ino']!==$current['ino']||$open['dev']!==$current['dev']
            ||($open['mode']&0170000)!==0100000||($open['mode']&0077)!==0||$open['nlink']!==1)
            throw new RuntimeException('Unsafe cursor');
        if(!flock($cursor,LOCK_EX|LOCK_NB)){$cronStatus?->report('ALREADY_RUNNING','cursor_lock');echo "ALREADY_RUNNING\n";exit(0);}
        $raw=stream_get_contents($cursor,32);$after=0;
        if(is_string($raw)&&preg_match('/^(0|[1-9][0-9]{0,17})$/D',trim($raw)))$after=(int)trim($raw);
        $q=$db->prepare("SELECT q.ID,i.DS_ORDER FROM redsys_callback_queue q JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
            WHERE q.ID>? AND q.STATUS='PROCESSED' AND i.SOURCE_TYPE='REGAL' ORDER BY q.ID LIMIT 101");
        if(!$q->execute([$after]))throw new RuntimeException('Principal candidate read failed');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>100;$rows=array_slice($rows,0,100);
        $counts=['AUTHORIZED'=>0,'PARTIAL'=>0,'COMPLETED'=>0,'REUSED'=>0,'WAITING_DISPOSITION'=>0,'REVIEW'=>0];
        foreach($rows as $row){
            try{
                $order=$row['DS_ORDER'];Gate::identity($order);
                $pointer=$source.'/'.$order.'.json';
                if(!file_exists($pointer)&&!is_link($pointer)){++$counts['WAITING_DISPOSITION'];continue;}
                $out=runGiftPrincipal($db,$web,$order,$roster,'--apply');
                if(!isset($counts[$out['status']]))throw new RuntimeException('Unknown terminal result');
                ++$counts[$out['status']];
            }catch(DomainException|InvalidArgumentException|\Prisma\Sif\Exception\SifException){++$counts['REVIEW'];}
        }
        $next=$more?(int)end($rows)['ID']:0;
        if(!rewind($cursor)||!ftruncate($cursor,0)||fwrite($cursor,$next."\n")!==strlen($next."\n")||!fflush($cursor))
            throw new RuntimeException('Cursor persistence unavailable');
        echo json_encode(['counts'=>$counts,'next_after'=>$next],JSON_THROW_ON_ERROR)."\n";
    }finally{fclose($cursor);}
    $cronStatus?->report($counts['REVIEW']>0?'REVIEW_REQUIRED':'COMPLETED','batch_finished',$counts);
    exit($counts['REVIEW']>0?1:0);
}catch(Throwable){try {($cronStatus??null)?->fail('FAC044_GIFT_PRINCIPAL_REVIEW_REQUIRED');}
    catch (Throwable) {fwrite(STDERR,"FAC044_STATUS_UNAVAILABLE\n");}
    fwrite(STDERR,"FAC044_GIFT_PRINCIPAL_REVIEW_REQUIRED\n");exit(1);}
