<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Existing USOC financing case is the authority for the two distinct
 * quotas. A generic E:<line> is never an entity financing quota. */
final class Uc004MultilineUsocQuota
{
    /** Freeze the actual approved student/entity split before any UC004
     * receipt. The free fiscal lines never enter the financed student's quota. */
    public static function approvedProof(array $account,int $id,array $snapshot):array
    {
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        $i=$snapshot['inscription'];$u=$snapshot['usoc'];$t=$account['targets']['M:'.$id]??null;
        $amount=Uc004MultilineEconomicPlan::cents($u['student_amount']);
        $ctx=$account['context'];
        if(!$t||(int)$i['ID']!==$id||(int)$i['IDPAG']!==$t['idpag']
            ||$amount!==1000||$t['gross']!==$amount||$t['total']!==$amount
            ||strtoupper(trim($i['DNI']))!==strtoupper(trim($account['billing']['nif']))
            ||(int)$i['ANY']!==(int)$ctx['course_year']||(int)$i['MES']!==(int)$ctx['course_month']
            ||strtoupper($i['CURS'])!==strtoupper($ctx['course_code']))
            throw SifException::conflict('UC004 USOC quote does not match the signed student quota and identity');
        return ['id'=>$id,'idpag'=>$t['idpag'],'year'=>(int)$i['ANY'],'month'=>(int)$i['MES'],
            'course'=>strtoupper($i['CURS']),'quote'=>$u];
    }

    private static function binding(PDO $db,array $account,int $id):?array
    {
        $r=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,SNAPSHOT_HASH,QUOTE_HASH,QUOTE_JSON FROM uc004_multiline_usoc_binding WHERE ID_INSC=? FOR UPDATE',[$id]);
        if($r===null)return null;
        $proof=json_decode($r['QUOTE_JSON'],true,32,JSON_THROW_ON_ERROR);
        // MySQL JSON may reorder keys. Hash canonical JSON, not its storage representation.
        if($r['UUID_FACTURA']!==$account['uuid']||!hash_equals($r['SNAPSHOT_HASH'],$account['hash'])
            ||!hash_equals($r['QUOTE_HASH'],(new PayloadIdempotencyValidator())->calculateHash($proof))
            ||($proof['id']??null)!==$id||($proof['idpag']??null)!==($account['targets']['M:'.$id]['idpag']??null))
            throw SifException::conflict('UC004 USOC immutable financing binding changed');
        return $proof;
    }

    /** An approved WEB binding, not merely a 10 EUR payment, authorizes this
     * independent student card leg. The fiscal recipient cannot be changed. */
    public static function assertCardBinding(PDO $db,array $account,int $id,array $snapshot):array
    {
        $proof=self::approvedProof($account,$id,$snapshot);
        $binding=self::binding($db,$account,$id);
        $hash=new PayloadIdempotencyValidator();
        if($binding===null||!hash_equals($hash->calculateHash($proof),$hash->calculateHash($binding))
            ||($snapshot['payment']['before_payment_invoice_uuid']??null)!==$account['uuid']
            ||($snapshot['payment']['uc004_student_collection']??null)!=='V7'
            ||\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($snapshot['confirmed_billing'])
                !==\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($account['billing']))
            throw SifException::conflict('UC004 USOC card authorization differs from approved fiscal quota');
        return $binding;
    }

    public static function assertOrdinary(PDO $db,array $account,int $id):void
    {
        if(self::binding($db,$account,$id)!==null)
            throw SifException::conflict('UC004 funded student requires its USOC receipt owner');
    }

    /** A sibling funded member does not authorize or block the current
     * unrelated receipt. Validate its immutable binding without consuming it. */
    public static function siblingBinding(PDO $db,array $account,int $id):?array
    {
        $proof=self::binding($db,$account,$id);
        if($proof!==null&&($account['targets']['M:'.$id]['total']??null)!==Uc004MultilineEconomicPlan::cents($proof['quote']['student_amount']??null))
            throw SifException::conflict('UC004 sibling financing quota changed');
        return $proof;
    }

