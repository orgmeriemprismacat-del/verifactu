<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Domain\UuidGenerator;

/** Private UC071 composition of independent commercial, accounting and
 * approval authorities. The packet supplies attestations, not DB effects.
 * No generated approvals, preview fallback, or key supplied by the caller. */
final class TransitionalCourseChangeApprovedRuntime
{
    private const MAX=6291456;
    private const ROLES=['APPROVAL','OBLIGATION','OWNERSHIP'];
    private const FLAGS=['destination_staged','destination_checkout_blocked','origin_sessions_safe',
        'destination_sessions_safe','bank_outcomes_reconciled','manual_and_bank_writers_excluded','late_callback_writers_excluded'];

    private function __construct(private string $path,private string $fingerprint,private array $documents,
        private EnrollmentCancellationRouteAuthority $authority,private array $config,private bool $preparation) {}

    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: independent UC071 approval unavailable, expired or changed');}

    private static function publicKey(string $role):array
    {
        $pem=getenv('SIF_DEV_ENROLLMENT_'.$role.'_PUBLIC_KEY');
        if(is_string($pem)&&str_starts_with($pem,'base64:')){
            $der=base64_decode(substr($pem,7),true);
            self::need(is_string($der)&&strlen($der)>0&&strlen($der)<=8192);
            $pem="-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der),64,"\n")."-----END PUBLIC KEY-----\n";
        }
        self::need(is_string($pem)&&strlen($pem)<=16384);
        $key=@openssl_pkey_get_public($pem);
        self::need($key!==false);
        $info=openssl_pkey_get_details($key);
        self::need(is_array($info)&&$info['type']===OPENSSL_KEYTYPE_RSA&&$info['bits']>=2048);
        return [$key,hash('sha256',$info['rsa']['n'])];
    }

    /** All packet contents are signed in a domain distinct from cancellation.
     * Each document binds the SAME raw approval digest; exact scope hashes
     * are compared by server-side readers to the current native evidence. */
    public static function verify(string $packet,string $operationKey,bool $preparation=false):array
    {
        return self::verifyAt($packet,$operationKey,$preparation,time());
    }

