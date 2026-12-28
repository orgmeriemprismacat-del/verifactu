<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Service\CourseReceiptOwnershipProducer as Producer;
use Prisma\Sif\Service\CourseReceiptOwnershipSource as Source;
use Prisma\Sif\Service\ManualFirstFractionRuntimeDatabaseGuard;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;

// Private CLI only. --prepare emits an UNSIGNED scope; --publish accepts
// an already signed pair; --apply operates only on that private source.
// --cron imports reviewed pairs from restricted incoming custody, one shot.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
$mode=$argv[1]??null;
$draftReport=$mode==='--prepare-roster'&&($fac044DraftReport??null) instanceof Closure
    ?$fac044DraftReport:null;
$draftStage='autoload';
$markDraftStage=static function(string $stage,array $details=[])use($draftReport,&$draftStage):void {
    $draftStage=$stage;
    if ($draftReport!==null) $draftReport('RUNNING',$stage,$details);
};
try {
    $markDraftStage('autoload');
    require dirname(__DIR__).'/src/autoload.php';
    $markDraftStage('runtime_secrets');
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    $markDraftStage('verify_dev_environment');
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV only');
    $prepare=static function(PDO $db,int $id,string $payment,array $diagnostics=[])use($markDraftStage):array {
        $reference=Source::reference($payment,$id);
        $guard=new ManualFirstFractionRuntimeDatabaseGuard();
        $markDraftStage('scope_database_target',$diagnostics);
        $guard->assertSafeTarget($db,'development');
        $markDraftStage('scope_transaction',$diagnostics);
        if (!$db->beginTransaction()) throw new RuntimeException('Scope read unavailable');
        try {
            $guard->assertStillSafeTarget($db,'development');
            $markDraftStage('scope_flow_lock',$diagnostics);
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
            $markDraftStage('scope_receipt_read',$diagnostics);
            $scope=Producer::receiptScopeLocked($db,$id,$payment);
        } finally {
            if (!$db->inTransaction()||!$db->rollBack()||$db->inTransaction()) throw new RuntimeException('Scope cleanup uncertain');
        }
        return ['status'=>'UNSIGNED_SCOPE','proof_reference'=>$reference,'scope'=>$scope];
    };
    if ($mode==='--prepare'&&$argc===4&&preg_match('/^[1-9][0-9]{0,9}$/D',$argv[2])===1) {
        $db=ConnectionFactory::make(require dirname(__DIR__).'/config/sif.php');
        echo json_encode($prepare($db,(int)$argv[2],$argv[3]),JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }
    if ($mode==='--prepare-roster'&&$argc===2) {
        // FTP/cron equivalent of --prepare. No certificate/grant, and roll
        // back every FLOW transaction. Scope output stays outside cron logs.
        $candidateDir=dirname(__DIR__).'/private/fac044-course-owner';
        $markDraftStage('scope_directory',['exists'=>is_dir($candidateDir),
            'mode'=>is_dir($candidateDir)&&!is_link($candidateDir)?sprintf('%04o',fileperms($candidateDir)&0777):null]);
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($candidateDir);
        if ((fileperms($dir)&0077)!==0) throw new RuntimeException('Private scope custody unavailable');
        $rosterPath=$dir.'/draft-roster.json';
        $markDraftStage('roster_file',['exists'=>is_file($rosterPath),'readable'=>is_readable($rosterPath),
            'mode'=>is_file($rosterPath)&&!is_link($rosterPath)?sprintf('%04o',fileperms($rosterPath)&0777):null]);
        $rosterBytes=RefundRegistrationEvidenceSource::readPrivateFile($rosterPath,32768);
        $markDraftStage('roster_json');
        $roster=json_decode($rosterBytes,true,5,JSON_THROW_ON_ERROR);
        if (!is_array($roster)||!array_is_list($roster)||count($roster)>100) throw new RuntimeException('Invalid scope roster');
        $markDraftStage('database_connection',['candidates'=>count($roster)]);
        $db=ConnectionFactory::make(require dirname(__DIR__).'/config/sif.php');
        $out=['drafts'=>[],'review'=>[]];$seen=[];
        foreach ($roster as $index=>$selector) {
            $markDraftStage('scope_selector',['selector_index'=>$index+1]);
            if (!is_array($selector)||count($selector)!==2||!is_int($selector['id_insc']??null)
                ||!is_string($selector['uuid_payment']??null)) throw new RuntimeException('Invalid scope selector');
            $ref=Source::reference($selector['uuid_payment'],$selector['id_insc']);
            if (isset($seen[$ref])) throw new RuntimeException('Duplicate scope selector');
            $seen[$ref]=true;
            $diagnostics=['selector_index'=>$index+1,'drafts'=>count($out['drafts']),'review'=>count($out['review'])];
            try {$out['drafts'][]=$prepare($db,$selector['id_insc'],$selector['uuid_payment'],$diagnostics);}
            catch (DomainException) {$out['review'][]=$ref;}
        }
        $markDraftStage('draft_result_write',['drafts'=>count($out['drafts']),'review'=>count($out['review'])]);
        $bytes=json_encode($out,JSON_THROW_ON_ERROR);
        $target=$dir.'/draft-result.json';$tmp=$dir.'/draft-'.bin2hex(random_bytes(16)).'.tmp';
        if (is_link($target)) throw new RuntimeException('Unsafe scope custody');
        $mask=umask(0077);
        try {$f=@fopen($tmp,'x+b');}
        finally {umask($mask);}
        if ($f===false) throw new RuntimeException('Scope output unavailable');
        try {
            try {
                if (fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))
                    throw new RuntimeException('Scope output uncertain');
            } finally {fclose($f);}
            if (!rename($tmp,$target)) throw new RuntimeException('Scope custody failure');
        } finally {if (is_file($tmp)) @unlink($tmp);}
        $counts=['drafts'=>count($out['drafts']),'review'=>count($out['review'])];
        if ($draftReport!==null) $draftReport($counts['review']>0?'REVIEW_REQUIRED':'COMPLETED','draft_result_written',
            $counts+['result_sha256'=>hash('sha256',$bytes)]);
        echo json_encode($counts,JSON_THROW_ON_ERROR)."\n";
        exit(count($out['review'])?1:0);
    }
    if (getenv('SIF_COURSE_OWNER_CERT_DEV')!=='1') {echo "DISABLED\n";exit(0);}
    if ($mode==='--publish'&&$argc===3) {
        $bytes=stream_get_contents(STDIN,131073);
        if (!is_string($bytes)||strlen($bytes)>131072) throw new RuntimeException('Invalid input');
        echo json_encode(Source::publish($argv[2],$bytes),JSON_THROW_ON_ERROR)."\n";exit(0);
    }
    if ($mode==='--apply'&&$argc===3) {
        $db=ConnectionFactory::make(require dirname(__DIR__).'/config/sif.php');
        echo json_encode(Source::apply($db,$argv[2]),JSON_THROW_ON_ERROR)."\n";exit(0);
    }
    if ($mode!=='--cron'||$argc!==2) throw new RuntimeException('Invalid invocation');
    // FTP deployments publish only completed, signed files in incoming/.
    // Atomically claim each file before any mutation. An uncertain outcome
    // remains .processing for review; cron NEVER retries it automatically.
    $incoming=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__).'/private/fac044-course-owner/incoming');
    if ((fileperms($incoming)&0077)!==0) throw new RuntimeException('Private incoming permissions invalid');
    $files=[];
    foreach (new FilesystemIterator($incoming,FilesystemIterator::SKIP_DOTS) as $entry) {
        if (preg_match('/^([a-f0-9]{64})\.json$/D',$entry->getFilename(),$m)!==1) continue;
        $files[$m[1]]=$entry->getPathname();
        if (count($files)>100) throw new RuntimeException('Batch limit');
    }
    ksort($files,SORT_STRING);
    $counts=['issued'=>0,'revoked'=>0,'reused'=>0,'review'=>0];
    $db=ConnectionFactory::make(require dirname(__DIR__).'/config/sif.php');
    foreach ($files as $id=>$path) {
        $processing=$incoming.'/'.$id.'.processing';
        // Exclusive claim inode never overwritten; retain on uncertain ACK.
        $mask=umask(0077);
        try {$claim=@fopen($processing,'x+b');}
        finally {umask($mask);}
        if ($claim===false) {++$counts['review'];continue;}
        fclose($claim);
        try {
            $bytes=RefundRegistrationEvidenceSource::readPrivateFile($path,131072);
            $reference='fac044-owner-source-v1:'.$id;
            Source::publish($reference,$bytes);
            $result=Source::apply($db,$reference);
            ++$counts[$result['idempotency_reused']?'reused':strtolower($result['status'])];
            // ACK: move input to a distinct non-queue filename before releasing
            // claim; don't expose proof or identifiers in the cron log.
            $done=$incoming.'/'.$id.'.'.bin2hex(random_bytes(8)).'.done';
            if (!rename($path,$done)||!unlink($processing)) throw new RuntimeException('Custody ACK uncertain');
        } catch (DomainException) {
            ++$counts['review']; // retained input and claim, explicit review
        }
    }
    echo json_encode($counts,JSON_THROW_ON_ERROR)."\n";
    exit($counts['review']>0?1:0);
} catch (Throwable $error) {
    if ($draftReport!==null) {
        // Keep exception messages private: PDO/JSON errors may contain
        // connection details or fragments of the source document.
        $draftReport('ERROR',$draftStage,['exception_class'=>get_class($error),'exception_code'=>preg_match('/^[A-Za-z0-9]{1,10}$/D',(string)$error->getCode())?(string)$error->getCode():'UNSPECIFIED']);
    }
    fwrite(STDERR,"FAC044_COURSE_OWNER_REVIEW_REQUIRED\n");exit(1);
}
