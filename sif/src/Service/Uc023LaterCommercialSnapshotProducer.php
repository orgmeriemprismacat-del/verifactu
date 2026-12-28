<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;

/**
 * Frozen proposal for the NEW later CURS receipt. Reuses the original
 * immutable contract, never the current tariff. This is intentionally not
 * a staging writer or bank confirmation; later issuance must re-observe
 * the complete graph under FLOW and attest the new receipt independently.
 */
final class Uc023LaterCommercialSnapshotProducer
{
    public const SCHEMA='UC023_MANUAL_LATER_V1';

    public static function build(array $firstOperation,array $frozen,array $coverage,array $collection,string $uuid):array
    {
        $collection=ManualLinkedSettlementPolicy::request($collection);
        $id=$frozen['inscription_id']??null;$idpag=$frozen['idpag']??null;
        $before=ManualLinkedSettlementPolicy::cents($frozen['paid_before']??null);
        $net=ManualLinkedSettlementPolicy::cents($frozen['contract_total']??null);
        if(!is_int($id)||$id<1||!is_int($idpag)||$idpag<1||$before<=0||$before>=$net
            ||$collection['mode']!=='TRANSFER'
            ||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)
            ||$uuid===($firstOperation['UUID_OPERATION']??null))
            throw SifException::conflict('UC023 later commercial identity invalid');
        $price=json_decode($firstOperation['PRICE_SNAPSHOT_JSON']??'',true,32,JSON_THROW_ON_ERROR);
        $oldTax=json_decode($firstOperation['TAX_SNAPSHOT_JSON']??'',true,32,JSON_THROW_ON_ERROR);
        if(($price['schema']??null)!==Uc023ManualCommercialSnapshotProducer::SCHEMA
            ||($price['fractional']??null)!==true||($price['paid_before']??null)!=='0.00'
            ||($oldTax['schema']??null)!==Uc023ManualCommercialSnapshotProducer::TAX_POLICY
            ||($oldTax['fiscal_timing']??null)!=='ON_RECEIPT'||($oldTax['iva_regim']??null)!=='EXEMPT'
            ||($oldTax['exemption_reason']??null)!=='E1'
            ||($firstOperation['SOURCE_ID']??null)!=='ID_INSC:'.$id.'|IDPAG:'.$idpag.'|PAID_BEFORE:0')
            throw SifException::conflict('UC023 original first contract not proven');
        foreach(['contract_total','contract_gross','contract_discount','discount_components'] as $field)
            if(!array_key_exists($field,$price)||$price[$field]!==($frozen[$field]??null))
                throw SifException::conflict('UC023 later price differs from original contract');
        $newScope=$frozen;
        $newScope['uuid_operation']=$uuid;
        $newScope['fiscal_classification']=Uc023ManualCommercialSnapshotProducer::classification(
            $oldTax['course_start_date'],$collection['date']);
        $draft=(new ManualFirstFractionFiscalDraftBuilder())->buildLater($newScope,
            ['status'=>'CONFIRMED','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA',
                'reference'=>$collection['reference'],'movement_date'=>$collection['date'],
                'bank'=>$collection['bank'],'amount'=>$collection['amount']],$coverage);
        $source='ID_INSC:'.$id.'|IDPAG:'.$idpag.'|PAID_BEFORE:'.$before;
        unset($price['historical_base_sha256'],$price['retirement_proofs_sha256'],$price['historical_payment_uuid'],
            $price['pending_tpv_transfer'],$price['pending_tpv_transfer_set']);
        $price['schema']=self::SCHEMA;
        $price['paid_before']=ManualLinkedSettlementPolicy::money($before);
        $price['requested_amount']=$collection['amount'];
        $price['first_operation_uuid']=$firstOperation['UUID_OPERATION'];
        $price['original_contract_sha256']=Uc023ManualCommercialSnapshotProducer::immutableDigest($firstOperation);
        $price['prior_coverage_sha256']=Uc023FrozenFiscalApprovalRepository::digest($coverage);
        $tax=$oldTax;
        $tax['receipt_day']=$collection['date'];
        $tax['fiscal_classification']=$newScope['fiscal_classification'];
        $encode=static fn(array $v):string=>json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $op=['UUID_OPERATION'=>$uuid,'IDEMPOTENCY_KEY'=>'UC014|CURS_PAYMENT|'.$source,
            'OPERATION_TYPE'=>'COURSE_PAYMENT','SOURCE_CHANNEL'=>'INTRANET','SOURCE_TYPE'=>'CURS_PAYMENT',
            'SOURCE_ID'=>$source,'PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>$firstOperation['PRODUCT_CODE'],
            'PRODUCT_EDITION'=>$firstOperation['PRODUCT_EDITION'],'CLASSIFICATION'=>'BILLABLE',
            'CLASSIFICATION_REASON'=>'INSTALLMENT_PAYMENT_DUE','STATUS'=>'READY_FOR_PAYMENT','CURRENCY'=>'EUR',
            'GROSS_AMOUNT'=>$collection['amount'],'DISCOUNT_AMOUNT'=>'0.00','NET_AMOUNT'=>$collection['amount'],
            'PRICE_SNAPSHOT_JSON'=>$encode($price),'TAX_SNAPSHOT_JSON'=>$encode($tax),
            'UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'UUID_INTENT'=>null];
        (new CourseCommercialReceiptScope())->resolve($op,$id,$idpag,$collection['amount']);
        return ['operation'=>$op,'scope'=>$newScope,'draft'=>$draft,
            'snapshot_sha256'=>Uc023ManualCommercialSnapshotProducer::immutableDigest($op)];
    }
    /** Historic receipt snapshot: calculate only fiscal lines and commercial
     * identity from the frozen contract. Do not construct a new CHARGE. */
    public static function buildHistorical(array $original,array $scope,array $payment,string $uuid,?string $residual=null):array
    {
        $row=$original['row'];$frozen=$original['frozen'];$coverage=$original['coverage'];
        $prior=$scope['paid'];$amount=$residual??$payment['IMPORT'];$id=$scope['member_ids'][0];$idpag=$scope['idpag'];
        $before=ManualLinkedSettlementPolicy::cents($prior);
        if($before<=0||ManualLinkedSettlementPolicy::cents($amount)<=0
            ||ManualLinkedSettlementPolicy::cents($amount)>ManualLinkedSettlementPolicy::cents($payment['IMPORT'])
            ||$prior!==ManualLinkedSettlementPolicy::money(array_sum(array_map(
            static fn($c)=>ManualLinkedSettlementPolicy::cents($c['covered_amount']),$coverage)))
            ||($payment['ESTAT']??null)!=='CONFIRMED'||($payment['TIPUS_MOVIMENT']??null)!=='CHARGE'
            ||!\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::uuid($payment['UUID_PAYMENT']??null)
            ||!\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::uuid($uuid))
            throw SifException::conflict('Invalid historical later commercial scope');
        $price=json_decode($row['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $tax=json_decode($row['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $day=InvoiceOperationDate::fromVerifiedManualAdvance($payment['DATA_MOVIMENT']);
        $slice=(new CourseInstallmentDiscountAllocator())->allocate($frozen['contract_gross'],
            $frozen['contract_discount'],$frozen['contract_total'],$prior,$amount);
        $components=$slice['discount_amount']==='0.00'?[]:(new CourseInstallmentDiscountComponentsAllocator())->allocate(
            $frozen['discount_components'],$frozen['contract_total'],$prior,$amount,$slice['discount_amount'],$frozen['contract_discount']);
        unset($price['historical_base_sha256'],$price['retirement_proofs_sha256'],
            $price['pending_tpv_transfer'],$price['pending_tpv_transfer_set']);
        $price['historical_payment_uuid']=$payment['UUID_PAYMENT'];
        $price['historical_original_amount']=$payment['IMPORT'];
        $price['schema']=self::SCHEMA;$price['paid_before']=$prior;$price['requested_amount']=$amount;
        $price['first_operation_uuid']=$row['UUID_OPERATION'];
        $price['original_contract_sha256']=Uc023ManualCommercialSnapshotProducer::immutableDigest($row);
        $price['prior_coverage_sha256']=Uc023FrozenFiscalApprovalRepository::digest($coverage);
        $tax['receipt_day']=$day;
        $tax['fiscal_classification']=Uc023ManualCommercialSnapshotProducer::classification($tax['course_start_date'],$day);
        $source='ID_INSC:'.$id.'|IDPAG:'.$idpag.'|PAID_BEFORE:'.$before;
        $encode=static fn(array $v):string=>json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $op=['UUID_OPERATION'=>$uuid,'IDEMPOTENCY_KEY'=>'UC014|CURS_PAYMENT|'.$source,
            'OPERATION_TYPE'=>'COURSE_PAYMENT','SOURCE_CHANNEL'=>'INTRANET','SOURCE_TYPE'=>'CURS_PAYMENT','SOURCE_ID'=>$source,
            'PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>$row['PRODUCT_CODE'],'PRODUCT_EDITION'=>$row['PRODUCT_EDITION'],
            'CLASSIFICATION'=>'BILLABLE','CLASSIFICATION_REASON'=>'INSTALLMENT_PAYMENT_DUE','STATUS'=>'READY_FOR_PAYMENT','CURRENCY'=>'EUR',
            'GROSS_AMOUNT'=>$amount,'DISCOUNT_AMOUNT'=>'0.00','NET_AMOUNT'=>$amount,
            'PRICE_SNAPSHOT_JSON'=>$encode($price),'TAX_SNAPSHOT_JSON'=>$encode($tax),
            'UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'UUID_INTENT'=>null];
        (new CourseCommercialReceiptScope())->resolve($op,$id,$idpag,$amount);
        return ['operation'=>$op,'context'=>$original['context'],'price'=>['source'=>'FROZEN_UC023_CONTRACT',
            'gross'=>$slice['import_base'],'discount'=>$slice['discount_amount'],'components'=>$components],
            'billing'=>$original['billing'],'fiscal'=>$original['fiscal']];
    }

}
