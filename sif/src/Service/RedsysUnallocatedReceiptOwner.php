<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentRepository;

/**
 * FAC044's private owner for a verified bank capture not booked by SIF.
 * One non-spendable case per physical order; never a synthetic CHARGE or lot,
 * never an attribution of a shared payment to students or a gift beneficiary.
 */
final class RedsysUnallocatedReceiptOwner
{
    public const ACTOR='svc-fac044-intake';
    public const SCHEMA='FAC044_UNALLOCATED_RECEIPT_V1';
    private const SOURCES=['CURS','PACK','GRUP','USOC_ALUMNE','REGAL'];

    public static function enabled():bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1';
    }

    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('FAC044 unallocated receipt requires review');}

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \RuntimeException('FAC044 receipt owner read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Roster is a privately approved view grant, not any browser role or
     * independent evidence of economic ownership. No case decision rights. */
    public static function roster(array $actors):array
    {
        self::need(array_is_list($actors) && count($actors)>=2 && count($actors)<=100);
        $seen=[];
        foreach ($actors as $actor) {
            self::need(is_string($actor)&&trim($actor)===$actor&&$actor!==''&&strlen($actor)<=100&&!isset($seen[$actor]));
            $seen[$actor]=true;
        }
        self::need(isset($seen[self::ACTOR]));
        $out=array_keys($seen);sort($out,SORT_STRING);return $out;
    }

    public static function identity(string $order):array
    {
        self::need(preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)===1);
        $key='UNALLOCATED_REDSYS:'.$order;
        $h=hash('sha256',$key);
        return ['origin_key'=>$key,'case_id'=>substr($h,0,8).'-'.substr($h,8,4).'-8'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12)];
    }

    /** Bounded keyset, no user input to the SQL predicate except cursor.
     * Rows already imported are excluded, even if their review later closes. */
    public static function candidates(PDO $db,int $after=0):array
    {
        self::need(self::enabled() && $after>=0);
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $rows=self::rows($db,"SELECT q.ID,n.DS_ORDER FROM redsys_callback_queue q
            JOIN redsys_notifications n ON n.ID=q.NOTIFICATION_ID
            JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
            LEFT JOIN pending_refund_case c ON c.origin_key=UNHEX(SHA2(CONCAT('UNALLOCATED_REDSYS:',n.DS_ORDER),256))
            WHERE q.ID>? AND i.SOURCE_TYPE IN ('CURS','PACK','GRUP','USOC_ALUMNE','REGAL')
              AND n.STATUS='VALIDATED' AND n.SIGNATURE_VALID=1
              AND EXISTS(SELECT 1 FROM redsys_signed_callback_evidence e WHERE BINARY e.DS_ORDER=BINARY n.DS_ORDER
                AND BINARY e.PAYLOAD_HASH=BINARY n.PAYLOAD_HASH AND e.STATUS='CAPTURED')
              AND ((q.STATUS='INCIDENT' AND (c.case_id IS NULL OR (c.state='REVIEW' AND (c.version=1 OR JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.allocation_status'))='CUSTODY_OPEN'))))
                OR (q.STATUS='INCIDENT' AND c.state='FISCAL_REVIEW' AND JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.allocation_status'))='CUSTODY_ENROLLMENT_PROJECTION_PENDING')
                OR (q.STATUS='PROCESSED' AND c.version IN (1,2) AND c.state='REVIEW'))
            ORDER BY q.ID LIMIT 101",[$after]);
        $more=count($rows)>100;$rows=array_slice($rows,0,100);
        return ['rows'=>$rows,'next_after'=>$more?(int)end($rows)['ID']:null];
    }

    /** All selection, authorization and writing occurs on the owner session.
     * Order lock is acquired BEFORE transaction/row locks, like ingress. */
    public function process(PDO $db,int $job,string $order,array $roster,bool $apply=false):string
    {
        self::need(self::enabled() && $job>0 && !$db->inTransaction());
        $grants=self::roster($roster);
        self::identity($order);
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try {
            if (!$db->beginTransaction()) throw new \RuntimeException('FAC044 owner transaction unavailable');
            try {
                CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
                $rows=self::rows($db,'SELECT q.STATUS FROM redsys_callback_queue q JOIN redsys_notifications n ON n.ID=q.NOTIFICATION_ID
                    WHERE q.ID=? AND BINARY n.DS_ORDER=BINARY ? FOR UPDATE',[$job,$order]);
                self::need(count($rows)===1);
                $cases=new PendingRefundCases($db);
                $case=$cases->revisitCustodyBalance($order,$apply);
                $revisit=$case!==null;
                if (!$revisit) $case=$rows[0]['STATUS']==='PROCESSED'
                    ? (new PendingRefundCases($db))->recordUnallocatedReceiptAssigned($job,$order,$apply)
                    : (new PendingRefundCases($db))->recordUnallocatedReceiptReview(self::lockedProof($db,$job,$order),$grants,$apply);
                if (!$revisit&&$rows[0]['STATUS']==='INCIDENT'&&$case==='REUSED')
                    $case=(new PendingRefundCases($db))->resolveUnallocatedFullReturn($job,$order,$apply);
                if ($apply) {
                    if (!$db->commit()) throw new \RuntimeException('FAC044 owner commit uncertain');
                } elseif (!$db->rollBack()) throw new \RuntimeException('FAC044 owner preview cleanup uncertain');
                return $case;
            } catch (\Throwable $e) {
                if ($db->inTransaction() && !$db->rollBack()) throw new \RuntimeException('FAC044 owner cleanup uncertain',0,$e);
                throw $e;
            }
        } finally {
            RedsysOrderCriticalSection::release($db,$lock);
        }
    }

    /** Re-read everything under the bank lock; no trust in case/display or
     * the historic diagnostic amount. The incident binds the canonical job. */
    public static function lockedProof(PDO $db,int $job,string $order):array
    {
        self::need(self::enabled() && $db->inTransaction() && $job>0);
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        [$r,$uuid,$incident,$diagnostic]=self::lockedReceipt($db,$job,$order);
        self::need($r['QUEUE_STATUS']==='INCIDENT' && $r['UUID_PAYMENT']===null);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        self::need($repo->findByExternalReceipt($db,['ds_order'=>$order],true)===null);
        return self::proof($r,$uuid,$incident)+['diagnostic_kind'=>$diagnostic];
    }

    /** The assignment may arrive after an operator repairs the receipt.
     * Record only the fact of complete canonical allocation, not whether a
     * return is owed. Known duplicates/excess still require the refund owner. */
    public static function lockedAssignedProof(PDO $db,int $job,string $order):array
    {
        [$r,$uuid,$incident,$diagnostic]=self::lockedReceipt($db,$job,$order);
        self::need($r['QUEUE_STATUS']==='PROCESSED' && CourseReceiptOwnershipJournal::uuid($r['UUID_PAYMENT']??null));
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $p=$repo->findByExternalReceipt($db,['ds_order'=>$order],true);
        self::need(is_array($p));
        $allocation=self::rows($db,'SELECT COUNT(*) AS N,SUM(IMPORT_ASSIGNAT) AS TOTAL FROM payment_allocation
            WHERE UUID_PAYMENT=?',[$p['UUID_PAYMENT']]);
        self::need(RedsysUnallocatedReceiptReview::settled($r,$p,$allocation[0]??[]));
        return ['original'=>self::identityProof($r,$uuid,$incident)+['diagnostic_kind'=>$diagnostic],'uuid_payment'=>$p['UUID_PAYMENT']];
    }

    private static function lockedReceipt(PDO $db,int $job,string $order):array
    {
        self::need(self::enabled() && $db->inTransaction() && $job>0);
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $lock='sif:redsys:order:'.substr(hash('sha256',$order),0,40);
        $q=$db->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');
        self::need($q->execute([$lock]) && (int)$q->fetchColumn()===1);
        $rows=self::rows($db,RedsysUnallocatedReceiptReview::receiptSql().'
            WHERE q.ID=? AND BINARY i.DS_ORDER=BINARY ? LIMIT 2 FOR UPDATE',[$job,$order]);
        self::need(count($rows)===1);
        $r=$rows[0];
        self::need(RedsysUnallocatedReceiptReview::authenticated($r) && $r['DS_ORDER']===$order);
        $q=self::rows($db,'SELECT UUID_JOB FROM redsys_callback_queue WHERE ID=? FOR UPDATE',[$job]);
        self::need(count($q)===1 && CourseReceiptOwnershipJournal::uuid($q[0]['UUID_JOB']));
        $uuid=$q[0]['UUID_JOB'];
        $incident=self::rows($db,"SELECT UUID_INCIDENT,DETAILS FROM errors_verifactu
            WHERE IDEMPOTENCY_KEY=? AND SOURCE_TYPE='REDSYS_WORKER' AND RESOURCE_TYPE='REDSYS_CALLBACK_JOB'
                AND RESOURCE_ID=? AND SOURCE_ID=? AND REASON_CODE='CALLBACK_PROCESSING_FAILED'
                AND TIPUS_INCIDENCIA='REDSYS_CALLBACK' LIMIT 2 FOR UPDATE",['REDSYS_CALLBACK|JOB:'.$uuid,$uuid,$uuid]);
        self::need(count($incident)===1 && CourseReceiptOwnershipJournal::uuid($incident[0]['UUID_INCIDENT']));
        $details=json_decode((string)$incident[0]['DETAILS'],true);
        return [$r,$uuid,$incident[0]['UUID_INCIDENT'],self::diagnosticKind($r,$details['unallocated_receipt_review']??null)];
    }

    /** Classification is an original worker diagnostic, not authorization.
     * Its binding must match the independent custody read before displaying it. */
    public static function diagnosticKind(array $r,mixed $d):string
    {
        if (!is_array($d) || ($d['available_for_refund']??null)!==false) return 'UNCLASSIFIED';
        foreach (['source_type'=>'SOURCE_TYPE','source_id'=>'SOURCE_ID','uuid_intent'=>'UUID_INTENT',
            'ds_order'=>'DS_ORDER','receipt_sha256'=>'PAYLOAD_HASH','bank_amount'=>'IMPORT','currency'=>'CURRENCY'] as $k=>$column) {
            if (($d[$k]??null)!==($r[$column]??null)) return 'UNCLASSIFIED';
        }
        return match($d['classification']??null) {
            'DUPLICATE_UNALLOCATED'=>'DUPLICATE_REVIEW',
            'EXCESS_UNALLOCATED'=>($r['SOURCE_TYPE']??null)==='CURS'?'EXCESS_REVIEW':'UNCLASSIFIED',
            default=>'UNCLASSIFIED',
        };
    }

    /** Canonical minimal proof. No signed envelope, requester identity,
     * commercial snapshot or actual payer details are exposed in FAC044. */
    public static function proof(array $receipt,string $job,string $incident):array
    {
        self::need(($receipt['QUEUE_STATUS']??null)==='INCIDENT' && ($receipt['UUID_PAYMENT']??null)===null);
        return self::identityProof($receipt,$job,$incident);
    }

    private static function identityProof(array $receipt,string $job,string $incident):array
    {
        self::need(RedsysUnallocatedReceiptReview::authenticated($receipt)
            && CourseReceiptOwnershipJournal::uuid($job)&&CourseReceiptOwnershipJournal::uuid($incident)
            && CourseReceiptOwnershipJournal::uuid($receipt['UUID_INTENT']??null)
            && in_array($receipt['SOURCE_TYPE']??null,self::SOURCES,true)
            && is_string($receipt['SOURCE_ID']??null) && preg_match('/^[A-Za-z0-9._:-]{1,100}$/D',$receipt['SOURCE_ID'])===1
            && preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$receipt['DS_ORDER'])===1);
        $scope=self::specialistScope($receipt);
        $cents=(int)str_replace('.','',$receipt['IMPORT']);
        self::need($cents>0 && $cents<=999999999999);
        return ['schema'=>self::SCHEMA,'ds_order'=>$receipt['DS_ORDER'],
            'uuid_intent'=>$receipt['UUID_INTENT'],'uuid_job'=>$job,'uuid_incident'=>$incident,
            'source_type'=>$receipt['SOURCE_TYPE'],'source_id'=>$receipt['SOURCE_ID'],
            'receipt_sha256'=>$receipt['PAYLOAD_HASH'],'bank_cents'=>$cents,'currency'=>'EUR',
            'commercial_scope_sha256'=>$scope];
    }

    /** Per-channel producer validates the original frozen source, never
     * resolves a payer from IDPAG or allocates a shared capture by member. */
    public static function specialistScope(array $r):string
    {
        $raw=$r['SNAPSHOT_JSON']??null;
        self::need(is_string($raw));
        $s=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($s));
        $id=(string)$r['SOURCE_ID'];
        $idpag=(string)($r['IDPAG']??'');
        $payment=$s['payment']??[];
        $p=(string)($payment['idpag']??$payment['IDPAG']??$s['inscription']['IDPAG']??'');
        $positive=static fn(string $v):bool=>preg_match('/^[1-9][0-9]{0,15}$/D',$v)===1;
        switch ($r['SOURCE_TYPE']) {
            case 'CURS':
            case 'USOC_ALUMNE':
                self::need($positive($id) && $positive($idpag) && $p===$idpag
                    && (string)($s['inscription']['ID']??'')===$id);
                if ($r['SOURCE_TYPE']==='USOC_ALUMNE') self::need(is_array($s['usoc']??null)
                    && array_key_exists('entity_amount',$s['usoc']));
                break;
            case 'PACK':
                $pack=$s['pack']??[];
                self::need($positive($id) && (string)($pack['ID_PACK']??$pack['id_pack']??$pack['id']??'')===$id
                    && $positive($idpag) && ($p===''||$p===$idpag)
                    && is_array($s['items']??null) && count($s['items'])>=2);
                break;
            case 'GRUP':
                self::need($positive($idpag) && $p===$idpag && is_array($s['items']??null) && $s['items']!==[]);
                break;
            case 'REGAL':
                $gift=$s['gift']??[];
                self::need($positive($id) && (string)($gift['ID']??$gift['id']??'')===$id);
                break;
            default: throw new \DomainException('FAC044 unsupported receipt source');
        }
        // Digest only: the commercial snapshot may contain private payer and
        // participant information. Keep it in the original intent.
        return hash('sha256',$raw);
    }

    /** MySQL JSON storage canonicalizes object key order. Preserve types
     * and values, allowing only storage reordering on replay. */
    public static function sameAssignmentProof(array $left,array $right):bool
    {
        foreach ([$left,$right] as $v) if (!is_array($v['original']??null)) return false;
        ksort($left['original'],SORT_STRING);ksort($right['original'],SORT_STRING);
        ksort($left,SORT_STRING);ksort($right,SORT_STRING);
        return $left===$right;
    }

    public static function display(array $p):array
    {
        $source=match($p['source_type']) {'CURS'=>'Curs','PACK'=>'Pack','GRUP'=>'Grup','USOC_ALUMNE'=>'USOC · alumne','REGAL'=>'Regal'};
        // Source ID is NOT necessarily an enrollment ID (PACK, GRUP, REGAL).
        return ['reference'=>$p['ds_order'],'student'=>'Titular pendent d’acreditar',
            'dni'=>'','course'=>$source,'course_code'=>$p['source_type'].' '.$p['source_id'],
            'origin'=>match($p['diagnostic_kind']??null) {'DUPLICATE_REVIEW'=>'Pagament duplicat','EXCESS_REVIEW'=>'Excés',default=>'Cobrament sense assignar'},'enrollment_ids'=>[],'charges'=>[
                ['reference'=>$p['ds_order'],'method'=>'REDSYS','owner'=>'Titular pendent d’acreditar','cents'=>$p['bank_cents']]],
            'invoices'=>[],'reason'=>'Cobrament bancari acreditat; pendent de conciliació i titularitat.',
            'unallocated_receipt'=>true,'fiscal_status'=>'PENDING_REVIEW'];
    }

    /**
     * UC071 fence: a validated/preserved authorized capture with no proven
     * fully assigned processed receipt cannot be hidden behind a retired
     * checkout or a prior signed all-channel certificate.
     * Only run with the existing reconciliation gate; no new flag.
     */
    public static function assertNoUnallocatedCourseCapture(PDO $db,int $id,int $idpag):void
    {
        if (getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1') return;
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        self::need($id>0&&$idpag>0);
        $rows=self::rows($db,"SELECT e.DS_ORDER FROM redsys_payment_intent i
            JOIN redsys_signed_callback_evidence e ON BINARY e.DS_ORDER=BINARY i.DS_ORDER
            WHERE ((i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND i.SOURCE_ID=?) OR i.IDPAG=?
              OR (i.SOURCE_TYPE IN ('PACK','GRUP') AND (
                JSON_CONTAINS(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.items[*].inscription.ID'),CAST(? AS JSON))=1
                OR JSON_CONTAINS(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.items[*].inscription.ID'),JSON_QUOTE(?))=1)))
              AND e.RESPONSE_CODE REGEXP '^[0-9]{1,4}$' AND CAST(e.RESPONSE_CODE AS UNSIGNED)<=99 AND e.IMPORT>0
              AND NOT EXISTS (SELECT 1 FROM redsys_callback_queue q
                JOIN redsys_notifications n ON n.ID=q.NOTIFICATION_ID
                JOIN payment_transaction p ON p.UUID_PAYMENT=q.UUID_PAYMENT
                WHERE q.UUID_INTENT=i.UUID_INTENT AND q.STATUS='PROCESSED'
                AND BINARY n.DS_ORDER=BINARY e.DS_ORDER AND BINARY n.PAYLOAD_HASH=BINARY e.PAYLOAD_HASH
                AND n.STATUS='VALIDATED' AND n.SIGNATURE_VALID=1 AND n.IMPORT=e.IMPORT
                AND e.STATUS='CAPTURED' AND BINARY p.DS_ORDER=BINARY e.DS_ORDER
                AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED' AND p.METODE='REDSYS'
                AND p.IMPORT=e.IMPORT AND (SELECT SUM(a.IMPORT_ASSIGNAT) FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT)=p.IMPORT)
              LIMIT 101 FOR UPDATE",[(string)$id,$idpag,(string)$id,(string)$id]);
        self::need(count($rows)<=100);
        foreach (array_unique(array_column($rows,'DS_ORDER')) as $order)
            if (!RedsysReceiptDisposition::resolvedForCourseChange($db,$order))
                throw new \DomainException('REVIEW: unallocated signed bank receipt blocks course change');
        // A quarantined receipt may exist without a surviving canonical intent.
        // Match only the persisted notification's IDPAG, never an inferred payer.
        $rows=self::rows($db,"SELECT e.DS_ORDER FROM redsys_notifications n
            JOIN redsys_signed_callback_evidence e ON BINARY n.DS_ORDER=BINARY e.DS_ORDER
            WHERE n.IDPAG=? AND e.STATUS='REVIEW_REQUIRED'
              AND e.RESPONSE_CODE REGEXP '^[0-9]{1,4}$' AND CAST(e.RESPONSE_CODE AS UNSIGNED)<=99 AND e.IMPORT>0
            LIMIT 101 FOR UPDATE",[$idpag]);
        self::need(count($rows)<=100);
        foreach (array_unique(array_column($rows,'DS_ORDER')) as $order)
            if (!RedsysReceiptDisposition::resolvedForCourseChange($db,$order))
                throw new \DomainException('REVIEW: quarantined bank receipt blocks course change');
    }
}
