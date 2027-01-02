<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;
use Prisma\Sif\Domain\UuidGenerator;

/**
 * #2007/#2177: confirm a manual fiscal replacement that has already been
 * performed by UC074/UC005 and the ordinary SIF issuer. This owner does not
 * classify a new tax event, issue documents, move receipts or mutate WEB.
 * The proof is signed with the original operation and independently read
 * from SIF before consuming the NEW attempt and again at the actual commit.
 */
final class TransitionalCourseChangeFiscalResolution
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: manual course-change fiscal resolution differs or is incomplete');
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }

    private static function sha(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }

    private static function cents(mixed $v):int
    {
        self::check((is_string($v)||is_int($v))&&preg_match('/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',(string)$v)===1);
        $s=(string)$v;$negative=str_starts_with($s,'-');
        [$whole,$fraction]=array_pad(explode('.',ltrim($s,'-'),2),2,'');
        $n=(int)$whole*100+(int)str_pad($fraction,2,'0');
        return $negative?-$n:$n;
    }

    public const PARTIAL_MULTI_MODE='MANUAL_MULTI_REPLACEMENT';
    public const PARTIAL_MIXED_MODE='MANUAL_MIXED_REPLACEMENT';

    /** Narrow first-fee route; all received money transfers. No surplus,
     * accrued fee history, refund or unscoped receipt may enter this route. */
    public static function partialMultiAmounts(array $m):bool
    {
        $price=$m['price']??null;$fee=$m['fee']??null;$paid=$m['paid']??null;
        return is_int($price)&&$price>0&&is_int($fee)&&$fee>0&&$price+$fee<=9999999999
            &&is_int($paid)&&$paid>0&&$paid<$price+$fee&&($m['due']??null)===$price+$fee-$paid
            &&($m['fee_prior']??null)===0&&($m['fee_increment']??null)===$fee
            &&($m['refund']??null)===0&&($m['treatment']??null)==='';
    }

    public static function partialMultiOriginals(array $scope):array
    {
        $ids=$scope['source_invoices']??null;
        self::check(is_array($ids)&&array_is_list($ids)&&count($ids)>=2&&count($ids)<=16);
        foreach($ids as $id) self::check(self::uuid($id));
        $sorted=array_values(array_unique($ids));sort($sorted,SORT_STRING);
        self::check($ids===$sorted);
        if(self::isPartialMixed($scope)){
            $unfunded=$scope['source_unfunded_invoices']??null;
            self::check(is_array($unfunded)&&array_is_list($unfunded)&&count($unfunded)>0&&count($unfunded)<count($ids));
            foreach($unfunded as $id)self::check(self::uuid($id)&&in_array($id,$ids,true));
            $sorted=array_values(array_unique($unfunded));sort($sorted,SORT_STRING);
            self::check($unfunded===$sorted);
        }else self::check(!array_key_exists('source_unfunded_invoices',$scope));
        return $ids;
    }

    public static function isPartialMulti(array $a):bool
    {return in_array($a['fiscal_plan']??null,[self::PARTIAL_MULTI_MODE,self::PARTIAL_MIXED_MODE],true);}
    public static function isPartialMixed(array $a):bool
    {return ($a['fiscal_plan']??null)===self::PARTIAL_MIXED_MODE;}
    public static function partialMultiIdentity(array $a):array
    {return ['source_invoices'=>self::partialMultiOriginals($a)]+(self::isPartialMixed($a)?['source_unfunded_invoices'=>$a['source_unfunded_invoices']]:[]);}
    public static function partialMultiUnfunded(array $a):array
    {return self::partialMultiIdentity($a)['source_unfunded_invoices']??[];}
    public static function partialMultiSchema(array $a):string
    {return self::isPartialMixed($a)?TransitionalCourseChangeMultiFiscalHandoff::PARTIAL_MIXED_SCHEMA:TransitionalCourseChangeMultiFiscalHandoff::PARTIAL_FEE_SCHEMA;}

    /** All invoice amounts are real fiscal nets; only the funded subset is money. */
    public static function assertPartialMultiPortfolio(array $scope,array $centsByInvoice):void
    {
        $ids=self::partialMultiOriginals($scope);$unfunded=self::partialMultiUnfunded($scope);
        $keys=array_keys($centsByInvoice);sort($keys,SORT_STRING);
        self::check($keys===$ids&&is_int($scope['source_price_cents']??null)&&is_int($scope['paid_cents']??null));
        $total=0;$paid=0;
        foreach($centsByInvoice as $id=>$net){
            self::check(is_int($net)&&$net>0&&$net<=$scope['source_price_cents']-$total);
            $total+=$net;
            if(!in_array($id,$unfunded,true))$paid+=$net;
        }
        self::check($paid===$scope['paid_cents']&&$paid>0);
    }

    /** Full-obligation replacement with explicit management-fee components.
     * V2 follows the approved commercial rule: apply existing money to
     * the course first, then include unpaid fees in the remaining total.
     * The signed fiscal owner still verifies a full prior-issued F1 with
     * separate lines. V1 is preserved for immutable earlier decisions.
     * Any excess stays reserved at origin with FAC044. */
    public static function feePlan(array $a):?array
    {
        $n=$a['amounts']??[];
        $fee=$n['fee']??0;
        self::check(is_int($fee)&&$fee>=0);
        $native=isset($a['fiscal_issue_plan']['schema'])&&TransitionalCourseChangeFiscalProducer::isFeeSchema($a['fiscal_issue_plan']['schema']);
        $partial=self::isPartialMulti($a);
        self::check(!array_key_exists('source_unfunded_invoices',$a)||self::isPartialMixed($a));
        if ($fee===0) {
            self::check(!$native&&!$partial);
            self::check(!array_key_exists('fee_prior',$n)&&!array_key_exists('fee_increment',$n));
            return null;
        }
        $price=$n['price']??null;$prior=$n['fee_prior']??null;$increment=$n['fee_increment']??null;
        $paid=$n['paid']??null;$reserve=$a['reserve_parts']??[];
        self::check(is_int($price)&&$price>0&&$price<=9999999999&&is_int($prior)&&$prior>=0&&$prior<=9999999999
            &&is_int($increment)&&$increment>=0&&$increment<=9999999999&&$prior+$increment===$fee
            &&$price+$fee<=9999999999&&is_int($paid)&&$paid>0&&$paid<=9999999999
            &&($n['due']??null)===$price+$fee-$paid
            &&is_array($reserve)&&count($reserve)<=256
            &&($a['requires_invoice_scope']??null)===true
            &&($native
                ?(TransitionalCourseChangeDriver::nativeFeeAmounts($n)
                    &&($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE'
                    &&!array_key_exists('fiscal_plan',$a)&&!array_key_exists('manual_fiscal_resolution',$a)
                    &&!array_key_exists('invoice_scope_proposal',$a)&&!array_key_exists('invoice_coverage_mode',$a))
                :($partial?(self::partialMultiAmounts($n)&&$reserve===[]&&($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE'
                    &&($a['fiscal_resolved']??null)===true&&!array_key_exists('fiscal_issue_plan',$a)
                    &&!array_key_exists('manual_fiscal_resolution',$a)&&!array_key_exists('invoice_scope_proposal',$a)
                    &&!array_key_exists('invoice_coverage_mode',$a)):($a['fiscal_plan']??null)==='MANUAL_REPLACEMENT'))
            &&($a['invoice_coverage_mode']??'FULL_OBLIGATION')==='FULL_OBLIGATION');
        $due=$price+$fee-$paid;
        if ($due>0&&$partial) {
            self::partialMultiOriginals($a);
            $d=$a['fiscal_documents']??null;
            self::check(is_array($d)&&($d['schema']??null)===self::partialMultiSchema($a)
                &&(self::isPartialMixed($a)?($d['unfunded_originals']??null)===self::partialMultiUnfunded($a):!array_key_exists('unfunded_originals',$d))
                &&($d['fee_scope']['course_cents']??null)===$price&&($d['fee_scope']['fee_cents']??null)===$fee
                &&($d['fee_scope']['transferred_cents']??null)===$paid
                &&($d['fee_scope']['fee_transfer_cents']??null)===self::courseFirst($price,$fee,$paid)['fee_paid']);
        } elseif ($due>0) {
            $manual=$a['manual_fiscal_resolution']??[];
            self::check(is_array($manual)&&self::feeTransferMatches($manual,$price,$fee,$paid));
        }
        $surplus=max(0,-$due);$held=0;
        foreach ($reserve as $cents) {
            self::check(is_int($cents)&&$cents>0&&$cents<=$surplus-$held);
            $held+=$cents;
        }
        self::check($held===$surplus&&($surplus===0
            ?(($n['refund']??null)===0&&($n['treatment']??null)==='')
            :((in_array($n['treatment']??null,['decisio-pendent','reserva-vinculada'],true)&&($n['refund']??null)===0)
                ||(($n['treatment']??null)==='parcial-pendent'&&is_int($n['refund']??null)
                    &&$n['refund']>0&&$n['refund']<$surplus)
                ||(($n['treatment']??null)==='devolucio-total'&&($n['refund']??null)===$surplus))));
        return ['price'=>$price,'prior'=>$prior,'increment'=>$increment,'total'=>$price+$fee];
    }

    /** Pure commercial partition for the current agreement, including
     * an unpaid obligation. Never a source of funds, tax classification,
     * invoice allocation or authorization to issue/collect. */
    public static function courseFirst(int $price,int $fee,int $paid):array
    {
        self::check($price>=0&&$fee>=0&&$paid>=0&&$price<=9999999999
            &&$fee<=9999999999&&$paid<=9999999999&&$price+$fee<=9999999999);
        $coursePaid=min($price,$paid);$feePaid=min($fee,$paid-$coursePaid);
        return ['course_paid'=>$coursePaid,'fee_paid'=>$feePaid,'course_pending'=>$price-$coursePaid,
            'fee_pending'=>$fee-$feePaid,'excess'=>$paid-$coursePaid-$feePaid];
    }

    /** V2 is an explicit commercial partition on the signed fiscal
     * evidence, not a second payment or a line-level fiscal allocation.
     * Receipts remain assigned to the invoice and its enrollment anchor.
     * Old V1 evidence may only attest the original all-fees-funded rule. */
    public static function feeTransferMatches(array $manual,int $price,int $fee,int $paid):bool
    {
        if ($price<=0||$fee<=0||$paid<=0||$price>9999999999||$fee>9999999999
            ||$price+$fee>9999999999||$paid>=$price+$fee) return false;
        return match($manual['schema']??null) {
            'UC071_MANUAL_FISCAL_RESOLUTION_V1'=>$paid>=$fee&&($manual['fee_transfer_cents']??null)===$fee,
            'UC071_MANUAL_FISCAL_RESOLUTION_V2'=>($manual['fee_transfer_cents']??null)===self::courseFirst($price,$fee,$paid)['fee_paid'],
            default=>false,
        };
    }

    /** New partial-fee operations must use the current approved rule.
     * This is called only before NEW; stored V1 decisions retain recovery. */
    public static function assertNewFeePolicy(array $approval):void
    {
        $fees=self::feePlan($approval);
        if ($fees!==null&&($approval['amounts']['due']??0)>0&&!self::isPartialMulti($approval))
            self::check(($approval['manual_fiscal_resolution']['schema']??null)==='UC071_MANUAL_FISCAL_RESOLUTION_V2');
    }

    /** The reference in the staged preparation is stable; the immutable
     * post-stage document identifiers are added to both final signatures.
     * Unscoped approvals cannot smuggle a replacement proof. */
    public static function envelope(array $a):?array
    {
        $fees=self::feePlan($a);
        $scope=$a['requires_invoice_scope']??null;
        $planned=array_key_exists('fiscal_plan',$a);
        $provided=array_key_exists('manual_fiscal_resolution',$a);
        if (array_key_exists('invoice_scope',$a)) {
            $nativeFee=isset($a['fiscal_issue_plan']['schema'])&&TransitionalCourseChangeFiscalProducer::isFeeSchema($a['fiscal_issue_plan']['schema']);
            $partial=self::isPartialMulti($a);
            self::check($scope===true&&($fees===null||$nativeFee||$partial)&&(!$planned||$partial)&&!$provided
                &&!array_key_exists('invoice_scope_proposal',$a)&&!array_key_exists('invoice_coverage_mode',$a));
            TransitionalCourseChangeScopedTransfer::scope($a);
            return null;
        }
        if ($scope===false) {
            self::check(!$planned&&!$provided);
            return null;
        }
        self::check($scope===true&&(!$planned||$a['fiscal_plan']==='MANUAL_REPLACEMENT')
            &&($a['fiscal_resolved']??null)===true&&($a['fiscal_action']??null)==='NONE');
        $p=$a['manual_fiscal_resolution']??null;
        $m=$a['invoice_scope_proposal']['manifest']??null;
        $feeDue=$fees!==null&&($a['amounts']['due']??0)>0;
        self::check(is_array($p)&&count($p)===($fees===null?5:($feeDue?8:7))&&is_array($m)
            &&(($p['schema']??null)==='UC071_MANUAL_FISCAL_RESOLUTION_V1'
                ||($feeDue&&($p['schema']??null)==='UC071_MANUAL_FISCAL_RESOLUTION_V2')));
        foreach (['classification_event_uuid','rectification_invoice_uuid','rectification_audit_event_uuid',
            'rectification_operational_event_uuid'] as $k) self::check(self::uuid($p[$k]??null));
        self::check(self::uuid($m['source_invoice']??null)&&self::uuid($m['destination_invoice']??null)
            &&count(array_unique([$m['source_invoice'],$m['destination_invoice'],$p['rectification_invoice_uuid']]))===3
            &&$p['classification_event_uuid']!==$p['rectification_audit_event_uuid']);
        if ($fees!==null) {
            // These are actual issued fiscal line IDs, independently signed.
            // Null is valid only when there was no carried fee on the source.
            self::check(array_key_exists('source_fee_line_id',$p)
                &&($fees['prior']===0?$p['source_fee_line_id']===null:
                    (is_int($p['source_fee_line_id'])&&$p['source_fee_line_id']>0))
                &&is_int($p['destination_fee_line_id']??null)&&$p['destination_fee_line_id']>0);
            self::check($feeDue
                ?self::feeTransferMatches($p,$fees['price'],$fees['prior']+$fees['increment'],$a['amounts']['paid'])
                :!array_key_exists('fee_transfer_cents',$p));
        } else self::check(!array_key_exists('source_fee_line_id',$p)&&!array_key_exists('destination_fee_line_id',$p)
            &&!array_key_exists('fee_transfer_cents',$p));
        // Stable key order for persistence and retries (MySQL JSON may reorder).
        ksort($p,SORT_STRING);
        return $p;
    }

    private static function exactInvoice(array $row,string $uuid,array $statuses):void
    {
        self::check(($row['UUID_FACTURA']??null)===$uuid&&in_array($row['ESTAT_FACTURA']??null,$statuses,true)
            &&trim((string)($row['NUM_VISIBLE']??''))!==''&&trim((string)($row['DATA_EMISSIO']??''))!==''
            &&(int)($row['ISSUE_ORDER']??0)>0);
    }

    private static function nif(mixed $v):string
    {
        self::check(is_string($v));
        $s=strtoupper((string)preg_replace('/[\s.\-]+/','',trim($v)));
        self::check($s!=='');
        return $s;
    }

    private static function json(mixed $raw):array
    {
        self::check(is_string($raw));
        $p=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        self::check(is_array($p));
        return $p;
    }

    /** Single original SIF F1, full negative correction and a distinct
     * replacement F1. Multiple/historical/partly corrected documents need
     * their own reviewed scope; never infer a correction from a price delta.
     * Pure comparison is also exercised by synthetic, no-DB regression tests. */
    public static function verify(array $a,array $partition,int $originalPrice,array $source,array $rect,array $destination,
        array $sourceRelations,array $destinationRelations,array $sourceRectifications,array $rectificationSources,array $destinationRectifications,
        array $classification,array $terminal,array $operational,array $destinationAllocations):void
    {
        $p=self::envelope($a);
        self::check($p!==null&&$originalPrice>0);
        $m=$a['invoice_scope_proposal']['manifest'];
        self::verifyReplacement($p,$m,$partition,$originalPrice,$a['amounts']['paid']??null,false,
            $source,$rect,$destination,$sourceRelations,$destinationRelations,$sourceRectifications,
            $rectificationSources,$destinationRectifications,$classification,$terminal,$operational,$destinationAllocations);
    }

    /** Pure counterpart of the unpaid locked document verifier. The
     * independent evidence must identify one genuine source, not a
     * simulated receipt, and the replacement covers the entire new debt. */
    public static function verifyUnpaidReplacement(array $scope,array $proof,int $destinationId,
        array $source,array $rect,array $destination,array $sourceRelations,array $destinationRelations,
        array $sourceRectifications,array $rectificationSources,array $destinationRectifications,
        array $classification,array $terminal,array $operational,array $destinationAllocations):void
    {
        $p=self::unpaidEnvelope($scope,$proof);
        self::check($p['source_invoice']!==null&&$destinationId>0&&$destinationId!==$scope['origin']);
        $m=['source_invoice'=>$p['source_invoice'],'destination_invoice'=>$p['destination_invoice'],
            'source_enrollment_id'=>$scope['origin'],'target_enrollment_id'=>$destinationId,'amount_cents'=>0];
        $partition=['invoice_destination_coverage'=>['mode'=>'FULL_OBLIGATION',
            'destination_line_cents'=>$scope['destination_price_cents']]];
        self::verifyReplacement($p,$m,$partition,$scope['source_price_cents'],0,true,
            $source,$rect,$destination,$sourceRelations,$destinationRelations,$sourceRectifications,
            $rectificationSources,$destinationRectifications,$classification,$terminal,$operational,$destinationAllocations);
    }

    /** Common UC074/UC005 document verification. The paid entry point
     * still requires positive received money; the separate unpaid entry
     * accepts only both invoices issued before collection, full coverage
     * and actual zero allocations (checked by its owning lock reader). */
    private static function verifyReplacement(array $p,array $m,array $partition,int $originalPrice,mixed $paid,bool $unpaid,
        array $source,array $rect,array $destination,array $sourceRelations,array $destinationRelations,
        array $sourceRectifications,array $rectificationSources,array $destinationRectifications,
        array $classification,array $terminal,array $operational,array $destinationAllocations):void
    {
        $sourceId=$m['source_invoice'];$destId=$m['destination_invoice'];$rectId=$p['rectification_invoice_uuid'];
        self::exactInvoice($source,$sourceId,['ISSUED','RECTIFIED']);
        self::exactInvoice($rect,$rectId,['ISSUED']);
        self::exactInvoice($destination,$destId,['ISSUED']);
        self::check(($source['TIPUS_SERIE']??null)==='A'&&($destination['TIPUS_SERIE']??null)==='A'
            &&($source['TIPUS_FACTURA']??null)==='F1'&&($destination['TIPUS_FACTURA']??null)==='F1'
            &&in_array($rect['TIPUS_FACTURA']??null,['R1','R3','R4'],true)
            &&self::nif($source['BILLING_NIF_CIF']??null)===self::nif($rect['BILLING_NIF_CIF']??null)
            &&self::nif($source['BILLING_NIF_CIF']??null)===self::nif($destination['BILLING_NIF_CIF']??null));
        $original=self::cents($source['TOTAL']??null);
        $replacement=self::cents($destination['TOTAL']??null);
        $before=$source['EMESA_ABANS_COBRAMENT']??null;
        $targetBefore=$destination['EMESA_ABANS_COBRAMENT']??null;
        $coverage=$partition['invoice_destination_coverage']??null;
        self::check(is_int($paid)&&($unpaid?($paid===0&&(int)$before===1&&(int)$targetBefore===1
                &&($coverage['mode']??null)==='FULL_OBLIGATION'):$paid>0)
            &&$original>0&&$replacement>0
            &&in_array($before,[0,1,'0','1'],true)&&in_array($targetBefore,[0,1,'0','1'],true)
            &&$original===((int)$before===1?$originalPrice:$paid)
            &&self::cents($rect['TOTAL']??null)===-$original
            &&is_array($coverage)&&$replacement===($coverage['destination_line_cents']??null)
            &&(($coverage['mode']??null)!=='RECEIVED_ONLY'||((int)$before===0&&(int)$targetBefore===0))
            &&($replacement<=$m['amount_cents']||(int)$targetBefore===1)
            &&((int)$before===0||$coverage['mode']==='FULL_OBLIGATION'));
        self::check(self::exclusive($sourceRelations,$m['source_enrollment_id'])
            &&self::exclusive($destinationRelations,$m['target_enrollment_id'])
            &&$sourceRectifications===[$rectId]&&$rectificationSources===[$sourceId]
            &&$destinationRectifications===[]&&$destinationAllocations===[]);
        self::verifyRectificationEvidence($p,$sourceId,$rectId,$original,$rect,$classification,$terminal,$operational);
    }

    /** The same UC074/UC005 evidence is required before a replacement draft
     * is confirmed, not merely after a replacement already exists. */
    private static function verifyRectificationEvidence(array $p,string $sourceId,string $rectId,int $original,
        array $rect,array $classification,array $terminal,array $operational):void
    {
        // Reuse the durable UC074 decision and UC005 terminal records. Do not
        // run either command here (UC005 has already committed the document).
        self::check(($classification['UUID_EVENT']??null)===$p['classification_event_uuid']
            &&($classification['ACTION']??null)==='FISCAL_CORRECTION_CLASSIFIED'
            &&($classification['RESULT']??null)==='SUCCEEDED'&&($classification['RESOURCE_TYPE']??null)==='FACTURA'
            &&($classification['RESOURCE_ID']??null)===$sourceId
            &&($classification['SOURCE_ENVIRONMENT']??null)==='DEV');
        $change=self::json($classification['CHANGESET_JSON']??null);
        $decision=$change['classification']??null;
        $fingerprint=$change['correction_fingerprint']??null;
        $sourceFingerprint=$change['source_fingerprint']??null;
        $reason=$classification['REASON_CODE']??null;
        self::check(is_array($decision)&&($decision['decision']??null)==='RECTIFICATION'
            &&($decision['source_uc']??null)==='UC-74'&&is_string($reason)&&$reason!==''
            &&($decision['reason_code']??null)===$reason&&($decision['invoice_type']??null)===$rect['TIPUS_FACTURA']
            &&($decision['rectification_mode']??null)==='DIFERENCIES'
            &&self::sha($fingerprint)&&self::sha($sourceFingerprint));
        self::check(($terminal['UUID_EVENT']??null)===$p['rectification_audit_event_uuid']
            &&($terminal['ACTION']??null)==='RECTIFICATION_CONFIRM'
            &&in_array($terminal['RESULT']??null,['SUCCEEDED','REUSED'],true)
            &&($terminal['RESOURCE_TYPE']??null)==='FACTURA'&&($terminal['RESOURCE_ID']??null)===$rectId
            &&($terminal['SOURCE_ENVIRONMENT']??null)==='DEV'&&($terminal['REASON_CODE']??null)===$reason);
        $end=self::json($terminal['CHANGESET_JSON']??null)['classification']??null;
        self::check(is_array($end)&&($end['decision_event_uuid']??null)===$p['classification_event_uuid']
            &&($end['correction_fingerprint']??null)===$fingerprint
            &&($end['source_fingerprint']??null)===$sourceFingerprint
            &&($end['source_fingerprints']??null)===[$sourceId=>$sourceFingerprint]
            &&($end['invoice_type']??null)===$rect['TIPUS_FACTURA']&&($end['rectification_mode']??null)==='DIFERENCIES'
            &&($end['reason_code']??null)===$reason);
        $after=self::json($operational['AFTER_SNAPSHOT_JSON']??null);
        self::check(($operational['UUID_OPERATIONAL_EVENT']??null)===$p['rectification_operational_event_uuid']
            &&($operational['OPERATION_TYPE']??null)==='RECTIFICATION'
            &&($operational['UUID_FACTURA']??null)===$rectId&&($operational['REASON_CODE']??null)===$reason
            &&in_array($operational['STATUS']??null,['COMMITTED','REUSED'],true)
            &&is_string($terminal['CORRELATION_ID']??null)&&$terminal['CORRELATION_ID']!==''
            &&($operational['CORRELATION_ID']??null)===$terminal['CORRELATION_ID']
            &&($after['uuid_factura_rectificada']??null)===$sourceId&&($after['uuid_factura_rectificativa']??null)===$rectId
            &&($after['mode']??null)==='DIFERENCIES'&&self::cents($after['total']??null)===-$original);
    }

    /** Exact commercial components of an already issued F1. The fiscal
     * issuer, not this verifier, chooses the VAT regime/classification.
     * No line is inserted or rewritten and no bank receipt is allocated. */
    public static function assertFeeLines(array $lines,int $enrollment,int $course,int $fee,int $feeLine,bool $feeUnlinked=false):int
    {
        self::check(array_is_list($lines)&&count($lines)>=2&&count($lines)<=21
            &&$enrollment>0&&$course>0&&$fee>0&&$feeLine>0);
        $seen=[];$courseLines=[];$feeFound=false;
        foreach ($lines as $l) {
            $rawId=$l['ID']??null;$id=(int)$rawId;
            self::check((is_int($rawId)||is_string($rawId))&&(string)$id===(string)$rawId
                &&$id>0&&!isset($seen[$id]));
            $seen[$id]=true;
            if ($id!==$feeLine) {$courseLines[]=$l;continue;}
            $source=(string)($l['SOURCE_TYPE']??'');
            $sourceId=(string)($l['SOURCE_ID']??'');
            $same=$source==='INSCRIPCIO'&&$sourceId===(string)$enrollment;
            $concept=trim((string)($l['CONCEPTE']??''));
            self::check(!$feeFound&&($feeUnlinked
                    ?($source===''&&array_key_exists('SOURCE_ID',$l)&&$l['SOURCE_ID']===null)
                    :($same||($source===''&&$sourceId==='')))
                &&preg_match('/^despeses\s+(?:de\s+)?gesti[oó](?:\s+(?:de\s+)?canvis?\s+de\s+curs)?(?:\s+(?:acumulades|\(acumulades\)))?$/iuD',$concept)===1
                &&self::cents($l['TOTAL']??null)===$fee&&self::cents($l['DESC_IMPORT']??null)===0);
            $feeFound=true;
        }
        // The ordinary fiscal owner splits discounts into explicit negative
        // rows. Verify that same canonical course shape and NET, independently
        // of the separate, undiscounted management fee. Never allocate a
        // receipt to an adjustment row or infer a new fiscal concept.
        self::check($feeFound);
        return self::assertCourseOnlyLine($courseLines,$enrollment,$course);
    }

    /** UC071-only read adapter; the generic fiscal/monetary line reader is
     * unchanged. Its single-line rule remains in place for non-fee invoices.
     * Called with the invoice and enrollments locked by the owner. */
    public static function assertFeePairLocked(PDO $db,array $a,int $originalPrice):void
    {
        $fees=self::feePlan($a);
        if ($fees===null) return;
        $proof=self::envelope($a);
        self::check($db->inTransaction()&&getenv('SIF_ENV')==='development'
            &&$proof!==null&&$originalPrice>$fees['prior']);
        $m=$a['invoice_scope_proposal']['manifest'];
        $read=static fn(string $id):array=>self::rows($db,
            'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
             FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE',[$id]);
        if ($fees['prior']>0) {
            // Reuse the exact original fee breakdown. If the old course
            // still has a debt, verify its previous signed breakdown and
            // actual receipts, whether or not its carried fees were paid.
            $paid=$a['amounts']['paid']??null;
            self::check(is_int($paid)&&$paid<=$originalPrice);
            $sourceLines=$read($m['source_invoice']);
            if ($paid<$originalPrice) {
                TransitionalCourseChangeCollectionEvidence::assertCarriedFeeHistory($db,$a,$originalPrice,$sourceLines);
            } else self::assertFeeLines($sourceLines,$m['source_enrollment_id'],
                $originalPrice-$fees['prior'],$fees['prior'],$proof['source_fee_line_id']);
        } else {
            $line=(new EnrollmentFundMovementRepository(new UuidGenerator()))
                ->findNetInvoiceLineForInscription($db,$m['source_invoice'],$m['source_enrollment_id']);
            self::check((int)($line['ID']??0)>0);
        }
        $fee=$fees['prior']+$fees['increment'];
        if (($a['amounts']['due']??0)>0) {
            self::assertCollectibleFeeInvoice($db,$m['destination_invoice'],$m['target_enrollment_id'],
                $fees['price'],$fee,$proof['destination_fee_line_id']);
        } else self::assertFeeLines($read($m['destination_invoice']),$m['target_enrollment_id'],
            $fees['price'],$fee,$proof['destination_fee_line_id']);
    }

    /** The existing UC004 prior-invoice claim is indispensable for later
     * collection. Re-read it and the exact separate fee line before NEW
     * and in PAY; do not create a claim or reassign a receipt here. */
    public static function assertCollectibleFeeInvoice(PDO $db,string $invoice,int $destination,int $course,int $fee,int $feeLine):int
    {
        self::check($fee>0&&$feeLine>0);
        return self::assertCollectibleUnpaidInvoice($db,$invoice,$destination,$course,$fee,$feeLine);
    }

    public static function assertCollectibleUnpaidInvoice(PDO $db,string $invoice,int $destination,int $course,int $fee,?int $feeLine):int
    {
        self::check($course>0&&$fee>=0&&($fee===0?$feeLine===null:($feeLine!==null&&$feeLine>0)));
        self::check($db->inTransaction()&&getenv('SIF_ENV')==='development');
        $row=self::one($db,'SELECT f.UUID_FACTURA,f.ESTAT_FACTURA,f.NUM_VISIBLE,f.DATA_EMISSIO,
            f.TOTAL,f.TIPUS_SERIE,f.TIPUS_FACTURA,f.EMESA_ABANS_COBRAMENT,
            (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr WHERE fr.UUID_FACTURA=f.UUID_FACTURA) AS ISSUE_ORDER
            FROM factura f WHERE f.UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::exactInvoice($row,$invoice,['ISSUED']);
        self::check($row['TIPUS_SERIE']==='A'&&$row['TIPUS_FACTURA']==='F1'
            &&in_array($row['EMESA_ABANS_COBRAMENT'],[1,'1'],true)&&self::cents($row['TOTAL'])===$course+$fee);
        self::check(self::exclusive(self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE FROM fact_rels
            WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]),$destination));
        self::check(self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1 FOR UPDATE',[$invoice,$invoice])===[]);
        $claims=(new InvoiceBeforePaymentCoverageRepository())->findClaims($db,[[
            'source_type'=>'INSCRIPCIO','source_id'=>$destination,'relation_type'=>'ORIGIN']],true);
        self::check(count($claims)===1&&($claims[0]['UUID_FACTURA']??null)===$invoice);
        // No other document may introduce coverage for the new enrollment.
        $docs=self::rows($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f
            WHERE EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
              OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
            LIMIT 2 FOR UPDATE",[$destination,$destination]);
        self::check($docs===[['UUID_FACTURA'=>$invoice]]);
        $lines=self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
            FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE',[$invoice]);
        return $fee===0?self::assertCourseOnlyLine($lines,$destination,$course):
            self::assertFeeLines($lines,$destination,$course,$fee,$feeLine,true);
    }

    /** A multi scope is a canonical list, not a single document identifier.
     * Preserve the immutable V1 scope encoding for all existing operations. */
    public static function unpaidOriginalList(array $scope):array
    {
        $mode=$scope['fiscal_plan']??null;$source=$scope['source_invoice']??null;
        self::check(array_key_exists('source_invoice',$scope));
        if ($mode==='MANUAL_UNPAID_NEW') {self::check($source===null);return [];}
        if ($mode==='MANUAL_UNPAID_REPLACEMENT') {self::check(self::uuid($source));return [$source];}
        self::check($mode==='MANUAL_UNPAID_MULTI_REPLACEMENT'&&is_array($source)&&array_is_list($source)
            &&count($source)>=2&&count($source)<=16&&($scope['fee_prior_cents']??0)===0);
        foreach ($source as $id) self::check(self::uuid($id));
        $sorted=array_values(array_unique($source));sort($sorted,SORT_STRING);
        self::check($source===$sorted);
        return $source;
    }

    /** No fee components in the original zero-fee scope. Only a real
     * previous invoice can enter this fiscal replacement route without fees. */
    public static function unpaidFeeComponents(array $scope):array
    {
        if (!array_key_exists('fee_prior_cents',$scope)&&!array_key_exists('fee_increment_cents',$scope)) {
            self::check(self::unpaidOriginalList($scope)!==[]);
            return [0,0];
        }
        $prior=$scope['fee_prior_cents']??null;$increment=$scope['fee_increment_cents']??null;
        self::check(is_int($prior)&&is_int($increment)&&$prior>=0&&$increment>=0&&$prior+$increment>0);
        return [$prior,$increment];
    }

    /** Course-only issued F1: one linked product plus the ordinary
     * explicit negative discount rows. No fees or unrelated products. */
    public static function assertCourseOnlyLine(array $lines,int $enrollment,int $course):int
    {
        self::check(array_is_list($lines)&&count($lines)>0&&count($lines)<=21&&$course>0&&$enrollment>0);
        $anchor=null;$sum=0;$seen=[];
        foreach ($lines as $l) {
            $id=(int)($l['ID']??0);$amount=self::cents($l['TOTAL']??null);
            $concept=trim((string)($l['CONCEPTE']??''));
            self::check($id>0&&(string)$id===(string)$l['ID']&&!isset($seen[$id])&&$concept!==''
                &&preg_match('/^despeses\s+(?:de\s+)?gesti[oó]/iu',$concept)===0);
            $seen[$id]=true;
            if (($l['SOURCE_TYPE']??null)==='INSCRIPCIO'&&(string)($l['SOURCE_ID']??'')===(string)$enrollment) {
                self::check($anchor===null&&$amount>0&&self::cents($l['DESC_IMPORT']??null)===0);
                $anchor=$id;
            } else {
                self::check($amount<0&&trim((string)($l['SOURCE_TYPE']??''))===''
                    &&array_key_exists('SOURCE_ID',$l)&&$l['SOURCE_ID']===null
                    &&self::cents($l['IMPORT_BASE']??null)===0&&self::cents($l['DESC_IMPORT']??null)===-$amount);
            }
            $sum+=$amount;
        }
        self::check($anchor!==null&&$sum===$course);
        return $anchor;
    }

    /** An older already-issued F1 can have the verified discount on
     * its single original linked tuition line rather than a separate
     * negative line. This exception is ONLY for the source invoice; new
     * invoices still require the canonical split/fee contract. The caller
     * must independently prove exclusive relations, original fiscal record,
     * the paid/prior-issue amount, and UC074/005 rectification evidence. */
    public static function assertOriginalCourseLine(array $lines,int $enrollment,int $course):int
    {
        if (array_is_list($lines)&&count($lines)===1) {
            $l=$lines[0];
            $discount=self::cents($l['DESC_IMPORT']??null);
            if ($discount>0) {
                $id=(int)($l['ID']??0);$concept=trim((string)($l['CONCEPTE']??''));
                $amount=self::cents($l['TOTAL']??null);$gross=self::cents($l['IMPORT_BASE']??null);
                self::check($id>0&&(string)$id===(string)$l['ID']&&$enrollment>0&&$course>0
                    &&($l['SOURCE_TYPE']??null)==='INSCRIPCIO'&&(string)($l['SOURCE_ID']??'')===(string)$enrollment
                    &&$concept!==''&&preg_match('/^despeses\s+(?:de\s+)?gesti[oó]/iu',$concept)===0
                    &&$amount===$course&&$gross===$amount+$discount);
                return $id;
            }
        }
        return self::assertCourseOnlyLine($lines,$enrollment,$course);
    }

    /** Independent final fiscal proof for a staged unpaid fee obligation.
     * Deliberately separate from feePlan/envelope for positive receipt
     * transfers. An amount of zero cannot become a transfer part. */
    public static function unpaidEnvelope(array $scope,array $proof):array
    {
        $mode=$scope['fiscal_plan']??null;$origin=$scope['origin']??null;
        $source=$scope['source_invoice']??null;$total=$scope['destination_price_cents']??null;
        [$prior,$increment]=self::unpaidFeeComponents($scope);
        $originals=self::unpaidOriginalList($scope);$multi=count($originals)>1;
        self::check(($scope['schema']??null)==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'
            &&($scope['paid_cents']??null)===0&&($scope['requires_invoice_scope']??null)===true
            &&is_int($origin)&&$origin>0&&is_int($scope['source_price_cents']??null)&&$scope['source_price_cents']>0
            &&is_int($total)&&$total>0&&$total<=9999999999
            &&is_int($prior)&&is_int($increment)&&$prior>=0&&$increment>=0
            &&$prior<$scope['source_price_cents']&&$prior+$increment<$total
            &&($proof['schema']??null)===($multi?'UC071_UNPAID_FISCAL_RESOLUTION_V2':'UC071_UNPAID_FISCAL_RESOLUTION_V1')
            &&array_key_exists('source_invoice',$proof)&&$proof['source_invoice']===$source
            &&self::uuid($proof['destination_invoice']??null)
            &&array_key_exists('destination_fee_line_id',$proof)
            &&($prior+$increment===0?$proof['destination_fee_line_id']===null:
                (is_int($proof['destination_fee_line_id'])&&$proof['destination_fee_line_id']>0)));
        if ($multi) {
            self::assertMultiUnpaidProof($proof,$scope['source_price_cents']);
        } elseif ($mode==='MANUAL_UNPAID_NEW') {
            // No invented source/rectification identifiers. A fee carried
            // in the commercial chain stays a component, not a document.
            self::check(count($proof)===4);
        } else {
            self::check(count($proof)===9&&array_key_exists('source_fee_line_id',$proof)
                &&($prior===0?$proof['source_fee_line_id']===null:
                    (is_int($proof['source_fee_line_id'])&&$proof['source_fee_line_id']>0)));
            foreach (['classification_event_uuid','rectification_invoice_uuid','rectification_audit_event_uuid',
                'rectification_operational_event_uuid'] as $k) self::check(self::uuid($proof[$k]??null));
            self::check(count(array_unique([$source,$proof['destination_invoice'],$proof['rectification_invoice_uuid']]))===3
                &&$proof['classification_event_uuid']!==$proof['rectification_audit_event_uuid']);
        }
        ksort($proof,SORT_STRING);
        return $proof;
    }

    /** V2 proof shape is also checked by PAY on replay without a live
     * preparation record. The original, rectifier and every evidence event
     * must be unique. Optional total is rechecked against the signed scope. */
    public static function assertMultiUnpaidProof(array $proof,?int $sourceTotal=null):void
    {
        $ids=self::unpaidOriginalList(['fiscal_plan'=>'MANUAL_UNPAID_MULTI_REPLACEMENT',
            'source_invoice'=>$proof['source_invoice']??null]);
        $map=$proof['corrections']??null;$dest=$proof['destination_invoice']??null;
        self::check(($proof['schema']??null)==='UC071_UNPAID_FISCAL_RESOLUTION_V2'&&count($proof)===5
            &&self::uuid($dest)&&!in_array($dest,$ids,true)&&is_array($map)&&array_keys($map)===$ids
            &&array_key_exists('destination_fee_line_id',$proof));
        $seen=array_fill_keys(array_merge($ids,[$dest]),true);$sum=0;
        foreach ($map as $entry) {
            self::check(is_array($entry)&&count($entry)===5&&is_int($entry['source_total_cents']??null)
                &&$entry['source_total_cents']>0&&$entry['source_total_cents']<=9999999999-$sum);
            $sum+=$entry['source_total_cents'];
            foreach (['classification_event_uuid','rectification_invoice_uuid','rectification_audit_event_uuid',
                'rectification_operational_event_uuid'] as $k) {
                $id=$entry[$k]??null;
                self::check(self::uuid($id)&&!isset($seen[$id]));$seen[$id]=true;
            }
        }
        self::check($sourceTotal===null||$sum===$sourceTotal);
    }

    /** A replay can append REUSED evidence. Prefer the unique successful
     * original; if none exists require an unambiguous recovery. Do not select
     * the most recent row or guess by amounts. */
    public static function originalEvidence(array $rows,string $primary,string $reuse,string $id):array
    {
        self::check(count($rows)<=20&&array_is_list($rows));
        $original=[];$replayed=[];$seen=[];
        foreach ($rows as $row) {
            $uuid=$row[$id]??null;$status=$row['evidence_status']??null;
            self::check(self::uuid($uuid)&&!isset($seen[$uuid])&&in_array($status,[$primary,$reuse],true));
            $seen[$uuid]=true;
            if ($status===$primary) $original[]=$row;
            else $replayed[]=$row;
        }
        self::check(count($original)===1||($original===[]&&count($replayed)===1));
        return $original[0]??$replayed[0];
    }

    /** Discover the fee line by structure and then use the existing exact
     * two-line verifier. Two matching concepts, a discount or an extra line
     * can never be silently accepted by an amount-only match. */
    public static function identifyFeeLine(array $lines,int $enrollment,int $course,int $fee,bool $unlinked):int
    {
        $matches=[];
        foreach ($lines as $l) {
            if (preg_match('/^despeses\s+(?:de\s+)?gesti[oó](?:\s+(?:de\s+)?canvis?\s+de\s+curs)?(?:\s+(?:acumulades|\(acumulades\)))?$/iuD',
                trim((string)($l['CONCEPTE']??'')))===1) $matches[]=(int)($l['ID']??0);
        }
        self::check(count($matches)===1&&$matches[0]>0);
        self::assertFeeLines($lines,$enrollment,$course,$fee,$matches[0],$unlinked);
        return $matches[0];
    }

    /** Progress is an observation of both document slots, never an
     * authorization to issue or to skip final UC004/005/074 verification.
     * With no original invoice no rectification is expected. */
    public static function pendingDocumentStatus(bool $requiresRectification,bool $hasRectification,bool $hasDestination):?string
    {
        self::check($requiresRectification||!$hasRectification);
        if ($requiresRectification&&!$hasRectification)
            return $hasDestination?'AWAITING_RECTIFICATION':'AWAITING_RECTIFICATION_AND_DESTINATION';
        return $hasDestination?null:'AWAITING_DESTINATION_INVOICE';
    }

    /** Only an explicit pending observation from a successful capture is
     * a retryable wait. Other REVIEW states must not be hidden as waiting. */
    public static function pendingCaptureStatus(array $packet):?string
    {
        if (($packet['status']??null)!=='AWAITING_FISCAL_DOCUMENTS') return null;
        $status=$packet['fiscal_document_wait']??null;
        self::check(in_array($status,['AWAITING_RECTIFICATION','AWAITING_RECTIFICATION_AND_DESTINATION',
            'AWAITING_DESTINATION_INVOICE'],true));
        return $status;
    }

    /** Read actual fiscal owner output under the UC071 enrollment/checkout
     * mutexes. Null means the required ordinary document or rectification is
     * not yet issued. Ambiguous or malformed evidence is REVIEW, not null.
     * This never invokes an issuer, builds a tax classification or records
     * consent. Every discovered identifier is revalidated by assertUnpaidLocked. */
    public static function discoverUnpaidLocked(PDO $db,array $scope,int $destination,int $destinationIdpag,?string &$wait=null):?array
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='sif_dev'
            &&($scope['schema']??null)==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'
            &&($scope['paid_cents']??null)===0&&($scope['requires_invoice_scope']??null)===true
            &&is_int($scope['origin']??null)&&$scope['origin']>0&&$destination>0&&$destination!==$scope['origin']
            &&$destinationIdpag>0&&$destinationIdpag!==($scope['source_idpag']??null)
            &&is_int($scope['source_price_cents']??null)&&$scope['source_price_cents']>0
            &&is_int($scope['destination_price_cents']??null)&&$scope['destination_price_cents']>0
            &&array_key_exists('source_invoice',$scope));
        $source=$scope['source_invoice'];$origin=$scope['origin'];
        $originals=self::unpaidOriginalList($scope);$multi=count($originals)>1;
        [$prior,$increment]=self::unpaidFeeComponents($scope);$fee=$prior+$increment;
        $course=$scope['destination_price_cents']-$fee;
        self::check($fee>=0&&$course>0&&$prior<$scope['source_price_cents']);
        $claims=(new InvoiceBeforePaymentCoverageRepository())->findClaims($db,[[
            'source_type'=>'INSCRIPCIO','source_id'=>$destination,'relation_type'=>'ORIGIN']],true);
        $docs=self::rows($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f
            WHERE EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
              OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
            LIMIT 2 FOR UPDATE",[$destination,$destination]);
        $hasDestination=$claims!==[]||$docs!==[];
        $invoice=null;$destinationFeeLine=null;
        if ($hasDestination) {
            self::check(count($claims)===1&&self::uuid($claims[0]['UUID_FACTURA']??null)
                &&$docs===[['UUID_FACTURA'=>$claims[0]['UUID_FACTURA']]]);
            $invoice=$claims[0]['UUID_FACTURA'];
            if ($fee>0) $destinationFeeLine=self::identifyFeeLine(self::rows($db,
                'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
                 FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$invoice]),
                $destination,$course,$fee,true);
            self::assertCollectibleUnpaidInvoice($db,$invoice,$destination,$course,$fee,$destinationFeeLine);
            self::check((string)self::one($db,"SELECT IDPAG FROM fact_rels WHERE UUID_FACTURA=?
                AND RELATION_TYPE='ORIGIN' FOR UPDATE",[$invoice])['IDPAG']===(string)$destinationIdpag);
        }
        // Read BOTH slots even when the new F1 is missing. In particular,
        // never tell a recovering operator that the rectifier is missing
        // just because the next invoice has not been issued yet.
        $multiFacts=$multi?self::multiUnpaidSourcesLocked($db,$scope):null;
        $rectification=$multi?($multiFacts['rectification_ready']?$multiFacts['rectification']:null):
            ($source===null?null:self::discoverRectificationLocked($db,$source));
        $wait=self::pendingDocumentStatus($source!==null,$rectification!==null,$hasDestination);
        if ($wait!==null) return null;
        self::check($invoice!==null);
        $read=static fn(string $id):array=>self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
            FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$id]);
        $proof=['schema'=>$multi?'UC071_UNPAID_FISCAL_RESOLUTION_V2':'UC071_UNPAID_FISCAL_RESOLUTION_V1',
            'source_invoice'=>$source,'destination_invoice'=>$invoice,'destination_fee_line_id'=>$destinationFeeLine];
        if ($multi) {
            $proof['corrections']=$rectification;
        } elseif ($source!==null) {
            self::check($rectification!==null);
            $proof+=$rectification+['source_fee_line_id'=>$prior===0?null:self::identifyFeeLine($read($source),
                $origin,$scope['source_price_cents']-$prior,$prior,false)];
        }
        $fiscal=self::assertUnpaidLocked($db,$scope,$destination,$proof,$destinationIdpag);
        return ['proof'=>self::unpaidEnvelope($scope,$proof),'fiscal'=>$fiscal];
    }

    /** Only the original successful UC005/074 evidence or its unique
     * replay may identify an already issued rectifier. No fiscal effect. */
    private static function discoverRectificationLocked(PDO $db,string $source):?array
    {
        $rects=self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',[$source]);
        $row=self::fiscalInvoiceLocked($db,$source);
        self::exactInvoice($row,$source,$rects===[]?['ISSUED']:['ISSUED','RECTIFIED']);
        self::check($row['TIPUS_SERIE']==='A'&&$row['TIPUS_FACTURA']==='F1'&&self::cents($row['TOTAL'])>0);
        // Missing relation on a corrected/historical source is REVIEW,
        // never permission to rectify it a second time.
        if ($rects===[]) return null;
        self::check(count($rects)===1&&self::uuid($rects[0]['UUID_FACTURA_RECTIFICATIVA']??null));
        $rect=$rects[0]['UUID_FACTURA_RECTIFICATIVA'];
        $corrected=self::fiscalInvoiceLocked($db,$rect);
        self::exactInvoice($corrected,$rect,['ISSUED']);
        self::check(in_array($corrected['TIPUS_FACTURA'],['R1','R3','R4'],true)
            &&self::cents($corrected['TOTAL'])===-self::cents($row['TOTAL'])
            &&self::nif($corrected['BILLING_NIF_CIF'])===self::nif($row['BILLING_NIF_CIF'])
            &&self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 2 FOR UPDATE',[$rect])===[['UUID_FACTURA_RECTIFICADA'=>$source]]
            &&self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$rect])===[]);
        $terminal=self::originalEvidence(self::rows($db,"SELECT UUID_EVENT,RESULT AS evidence_status,CORRELATION_ID,CHANGESET_JSON
            FROM sif_audit_event WHERE ACTION='RECTIFICATION_CONFIRM' AND RESOURCE_TYPE='FACTURA'
            AND RESOURCE_ID=? AND SOURCE_ENVIRONMENT='DEV' AND RESULT IN ('SUCCEEDED','REUSED')
            LIMIT 21 FOR UPDATE",[$rect]),'SUCCEEDED','REUSED','UUID_EVENT');
        $classification=self::json($terminal['CHANGESET_JSON'])['classification']??null;
        self::check(is_array($classification)&&self::uuid($classification['decision_event_uuid']??null)
            &&is_string($terminal['CORRELATION_ID']??null)&&trim($terminal['CORRELATION_ID'])!=='');
        $operation=self::originalEvidence(self::rows($db,"SELECT UUID_OPERATIONAL_EVENT,STATUS AS evidence_status
            FROM operational_event WHERE OPERATION_TYPE='RECTIFICATION' AND UUID_FACTURA=?
            AND CORRELATION_ID=? AND STATUS IN ('COMMITTED','REUSED') LIMIT 21 FOR UPDATE",
            [$rect,$terminal['CORRELATION_ID']]),'COMMITTED','REUSED','UUID_OPERATIONAL_EVENT');
        return ['classification_event_uuid'=>$classification['decision_event_uuid'],
            'rectification_invoice_uuid'=>$rect,'rectification_audit_event_uuid'=>$terminal['UUID_EVENT'],
            'rectification_operational_event_uuid'=>$operation['UUID_OPERATIONAL_EVENT']];
    }

    /** Several independent zero-paid F1s may form the source obligation.
     * Lock every actual document, line, relation and allocation; never
     * reconstruct a UC004 claim or treat an unconfirmed charge as zero.
     * Await missing rectifiers, but reject malformed or extra documents. */
    public static function multiUnpaidSourcesLocked(PDO $db,array $scope):array
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='sif_dev');
        $ids=self::unpaidOriginalList($scope);$origin=$scope['origin']??null;$idpag=$scope['source_idpag']??null;
        self::check(count($ids)>1&&is_int($origin)&&$origin>0&&is_int($idpag)&&$idpag>0
            &&($scope['paid_cents']??null)===0&&is_int($scope['source_price_cents']??null)
            &&$scope['source_price_cents']>0&&$scope['source_price_cents']<=9999999999
            &&self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag])===[]
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$origin,$origin])===[]
            &&(new PendingRefundCases($db))->reservations($origin)===[]);
        $docs=array_column(self::rows($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f
            WHERE EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
              OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?) ORDER BY f.UUID_FACTURA LIMIT 33 FOR UPDATE",
            [$origin,$origin]),'UUID_FACTURA');
        self::check(count($docs)<=2*count($ids)&&array_diff($ids,$docs)===[]);
        $holder=null;$sum=0;$corrections=[];$allowed=$ids;
        // An existing UC004 origin claim must belong to this exact set;
        // separately issued F1s without an individual claim are not given a
        // new claim. Their ALTA, exclusive relation and UC074/005 evidence
        // are checked independently, just as on the manual single route.
        $claims=(new InvoiceBeforePaymentCoverageRepository())->findClaims($db,[[
            'source_type'=>'INSCRIPCIO','source_id'=>$origin,'relation_type'=>'ORIGIN']],true);
        self::check(count($claims)<=1&&($claims===[]||in_array($claims[0]['UUID_FACTURA']??null,$ids,true)));
        foreach ($ids as $id) {
            $row=self::fiscalInvoiceLocked($db,$id);
            self::exactInvoice($row,$id,['ISSUED','RECTIFIED']);
            $head=self::one($db,'SELECT SOURCE_CHANNEL,DATA_PAGAMENT,ESTAT_COBRAMENT,ESTAT_AEAT,IDEMPOTENCY_KEY
                FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$id]);
            $record=self::one($db,"SELECT TIPUS_REGISTRE,ESTAT_AEAT FROM factura_registres WHERE UUID_FACTURA=?
                AND TIPUS_REGISTRE='ALTA' LIMIT 2 FOR UPDATE",[$id]);
            (new FiscalCorrectionSourceGuard())->assertUsable($row+$head,$record);
            $nif=self::nif($row['BILLING_NIF_CIF']);$amount=self::cents($row['TOTAL']);
            $invoiceClaims=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDEMPOTENCY_KEY FROM invoice_before_payment_coverage
                WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$id]);
            $claimed=$claims!==[]&&$claims[0]['UUID_FACTURA']===$id;
            self::check($claimed?(count($invoiceClaims)===1&&$invoiceClaims[0]['SOURCE_TYPE']==='INSCRIPCIO'
                &&(string)$invoiceClaims[0]['SOURCE_ID']===(string)$origin
                &&$invoiceClaims[0]['IDEMPOTENCY_KEY']===$head['IDEMPOTENCY_KEY']
                &&$claims[0]['IDEMPOTENCY_KEY']===$head['IDEMPOTENCY_KEY']):$invoiceClaims===[]);
            self::check($row['TIPUS_SERIE']==='A'&&$row['TIPUS_FACTURA']==='F1'
                &&in_array($row['EMESA_ABANS_COBRAMENT'],[1,'1'],true)
                &&$head['SOURCE_CHANNEL']==='INTRANET'&&$head['DATA_PAGAMENT']===null
                &&($row['ESTAT_FACTURA']==='RECTIFIED'||$head['ESTAT_COBRAMENT']==='PENDING')
                &&($holder===null||$holder===$nif)&&$amount>0&&$amount<=$scope['source_price_cents']-$sum
                &&!GroupedUc004Coverage::isShared($db,$id,true)
                &&self::exclusive(self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$id]),$origin)
                &&(string)self::one($db,"SELECT IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='ORIGIN' FOR UPDATE",[$id])['IDPAG']===(string)$idpag);
            self::assertOriginalCourseLine(self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
                FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$id]),$origin,$amount);
            $holder=$nif;$sum+=$amount;
            $proof=self::discoverRectificationLocked($db,$id);
            // No allocations (including reversed/unconfirmed), incoming
            // rectification chain or money genealogy under any source.
            self::check(self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 1 FOR UPDATE',[$id])===[]);
            foreach (array_merge([$id],$proof===null?[]:[$proof['rectification_invoice_uuid']]) as $document)
                self::check(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$document])===[]
                    &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_FACTURA=?
                        OR SOURCE_UUID_FACTURA=? OR DESTINATION_UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$document,$document,$document])===[]);
            if ($proof!==null) {
                self::assertRectificationProofLocked($db,$id,$amount,$proof);
                $allowed[]=$proof['rectification_invoice_uuid'];
                $corrections[$id]=$proof+['source_total_cents'=>$amount];
            }
        }
        self::check($sum===$scope['source_price_cents']&&array_diff($docs,$allowed)===[]
            &&count($allowed)===count(array_unique($allowed)));
        return ['original_invoice'=>$ids,'billing_nif'=>$holder,'rectification_ready'=>count($corrections)===count($ids),
            'rectification'=>$corrections];
    }

    /** First-fee multi source; funded F1s must be fully paid by direct receipts.
     * In V7, independently proven unpaid UC004 originals contribute no funds. The original
     * commercial obligation may still have an uninvoiced remainder.
     * The independently signed preparation binds the complete document set. */
    public static function multiPaidSourcesLocked(PDO $db,array $scope):array
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='sif_dev');
        $ids=self::partialMultiOriginals($scope);$origin=$scope['origin']??null;$idpag=$scope['source_idpag']??null;$paid=$scope['paid_cents']??null;
        self::check(self::isPartialMulti($scope)&&is_int($origin)&&$origin>0&&is_int($idpag)&&$idpag>0
            &&is_int($scope['source_price_cents']??null)&&is_int($scope['destination_price_cents']??null)
            &&is_int($paid)&&$paid>0&&$paid<=$scope['source_price_cents']&&$paid<$scope['destination_price_cents']
            &&($scope['fee_prior_cents']??null)===0&&is_int($scope['fee_increment_cents']??null)&&$scope['fee_increment_cents']>0
            &&(new PendingRefundCases($db))->reservations($origin)===[]);
        TransitionalCourseChangeMultiFiscalHandoff::assertOrdinaryDocumentSet($db,$origin,$ids);
        $documents=(new TransitionalEnrollmentFundSnapshot())->inspectInvoiceReceipts($db,$origin);
        $byId=array_column($documents,null,'uuid_factura');$holder=null;$total=0;$proofs=[];$lots=[];$allowed=$ids;
        $unfunded=self::partialMultiUnfunded($scope);$portfolio=[];
        self::check(count($byId)===count($documents));
        foreach($ids as $invoice){
            $doc=$byId[$invoice]??null;$row=self::fiscalInvoiceLocked($db,$invoice);
            self::exactInvoice($row,$invoice,['ISSUED','RECTIFIED']);
            $n=self::cents($row['TOTAL']);$nif=self::nif($row['BILLING_NIF_CIF']);
            $unpaid=in_array($invoice,$unfunded,true);
            self::check(is_array($doc)&&($doc['historical']??null)===false&&($doc['issued_before_payment']??null)===$unpaid
                &&($doc['status']??null)===($unpaid?'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE':'ATTRIBUTED_CHARGE')
                &&($doc['document_line_status']??null)==='DIRECT_DOCUMENT_NET'
                &&array_key_exists('attributed_charge_cents',$doc)&&$doc['attributed_charge_cents']===($unpaid?null:$n)
                &&($doc['document_line_net_cents']??null)===$n&&$n>0&&($unpaid||$n<=$paid-$total)
                &&$row['TIPUS_SERIE']==='A'&&$row['TIPUS_FACTURA']==='F1'&&(string)$row['EMESA_ABANS_COBRAMENT']===($unpaid?'1':'0')
                &&($holder===null||$holder===$nif)&&!GroupedUc004Coverage::isShared($db,$invoice,true)
                &&self::exclusive(self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]),$origin)
                &&(string)self::one($db,"SELECT IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='ORIGIN' FOR UPDATE",[$invoice])['IDPAG']===(string)$idpag);
            self::assertOriginalCourseLine(self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
                FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$invoice]),$origin,$n);
            $holder=$nif;$portfolio[$invoice]=$n;
            if($unpaid){
                self::check(($doc['receipt_roots']??null)===[]);
                $claim=TransitionalCourseChangeFiscalHandoff::assertUnfundedOriginalLocked($db,$invoice,$origin,true,$idpag);
                self::check($claim['cents']===$n);
            }else $total+=$n;
            $sum=0;foreach($doc['receipt_roots'] as $r){
                $lot=$r['root_movement_uuid']??null;
                self::check(self::uuid($lot)&&!isset($lots[$lot])&&($r['root_enrollment_id']??null)===$origin
                    &&($r['uuid_factura']??null)===$invoice&&is_int($r['original_cents']??null)&&$r['original_cents']>0);
                $lots[$lot]=['source_invoice'=>$invoice,'payment'=>$r['uuid_payment'],'line'=>$r['line_id'],'cents'=>$r['original_cents']];
                $sum+=$r['original_cents'];
            }
            self::check($sum===($unpaid?0:$n));
            $rect=self::discoverRectificationLocked($db,$invoice);
            if($rect!==null){
                self::check($row['ESTAT_FACTURA']==='RECTIFIED'&&self::historicalCorrectionLocked($db,$invoice)===$rect);
                $r=$rect['rectification_invoice_uuid'];$allowed[]=$r;
                self::check(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$r])===[]);
                $proofs[$invoice]=$rect;
            }
        }
        // Direct physical roots only. Reject reversed or previously moved
        // funds, partial invoice allocations and additional documents.
        self::assertPartialMultiPortfolio($scope,$portfolio);
        self::check($total===$paid&&array_diff(array_keys($byId),$allowed)===[]&&count($allowed)===count(array_unique($allowed)));
        $moves=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY UUID_MOVEMENT LIMIT 257 FOR UPDATE',[$origin,$origin]);
        self::check(count($moves)===count($lots));
        $payments=[];
        foreach($moves as $move){
            $lot=$move['UUID_MOVEMENT'];$l=$lots[$lot]??null;
            self::check(is_array($l)&&$move['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$move['ID_INSC_ORIGEN']===null
                &&(int)$move['ID_INSC_DESTI']===$origin&&$move['UUID_FACTURA']===$l['source_invoice']
                &&$move['UUID_PAYMENT']===$l['payment']&&(int)$move['ID_FACTURA_LINIA']===$l['line']
                &&self::cents($move['IMPORT'])===$l['cents']&&$move['CURRENCY']==='EUR'
                &&$move['REVERSES_UUID_MOVEMENT']===null&&$move['UUID_CREDIT']===null
                &&$move['SOURCE_UUID_FACTURA']===null&&$move['DESTINATION_UUID_FACTURA']===null
                &&!LateDiscountFamilyReservedLotFence::isReserved($db,$lot)
                &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$lot,$lot])===[]);
            $payments[$move['UUID_PAYMENT']][]=$move;
        }
        // A pending, unallocated, reversed or other-channel payment
        // cannot be hidden behind the selected confirmed receipt roots.
        $allPayments=self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? ORDER BY UUID_PAYMENT LIMIT 257 FOR UPDATE',[$idpag]);
        $expectedPayments=array_keys($payments);sort($expectedPayments,SORT_STRING);
        self::check(array_column($allPayments,'UUID_PAYMENT')===$expectedPayments);
        foreach($payments as $payment=>$selected){
            $allocs=self::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT,p.IDPAG,
                a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO FROM payment_transaction p
                JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE p.UUID_PAYMENT=? ORDER BY a.ID LIMIT 101 FOR UPDATE",[$payment]);
            $all=self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 101 FOR UPDATE',[$payment]);
            $selectedIds=array_column($selected,'UUID_MOVEMENT');sort($selectedIds,SORT_STRING);
            self::check($selectedIds===array_column($all,'UUID_MOVEMENT'));
            TransitionalCourseChangeFiscalProducer::receiptPartition($payment,$idpag,$selected,$allocs,
                (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$payment));
        }
        ksort($lots,SORT_STRING);
        return ['original_invoice'=>$ids,'billing_nif'=>$holder,'rectification_ready'=>count($proofs)===count($ids),
            'rectification'=>$proofs,'receipt_lots'=>$lots];
    }

    /** Observe only the actual UC004/UC069 confirmation, not a synthesized
     * acknowledgement. It remains immutable on later fiscal recovery. */
    public static function assertPriorIssueConfirmation(PDO $db,string $invoice):void
    {
        $profile=self::one($db,"SELECT SNAPSHOT_HASH,BILLING_SNAPSHOT_JSON FROM billing_profile_history
            WHERE SUBJECT_TYPE='FACTURA' AND SUBJECT_ID=? AND VERSION_NO=1 FOR UPDATE",[$invoice]);
        self::check(self::sha($profile['SNAPSHOT_HASH']??null));
        (new InvoiceBeforePaymentFiscalConfirmationRepository())->assertRecorded($db,
            ['ok'=>true,'uuid_factura'=>$invoice],$profile['SNAPSHOT_HASH']);
        $snapshot=self::json($profile['BILLING_SNAPSHOT_JSON']);
        $recipient=self::one($db,'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::check(self::nif($snapshot['billing']['nif']??null)===self::nif($recipient['BILLING_NIF_CIF']??null));
    }

    /** Discover a single real full-obligation F1, after all rectifiers. */
    public static function discoverPartialMultiLocked(PDO $db,array $scope,array $m,int $destination,int $idpag,?string &$wait=null,?array &$physical=null):?array
    {
        self::check(self::partialMultiAmounts($m)&&self::isPartialMulti($scope)
            &&($scope['paid_cents']??null)===$m['paid']&&($scope['destination_price_cents']??null)===$m['price']+$m['fee']
            &&($scope['fee_increment_cents']??null)===$m['fee']&&$destination>0&&$destination!==($scope['origin']??null)
            &&$idpag>0&&$idpag!==($scope['source_idpag']??null));
        $source=self::multiPaidSourcesLocked($db,$scope);
        $claims=(new InvoiceBeforePaymentCoverageRepository())->findClaims($db,[[
            'source_type'=>'INSCRIPCIO','source_id'=>$destination,'relation_type'=>'ORIGIN']],true);
        $docs=self::rows($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f
            WHERE EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
            OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
            LIMIT 2 FOR UPDATE",[$destination,$destination]);
        $has=$claims!==[]||$docs!==[];$invoice=null;
        if($has){
            self::check(count($claims)===1&&self::uuid($claims[0]['UUID_FACTURA']??null)&&$docs===[['UUID_FACTURA'=>$claims[0]['UUID_FACTURA']]]);
            $invoice=$claims[0]['UUID_FACTURA'];
            $line=self::identifyFeeLine(self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
                FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$invoice]),$destination,$m['price'],$m['fee'],true);
            self::assertCollectibleFeeInvoice($db,$invoice,$destination,$m['price'],$m['fee'],$line);
            self::assertPriorIssueConfirmation($db,$invoice);
            $destRow=self::fiscalInvoiceLocked($db,$invoice);
            self::check($source['rectification_ready']);
            foreach($source['rectification'] as $proof)
                self::check((int)$destRow['ISSUE_ORDER']>(int)self::fiscalInvoiceLocked($db,$proof['rectification_invoice_uuid'])['ISSUE_ORDER']);
            self::check((string)self::one($db,"SELECT IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='ORIGIN' FOR UPDATE",[$invoice])['IDPAG']===(string)$idpag
                &&self::nif(self::fiscalInvoiceLocked($db,$invoice)['BILLING_NIF_CIF'])===$source['billing_nif']
                &&self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice])===[]);
        }
        $wait=self::pendingDocumentStatus(true,$source['rectification_ready'],$has);
        if($wait!==null)return null;
        $corrections=[];foreach($source['rectification'] as $o=>$r)$corrections[$o]=array_intersect_key($r,array_flip(['rectification_invoice_uuid','classification_event_uuid']));
        $physical=$source['receipt_lots'];
        $byLot=[];foreach($physical as $lot=>$entry)$byLot[$lot]=['source_invoice'=>$entry['source_invoice'],'destination_invoice'=>$invoice];
        return ['fiscal_action'=>'RECTIFY_AND_REISSUE','fiscal_documents'=>[
            'schema'=>self::partialMultiSchema($scope),'corrections'=>$corrections,
            'replacements'=>[$invoice=>$m['price']+$m['fee']],
            'fee_scope'=>['course_cents'=>$m['price'],'fee_cents'=>$m['fee'],'transferred_cents'=>$m['paid'],
                'fee_transfer_cents'=>self::courseFirst($m['price'],$m['fee'],$m['paid'])['fee_paid'],'destination_idpag'=>$idpag]]+(self::isPartialMixed($scope)?['unfunded_originals'=>self::partialMultiUnfunded($scope)]:[]),
            'invoice_scope'=>['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>$byLot]];
    }

    /** Observe the exact original fiscal document BEFORE UC004 issues the
     * new obligation. No automatic rectifier and no fiscal classification
     * are created by this reader. The existing final proof is still required. */
    public static function sourceForDraftLocked(PDO $db,array $stage):array
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='sif_dev');
        $scope=$stage['scope'];$origin=$stage['origin'];$paid=$stage['paid_cents'];
        $dest=$stage['destination'];
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$origin,$dest]);
        TransitionalCourseChangePaymentGate::assertOriginalBlock(self::rows($db,"SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,REASON_CODE,ACTOR_ID
            FROM payment_link_source_block WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
            AND (SOURCE_ID=? OR IDPAG=?) LIMIT 3 FOR UPDATE",[(string)$origin,$stage['source_idpag']]),
            $origin,$stage['source_idpag'],$scope['actor']);
        // The independently staged original link must still be revoked;
        // refuse any unresolved/late bank order before producing a new F1.
        $intents=new \Prisma\Sif\Repository\RedsysPaymentIntentRepository();
        foreach ([$origin=>$stage['source_idpag'],$dest=>$stage['destination_idpag']] as $id=>$idpag) {
            foreach (['CURS','USOC_ALUMNE'] as $type) self::check(
                $intents->findUnnotifiedBySource($db,$type,(string)$id,true,null,true)===[]
                &&$intents->findUnnotifiedByIdpag($db,$type,$idpag,true,true)===[]);
            self::check((new PendingRefundCases($db))->reservations($id)===[]);
        }
        if ($paid>0&&self::isPartialMulti($scope)) return self::multiPaidSourcesLocked($db,$scope);
        if ($paid===0&&($scope['fiscal_plan']??null)==='MANUAL_UNPAID_MULTI_REPLACEMENT')
            return self::multiUnpaidSourcesLocked($db,$scope);
        $docs=self::rows($db,"SELECT f.UUID_FACTURA FROM factura f
            WHERE f.TIPUS_FACTURA IN ('F1','F2')
              AND (EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                    AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
                OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                    AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?))
            LIMIT 2 FOR UPDATE",[$origin,$origin]);
        if ($paid===0) {
            // Zero-paid path cannot reclassify a reversed receipt or reservation.
            self::check(self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',
                [$stage['source_idpag']])===[]&&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$origin,$origin])===[]
                &&(new PendingRefundCases($db))->reservations($origin)===[]);
            if ($scope['fiscal_plan']==='MANUAL_UNPAID_NEW') {
                self::check($docs===[]&&$scope['source_invoice']===null);
                return ['original_invoice'=>null,'billing_nif'=>null,'rectification_ready'=>true,'rectification'=>null];
            }
        }
        // Never collapse multiple invoices, including ones already corrected,
        // into one original document or infer an unproved historical identity.
        self::check(count($docs)===1&&self::uuid($docs[0]['UUID_FACTURA']??null));
        $source=$docs[0]['UUID_FACTURA'];
        if ($paid===0) self::check($scope['source_invoice']===$source);
        $row=self::fiscalInvoiceLocked($db,$source);
        self::exactInvoice($row,$source,['ISSUED','RECTIFIED']);
        $before=$row['EMESA_ABANS_COBRAMENT']??null;
        $amount=self::cents($row['TOTAL']);
        self::check($row['TIPUS_SERIE']==='A'&&$row['TIPUS_FACTURA']==='F1'
            &&in_array($before,[0,1,'0','1'],true)&&($paid>0||(int)$before===1)
            &&$amount===((int)$before===1?$scope['source_price_cents']:$paid)
            &&self::exclusive(self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE FROM fact_rels
                WHERE UUID_FACTURA=? FOR UPDATE',[$source]),$origin));
        if ($paid>0) self::assertPaidRelation(self::rows($db,
            'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$source]),
            $origin,$stage['source_idpag']);
        $nif=self::nif($row['BILLING_NIF_CIF']);
        // Verify the exact original tuition/fees before proposing a new
        // invoice. A matching total or NIF alone is not a commercial line.
        // Partial receipt invoices have only the actually received tuition;
        // prior carried fees, on the other hand, require the full obligation.
        $lines=self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
            FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$source]);
        $prior=$stage['fee_prior_cents'];
        if ($prior>0) {
            self::check($amount===$scope['source_price_cents']&&$prior<$amount);
            self::identifyFeeLine($lines,$origin,$amount-$prior,$prior,false);
        } else self::assertOriginalCourseLine($lines,$origin,$amount);
        $proof=self::discoverRectificationLocked($db,$source);
        if ($proof===null) return ['original_invoice'=>$source,'billing_nif'=>$nif,
            'rectification_ready'=>false,'rectification'=>null];
        self::assertRectificationProofLocked($db,$source,$amount,$proof);
        $rect=$proof['rectification_invoice_uuid'];
        if ($paid>0) self::check($row['ESTAT_FACTURA']==='RECTIFIED'
            &&(int)self::fiscalInvoiceLocked($db,$rect)['ISSUE_ORDER']>(int)$row['ISSUE_ORDER']);
        if ($paid===0) self::check(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation
            WHERE UUID_FACTURA IN (?,?) LIMIT 1 FOR UPDATE',[$source,$rect])===[]);
        return ['original_invoice'=>$source,'billing_nif'=>$nif,'rectification_ready'=>true,'rectification'=>$proof];
    }

    /** Reuse the same actual UC074/UC005 evidence for an independently
     * rectified predecessor. No command, new proof or monetary capability.
     * An already committed full difference must have its exact relation,
     * audit, operational ACK and original immutable fiscal fingerprint. */
    public static function historicalCorrectionLocked(PDO $db,string $source):array
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='sif_dev');
        $row=self::fiscalInvoiceLocked($db,$source);
        self::exactInvoice($row,$source,['RECTIFIED']);
        $proof=self::discoverRectificationLocked($db,$source);
        self::check($proof!==null&&self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO
            FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',[$source])
            ===[['UUID_FACTURA_RECTIFICATIVA'=>$proof['rectification_invoice_uuid'],'MODE_RECTIFICACIO'=>'DIFERENCIES']]);
        $rect=self::fiscalInvoiceLocked($db,$proof['rectification_invoice_uuid']);
        self::check((int)$rect['ISSUE_ORDER']>(int)$row['ISSUE_ORDER']);
        self::assertRectificationProofLocked($db,$source,self::cents($row['TOTAL']),$proof);
        return $proof;
    }

    private static function assertRectificationProofLocked(PDO $db,string $source,int $amount,array $proof):void
    {
        $rect=$proof['rectification_invoice_uuid'];
        $audit=static fn(string $id):array=>self::one($db,
            'SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,SOURCE_ENVIRONMENT,REASON_CODE,CORRELATION_ID,CHANGESET_JSON
            FROM sif_audit_event WHERE UUID_EVENT=? FOR UPDATE',[$id]);
        $classification=$audit($proof['classification_event_uuid']);
        $op=self::one($db,'SELECT UUID_OPERATIONAL_EVENT,OPERATION_TYPE,UUID_FACTURA,REASON_CODE,STATUS,CORRELATION_ID,AFTER_SNAPSHOT_JSON
            FROM operational_event WHERE UUID_OPERATIONAL_EVENT=? FOR UPDATE',[$proof['rectification_operational_event_uuid']]);
        self::verifyRectificationEvidence($proof,$source,$rect,$amount,self::fiscalInvoiceLocked($db,$rect),
            $classification,$audit($proof['rectification_audit_event_uuid']),$op);
        // Same immutable source fiscal fingerprint as the final replacement proof.
        $repo=new ManualPaymentInvoiceRepository();
        $invoice=$repo->findByUuid($db,$source,true);
        $record=$repo->findLatestFiscalRecordByUuid($db,$source,true);
        $fingerprint=self::json($classification['CHANGESET_JSON'])['source_fingerprint'];
        self::check($invoice!==null&&$record!==null&&hash_equals($fingerprint,
            (new FiscalCorrectionSourceFingerprint())->calculate($invoice,$record)));
    }

    /** Partition actual eligible receipt lots by CURRENT fiscal scope.
     * Original invoices and roots are kept per lot, never merged into a
     * synthetic invoice. Multiple current scopes are not one writer plan. */
    public static function receiptScopes(array $lots,array $attributions,int $paid):array
    {
        self::check($paid>=0&&$paid<=9999999999&&count($lots)<=256
            &&array_diff_key($lots,$attributions)===[]&&array_diff_key($attributions,$lots)===[]);
        $groups=[];$total=0;ksort($lots,SORT_STRING);
        foreach ($lots as $lot=>$n) {
            $a=$attributions[$lot];
            self::check(self::uuid($lot)&&is_int($n)&&$n>0&&$n<=$paid-$total&&is_array($a)
                &&($a['remaining_cents']??null)===$n&&array_key_exists('current_invoice_uuid',$a)
                &&($a['current_invoice_uuid']===null||self::uuid($a['current_invoice_uuid']))
                &&self::uuid($a['root_movement_uuid']??null)&&self::uuid($a['uuid_payment']??null)
                &&self::uuid($a['uuid_factura']??null)&&is_int($a['line_id']??null)&&$a['line_id']>0
                &&is_int($a['root_enrollment_id']??null)&&$a['root_enrollment_id']>0);
            $invoice=$a['current_invoice_uuid'];$key=$invoice??'UNSCOPED';
            if (!isset($groups[$key])) $groups[$key]=['current_invoice_uuid'=>$invoice,'cents'=>0,'lots'=>[]];
            $groups[$key]['cents']+=$n;
            $groups[$key]['lots'][$lot]=['cents'=>$n,'root'=>$a['root_movement_uuid'],'payment'=>$a['uuid_payment'],
                'original_invoice'=>$a['uuid_factura'],'original_line'=>$a['line_id'],
                'original_enrollment'=>$a['root_enrollment_id']];
            $total+=$n;
        }
        self::check($total===$paid);ksort($groups,SORT_STRING);
        return array_values($groups);
    }

    /** The shared writer accepts one current source invoice per original
     * event, not one original invoice per physical receipt. Report distinct
     * groups without flattening them and allow only an exact single group. */
    public static function requireReceiptScope(array $groups,bool $scoped):?string
    {
        self::check(array_is_list($groups)&&count($groups)===1&&is_array($groups[0])
            &&array_key_exists('current_invoice_uuid',$groups[0]));
        $id=$groups[0]['current_invoice_uuid'];
        self::check($scoped?self::uuid($id):$id===null);
        return $id;
    }

    /** The mode is derived from real invoice coverage, independently of
     * the number of receipts. Do not treat a receipt-only F1 as covering a
     * remaining obligation or invent prior-issue coverage. */
    public static function paidCoverage(array $m,mixed $before,int $invoiceCents):array
    {
        $price=$m['price']??null;$fee=$m['fee']??null;$paid=$m['paid']??null;
        $transfer=$m['destination_paid']??null;$reserve=$m['reserved_at_origin']??null;
        self::check(is_int($price)&&$price>0&&is_int($fee)&&$fee>=0&&$price+$fee<=9999999999
            &&is_int($paid)&&$paid>0&&$paid<=9999999999&&is_int($transfer)&&is_int($reserve)&&$reserve>=0
            &&($m['due']??null)===$price+$fee-$paid&&$transfer===min($price+$fee,$paid)&&$reserve===$paid-$transfer
            &&in_array($before,[0,1,'0','1'],true)&&$invoiceCents>0);
        if ($invoiceCents===$price+$fee) {
            self::check($transfer===$invoiceCents||(int)$before===1);
            return ['mode'=>'FULL_OBLIGATION','destination_line_cents'=>$invoiceCents];
        }
        self::check($fee===0&&(int)$before===0&&$reserve===0&&$invoiceCents===$transfer&&$transfer<$price);
        return ['mode'=>'RECEIVED_ONLY','destination_line_cents'=>$invoiceCents];
    }

    /** Existing fiscal documents for a staged paid change. No slot is
     * chosen by price alone: all physical lots must share current scope,
     * destination has exactly one F1, and UC005/074 are revalidated. */
    public static function discoverPaidLocked(PDO $db,array $scope,array $m,int $destination,int $destinationIdpag,array $groups,?string &$wait=null):?array
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='sif_dev'
            &&($scope['schema']??null)==='PAID_COURSE_CHANGE_PREPARATION_V1'
            &&($scope['requires_invoice_scope']??null)===true
            &&is_int($scope['origin']??null)&&$scope['origin']>0&&$destination>0&&$destination!==$scope['origin']
            &&is_int($scope['source_price_cents']??null)&&$scope['source_price_cents']>0
            &&($scope['paid_cents']??null)===($m['paid']??null)
            &&is_int($m['price']??null)&&is_int($m['fee']??null)&&$m['fee']>=0
            &&($scope['destination_price_cents']??null)===$m['price']+$m['fee']
            &&is_int($m['paid']??null)&&$m['paid']>0);
        $source=self::requireReceiptScope($groups,true);$origin=$scope['origin'];
        self::check($groups[0]['cents']===$m['paid']);
        // Any other live positive invoice for this enrollment is a multi-
        // document obligation even if all presently eligible cash is in one
        // group. Do not ignore an unpaid/unallocated prior invoice.
        self::check(self::rows($db,"SELECT f.UUID_FACTURA FROM factura f
            WHERE f.UUID_FACTURA<>? AND f.TIPUS_FACTURA IN ('F1','F2')
              AND f.ESTAT_FACTURA IN ('ISSUED','HISTORICAL')
              AND NOT EXISTS(SELECT 1 FROM factura_rectificacio c WHERE c.UUID_FACTURA_RECTIFICADA=f.UUID_FACTURA)
              AND (EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                    AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
                OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                    AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?))
            LIMIT 1 FOR UPDATE",[$source,$origin,$origin])===[]);
        $docs=self::rows($db,"SELECT f.UUID_FACTURA,f.ESTAT_FACTURA,f.TIPUS_FACTURA,f.EMESA_ABANS_COBRAMENT,f.TOTAL
            FROM factura f WHERE EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
              OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
            LIMIT 2 FOR UPDATE",[$destination,$destination]);
        if ($docs!==[]) {
            self::check(count($docs)===1&&self::uuid($docs[0]['UUID_FACTURA']??null)
                &&$docs[0]['ESTAT_FACTURA']==='ISSUED'&&$docs[0]['TIPUS_FACTURA']==='F1');
            $coverage=self::paidCoverage($m,$docs[0]['EMESA_ABANS_COBRAMENT'],self::cents($docs[0]['TOTAL']));
        }
        $rectification=self::discoverRectificationLocked($db,$source);
        $wait=self::pendingDocumentStatus(true,$rectification!==null,$docs!==[]);
        if ($wait!==null) return null;
        self::check($rectification!==null&&isset($coverage));
        $dest=$docs[0]['UUID_FACTURA'];
        $fee=$m['fee'];$prior=$m['fee_prior']??0;$increment=$m['fee_increment']??0;
        self::check(is_int($prior)&&is_int($increment)&&$prior>=0&&$increment>=0&&$prior+$increment===$fee
            &&$prior<$scope['source_price_cents']
            &&($fee===0?(!array_key_exists('fee_prior_cents',$scope)&&!array_key_exists('fee_increment_cents',$scope)):
                (($scope['fee_prior_cents']??null)===$prior&&($scope['fee_increment_cents']??null)===$increment)));
        $proof=['schema'=>$fee>0&&$m['due']>0?'UC071_MANUAL_FISCAL_RESOLUTION_V2':'UC071_MANUAL_FISCAL_RESOLUTION_V1']+$rectification;
        $manifest=['source_invoice'=>$source,'destination_invoice'=>$dest,'source_enrollment_id'=>$origin,
            'target_enrollment_id'=>$destination,'amount_cents'=>$m['destination_paid']];
        self::assertReplacementLocked($db,$proof,$manifest,['invoice_destination_coverage'=>$coverage],
            $scope['source_price_cents'],$m['paid'],null,[$scope['source_idpag'],$destinationIdpag]);
        $read=static fn(string $id):array=>self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
            FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$id]);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        if ($fee>0) {
            $proof['source_fee_line_id']=$prior===0?null:self::identifyFeeLine($read($source),$origin,
                $scope['source_price_cents']-$prior,$prior,false);
            $proof['destination_fee_line_id']=self::identifyFeeLine($read($dest),$destination,$m['price'],$fee,$m['due']>0);
            if ($m['due']>0) {
                self::assertCollectibleFeeInvoice($db,$dest,$destination,$m['price'],$fee,$proof['destination_fee_line_id']);
                $proof['fee_transfer_cents']=self::courseFirst($m['price'],$fee,$m['paid'])['fee_paid'];
            }
        } else {
            $line=$repo->findNetInvoiceLineForInscription($db,$dest,$destination);
            self::check((int)($line['ID']??0)>0&&self::cents($line['TOTAL']??null)===$coverage['destination_line_cents']);
        }
        if ($prior===0) {
            $line=$repo->findNetInvoiceLineForInscription($db,$source,$origin);
            self::check((int)($line['ID']??0)>0);
        }
        self::assertPaidCollectionReadyLocked($db,$manifest,$proof,$coverage,$m);
        ksort($proof,SORT_STRING);
        return ['source_invoice'=>$source,'destination_invoice'=>$dest,'coverage'=>$coverage,'proof'=>$proof];
    }

    /** Verify the exact groups and document evidence captured before
     * independent signing. Full receipt identity is also checked by the
     * existing ownership fingerprint and actual monetary owner. */
    public static function assertPaidCandidate(array $packet,array $a,array $partition):void
    {
        $groups=$packet['receipt_fiscal_groups']??null;
        $candidate=$packet['paid_fiscal_candidate']??null;
        self::check(is_array($groups)&&is_bool($a['requires_invoice_scope']??null));
        if(self::isPartialMulti($a)){
            self::check(is_array($candidate)&&$partition['reserve_parts']===[]
                &&TransitionalCourseChangeEventBinding::digest($a['fiscal_documents'])===TransitionalCourseChangeEventBinding::digest($candidate['fiscal_documents'])
                &&TransitionalCourseChangeEventBinding::digest($a['invoice_scope'])===TransitionalCourseChangeEventBinding::digest($candidate['invoice_scope']));
            foreach($groups as $g)foreach($g['lots'] as $id=>$lot)
                self::check(($partition['parts'][$id]??null)===$lot['cents']&&($partition['roots'][$id]??null)===$id
                    &&($a['invoice_scope']['by_lot'][$id]['source_invoice']??null)===$g['current_invoice_uuid']);
            TransitionalCourseChangeFiscalHandoff::envelope($a);
            return;
        }
        $scope=self::requireReceiptScope($groups,$a['requires_invoice_scope']);
        $lots=$groups[0]['lots']??null;
        $parts=$partition['parts']??null;$reserve=$partition['reserve_parts']??null;$roots=$partition['roots']??null;
        self::check(is_array($lots)&&$lots!==[]&&is_array($parts)&&is_array($reserve)&&is_array($roots)
            &&array_diff_key($parts,$lots)===[]&&array_diff_key($reserve,$lots)===[]
            &&array_diff_key($parts,$roots)===[]&&array_diff_key($roots,$parts)===[]);
        foreach ($lots as $id=>$lot) {
            self::check(is_array($lot)&&is_int($lot['cents']??null)
                &&($parts[$id]??0)+($reserve[$id]??0)===$lot['cents']
                &&(!array_key_exists($id,$parts)||($roots[$id]??null)===$lot['root']));
        }
        if ($scope===null) {
            self::check($candidate===null&&!array_key_exists('invoice_scope_proposal',$a)
                &&!array_key_exists('manual_fiscal_resolution',$a));
            return;
        }
        $manifest=$a['invoice_scope_proposal']['manifest']??null;
        self::check(is_array($manifest)&&is_array($manifest['lots']??null)
            &&array_diff_key($manifest['lots'],$parts)===[]&&array_diff_key($parts,$manifest['lots'])===[]);
        foreach ($manifest['lots'] as $id=>$item) {
            $lot=$lots[$id];
            self::check(is_array($item)&&($item['current_invoice_uuid']??null)===$scope
                &&($item['transfer_cents']??null)===$parts[$id]&&($item['remaining_cents']??null)===$lot['cents']
                &&($item['root_movement_uuid']??null)===$lot['root']&&($item['uuid_payment']??null)===$lot['payment']
                &&($item['original_invoice_uuid']??null)===$lot['original_invoice']
                &&($item['original_line_id']??null)===$lot['original_line']
                &&($item['root_enrollment_id']??null)===$lot['original_enrollment']);
        }
        self::check(is_array($candidate)&&is_array($manifest)
            &&($manifest['source_invoice']??null)===$scope&&($candidate['source_invoice']??null)===$scope
            &&($manifest['destination_invoice']??null)===($candidate['destination_invoice']??null)
            &&self::uuid($candidate['destination_invoice']??null)
            &&($partition['invoice_destination_coverage']??null)===$candidate['coverage']
            &&is_array($candidate['proof']??null)
            &&TransitionalCourseChangeEventBinding::digest(self::envelope($a))===
                TransitionalCourseChangeEventBinding::digest($candidate['proof']));
    }

    /** The fiscal owners UC004/UC005/UC074 have already issued any required
     * documents. Read real locked rows and claims, never issue a second
     * invoice or fabricate a rectification. Returns the actual one-line
     * enrollment allocation anchor, not a monetary movement. */
    public static function assertUnpaidLocked(PDO $db,array $scope,int $destination,array $proof,int $destinationIdpag):array
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='sif_dev');
        $p=self::unpaidEnvelope($scope,$proof);$origin=$scope['origin'];
        self::check($destination>0&&$destination!==$origin&&$destinationIdpag>0&&$destinationIdpag!==($scope['source_idpag']??null));
        [$prior,$increment]=self::unpaidFeeComponents($scope);$fee=$prior+$increment;
        $total=$scope['destination_price_cents'];$course=$total-$fee;
        $invoice=$p['destination_invoice'];$source=$p['source_invoice'];
        $multi=count(self::unpaidOriginalList($scope))>1;
        if ($multi) {
            $facts=self::multiUnpaidSourcesLocked($db,$scope);
            self::check($facts['rectification_ready']&&TransitionalCourseChangeEventBinding::digest($facts['rectification'])===
                TransitionalCourseChangeEventBinding::digest($p['corrections']));
            foreach ($p['corrections'] as $id=>$correction) {
                $amount=$correction['source_total_cents'];
                unset($correction['source_total_cents']);
                $singleScope=array_replace($scope,['source_invoice'=>$id,'source_price_cents'=>$amount,
                    'fiscal_plan'=>'MANUAL_UNPAID_REPLACEMENT']);
                $singleProof=['schema'=>'UC071_UNPAID_FISCAL_RESOLUTION_V1','source_invoice'=>$id,
                    'destination_invoice'=>$invoice,'destination_fee_line_id'=>$p['destination_fee_line_id'],
                    'source_fee_line_id'=>null]+$correction;
                self::assertReplacementLocked($db,$singleProof,['source_invoice'=>$id,'destination_invoice'=>$invoice,
                    'source_enrollment_id'=>$origin,'target_enrollment_id'=>$destination,'amount_cents'=>0],
                    ['invoice_destination_coverage'=>['mode'=>'FULL_OBLIGATION','destination_line_cents'=>$total]],$amount,0,$singleScope);
            }
        }
        // Exact source documents, irrespective of how a legacy relation
        // was encoded. A rectifier may be bound to the source by relation
        // or only by factura_rectificacio; never accept an extra document.
        $docs=$multi?[]:array_column(self::rows($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f
            WHERE EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?)
              OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA
                AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?) LIMIT 3 FOR UPDATE",[$origin,$origin]),'UUID_FACTURA');
        self::check(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation
            WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice])===[]);
        if ($source===null) self::check($docs===[]);
        elseif (!$multi) {
            self::check(in_array($source,$docs,true)&&count($docs)===count(array_unique($docs))
                &&array_diff($docs,[$source,$p['rectification_invoice_uuid']])===[]);
            $m=['source_invoice'=>$source,'destination_invoice'=>$invoice,'source_enrollment_id'=>$origin,
                'target_enrollment_id'=>$destination,'amount_cents'=>0];
            $coverage=['invoice_destination_coverage'=>['mode'=>'FULL_OBLIGATION','destination_line_cents'=>$total]];
            self::assertReplacementLocked($db,$p,$m,$coverage,$scope['source_price_cents'],0,$scope);
            if ($prior>0) self::assertFeeLines(self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
                FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE',[$source]),$origin,
                $scope['source_price_cents']-$prior,$prior,$p['source_fee_line_id']);
            else self::assertOriginalCourseLine(self::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
                FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE',[$source]),$origin,$scope['source_price_cents']);
        }
        $anchor=self::assertCollectibleUnpaidInvoice($db,$invoice,$destination,$course,$fee,$p['destination_fee_line_id']);
        self::check((string)self::one($db,"SELECT IDPAG FROM fact_rels WHERE UUID_FACTURA=?
            AND RELATION_TYPE='ORIGIN' FOR UPDATE",[$invoice])['IDPAG']===(string)$destinationIdpag);
        // Reuse existing UC069 fiscal acceptance from actual issuance.
        // This is a read of the operator's previous fiscal confirmation,
        // never a new consent field, a synthesized audit or a UC004 bypass.
        $profile=self::one($db,"SELECT SNAPSHOT_HASH,BILLING_SNAPSHOT_JSON FROM billing_profile_history
            WHERE SUBJECT_TYPE='FACTURA' AND SUBJECT_ID=? AND VERSION_NO=1 FOR UPDATE",[$invoice]);
        self::check(self::sha($profile['SNAPSHOT_HASH']??null));
        (new InvoiceBeforePaymentFiscalConfirmationRepository())->assertRecorded($db,
            ['ok'=>true,'uuid_factura'=>$invoice],$profile['SNAPSHOT_HASH']);
        $snapshot=self::json($profile['BILLING_SNAPSHOT_JSON']);
        $recipient=self::one($db,'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::check(self::nif($snapshot['billing']['nif']??null)===self::nif($recipient['BILLING_NIF_CIF']??null));
        return ['invoice_uuid'=>$invoice,'course_price_cents'=>$course,'fee_prior_cents'=>$prior,
            'fee_increment_cents'=>$increment,'total_cents'=>$total,
            'course_line_id'=>$anchor,'fee_line_id'=>$p['destination_fee_line_id']];
    }

    private static function exclusive(array $relations,int $id):bool
    {
        return count($relations)===1&&($relations[0]['SOURCE_TYPE']??null)==='INSCRIPCIO'
            &&(string)($relations[0]['SOURCE_ID']??'')===(string)$id
            &&($relations[0]['RELATION_TYPE']??null)==='ORIGIN';
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        self::check($q!==false&&$q->execute($args));
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::check(count($rows)<=256);
        return $rows;
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $rows=self::rows($db,$sql,$args);
        self::check(count($rows)===1);
        return $rows[0];
    }

    /** Under the existing owner's SIF transaction. No commits. Use this
     * for NEW only: a later legitimate payment/rectification must not
     * retroactively invalidate the immutable event on recovery. */
    public static function assertLocked(PDO $db,array $a,array $partition,int $originalPrice):void
    {
        $p=self::envelope($a);
        if(self::isPartialMulti($a)){
            $scope=self::partialMultiIdentity($a)+['fiscal_plan'=>$a['fiscal_plan'],
                'origin'=>$a['origin'],'source_idpag'=>$a['baseline'][$a['origin']]['idpag'],'paid_cents'=>$a['amounts']['paid'],
                'source_price_cents'=>$originalPrice,'destination_price_cents'=>$a['amounts']['price']+$a['amounts']['fee'],
                'fee_prior_cents'=>0,'fee_increment_cents'=>$a['amounts']['fee']];
            $wait=null;$physical=null;
            $actual=self::discoverPartialMultiLocked($db,$scope,$a['amounts'],$a['destination'],$a['baseline'][$a['destination']]['idpag'],$wait,$physical);
            self::check($actual!==null&&is_array($physical)&&($partition['reserve_parts']??null)===[]
                &&array_diff_key($physical,$partition['parts'])===[]&&array_diff_key($partition['parts'],$physical)===[]);
            foreach($physical as $lot=>$entry)self::check($partition['parts'][$lot]===$entry['cents']&&($partition['roots'][$lot]??null)===$lot);
            foreach(['fiscal_documents','invoice_scope'] as $name)
                self::check(TransitionalCourseChangeEventBinding::digest($a[$name])===TransitionalCourseChangeEventBinding::digest($actual[$name]));
            return;
        }
        if ($p===null) return;
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION);
        $m=$a['invoice_scope_proposal']['manifest'];
        self::assertReplacementLocked($db,$p,$m,$partition,$originalPrice,$a['amounts']['paid']??null,null,
            [$a['baseline'][$a['origin']]['idpag'],$a['baseline'][$a['destination']]['idpag']]);
        self::assertFeePairLocked($db,$a,$originalPrice);
        self::assertPaidCollectionReadyLocked($db,$m,$p,$partition['invoice_destination_coverage'],$a['amounts']);
    }

    /** New single-invoice replacements must follow the actual fiscal order
     * and retain the original and new WEB payment anchors. No new fiscal
     * event is produced; these are read-side checks on committed documents. */
    public static function assertPaidFiscalIdentity(array $m,array $proof,array $source,array $rect,array $destination,
        array $sourceRelations,array $destinationRelations,int $sourceIdpag,int $destinationIdpag):void
    {
        self::check($sourceIdpag>0&&$destinationIdpag>0&&$sourceIdpag!==$destinationIdpag);
        self::exactInvoice($source,$m['source_invoice'],['RECTIFIED']);
        self::exactInvoice($rect,$proof['rectification_invoice_uuid'],['ISSUED']);
        self::exactInvoice($destination,$m['destination_invoice'],['ISSUED']);
        self::check(count(array_unique([$m['source_invoice'],$proof['rectification_invoice_uuid'],$m['destination_invoice']]))===3
            &&(int)$source['ISSUE_ORDER']<(int)$rect['ISSUE_ORDER']&&(int)$rect['ISSUE_ORDER']<(int)$destination['ISSUE_ORDER']);
        self::assertPaidRelation($sourceRelations,$m['source_enrollment_id'],$sourceIdpag);
        self::assertPaidRelation($destinationRelations,$m['target_enrollment_id'],$destinationIdpag);
    }

    private static function assertPaidRelation(array $rows,int $enrollment,int $idpag):void
    {
        self::check($idpag>0&&self::exclusive($rows,$enrollment)
            &&(string)($rows[0]['IDPAG']??'')===(string)$idpag);
    }

    /** Unlike a receipt-only F1, a prior-issued full obligation with a
     * remaining payment must already have the actual UC004 and UC069
     * evidence that PAY will need. Check before signing and again before
     * transferring; never manufacture a collection claim or confirmation. */
    private static function assertPaidCollectionReadyLocked(PDO $db,array $m,array $proof,array $coverage,array $amounts):void
    {
        $price=$amounts['price'];$fee=$amounts['fee'];$paid=$amounts['paid'];
        $amounts['destination_paid']=min($price+$fee,$paid);
        $amounts['reserved_at_origin']=$paid-$amounts['destination_paid'];
        $invoice=self::fiscalInvoiceLocked($db,$m['destination_invoice']);
        self::check($m['amount_cents']===$amounts['destination_paid']
            &&$coverage===self::paidCoverage($amounts,$invoice['EMESA_ABANS_COBRAMENT'],self::cents($invoice['TOTAL'])));
        if ($coverage['mode']==='FULL_OBLIGATION'&&$amounts['due']>0) {
            self::assertCollectibleUnpaidInvoice($db,$m['destination_invoice'],$m['target_enrollment_id'],
                $price,$fee,$proof['destination_fee_line_id']??null);
            self::assertPriorIssueConfirmation($db,$m['destination_invoice']);
        }
    }

    private static function fiscalInvoiceLocked(PDO $db,string $id):array
    {
        return self::one($db,'SELECT f.UUID_FACTURA,f.ESTAT_FACTURA,f.NUM_VISIBLE,f.DATA_EMISSIO,f.TOTAL,f.TIPUS_SERIE,
            f.TIPUS_FACTURA,f.BILLING_NIF_CIF,f.EMESA_ABANS_COBRAMENT,
            (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr WHERE fr.UUID_FACTURA=f.UUID_FACTURA) AS ISSUE_ORDER
            FROM factura f WHERE f.UUID_FACTURA=? FOR UPDATE',[$id]);
    }

    private static function assertReplacementLocked(PDO $db,array $p,array $m,array $partition,
        int $originalPrice,mixed $paid,?array $unpaidScope,?array $paidIdentity=null):void
    {
        $ids=[$m['source_invoice'],$m['destination_invoice'],$p['rectification_invoice_uuid']];
        sort($ids,SORT_STRING);$invoices=[];
        foreach ($ids as $id) $invoices[$id]=self::fiscalInvoiceLocked($db,$id);
        $source=$m['source_invoice'];$dest=$m['destination_invoice'];$rect=$p['rectification_invoice_uuid'];
        $relations=static fn(string $id):array=>self::rows($db,
            'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$id]);
        $corrected=static fn(string $id):array=>array_column(self::rows($db,
            'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$id]),
            'UUID_FACTURA_RECTIFICATIVA');
        $sources=array_column(self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE',[$rect]),'UUID_FACTURA_RECTIFICADA');
        $audit=static fn(string $id):array=>self::one($db,
            'SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,SOURCE_ENVIRONMENT,REASON_CODE,CORRELATION_ID,CHANGESET_JSON
            FROM sif_audit_event WHERE UUID_EVENT=? FOR UPDATE',[$id]);
        $op=self::one($db,'SELECT UUID_OPERATIONAL_EVENT,OPERATION_TYPE,UUID_FACTURA,REASON_CODE,STATUS,CORRELATION_ID,AFTER_SNAPSHOT_JSON
            FROM operational_event WHERE UUID_OPERATIONAL_EVENT=? FOR UPDATE',[$p['rectification_operational_event_uuid']]);
        $allocations=self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$dest]);
        $classification=$audit($p['classification_event_uuid']);
        $documents=[$invoices[$source],$invoices[$rect],$invoices[$dest],$relations($source),$relations($dest),
            $corrected($source),$sources,$corrected($dest),$classification,$audit($p['rectification_audit_event_uuid']),$op,$allocations];
        if ($unpaidScope===null) {
            self::check($paidIdentity!==null);
            self::verifyReplacement($p,$m,$partition,$originalPrice,$paid,false,...$documents);
            self::assertPaidFiscalIdentity($m,$p,$documents[0],$documents[1],$documents[2],$documents[3],$documents[4],
                $paidIdentity[0],$paidIdentity[1]);
        } else {
            self::verifyUnpaidReplacement($unpaidScope,$p,$m['target_enrollment_id'],...$documents);
            // No allocation on the old invoice or rectifier either, not even
            // an apparently offsetting receipt. A true zero is not a debit.
            self::check(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation
                WHERE UUID_FACTURA IN (?,?) LIMIT 1 FOR UPDATE',[$source,$rect])===[]);
        }
        // Use the canonical UC074 source fingerprint reader, not another
        // locally invented invoice identity. The issued source must still
        // be identical to what UC005 actually corrected.
        $repo=new ManualPaymentInvoiceRepository();
        $invoice=$repo->findByUuid($db,$source,true);
        $record=$repo->findLatestFiscalRecordByUuid($db,$source,true);
        self::check($invoice!==null&&$record!==null);
        $expected=self::json($classification['CHANGESET_JSON'])['source_fingerprint'];
        self::check(hash_equals($expected,(new FiscalCorrectionSourceFingerprint())->calculate($invoice,$record)));
        // A rectifier already cancelled/rectified or a replacement which is
        // itself a correction is not a valid new target.
        self::check($corrected($rect)===[]&&self::rows($db,
            'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE',[$dest])===[]);
    }
}
