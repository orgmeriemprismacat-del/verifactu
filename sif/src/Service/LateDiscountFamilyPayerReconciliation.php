<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 family-wide cash conservation against confirmed UC005 corrections.
 * A verified receipt payer is not an authenticated consenting customer, and
 * the numeric candidate is not a licence to create credit or refund money.
 */
final class LateDiscountFamilyPayerReconciliation
{
    public function inspect(\PDO $db,string $case,array $intake,array $sealed):array
    {
        LateDiscountFamilyData::transaction($db);
        $plan=$sealed['plan']??null;
        if(!is_array($plan)||($plan['intake_request_id']??null)!==($intake['request_id']??null)
            || ($plan['id_insc']??null)!==($intake['id_insc']??null)) {
            throw new \DomainException('UC090 family cash review has no approved fiscal allocation.');
        }
        $unbilledBefore=LateDiscountFamilyData::integer($plan['unbilled_before_cents']??null);
        $unbilledReduction=LateDiscountFamilyData::integer($plan['unbilled_reduction_cents']??null);
        if ($unbilledReduction>$unbilledBefore) {
            throw new \DomainException('UC090 unbilled debt cannot become fictitious cash.');
        }
        $unbilledDebt=$unbilledBefore-$unbilledReduction;
        $ack=new LateDiscountFamilyFiscalAckReader();
        $fiscalProofs=[];
        foreach($plan['invoices'] as $uuid=>$invoice){
            if($invoice['fiscal_reduction_cents']<1)continue;
            $state=$ack->inspect($db,$case,$uuid,$sealed);
            if(($state['status']??null)!=='FISCAL_CORRECTION_RECORDED'
                || ($state['fiscal_effect_cents']??null)!==-$invoice['fiscal_reduction_cents']) {
                throw new \DomainException('UC090 family is only partly rectified; no payer choice may open.');
            }
            $fiscalProofs[$uuid]=$state['fiscal_proof_hash'];
        }
        $expected=[];
        foreach($plan['invoices'] as $uuid=>$invoice) {
            foreach($invoice['lines'] as $line) {
                $ref=$uuid.':'.$line['invoice_line_id'];
                if(isset($expected[$ref]))throw new \DomainException('UC090 family fiscal money line duplicated.');
                $expected[$ref]=[
                    'line_ref'=>$ref,
                    'id_insc'=>$intake['id_insc'],
                    'invoice_uuid'=>$uuid,
                    'net_before_cents'=>$line['before_cents'],
                    'net_after_cents'=>$line['after_cents'],
                ];
            }
        }
        ksort($expected,SORT_STRING);
        if($expected===[])throw new \DomainException('UC090 family funds have no fiscal line scope.');
        $rows=LateDiscountFamilyData::rows($db,
            'SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,'
            .'MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT,CURRENCY,'
            .'REVERSES_UUID_MOVEMENT FROM enrollment_fund_movement '
            .'WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=? ORDER BY ID LIMIT 301 FOR UPDATE',
            [$intake['id_insc'],$intake['id_insc']]);
        $lots=[];$seen=[];$provenance=[];$payerProofs=[];
        foreach($rows as $row) {
            $movement=LateDiscountFamilyData::uuid($row['UUID_MOVEMENT']??null);
            if(isset($seen[$movement])||($row['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
                || ($row['CURRENCY']??null)!=='EUR'
                || $row['REVERSES_UUID_MOVEMENT']!==null
                || (string)($row['ID_INSC_DESTI']??'')!==(string)$intake['id_insc']
                || $row['ID_INSC_ORIGEN']!==null) {
                // Historical REFUND/CREDIT/TRANSFER/REVERSAL and unverified
                // provenance must be reviewed before another refund/credit.
                throw new \DomainException('UC090 family funds contain a historic or ambiguous exit.');
            }
            $seen[$movement]=true;
            $uuid=LateDiscountFamilyData::uuid($row['UUID_FACTURA']??null);
            $id=LateDiscountFamilyData::id($row['ID_FACTURA_LINIA']??null);
            $key=$uuid.':'.$id;
            if(!isset($expected[$key])) {
                throw new \DomainException('UC090 cash lot belongs to another fiscal invoice or participant.');
            }
            $payment=LateDiscountFamilyData::uuid($row['UUID_PAYMENT']??null);
            $amount=LateDiscountFamilyData::cents($row['IMPORT']??null);
            if($amount<1)throw new \DomainException('UC090 external cash lot must be positive.');
            if(!isset($payerProofs[$payment])){
                $owner=(new LateDiscountVerifiedReceiptPayerReader())
                    ->inspect($db,$payment,$intake['id_insc']);
                if(($owner['status']??null)!=='RECEIPT_PAYER_PROVIDER_OR_ACCOUNTING_VERIFIED'
                    || ($owner['bank_payer_verified']??null)!==true
                    || ($owner['fund_owner_for_inscription_verified']??null)!==true
                    || ($owner['payer_consent_verified']??null)!==false
                    || !is_string($owner['payer_party_key']??null)) {
                    throw new \DomainException('UC090 cash lot has no independent verified bank/accounting owner.');
                }
                $payerProofs[$payment]=$owner;
            }
            $lots[]=[
                'uuid_movement'=>$movement,'uuid_payment'=>$payment,
                'line_ref'=>$key,'payer_party_key'=>$payerProofs[$payment]['payer_party_key'],
                'paid_cents'=>$amount,'reversed_cents'=>0,
                'refunded_cents'=>0,'credited_cents'=>0,
            ];
        }
        if($lots===[]||count($lots)>300) {
            // For a fully unpaid contract, a reduction only lowers the debt
            // and cannot create a payer surplus. It needs no payment choice.
            if($rows!==[])throw new \DomainException('UC090 payer source is unbounded.');
        }
        // A provenance consumer can reference a source in another enrollment.
        // Its own movement will not be returned by the simple ID_INSC query;
        // recheck both directions before accepting any available cash.
        $ids=array_keys($seen);
        if($ids!==[]){
            $bind=implode(',',array_fill(0,count($ids),'?'));
            $consumed=LateDiscountFamilyData::rows($db,
                'SELECT ID FROM enrollment_fund_movement_provenance '
                .'WHERE UUID_MOVEMENT IN ('.$bind.') OR UUID_SOURCE_MOVEMENT IN ('.$bind.') '
                .'ORDER BY ID LIMIT 301 FOR UPDATE',array_merge($ids,$ids));
            if($consumed!==[]) {
                throw new \DomainException('UC090 cash source has historical consumption outside the family.');
            }
        }
        $sumReduction=0;
        foreach($expected as $line){
            $sumReduction+=$line['net_before_cents']-$line['net_after_cents'];
        }
        if ($plan['fiscal_reduction_cents']===0) {
            // The commercial benefit is entirely on an unbilled obligation.
            // No F1 delta exists and no bank refund/credit can be inferred.
            return [
                'status'=>'FAMILY_UNBILLED_REDUCTION_NO_CASH_CHOICE',
                'case_id'=>$case,
                'approved_reduction_cents'=>$plan['approved_reduction_cents'],
                'fiscal_reduction_cents'=>0,
                'unbilled_reduction_cents'=>$plan['unbilled_reduction_cents'],
                'candidate_surplus_cents'=>0,
                'remaining_debt_cents'=>null,
                'unbilled_remaining_debt_cents'=>$unbilledDebt,
                'total_contract_remaining_debt_cents'=>null,
                'family_fiscal_complete'=>true,'bank_owner_verified'=>false,
                'customer_consent_verified'=>false,
                'financial_effect_authorized'=>false,
            ];
        }
        // Unbilled commercial reductions lower future debt, never create
        // cash. Only corrected ISSUED invoice lines enter the money planner.
        $candidate=(new LateDiscountMultiPayerSettlementPreview())
            ->preview(array_values($expected),$lots,$plan['fiscal_reduction_cents']);
        if($sumReduction!==$plan['fiscal_reduction_cents']) {
            throw new \DomainException('UC090 recorded fiscal lines differ from approved family reduction.');
        }
        ksort($payerProofs,SORT_STRING);
        ksort($fiscalProofs,SORT_STRING);
        return [
            'status'=>'FAMILY_VERIFIED_PAYER_CANDIDATE_REVIEW',
            'case_id'=>$case,
            'approved_reduction_cents'=>$plan['approved_reduction_cents'],
            'fiscal_reduction_cents'=>$plan['fiscal_reduction_cents'],
            'unbilled_reduction_cents'=>$plan['unbilled_reduction_cents'],
            'remaining_debt_cents'=>$candidate['remaining_debt_cents'],
            // An unbilled installment is still a contractual obligation,
            // not a bank refund; NEVER silently net it against other payers.
            'unbilled_remaining_debt_cents'=>$unbilledDebt,
            'total_contract_remaining_debt_cents'=>$unbilledDebt+$candidate['remaining_debt_cents'],
            'candidate_surplus_cents'=>$candidate['candidate_surplus_cents'],
            'unallocated_shared_surplus_cents'=>$candidate['unallocated_shared_surplus_cents'],
            'line_results'=>$candidate['line_results'],
            'by_payer'=>$candidate['by_payer'],
            // Only the verified, unconsumed lot identifiers/amounts are
            // exposed to case-authorized staff. No NIF, bank account or PII.
            'verified_fund_lots'=>array_values(array_map(
                static fn(array $lot):array=>[
                    'uuid_movement'=>$lot['uuid_movement'],
                    'uuid_payment'=>$lot['uuid_payment'],
                    'line_ref'=>$lot['line_ref'],
                    'payer_party_key'=>$lot['payer_party_key'],
                    'available_cents'=>$lot['paid_cents'],
                ],$lots)),
            'verified_owner_receipts'=>count($payerProofs),
            'source_fingerprint'=>LateDiscountFamilyData::digest([
                'plan'=>$sealed['plan_hash'],'fiscal'=>$fiscalProofs,
                'owners'=>$payerProofs,'lots'=>$lots,
            ]),
            'family_fiscal_complete'=>true,'bank_owner_verified'=>$lots!==[],
            'customer_consent_verified'=>false,'payer_allocation_verified'=>false,
            'financial_effect_authorized'=>false,
        ];
    }
}
