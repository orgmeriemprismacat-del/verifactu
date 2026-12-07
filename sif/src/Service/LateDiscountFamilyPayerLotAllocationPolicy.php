<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Explicit UC090 N:M original-payer cash-lot split. Arithmetic and custody
 * candidates only: no payer representation, consent, bank instruction, refund
 * or credit can be inferred from a human allocation.
 */
final class LateDiscountFamilyPayerLotAllocationPolicy
{
    public function preview(array $review,array $assignments):array
    {
        if(($review['status']??null)!=='FAMILY_VERIFIED_PAYER_CANDIDATE_REVIEW'
            || ($review['family_fiscal_complete']??null)!==true
            || ($review['bank_owner_verified']??null)!==true
            || ($review['customer_consent_verified']??null)!==false
            || ($review['financial_effect_authorized']??null)!==false
            || !LateDiscountFamilyData::hash($review['source_fingerprint']??null)
            || !is_array($review['line_results']??null)
            || !is_array($review['verified_fund_lots']??null)
            || !is_array($assignments)||!array_is_list($assignments)
            || count($assignments)>300||count($review['verified_fund_lots'])>300) {
            throw new \DomainException('UC090 payer split requires verified source and bounded human lots.');
        }
        $lots=[];$lineExpected=[];$payerRows=[];
        foreach($review['line_results'] as $line=>$row) {
            if(!is_array($row)||!is_int($row['candidate_surplus_cents']??null)
                || !is_array($row['payer_party_keys']??null)) {
                throw new \DomainException('UC090 payer split fiscal line is not reconciled.');
            }
            $lineExpected[$line]=$row['candidate_surplus_cents'];
        }
        foreach($review['verified_fund_lots'] as $lot) {
            if(!is_array($lot))throw new \DomainException('UC090 verified lot invalid.');
            $id=LateDiscountFamilyData::uuid($lot['uuid_movement']??null);
            $line=$lot['line_ref']??null;
            $payer=$lot['payer_party_key']??null;
            $amount=LateDiscountFamilyData::integer($lot['available_cents']??null);
            if(isset($lots[$id])||!isset($lineExpected[$line])||$amount<1
                || !is_string($payer)||preg_match('/^verified-receipt-[a-f0-9]{64}$/D',$payer)!==1
                || !in_array($payer,$review['line_results'][$line]['payer_party_keys'],true)) {
                throw new \DomainException('UC090 verified original receipt lot is incomplete or duplicated.');
            }
            $lots[$id]=['line_ref'=>$line,'payer_party_key'=>$payer,'available_cents'=>$amount];
        }
        $chosen=[];$lines=[];$byPayer=[];$total=0;
        foreach($assignments as $row) {
            if(!is_array($row)||array_keys($row)!==['uuid_movement','return_cents']) {
                throw new \DomainException('UC090 human cash split requires exact movement and integer cents.');
            }
            $id=LateDiscountFamilyData::uuid($row['uuid_movement']??null);
            $amount=LateDiscountFamilyData::integer($row['return_cents']??null);
            if(isset($chosen[$id])||!isset($lots[$id])||$amount<1
                || $amount>$lots[$id]['available_cents']) {
                throw new \DomainException('UC090 selected cash lot is foreign, repeated or overdrawn.');
            }
            $lot=$lots[$id];$line=$lot['line_ref'];$payer=$lot['payer_party_key'];
            if ($amount>($lineExpected[$line]-($lines[$line]??0))) {
                throw new \DomainException('UC090 selected cash lot would over-allocate a fiscal line surplus.');
            }
            $chosen[$id]=['uuid_movement'=>$id,'line_ref'=>$line,
                'payer_party_key'=>$payer,'return_cents'=>$amount];
            $lines[$line]=($lines[$line]??0)+$amount;
            $byPayer[$payer]=($byPayer[$payer]??0)+$amount;
            $total+=$amount;
        }
        foreach($lineExpected as $line=>$expected) {
            if(($lines[$line]??0)!==$expected) {
                throw new \DomainException('UC090 cash split must allocate the exact reviewed surplus of every line.');
            }
        }
        if($total!==($review['candidate_surplus_cents']??null)) {
            throw new \DomainException('UC090 cash allocations exceed or omit the full reviewed surplus.');
        }
        ksort($chosen,SORT_STRING);ksort($byPayer,SORT_STRING);
        return [
            'status'=>$total===0?'FAMILY_NO_PAYER_RETURN_DUE':'FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED',
            'case_id'=>$review['case_id'],
            'source_fingerprint'=>$review['source_fingerprint'],
            'allocation_fingerprint'=>LateDiscountFamilyData::digest([
                'source'=>$review['source_fingerprint'],'lots'=>array_values($chosen),
            ]),
            'total_candidate_surplus_cents'=>$total,
            'by_payer_candidate_cents'=>$byPayer,
            'selected_fund_lots'=>array_values($chosen),
            'owner_legal_review_confirmed'=>false,
            'payer_consent_verified'=>false,
            'financial_effect_authorized'=>false,
        ];
    }
}
