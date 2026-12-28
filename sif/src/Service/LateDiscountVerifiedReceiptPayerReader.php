<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090 bank/accounting VERIFIED receipt payer for a complete shared CHARGE.
 * Reuses the canonical frozen receipt owner rows (UC006/UC088); unlike a
 * commercial PAYER declaration, the rows require provider/accounting evidence.
 * This proves the named external receipt payer only, not a refund, available
 * surplus, legal representation, customer choice, or a specific money exit.
 */
final class LateDiscountVerifiedReceiptPayerReader
{
    public function inspect(\PDO $db,string $uuidPayment,int $idInsc,bool $includeFundOwner=false):array
    {
        $scope=$this->receiptScope($db,$uuidPayment,$idInsc,$includeFundOwner);
        $uuidPayment=$scope['uuid_payment'];$global=$scope['global'];$ids=$scope['ids'];
        $route=$scope['route'];$expected=$scope['expected'];$operation=$scope['operation'];
        $resolver=new SharedReceiptVerifiedOwnerResolver();
        $certificate=$includeFundOwner
            ?$resolver->resolve($db,$route,$expected,true)
            :$resolver->resolve($db,$route,$expected);
        $payer=$certificate['payer']??null;
        $owners=$certificate['owners']??null;
        if (!is_array($payer)||!is_array($owners)||count($owners)!==count($ids)
            || !isset($owners[$idInsc])
            || !in_array($payer['type']??null,['PERSON','ENTITY'],true)
            || !is_string($payer['ref']??null)||$payer['ref']===''
            || strlen($payer['ref'])>120) {
            throw new \DomainException('UC090 provider/accounting verified payer lineage incomplete.');
        }
        // Privacy-preserving, deterministic canonical key. It is still NOT
        // authentication of a person responding in the student portal.
        $key='verified-receipt-'.hash('sha256',$payer['type'].'|'.$payer['ref']);
        $result=[
            'status'=>'RECEIPT_PAYER_PROVIDER_OR_ACCOUNTING_VERIFIED',
            'uuid_payment'=>$uuidPayment,
            'payer_party_key'=>$key,
            'payer_type'=>$payer['type'],
            'payer_ref_fingerprint'=>hash('sha256',$payer['ref']),
            'verified_enrollment_ids'=>array_keys($ids),
            'fund_owner_for_inscription_verified'=>true,
            'bank_payer_verified'=>true,
            'payer_consent_verified'=>false,
            'settlement_reconciliation_complete'=>false,
            'refund_execution_authorized'=>false,
            'credit_creation_authorized'=>false,
        ];
        if ($includeFundOwner) {
            // Exact individual root scope, not the payer's key. Existing
            // UC090 public/ordinary callers never receive these extra fields.
            $owner=$owners[$idInsc];
            if (count($ids)!==1
                || !is_int($global['confirmed_charge_cents']??null)
                || $global['confirmed_charge_cents']<=0
                || ($global['invoice_allocated_cents']??null)!==$global['confirmed_charge_cents']
                || ($global['enrollment_attributed_cents']??null)!==$global['confirmed_charge_cents']
                || $global['by_enrollment_recorded'][$idInsc]!==$global['confirmed_charge_cents']
                || !in_array($owner['type']??null,['PERSON','ENTITY'],true)
                || !is_string($owner['ref']??null)||trim($owner['ref'])===''||strlen($owner['ref'])>120
                || !in_array($owner['evidence_source']??null,['PROVIDER_VERIFIED','ACCOUNTING_APPROVED'],true)
                || !is_string($owner['evidence_ref']??null)||trim($owner['evidence_ref'])===''||strlen($owner['evidence_ref'])>120
                || !is_string($owner['certificate_fingerprint']??null)
                || preg_match('/^[a-f0-9]{64}$/D',$owner['certificate_fingerprint'])!==1
                || !is_string($global['snapshot_fingerprint']??null)
                || preg_match('/^[a-f0-9]{64}$/D',$global['snapshot_fingerprint'])!==1) {
                throw new \DomainException('REVIEW: individual economic owner proof incomplete');
            }
            $result['economic_owner']=['owner_key'=>hash('sha256',$owner['type'].'|'.$owner['ref']),
                'evidence_source'=>$owner['evidence_source'],'evidence_ref'=>$owner['evidence_ref'],
                'root_enrollment_id'=>$idInsc,'original_idpag'=>$global['idpag'],
                'confirmed_charge_cents'=>$global['confirmed_charge_cents'],
                'receipt_reference'=>$route['receipt_reference'],'uuid_operation'=>$operation,
                'certificate_fingerprint'=>$owner['certificate_fingerprint'],
                'coverage_fingerprint'=>$global['snapshot_fingerprint']];
            if (isset($owner['managed_approval'])) $result['economic_owner']['managed_approval']=$owner['managed_approval'];
        }
        return $result;
    }

