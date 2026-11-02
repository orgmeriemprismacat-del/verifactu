<?php

declare(strict_types=1);

/**
 * UC-011 / future student economy sheet: SELECT-export -> private read-model JSONL.
 * Default DRY-RUN. No SQL writes, no historical payment creation, no fiscal records.
 * Run from an administrator-only CLI on a frozen, approved consistent export.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalStudentEconomicReconstructor;
use Prisma\Sif\Service\HistoricalStudentPrivateBatchPairPublisher;
use Prisma\Sif\Service\HistoricalStudentHistorySourcePreflight;

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(2); }

final class Uc011HistoricalStudentEconomyBatchRunner
{
    private const SOURCES = [
        'inscriptions' => ['ID','DNI','DATA_INSC','CURS','ANY','MES','TIPUS_INSC',
            'A_PAGAR','PAGAMENT','DATA_PAG','FRACCIONAT','FRACCIO','IDPAG',
            'FACTURA_RELACIONADA','DATA_BAIXA'],
        'invoices' => ['UUID_FACTURA','NUM_VISIBLE','TOTAL','ESTAT_FACTURA',
            'ESTAT_AEAT','SOURCE_CHANNEL','DATA_EMISSIO'],
        'relations' => ['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','RELATION_TYPE','FACTURA_RELACIONADA'],
        'payments' => ['UUID_PAYMENT','TIPUS_MOVIMENT','ESTAT','SOURCE_CHANNEL',
            'IMPORT','DATA_MOVIMENT','IDPAG'],
        'allocations' => ['ID','UUID_PAYMENT','UUID_FACTURA','IMPORT_ASSIGNAT','TIPUS_ASSIGNACIO'],
    ];
    private HistoricalStudentEconomicReconstructor $reconstructor;
    public function __construct() { $this->reconstructor = new HistoricalStudentEconomicReconstructor(); }

    /** Only a narrow argument contract, so no unexpected DB connection/flags. */
    public function run(array $args): array
    {
        $opts = $this->arguments($args);
        $key = getenv('UC011_HISTORY_HMAC_KEY');
        if (!is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('HMAC_SECRET_REQUIRED');
        }
        $paths = [];
        foreach (self::SOURCES as $name => $_) {
            $paths[$name] = $this->privateReadable($opts[$name]);
        }
        $eventPath = isset($opts['lifecycle']) ? $this->privateReadable($opts['lifecycle']) : null;
        $manifestPath = $this->privateReadable($opts['manifest']);
        $manifest = json_decode((string)file_get_contents($manifestPath), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || ($manifest['contract'] ?? null) !== 'UC011-HISTORY-EXPORTS-V1'
            || !is_array($manifest['sha256'] ?? null)
            || !is_string($manifest['gestio_source_sha256'] ?? null)
            || !is_string($manifest['sif_source_sha256'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D',$manifest['gestio_source_sha256'])
            || !preg_match('/^[a-f0-9]{64}$/D',$manifest['sif_source_sha256'])) {
            throw new RuntimeException('INVALID_PINNED_SOURCE_MANIFEST');
        }
        if ($eventPath !== null) $paths['lifecycle'] = $eventPath;
        $sourceHashes = [];
        foreach ($paths as $name => $path) {
            $expected = $manifest['sha256'][$name] ?? null;
            if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/D',$expected)!==1) {
                throw new RuntimeException('MISSING_SOURCE_SHA256');
            }
            $actual = hash_file('sha256', $path);
            if (!is_string($actual) || !hash_equals($expected,$actual)) {
                throw new RuntimeException('SOURCE_SHA256_MISMATCH');
            }
            $sourceHashes[$name] = $actual;
        }
        $batchSize = (int)($opts['batch-size'] ?? '200');
        $startBatch = (int)($opts['start-batch'] ?? '1');
        $maxBatches = (int)($opts['max-batches'] ?? '999999');
        if ($batchSize < 1 || $batchSize > 1000 || $startBatch < 1 || $maxBatches < 1) {
            throw new RuntimeException('INVALID_BATCH_WINDOW');
        }
        $snapshotHash = hash('sha256',json_encode([$sourceHashes,
            $manifest['gestio_source_sha256'],$manifest['sif_source_sha256'],
            HistoricalStudentEconomicReconstructor::CONTRACT,
            // Disjoint resumed windows must use the same grouping geometry:
            // changing batch-size changes which students live in each batch.
            $batchSize,
            // Bind pseudonymization without ever serializing the HMAC secret.
            hash_hmac('sha256','UC011-STUDENT-OUTPUT-KEY-BINDING-V1',$key)
        ],JSON_THROW_ON_ERROR));
        // Inspect the complete source before creating any private output
        // directory or publishing a batch. Otherwise duplicate enrollment IDs
        // with different DNI can attribute the same SIF allocation to two
        // distinct student projections; a later duplicate could appear after
        // earlier batches had already been published.
        $sourceIds=$this->preflightInscriptionSource($paths['inscriptions'],$sourceHashes['inscriptions']);
        $rows = [];
        foreach (['invoices','relations','payments','allocations'] as $type) {
            $rows[$type] = $this->csv($paths[$type],self::SOURCES[$type],150000);
        }
        $lifecycle = $eventPath === null ? [] : $this->csv($eventPath,
            ['kind','source_enrollment_id','target_enrollment_id','amount','date','evidence_sha256','evidence_ref'],200000);
        $payByUuid = []; $invoiceByUuid = []; $relationsByEnrollment = []; $relationsByInvoice = [];
        $allocsByInvoice = []; $allocationIds = []; $paymentTotals = []; $invoiceGroupCandidates = [];
        foreach ($rows['invoices'] as $r) {
            if (isset($invoiceByUuid[$r['UUID_FACTURA']])) throw new RuntimeException('DUPLICATE_SIF_INVOICE');
            $invoiceByUuid[$r['UUID_FACTURA']] = $r;
        }
        foreach ($rows['relations'] as $r) {
            if (!isset($invoiceByUuid[$r['UUID_FACTURA']])) throw new RuntimeException('ORPHAN_SIF_INVOICE_RELATION');
            if ($r['SOURCE_TYPE']==='INSCRIPCIO' && $r['RELATION_TYPE']==='ORIGIN') {
                // Both SQL and CSV may present the same numeric ID as 11 or
                // 00011. Never index an SIF origin with a noncanonical key.
                // An unknown ID in a supposedly complete source snapshot must
                // fail before publishing any economic projection.
                $sourceId=HistoricalStudentHistorySourcePreflight::requireKnownId(
                    $r['SOURCE_ID']??null,$sourceIds
                );
                $r['SOURCE_ID']=(string)$sourceId;
                $relationsByEnrollment[$sourceId][$r['UUID_FACTURA']] = true;
                $relationsByInvoice[$r['UUID_FACTURA']][] = $r;
            }
            if ($r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES' && $r['RELATION_TYPE']==='HISTORIC_LINK'
                && $r['FACTURA_RELACIONADA']!=='' && $r['FACTURA_RELACIONADA']!=='0') {
                $invoiceGroupCandidates[$r['FACTURA_RELACIONADA']][$r['UUID_FACTURA']] = true;
            }
        }
        foreach ($rows['payments'] as $r) {
            if (isset($payByUuid[$r['UUID_PAYMENT']])) throw new RuntimeException('DUPLICATE_SIF_PAYMENT');
            $payByUuid[$r['UUID_PAYMENT']] = $r;
        }
        foreach ($rows['allocations'] as $r) {
            // A SIF allocation ID is a global numeric primary key: "1" and
            // "0001" in CSV are the same ID. Checking raw strings lets an
            // aliased duplicate cross student scopes and escape the local
            // reconstructor's per-student duplicate check.
            $allocationId = HistoricalStudentHistorySourcePreflight::canonicalId(
                $r['ID'] ?? null
            );
            if (isset($allocationIds[$allocationId])) throw new RuntimeException('DUPLICATE_SIF_ALLOCATION');
            $allocationIds[$allocationId] = true;
            if (!isset($payByUuid[$r['UUID_PAYMENT']])) throw new RuntimeException('ORPHAN_SIF_ALLOCATION_PAYMENT');
            if (!isset($invoiceByUuid[$r['UUID_FACTURA']])) throw new RuntimeException('ORPHAN_SIF_ALLOCATION_INVOICE');
            $amount = $this->reconstructor->money($r['IMPORT_ASSIGNAT']);
            if ($amount <= 0) throw new RuntimeException('INVALID_SIF_ALLOCATION_AMOUNT');
            $paymentTotals[$r['UUID_PAYMENT']] = ($paymentTotals[$r['UUID_PAYMENT']] ?? 0) + $amount;
            $allocsByInvoice[$r['UUID_FACTURA']][] = $r;
        }
        $unallocatedPayments = 0;
        foreach ($payByUuid as $uuid => $r) {
            $total = $this->reconstructor->money($r['IMPORT']);
            if ($total <= 0 || ($paymentTotals[$uuid] ?? 0) > $total) {
                throw new RuntimeException('SIF_PAYMENT_CONSERVATION_FAILED');
            }
            if (($paymentTotals[$uuid] ?? 0) !== $total) $unallocatedPayments++;
        }
        $lifecycleByEnrollment = [];
        foreach ($lifecycle as $r) {
            $id=HistoricalStudentHistorySourcePreflight::requireKnownId(
                $r['source_enrollment_id']??null,$sourceIds
            );
            $r['source_enrollment_id']=(string)$id;
            $lifecycleByEnrollment[$id][] = $r;
        }
        // No directory should be created until SIF invoice/origin/payment
        // integrity and lifecycle references have passed global preflight.
        $out = isset($opts['write-private']) ? $this->privateDirectory($opts['write-private']) : null;
        $counts = ['students'=>0,'enrollments'=>0,'student_reconstruction_errors'=>0,
            'issues'=>0,'exact_sif_allocations'=>0,'group_only_invoice_candidates'=>0,
            'invalid_identity_enrollments'=>0,'unallocated_sif_payments'=>$unallocatedPayments,
            'reconstruction_error_codes'=>[],
            'batches_written'=>0,'batches_reused'=>0,'batches_recovered'=>0];
        $subjectsSeen = []; $batchItems = []; $batchNumber = 1; $hasMore = false;
        $lastGroupToken = null; $studentRows = [];
        $handle = $this->csvStream($paths['inscriptions'],self::SOURCES['inscriptions']);
        try {
            while (($r=$this->nextCsv($handle))!==null) {
                $id=HistoricalStudentHistorySourcePreflight::requireKnownId(
                    $r['ID']??null,$sourceIds
                );
                $r['ID']=(string)$id;
                $dni = strtoupper(trim($r['DNI']));
                $validDni = preg_match('/^[A-Z0-9]{5,15}$/D',$dni)===1;
                $token = $validDni ? 'DNI|'.$dni : 'INVALID_ID|'.$id;
                if ($lastGroupToken !== null && $token !== $lastGroupToken) {
                    $this->handleStudent($studentRows,$lastGroupToken,$key,$subjectsSeen,
                        $relationsByEnrollment,$relationsByInvoice,$invoiceByUuid,$payByUuid,
                        $allocsByInvoice,$paymentTotals,$lifecycleByEnrollment,$invoiceGroupCandidates,$counts,$batchItems);
                    if(count($batchItems)===$batchSize){
                        $this->finishBatch($batchItems,$batchNumber,$startBatch,$maxBatches,
                            $snapshotHash,$out,$counts);
                        $batchNumber++;$batchItems=[];
                    }
                    if($batchNumber >= $startBatch+$maxBatches){$hasMore=true;break;}
                    $studentRows=[];
                }
                $lastGroupToken=$token;
                // The raw identity is used only to group and HMAC; never serialized.
                unset($r['DNI']);
                $studentRows[]=$r;
                if(count($studentRows)>20000)throw new RuntimeException('UNBOUNDED_STUDENT_INSCRIPTIONS');
            }
            if(!$hasMore && $studentRows!==[] && $lastGroupToken!==null) {
                $this->handleStudent($studentRows,$lastGroupToken,$key,$subjectsSeen,
                    $relationsByEnrollment,$relationsByInvoice,$invoiceByUuid,$payByUuid,
                    $allocsByInvoice,$paymentTotals,$lifecycleByEnrollment,$invoiceGroupCandidates,$counts,$batchItems);
            }
            if($batchItems!==[]) $this->finishBatch($batchItems,$batchNumber,$startBatch,$maxBatches,
                $snapshotHash,$out,$counts);
        } finally { fclose($handle['fp']); }
        return [
            'contract'=>HistoricalStudentEconomicReconstructor::CONTRACT,
            'mode'=>$out===null?'DRY_RUN':'PRIVATE_READ_MODEL_ONLY',
            'read_only_source'=>true,'db_write'=>false,'sif_payment_write'=>false,
            'aeat_write'=>false,'authoritative_balance'=>false,'snapshot_sha256'=>$snapshotHash,
            'batches_scanned'=>$batchNumber,'truncated_window'=>$hasMore,
            'counts'=>$counts,'fully_reconciled'=>false,
            'environment_validation'=>'NOT_EXECUTED'
        ];
    }

    private function preflightInscriptionSource(string $path,string $expectedSha256):array
    {
        $sourceIds=[];
        $handle=$this->csvStream($path,self::SOURCES['inscriptions']);
        try {
            $rows=(function () use ($handle,&$sourceIds):\Generator {
                while(($row=$this->nextCsv($handle))!==null){
                    // Retain only technical IDs: never a DNI, payment or
                    // amount, and use the same canonicalization as every
                    // SIF/lifecycle lookup in this run.
                    $sourceIds[HistoricalStudentHistorySourcePreflight::canonicalId(
                        $row['ID']??null
                    )]=true;
                    yield $row;
                }
            })();
            HistoricalStudentHistorySourcePreflight::inspect($rows);
        } finally {
            fclose($handle['fp']);
        }
        // A frozen reviewed snapshot is still required. Rehashing after the
        // full validation pass catches accidental source edits during preflight.
        $actual=hash_file('sha256',$path);
        if(!is_string($actual)||!hash_equals($expectedSha256,$actual)){
            throw new RuntimeException('SOURCE_SHA256_MISMATCH');
        }
        return $sourceIds;
    }

    private function handleStudent(array $enrollments,string $identity,string $secret,array &$seen,
        array $relationsByEnrollment,array $relationsByInvoice,array $invoiceByUuid,
        array $payByUuid,array $allocsByInvoice,array $paymentTotals,array $lifecycleByEnrollment,
        array $invoiceGroupCandidates,array &$counts,array &$output):void
    {
        $subject = hash_hmac('sha256','UC011-STUDENT|'.$identity,$secret);
        if (isset($seen[$subject])) throw new RuntimeException('INPUT_NOT_GROUPED_BY_STUDENT');
        $seen[$subject]=true;
        $counts['students']++;
        $counts['enrollments']+=count($enrollments);
        if (str_starts_with($identity,'INVALID_ID|')) $counts['invalid_identity_enrollments']++;
        $uuids=[]; $life=[]; $groups=[];
        foreach ($enrollments as $r) {
            foreach(array_keys($relationsByEnrollment[$r['ID']]??[]) as $u)$uuids[$u]=true;
            foreach($lifecycleByEnrollment[$r['ID']]??[] as $e)$life[]=$e;
            $group=$r['FACTURA_RELACIONADA'];
            if ($group!==''&&$group!=='0') {
                $groups[$r['ID']] = count($invoiceGroupCandidates[$group]??[]);
            }
        }
        $contextRel=[];$invoices=[];$allocations=[];$payments=[];
        foreach (array_keys($uuids) as $uuid) {
            foreach ($relationsByInvoice[$uuid]??[] as $x)$contextRel[]=$x;
            $invoices[]=$invoiceByUuid[$uuid];
            foreach ($allocsByInvoice[$uuid]??[] as $x) {
                $allocations[]=$x;
                $payments[$x['UUID_PAYMENT']]=$payByUuid[$x['UUID_PAYMENT']];
            }
        }
        // The global sum was computed before any student was read, over all
        // invoice allocations in the pinned SIF export. Do not fabricate
        // conservation from a single student's filtered invoice rows.
        $paymentConservation = [];
        foreach (array_keys($payments) as $paymentUuid) {
            $paymentConservation[$paymentUuid] = $paymentTotals[$paymentUuid] ?? 0;
        }
        try {
            $projection=$this->reconstructor->reconstruct([
                'student_key'=>$subject,'enrollments'=>$enrollments,
                'relations'=>$contextRel,'invoices'=>$invoices,
                'payments'=>array_values($payments),'allocations'=>$allocations,
                'payment_allocation_totals_cents'=>$paymentConservation,
                'lifecycle'=>$life,
            ]);
            $extra=[];
            foreach($projection['enrollments'] as $s){
                $candidate=$groups[$s['enrollment_id']]??0;
                if($candidate>0&&$s['sif_invoice_uuids']===[]){
                    $extra[]=['enrollment_id'=>$s['enrollment_id'],
                        'code'=>'GROUP_INVOICE_NOT_AN_ENROLLMENT_LINK'];
                }
            }
            $counts['group_only_invoice_candidates']+=count($extra);
            $projection['issues']=array_merge($projection['issues'],$extra);
            $projection['projection_sha256']=hash('sha256',json_encode(
                array_diff_key($projection,['projection_sha256'=>true]),
                JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            $counts['issues']+=count($projection['issues']);
            $counts['exact_sif_allocations']+=count(array_filter($projection['events'],
                static fn(array $e):bool=>str_starts_with($e['type'],'SIF_')));
            $output[]=$projection;
        } catch (\Throwable $e) {
            $counts['student_reconstruction_errors']++;
            $errorCode = $e instanceof \InvalidArgumentException && preg_match('/^[A-Z][A-Z0-9_]{2,80}$/D', $e->getMessage()) === 1
                ? $e->getMessage() : 'UNKNOWN_RECONSTRUCTION_FAILURE';
            $counts['reconstruction_error_codes'][$errorCode] = ($counts['reconstruction_error_codes'][$errorCode] ?? 0) + 1;
            $output[]=['contract'=>HistoricalStudentEconomicReconstructor::CONTRACT,
                'student_key'=>$subject,'read_only'=>true,'ready_for_import'=>false,
                'error_code'=>'STUDENT_RECONSTRUCTION_REVIEW_REQUIRED',
                'record_count'=>count($enrollments),'issues'=>['INVALID_STUDENT_HISTORY']];
        }
    }

    private function finishBatch(array $items,int $batch,int $start,int $max,string $fingerprint,
        ?string $out,array &$counts):void
    {
        if($batch<$start||$batch>=$start+$max)return;
        if($out===null)return;
        $name='batch-'.str_pad((string)$batch,6,'0',STR_PAD_LEFT);
        $json='';
        foreach($items as $row)$json.=json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        $digest=hash('sha256',$json);
        $manifest=['contract'=>'UC011-STUDENT-BATCH-V1','source_fingerprint_sha256'=>$fingerprint,
            'batch'=>$batch,'count'=>count($items),'jsonl_sha256'=>$digest,
            'read_only'=>true,'ledger_written'=>false,'fully_reconciled'=>false];
        $manifestJson=json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        // One locked, immutable publication of intent + JSONL + manifest.
        // Only a byte-identical, provenance-pinned interrupted batch may resume.
        // A legacy complete pair is reused; an unpinned orphan fails closed.
        $state=HistoricalStudentPrivateBatchPairPublisher::publishOrReuse(
            $out,$name,$json,$manifestJson
        );
        if($state===HistoricalStudentPrivateBatchPairPublisher::REUSED){
            $counts['batches_reused']++;
        }elseif($state===HistoricalStudentPrivateBatchPairPublisher::RECOVERED){
            $counts['batches_recovered']++;
        }else{
            $counts['batches_written']++;
        }
    }
    private function arguments(array $args):array
    {
        $allowed=array_merge(array_keys(self::SOURCES),['manifest','lifecycle',
            'write-private','batch-size','start-batch','max-batches']);
        $opts=[];
        foreach($args as $arg){
            if(!preg_match('/^--([a-z-]+)=(.*)$/D',(string)$arg,$m)
                ||!in_array($m[1],$allowed,true)||isset($opts[$m[1]])||$m[2]==='') {
                throw new RuntimeException('INVALID_UC011_CLI_ARGUMENT');
            }
            $opts[$m[1]]=$m[2];
        }
        foreach(array_merge(array_keys(self::SOURCES),['manifest']) as $required){
            if(!isset($opts[$required]))throw new RuntimeException('MISSING_UC011_CLI_ARGUMENT');
        }
        foreach(['batch-size','start-batch','max-batches'] as $number){
            if(isset($opts[$number])&&!preg_match('/^[1-9][0-9]{0,5}$/D',$opts[$number])) {
                throw new RuntimeException('INVALID_BATCH_NUMBER');
            }
        }
        return $opts;
    }
    private function privateReadable(string $input):string
    {
        // Realpath alone hides a symlinked source inside a DocumentRoot.
        // Reject lexical aliases and any symlink component before opening it.
        if (!$this->privateInputPath($input)) {
            throw new RuntimeException('PRIVATE_SOURCE_FILE_UNAVAILABLE');
        }
        $path=realpath($input);
        if($path===false||!is_file($path)||!is_readable($path)||!$this->privatePath($path)) {
            throw new RuntimeException('PRIVATE_SOURCE_FILE_UNAVAILABLE');
        }
        return $path;
    }
    private function privateDirectory(string $input):string
    {
        if(!str_starts_with($input,'/'))throw new RuntimeException('ABSOLUTE_PRIVATE_OUTPUT_REQUIRED');
        // No mkdir is permitted until the supplied path and all existing
        // ancestors have been checked. The previous code could create a
        // directory in the checkout and reject it only *after* creation.
        if (!$this->privateInputPath($input)) {
            throw new RuntimeException('UNSAFE_PRIVATE_DIRECTORY');
        }
        if(!is_dir($input)&&!@mkdir($input,0700,true))throw new RuntimeException('PRIVATE_OUTPUT_DIRECTORY_UNAVAILABLE');
        $path=realpath($input);
        if($path===false||!$this->privateInputPath($input)||!$this->privatePath($path)
            ||!is_writable($path)|| (fileperms($path)&0077)!==0) {
            throw new RuntimeException('UNSAFE_PRIVATE_DIRECTORY');
        }
        return $path;
    }
    /**
     * Private UC-011 path contract: absolute, no "."/".." segments,
     * no symlinks (including parent folders), and no lexical checkout/public
     * alias. Checking the lexical path protects paths whose realpath points
     * outside the checkout despite being reachable from DocumentRoot.
     */
    private function privateInputPath(string $input):bool
    {
        if (!str_starts_with($input,'/') || !$this->privatePath($input)) return false;
        $parts=explode('/',substr($input,1));
        $cursor='';
        foreach($parts as $part) {
            if ($part===''||$part==='.'||$part==='..') return false;
            $cursor.='/'.$part;
            if (is_link($cursor)) return false;
        }
        return true;
    }
    private function privatePath(string $path):bool
    {
        $repo=realpath(dirname(__DIR__,2));
        $public=realpath(dirname(__DIR__).'/public');
        foreach([$repo,$public,'/var/www/html'] as $prefix) {
            if($prefix!==false&&($path===$prefix||str_starts_with($path,$prefix.'/')))return false;
        }
        return str_starts_with($path,'/');
    }
    private function csv(string $path,array $required,int $limit):array
    {
        $h=$this->csvStream($path,$required);$rows=[];
        try{while(($r=$this->nextCsv($h))!==null){
            if(count($rows)>=$limit)throw new RuntimeException('CSV_ROW_LIMIT_EXCEEDED');
            $rows[]=$r;
        }}finally{fclose($h['fp']);}
        return $rows;
    }
    private function csvStream(string $path,array $required):array
    {
        $fp=@fopen($path,'r');if(!is_resource($fp))throw new RuntimeException('CSV_SOURCE_FAILED');
        $header=fgetcsv($fp,65536,',','"','');
        if(!is_array($header)){fclose($fp);throw new RuntimeException('CSV_MISSING_HEADER');}
        $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
        if(count(array_unique($header))!==count($header)||array_diff($required,$header)){
            fclose($fp);throw new RuntimeException('CSV_COLUMN_CONTRACT_MISMATCH');
        }
        return ['fp'=>$fp,'header'=>$header,'required'=>$required];
    }
    private function nextCsv(array $h):?array
    {
        $record=fgetcsv($h['fp'],65536,',','"','');
        if($record===false)return null;
        if(count($record)!==count($h['header']))throw new RuntimeException('CSV_ROW_SHAPE_MISMATCH');
        $row=array_combine($h['header'],$record);if(!is_array($row))throw new RuntimeException('CSV_ROW_INVALID');
        $result=[];
        foreach($h['required'] as $name)$result[$name]=$row[$name];
        return $result;
    }
}

try {
    $result=(new Uc011HistoricalStudentEconomyBatchRunner())->run(array_slice($argv,1));
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";
    exit(0);
} catch (\Throwable $e) {
    // No customer data, SQL, file paths, UUIDs or untrusted exception strings.
    $safe=['INVALID_UC011_CLI_ARGUMENT','MISSING_UC011_CLI_ARGUMENT','INVALID_BATCH_NUMBER',
        'HMAC_SECRET_REQUIRED','SOURCE_SHA256_MISMATCH','MISSING_SOURCE_SHA256',
        'INVALID_PINNED_SOURCE_MANIFEST','CSV_COLUMN_CONTRACT_MISMATCH',
        'CSV_ROW_SHAPE_MISMATCH','INPUT_NOT_GROUPED_BY_STUDENT','IMMUTABLE_BATCH_CONFLICT',
        'SIF_PAYMENT_CONSERVATION_FAILED','DUPLICATE_SIF_PAYMENT',
        'DUPLICATE_SIF_ALLOCATION','DUPLICATE_SIF_INVOICE','ORPHAN_SIF_ALLOCATION_PAYMENT',
        'ORPHAN_SIF_ALLOCATION_INVOICE','ORPHAN_SIF_INVOICE_RELATION',
        'INVALID_BATCH_WINDOW','UNSAFE_PRIVATE_DIRECTORY',
        'INVALID_PRIVATE_BATCH_MANIFEST','UNSAFE_PRIVATE_BATCH_DIRECTORY','PRIVATE_BATCH_LOCK_FAILED',
        'INVALID_SOURCE_ENROLLMENT_ROW','INVALID_SOURCE_ENROLLMENT_ID',
        'DUPLICATE_SOURCE_ENROLLMENT_ID','SOURCE_ENROLLMENT_IDS_NOT_ORDERED',
        'EMPTY_SOURCE_ENROLLMENT_EXPORT','UNBOUNDED_STUDENT_INSCRIPTIONS',
        'ORPHAN_SOURCE_ENROLLMENT_LINK','INVALID_PRIVATE_BATCH_RECORD'];
    $code=in_array($e->getMessage(),$safe,true)?$e->getMessage():'UC011_HISTORY_BATCH_FAILED';
    echo json_encode(['ok'=>false,'dry_run_only'=>true,'no_db_write'=>true,'error_code'=>$code],JSON_THROW_ON_ERROR),"\n";
    exit(2);
}
