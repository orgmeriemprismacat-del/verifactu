<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** FAC044 admission of a persisted, independently verified direct request.
 * Does not authorize a refund, infer an excess, or infer a duplicate from two
 * payments. The originating business owner must establish those facts first.
 */
final class PendingRefundDirectRequest
{
    private static function requireValid(bool $ok):void
    {
        if (!$ok) throw new \DomainException('Direct refund request requires verified origin');
    }

    private static function uuid(mixed $id):bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)===1;
    }

    /** One stable origin across all FAC044 receivers. Not an authorization. */
    public static function originKey(int $enrollment,string $payment):string
    {
        self::requireValid($enrollment>0 && $enrollment<=2147483647 && self::uuid($payment));
        return 'DIRECT_REFUND:'.$enrollment.':'.$payment;
    }

    /** Normalize only the owner's persisted request, never HTTP fields.
     * One canonical case per direct receipt/enrollment: a different event or
     * amount for that receipt needs explicit resolution of the original case,
     * not a second reservation even when the previous case is closed.
     */
    public static function normalize(array $a,int $enrollment,string $payment,string $actor):array
    {
        $type=$a['kind']??null;
        $intent=$a['intent']??null;
        $event=$a['request_id']??null;
        $invoice=$a['uuid_factura']??null;
        $line=$a['line_id']??null;
        $other=$a['duplicate_of']??null;
        $requested=$a['requested_cents']??null;
        $eligible=$a['eligible_cents']??null;
        self::requireValid($enrollment>0 && $enrollment<=2147483647 && self::uuid($payment)
            && trim($actor)!=='' && ($a['request_verified']??null)===true
            && ($a['enrollment_id']??null)===$enrollment && ($a['uuid_payment']??null)===$payment
            && ($a['actor_id']??null)===$actor && self::uuid($a['case_id']??null)
            && self::uuid($event) && self::uuid($invoice) && is_int($line) && $line>0
            && is_int($requested) && is_int($eligible) && $requested>0 && $requested<=$eligible
            && $eligible<=999999999999 && in_array($type,['EXCESS','DUPLICATE','PRICE_REDUCTION'],true)
            && in_array($intent,['RETURN_REQUESTED','DECIDE_LATER'],true)
            && ($type!=='DUPLICATE' ? $other===null : (self::uuid($other) && $other!==$payment))
            && ($type==='PRICE_REDUCTION' ? is_string($a['reduction_ref']??null)
                && preg_match('/^uc090-reduction-v1:[a-f0-9]{64}$/D',$a['reduction_ref'])===1
                : !array_key_exists('reduction_ref',$a))
            && is_array($a['display']??null) && is_string($a['display']['reason']??null)
            && trim($a['display']['reason'])!=='' && !empty($a['display']['charges'])
            && is_array($a['lots']??null)
            && is_array($a['grants']??null) && array_is_list($a['grants']));
        $lots=[];$total=0;
        foreach ($a['lots'] as $lot=>$part) {
            self::requireValid(self::uuid($lot) && is_array($part)
                && ($part['enrollment_id']??null)===$enrollment && is_int($part['cents']??null)
                && $part['cents']>0 && $part['cents']<=$requested-$total);
            $total+=$part['cents'];
            $lots[$lot]=['enrollment_id'=>$enrollment,'cents'=>$part['cents']];
        }
        self::requireValid($total===$requested);
        ksort($lots,SORT_STRING);
        $grants=[];
        foreach ($a['grants'] as $grant) {
            $id=$grant['actor_id']??null;
            self::requireValid(is_array($grant) && is_string($id) && trim($id)!=='' && !isset($grants[$id])
                && is_bool($grant['manage']??null) && is_bool($grant['decide']??null)
                && ($grant['manage']||$grant['decide']));
            $grants[$id]=['actor_id'=>$id,'manage'=>$grant['manage'],'decide'=>$grant['decide']];
        }
        self::requireValid(($grants[$actor]['manage']??false)===true);
        ksort($grants,SORT_STRING);
        $display=$a['display'];
        $display['origin']=match($type) {'EXCESS'=>'Excés','DUPLICATE'=>'Pagament duplicat','PRICE_REDUCTION'=>'Reducció de preu'};
        unset($display['kept_at_origin_cents'],$display['destination_enrollment_id'],$display['net_coverage_cents']);
        // Exact durable input, including grants, independent request and both
        // physical receipts if duplicate. Not derived from display/beneficiary.
        $evidence=['schema'=>'FAC044_DIRECT_REQUEST_V1','request_id'=>$event,'kind'=>$type,'intent'=>$intent,
            'case_id'=>$a['case_id'],'enrollment_id'=>$enrollment,'uuid_payment'=>$payment,
            'uuid_factura'=>$invoice,'line_id'=>$line,'duplicate_of'=>$other,
            'eligible_cents'=>$eligible,'requested_cents'=>$requested];
        if ($type==='PRICE_REDUCTION') $evidence['reduction_ref']=$a['reduction_ref'];
        if(isset($a['original_tpv_scope'])){
            $scope=$a['original_tpv_scope'];
            self::requireValid(is_array($scope)&&($scope['schema']??null)===Fac044OriginalTpvReturn::SCHEMA
                &&($scope['uuid_payment']??null)===$payment&&($scope['enrollment_id']??null)===$enrollment
                &&($scope['uuid_factura']??null)===$invoice&&($scope['line_id']??null)===$line
                &&is_array($scope['lots']??null)&&array_diff(array_keys($lots),$scope['lots'])===[]);
            $evidence['original_tpv_scope']=$scope;
        }
        return ['origin_key'=>self::originKey($enrollment,$payment),'case_id'=>$a['case_id'],
            'display'=>$display,'lots'=>$lots,'grants'=>array_values($grants),'evidence'=>$evidence];
    }

    /** The shared receipt repository returns ALL original allocation roots,
     * including spent lots. Checking only current residuals would miss an
     * existing closed case. The verified direct receipt must belong wholly
     * to the enrollment; more complex ownership stays in review.
     */
    public static function originalLotIds(array $request,array $rows):array
    {
        $e=$request['evidence'];
        self::requireValid($rows!==[] && count($rows)<=200);
        $seen=[];
        foreach ($rows as $row) {
            $lot=$row['UUID_MOVEMENT']??null;
            self::requireValid(self::uuid($lot) && !isset($seen[$lot])
                && ($row['UUID_PAYMENT']??null)===$e['uuid_payment']
                && (string)($row['ID_INSC_DESTI']??'')===(string)$e['enrollment_id']
                && ($row['MOVEMENT_TYPE']??null)==='EXTERNAL_ALLOCATION'
                && ($row['CURRENCY']??null)==='EUR');
            $seen[$lot]=true;
        }
        self::requireValid(array_diff_key($request['lots'],$seen)===[]);
        $ids=array_keys($seen);
        sort($ids,SORT_STRING);
        return $ids;
    }

    /** Verify exact untransferred CHARGE lots against the locked #2182
     * snapshot. A duplicate additionally needs the other confirmed receipt
     * independently attributed to this same invoice line by the shared reader.
     * Same invoice line does not itself establish a duplicate obligation.
     */
    public static function assertSources(array $request,array $snapshot,array $inventory,?array $originalTpv=null):void
    {
        $e=$request['evidence'];
        $roots=$snapshot['receipt_attributions_by_lot']??null;
        self::requireValid(is_array($roots) && ($snapshot['receipts_verified']??null)===true
            && (($snapshot['owner_verified']??null)===true
                ||($originalTpv!==null && ($e['original_tpv_scope']??null)===$originalTpv && Fac044OriginalTpvReturn::matches($snapshot,$originalTpv))));
        foreach ($request['lots'] as $lot=>$part) {
            $root=$roots[$lot]??[];
            self::requireValid(($root['uuid_payment']??null)===$e['uuid_payment']
                && ($root['uuid_factura']??null)===$e['uuid_factura']
                && ($root['current_invoice_uuid']??null)===$e['uuid_factura']
                && ($root['root_movement_uuid']??null)===$lot
                && ($root['root_enrollment_id']??null)===$e['enrollment_id']
                && ($root['line_id']??null)===$e['line_id'] && !isset($root['incoming_transfer_uuid']) && !isset($root['compensation_receipt_uuid'])
                && is_int($root['remaining_cents']??null) && $root['remaining_cents']>=$part['cents']);
        }
        if ($e['kind']==='DUPLICATE') {
            $other=0;
            $seen=[];
            foreach ($inventory as $invoice) {
                if (($invoice['uuid_factura']??null)!==$e['uuid_factura']
                    || ($invoice['status']??null)!=='ATTRIBUTED_CHARGE') continue;
                foreach ($invoice['receipt_roots']??[] as $root) {
                    if (($root['uuid_payment']??null)!==$e['duplicate_of']) continue;
                    $lot=$root['root_movement_uuid']??null;
                    $cents=$root['original_cents']??null;
                    self::requireValid(self::uuid($lot) && !isset($seen[$lot])
                        && ($root['uuid_factura']??null)===$e['uuid_factura']
                        && ($root['root_enrollment_id']??null)===$e['enrollment_id']
                        && ($root['line_id']??null)===$e['line_id']
                        && is_int($cents) && $cents>0 && $cents<=999999999999-$other);
                    $seen[$lot]=true;
                    $other+=$cents;
                }
            }
            self::requireValid($other>=$e['requested_cents']);
        }
    }
}
