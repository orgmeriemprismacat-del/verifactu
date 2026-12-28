<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/** FTP/cron bridge on the separately controlled source authority installation.
 * No signing key or approval roster belongs on PAY. Inputs are explicitly
 * approved at that authority; no automatic grant/ownership from enrollment,
 * charge, callback or invoice. All DB transactions are read/revalidate/rollback.
 */
final class Fac044AuthorityBatch
{
    private array $readDigests=[];
    private string $step='input';
    private string $root;
    private string $purpose;
    private \OpenSSLAsymmetricKey $key;

    /**
     * The shared PAY loader deliberately accepts SIF_* (and legacy auxiliary
     * namespaces), not FAC044_SOURCE_ISSUER_*. Only a separately deployed
     * authority CLI may load these three existing settings from its own INI.
     * Never choose a default value, overwrite a conflicting environment or
     * change the runtime-secrets file, and never broaden PAY's allowlist.
     */
    public static function loadAuthoritySettings(?Fac044CronStatus $bootstrap=null):void
    {
        if (PHP_SAPI!=='cli') throw new \LogicException('Private source CLI only');
        $explicit=getenv('SIF_RUNTIME_SECRETS_FILE');
        $app=dirname(__DIR__,2);
        $candidates=is_string($explicit)&&trim($explicit)!==''
            ?[trim($explicit)]:[$app.'/private/config/runtime-secrets.ini',dirname($app).'/private/config/runtime-secrets.ini'];
        $existing=array_values(array_filter($candidates,'is_file'));
        $bootstrap?->report('RUNNING','authority_ini_selection',['ini_candidates_found'=>count($existing),
            'explicit_ini_path'=>is_string($explicit)&&trim($explicit)!=='']);
        if (count($existing)>1) throw new \RuntimeException('Ambiguous authority configuration');
        if ($existing===[]) return; // env-only deployment
        $path=$existing[0];
        $bootstrap?->report('RUNNING','authority_ini_directory');
        RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname($path));
        $mode=@fileperms($path);
        $bootstrap?->report('RUNNING','authority_ini_read',['ini_readable'=>is_readable($path),
            'ini_private_mode'=>is_int($mode)&&($mode&0077)===0,'ini_symlink'=>is_link($path)]);
        $bytes=RefundRegistrationEvidenceSource::readPrivateFile($path,1048576);
        $bootstrap?->report('RUNNING','authority_ini_parse');
        $values=@parse_ini_string($bytes,false,INI_SCANNER_RAW);
        if (!is_array($values)) throw new \RuntimeException('Authority configuration unavailable');
        foreach (['FAC044_SOURCE_ISSUER_DEV','FAC044_SOURCE_ISSUER_PURPOSE','FAC044_SOURCE_ISSUER_PRIVATE_DIR'] as $name) {
            if (!array_key_exists($name,$values)) continue;
            $value=$values[$name];
            $current=getenv($name);
            $bootstrap?->report('RUNNING',match($name) {
                'FAC044_SOURCE_ISSUER_DEV'=>'authority_ini_gate',
                'FAC044_SOURCE_ISSUER_PURPOSE'=>'authority_ini_purpose',
                'FAC044_SOURCE_ISSUER_PRIVATE_DIR'=>'authority_ini_private_dir',
            },['ini_value_present'=>is_string($value)&&$value!=='',
                'environment_value_present'=>$current!==false,'environment_matches_ini'=>$current===false||$current===$value]);
            self::need(is_string($value)&&$value!==''&&preg_match('/[\x00-\x1f\x7f]/D',$value)!==1);
            self::need($current===false||$current===$value);
            if ($current===false&&!putenv($name.'='.$value)) throw new \RuntimeException('Authority configuration unavailable');
        }
    }

    private static function need(bool $ok):void
    {
        if (!$ok) throw new \DomainException('FAC044 authority source input unavailable or changed');
    }

    private function __construct(string $root,string $purpose,?\Closure $progress=null,bool $requestOnly=false)
    {
        self::need(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'
            &&getenv('FAC044_SOURCE_ISSUER_DEV')==='1'&&in_array($purpose,['REQUEST','OWNERSHIP'],true));
        if ($progress!==null) $progress('authority_key_custody');
        $this->root=self::privateDir($root);
        // No key may share either PAY published queue. The authority
        // installation/account itself must be independent of PAY.
        foreach (['fac044-course-owner','fac044-intake'] as $name) {
            $pay=dirname(__DIR__,2).'/private/'.$name;
            self::need($this->root!==$pay&&!str_starts_with($this->root,$pay.'/'));
        }
        $this->purpose=$purpose;
        $other=$purpose==='REQUEST'?'ownership':'request';
        self::need(!file_exists($this->root.'/'.$other.'.pem')&&!is_link($this->root.'/'.$other.'.pem'));
        if ($progress!==null) $progress('authority_private_key_read');
        $key=@openssl_pkey_get_private($this->read($this->root.'/'.strtolower($purpose).'.pem',32768));
        self::need($key instanceof \OpenSSLAsymmetricKey);
        if ($progress!==null) $progress('authority_pinned_key_match');
        Fac044CourseOwnerSourceIssuer::assertKey($purpose,$key,$requestOnly);
        $this->key=$key;
    }

    private static function privateDir(string $dir):string
    {
        $path=RefundRegistrationEvidenceSource::assertPrivateDirectory($dir);
        self::need((fileperms($path)&0077)===0);
        return $path;
    }

    /** All named subdirectories are fixed by the code, never input JSON. */
    private function dir(string $name):string {return self::privateDir($this->root.'/'.$name);}

    private function read(string $path,int $limit):string
    {
        clearstatcache(true,$path);
        $info=@lstat($path);
        self::need(is_array($info)&&($info['mode']&0170000)===0100000
            &&($info['nlink']??null)===1);
        $bytes=RefundRegistrationEvidenceSource::readPrivateFile($path,$limit);
        $digest=hash('sha256',$bytes);
        self::need(!isset($this->readDigests[$path])||$this->readDigests[$path]===[$digest,$limit]);
        $this->readDigests[$path]=[$digest,$limit];
        return $bytes;
    }

    private function json(string $path,int $limit=32768):array
    {
        $data=json_decode($this->read($path,$limit),true,24,JSON_THROW_ON_ERROR);
        self::need(is_array($data));
        return $data;
    }

    private function approvalEvidence(array $record):string
    {
        $hash=$record['evidence_sha256']??null;
        self::need(CourseReceiptOwnershipJournal::sha($hash));
        return $this->read($this->dir('evidence').'/'.$hash.'.source',4*1024*1024);
    }

    /** Reject approval/roster/private key changes during the read and sign.
     * The issued grant still has its original (at most 15-minute) lifetime. */
    private function unchanged():void
    {
        foreach ($this->readDigests as $path=>[$digest,$limit])
            self::need(hash_equals($digest,hash('sha256',$this->read($path,$limit))));
    }

    private static function inputs(string $dir,bool $course):array
    {
        $files=[];$scanned=0;
        foreach (new \FilesystemIterator($dir,\FilesystemIterator::SKIP_DOTS) as $entry) {
            if (++$scanned>5000) throw new \RuntimeException('FAC044 source scan limit');
            $name=$entry->getFilename();
            if (!str_ends_with($name,'.json')) continue;
            $id=substr($name,0,-5);
            if ($course?!CourseReceiptOwnershipJournal::sha($id):!CourseReceiptOwnershipJournal::uuid($id)) continue;
            $files[$id]=$entry->getPathname();
            if (count($files)>100) throw new \RuntimeException('FAC044 source batch limit');
        }
        ksort($files,SORT_STRING);
        return $files;
    }

    /** A private run directory contains only outputs of this execution.
     * Never treat an old output or a partial file as a fresh signature. */
    private static function write(string $dir,string $name,string $bytes,bool $replace=false):void
    {
        $path=$dir.'/'.$name;
        clearstatcache(true,$path);
        if (is_link($path)||(!$replace&&file_exists($path))) throw new \RuntimeException('Unsafe FAC044 output');
        $tmp=$dir.'/fac044-'.bin2hex(random_bytes(16)).'.tmp';
        $mask=umask(0077);
        try {$f=@fopen($tmp,'x+b');} finally {umask($mask);}
        if ($f===false) throw new \RuntimeException('FAC044 output unavailable');
        try {
            try {
                if (fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))
                    throw new \RuntimeException('FAC044 output uncertain');
            } finally {fclose($f);}
            if (!rename($tmp,$path)) throw new \RuntimeException('FAC044 output acknowledgement unavailable');
        } finally {if (is_file($tmp)) @unlink($tmp);}
    }

    private static function lock(string $root,string $name)
    {
        $path=$root.'/'.$name.'.lock';
        if (is_link($path)) throw new \RuntimeException('Unsafe FAC044 lock');
        $mask=umask(0077);
        try {$f=@fopen($path,'c+b');} finally {umask($mask);}
        if ($f===false) throw new \RuntimeException('FAC044 lock unavailable');
        $opened=fstat($f);$current=@lstat($path);
        if (!is_array($opened)||!is_array($current)||$opened['ino']!==$current['ino']
            ||$opened['dev']!==$current['dev']||($opened['mode']&0170000)!==0100000
            ||($opened['mode']&0077)!==0||$opened['nlink']!==1) {
            fclose($f);throw new \RuntimeException('Unsafe FAC044 lock');
        }
        if (!flock($f,LOCK_EX|LOCK_NB)) {fclose($f);return null;}
        return $f;
    }

    private static function transaction(PDO $sif,?PDO $web,\Closure $work):array
    {
        if ($sif->inTransaction()||($web!==null&&$web->inTransaction()))
            throw new \LogicException('FAC044 source connection already in transaction');
        try {
            if (!$sif->beginTransaction()||($web!==null&&!$web->beginTransaction()))
                throw new \RuntimeException('FAC044 source transaction unavailable');
            if ($web===null) CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
            else CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            $result=$work();
            if ($web===null) CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
            else CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            return $result;
        } finally {
            $error=null;
            foreach ([$web,$sif] as $db) {
                try {
                    if ($db!==null&&$db->inTransaction()&&(!$db->rollBack()||$db->inTransaction()))
                        throw new \RuntimeException('FAC044 source rollback uncertain');
                } catch (\Throwable $e) {$error??=$e;}
            }
            if ($error!==null) throw $error;
        }
    }

    private function course(string $id,string $path,PDO $db):array
    {
        $reference='fac044-owner-source-v1:'.$id;
        $this->step='source_input';$input=$this->json($path);
        if ($this->purpose==='REQUEST') {
            $this->step='grant_original_evidence';$evidence=$this->approvalEvidence($input);
            $this->step='request_scope_and_signature';
            return self::transaction($db,null,fn()=>Fac044CourseOwnerSourceIssuer::request(
                $db,$reference,$input,$evidence,$this->key));
        }
        $this->step='owner_approval';$record=$this->json($this->dir('course-owner-proofs').'/'.$id.'.json');
        $this->step='owner_original_evidence';$evidence=$this->approvalEvidence($record);
        $this->step='owner_scope_and_signature';
        return self::transaction($db,null,fn()=>Fac044CourseOwnerSourceIssuer::ownership(
            $db,$reference,$input,$record,$evidence,$this->key));
    }

    private function prepareIntake(string $id,string $path,PDO $sif,PDO $web):array
    {
        self::need($this->purpose==='REQUEST');
        $this->step='commercial_decision';$entry=$this->json($path,1048576);
        self::need(count($entry)===2);
        $native=isset($entry['approval_id']);
        if ($native) {
            self::need(is_string($entry['approval_id'])&&is_array($entry['grants']??null));
            $grants=$this->json($this->root.'/native-reduction-grants.json');
            self::need(PendingRefundIntakePreparation::nativeGrants($grants)
                ===PendingRefundIntakePreparation::nativeGrants($entry['grants']));
            $this->step='native_decision_and_live_scope';
            $draft=self::transaction($sif,$web,fn()=>PendingRefundIntakePreparation::prepareNativeReduction(
                $sif,$web,$entry['approval_id'],$grants));
        } else {
            self::need(is_array($entry['decision']??null)&&is_array($entry['protection']??null));
            PendingRefundIntakePreparation::nativeGrants($entry['decision']['grants']??[]);
            // No default business reason, amount or grants. Only actual
            // case candidates proposed by the commercial source owner.
            $this->step='commercial_live_scope';
            $draft=self::transaction($sif,$web,fn()=>PendingRefundIntakePreparation::prepare(
                $sif,$web,$entry['decision'],$entry['protection']));
        }
        self::need(($draft['request_id']??null)===$id&&($draft['status']??null)==='UNSIGNED_FOR_INDEPENDENT_REVIEW');
        return $draft['pair'];
    }

    /** REQUEST may prepare and sign a native reduction in one run, but only
     * from an explicit independent approval for the real UC090 journal.
     * Ordinary excess/duplicate approvals still require the exact reviewed
     * draft bytes. OWNERSHIP still signs separately; no PAY publication here. */
    private function signNativeIntake(string $id,string $path,PDO $sif,PDO $web):array
    {
        self::need($this->purpose==='REQUEST');
        $this->step='native_intake_approval';
        $record=$this->json($path);
        $approved=Fac044CourseOwnerSourceIssuer::approval($record,'FAC044_DIRECT_BATCH_APPROVAL_V1',
            $this->approvalEvidence($record),['request_id','purpose','document_sha256','native_approval_id','previous_sha256']);
        self::need($approved['request_id']===$id&&$approved['purpose']==='REQUEST'
            &&is_string($approved['native_approval_id'])&&$approved['document_sha256']===null
            &&($approved['previous_sha256']===null||CourseReceiptOwnershipJournal::sha($approved['previous_sha256'])));
        $grants=$this->json($this->root.'/native-reduction-grants.json');
        $this->step='native_intake_live_scope_and_signature';
        $signed=self::transaction($sif,$web,function()use($id,$approved,$grants,$sif,$web):array {
            $issued=time();
            self::need($approved['valid_until']>=gmdate('Y-m-d H:i:s',$issued+900).'.000000');
            $fresh=PendingRefundIntakePreparation::prepareNativeReduction(
                $sif,$web,$approved['native_approval_id'],$grants,$issued);
            self::need(($fresh['request_id']??null)===$id
                &&($fresh['status']??null)==='UNSIGNED_FOR_INDEPENDENT_REVIEW');
            $pair=$fresh['pair'];
            // Derivation is permitted only by the explicit native UC090
            // approval, exactly as signIntake's native branch. Sign only the
            // REQUEST document; the second authority re-reads both sources.
            return PendingRefundIntakeSourceIssuer::signReviewed($pair,$fresh,'REQUEST',
                hash('sha256',$pair['request']),$this->key);
        });
        return $this->requestResult($signed,$id,$approved['previous_sha256']);
    }

    private function signIntake(string $id,string $path,PDO $sif,PDO $web):array
    {
        $this->step='intake_pair';$pair=$this->json($path,3145728);
        [$decision,$protection,$issued]=PendingRefundIntakeSourceIssuer::inputs($pair);
        PendingRefundIntakePreparation::nativeGrants($decision['grants']??[]);
        self::need(($decision['request_id']??null)===$id
            &&($this->purpose==='REQUEST'||is_string($pair['request_signature']??null)));
        $this->step='intake_approval';$record=$this->json($this->dir('intake-approvals').'/'.$id.'.json');
        $this->step='intake_approval_evidence';
        $approved=Fac044CourseOwnerSourceIssuer::approval($record,'FAC044_DIRECT_BATCH_APPROVAL_V1',
            $this->approvalEvidence($record),['request_id','purpose','document_sha256','native_approval_id','previous_sha256']);
        self::need($approved['request_id']===$id&&$approved['purpose']===$this->purpose
            &&($approved['previous_sha256']===null||CourseReceiptOwnershipJournal::sha($approved['previous_sha256'])));
        $expiry=gmdate('Y-m-d H:i:s',$issued+900).'.000000';
        self::need($approved['valid_until']>=$expiry);
        $native=$approved['native_approval_id']!==null;
        $this->step='intake_live_scope_and_signature';
        $signed=self::transaction($sif,$web,function()use($pair,$decision,$protection,$issued,$approved,$native,$sif,$web):array {
            if ($native) {
                // Reuse the native UC090 decision journal and each authority's
                // separately approved grant roster. No generated reduction.
                self::need(is_string($approved['native_approval_id'])&&($decision['kind']??null)==='PRICE_REDUCTION'
                    &&($protection['approval_id']??null)===$approved['native_approval_id']
                    &&$approved['document_sha256']===null);
                $grants=$this->json($this->root.'/native-reduction-grants.json');
                $fresh=PendingRefundIntakePreparation::prepareNativeReduction($sif,$web,$approved['native_approval_id'],$grants,$issued);
                $digest=hash('sha256',$fresh['pair'][strtolower($this->purpose)]);
            } else {
                self::need(CourseReceiptOwnershipJournal::sha($approved['document_sha256']));
                $fresh=PendingRefundIntakePreparation::prepare($sif,$web,$decision,$protection,$issued);
                $digest=$approved['document_sha256'];
            }
            // Existing exact digest/signature reconstruction; no replacement
            // of fiscal, receipt, protected amount or current ACL validation.
            return PendingRefundIntakeSourceIssuer::signReviewed($pair,$fresh,$this->purpose,$digest,$this->key);
        });
        if ($this->purpose==='REQUEST') return $this->requestResult($signed,$id,$approved['previous_sha256']);
        $this->step='final_pair';
        PendingRefundApprovedIntake::forPublication($signed,$id,null);
        // Already signed pair, transport only. CAS digest is explicit for
        // renewal; publication will reject any stale/withdrawn request.
        return ['actor'=>null,'previous_sha256'=>$approved['previous_sha256'],
            'pair'=>json_encode($signed,JSON_THROW_ON_ERROR)];
    }

    /** V3 is a final transport envelope from REQUEST, not an owner certificate. */
    private function requestResult(array $signed,string $id,?string $previous):array
    {
        $request=json_decode($signed['request'],true,16,JSON_THROW_ON_ERROR);
        if(($request['schema']??null)!=='FAC044_DIRECT_SOURCE_V3')return $signed;
        PendingRefundApprovedIntake::forPublication($signed,$id,null);
        return ['actor'=>null,'previous_sha256'=>$previous,'pair'=>json_encode($signed,JSON_THROW_ON_ERROR)];
    }

    /**
     * Entry for FTP/Comvive. A status JSON is written even for empty/missing
     * source inputs once private custody is available. There is no assumed
     * stdout, and no new gate. Missing evidence remains REVIEW.
     */
    public static function run(string $stage,?Fac044CronStatus $bootstrap=null):int
    {
        if (PHP_SAPI!=='cli') return 1;
        $root=getenv('FAC044_SOURCE_ISSUER_PRIVATE_DIR');$purpose=getenv('FAC044_SOURCE_ISSUER_PURPOSE');
        $bootstrap?->report('RUNNING','authority_runtime_configuration',[
            'private_dir_configured'=>is_string($root)&&trim($root)!=='',
            'purpose_configured'=>is_string($purpose)&&trim($purpose)!=='',
            'purpose_valid'=>in_array($purpose,['REQUEST','OWNERSHIP'],true),
            'development_environment'=>getenv('SIF_ENV')==='development',
            'existing_issuer_gate_enabled'=>getenv('FAC044_SOURCE_ISSUER_DEV')==='1',
        ]);
        if (!is_string($root)||trim($root)===''||!is_string($purpose)||trim($purpose)===''
            ||!in_array($stage,['course-owner','intake-prepare','intake-sign'],true)) return 1;
        $directoryExists=is_dir($root);
        $mode=$directoryExists?@fileperms($root):false;
        $bootstrap?->report('RUNNING','authority_private_directory',[
            'directory_exists'=>$directoryExists,'directory_private_mode'=>is_int($mode)&&($mode&0077)===0,
            'directory_symlink'=>is_link($root),'directory_writable'=>$directoryExists&&is_writable($root)
        ]);
        $root=self::privateDir($root);
        $bootstrap?->report('RUNNING','authority_batch_lock');
        $lock=self::lock($root,'fac044-'.$stage);
        if ($lock===null) {
            $bootstrap?->report('RUNNING','authority_batch_lock',['already_running'=>true]);
            return 1;
        }
        $bootstrap?->report('RUNNING','authority_worker');
        $run='run-'.bin2hex(random_bytes(16));
        $name='fac044-'.$stage.'-status.json';
        $state=['schema'=>'FAC044_AUTHORITY_BATCH_V1','run_id'=>$run,'stage'=>$stage,
            'purpose'=>in_array($purpose,['REQUEST','OWNERSHIP'],true)?$purpose:'UNAVAILABLE',
            'started_at'=>gmdate('c'),'status'=>'RUNNING','outputs'=>0,'review'=>0];
        $report=static function()use(&$state,$root,$name):void {
            $state['updated_at']=gmdate('c');
            self::write($root,$name,json_encode($state,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n",true);
        };
        try {
            $report();
            if (getenv('SIF_ENV')!=='development'||getenv('FAC044_SOURCE_ISSUER_DEV')!=='1') {
                $state['status']='DISABLED';$report();return 0;
            }
            $state['step']='authority_key';$report();
            $keyProgress=static function(string $step)use(&$state,$report):void {
                $state['step']=$step;$report();
            };
            $worker=new self($root,$purpose,$keyProgress,$stage!=='course-owner'&&$purpose==='REQUEST');
            $state['step']='source_scan';$report();
            $source=match($stage) {
                'course-owner'=>$purpose==='REQUEST'?'course-owner-grants':'course-owner-requests',
                'intake-prepare'=>'intake-decisions',
                'intake-sign'=>'intake-pairs',
            };
            if ($stage==='intake-prepare'&&$purpose!=='REQUEST') throw new \DomainException('Wrong authority');
            $nativeCandidates=[];
            $sourceExists=is_dir($root.'/'.$source);
            // Existing explicit reviewed pair always wins. The REQUEST
            // authority can additionally consume its native journal approval
            // directly, without copying an unsigned pair between its crons.
            $nativeSource=$stage==='intake-sign'&&$purpose==='REQUEST'
                &&is_dir($root.'/intake-approvals');
            if (!$sourceExists&&!$nativeSource) {$state['status']='INPUT_NOT_PROVISIONED';$report();return 1;}
            $files=$sourceExists?self::inputs($worker->dir($source),$stage==='course-owner'):[];
            if ($nativeSource) {
                $nativeCandidates=array_diff_key(self::inputs($worker->dir('intake-approvals'),false),$files);
                $files+=$nativeCandidates;
                ksort($files,SORT_STRING);
                if (count($files)>100) throw new \RuntimeException('FAC044 combined source batch limit');
                $state['native_direct_candidates']=count($nativeCandidates);
                $state['native_direct_outputs']=0;
            }
            $state['candidates']=count($files);
            if ($files===[]) {$state['status']='EMPTY';$report();return 0;}
            $out=$root.'/'.$run;
            if (!mkdir($out,0700)) throw new \RuntimeException('FAC044 run directory unavailable');
            self::privateDir($out);
            $state['output_directory']=$run;
            $state['step']='database_connection';$report();
            $config=require dirname(__DIR__,2).'/config/sif.php';
            $sif=ConnectionFactory::make($config);
            $web=$stage==='course-owner'?null:ConnectionFactory::makeLegacy($config);
            $ordinal=0;
            foreach ($files as $id=>$path) {
                ++$ordinal;
                $state['step']='source_candidate';$state['selector_index']=$ordinal;$report();
                $worker->step='source_input';
                try {
                    // Preserve key digest from constructor; reset per-request inputs.
                    $keyPath=$root.'/'.strtolower($purpose).'.pem';
                    $worker->readDigests=[$keyPath=>$worker->readDigests[$keyPath]];
                    $result=match($stage) {
                        'course-owner'=>$worker->course($id,$path,$sif),
                        'intake-prepare'=>$worker->prepareIntake($id,$path,$sif,$web),
                        'intake-sign'=>isset($nativeCandidates[$id])
                            ?$worker->signNativeIntake($id,$path,$sif,$web)
                            :$worker->signIntake($id,$path,$sif,$web),
                    };
                    $worker->step='source_custody_recheck';$worker->unchanged();
                    self::write($out,$id.'.json',json_encode($result,JSON_THROW_ON_ERROR));
                    ++$state['outputs'];
                    if (isset($nativeCandidates[$id])) ++$state['native_direct_outputs'];
                } catch (\DomainException|\JsonException|SifException $e) {
                    // No exception text, receipt or identity in the status.
                    ++$state['review'];
                    $state['review_cases'][]=['index'=>$ordinal,'step'=>$worker->step,'reason'=>match(true) {
                        $e instanceof \JsonException=>'INVALID_SOURCE_JSON',
                        $e instanceof SifException=>'PRIVATE_SOURCE_OR_LIVE_SCOPE_UNAVAILABLE',
                        default=>'APPROVAL_SIGNATURE_OR_SCOPE_REVIEW',
                    }];
                }
                $report();
            }
            $state['step']='result_written';
            $state['status']=$state['review']>0?'REVIEW_REQUIRED':'COMPLETED';
            $report();return $state['review']>0?1:0;
        } catch (\Throwable $e) {
            $state['status']='ERROR';$state['exception_class']=get_class($e);
            $report();return 1;
        } finally {fclose($lock);}
    }
}