    /** Only the student's own approved monetary credit may satisfy the
     * frozen student quota. Never send the entity quota through this route. */
    public static function assertCompensation(PDO $db,array $account,int $id,array $credit,array $proof):void
    {
        $binding=self::binding($db,$account,$id);
        if($binding===null)return;
        $t=$account['targets']['M:'.$id];
        $norm=static fn($v)=>strtoupper((string)preg_replace('/[\s.\-]/u','',(string)$v));
        if($credit['HOLDER_TYPE']!=='PERSON'||empty($credit['HOLDER_NIF_CIF'])
            ||$norm($credit['HOLDER_NIF_CIF'])!==$norm($account['billing']['nif'])
            ||$t['total']!==Uc004MultilineEconomicPlan::cents($binding['quote']['student_amount'])
            ||$account['state']['balances']['M:'.$id]['total']!==$t['total']
            ||Uc004MultilineCreditOwner::approvedCreditOwner($db,$credit,$proof['original_receipts'])===null)
            throw SifException::conflict('UC004 USOC compensation requires approved student credit and unchanged quota');
    }

    /** At this point the account journal and the physical fund lots were
     * verified. Re-check the approved credit provenance on recovery too. */
    private static function qualifyingReceipt(PDO $db,array $account,int $id):?string
    {
        $key='M:'.$id;$receipt=null;
        foreach($account['events'] as $event){
            if(!isset($event['allocations'][$key]))continue;
            if($event['kind']==='CHARGE')$receipt=$event['uuid'];
            elseif($event['kind']==='COMPENSATION'){
                $credit=InvoicePaymentLinkService::one($db,'SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$event['credit_uuid']]);
                if(!$credit)throw SifException::conflict('UC004 USOC compensation credit disappeared');
                $proof=RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$credit);
                self::assertCompensation($db,$account,$id,$credit,$proof);
                $receipt=$event['uuid'];
            }
        }
        return $receipt;
    }

    public static function verify(PDO $sif,PDO $web,array $account,int $id,bool $allowCreate):array
    {
        if(!$sif->inTransaction())throw SifException::conflict('UC004 USOC binding needs FLOW transaction');
        $binding=self::binding($sif,$account,$id);$target=$account['targets']['M:'.$id];
        $changed=$account['state']['balances']['M:'.$id]['total']!==$target['total'];
        // After a correction the live payable is no longer the original
        // approved 10 EUR. Projection may only replay the frozen binding;
        // new collection must requalify at the specialist owner.
        if($changed){
            if($allowCreate&&$binding!==null)return $binding;
            throw SifException::conflict('UC004 corrected USOC quota requires renewed financial authorization');
        }
        $snapshot=(new \Prisma\Sif\Repository\LegacyUsocSnapshotRepository())->loadApprovedStudent($web,$target['idpag'],$id);
        $proof=self::approvedProof($account,$id,$snapshot);$hash=(new PayloadIdempotencyValidator())->calculateHash($proof);
        if($binding!==null){
            if(!hash_equals($hash,(new PayloadIdempotencyValidator())->calculateHash($binding)))
                throw SifException::conflict('UC004 approved USOC terms changed');
            return $binding;
        }
        if(!$allowCreate||$account['events']!==[])throw SifException::conflict('UC004 initial funded quote must be bound before collection');
        $sif->prepare('INSERT INTO uc004_multiline_usoc_binding (ID_INSC,IDPAG,UUID_FACTURA,SNAPSHOT_HASH,QUOTE_HASH,QUOTE_JSON) VALUES (?,?,?,?,?,?)')
            ->execute([$id,$target['idpag'],$account['uuid'],$account['hash'],$hash,json_encode($proof,JSON_THROW_ON_ERROR)]);
        return $proof;
    }

