<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Frozen UC090 N:M fiscal reduction allocator.
 *
 * The commercial authority approves ONE total price reduction. A separately
 * authorised human must identify its exact fiscal invoice lines and the
 * unbilled part. Never distribute cents automatically (even pro rata).
 * Another participant on a shared F1 is never reduced by this plan.
 */
final class LateDiscountFamilyFiscalAllocationPolicy
{
    public function plan(array $quote, array $grant, array $allocation, int $unbilledReduction): array
    {
        $source=$quote['family_source']??null;
        if (($quote['status']??null)!=='ORIGINAL_PRICE_FROZEN_ONLY'
            || !is_array($source)
            || ($source['version']??null)!=='UC090_FAMILY_CONTRACT_V1'
            || ($quote['original_quote_hash']??null)!==LateDiscountFamilyData::digest($source)
            || ($grant['status']??null)!=='COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || ($grant['request_id']??null)!==($source['intake_request_id']??null)
            || ($grant['id_insc']??null)!==($quote['id_insc']??null)
            || ($grant['source_snapshot_hash']??null)!==($source['intake_source_hash']??null)
            || ($grant['line_ref']??null)!==($quote['line_ref']??null)
            || !is_int($grant['before_net_cents']??null)
            || $grant['before_net_cents']!==($source['contract_net_cents']??null)
            || !is_int($grant['after_net_cents']??null)
            || !is_int($grant['candidate_reduction_cents']??null)
            || $grant['candidate_reduction_cents']<1
            || $grant['before_net_cents']-$grant['after_net_cents']!==$grant['candidate_reduction_cents']
            || $grant['after_net_cents']<0
            || !is_string($grant['snapshot_fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$grant['snapshot_fingerprint'])!==1
            || !is_array($source['invoices']??null)
            || $source['invoices']===[] || count($source['invoices'])>300) {
            throw new \DomainException('UC090 family reduction must follow a complete immutable approved price.');
        }
        LateDiscountFamilyData::integer($unbilledReduction);
        $unbilled=LateDiscountFamilyData::integer($source['unbilled_net_cents']??null);
        $covered=LateDiscountFamilyData::integer($source['covered_net_cents']??null);
        if ($unbilled+$covered!==$grant['before_net_cents']
            || $unbilledReduction>$unbilled
            || !is_array($allocation) || !array_is_list($allocation)
            || count($allocation)>300) {
            throw new \DomainException('UC090 family reductions cannot exceed the complete frozen contract.');
        }

        $expected=[];$perInvoice=[];$seenLines=[];
        foreach($source['invoices'] as $invoice=>$fiscal) {
            $uuid=LateDiscountFamilyData::uuid($invoice);
            if ($uuid!==$invoice || !is_array($fiscal)
                || !is_array($fiscal['target_lines']??null)
                || $fiscal['target_lines']===[]) {
                throw new \DomainException('UC090 family fiscal target invoices are incomplete.');
            }
            $fiscalTotal=LateDiscountFamilyData::cents($fiscal['header']['TOTAL']??null);
            $targetNet=LateDiscountFamilyData::integer($fiscal['target_coverage_cents']??null);
            $sum=0;
            foreach($fiscal['target_lines'] as $line) {
                if (!is_array($line)) throw new \DomainException('UC090 family target line malformed.');
                $id=LateDiscountFamilyData::id($line['invoice_line_id']??null);
                $original=LateDiscountFamilyData::integer($line['covered_cents']??null);
                $ref=$uuid.':'.$id;
                if ($original<1 || isset($expected[$ref]) || isset($seenLines[$id])) {
                    throw new \DomainException('UC090 family duplicated or empty fiscal materialization.');
                }
                $seenLines[$id]=true;
                $expected[$ref]=['invoice_uuid'=>$uuid,'invoice_line_id'=>$id,
                    'original_cents'=>$original];
                $sum+=$original;
            }
            if ($fiscalTotal<1 || $sum!==$targetNet || $targetNet>$fiscalTotal) {
                throw new \DomainException('UC090 family fiscal invoice and selected line totals disagree.');
            }
            $perInvoice[$uuid]=['original_total_cents'=>$fiscalTotal,
                'target_original_cents'=>$sum,'fiscal_reduction_cents'=>0,'lines'=>[]];
        }
        $seen=[];$totalFiscal=0;
        foreach($allocation as $row) {
            if (!is_array($row)
                || array_keys($row)!==['invoice_uuid','invoice_line_id','reduction_cents']) {
                throw new \DomainException('UC090 requires exact ordered fiscal allocation fields.');
            }
            $uuid=LateDiscountFamilyData::uuid($row['invoice_uuid']);
            $id=LateDiscountFamilyData::id($row['invoice_line_id']);
            $value=LateDiscountFamilyData::integer($row['reduction_cents']);
            $ref=$uuid.':'.$id;
            if (!isset($expected[$ref]) || isset($seen[$ref])
                || $value>$expected[$ref]['original_cents']) {
                throw new \DomainException('UC090 fiscal reduction is outside its own frozen invoice line.');
            }
            $seen[$ref]=true;$original=$expected[$ref]['original_cents'];
            $perInvoice[$uuid]['lines'][]=[
                'invoice_line_id'=>$id,'before_cents'=>$original,
                'reduction_cents'=>$value,'after_cents'=>$original-$value];
            $perInvoice[$uuid]['fiscal_reduction_cents']+=$value;
            $totalFiscal+=$value;
        }
        if (count($seen)!==count($expected)
            || $totalFiscal+$unbilledReduction!==$grant['candidate_reduction_cents']
            || $totalFiscal>$covered
            || $unbilled-$unbilledReduction+$covered-$totalFiscal!==$grant['after_net_cents']) {
            throw new \DomainException('UC090 every fiscal line and the unbilled portion need an exact human allocation.');
        }
        ksort($perInvoice,SORT_STRING);
        $affected=[];$fiscalTotalReduction=0;
        foreach($perInvoice as $uuid=>&$invoice) {
            usort($invoice['lines'],static fn(array $a,array $b):int=>$a['invoice_line_id']<=>$b['invoice_line_id']);
            $invoice['after_total_cents']=$invoice['original_total_cents']-$invoice['fiscal_reduction_cents'];
            if ($invoice['fiscal_reduction_cents']>0) {
                $affected[$uuid]=true;
                $fiscalTotalReduction+=$invoice['fiscal_reduction_cents'];
            }
            if($invoice['after_total_cents']<0)throw new \DomainException('UC090 fiscal correction would make shared invoice negative.');
        }
        unset($invoice);
        $plan=[
            'version'=>'UC090_FAMILY_FISCAL_ALLOCATION_V1',
            'intake_request_id'=>$source['intake_request_id'],
            'approval_id'=>$grant['approval_id'],
            'id_insc'=>$quote['id_insc'],
            'family_quote_hash'=>$quote['original_quote_hash'],
            'grant_fingerprint'=>$grant['snapshot_fingerprint'],
            'before_contract_cents'=>$grant['before_net_cents'],
            'after_contract_cents'=>$grant['after_net_cents'],
            'approved_reduction_cents'=>$grant['candidate_reduction_cents'],
            'original_billed_cents'=>$covered,
            'unbilled_before_cents'=>$unbilled,
            'unbilled_reduction_cents'=>$unbilledReduction,
            'fiscal_reduction_cents'=>$fiscalTotalReduction,
            'invoices'=>$perInvoice,
        ];
        return [
            'status'=>'FAMILY_FISCAL_ALLOCATION_REVIEW',
            'plan'=>$plan,
            'plan_fingerprint'=>LateDiscountFamilyData::digest($plan),
            'affected_invoice_uuids'=>array_keys($affected),
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
        ];
    }
}
