<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\GiftRedemptionEvidenceReader;

/**
 * Native CUR010 shared commercial exclusion. The root owner already holds
 * its edition lease; other editions of the physical commercial family must
 * be locked before invoking any specialist writer. Never let a shared
 * receipt, payer or entitlement be treated as an individual enrollment.
 * The callback must use the supplied SIF/WEB sessions, not another HTTP
 * process that would deadlock acquiring the same WEB lifecycle lease.
 */
final class CourseCancellationSpecialistLease
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \DomainException('CUR010 specialist commercial scope unavailable');
        return $q;
    }

    /** Called under already verified edition leases, also in HMAC mode
     * where the lease belongs to the remote INTRA session. Require the exact
     * root marker and reject a sibling's orphaned marker before any effect. */
    public static function assertMarkers(PDO $web,array $scope,string $root,string $request):void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$request))
            throw new \DomainException('CUR010 specialist marker scope unavailable');
        self::assertMarkerScope($web,$scope,$root,$request);
    }

    /** Individual withdrawal does not own a CUR010 root. Every edition must
     * be free of admission markers, including the selected edition. */
    private static function assertMarkerScope(PDO $web,array $scope,string $root,?string $request):void
    {
        if ($web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'
            || !is_array($scope['editions']??null)||!in_array($root,$scope['editions'],true))
            throw new \DomainException('CUR010 specialist marker scope unavailable');
        foreach ($scope['editions'] as $edition) {
            Roots::editionLock($edition);
            $rows=self::q($web,'SELECT a.REQUEST_ID FROM curs c LEFT JOIN intra_cur010_edition_admission a ON a.`ANY`=c.`ANY` AND a.MES=c.MES AND a.CURS=c.CURS WHERE c.`ANY`=? AND c.MES=? AND c.CURS=?',explode(':',$edition,3))->fetchAll(PDO::FETCH_COLUMN);
            if (!self::matchesAdmissionMarker($rows,$edition===$root?$request:null))
                throw new \DomainException('CUR010 specialist edition admission pending',409);
        }
    }

    /** Exactly one real course edition and exactly the required marker.
     * Null means no marker, not an absent, duplicate or unverified edition. */
    public static function matchesAdmissionMarker(array $rows,?string $expected):bool
    {return $rows===[$expected]&&($expected===null||preg_match('/^[a-f0-9]{32}$/D',$expected)===1);}

    private static function number(mixed $v):int
    {
        if ((!is_int($v)&&!is_string($v)) || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)
            || (int)$v>2147483647) throw new \DomainException('CUR010 specialist commercial identity unavailable');
        return (int)$v;
    }

    private static function cents(mixed $v):int
    {
        if ((!is_string($v)&&!is_int($v)) || !preg_match('/^[0-9]{1,10}(?:\\.[0-9]{1,2})?$/D',(string)$v))
            throw new \DomainException('CUR010 specialist original amount unavailable');
        $parts=explode('.',(string)$v,2);
        return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
    }

    /** Normalize only immutable commercial membership; an academic state
     * transition is not a membership change. Monetary/fiscal proofs belong
     * to the native provider, NEVER this classifier. */
    public static function scope(array $binding,array $rows,array $gifts):array
    {
        $id=self::number($binding['enrollment_id']??null);
        $owner=$binding['owner']??null;$edition=$binding['edition_id']??null;
        if (!in_array($owner,['PACK','GRUP','USOC','REGAL'],true) || !is_string($edition)
            || $rows===[] || count($rows)>2000 || !array_is_list($rows) || !array_is_list($gifts))
            throw new \DomainException('CUR010 specialist commercial scope unavailable');
        Roots::editionLock($edition);
        $members=[];$editions=[];$pay=null;
        foreach ($rows as $row) {
            $member=self::number($row['ID']??null);$p=self::number($row['IDPAG']??null);
            $month=(string)($row['MES']??'');
            if (!preg_match('/^(0?[1-9]|1[0-2])$/D',$month)) throw new \DomainException('CUR010 invalid commercial edition');
            $e=sprintf('%s:%02d:%s',(string)($row['ANY']??''),(int)$month,(string)($row['CURS']??''));
            Roots::editionLock($e);
            if (isset($members[$member]) || ($pay!==null && $pay!==$p))
                throw new \DomainException('CUR010 specialist commercial graph ambiguous');
            $pay=$p;$editions[$e]=true;
            $members[$member]=['id'=>$member,'edition'=>$e,'idpag'=>$p,
                'type'=>$row['TIPUS_INSC']??null,'discount'=>$row['TIPUS_DESC']??null,
                'usoc_model'=>trim((string)($row['USOC_PAYMENT_MODEL']??'')),
                // The approved pending-decision policy must not reprice or debit any member.
                'price_cents'=>self::cents($row['A_PAGAR']??null),'payment_cents'=>self::cents($row['PAGAMENT']??null)];
        }
        $target=$members[$id]??null;
        if ($target===null || $target['edition']!==$edition) throw new \DomainException('CUR010 specialist child outside commercial scope');
        $matched=[];
        if ($target['type']==='P') $matched[]='PACK';
        if ($target['type']==='G') $matched[]='GRUP';
        if ((int)$target['discount']===4 || $target['usoc_model']!=='') $matched[]='USOC';
        if ($target['type']==='R' || $gifts!==[]) $matched[]='REGAL';
        if ($matched!==[$owner]) throw new \DomainException('CUR010 specialist commercial owner changed or ambiguous');
        $gift=null;
        if ($owner==='PACK' || $owner==='GRUP') {
            $type=$owner==='PACK'?'P':'G';
            // The product-specific owner must resolve mixed families rather
            // than treating a foreign participant as part of this receipt.
            foreach ($members as $member)
                if ($member['type']!==$type || (int)$member['discount']===4 || $member['usoc_model']!=='')
                    throw new \DomainException('CUR010 mixed shared commercial family');
        } elseif ($owner==='USOC') {
            if (count($members)!==1 || (int)$target['discount']!==4
                || !in_array($target['usoc_model'],['AFFILIATE_DISCOUNT','ENTITY_FINANCING'],true))
                throw new \DomainException('CUR010 USOC model or payer family requires review');
        } else {
            if (count($members)!==1 || count($gifts)!==1 || !in_array($target['type'],['I','R'],true))
                throw new \DomainException('CUR010 REGAL entitlement scope requires review');
            $g=$gifts[0];$gift=self::number($g['ID']??null);
            if (self::number($g['USAT']??null)!==$id || !is_string($g['code_hash']??null)
                || !preg_match('/^[a-f0-9]{64}$/D',$g['code_hash']))
                throw new \DomainException('CUR010 REGAL original linkage differs');
        }
        ksort($members,SORT_NUMERIC);$keys=array_keys($editions);sort($keys,SORT_STRING);
        return ['owner'=>$owner,'enrollment_id'=>$id,'idpag'=>$pay,'edition'=>$edition,
            'editions'=>$keys,'members'=>$members,'gift_id'=>$gift,
            // Store only a one-way digest of the private WEB gift association.
            'gift_binding_hash'=>$gift===null?null:hash('sha256',json_encode($gifts[0],JSON_THROW_ON_ERROR))];
    }

    public static function load(PDO $web,array $binding):array
    {
        $id=self::number($binding['enrollment_id']??null);
        $lock=$web->inTransaction()?' FOR SHARE':'';
        $p=self::q($web,'SELECT IDPAG FROM inscripcions WHERE ID=?'.$lock,[$id])->fetchAll(PDO::FETCH_COLUMN);
        if (count($p)!==1) throw new \DomainException('CUR010 specialist child unavailable');
        $pay=self::number($p[0]);
        $rows=self::q($web,'SELECT ID,IDPAG,`ANY`,MES,CURS,TIPUS_INSC,TIPUS_DESC,USOC_PAYMENT_MODEL,A_PAGAR,PAGAMENT
            FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001'.$lock,[$pay])->fetchAll(PDO::FETCH_ASSOC);
        $gifts=self::q($web,'SELECT g.ID,g.USAT,LOWER(SHA2(TRIM(g.CODI),256)) AS code_hash
            FROM regal g JOIN inscripcions i ON i.ID=g.USAT
            WHERE i.IDPAG=? ORDER BY g.ID LIMIT 2'.$lock,[$pay])->fetchAll(PDO::FETCH_ASSOC);
        return self::scope($binding,$rows,$gifts);
    }

    /** A callback/charge with no terminal matching receipt is NOT a clean
     * payment scope. Do not retire an intent or fabricate a payment here.
     * A native owner still has to verify payer, lots, fiscal/entitlement
     * disposition and apply its authorized economic/academic command. */
    public static function assertIdlePay(PDO $sif,array $scope):void
    {
        $idpag=self::number($scope['idpag']??null);$gift=$scope['gift_id']??null;
        $where='i.IDPAG=?';$args=[$idpag];
        if ($gift!==null) {$where.=" OR (i.SOURCE_TYPE='REGAL' AND i.SOURCE_ID=?)";$args[]=(string)self::number($gift);}
        $types=self::q($sif,"SELECT DISTINCT i.SOURCE_TYPE,i.IDPAG FROM redsys_payment_intent i WHERE ($where)",$args)->fetchAll(PDO::FETCH_ASSOC);
        $repo=new RedsysPaymentIntentRepository();
        foreach ($types as $t) {
            if (!is_string($t['SOURCE_TYPE']??null) || $t['SOURCE_TYPE']===''
                || $repo->findUnnotifiedByIdpag($sif,$t['SOURCE_TYPE'],self::number($t['IDPAG']??null),true)!==[])
                throw new \DomainException('CUR010 specialist original payment intent pending');
        }
        $pending=self::q($sif,"SELECT 1 FROM redsys_payment_intent i
            LEFT JOIN payment_transaction pt ON pt.DS_ORDER=i.DS_ORDER
            WHERE ($where) AND pt.UUID_PAYMENT IS NULL AND (
              EXISTS (SELECT 1 FROM redsys_notifications n WHERE n.DS_ORDER=i.DS_ORDER AND n.STATUS='VALIDATED')
              OR EXISTS (SELECT 1 FROM redsys_callback_queue q WHERE q.UUID_INTENT=i.UUID_INTENT)
              OR EXISTS (SELECT 1 FROM payment_external_receipt_claim c WHERE c.RECEIPT_KEY=CONCAT('DS_ORDER|',i.DS_ORDER))
            ) LIMIT 1",$args)->fetchColumn();
        if ($pending!==false) throw new \DomainException('CUR010 specialist original receipt requires reconciliation');
    }

    /** Root is borrowed, never acquired/released here. Additional edition
     * locks are NOWAIT, preserving existing lock order and preventing a
     * deadlock with another cancellation already holding a sibling edition. */
    public static function run(PDO $sif,PDO $web,array $binding,\Closure $rootFence,\Closure $run):mixed
    {
        if (!is_string($binding['operation_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$binding['operation_id']))
            throw new \DomainException('CUR010 specialist original request unavailable',409);
        return self::runScoped($sif,$web,$binding,$rootFence,$run,'COURSE');
    }

    public static function runIndividualPreview(PDO $sif,PDO $web,array $binding,\Closure $rootFence,\Closure $run):mixed
    {return self::runScoped($sif,$web,$binding,$rootFence,$run,'INDIVIDUAL_PREVIEW');}

    public static function runIndividualWrite(PDO $sif,PDO $web,array $binding,\Closure $rootFence,\Closure $run):mixed
    {return self::runScoped($sif,$web,$binding,$rootFence,$run,'INDIVIDUAL_WRITE');}

    private static function assertIndividualWriterCoverage(PDO $web):void
    {
        $reason=Cur010PhpAdmissionReadiness::diagnostic($web,false,true);
        if ($reason!=='QUALIFIED') {
            error_log('SIF_INDIVIDUAL_SPECIALIST_WRITER_COVERAGE reason='.$reason);
            throw new \DomainException('FAC044_WRITER_COVERAGE_UNVERIFIED',503);
        }
    }

    private static function runScoped(PDO $sif,PDO $web,array $binding,\Closure $rootFence,\Closure $run,string $mode):mixed
    {
        $individual=$mode!=='COURSE';
        if ($individual&&(array_key_exists('operation_id',$binding)||!in_array($binding['owner']??null,['PACK','GRUP','USOC'],true)))
            throw new \DomainException('Invalid individual specialist binding',409);
        if (getenv('SIF_ENV')!=='development' || !ManualLinkedRuntime::fenceEnabled()
            || $sif->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($sif->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || $sif===$web || $sif->inTransaction() || $web->inTransaction() || $rootFence()!==true)
            throw new \DomainException('CUR010 specialist lease unavailable');
        TransitionalBusinessRuntime::assertDatabase($sif,'sif');
        TransitionalBusinessRuntime::assertDatabase($web,'web');
        $pair=$individual?Cur010ProjectionScope::pair($sif,$web):null;
        if ($mode==='INDIVIDUAL_WRITE') self::assertIndividualWriterCoverage($web);
        $original=self::load($web,$binding);
        $root=Roots::editionLock($original['edition']);
        $session=self::q($sif,'SELECT CONNECTION_ID()')->fetchColumn();
        if (!is_numeric($session) || (int)$session<1 ||
            (string)self::q($sif,'SELECT IS_USED_LOCK(?)',[$root])->fetchColumn()!==(string)$session)
            throw new \DomainException('CUR010 original root lock missing');
        $locks=[];$webLease=null;
        try {
            foreach ($original['editions'] as $edition) {
                if ($edition===$original['edition']) continue;
                $name=Roots::editionLock($edition);
                if (self::q($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()!==null)
                    throw new \DomainException('CUR010 specialist sibling edition busy');
                // Track even an uncertain result; cleanup only a lock this
                // exact connection owns. Never retry GET_LOCK.
                $locks[$name]=false;
                $got=self::q($sif,'SELECT GET_LOCK(?,0)',[$name])->fetchColumn();
                if (in_array($got,[0,'0'],true)) {unset($locks[$name]);throw new \DomainException('CUR010 specialist sibling edition busy');}
                if ((string)$got!=='1' || (string)self::q($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()!==(string)$session)
                    throw new \DomainException('CUR010 specialist sibling lease uncertain');
                $locks[$name]=true;
                (new Roots())->assertIngressAvailable($sif,$edition);
            }
            // Individual owner also participates in the existing CURS and
            // UC014 receipt exclusion, before acquiring the WEB family locks.
            // No invented CUR010 admission marker and no re-entrant acquisition.
            if ($individual) {
                $ids=array_keys($original['members']);
                $names=[...array_map(TransitionalProjectionIngress::lockName(...),$ids),
                    ...array_map(static fn(int $id):string=>'sif:uc014:course:'.$id,$ids)];
                foreach ($names as $name) {
                    if (self::q($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()!==null)
                        throw new \DomainException('Individual specialist payment scope busy',409);
                    $locks[$name]=false;
                    $got=self::q($sif,'SELECT GET_LOCK(?,0)',[$name])->fetchColumn();
                    if (in_array($got,[0,'0'],true)) {unset($locks[$name]);throw new \DomainException('Individual specialist payment scope busy',409);}
                    if ((string)$got!=='1'||(string)self::q($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()!==(string)$session)
                        throw new \DomainException('Individual specialist payment lease uncertain',409);
                    $locks[$name]=true;
                }
            }
            $webLease=CrossChannelEnrollmentLease::acquire($web,array_keys($original['members']));
            $current=static function()use($rootFence,$sif,$web,$binding,$original,$session,$root,$locks,$webLease,$individual,$pair,$mode):bool {
                if ($rootFence()!==true || (string)self::q($sif,'SELECT CONNECTION_ID()')->fetchColumn()!==(string)$session)
                    return false;
                foreach ([$root,...array_keys($locks)] as $name)
                    if ((string)self::q($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()!==(string)$session) return false;
                $webLease->checkpoint();
                if ($individual) {
                    if (Cur010ProjectionScope::pair($sif,$web)!==$pair) return false;
                    self::assertMarkerScope($web,$original,$binding['edition_id'],null);
                    if ($mode==='INDIVIDUAL_WRITE') self::assertIndividualWriterCoverage($web);
                } else self::assertMarkers($web,$original,$binding['edition_id'],$binding['operation_id']);
                return self::load($web,$binding)===$original;
            };
            if (!$current()) throw new \DomainException('CUR010 specialist commercial graph changed');
            self::assertIdlePay($sif,$original);
            if ($original['gift_id']!==null && (new GiftRedemptionEvidenceReader())->read($web,$sif,$original['enrollment_id'],$original['gift_id'])!==GiftRedemptionEvidenceReader::VERIFIED)
                throw new \DomainException('CUR010 REGAL consumed entitlement is unverified');
            if (!$current()) throw new \DomainException('CUR010 specialist commercial graph changed');
            $result=$run($current,$original);
            if ($sif->inTransaction() || $web->inTransaction() || !$current())
                throw new \DomainException('CUR010 specialist result requires recovery');
            // Late evidence is not a reason to repeat an already committed
            // native step; the coordinator treats this as uncertain.
            self::assertIdlePay($sif,$original);
            return $result;
        } finally {
            $failure=null;
            try {$webLease?->release();}
            catch (\Throwable $e) {$failure=$e;}
            foreach (array_reverse($locks,true) as $name=>$confirmed) {
                try {
                    if ($sif->inTransaction() || (string)self::q($sif,'SELECT CONNECTION_ID()')->fetchColumn()!==(string)$session)
                        throw new \DomainException('CUR010 specialist sibling cleanup unavailable');
                    $held=(string)self::q($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()===(string)$session;
                    if ($held) {
                        if ((string)self::q($sif,'SELECT RELEASE_LOCK(?)',[$name])->fetchColumn()!=='1'
                            || (string)self::q($sif,'SELECT IS_USED_LOCK(?)',[$name])->fetchColumn()===(string)$session)
                            throw new \DomainException('CUR010 specialist sibling release uncertain');
                    } elseif ($confirmed) throw new \DomainException('CUR010 specialist sibling lease lost');
                } catch (\Throwable $e) {$failure??=$e;}
            }
            if ($failure!==null) throw new \RuntimeException('CUR010 specialist lease cleanup uncertain; recover original request',0,$failure);
        }
    }
}