    /** Historical time is private and used only to compare an existing
     * independently signed PREPARE scope during renewal, never to execute. */
    private static function verifyAt(string $packet,string $operationKey,bool $preparation,int $now):array
    {
        self::need(getenv('SIF_ENV')==='development'&&extension_loaded('openssl')
            &&strlen($packet)<=self::MAX&&$operationKey!==''&&trim($operationKey)===$operationKey&&strlen($operationKey)<=160);
        $raw=json_decode($packet,true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($raw)&&count($raw)===3);
        $docs=[];$keys=[];
        foreach(self::ROLES as $role){
            $entry=$raw[$role]??null;
            self::need(is_array($entry)&&count($entry)===2&&is_string($entry['json']??null)&&is_string($entry['signature']??null)
                &&strlen($entry['json'])<=1048576&&strlen($entry['signature'])<=16384);
            [$key,$id]=self::publicKey($role);self::need(!isset($keys[$id]));$keys[$id]=true;
            $signature=base64_decode($entry['signature'],true);
            $domain=$preparation?'SIF/DEV/UC071/PREPARE/1':'SIF/DEV/UC071/1';
            self::need(is_string($signature)&&openssl_verify("$domain/$role\n".$entry['json'],$signature,$key,OPENSSL_ALGO_SHA256)===1);
            $doc=json_decode($entry['json'],true,32,JSON_THROW_ON_ERROR);
            self::need(is_array($doc)&&count($doc)===5&&($doc['operation_key']??null)===$operationKey
                &&CourseReceiptOwnershipJournal::sha($doc['approval_sha256']??null)&&is_int($doc['issued']??null)
                &&is_int($doc['expires']??null)&&$doc['issued']<=$now&&$doc['expires']>$now
                &&$doc['expires']-$doc['issued']<=900&&is_array($doc['proof']??null));
            $docs[$role]=$doc;
        }
        $a=$docs['APPROVAL']['proof'];
        $digest=TransitionalCourseChangeEventBinding::digest($a);
        foreach($docs as $doc)self::need($doc['approval_sha256']===$digest);
        self::need(($a['operation_key']??null)===$operationKey&&($a['approved']??null)===true
            &&($a['origin_kind']??null)==='COURSE_CHANGE'&&!array_key_exists('event',$a)
            &&EnrollmentCancellationRouteAuthority::validActor($a['actor']??null)
            &&is_string($a['actor_role']??null)&&$a['actor_role']!==''
            &&is_string($a['approval_ref']??null)&&$a['approval_ref']!==''&&strlen($a['approval_ref'])<=160
            &&is_int($a['origin']??null));
        if($preparation){
            // Distinct domain: no destination or generated fiscal identity
            // exists yet. The three independent roles bind the same scope.
            self::need(!array_key_exists('destination',$a)&&!array_key_exists('fiscal_issue_plan',$a)
                &&is_string($a['source_identity_sha256']??null)&&CourseReceiptOwnershipJournal::sha($a['source_identity_sha256']));
            $ob=$docs['OBLIGATION']['proof'];$own=$docs['OWNERSHIP']['proof'];
            foreach(['bank_outcomes_reconciled','manual_and_bank_writers_excluded','late_callback_writers_excluded','origin_sessions_safe','destination_admission_fenced'] as $field)
                self::need(($ob[$field]??null)===true);
            foreach([$ob,$own] as $proof)
                self::need(is_string($proof['evidence_ref']??null)&&trim($proof['evidence_ref'])!==''&&strlen($proof['evidence_ref'])<=160
                    &&($proof['scope_sha256']??null)===$digest);
            self::need(($own['original_receipts_verified']??null)===true&&($own['payer_verified']??null)===true);
            return $docs;
        }
        self::need(is_int($a['destination']??null));
        TransitionalCourseChangeOwner::lockPlan($a['origin'],$a['destination']);
        if(array_key_exists('fiscal_issue_plan',$a))TransitionalCourseChangeFiscalProducer::plan($a);
        $ob=$docs['OBLIGATION']['proof'];$own=$docs['OWNERSHIP']['proof'];
        self::need(count($ob)===3&&is_array($ob['protection_by_scope']??null)
            &&is_array($ob['channel_new']??null)&&is_array($ob['channel_recovery']??null)
            &&count($own)===2&&is_array($own['receipt_scope_hashes']??null)&&is_array($own['accounting_scope_hashes']??null));
        foreach(['receipt_scope_hashes','accounting_scope_hashes'] as $field){
            self::need(array_is_list($own[$field])&&count($own[$field])<=500&&count(array_unique($own[$field],SORT_REGULAR))===count($own[$field]));
            foreach($own[$field] as $hash)self::need(CourseReceiptOwnershipJournal::sha($hash));
        }
        self::need(count($ob['protection_by_scope'])<=16);
        foreach($ob['protection_by_scope'] as $hash=>$proof)self::need(CourseReceiptOwnershipJournal::sha($hash)&&is_array($proof));
        foreach(['channel_new','channel_recovery'] as $field)self::channel($ob[$field]);
        return $docs;
    }

    /** Private PREPARE intake for every supported fiscal and monetary route.
     * The captured candidate and independent proof must agree before the
     * canonical store is touched. A PREPARE packet can never authorize NEW. */
    public static function publishPreparation(array $candidate,array $packet):string
    {
        $request=TransitionalCourseChangePreparationPacket::request($candidate);
        $key=$request['operation_key'];
        $raw=json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $docs=self::verify($raw,$key,true);$a=$docs['APPROVAL']['proof'];
        TransitionalCourseChangePreparationPacket::assertCandidate($candidate,$a);
        self::need(($a['source_identity_sha256']??null)===($candidate['source_identity_sha256']??null));
        return self::publishPacket($key,$raw,true,$docs);
    }

    /** Retain the explicit zero-document entry for existing consumers. */
    public static function publishNoDocumentPreparation(array $candidate,array $packet):string
    {
        self::need(TransitionalCourseChangePreparationPacket::unpaidPlan($candidate)[0]==='NO_DOCUMENT');
        return self::publishPreparation($candidate,$packet);
    }

