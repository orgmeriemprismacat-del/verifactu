<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Read-only, advisory classification of an interrupted UC-020b cross-DB flow.
 * The caller must obtain every row and the current quote from trusted sources.
 * Nothing returned by this policy authorizes a WEB UPDATE or a payment.
 */
final class SensitiveDiscountProjectionRecoveryPolicy
{
    /**
     * @return array{state:string,review_required:bool,web_applied:bool,payment_enabled:false}
     */
    public function assess(
        array $proposal,
        array $case,
        array $operation,
        array $review,
        array $projection,
        array $web
    ): array {
        $validation = (string)($proposal['uuid_validation'] ?? '');
        $operationId = (string)($proposal['uuid_operation'] ?? '');
        if ($validation === '' || $operationId === ''
            || ($case['UUID_VALIDATION'] ?? null) !== $validation
            || ($case['UUID_OPERATION'] ?? null) !== $operationId
            || ($operation['UUID_OPERATION'] ?? null) !== $operationId
            || ($operation['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || !empty($operation['UUID_FACTURA']) || !empty($operation['UUID_PAYMENT'])
            || !empty($operation['UUID_INTENT'])
            || (string)($operation['SOURCE_ID'] ?? '') !== (string)($proposal['id_insc'] ?? '')
            || (string)($web['ID'] ?? '') !== (string)($proposal['id_insc'] ?? '')
            || (string)($web['CURS'] ?? '') !== (string)($operation['PRODUCT_CODE'] ?? '')
            || (string)($web['MES'] ?? '') !== (string)($operation['PRODUCT_EDITION'] ?? '')
            || !in_array(($case['STATUS'] ?? null), ['APPROVED','REJECTED'],true)
            || ($case['STATUS'] ?? null) !== ($proposal['decision'] ?? null)
            || ($review['WORK_KIND'] ?? null) !== 'REVIEW'
            || ($review['UUID_VALIDATION'] ?? null) !== $validation
            || ($projection['WORK_KIND'] ?? null) !== 'PRICE_PROJECTION'
            || ($projection['UUID_VALIDATION'] ?? null) !== $validation
            || ($projection['UUID_EVIDENCE'] ?? null) !== ($review['UUID_EVIDENCE'] ?? null)
            || !is_string($proposal['proposal_fingerprint'] ?? null)) {
            return self::result('REVIEW_REQUIRED');
        }
        $stage = (string)($projection['STATUS'] ?? '');
        if (!in_array($stage,[
            SensitiveDiscountProjectionPayload::WAITING,
            SensitiveDiscountProjectionPayload::READY,
            SensitiveDiscountProjectionPayload::DONE,
        ],true)) return self::result('REVIEW_REQUIRED');
        try {
            $stored=SensitiveDiscountProjectionPayload::decodeVerified(
                $projection['PAYLOAD_JSON'] ?? null, $projection['PAYLOAD_HASH'] ?? null, $stage
            );
        }catch(SifException $e){return self::result('REVIEW_REQUIRED');}
        if (($stored['proposal_sha256'] ?? null) !== $proposal['proposal_fingerprint']
            || ($stored['review_sha256'] ?? null) !== ($review['PAYLOAD_HASH'] ?? null)
            || ($proposal['payment_enabled'] ?? null) !== false
            || ($proposal['price_applied'] ?? null) !== false) {
            return self::result('REVIEW_REQUIRED');
        }
        try {
            $frozen=DecimalAmount::cents($operation['NET_AMOUNT'] ?? null);
            $net=DecimalAmount::cents($proposal['proposed_net'] ?? null);
            $webNet=DecimalAmount::cents($web['A_PAGAR'] ?? null);
        }catch(\InvalidArgumentException $e){return self::result('REVIEW_REQUIRED');}
        $type=(int)($case['DISCOUNT_TYPE'] ?? -1);
        $expectedType=(int)($proposal['new_discount_type'] ?? -1);
        $webType=(int)($web['TIPUS_DESC'] ?? -1);
        $valid=(int)($web['VALID_DESC'] ?? -1);
        if(!in_array($type,[5,6,7,8],true))return self::result('REVIEW_REQUIRED');
        $pending=$valid===0 && $webType===$type && $webNet===$frozen;
        $applied=$valid===(int)($proposal['expected_valid_desc'] ?? -1)
            && $webType===$expectedType && $webNet===$net;
        if ($case['STATUS']==='APPROVED'
            && ($expectedType!==$type || $net!==$frozen))return self::result('REVIEW_REQUIRED');
        if ($case['STATUS']==='REJECTED' && !in_array($expectedType,[0,1],true))return self::result('REVIEW_REQUIRED');
        if ($pending && $stage===SensitiveDiscountProjectionPayload::WAITING
            && ($review['STATUS'] ?? null)==='PENDING_PROJECTION') {
            return self::result('WAITING_RECONFIRMATION');
        }
        if ($pending && $stage===SensitiveDiscountProjectionPayload::READY
            && ($review['STATUS'] ?? null)==='PENDING_PROJECTION') {
            return self::result('READY_FOR_WEB');
        }
        if ($applied && $stage===SensitiveDiscountProjectionPayload::READY
            && ($review['STATUS'] ?? null)==='PENDING_PROJECTION') {
            // Advisory only. WEB may have committed just before a crash;
            // require an independently verified, durable WEB receipt before
            // marking either SIF journal DONE.
            return self::result('WEB_APPLIED_AWAITING_RECEIPT',true);
        }
        if ($applied && $stage===SensitiveDiscountProjectionPayload::DONE
            && ($review['STATUS'] ?? null)==='DONE') {
            return self::result('RECONCILED',true);
        }
        return self::result('REVIEW_REQUIRED');
    }

    private static function result(string $state,bool $webApplied=false):array
    {
        return ['state'=>$state,'review_required'=>$state==='REVIEW_REQUIRED',
            'web_applied'=>$webApplied,'payment_enabled'=>false];
    }
}
