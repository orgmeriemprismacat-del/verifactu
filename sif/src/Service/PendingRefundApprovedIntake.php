<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Direct FAC044 intake from two independent source attestations.
 * The two keys attest commercial facts and receipt provenance; they do
 * not represent two human approvals or assign route permissions. The
 * current operator is authenticated and authorized via Apartats i rols.
 * V1 remains actor-bound; V2 is a shared source for authorized case editors.
 * No document/upload field from INTRA can supply either attestation.
 */
final class PendingRefundApprovedIntake
{
    private function __construct(private array $request,private array $source,private array $protection,
        private array $receipts,private int $expires,private ?array $originalTpv=null) {}

    private static function guard(bool $ok):void
    {
        if (!$ok) throw new \DomainException('FAC044 independent approved intake unavailable');
    }

    private static function key(string $purpose):array
    {
        $encoded=getenv('SIF_FAC044_DIRECT_'.$purpose.'_PUBLIC_KEY_B64');
        $pem=is_string($encoded)?base64_decode($encoded,true):false;
        self::guard(is_string($pem) && str_starts_with($pem,'-----BEGIN PUBLIC KEY-----'));
        $key=@openssl_pkey_get_public($pem);
        self::guard($key!==false);
        $details=openssl_pkey_get_details($key);
        self::guard(is_array($details) && $details['type']===OPENSSL_KEYTYPE_RSA && $details['bits']>=2048);
        return [$key,$details['rsa']['n']];
    }

    private static function verify(string $purpose,\OpenSSLAsymmetricKey $key,string $json,string $signature):array
    {
        $sig=base64_decode($signature,true);
        self::guard(strlen($json)<=1048576 && $sig!==false
            && openssl_verify("SIF/DEV/FAC044/DIRECT/1/$purpose\n".$json,$sig,$key,OPENSSL_ALGO_SHA256)===1);
        $doc=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        self::guard(is_array($doc) && is_int($doc['issued']??null) && is_int($doc['expires']??null)
            && $doc['issued']<=time() && $doc['expires']>time()
            && $doc['expires']-$doc['issued']<=900);
        return $doc;
    }

    /** Exact payload scope, independent signature and distinct keys. */
    public static function fromPair(array $pair,string $id,string $actor):self
    {
        self::guard(trim($actor)!=='');
        return self::parse($pair,$id,$actor);
    }

    /** Technical publication can validate an unassigned V2 source without
     * appointing an operator. This is not a route or approval assertion. */
    public static function forPublication(array $pair,string $id,?string $actor):self
    {
        return self::parse($pair,$id,$actor);
    }

