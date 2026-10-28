<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

/**
 * Recover one member of an immutable UC090 family fiscal execution.
 * Only the canonical UC005 audit + rectification relation is authoritative:
 * a lost HTTP response must not produce another invoice.
 */
final class LateDiscountFamilyFiscalAckReader
{
    public function inspect(\PDO $db,string $case,string $invoice,array $plan):array
    {
        LateDiscountFamilyData::transaction($db);
        $uuid=LateDiscountFamilyData::uuid($invoice);
        $planHash=LateDiscountFamilyData::hash($plan['plan_hash']??null);
        $plan=$plan['plan']??null;
        if(!is_array($plan))throw new \DomainException('UC090 immutable fiscal plan unavailable.');
        $row=$plan['invoices'][$uuid]??null;
        if(!is_array($row)||!is_int($row['fiscal_reduction_cents']??null)
            || $row['fiscal_reduction_cents']<1) {
            throw new \DomainException('UC090 fiscal ACK invoice is not assigned a reduction.');
        }
        $events=LateDiscountFamilyData::rows($db,
            'SELECT UUID_EVENT,RESOURCE_ID,SOURCE_ENVIRONMENT,ACTOR_TYPE,CHANGESET_JSON '
            .'FROM sif_audit_event WHERE CORRELATION_ID=? '
            ."AND ACTION='RECTIFICATION_CONFIRM' AND RESULT IN ('SUCCEEDED','REUSED') "
            ."AND RESOURCE_TYPE='FACTURA' ORDER BY ID LIMIT 2 FOR UPDATE",
            [LateDiscountFiscalRectificationHandoff::correlation($case,$uuid)],1);
        if ($events===[]) {
            return ['status'=>'FISCAL_NOT_RECORDED','case_id'=>$case,
                'invoice_uuid'=>$uuid,'fiscal_effect_authorized'=>false,
                'financial_effect_authorized'=>false];
        }
        $audit=$events[0];
        $change=LateDiscountFamilyData::decode($audit['CHANGESET_JSON']??null,65536);
        $class=$change['classification']??null;
        $event=$class['decision_event_uuid']??null;
        if (!is_array($class)
            || ($audit['SOURCE_ENVIRONMENT']??null)!=='DEVELOPMENT'
            || ($audit['ACTOR_TYPE']??null)!=='INTERNAL_USER'
            || ($class['source_uc']??null)!=='UC-74'
            || ($class['decision']??null)!=='RECTIFICATION'
            || !in_array($class['invoice_type']??null,['R1','R3','R4'],true)
            || !in_array($class['rectification_mode']??null,['DIFERENCIES','SUBSTITUCIO'],true)) {
            throw new \DomainException('UC090 fiscal family ACK is not canonical UC074/UC005.');
        }
        $rect=LateDiscountFamilyData::uuid($audit['RESOURCE_ID']??null);
        $related=LateDiscountFamilyData::rows($db,
            'SELECT UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,MODE_RECTIFICACIO '
            .'FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? '
            .'ORDER BY ID LIMIT 3 FOR UPDATE',[$uuid],2);
        if(count($related)!==1 || ($related[0]['UUID_FACTURA_RECTIFICATIVA']??null)!==$rect
            || ($related[0]['UUID_FACTURA_RECTIFICADA']??null)!==$uuid
            || ($related[0]['MODE_RECTIFICACIO']??null)!==$class['rectification_mode']) {
            throw new \DomainException('UC090 fiscal family ACK has missing or competing correction.');
        }
        $repo=new ManualPaymentInvoiceRepository();
        $original=$repo->findByUuid($db,$uuid,true);
        $origRecord=$repo->findLatestFiscalRecordByUuid($db,$uuid,true);
        $corrector=$repo->findByUuid($db,$rect,true);
        $correctorRecord=$repo->findLatestFiscalRecordByUuid($db,$rect,true);
        if(!is_array($original)||!is_array($origRecord)
            || !is_array($corrector)||!is_array($correctorRecord)
            || ($original['ESTAT_FACTURA']??null)!=='RECTIFIED'
            || ($corrector['ESTAT_FACTURA']??null)!=='ISSUED'
            || ($corrector['TIPUS_FACTURA']??null)!==$class['invoice_type']) {
            throw new \DomainException('UC090 fiscal family source/corrector has invalid terminal status.');
        }
        $guard=new FiscalCorrectionSourceGuard();
        $guard->assertUsable($original,$origRecord);
        $guard->assertUsable($corrector,$correctorRecord);
        $originalHash=(new FiscalCorrectionSourceFingerprint())->calculate($original,$origRecord);
        $approvedHash=$class['source_fingerprints'][$uuid]
            ??$class['source_fingerprint']??null;
        if(!is_string($approvedHash) || $approvedHash!==$originalHash) {
            throw new \DomainException('UC090 fiscal family ACK lost the approved original fingerprint.');
        }
        $before=LateDiscountFamilyData::cents($original['TOTAL']??null);
        $rectTotal=LateDiscountFamilyData::cents($corrector['TOTAL']??null,true);
        $effect=$class['rectification_mode']==='DIFERENCIES'
            ? $rectTotal : $rectTotal-$before;
        if($before!==$row['original_total_cents']
            || $effect!==-$row['fiscal_reduction_cents']) {
            throw new \DomainException('UC090 fiscal family ACK effect differs from the allocated cents.');
        }
        $fingerprint=LateDiscountFamilyData::hash($change['fingerprint']??null);
        $decision=LateDiscountFamilyData::uuid($event);
        $sourceFingerprint=LateDiscountFamilyData::hash($class['source_fingerprint']??null);
        $correctionFingerprint=LateDiscountFamilyData::hash($class['correction_fingerprint']??null);
        $source=[
            'case_id'=>$case,'invoice_uuid'=>$uuid,
            'grant_fingerprint'=>hash('sha256',$planHash.'|'.$plan['grant_fingerprint']),
            'fiscal_approval_fingerprint'=>hash('sha256',
                $decision.'|'.$sourceFingerprint.'|'.$correctionFingerprint),
            'approved_reduction_cents'=>$row['fiscal_reduction_cents'],
        ];
        return [
            'status'=>'FISCAL_CORRECTION_RECORDED','case_id'=>$case,
            'invoice_uuid'=>$uuid,'rectification_uuid'=>$rect,
            'decision_event_uuid'=>$decision,
            'fiscal_effect_cents'=>$effect,
            'fingerprint'=>$fingerprint,
            'uc090_binding_fingerprint'=>LateDiscountFiscalRectificationHandoff::bindingFingerprint($source,$fingerprint),
            'fiscal_proof_hash'=>hash('sha256',LateDiscountFamilyData::json([
                $audit['UUID_EVENT'],$change,$originalHash,
                (new FiscalCorrectionSourceFingerprint())->calculate($corrector,$correctorRecord)
            ])),
            'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false,
        ];
    }
}
