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
    public function inspect(\PDO $db,string $uuidPayment,?\Closure $diagnostics=null,?int $directEnrollment=null):array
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
            // FAC044 individual DEV scope only. Direct CURS checkout has no
            // invitation/payment_link, nor necessarily a commercial PAYER.
            // Never replace a partial, contradictory or shared lineage.
            if ($directEnrollment!==null
                && ($source['status']??null)==='COMMERCIAL_PAYER_REVIEW'
                && ($source['commercial_payer_count']??null)===0
                && ($source['payment_link_count']??null)===0
                && ($source['payment_operation_link_source']??null)==='FROZEN_RECEIPT_INTENT'
                && ($source['uuid_payment']??null)===$uuidPayment
                && ($source['uuid_operation']??null)===$operation
                && ($source['bank_payer_verified']??null)===false
                && ($source['financial_effect_authorized']??null)===false) {
                return $this->directCourseReceiptScope($db,$uuidPayment,$operation,$directEnrollment,$dsOrder,
                    $source,$diagnostics);
            }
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

    /**
     * Receipt-to-operation lineage only, never a payer declaration or
     * independent owner credential. The caller still checks complete fiscal
     * and monetary coverage; the actual certificate is separately resolved.
     */
    private function directCourseReceiptScope(\PDO $db,string $payment,string $operation,int $enrollment,
        string $order,array $source,?\Closure $diagnostics):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $charges=$this->rows($db,
            "SELECT UUID_PAYMENT,DS_ORDER,IDPAG,IMPORT,METODE FROM payment_transaction
             WHERE DS_ORDER=? AND TIPUS_MOVIMENT='CHARGE' AND ESTAT='CONFIRMED' LIMIT 2 FOR UPDATE",[$order]);
        $charge=$charges[0]??[];
        $idpag=(string)($charge['IDPAG']??'');
        if (count($charges)!==1 || self::uuid($charge['UUID_PAYMENT']??null)!==$payment
            || ($charge['DS_ORDER']??null)!==$order || ($charge['METODE']??null)!=='REDSYS'
            || preg_match('/^[1-9][0-9]{0,15}$/D',$idpag)!==1) {
            throw new \DomainException('FAC044 direct CURS charge requires unique confirmed Redsys receipt.');
        }
        $intents=$this->rows($db,
            'SELECT UUID_INTENT,DS_ORDER,IDPAG,SOURCE_TYPE,SOURCE_ID,SNAPSHOT_JSON
             FROM redsys_payment_intent WHERE DS_ORDER=? LIMIT 2 FOR UPDATE',[$order]);
        $intent=$intents[0]??[];
        // The canonical evidence reader already checked EUR, the exact
        // gross, the payment group and snapshot operation binding.
        $snapshot=json_decode((string)($intent['SNAPSHOT_JSON']??''),true);
        if (count($intents)!==1 || ($intent['DS_ORDER']??null)!==$order
            || self::uuid($intent['UUID_INTENT']??null)!==($source['uuid_intent']??null)
            || ($intent['SOURCE_TYPE']??null)!=='CURS' || (string)($intent['SOURCE_ID']??'')!==(string)$enrollment
            || (string)($intent['IDPAG']??'')!==$idpag || !is_array($snapshot)
            || (string)($snapshot['inscription']['ID']??'')!==(string)$enrollment
            || isset($snapshot['usoc']) || isset($snapshot['confirmed_pack_scope']) || isset($snapshot['confirmed_group_scope'])) {
            throw new \DomainException('REVIEW: no individual frozen CURS intent.');
        }
        $operations=$this->rows($db,
            'SELECT UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,CURRENCY,NET_AMOUNT,PRICE_SNAPSHOT_JSON
             FROM commercial_operation WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$operation]);
        if (count($operations)!==1 || self::uuid($operations[0]['UUID_OPERATION']??null)!==$operation) {
            throw new \DomainException('FAC044 direct CURS operation scope requires review.');
        }
        try {
            (new CourseCommercialReceiptScope())->resolve($operations[0],$enrollment,(int)$idpag,(string)$charge['IMPORT']);
        } catch (\Prisma\Sif\Exception\SifException $error) {
            if (!in_array($error->getCode(),[409,422],true)) throw $error;
            throw new \DomainException('FAC044 direct CURS operation scope requires review.',0,$error);
        }
        $foreign=$this->rows($db,
            'SELECT ID FROM enrollment_fund_movement WHERE UUID_PAYMENT=?
             AND ((UUID_OPERATION IS NOT NULL AND BINARY UUID_OPERATION<>BINARY ?) OR ID_INSC_ORIGEN IS NOT NULL)
             LIMIT 1 FOR UPDATE',[$payment,$operation]);
        if ($foreign!==[]) {
            throw new \DomainException('FAC044 direct CURS fund origin requires review.');
        }
        if ($diagnostics!==null) $diagnostics('direct_receipt_operation',[
            'commercial_rows_absent'=>true,'unique_confirmed_redsys_receipt'=>true,
            'native_curs_scope_matches'=>true,'bank_payer_verified'=>false,
        ]);
        return ['origin'=>'DIRECT_CURS_RECEIPT_SCOPE','uuid_payment'=>$payment,'uuid_operation'=>$operation,
            'bank_payer_verified'=>false,'payer_consent_verified'=>false,'financial_effect_authorized'=>false];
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