    /** Create the normal specialist case only once the real student quota
     * is fully collected. The entity invoice stays in its own existing owner. */
    public static function reconcileApproved(PDO $db,array $account,array $proof):void
    {
        $id=$proof['id'];$idpag=$proof['idpag'];$key='M:'.$id;$quote=$proof['quote'];
        $cases=new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new \Prisma\Sif\Domain\UuidGenerator());
        $existing=$cases->findByInscriptionAndIdpag($db,$id,$idpag,true);
        $quota=['UUID_STUDENT_INVOICE'=>$account['uuid'],'ID_INSC'=>$id,'IDPAG'=>$idpag,
            'STUDENT_AMOUNT'=>$quote['student_amount'],'ENTITY_AMOUNT'=>$quote['entity_amount']];
        $state=self::state($account,$quota);
        if($existing!==null){
            $cases->requireForEntityInvoice($db,$id,$idpag,$account['uuid'],$quote['student_amount'],$quote['entity_amount']);
            (new UsocCaseReconciler($cases))->reconcile($db,$id,$idpag);
        }elseif($state['unchanged']&&$state['status']==='PAID'){
            $receipt=self::qualifyingReceipt($db,$account,$id);
            if($receipt===null)throw SifException::conflict('UC004 funded quota lacks real collected receipt');
            $cases->recordStudentInvoice($db,$id,$idpag,$account['uuid'],$quote['student_amount'],$quote['entity_amount'],$receipt);
        }
    }

    /** Null for the historic dedicated student invoice. For V7 calculate only
     * the paid/refunded part of the one identified student, never the header. */
    public static function student(PDO $db,array $case):?array
    {
        $uuid=$case['UUID_STUDENT_INVOICE']??null;
        if(!is_string($uuid)||$uuid==='')throw SifException::conflict('USOC student financing invoice unavailable');
        if(Journal::discover($db,$uuid)===null)return null;
        $account=Journal::snapshot($db,$uuid);
        $proof=self::binding($db,$account,(int)($case['ID_INSC']??0));
        if($proof===null||Uc004MultilineEconomicPlan::cents($proof['quote']['student_amount']??null)!==Uc004MultilineEconomicPlan::cents($case['STUDENT_AMOUNT']??null)
            ||Uc004MultilineEconomicPlan::cents($proof['quote']['entity_amount']??null)!==Uc004MultilineEconomicPlan::cents($case['ENTITY_AMOUNT']??null))
            throw SifException::conflict('UC004 financing case does not match approved quota binding');
        return self::state($account,$case);
    }

    /** Pure boundary also used by the customer account and withdrawal readers. */
    public static function state(array $a,array $case):array
    {
        $id=(int)($case['ID_INSC']??0);$idpag=(int)($case['IDPAG']??0);$target='M:'.$id;
        $total=Uc004MultilineEconomicPlan::cents($case['STUDENT_AMOUNT']??null);
        $entity=Uc004MultilineEconomicPlan::cents($case['ENTITY_AMOUNT']??null);
        if($id<=0||$idpag<=0||$total<=0||$entity<=0||$a['uuid']!==($case['UUID_STUDENT_INVOICE']??null)
            ||$a['uuid']===($case['UUID_ENTITY_INVOICE']??null)||($a['targets'][$target]['idpag']??null)!==$idpag
            ||($a['targets'][$target]['total']??null)!==$total)
            throw SifException::conflict('UC004 USOC case does not bind the exact student quota');
        $charged=0;$returned=0;
        foreach($a['state']['roots'] as $slices){
            $charged+=$slices[$target]['charged']??0;
            $returned+=$slices[$target]['returned']??0;
        }
        $paid=$a['state']['paid'][$target];
        if($charged-$returned!==$paid||$paid<0||$paid>$total)
            throw SifException::conflict('UC004 USOC student quota receipts do not reconcile');
        return ['total'=>GroupedUc004Coverage::money($total),'paid_cents'=>$paid,
            // A reduced quota cannot authorize a fresh entity F1 for the
            // original contract. Keep existing entity authorization separate.
            'unchanged'=>$a['state']['balances'][$target]['total']===$total,
            'status'=>(new PaymentStatusCalculator())->calculate(GroupedUc004Coverage::money($total),
                GroupedUc004Coverage::money($charged),GroupedUc004Coverage::money($returned))];
    }
}