    /** The unpaid fiscal event already has an immutable original format
     * without route ACL metadata. Those two signed fields authorize the
     * native route only and must never change its committed event digest. */
    public static function finalOriginal(array $proof):array
    {
        if(($proof['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1')
            unset($proof['actor_role'],$proof['approval_ref']);
        return $proof;
    }

    /** Verify native authority and the exact separately signed original.
     * Never create a channel attestation from observed amounts or a modal. */
    public static function assertFinalPacket(array $original,array $packet):array
    {
        $raw=json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $docs=self::verify($raw,$original['operation_key'],false);
        self::need(TransitionalCourseChangeEventBinding::digest(self::finalOriginal($docs['APPROVAL']['proof']))
            ===TransitionalCourseChangeEventBinding::digest($original));
        return $docs;
    }

    public static function publishFinal(array $original,array $packet):string
    {
        $docs=self::assertFinalPacket($original,$packet);
        return self::publishPacket($original['operation_key'],
            json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),false,$docs);
    }

    /** The independent V2 plan has its own existing native NEW owner.
     * It is not a two-signature, already-resolved fiscal handoff. */
    public static function publishNativeFiscal(array $candidate,array $packet):string
    {
        $key=$candidate['operation_key'];
        $raw=json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $docs=self::verify($raw,$key,false);
        TransitionalCourseChangeEvidenceContext::assertNativeFiscalCandidate($candidate,$docs['APPROVAL']['proof']);
        TransitionalCourseChangeEvidenceContext::assertNativeOwnership($candidate,$docs['OWNERSHIP']['proof']);
        return self::publishPacket($key,$raw,false,$docs);
    }

    /** Check all three native expiries as well as the exact original scope.
     * Missing or busy native evidence is never reported as CURRENT. */
    public static function finalIsCurrent(array $original):bool
    {
        try {
            $docs=self::readFinalDocuments($original['operation_key'],false);
            self::need($docs!==null&&TransitionalCourseChangeEventBinding::digest(self::finalOriginal($docs['APPROVAL']['proof']))
                ===TransitionalCourseChangeEventBinding::digest($original));
            foreach($docs as $doc)self::need($doc['expires']>time()+120);
            return true;
        }catch(\Throwable){return false;}
    }

    /** CLI historical read only for renewal of an already stored V2 plan.
     * A historical signature never authorizes execution or supplies a new
     * plan. It is re-signed by every independent role after locked capture. */
    public static function historicalNativePlan(string $key):?array
    {
        $docs=self::readFinalDocuments($key,true);
        if($docs===null||!array_key_exists('fiscal_issue_plan',$docs['APPROVAL']['proof']))return null;
        return ['approval'=>$docs['APPROVAL']['proof'],
            'issued'=>max(array_column($docs,'issued')),'expires'=>min(array_column($docs,'expires'))];
    }

    public static function renewNativeFiscal(array $original,array $packet):string
    {
        self::need(array_key_exists('fiscal_issue_plan',$original));
        $docs=self::assertFinalPacket($original,$packet);
        return self::publishPacket($original['operation_key'],
            json_encode($packet,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),false,$docs);
    }

    private static function readFinalDocuments(string $key,bool $historical):?array
    {
        self::need(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'
            &&preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)===1);
        self::assertOriginalNotWithdrawn($key);
        $directory=dirname(__DIR__,2).'/private/uc071-approved';
        if(!file_exists($directory)&&!is_link($directory))return null;
        $base=RefundRegistrationEvidenceSource::assertPrivateDirectory($directory).'/'.hash('sha256',$key);
        $lockPath=$base.'.lock';clearstatcache(true);
        self::need(!file_exists($base.'.withdrawn')&&!is_link($base.'.withdrawn'));
        if(!file_exists($base.'.json')&&!is_link($base.'.json'))return null;
        $stat=@lstat($lockPath);
        self::need(!is_link($lockPath)&&is_array($stat)&&($stat['mode']&0170000)===0100000
            &&($stat['mode']&0077)===0&&$stat['nlink']===1);
        $lock=@fopen($lockPath,'rb');self::need(is_resource($lock));
        try {
            $open=fstat($lock);
            self::need(is_array($open)&&$open['dev']===$stat['dev']&&$open['ino']===$stat['ino']
                &&flock($lock,LOCK_SH|LOCK_NB));
            clearstatcache(true);$named=@lstat($lockPath);
            self::need(!is_link($lockPath)&&is_array($named)&&$named['dev']===$open['dev']&&$named['ino']===$open['ino']
                &&!file_exists($base.'.withdrawn')&&!is_link($base.'.withdrawn'));
            $raw=RefundRegistrationEvidenceSource::readPrivateFile($base.'.json',self::MAX);
            if(!$historical)return self::verify($raw,$key,false);
            $entries=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$issued=[];
            foreach(self::ROLES as $role) {
                $doc=json_decode($entries[$role]['json'],true,32,JSON_THROW_ON_ERROR);
                self::need(is_int($doc['issued']??null)&&$doc['issued']<=time());
                $issued[]=$doc['issued'];
            }
            return self::verifyAt($raw,$key,false,max($issued));
        }finally{fclose($lock);}
    }

