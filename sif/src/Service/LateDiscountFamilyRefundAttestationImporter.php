<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Private custody of an independently executed, signed N:M bank refund. */
final class LateDiscountFamilyRefundAttestationImporter
{
    public function import(\PDO $db,array $values,string $signature,array $config,string $staff):array
    {
        if(PHP_SAPI!=='cli'||!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            ||getenv('SIF_UC090_FAMILY_REFUND_IMPORT_DEV_ENABLED')!=='1'){
            throw new \LogicException('UC090 private CLI importer disabled.');
        }
        return $this->persist($db,$values,$signature,$config,$staff);
    }

    /**
     * Only an independently authenticated collector HMAC endpoint invokes
     * this method. PAY never holds the collector's Ed25519 private key.
     */
    public function importFromVerifiedCollector(\PDO $db,array $values,
        string $signature,array $config,string $collector):array
    {
        if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            ||getenv('SIF_UC090_FAMILY_REFUND_COLLECTOR_DEV_ENABLED')!=='1'){
            throw new \LogicException('UC090 external bank collector endpoint disabled.');
        }
        return $this->persist($db,$values,$signature,$config,$collector);
    }

    private function persist(\PDO $db,array $values,string $signature,
        array $config,string $staff):array
    {
        if($db->inTransaction()
            ||preg_match('/^[A-Za-z0-9@._:-]{8,100}$/D',$staff)!==1){
            throw new \LogicException('UC090 independent family refund importer identity unavailable.');
        }
        $check=$db->query('SELECT DATABASE()');
        if(!$check instanceof \PDOStatement
            ||$check->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
            ||$db->getAttribute(\PDO::ATTR_ERRMODE)!==\PDO::ERRMODE_EXCEPTION){
            throw new \LogicException('UC090 family refund importer needs isolated SIF DEV.');
        }
        $signed=LateDiscountFamilyExternalRefundAttestation::verify($values,$signature,$config);
        $case=$values['case_id'];
        $pre=LateDiscountFamilyData::one($db,
            'SELECT CASE_ID,PAYER_PARTY_KEY,AMOUNT_CENTS,STATUS FROM uc090_family_payer_case '
            .'WHERE CASE_ID=? LIMIT 2',[$case]);
        if($pre===null ||$pre['CASE_ID']!==$case
            ||$pre['PAYER_PARTY_KEY']!==$values['payer_party_key']
            ||($pre['STATUS']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
            ||LateDiscountFamilyData::cents($values['amount'])!==(int)$pre['AMOUNT_CENTS']){
            throw new \DomainException('UC090 signed bank confirmation does not match family payer.');
        }
        $commitAttempted=false;
        try{
            if($db->beginTransaction()!==true||!$db->inTransaction()){
                throw new \RuntimeException('UC090 family bank custody BEGIN failed.');
            }
            $caseRow=LateDiscountFamilyData::one($db,
                'SELECT CASE_ID,PAYER_PARTY_KEY,AMOUNT_CENTS,STATUS FROM uc090_family_payer_case '
                .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            $consent=LateDiscountFamilyData::one($db,
                'SELECT CASE_ID,CHOICE_OPTION,CREATED_AT FROM uc090_family_payer_consent '
                .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($caseRow===null||$caseRow!==$pre||$consent===null
                ||$consent['CHOICE_OPTION']!=='REFUND'
                ||!is_string($consent['CREATED_AT']??null)
                ||strcmp($consent['CREATED_AT'],$values['movement_date'])>0){
                throw new \DomainException('UC090 external bank return predates customer choice.');
            }
            $found=LateDiscountFamilyData::rows($db,
                'SELECT * FROM uc090_family_refund_attestation '
                .'WHERE CASE_ID=? OR EVIDENCE_ID=? OR EXTERNAL_REFERENCE=? '
                .'OR SETTLEMENT_REQUEST_ID=? ORDER BY EVIDENCE_ID LIMIT 3 FOR UPDATE',
                [$case,$values['evidence_id'],$values['external_reference'],
                    $values['settlement_request_id']],2);
            if(count($found)>1)throw new \DomainException('UC090 bank refund reused across cases.');
            if($found!==[]){
                $row=$found[0];
                if($row['CASE_ID']!==$case
                    ||$row['EVIDENCE_ID']!==$values['evidence_id']
                    ||$row['EXTERNAL_REFERENCE']!==$values['external_reference']
                    ||$row['SETTLEMENT_REQUEST_ID']!==$values['settlement_request_id']
                    ||$row['EVIDENCE_JSON']!==$signed['canonical_json']
                    ||$row['EVIDENCE_HASH']!==$signed['hash']
                    ||$row['EXTERNAL_SIGNATURE']!==$signed['signature']){
                    throw new \DomainException('UC090 independent bank confirmation replay conflicts.');
                }
                $reused=true;
            }else{
                LateDiscountFamilyData::write($db,
                    'INSERT INTO uc090_family_refund_attestation '
                    .'(EVIDENCE_ID,CASE_ID,SETTLEMENT_REQUEST_ID,EXTERNAL_REFERENCE,'
                    .'ENVIRONMENT,KEY_ID,STATUS,EVIDENCE_JSON,EVIDENCE_HASH,'
                    .'EXTERNAL_SIGNATURE,IMPORTED_BY) '
                    ."VALUES (?,?,?,?,?,?,'CONFIRMED',?,?,?,?)",
                    [$values['evidence_id'],$case,$values['settlement_request_id'],
                        $values['external_reference'],(string)getenv('SIF_ENV'),$signed['key_id'],
                        $signed['canonical_json'],$signed['hash'],$signed['signature'],$staff]);
                $reused=false;
            }
            $commitAttempted=true;
            if($db->commit()!==true||$db->inTransaction())throw new \RuntimeException('UC090 bank confirmation COMMIT unknown.');
            return ['case_id'=>$case,'evidence_id'=>$values['evidence_id'],
                'status'=>'CONFIRMED','reused'=>$reused,'payment_registered'=>false];
        }catch(\Throwable $e){
            if($db->inTransaction()){
                try{if($db->rollBack()!==true||$db->inTransaction())throw new \RuntimeException('rollback');}
                catch(\Throwable){throw new \RuntimeException('UC090 bank confirmation rollback unknown.',0,$e);}
            }
            if($commitAttempted)throw new \RuntimeException('UC090 bank confirmation outcome uncertain; inspect original request.',0,$e);
            throw $e;
        }
    }
}