    private static function parse(array $pair,string $id,?string $actor):self
    {
        self::guard(getenv('SIF_ENV')==='development' && extension_loaded('openssl')
            && CourseReceiptOwnershipJournal::uuid($id) && count($pair)===4);
        foreach (['request','request_signature','ownership','ownership_signature'] as $field)
            self::guard(is_string($pair[$field]??null));
        [$commercial,$n]=self::key('REQUEST');
        $request=self::verify('REQUEST',$commercial,$pair['request'],$pair['request_signature']);
        $originalTpv=($request['schema']??null)==='FAC044_DIRECT_SOURCE_V3';
        if($originalTpv){
            // The independently signed REQUEST binds the restricted destination;
            // receipt provenance is re-read from PAY at admission, not certified.
            self::guard($pair['ownership_signature']==='');
            $ownership=json_decode($pair['ownership'],true,16,JSON_THROW_ON_ERROR);
            self::guard(is_array($ownership)&&count($ownership)===4
                &&($ownership['issued']??null)===$request['issued']&&($ownership['expires']??null)===$request['expires']
                &&($ownership['receipts']??null)===[]);
        }else{
            [$owners,$other]=self::key('OWNERSHIP');
            self::guard($n!==$other);
            $ownership=self::verify('OWNERSHIP',$owners,$pair['ownership'],$pair['ownership_signature']);
        }
        $a=$request['approval']??null;$source=$request['source']??null;
        $proof=$request['protection']??null;$receipts=$ownership['receipts']??null;
        self::guard(is_array($a) && is_array($source) && is_array($proof) && is_array($receipts)
            && ($originalTpv?count($receipts)===0:count($receipts)>0) && count($receipts)<=200
            && ($a['request_id']??null)===$id
            && ($ownership['request_sha256']??null)===hash('sha256',$pair['request'])
            && is_int($a['enrollment_id']??null) && is_string($a['uuid_payment']??null));
        $schema=$request['schema']??'FAC044_DIRECT_SOURCE_V1';
        self::guard(in_array($schema,['FAC044_DIRECT_SOURCE_V1','FAC044_DIRECT_SOURCE_V2','FAC044_DIRECT_SOURCE_V3'],true));
        self::guard($originalTpv===isset($a['original_tpv_scope']));
        if ($schema==='FAC044_DIRECT_SOURCE_V2'||$originalTpv) {
            // The evidence owner attests the facts and finite economic grant
            // set. The sole human operator is selected by the current signed
            // route identity, never from the browser or a preassigned signer.
            self::guard(!array_key_exists('actor_id',$a) && is_array($a['grants']??null));
            if ($actor===null) {
                foreach ($a['grants'] as $grant) {
                    if (is_array($grant) && ($grant['manage']??null)===true
                        && is_string($grant['actor_id']??null) && trim($grant['actor_id'])!=='') {
                        $actor=$grant['actor_id'];break;
                    }
                }
            }
            self::guard(is_string($actor) && trim($actor)!=='');
            $a['actor_id']=$actor;
        } else {
            // No reinterpretation of older actor-specific signatures.
            self::guard(is_string($actor) && trim($actor)!=='' && ($a['actor_id']??null)===$actor);
        }
        // Includes exact manage concession for this actor; route READ+WRITE
        // is separately verified by the authenticated runtime on each action.
        PendingRefundDirectRequest::normalize($a,$a['enrollment_id'],$a['uuid_payment'],$actor);
        self::guard(($source['enrollment_id']??null)===$a['enrollment_id']
            && is_int($source['idpag']??null) && $source['idpag']>0
            && is_int($source['price_cents']??null) && is_int($source['payment_cents']??null)
            && in_array($source['state']??null,['0','1','M'],true)
            && TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$proof)!==null);
        if (($a['kind']??null)==='PRICE_REDUCTION') PendingRefundPriceReductionSource::assertRequest($a,$proof);
        else self::guard(!isset($proof['reduction']));
        foreach ($receipts as $lot=>$receipt) {
            self::guard(CourseReceiptOwnershipJournal::uuid($lot) && is_array($receipt)
                && ($receipt['lot_uuid']??null)===$lot);
        }
        // Every requested lot must already have an actual attestation; other
        // live lots can be required by the shared commercial snapshot too.
        if(!$originalTpv) self::guard(array_diff_key($a['lots'],$receipts)===[]);
        // Stable audit reference to the original signed documents. It is
        // assigned here, never taken from the publisher's approval object.
        $a['_source_attestation']=['request_sha256'=>hash('sha256',$pair['request']),
            'ownership_sha256'=>hash('sha256',$pair['ownership'])];
        return new self($a,$source,$proof,$receipts,min($request['expires'],$ownership['expires']),$originalTpv?$a['original_tpv_scope']:null);
    }

    /**
     * Discover only candidates in the private publisher directory. Filename
     * discovery is NOT a grant. The caller must pass every candidate through
     * withCurrent and the original-case ACL before returning any information.
     * The publisher writes a fresh file atomically and signatures last at most
     * 900 seconds; ignore older publications (including old tombstones).
     * Bound work and fail closed on an unexpectedly large live queue.
     */
    public static function publishedIds(string $directory, string $after=''):array
    {
        self::guard(getenv('SIF_PENDING_REFUNDS_DIRECT_INTAKE_DEV')==='1'
            && getenv('SIF_ENV')==='development'
            && ($after==='' || CourseReceiptOwnershipJournal::uuid($after)));
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory($directory);
        $ids=[];$seen=0;$cutoff=time()-960;
        foreach (new \FilesystemIterator($directory,\FilesystemIterator::SKIP_DOTS) as $entry) {
            if (++$seen>100000) throw new \RuntimeException('FAC044 private queue requires maintenance');
            $name=$entry->getFilename();
            if (!str_ends_with($name,'.json') || $entry->isLink() || !$entry->isFile()) continue;
            $id=substr($name,0,-5);
            if (!CourseReceiptOwnershipJournal::uuid($id) || strcmp($id,$after)<=0) continue;
            // An old mtime is only a negative selection hint. withCurrent
            // still verifies signatures, validity, withdrawal and locking.
            if ($entry->getMTime()<$cutoff) continue;
            $ids[]=$id;
            if (count($ids)>2000) throw new \RuntimeException('FAC044 active intake queue exceeds bounded scan');
        }
        sort($ids,SORT_STRING);
        return $ids;
    }

    /** Binds the operator's preview to precisely the currently signed pair.
     * It is a stale-review check, NOT a permission or bank authorization. */
    public function reviewToken(string $actor):string
    {
        $request=$this->request();
        self::guard($actor!=='' && $request['actor_id']===$actor);
        return hash('sha256',json_encode(['FAC044_INTAKE_PREVIEW_V1',$actor,$request['request_id'],
            $request['_source_attestation']],JSON_THROW_ON_ERROR));
    }

    public function assertReviewed(string $actor,string $token):void
    {
        self::guard(CourseReceiptOwnershipJournal::sha($token) && hash_equals($this->reviewToken($actor),$token));
    }

    /** Stable publisher lease: publisher takes LOCK_EX on the same inode
     * before replacing/withdrawing the signed document. Hold SH until commit.
     * The lock path is not a user-provided path, and the directory is private. */
    public static function withCurrent(string $id,string $actor,\Closure $consume):mixed
    {
        self::guard(getenv('SIF_PENDING_REFUNDS_DIRECT_INTAKE_DEV')==='1'
            && getenv('SIF_ENV')==='development' && CourseReceiptOwnershipJournal::uuid($id));
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/fac044-intake');
        $lockPath=$directory.'/'.$id.'.lock';
        clearstatcache(true,$lockPath);
        self::guard(!is_link($lockPath) && is_file($lockPath));
        $before=lstat($lockPath);
        self::guard(is_array($before) && ($before['mode']&0170000)===0100000
            && ($before['mode']&0077)===0 && ($before['nlink']??null)===1);
        $lock=@fopen($lockPath,'rb');
        self::guard($lock!==false);
        try {
            $opened=fstat($lock);
            self::guard(is_array($opened) && $before['dev']===$opened['dev'] && $before['ino']===$opened['ino']
                && flock($lock,LOCK_SH|LOCK_NB));
            $pair=json_decode(RefundRegistrationEvidenceSource::readPrivateFile($directory.'/'.$id.'.json',3145728),
                true,5,JSON_THROW_ON_ERROR);
            self::guard(is_array($pair));
            $intake=self::fromPair($pair,$id,$actor);
            $checkpoint=static function()use($lockPath,$opened,$intake):void {
                clearstatcache(true,$lockPath);
                $current=lstat($lockPath);
                self::guard(!is_link($lockPath) && is_array($current)
                    && $current['dev']===$opened['dev'] && $current['ino']===$opened['ino']);
                $intake->assertCurrent();
            };
            $checkpoint();
            return $consume($intake,$checkpoint);
        } finally {
            fclose($lock);
        }
    }

    public function assertCurrent():void { self::guard(time()<$this->expires); }

    public function request():array { $this->assertCurrent(); return $this->request; }

    public function originalTpvScope():?array { $this->assertCurrent(); return $this->originalTpv; }

    /** Compare typed values irrespective of JSON object key order. */
    private static function canonical(array $value):array
    {
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as &$item) if (is_array($item)) $item=self::canonical($item);
        return $value;
    }

    /** Binding checked under the actual locked WEB source. */
    public function assertSource(array $source):void
    {
        $this->assertCurrent();
        foreach (['enrollment_id','idpag','state','price_cents','payment_cents'] as $field)
            self::guard(($source[$field]??null)===($this->source[$field]??null));
    }

    public function protection(PDO $sif,PDO $web,array $source):array
    {
        self::guard($sif!==$web && $sif->inTransaction() && $web->inTransaction());
        $this->assertSource($source);
        if ($this->request['kind']==='PRICE_REDUCTION') {
            $current=PendingRefundPriceReductionSource::read($sif,$web,$source,$this->request['uuid_payment'],
                $this->protection['reduction']['source']);
            self::guard(self::canonical($current)===self::canonical($this->protection));
        }
        return $this->protection;
    }

    /** Receipt-only dispatcher for direct FAC044 intake. Existing Redsys
     * scopes retain the canonical #2179 reader; only exact independently
     * signed bank scopes enter the locked bank reader. No destination consent.
     */
    public function ownership(PDO $sif,PDO $web,string $lot,array $root,array $source,?array $target):array
    {
        $this->assertSource($source);
        if ($target!==null) return [];
        $signed=$this->receipts[$lot]??null;
        if (!is_array($signed)) return [];
        if (($signed['schema']??null)===PendingRefundBankReceiptEvidence::SCHEMA)
            return PendingRefundBankReceiptEvidence::read($sif,$web,$lot,$root,$source,$signed);
        if (array_key_exists('schema',$signed)) return [];
        $reader=CourseTermsFundEvidence::verifiedReceiptReader($this->receipt(...),false);
        // Same opaque canonical proof as the existing receipt-only adapter.
        return $reader($sif,$web,$lot,$root,$source);
    }

    /** Revalidate the exact current canonical #2179 proof, not a certificate
     * number or the beneficiary name alone. The shared reader validates live
     * certificate lifecycle, allocations and all invoice/IDPAG provenance. */
    public function receipt(PDO $sif,PDO $web,array $scope):bool
    {
        self::guard($sif!==$web && $sif->inTransaction() && $web->inTransaction());
        $this->assertCurrent();
        $proof=$this->receipts[$scope['lot_uuid']??'']??null;
        return is_array($proof) && self::canonical($proof)===self::canonical($scope);
    }
}
