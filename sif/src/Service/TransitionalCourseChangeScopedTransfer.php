<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Database\TransactionRunner;

/** Ordinary UC071: independently approved reattribution between existing
 * issued documents only. No issuance, refund execution or fiscal rewrite. */
final class TransitionalCourseChangeScopedTransfer
{
    private const RESOURCE='UC071_FISCAL_SCOPE';
    private const ACTION='UC071_SCOPED_APPROVAL_VERIFIED';

    private static function check(bool $ok):void
    { if (!$ok) throw new \DomainException('REVIEW: UC071 fiscal scope differs'); }

    public static function scope(array $a):array
    {
        self::check(is_bool($a['requires_invoice_scope']??null));
        if (!$a['requires_invoice_scope']) {
            self::check(!array_key_exists('invoice_scope',$a));
            return [];
        }
        $s=$a['invoice_scope']??null;
        self::check(is_array($s)&&count($s)===2&&($s['schema']??null)==='UC071_EXISTING_INVOICE_SCOPE_V1'
            &&is_array($s['by_lot']??null)&&is_array($a['parts']??null)&&$s['by_lot']!==[]
            &&count($s['by_lot'])<=256&&array_diff_key($s['by_lot'],$a['parts'])===[]
            &&array_diff_key($a['parts'],$s['by_lot'])===[]);
        foreach ($s['by_lot'] as $entry) {
            self::check(is_array($entry)&&count($entry)===2
                &&CourseReceiptOwnershipJournal::uuid($entry['source_invoice']??null)
                &&CourseReceiptOwnershipJournal::uuid($entry['destination_invoice']??null)
                &&$entry['source_invoice']!==$entry['destination_invoice']);
        }
        ksort($s['by_lot'],SORT_STRING);
        return $s['by_lot'];
    }

