<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** DEV candidate. Lifecycle for certificates issued through the new producer.
 * Uses the existing audit repository, never a parallel balance or evidence table.
 * Original certificate rows are immutable; no automatic renewal/replacement.
 */
final class CourseReceiptOwnershipJournal
{
    private const RESOURCE='COURSE_OWNER_CERT';
    public const PREFIX='course-owner-v1:';
    private const ISSUE='COURSE_OWNER_ISSUE';
    private const REVOKE='COURSE_OWNER_REVOKE';

    public static function reference(string $order,int $id):string
    {
        if (preg_match('/^[A-Za-z0-9]{1,40}$/D',$order)!==1||$id<=0||$id>2147483647)
            throw new \DomainException('REVIEW: invalid certificate receipt scope');
        return self::PREFIX.hash('sha256',json_encode([$order,$id],JSON_THROW_ON_ERROR));
    }

    public static function isManaged(string $ref):bool {return str_starts_with($ref,self::PREFIX);}

    public static function fingerprint(array $r):string
    {
        return hash('sha256',json_encode([
            'shared-receipt-verified-owner-v1',(string)$r['DS_ORDER'],strtolower((string)$r['UUID_OPERATION']),
            (int)$r['IDPAG'],(int)$r['ID_INSC'],(string)$r['PAYER_TYPE'],(string)$r['PAYER_REF'],
            (string)$r['OWNER_TYPE'],(string)$r['OWNER_REF'],(string)$r['OWNERSHIP_BASIS'],
            (string)$r['EVIDENCE_SOURCE'],(string)$r['EVIDENCE_REF'],(string)$r['VERIFIED_BY'],
            (string)$r['VERIFIED_AT'],
        ],JSON_THROW_ON_ERROR));
    }