    /** DEV producer and consumer share the same locked receipt/coverage checks.
     * This identifies the original CHARGE only, never certifies its owner.
     * The caller must own FLOW before any issuance/revocation write.
     */
    public function receiptScope(\PDO $db,string $uuidPayment,int $idInsc,bool $includeFundOwner=true,?\Closure $diagnostics=null):array
    {
        if (!$db->inTransaction() || $idInsc<1) {
            throw new \LogicException('UC090 verified receipt payer requires SIF transaction.');
        }
        if ($includeFundOwner && getenv('SIF_ENV')!=='development') {
            throw new \LogicException('Individual owner evidence is DEV only.');
        }
        $uuidPayment=self::uuid($uuidPayment);
        $global=(new LateDiscountPaymentScopeReader())->inspect($db,$uuidPayment);
        // Optional private diagnostic of the actual checks, not a proof or
        // alternative authority. No IDs, amounts or payer data are reported.
        if ($diagnostics!==null) $diagnostics('fund_scope',[
            'attribution_gaps'=>($global['has_attribution_gaps']??null)!==false,
            'unreviewed_allocation_type'=>($global['has_unreviewed_allocation_type']??null)!==false,
            'allocation_types_observed'=>$global['allocation_types_observed']??[],
            'reversal_count'=>$global['reversal_count']??null,
            'enrollment_count'=>is_array($global['by_enrollment_recorded']??null)?count($global['by_enrollment_recorded']):null,
            'payment_group_present'=>is_int($global['idpag']??null)&&$global['idpag']>0,
            'invoice_fully_allocated'=>($global['invoice_allocated_cents']??null)===($global['confirmed_charge_cents']??null),
            'funds_fully_attributed'=>($global['enrollment_attributed_cents']??null)===($global['confirmed_charge_cents']??null),
            'selected_enrollment_present'=>isset($global['by_enrollment_recorded'][$idInsc]),
        ]);
        if (($global['uuid_payment']??null)!==$uuidPayment
            || ($global['has_attribution_gaps']??null)!==false
            || ($global['has_unreviewed_allocation_type']??null)!==false
            || ($global['reversal_count']??null)!==0
            || !is_array($global['by_enrollment_recorded']??null)
            || $global['by_enrollment_recorded']===[]
            || !is_int($global['idpag']??null) || $global['idpag']<1) {
            throw new \DomainException('UC090 shared receipt has no complete frozen fund scope.');
        }
        $ids=[];
        foreach ($global['by_enrollment_recorded'] as $id=>$cents) {
            if (preg_match('/^[1-9][0-9]{0,14}$/D',(string)$id)!==1
                || !is_int($cents) || $cents<=0) {
                throw new \DomainException('UC090 shared payer enrollment allocation invalid.');
            }
            $ids[(int)$id]=true;
        }
        if (!isset($ids[$idInsc]) || count($ids)>200) {
            throw new \DomainException('UC090 verified payer does not own the selected enrollment.');
        }
        $commercialReader=new LateDiscountChargeDeclaredPayerSource();
        $commercial=$includeFundOwner
            ?$commercialReader->inspect($db,$uuidPayment,$diagnostics,$idInsc)
            :($diagnostics===null?$commercialReader->inspect($db,$uuidPayment)
                :$commercialReader->inspect($db,$uuidPayment,$diagnostics));
        $operation=self::uuid($commercial['uuid_operation']??null);
        if (($commercial['uuid_payment']??null)!==$uuidPayment
            || ($commercial['bank_payer_verified']??null)!==false) {
            throw new \DomainException('UC090 payer commercial source is inconsistent.');
        }
        $stmt=$db->prepare('SELECT UUID_PAYMENT,DS_ORDER,TIPUS_MOVIMENT,ESTAT FROM payment_transaction '
            . 'WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuidPayment])) {
            throw new \RuntimeException('UC090 verified receipt route unavailable.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)!==1
            || self::uuid($rows[0]['UUID_PAYMENT']??null)!==$uuidPayment
            || ($rows[0]['TIPUS_MOVIMENT']??null)!=='CHARGE'
            || ($rows[0]['ESTAT']??null)!=='CONFIRMED'
            || !is_string($rows[0]['DS_ORDER']??null)
            || preg_match('/^[A-Za-z0-9]{1,40}$/D',$rows[0]['DS_ORDER'])!==1) {
            throw new \DomainException('UC090 verified bank owner needs a confirmed online receipt.');
        }
        if ($includeFundOwner) {
            $intent=(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())
                ->findByDsOrder($db,$rows[0]['DS_ORDER'],true);
            if ($diagnostics!==null) $diagnostics('individual_intent',[
                'found'=>is_array($intent),
                'receipt_matches'=>is_array($intent)&&($intent['DS_ORDER']??null)===$rows[0]['DS_ORDER'],
                'is_curs'=>is_array($intent)&&($intent['SOURCE_TYPE']??null)==='CURS',
                'enrollment_matches'=>is_array($intent)&&(string)($intent['SOURCE_ID']??'')===(string)$idInsc,
                'payment_group_matches'=>is_array($intent)&&(string)($intent['IDPAG']??'')===(string)$global['idpag'],
            ]);
            if (!is_array($intent)||($intent['DS_ORDER']??null)!==$rows[0]['DS_ORDER']
                ||($intent['SOURCE_TYPE']??null)!=='CURS'
                ||(string)($intent['SOURCE_ID']??'')!==(string)$idInsc
                ||(string)($intent['IDPAG']??'')!==(string)$global['idpag']) {
                throw new \DomainException('REVIEW: no individual frozen CURS intent.');
            }
        }
        $expected=[];
        ksort($ids,SORT_NUMERIC);
        foreach ($ids as $id=>$_) $expected[]=['id_insc'=>$id];
        $route=[
            'receipt_reference'=>$rows[0]['DS_ORDER'],
            'uuid_operation'=>$operation,
            'idpag'=>$global['idpag'],
            'uuid_payment'=>$uuidPayment,'coverage_fingerprint'=>$global['snapshot_fingerprint']??null,
        ];
        if ($includeFundOwner && (count($ids)!==1
            || !is_int($global['confirmed_charge_cents']??null)
            || $global['confirmed_charge_cents']<=0
            || ($global['invoice_allocated_cents']??null)!==$global['confirmed_charge_cents']
            || ($global['enrollment_attributed_cents']??null)!==$global['confirmed_charge_cents']
            || ($global['by_enrollment_recorded'][$idInsc]??null)!==$global['confirmed_charge_cents']
            || !is_string($global['snapshot_fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$global['snapshot_fingerprint'])!==1)) {
            throw new \DomainException('REVIEW: individual receipt scope incomplete');
        }
        return ['uuid_payment'=>$uuidPayment,'global'=>$global,'ids'=>$ids,
            'route'=>$route,'expected'=>$expected,'operation'=>$operation];
    }

    private static function uuid(mixed $value):string
    {
        if (!is_string($value)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$value)!==1) {
            throw new \DomainException('UC090 invalid receipt/operation identifier.');
        }
        return strtolower($value);
    }
}