    public static function assertPlan(array $plan,array $p,array $a):void
    {
        TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan);
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($p['input']);
        self::check($plan['manifest']['payload']===$payload);
        $scope=self::scope($a);$seen=[];
        foreach ($plan['manifest']['groups'] as $group) {
            $m=$group['proposal']['manifest'];
            foreach ($m['lots'] as $lot=>$part) {
                self::check(!isset($seen[$lot])&&isset($scope[$lot])
                    &&$m['source_invoice']===$scope[$lot]['source_invoice']
                    &&$m['destination_invoice']===$scope[$lot]['destination_invoice']
                    &&$part['transfer_cents']===$p['parts'][$lot]
                    &&$part['root_movement_uuid']===$p['roots'][$lot]);
                $seen[$lot]=true;
            }
        }
        self::check(array_diff_key($scope,$seen)===[]);
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        self::check($q!==false&&$q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function record(PDO $db,string $key):?array
    {
        $rows=self::rows($db,'SELECT UUID_EVENT,RESOURCE_ID,ACTION,RESULT,CORRELATION_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? LIMIT 2 FOR UPDATE',
            [self::RESOURCE,TransitionalEnrollmentInvoiceScopeJournal::correlation($key)]);
        self::check(count($rows)<=1);
        return $rows[0]??null;
    }

    public static function hasAnchor(PDO $db,string $key,bool $scoped):bool
    {
        $ordinary=(new EnrollmentFundMovementRepository(new UuidGenerator()))->findByIdempotencyKey($db,$key,true)!==null;
        $seal=self::record($db,$key)!==null;
        self::check(!($ordinary&&$seal)&&($scoped?!$ordinary:!$seal));
        if (!$seal) {
            // An orphaned partial scoped batch is never a new operation.
            self::check(self::rows($db,'SELECT ID FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY LIKE ? LIMIT 1 FOR UPDATE',
                [TransitionalEnrollmentMultiInvoiceScopePlan::prefix($key).'%'])===[]);
        }
        return $scoped?$seal:$ordinary;
    }

    public static function execute(PDO $db,PDO $web,array $p,array $a,callable $evidence,array $context,
        TransitionalEnrollmentFundTransferGuard $guard,array $audit):array
    {
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($p['input']);
        $origin=$payload['id_insc_origin'];$target=$payload['id_insc_destination'];
        $projection=new TransitionalEnrollmentPaymentProjection();
        self::check(!self::hasAnchor($db,$payload['idempotency_key'],true)
            &&$projection->capturePreEffectBaseline($db,$web,[$origin,$target])==$p['baseline']);
        $queue=new PendingRefundCases($db);
        self::check($queue->reservations($target)===[]);
        $snapshot=new TransitionalEnrollmentFundSnapshot();
        $source=$snapshot->read($db,$origin,$evidence,$target,'COURSE_CHANGE');
        TransitionalEnrollmentFundTransferGuard::assertCourseChangeBinding($source,$payload,$context);
        $queue->assertAvailableDebit($origin,$p['parts'],static fn()=> $source);
        $destinations=[];
        foreach (self::scope($a) as $lot=>$entry) $destinations[$lot]=$entry['destination_invoice'];
        $plan=TransitionalEnrollmentMultiInvoiceScopePlan::prepare($payload,$p['parts'],$destinations,$source['receipt_attributions_by_lot']);
        self::assertPlan($plan,$p,$a);
        if(TransitionalCourseChangeFiscalResolution::isPartialMulti($a)){
            // Re-observe the complete, still unmoved physical source and the
            // single prior-issued obligation before the first monetary debit.
            TransitionalCourseChangeFiscalResolution::assertLocked($db,$a,$p,
                TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$origin)['price_cents']);
        }elseif(isset($a['fiscal_issue_plan']['schema'])&&TransitionalCourseChangeFiscalProducer::isFeeSchema($a['fiscal_issue_plan']['schema'])){
            // The generic net-line guard intentionally excludes unlinked
            // management fees. UC071 V4/V5 verifies the entire issued document
            // with its exact separate fee and full transfer under these locks.
            $d=TransitionalCourseChangeFiscalHandoff::envelope($a);
            $total=$a['amounts']['price']+$a['amounts']['fee'];
            self::check(array_sum($p['parts'])===$total&&TransitionalCourseChangeMultiFiscalHandoff::feeScopeMatches($d,$total));
            TransitionalCourseChangeMultiFiscalHandoff::facts($db,$d,$origin,$target,$total);
        }else PendingRefundScopedTransfer::assertDestinationCoverage($db,$plan);
        // Zero WEB and ledger balance is not enough if the target has prior
        // debit/credit history. Do not consume document capacity twice.
        self::check(self::rows($db,'SELECT ID FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$target,$target])===[]);
        $body=['course_event'=>$a['event'],'uuid_operation'=>$payload['uuid_operation'],
            'approval_sha256'=>TransitionalCourseChangeEventBinding::digest($a),
            'manifest_json'=>json_encode($plan,JSON_THROW_ON_ERROR)];
        self::check(strlen($body['manifest_json'])<=524288);
        $event=(new SifAuditEventRepository())->append($db,['resource_type'=>self::RESOURCE,'resource_id'=>$a['event'],
            'correlation_id'=>TransitionalEnrollmentInvoiceScopeJournal::correlation($payload['idempotency_key']),
            'action'=>self::ACTION,'result'=>'SUCCESS','before_hash'=>null,
            'after_hash'=>TransitionalCourseChangeEventBinding::digest($body),'changeset'=>$body]+$audit);
        [$moves]=PendingRefundScopedTransfer::writeSealed($db,$plan,$guard,$event,$body['approval_sha256'],$audit);
        return ['idempotency_reused'=>false,'projection'=>$projection->prepareTransfer($db,$moves,$p['baseline'],$audit)];
    }

    /** Exact sealed children for projection prepare and recovery. No fallback
     * to a new debit; the course event binds the original approval digest. */
    public static function children(PDO $db,string $operation,array $moves):?array
    {
        // Historical projection evidence is not a new collection admission.
        return self::readBatch($db,$operation,$moves,true)['children']??null;
    }

    /** The same immutable group seals used by the projection owner. Expose
     * the original manifest as well as the exact children for PAY's read-only
     * fiscal attribution; never rebuild it from current balances. */
    public static function verifiedBatch(PDO $db,string $operation,array $moves):?array
    {
        return self::readBatch($db,$operation,$moves,false);
    }

    private static function readBatch(PDO $db,string $operation,array $moves,bool $historical):?array
    {
        $rows=self::rows($db,"SELECT RESOURCE_ID,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=?
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_operation'))=? LIMIT 2 FOR UPDATE",[self::RESOURCE,$operation]);
        if ($rows===[]) return null;
        self::check(count($rows)===1);
        $body=json_decode($rows[0]['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        self::check(is_string($body['manifest_json']??null)&&strlen($body['manifest_json'])<=524288);
        $plan=json_decode($body['manifest_json'],true,32,JSON_THROW_ON_ERROR);
        self::check(is_array($plan)&&json_encode($plan,JSON_THROW_ON_ERROR)===$body['manifest_json']);
        $contracts=TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan);
        $payload=$plan['manifest']['payload'];$key=$payload['idempotency_key'];
        $row=self::record($db,$key);
        self::check($row!==null&&$row['RESOURCE_ID']===$body['course_event']&&$row['ACTION']===self::ACTION
            &&$row['RESULT']==='SUCCESS'&&$row['BEFORE_HASH']===null&&$payload['uuid_operation']===$operation
            &&$row['AFTER_HASH']===TransitionalCourseChangeEventBinding::digest($body)
            &&TransitionalCourseChangeEventBinding::digest(json_decode($row['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR))===$row['AFTER_HASH']);
        $course=(new CourseChangeRepository(new UuidGenerator()))->findByIdempotencyKey($db,$key,true);
        $decision=json_decode((string)($course['DECISION_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        self::check($course!==null&&$course['UUID_EVENT']===$body['course_event']
            &&$course['ECONOMIC_ACTION']==='TRANSITIONAL_FUNDS'&&in_array($course['FISCAL_ACTION'],['NONE','RECTIFY_AND_REISSUE'],true)&&($decision['fiscal_action']??null)===$course['FISCAL_ACTION']
            &&(int)$course['SOURCE_ENROLLMENT_ID']===$payload['id_insc_origin']
            &&(int)$course['TARGET_ENROLLMENT_ID']===$payload['id_insc_destination']
            &&($decision['approval_sha256']??null)===$body['approval_sha256']
            &&($decision['uuid_operation']??null)===$operation
            &&($decision['invoice_scope']??null)==='UC071_EXISTING_INVOICE_SCOPE_V1'
            &&self::hasAnchor($db,$key,true));
        if($course['FISCAL_ACTION']==='RECTIFY_AND_REISSUE'){
            self::check(is_array($decision['fiscal_documents']??null)&&is_int($decision['fiscal_target_cents']??null));
            foreach($plan['manifest']['groups'] as $g){
                $m=$g['proposal']['manifest'];
                if(TransitionalCourseChangeMultiFiscalHandoff::isMulti($decision['fiscal_documents']))
                    TransitionalCourseChangeMultiFiscalHandoff::assertPair($decision['fiscal_documents'],$m['source_invoice'],$m['destination_invoice']);
                else self::check($m['source_invoice']===$decision['fiscal_documents']['original_invoice_uuid']
                    &&$m['destination_invoice']===$decision['fiscal_documents']['replacement_invoice_uuid']);
            }
            TransitionalCourseChangeFiscalHandoff::verify($db,$course['UUID_EVENT'],$decision['fiscal_documents'],
                $payload['id_insc_origin'],$payload['id_insc_destination'],$decision['fiscal_target_cents'],
                $historical&&($course['STATUS']??null)==='COMPLETED');
        }
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $guard=new TransitionalEnrollmentFundTransferGuard(new EnrollmentFundTransferService(new TransactionRunner($db),$repo,new EnrollmentFundTransferPayloadBuilder()),new TransitionalEnrollmentFundSnapshot());
        $verified=$guard->verifyDurableMultiScopeInTransaction($db,$plan);
        $actual=$verified['movement_uuids'];sort($actual,SORT_STRING);sort($moves,SORT_STRING);
        self::check($actual===$moves&&$verified['decision_event_uuid']===$row['UUID_EVENT']
            &&$verified['decision_sha256']===$body['approval_sha256']);
        $children=[];
        foreach ($contracts as $contract) foreach ($contract['children'] as $childKey=>$child) {
            $movement=$repo->findByIdempotencyKey($db,$childKey,true);
            self::check($movement!==null&&!isset($children[$movement['UUID_MOVEMENT']]));
            $children[$movement['UUID_MOVEMENT']]=$child;
        }
        return ['children'=>$children,'manifest'=>$plan['manifest'],'course_event'=>$course['UUID_EVENT'],
            'approval_sha256'=>$body['approval_sha256']];
    }

    public static function replay(PDO $db,array $p,array $a,array $audit):array
    {
        $row=self::record($db,$p['input']['idempotency_key']);
        self::check($row!==null);
        $body=json_decode($row['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        self::check($body['course_event']===$a['event']&&$body['approval_sha256']===TransitionalCourseChangeEventBinding::digest($a));
        $plan=json_decode($body['manifest_json'],true,32,JSON_THROW_ON_ERROR);
        self::assertPlan($plan,$p,$a);
        $moves=[];$repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        foreach (TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan) as $contract)
            foreach ($contract['children'] as $key=>$child) {
                $m=$repo->findByIdempotencyKey($db,$key,true);
                self::check($m!==null);$moves[]=$m['UUID_MOVEMENT'];
            }
        return ['idempotency_reused'=>true,'projection'=>(new TransitionalEnrollmentPaymentProjection())->prepareTransfer($db,$moves,$p['baseline'],$audit,true)];
    }
}