    public static function sha(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    public static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;}
    public static function actor(mixed $v):bool
    {return is_string($v)&&preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$v)===1;}
    public static function date(mixed $v):bool
    {
        if (!is_string($v)||preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}$/D',$v)!==1) return false;
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u',$v,new \DateTimeZone('UTC'));
        return $date!==false&&$date->format('Y-m-d H:i:s.u')===$v;
    }

    public static function clock(PDO $db):string
    {
        self::transaction($db);
        $q=$db->prepare('SELECT UTC_TIMESTAMP(6)');
        if (!$q instanceof \PDOStatement||!$q->execute()) throw new \RuntimeException('Certificate clock unavailable');
        $now=$q->fetchColumn();
        if (!self::date($now)) throw new \RuntimeException('Certificate clock invalid');
        return $now;
    }

    public static function transaction(PDO $db):void
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owner certificate requires caller-owned strict transaction');
    }

    /** Common physical DEV boundary for ownership and destination evidence.
     * Caller still owns both transactions and the established FLOW/WEB locks.
     * Only reads connection metadata; no financial operation or authorization.
     */
    public static function assertEvidenceConnections(PDO $sif,PDO $web):void
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web)
            throw new \LogicException('Evidence requires separate DEV connections');
        self::assertEvidenceSifConnection($sif);
        self::assertEvidenceWebConnection($web);
    }

    /** Same physical SIF boundary for single-connection certificate operations. */
    public static function assertEvidenceSifConnection(PDO $sif):void
    {
        if (getenv('SIF_ENV')!=='development')
            throw new \LogicException('Evidence requires DEV SIF connection');
        self::transaction($sif);
        try {
            (new ManualFirstFractionRuntimeDatabaseGuard())->assertStillSafeTarget($sif,'development');
        } catch (\Prisma\Sif\Exception\SifException $e) {
            // An unsafe physical connection is not a recoverable missing-proof
            // REVIEW. Consumers must abort the owning transaction, not continue.
            throw new \LogicException('Unsafe SIF evidence connection',0,$e);
        }
    }

    /** Also usable before constructing the shared WEB-reading adapter.
     * This is only metadata validation; no enrollment read or authorization.
     * Callers still own the transaction, locks and full SIF/WEB preflight.
     */
    public static function assertEvidenceWebConnection(PDO $web):void
    {
        if (getenv('SIF_ENV')!=='development')
            throw new \LogicException('Evidence requires DEV WEB connection');
        self::transaction($web);
        if ($web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')
            throw new \LogicException('Evidence requires MySQL WEB development connection');
        $q=$web->query('SELECT DATABASE()');
        if (!$q instanceof \PDOStatement||$q->fetchColumn()!=='web_dev')
            throw new \LogicException('Evidence WEB database is not isolated development target');
    }

    /** Caller locks FLOW and the original certificate row (reader already
     * has the row lock). A missing or malformed managed journal is REVIEW.
     * Expiry/revocation remains readable for administrative reconciliation.
     */
    public static function load(PDO $db,array $certificate):array
    {
        self::transaction($db);
        $ref=self::reference((string)$certificate['DS_ORDER'],(int)$certificate['ID_INSC']);
        if (($certificate['EVIDENCE_REF']??null)!==$ref) throw new \DomainException('REVIEW: unmanaged or mismatched certificate');
        $key=substr($ref,strlen(self::PREFIX));$fp=self::fingerprint($certificate);
        $q=$db->prepare('SELECT UUID_EVENT,REQUEST_ID,CORRELATION_ID,CAUSATION_ID,ACTION,RESULT,
            RESOURCE_TYPE,RESOURCE_ID,SOURCE_ENVIRONMENT,ACTOR_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=?
            ORDER BY ID LIMIT 3 FOR UPDATE');
        if (!$q instanceof \PDOStatement||!$q->execute([self::RESOURCE,$key]))
            throw new \RuntimeException('Owner certificate journal unavailable');
        $events=$q->fetchAll(PDO::FETCH_ASSOC);
        return self::decode($certificate,$events,self::clock($db));
    }

    /** Pure validation also used by the standalone regression runner. */
    public static function decode(array $certificate,array $events,string $now):array
    {
        $ref=self::reference((string)$certificate['DS_ORDER'],(int)$certificate['ID_INSC']);
        $key=substr($ref,strlen(self::PREFIX));$fp=self::fingerprint($certificate);
        if (($certificate['EVIDENCE_REF']??null)!==$ref||!self::date($now)
            ||!array_is_list($events)||count($events)<1||count($events)>2)
            throw new \DomainException('REVIEW: incomplete owner certificate history');
        foreach ($events as $e) {
            if (!self::uuid($e['UUID_EVENT']??null)||!self::uuid($e['REQUEST_ID']??null)
                ||($e['RESOURCE_TYPE']??null)!==self::RESOURCE
                ||($e['RESOURCE_ID']??null)!==(string)$certificate['ID_INSC']
                ||($e['CORRELATION_ID']??null)!==$key||($e['SOURCE_ENVIRONMENT']??null)!=='DEV'
                ||($e['RESULT']??null)!=='SUCCESS'||!self::actor($e['ACTOR_ID']??null)
                ||!is_string($e['CHANGESET_JSON']??null)||strlen($e['CHANGESET_JSON'])>4096)
                throw new \DomainException('REVIEW: invalid owner certificate audit envelope');
        }
        $issue=$events[0];$p=json_decode($issue['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        if (($issue['ACTION']??null)!==self::ISSUE||($issue['CAUSATION_ID']??null)!==null
            ||($issue['BEFORE_HASH']??null)!==null
            ||($issue['ACTOR_ID']??null)!==$certificate['VERIFIED_BY']
            ||!is_array($p)||($p['version']??null)!==2
            ||($p['certificate_fingerprint']??null)!==$fp
            ||!self::uuid($p['uuid_payment']??null)||!self::sha($p['coverage_fingerprint']??null)
            ||!self::sha($p['proof_reference_hash']??null)||!self::sha($p['proof_hash']??null)
            ||!self::date($p['valid_until']??null)||!self::date($certificate['VERIFIED_AT']??null)
            ||$p['valid_until']<=$certificate['VERIFIED_AT']||$certificate['VERIFIED_AT']>$now)
            throw new \DomainException('REVIEW: invalid owner certificate issuance');
        // MySQL JSON may reorder keys. Compare a canonical fixed-field shape
        // rather than the driver's object serialization order.
        $fields=['version','certificate_fingerprint','uuid_payment','coverage_fingerprint',
            'proof_reference_hash','proof_hash','valid_until'];
        if (count($p)!==count($fields)) throw new \DomainException('REVIEW: unknown issuance evidence fields');
        $canonical=[];
        foreach ($fields as $field) $canonical[$field]=$p[$field];
        $p=$canonical;
        $issueHash=self::eventDigest($ref,self::ISSUE,$issue['REQUEST_ID'],$issue['ACTOR_ID'],null,null,$p);
        if (($issue['AFTER_HASH']??null)!==$issueHash)
            throw new \DomainException('REVIEW: owner issuance evidence digest differs');
        $revoked=null;
        if (isset($events[1])) {
            $r=$events[1];$rp=json_decode($r['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
            if (($r['ACTION']??null)!==self::REVOKE||($r['CAUSATION_ID']??null)!==$issue['UUID_EVENT']
                ||$r['UUID_EVENT']===$issue['UUID_EVENT']||$r['REQUEST_ID']===$issue['REQUEST_ID']
                ||($r['BEFORE_HASH']??null)!==$issueHash
                ||!is_array($rp)||($rp['version']??null)!==2
                ||($rp['certificate_fingerprint']??null)!==$fp
                ||count($rp)!==4||!self::sha($rp['revocation_proof_hash']??null)
                ||!self::sha($rp['revocation_reference_hash']??null))
                throw new \DomainException('REVIEW: invalid owner certificate revocation');
            $revocationHash=self::eventDigest($ref,self::REVOKE,$r['REQUEST_ID'],$r['ACTOR_ID'],
                $issue['UUID_EVENT'],$issueHash,$rp);
            if (($r['AFTER_HASH']??null)!==$revocationHash)
                throw new \DomainException('REVIEW: owner revocation evidence digest differs');
            $revoked=['event'=>$r['UUID_EVENT'],'request'=>$r['REQUEST_ID'],'actor'=>$r['ACTOR_ID'],
                'proof_hash'=>$rp['revocation_proof_hash'],'reference_hash'=>$rp['revocation_reference_hash']];
        }
        return ['active'=>$revoked===null&&$now<$p['valid_until'],'issue_event'=>$issue['UUID_EVENT'],
            'issue_request'=>$issue['REQUEST_ID'],'issue_hash'=>$issueHash,'proof'=>$p,'revoked'=>$revoked];
    }

    // Integrity digest of the complete immutable event payload, not a
    // signature or replacement for the independently authorized evidence.
    private static function eventDigest(string $ref,string $action,string $request,string $actor,
        ?string $cause,?string $before,array $proof):string
    {
        ksort($proof,SORT_STRING);
        return hash('sha256',json_encode(['course-owner-event-v2',$ref,$action,$request,
            $actor,$cause,$before,$proof],JSON_THROW_ON_ERROR));
    }

    public static function append(PDO $db,array $certificate,string $request,string $actor,
        array $proof,?string $cause=null,?string $before=null):string
    {
        self::transaction($db);
        if (!self::uuid($request)||!self::actor($actor)) throw new \DomainException('Invalid certificate audit actor/request');
        $fp=self::fingerprint($certificate);
        $ref=self::reference((string)$certificate['DS_ORDER'],(int)$certificate['ID_INSC']);
        if ($certificate['EVIDENCE_REF']!==$ref||($proof['version']??null)!==2
            ||($proof['certificate_fingerprint']??null)!==$fp
            ||($cause===null?$before!==null:(!self::uuid($cause)||!self::sha($before))))
            throw new \DomainException('Invalid certificate audit scope');
        return (new SifAuditEventRepository())->append($db,[
            'request_id'=>$request,'correlation_id'=>substr($ref,strlen(self::PREFIX)),
            'causation_id'=>$cause,'action'=>$cause===null?self::ISSUE:self::REVOKE,'result'=>'SUCCESS',
            'resource_type'=>self::RESOURCE,'resource_id'=>(string)$certificate['ID_INSC'],
            'source_environment'=>'DEV','source_channel'=>'INTRANET','actor_type'=>'USER','actor_id'=>$actor,
            'before_hash'=>$before,'after_hash'=>self::eventDigest($ref,$cause===null?self::ISSUE:self::REVOKE,
                $request,$actor,$cause,$before,$proof),
            'changeset'=>$proof,'occurred_at'=>self::clock($db),
        ]);
    }
}
