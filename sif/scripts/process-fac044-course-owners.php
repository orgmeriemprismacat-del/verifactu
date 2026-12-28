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
$ownerStatus=$mode==='--cron'&&($fac044OwnerStatus??null) instanceof \Prisma\Sif\Service\Fac044CronStatus
    ?$fac044OwnerStatus:null;
$draftStage='autoload';
$markDraftStage=static function(string $stage,array $details=[])use($draftReport,&$draftStage):void {
    $draftStage=$stage;
    if ($draftReport!==null) $draftReport('RUNNING',$stage,$details);
};
try {
    $markDraftStage('autoload');
    $ownerStatus?->report('RUNNING','autoload');
    require_once dirname(__DIR__).'/src/autoload.php';
    $markDraftStage('runtime_secrets');
    $ownerStatus?->report('RUNNING','runtime_secrets');
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    $markDraftStage('verify_dev_environment');
    $ownerStatus?->report('RUNNING','verify_dev_environment');
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV only');
    // Stable diagnostic vocabulary for reviewed domain failures. Never log
    // raw driver errors or arbitrary exception messages and never treat an
    // unknown failure as eligible.
    $reviewReason=static function(DomainException $error):string {
        return match($error->getMessage()) {
            'UC090 requires one confirmed CHARGE payment.',
            'UC090 requires one confirmed original charge.',
            'UC090 payer source requires one confirmed original CHARGE.'=>'CONFIRMED_CHARGE_REQUIRED',
            'UC090 CHARGE amount must be positive.',
            'UC090 confirmed charge must be positive.'=>'POSITIVE_CHARGE_REQUIRED',
            'UC090 invoice allocation payment mismatch.'=>'FISCAL_PAYMENT_MISMATCH',
            'UC090 payment allocation type is malformed.'=>'FISCAL_ALLOCATION_TYPE_INVALID',
            'UC090 invoice allocation must be positive.'=>'FISCAL_ALLOCATION_AMOUNT_INVALID',
            'UC090 invoices exceed the confirmed CHARGE.'=>'FISCAL_OVERALLOCATION',
            'UC090 fund attribution payment/currency mismatch.'=>'FUND_PAYMENT_CURRENCY_MISMATCH',
            'UC090 fund attribution movement repeated.'=>'FUND_MOVEMENT_DUPLICATE',
            'UC090 non-charge fund movement requires review.'=>'FUND_MOVEMENT_TYPE_REVIEW',
            'UC090 enrollment attribution lacks invoice allocation.'=>'FUND_INVOICE_LINK_MISSING',
            'UC090 fund attribution must be positive.'=>'FUND_AMOUNT_INVALID',
            'UC090 enrollment attributions exceed confirmed CHARGE.',
            'UC090 enrollment lines exceed the invoice allocation.'=>'FUND_OVERALLOCATION',
            'UC090 reversal does not match one original attribution.'=>'REVERSAL_LINEAGE_REVIEW',
            'UC090 payment scope contains inexact evidence.'=>'FUND_EVIDENCE_INEXACT',
            'UC090 invalid UUID.',
            'UC090 invalid receipt/operation identifier.',
            'UC090 malformed payment/operation UUID.'=>'PAYMENT_OPERATION_UUID_INVALID',
            'UC090 invalid enrollment/line identifier.',
            'UC090 receipt identity is invalid.'=>'RECEIPT_SCOPE_ID_INVALID',
            'UC090 monetary amount must be exact decimal EUR.',
            'UC090 receipt amount must be an exact decimal.'=>'RECEIPT_AMOUNT_INEXACT',
            'UC090 shared receipt has no complete frozen fund scope.'=>'FROZEN_FUND_SCOPE_REVIEW',
            'UC090 shared payer enrollment allocation invalid.'=>'ENROLLMENT_ALLOCATION_INVALID',
            'UC090 verified payer does not own the selected enrollment.'=>'SELECTED_ENROLLMENT_NOT_IN_SCOPE',
            'UC090 payer commercial source is inconsistent.'=>'COMMERCIAL_SOURCE_INCONSISTENT',
            'UC090 verified bank owner needs a confirmed online receipt.'=>'CONFIRMED_ONLINE_RECEIPT_REQUIRED',
            'REVIEW: no individual frozen CURS intent.'=>'INDIVIDUAL_CURS_INTENT_REVIEW',
            'REVIEW: individual receipt scope incomplete'=>'INDIVIDUAL_FUND_COVERAGE_REVIEW',
            'UC090 provider/accounting verified payer lineage incomplete.'=>'VERIFIED_PAYER_LINEAGE_REVIEW',
            'REVIEW: individual economic owner proof incomplete'=>'ECONOMIC_OWNER_REVIEW',
            'UC090 malformed frozen checkout reference.',
            'UC090 confirmed receipt reference is malformed.'=>'CHECKOUT_REFERENCE_INVALID',
            'UC090 missing immutable receipt intent.'=>'IMMUTABLE_INTENT_MISSING',
            'UC090 unparseable receipt intent.',
            'UC090 malformed receipt snapshot.',
            'UC090 frozen receipt snapshot is invalid.'=>'INTENT_SNAPSHOT_INVALID',
            'UC090 manual CHARGE payer needs independent bank-owner review.'=>'MANUAL_BANK_OWNER_REVIEW',
            'UC090 frozen receipt has no complete declared payer lineage.'=>'COMMERCIAL_PAYER_LINEAGE_REVIEW',
            'FAC044 direct CURS charge requires unique confirmed Redsys receipt.'=>'DIRECT_CURS_CHARGE_REVIEW',
            'FAC044 direct CURS operation scope requires review.'=>'DIRECT_CURS_OPERATION_REVIEW',
            'FAC044 direct CURS fund origin requires review.'=>'DIRECT_CURS_FUND_ORIGIN_REVIEW',
            'UC090 payer source lookup ambiguous.',
            'UC090 payer source is ambiguous or unbounded.'=>'PAYER_SOURCE_AMBIGUOUS',
            'UC090 commercial operation is not trustworthy.'=>'COMMERCIAL_OPERATION_REVIEW',
            'UC090 duplicate commercial payer party.'=>'COMMERCIAL_PAYER_DUPLICATE',
            'UC090 frozen checkout fund coverage is inconsistent.',
            'UC090 frozen checkout fund coverage is incomplete.'=>'CHECKOUT_FUND_COVERAGE_REVIEW',
            'UC090 invalid frozen payer party key.'=>'PAYER_PARTY_KEY_INVALID',
            default=>'OTHER_DOMAIN_REVIEW',
        };
    };
    $prepare=static function(PDO $db,int $id,string $payment,array $diagnostics=[],?Closure $scopeDiagnostics=null,bool $triage=false)use($markDraftStage):array {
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
            $scope=Producer::receiptScopeLocked($db,$id,$payment,$scopeDiagnostics);
            $ownerStatus='UNSIGNED_SCOPE';
            if ($triage) {
                // Inspect under the same FLOW and physical DEV transaction.
                // Presence of a row is NOT proof. Reuse the canonical current
                // resolver, including its managed source, expiry and revocation.
                $markDraftStage('scope_existing_owner_read',$diagnostics);
                $q=$db->prepare('SELECT DS_ORDER FROM shared_receipt_verified_owner
                    WHERE DS_ORDER=? LIMIT 2 FOR UPDATE');
                if (!$q instanceof PDOStatement || !$q->execute([$scope['receipt_reference']]))
                    throw new RuntimeException('Scope owner read unavailable');
                $records=$q->fetchAll(PDO::FETCH_COLUMN);
                if ($records!==[]) {
                    $ownerStatus='OWNER_RECORD_REVIEW';
                    try {
                        $verified=(new \Prisma\Sif\Service\LateDiscountVerifiedReceiptPayerReader())
                            ->inspect($db,$payment,$id,true);
                        $owner=$verified['economic_owner']??[];
                        if (($verified['fund_owner_for_inscription_verified']??null)===true
                            && ($owner['root_enrollment_id']??null)===$id
                            && ($owner['receipt_reference']??null)===$scope['receipt_reference']
                            && ($owner['coverage_fingerprint']??null)===$scope['coverage_fingerprint'])
                            $ownerStatus='OWNER_RECORD_VERIFIED';
                    } catch (DomainException|\Prisma\Sif\Exception\SifException $error) {
                        // A stale or inconsistent immutable record is a review,
                        // not a missing record and not permission to reissue.
                    }
                }
            }
        } finally {
            if (!$db->inTransaction()||!$db->rollBack()||$db->inTransaction()) throw new RuntimeException('Scope cleanup uncertain');
        }
        return ['status'=>$ownerStatus,'proof_reference'=>$reference,'scope'=>$scope];
    };
    // Private unsigned whole-receipt draft for the accounting custodian.
    // The existing shared runtime owner/lease must already be configured.
    if(in_array($mode,['--prepare-accounting-shared','--prepare-accounting-cross-idpag'],true)&&$argc===4&&preg_match('/^[1-9][0-9]{0,9}$/D',$argv[2])===1){
        $base=require dirname(__DIR__).'/config/sif.php';
        $owner=\Prisma\Sif\Service\PendingRefundRuntimeOwner::load($base);
        if($owner===null)throw new RuntimeException('Shared accounting draft owner disabled');
        $db=ConnectionFactory::make($base);
        $draft=$mode==='--prepare-accounting-shared'?$owner->accountingSharedDraft($db,(int)$argv[2],$argv[3]):$owner->accountingCrossDraft($db,(int)$argv[2],$argv[3]);
        echo json_encode($draft,JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }
    if($mode==='--prepare-legacy-credit'&&$argc===3&&\Prisma\Sif\Service\CourseReceiptOwnershipJournal::uuid($argv[2])){
        $db=ConnectionFactory::make(require dirname(__DIR__).'/config/sif.php');
        $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        if(!$db->beginTransaction())throw new RuntimeException('Legacy credit draft locks unavailable');
        try{
            \Prisma\Sif\Service\CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
            if(!\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled())throw new RuntimeException('Existing fence unavailable');
            $rows=\Prisma\Sif\Service\RefundRegistrationSql::rows($db,'SELECT * FROM credit_balance WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE',[$argv[2]]);
            if(count($rows)!==1)throw new RuntimeException('Legacy credit unavailable');
            $graph=\Prisma\Sif\Service\RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$rows[0]);
            $coverage=\Prisma\Sif\Service\HistoricalCreditOwnership::coverage($rows[0],$graph);
            $draft=['status'=>'UNSIGNED_SCOPE','coverage'=>$coverage,'coverage_sha256'=>hash('sha256',
                \Prisma\Sif\Service\RefundRegistrationEvidenceVerifier::canonicalJson($coverage))];
        }finally{
            if(!$db->inTransaction()||!$db->rollBack()||$db->inTransaction())throw new RuntimeException('Legacy credit draft cleanup uncertain');
        }
        echo json_encode($draft,JSON_THROW_ON_ERROR)."\n";exit(0);
    }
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
        $out=['drafts'=>[],'review'=>[]];$seen=[];$reviewCases=[];$reviewReasons=[];
        $ownerCases=[];$verifiedCount=0;
        foreach ($roster as $index=>$selector) {
            $markDraftStage('scope_selector',['selector_index'=>$index+1]);
            if (!is_array($selector)||count($selector)!==2||!is_int($selector['id_insc']??null)
                ||!is_string($selector['uuid_payment']??null)) throw new RuntimeException('Invalid scope selector');
            $ref=Source::reference($selector['uuid_payment'],$selector['id_insc']);
            if (isset($seen[$ref])) throw new RuntimeException('Duplicate scope selector');
            $seen[$ref]=true;
            $diagnostics=['selector_index'=>$index+1,'drafts'=>count($out['drafts']),'review'=>count($out['review'])];
            $scopeFacts=[];
            $scopeDiagnostics=static function(string $stage,array $facts)use(&$scopeFacts):void {$scopeFacts[$stage]=$facts;};
            try {
                $draft=$prepare($db,$selector['id_insc'],$selector['uuid_payment'],$diagnostics,$scopeDiagnostics,true);
                $status=$draft['status'];
                $ownerCases[]=['selector_index'=>$index+1,'status'=>$status];
                if ($status==='OWNER_RECORD_VERIFIED') {
                    // Safe to skip certificate ISSUE; direct intake still
                    // needs business authorization and live signed receipt scope.
                    ++$verifiedCount;
                } elseif ($status==='OWNER_RECORD_REVIEW') {
                    $out['review'][]=$ref;
                    $reviewCases[]=['selector_index'=>$index+1,'reason'=>$status,'checks'=>$scopeFacts];
                    $reviewReasons[$status]=($reviewReasons[$status]??0)+1;
                } else {
                    $out['drafts'][]=$draft;
                }
            }
            catch (DomainException $error) {
                $out['review'][]=$ref;
                $reason=$reviewReason($error);
                $ownerCases[]=['selector_index'=>$index+1,'status'=>'SCOPE_REVIEW'];
                $reviewCases[]=['selector_index'=>$index+1,'reason'=>$reason,'checks'=>$scopeFacts];
                $reviewReasons[$reason]=($reviewReasons[$reason]??0)+1;
            }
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
        $counts=['drafts'=>count($out['drafts']),'review'=>count($out['review']),'owner_records_verified'=>$verifiedCount];
        if ($draftReport!==null) $draftReport($counts['review']>0?'REVIEW_REQUIRED':'COMPLETED','draft_result_written',
            $counts+['result_sha256'=>hash('sha256',$bytes),'review_reasons'=>$reviewReasons,'review_cases'=>$reviewCases,
                'ownership_cases'=>$ownerCases]);
        echo json_encode($counts,JSON_THROW_ON_ERROR)."\n";
        exit(count($out['review'])?1:0);
    }
    if (getenv('SIF_COURSE_OWNER_CERT_DEV')!=='1') {
        $ownerStatus?->report('DISABLED','existing_gate');echo "DISABLED\n";exit(0);
    }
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
    $ownerStatus?->report('RUNNING','incoming_custody');
    $incoming=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__).'/private/fac044-course-owner/incoming');
    if ((fileperms($incoming)&0077)!==0) throw new RuntimeException('Private incoming permissions invalid');
    $files=[];$claims=0;$ignored=0;$scanned=0;
    foreach (new FilesystemIterator($incoming,FilesystemIterator::SKIP_DOTS) as $entry) {
        if (++$scanned>5000) throw new RuntimeException('Source scan limit');
        if (preg_match('/^[a-f0-9]{64}\.processing$/D',$entry->getFilename())===1) {++$claims;continue;}
        if (preg_match('/^([a-f0-9]{64})\.json$/D',$entry->getFilename(),$m)!==1) {
            if (str_ends_with($entry->getFilename(),'.json')) ++$ignored;
            continue;
        }
        $files[$m[1]]=$entry->getPathname();
        if (count($files)>100) throw new RuntimeException('Batch limit');
    }
    ksort($files,SORT_STRING);
    $counts=['issued'=>0,'revoked'=>0,'reused'=>0,'review'=>0,'prior_claims'=>$claims,'unrecognized_json'=>$ignored];
    $ownerStatus?->report('RUNNING','source_scan',$counts+['candidates'=>count($files)]);
    if ($files===[]) {
        $ownerStatus?->report($claims||$ignored?'REVIEW_REQUIRED':'EMPTY','source_result',$counts+['candidates'=>0]);
        echo json_encode($counts,JSON_THROW_ON_ERROR)."\n";exit($claims||$ignored?1:0);
    }
    $ownerStatus?->report('RUNNING','database_connection');
    $db=ConnectionFactory::make(require dirname(__DIR__).'/config/sif.php');
    foreach ($files as $id=>$path) {
        $processing=$incoming.'/'.$id.'.processing';
        // Exclusive claim inode never overwritten; retain on uncertain ACK.
        $mask=umask(0077);
        try {$claim=@fopen($processing,'x+b');}
        finally {umask($mask);}
        if ($claim===false) {++$counts['review'];$ownerStatus?->report('RUNNING','source_review',$counts+['candidates'=>count($files)]);continue;}
        fclose($claim);
        try {
            $ownerStatus?->report('RUNNING','source_read',$counts);
            $bytes=RefundRegistrationEvidenceSource::readPrivateFile($path,131072);
            $reference='fac044-owner-source-v1:'.$id;
            $ownerStatus?->report('RUNNING','source_verify_and_publish',$counts);
            Source::publish($reference,$bytes);
            $ownerStatus?->report('RUNNING','source_apply',$counts);
            $result=Source::apply($db,$reference);
            ++$counts[$result['idempotency_reused']?'reused':strtolower($result['status'])];
            // ACK: move input to a distinct non-queue filename before releasing
            // claim; don't expose proof or identifiers in the cron log.
            $ownerStatus?->report('RUNNING','source_custody_ack',$counts);
            $done=$incoming.'/'.$id.'.'.bin2hex(random_bytes(8)).'.done';
            if (!rename($path,$done)||!unlink($processing)) throw new RuntimeException('Custody ACK uncertain');
        } catch (DomainException|JsonException) {
            ++$counts['review']; // retained input and claim, explicit review
        }
        $ownerStatus?->report('RUNNING','source_processed',$counts+['candidates'=>count($files)]);
    }
    $ownerStatus?->report($counts['review']>0||$claims||$ignored?'REVIEW_REQUIRED':($files===[]?'EMPTY':'COMPLETED'),
        'source_result',$counts+['candidates'=>count($files)]);
    echo json_encode($counts,JSON_THROW_ON_ERROR)."\n";
    exit($counts['review']>0||$claims||$ignored?1:0);
} catch (Throwable $error) {
    $ownerStatus?->fail('SOURCE_EXECUTION_FAILED',['php_error'=>$error instanceof Error]);
    if ($draftReport!==null) {
        // Keep exception messages private: PDO/JSON errors may contain
        // connection details or fragments of the source document.
        $draftReport('ERROR',$draftStage,['exception_class'=>get_class($error),'exception_code'=>preg_match('/^[A-Za-z0-9]{1,10}$/D',(string)$error->getCode())?(string)$error->getCode():'UNSPECIFIED']);
    }
    fwrite(STDERR,"FAC044_COURSE_OWNER_REVIEW_REQUIRED\n");exit(1);
}
