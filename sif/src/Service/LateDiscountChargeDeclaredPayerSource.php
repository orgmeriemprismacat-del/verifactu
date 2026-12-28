<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC090: server-owned historical payer declaration for ONE confirmed charge.
 * Not an identity check, bank/merchant refund owner, consent or entitlement.
 * Uses this receipt's frozen DS_ORDER intent when online, never the mutable
 * first/latest commercial_operation payment pointer for later fractions.
 */
final class LateDiscountChargeDeclaredPayerSource
{
    public function inspect(\PDO $db,string $uuidPayment,?\Closure $diagnostics=null):array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 payer provenance requires SIF transaction.');
        }
        $uuidPayment=self::uuid($uuidPayment);
        $rows=$this->rows($db,
            'SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,DS_ORDER FROM payment_transaction '
            . 'WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',[$uuidPayment]);
        if (count($rows)!==1 || self::uuid($rows[0]['UUID_PAYMENT']??null)!==$uuidPayment
            || ($rows[0]['TIPUS_MOVIMENT']??null)!=='CHARGE'
            || ($rows[0]['ESTAT']??null)!=='CONFIRMED') {
            throw new \DomainException('UC090 payer source requires one confirmed original CHARGE.');
        }
        $dsOrder=$rows[0]['DS_ORDER']??null;
        if ($dsOrder!==null && $dsOrder!=='') {
            if(!is_string($dsOrder) || preg_match('/^[A-Za-z0-9]{1,40}$/D',$dsOrder)!==1) {
                throw new \DomainException('UC090 malformed frozen checkout reference.');
            }
            $intents=$this->rows($db,
                'SELECT DS_ORDER,SNAPSHOT_JSON FROM redsys_payment_intent '
                . 'WHERE DS_ORDER=? LIMIT 2 FOR UPDATE',[$dsOrder]);
            if(count($intents)!==1 || ($intents[0]['DS_ORDER']??null)!==$dsOrder) {
                throw new \DomainException('UC090 missing immutable receipt intent.');
            }
            try {
                $snapshot=json_decode((string)($intents[0]['SNAPSHOT_JSON']??''),true,24,JSON_THROW_ON_ERROR);
            }catch(\JsonException $e){
                throw new \DomainException('UC090 unparseable receipt intent.',0,$e);
            }
            if(!is_array($snapshot))throw new \DomainException('UC090 malformed receipt snapshot.');
            $snapshotOperation=$snapshot['operation']['uuid']??null;
            if ($diagnostics!==null) $diagnostics('checkout_snapshot',[
                'operation_uuid_present'=>is_string($snapshotOperation)&&$snapshotOperation!=='',
                'operation_uuid_valid'=>is_string($snapshotOperation)
                    &&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$snapshotOperation)===1,
            ]);
            $operation=self::uuid($snapshotOperation);
        } else {
            // A manual/bank CHARGE needs an independently approved and
            // cryptographically frozen payer/fund-owner proof. A mutable
            // commercial_operation.UUID_PAYMENT is NOT that certificate.
            throw new \DomainException(
                'UC090 manual CHARGE payer needs independent bank-owner review.'
            );
        }

        $source=(new LateDiscountCommercialPayerEvidenceReader())
            ->inspect($db,$uuidPayment,$operation);
        if ($diagnostics!==null) {
            $known=['INTENT_BINDING_REVIEW','PAYMENT_OPERATION_LINK_REVIEW','COMMERCIAL_PAYER_REVIEW',
                'PAYER_LINK_PROVENANCE_REVIEW','DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED'];
            $diagnostics('commercial_lineage',[
                'status'=>in_array($source['status']??null,$known,true)?$source['status']:'UNCLASSIFIED',
                'commercial_payer_count'=>is_int($source['commercial_payer_count']??null)?$source['commercial_payer_count']:null,
                'payment_link_count'=>is_int($source['payment_link_count']??null)?$source['payment_link_count']:null,
            ]);
        }
        $key=$source['declared_payer_party_key']??null;
        if (($source['status']??null)!=='DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED'
            || ($source['uuid_payment']??null)!==$uuidPayment
            || ($source['uuid_operation']??null)!==$operation
            || ($source['bank_payer_verified']??null)!==false
            || ($source['financial_effect_authorized']??null)!==false
            || !is_string($key)
            || preg_match('/^[A-Za-z0-9._:-]{1,100}$/D',$key)!==1) {
            throw new \DomainException('UC090 frozen receipt has no complete declared payer lineage.');
        }
        return [
            'party_key'=>$key,
            'origin'=>'PAY_CHECKOUT_DECLARED',
            // PAY declared owner is not a bank account owner certificate.
            'uuid_payment'=>$uuidPayment,
            'uuid_operation'=>$operation,
            'snapshot_fingerprint'=>$source['snapshot_fingerprint']??null,
            'bank_payer_verified'=>false,
            'payer_consent_verified'=>false,
            'financial_effect_authorized'=>false,
        ];
    }

    private function rows(\PDO $db,string $sql,array $params):array
    {
        $q=$db->prepare($sql);
        if(!$q instanceof \PDOStatement || !$q->execute($params)) {
            throw new \RuntimeException('UC090 payer source lookup unavailable.');
        }
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>2) {
            throw new \DomainException('UC090 payer source lookup ambiguous.');
        }
        return $rows;
    }
    private static function uuid(mixed $v):string
    {
        if(!is_string($v) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$v)!==1) {
            throw new \DomainException('UC090 malformed payment/operation UUID.');
        }
        return strtolower($v);
    }
}