    /** The old original withdrawal must also fence the native owner.
     * A native-only V2 plan has its own explicit private withdrawal. */
    private static function assertOriginalNotWithdrawn(string $key):void
    {
        $path=dirname(__DIR__,2).'/private/course-change-evidence/'.hash('sha256',$key).'.withdrawn';
        clearstatcache(true,$path);
        self::need(!file_exists($path)&&!is_link($path));
    }

    public static function withdrawNative(string $key,bool $preparation):void
    {
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/'
            .($preparation?'uc071-preparation':'uc071-approved'));
        TransitionalCourseChangeEvidenceFile::withdraw($directory,$key);
    }

    /** One stable lock inode and immutable approval for both private stores.
     * Only the external authorities may renew their signatures. */
    private static function publishPacket(string $key,string $raw,bool $preparation,array $docs):string
    {
        self::need(PHP_SAPI==='cli'&&getenv('SIF_ENV')==='development'
            &&preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)===1);
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/'
            .($preparation?'uc071-preparation':'uc071-approved'));
        $base=$directory.'/'.hash('sha256',$key);$lockPath=$base.'.lock';
        $mask=umask(0077);
        try{
            $lock=@fopen($lockPath,'x+b');
            if($lock===false){
                self::need(!is_link($lockPath)&&is_file($lockPath));
                $lock=@fopen($lockPath,'r+b');
            }
        }finally{umask($mask);}
        self::need(is_resource($lock));
        try{
            clearstatcache(true,$lockPath);
            $stat=@lstat($lockPath);$open=fstat($lock);
            self::need(!is_link($lockPath)&&is_array($stat)&&is_array($open)
                &&($stat['mode']&0170000)===0100000&&($stat['mode']&0077)===0&&$stat['nlink']===1
                &&$stat['dev']===$open['dev']&&$stat['ino']===$open['ino']&&flock($lock,LOCK_EX|LOCK_NB));
            clearstatcache(true,$lockPath);$again=@lstat($lockPath);
            self::need(!is_link($lockPath)&&is_array($again)&&$again['dev']===$open['dev']&&$again['ino']===$open['ino']);
            self::need(!file_exists($base.'.withdrawn')&&!is_link($base.'.withdrawn'));
            self::assertOriginalNotWithdrawn($key);
            $path=$base.'.json';
            if(file_exists($path)||is_link($path)){
                $previous=RefundRegistrationEvidenceSource::readPrivateFile($path,self::MAX);
                $oldRaw=json_decode($previous,true,32,JSON_THROW_ON_ERROR);$issued=[];
                foreach(self::ROLES as $role){
                    $env=json_decode($oldRaw[$role]['json'],true,32,JSON_THROW_ON_ERROR);
                    self::need(is_int($env['issued']??null)&&$env['issued']<=time());$issued[]=$env['issued'];
                }
                $old=self::verifyAt($previous,$key,$preparation,max($issued));
                self::need($old['APPROVAL']['approval_sha256']===$docs['APPROVAL']['approval_sha256']);
                if(hash_equals($previous,$raw)){
                    self::verify($raw,$key,$preparation);
                    $dir=@fopen($directory,'r');self::need(is_resource($dir));
                    try{self::need(fsync($dir));}finally{fclose($dir);}
                    return $docs['APPROVAL']['approval_sha256'];
                }
                foreach(self::ROLES as $role)
                    self::need($docs[$role]['issued']>=$old[$role]['issued']&&$docs[$role]['expires']>=$old[$role]['expires']);
            }
            $tmp=$base.'.'.bin2hex(random_bytes(16)).'.tmp';
            $mask=umask(0077);
            try{$file=@fopen($tmp,'xb');}finally{umask($mask);}
            self::need(is_resource($file));
            try{
                self::need(chmod($tmp,0600)&&fwrite($file,$raw)===strlen($raw)&&fflush($file)
                    &&function_exists('fsync')&&fsync($file));
                fclose($file);$file=null;
                self::verify($raw,$key,$preparation); // renewed signature must still be current
                self::need(rename($tmp,$path)&&hash_equals($raw,RefundRegistrationEvidenceSource::readPrivateFile($path,self::MAX)));
                $dir=@fopen($directory,'r');self::need(is_resource($dir));
                try{self::need(fsync($dir));}finally{fclose($dir);}
            }finally{
                if(is_resource($file))fclose($file);
                if(is_file($tmp))@unlink($tmp);
            }
            return $docs['APPROVAL']['approval_sha256'];
        }finally{fclose($lock);}
    }

    private static function channel(array $p):array
    {
        self::need(count($p)===count(self::FLAGS)+1&&is_string($p['evidence_ref']??null)
            &&trim($p['evidence_ref'])!==''&&strlen($p['evidence_ref'])<=160);
        foreach(self::FLAGS as $field)self::need(($p[$field]??null)===true);
        return $p;
    }

    /** The publisher provisions a private operation-specific immutable
     * packet. Read its exact bytes again at every authorization checkpoint.
     * Renew/revoke only after the stable operation lease is released. */
    public static function withPacket(string $directory,string $key,EnrollmentCancellationRouteAuthority $authority,
        array $config,\Closure $run,bool $preparation=false):mixed
    {
        self::need(PHP_SAPI==='cli');
        return self::withPacketLease($directory,$key,$authority,$config,$run,$preparation);
    }

    /**
     * Only the authenticated transitional-advance handler uses this entry.
     * The same immutable three-authority paid packet remains independent of
     * the two-signature original approval; channelReader matches their exact
     * live scope. The authenticated operator cannot select a path or a role.
     * The lease is retained across the entire driver, not just proof lookup.
     */
    public static function withAuthenticatedPaidPacket(string $directory,array $request,array $actor,
        EnrollmentCancellationRouteAuthority $authority,array $config,\Closure $run,bool $nativeRecovery=false):mixed
    {
        self::need(($_SERVER['REQUEST_METHOD']??null)==='POST'
            &&getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')==='1'
            &&is_int($request['origin']??null)&&$request['origin']>0&&$request['origin']<=2147483647
            &&is_string($request['operation_key']??null)&&preg_match('/^cc2007:[a-f0-9]{48}$/D',$request['operation_key'])===1
            &&CourseReceiptOwnershipJournal::sha($request['input_hash']??null)
            &&EnrollmentCancellationRouteAuthority::validActor($actor['actor_id']??null)
            &&is_array($actor['roles']??null));
        return self::withPacketLease($directory,$request['operation_key'],$authority,$config,
            static function(self $runtime)use($actor,$request,$run,$nativeRecovery):mixed {
                $a=$runtime->approval();
                if($nativeRecovery&&array_key_exists('fiscal_issue_plan',$a))
                    self::assertAuthenticatedNativeRecoveryScope($a,$request,$actor);
                else self::assertAuthenticatedPaidScope($a,$request,$actor);
                return $run($runtime);
            },false);
    }

    /** Scope-only validation, never a signature or authentication substitute. */
    private static function assertAuthenticatedPaidIdentity(array $a,array $request,array $actor):void
    {
        self::need(is_int($a['origin']??null)&&$a['origin']===($request['origin']??null)
            &&is_string($a['actor']??null)&&$a['actor']===($actor['actor_id']??null)
            &&is_string($a['operation_key']??null)&&$a['operation_key']===($request['operation_key']??null)
            &&CourseReceiptOwnershipJournal::sha($a['request_input_hash']??null)
            &&$a['request_input_hash']===($request['input_hash']??null)
            &&is_string($a['actor_role']??null)&&is_array($actor['roles']??null)
            &&in_array(strtoupper(trim($a['actor_role'])),$actor['roles'],true));
        self::need(is_int($a['amounts']['paid']??null)&&$a['amounts']['paid']>0);
    }

    public static function assertAuthenticatedPaidScope(array $a,array $request,array $actor):void
    {
        self::assertAuthenticatedPaidIdentity($a,$request,$actor);
        // No fiscal-issue plan via the ordinary HTTP execution entry.
        self::need(!array_key_exists('fiscal_issue_plan',$a));
    }

    public static function assertAuthenticatedNativeRecoveryScope(array $a,array $request,array $actor):void
    {
        self::assertAuthenticatedPaidIdentity($a,$request,$actor);
        TransitionalCourseChangeFiscalProducer::plan($a);
        // Only Driver::advanceApprovedRecovery consumes this route. The
        // driver checks the durable attempt and event inside its mutex.
    }

    /** Separate zero-funds final authority; never use the paid event
     * binding for an unpaid fiscal event. */
    public static function withAuthenticatedUnpaidPacket(array $request,array $actor,
        EnrollmentCancellationRouteAuthority $authority,array $config,\Closure $run):mixed
    {
        self::need(($_SERVER['REQUEST_METHOD']??null)==='POST'
            &&getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')==='1'
            &&is_int($request['origin']??null)&&$request['origin']>0
            &&is_string($request['operation_key']??null)&&preg_match('/^cc2007:[a-f0-9]{48}$/D',$request['operation_key'])===1
            &&CourseReceiptOwnershipJournal::sha($request['input_hash']??null)
            &&EnrollmentCancellationRouteAuthority::validActor($actor['actor_id']??null)
            &&is_array($actor['roles']??null));
        return self::withPacketLease(dirname(__DIR__,2).'/private/uc071-approved',$request['operation_key'],$authority,$config,
            static function(self $runtime)use($actor,$request,$run):mixed {
                $a=$runtime->approval();
                self::need(($a['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1'
                    &&($a['amounts']['paid']??null)===0&&!array_key_exists('fiscal_issue_plan',$a)
                    &&$a['origin']===$request['origin']&&$a['actor']===$actor['actor_id']
                    &&$a['operation_key']===$request['operation_key']
                    &&($a['request_input_hash']??null)===$request['input_hash']
                    &&in_array(strtoupper(trim($a['actor_role'])),$actor['roles'],true));
                return $run($runtime);
            },false);
    }

    /** Bind signed unpaid evidence to the exact native event registered by
     * the zero-funds owner within the same transaction. */
    public function unpaidChannelReader():\Closure
    {
        self::need(!$this->preparation);
        return function(PDO $sif,PDO $web,array $scope):array {
            self::locked($sif,$web);$signed=$this->current();
            self::need(($signed['schema']??null)==='UC071_UNPAID_FISCAL_FINAL_V1'
                &&($signed['amounts']['paid']??null)===0
                &&is_bool($scope['new_effect']??null)&&CourseReceiptOwnershipJournal::uuid($scope['event']??null));
            $q=$web->prepare('SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE');
            self::need($q!==false&&$q->execute([$signed['origin']]));
            $jobs=$q->fetchAll(PDO::FETCH_ASSOC);self::need(count($jobs)===1);
            $a=TransitionalCourseChangeUnpaidFiscalPacket::bind(self::finalOriginal($signed),$jobs[0]);
            $repo=new CourseChangeRepository(new UuidGenerator());
            $row=$repo->findByIdempotencyKey($sif,$a['operation_key'],true);
            self::need(is_array($row)&&$row['UUID_EVENT']===$scope['event']
                &&(!$scope['new_effect']||$row['STATUS']==='ACADEMIC_PENDING'));
            $a['event']=$row['UUID_EVENT'];
            TransitionalCourseChangeUnpaidFiscalEvent::validate($row,$repo->phases($sif,$a['event']),
                $a['destination'],$a['destination_idpag'],$a,false);
            self::need($scope===TransitionalCourseChangePaymentGate::scope($a,$scope['new_effect']));
            return ['scope'=>$scope]+self::channel($this->documents['OBLIGATION']['proof'][$scope['new_effect']?'channel_new':'channel_recovery']);
        };
    }

    /** The authenticated advance endpoint can use the separate PREPARE
     * domain. It cannot consume final fiscal or monetary authority here. */
    public static function withAuthenticatedPreparationPacket(array $request,array $actor,
        EnrollmentCancellationRouteAuthority $authority,array $config,\Closure $run):mixed
    {
        self::need(($_SERVER['REQUEST_METHOD']??null)==='POST'
            &&getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')==='1'
            &&is_int($request['origin']??null)&&$request['origin']>0
            &&is_string($request['operation_key']??null)&&preg_match('/^cc2007:[a-f0-9]{48}$/D',$request['operation_key'])===1
            &&CourseReceiptOwnershipJournal::sha($request['input_hash']??null)
            &&EnrollmentCancellationRouteAuthority::validActor($actor['actor_id']??null)
            &&is_array($actor['roles']??null));
        return self::withPacketLease(dirname(__DIR__,2).'/private/uc071-preparation',$request['operation_key'],$authority,$config,
            static function(self $runtime)use($actor,$request,$run):mixed {
                $a=$runtime->approval();
                self::need($a['origin']===$request['origin']&&$a['actor']===$actor['actor_id']
                    &&$a['operation_key']===$request['operation_key']
                    &&($a['request_input_hash']??null)===$request['input_hash']
                    &&in_array(strtoupper(trim($a['actor_role'])),$actor['roles'],true));
                return $run($runtime);
            },true);
    }

    /** Only the actual verified PREPARE packet can authorize native staging. */
    public function preparationObligation():array
    {
        self::need($this->preparation);
        $this->current();
        return $this->documents['OBLIGATION']['proof'];
    }

    private static function withPacketLease(string $directory,string $key,EnrollmentCancellationRouteAuthority $authority,
        array $config,\Closure $run,bool $preparation):mixed
    {
        self::need(getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()
            &&($config['env']??null)==='development'&&($config['aeat']['send_enabled']??null)===false
            &&($config['documents']['fiscal_qr_enabled']??null)===false);
        $base=RefundRegistrationEvidenceSource::assertPrivateDirectory($directory).'/'.hash('sha256',$key);
        $lockPath=$base.'.lock';
        self::need(!is_link($lockPath));$stat=@lstat($lockPath);
        self::need(is_array($stat)&&($stat['mode']&0170000)===0100000&&($stat['mode']&0077)===0&&$stat['nlink']===1);
        $lease=@fopen($lockPath,'rb');self::need(is_resource($lease));
        try{
            $opened=fstat($lease);
            self::need(is_array($opened)&&$opened['dev']===$stat['dev']&&$opened['ino']===$stat['ino']
                &&flock($lease,LOCK_EX|LOCK_NB));
            clearstatcache(true,$lockPath);$now=@lstat($lockPath);
            self::need(!is_link($lockPath)&&is_array($now)&&$now['ino']===$opened['ino']&&$now['dev']===$opened['dev']);
            clearstatcache(true);
            self::need(!file_exists($base.'.withdrawn')&&!is_link($base.'.withdrawn'));
            self::assertOriginalNotWithdrawn($key);
            $path=$base.'.json';
            $raw=RefundRegistrationEvidenceSource::readPrivateFile($path,self::MAX);
            $docs=self::verify($raw,$key,$preparation);
            $runtime=new self($path,hash('sha256',$raw),$docs,$authority,$config,$preparation);
            $runtime->current();
            return $run($runtime);
        }finally{fclose($lease);}
    }

    private function current():array
    {
        self::need(ManualLinkedRuntime::fenceEnabled()&&getenv('SIF_ENV')==='development');
        clearstatcache(true);
        $withdrawn=substr($this->path,0,-5).'.withdrawn';
        self::need(!file_exists($withdrawn)&&!is_link($withdrawn));
        $raw=RefundRegistrationEvidenceSource::readPrivateFile($this->path,self::MAX);
        self::need(hash_equals($this->fingerprint,hash('sha256',$raw)));
        foreach($this->documents as $doc)self::need($doc['expires']>time());
        $a=$this->documents['APPROVAL']['proof'];
        self::assertOriginalNotWithdrawn($a['operation_key']);
        self::need(in_array($a['actor_role'],$this->config['course_change']['write_roles']??[],true)
            &&$this->authority->canPrepare($a['actor']));
        return $a;
    }

    public function fiscalRuntimeConfig():array
    {
        $this->current();
        return $this->config;
    }

    public function approval():array {return $this->current();}

    // Wrap the exact current evidence in a map so the canonical original
    // approval digest cannot discard an evidence field named "event".
    public static function scopeHash(array $scope):string
    {return TransitionalCourseChangeEventBinding::digest(['scope'=>$scope]);}

    private static function locked(PDO $sif,PDO $web):void
    {
        self::need($sif!==$web&&$sif->inTransaction()&&$web->inTransaction()
            &&RefundRegistrationSql::column($sif,'SELECT DATABASE()')==='sif_dev'
            &&RefundRegistrationSql::column($web,'SELECT DATABASE()')==='web_dev');
    }

    public function originalReader():\Closure
    {
        return function(PDO $sif,PDO $web,string $key,string $actor):array {
            self::locked($sif,$web);$a=$this->current();
            self::need($a['operation_key']===$key&&$a['actor']===$actor);
            return $a;
        };
    }

    public function providers():array
    {
        $confirm=function(string $field):\Closure {
            return function(PDO $sif,PDO $web,array $scope)use($field):bool {
                self::locked($sif,$web);$this->current();
                return in_array(self::scopeHash($scope),
                    $this->documents['OWNERSHIP']['proof'][$field],true);
            };
        };
        return [
            'protection'=>function(PDO $sif,PDO $web,array $source):array {
                self::locked($sif,$web);$this->current();
                $proof=$this->documents['OBLIGATION']['proof']['protection_by_scope'][self::scopeHash($source)]??[];
                return TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$proof)!==null?$proof:[];
            },
            'ownership_receipt_approval'=>$confirm('receipt_scope_hashes'),
            'ownership_accounting_receipt_approval'=>$confirm('accounting_scope_hashes'),
        ];
    }

    /** New-effect and replay evidence remain distinct. The independent
     * signer approves the original stable operation; only the real journal
     * may bind its generated fiscal or monetary event UUID. */
    public function channelReader():\Closure
    {
        return function(PDO $sif,PDO $web,array $scope):array {
            self::locked($sif,$web);$a=$this->current();
            self::need(is_bool($scope['new_effect']??null)&&CourseReceiptOwnershipJournal::uuid($scope['event']??null));
            if(array_key_exists('fiscal_issue_plan',$a)&&$scope['approval_sha256']===TransitionalCourseChangeEventBinding::digest($a)){
                self::need($scope['new_effect']===true&&$scope['event']===TransitionalCourseChangeFiscalProducer::preparedEvent($sif,$a));
            }else{
                $a=TransitionalCourseChangeFiscalProducer::resolve($sif,$a);
                $row=(new CourseChangeRepository(new UuidGenerator()))->findByIdempotencyKey($sif,$a['operation_key'],true);
                self::need(is_array($row)&&$row['UUID_EVENT']===$scope['event']&&$row['PREVIEW_FINGERPRINT']===TransitionalCourseChangeEventBinding::digest($a));
                $phase=$row['STATUS']??null;
                self::need(!$scope['new_effect']||$phase==='ECONOMIC_PENDING');
                TransitionalCourseChangeEventBinding::assertRow($row,$a+['event'=>$scope['event']],$scope['event'],$a['actor'],$a['origin'],$a['destination'],
                    in_array($phase,['ACADEMIC_PENDING','COMMUNICATION_PENDING'],true),$phase==='COMMUNICATION_PENDING');
            }
            self::need($scope===TransitionalCourseChangePaymentGate::scope($a+['event'=>$scope['event']],$scope['new_effect']));
            $proof=$this->documents['OBLIGATION']['proof'][$scope['new_effect']?'channel_new':'channel_recovery'];
            return ['scope'=>$scope]+self::channel($proof);
        };
    }
}


