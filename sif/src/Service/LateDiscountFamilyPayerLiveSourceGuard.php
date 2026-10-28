<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Fail closed when an original UC090 payer lot changes after the frozen allocation. */
final class LateDiscountFamilyPayerLiveSourceGuard
{
    public function assert(\PDO $db,int $idInsc,array $slice):void
    {
        $this->inspect($db,$idInsc,$slice);
    }

    /**
     * Produces a locked, exact and ordered snapshot for an independently
     * authorized settlement orchestrator. It is NEVER money authority.
     */
    public function inspect(\PDO $db,int $idInsc,array $slice):array
    {
        LateDiscountFamilyData::transaction($db);
        $idInsc=LateDiscountFamilyData::id($idInsc);
        if(($slice['status']??null)!=='FAMILY_PAYER_SCOPE_PRIVATE_REVIEW_REQUIRED'
            ||($slice['financial_effect_authorized']??null)!==false
            ||($slice['payer_consent_verified']??null)!==false
            ||!is_array($slice['selected_fund_lots']??null)
            ||!array_is_list($slice['selected_fund_lots'])
            ||$slice['selected_fund_lots']===[]
            ||count($slice['selected_fund_lots'])>300) {
            throw new \DomainException('UC090 live source requires bounded non-executable lots.');
        }
        $payer=$slice['payer_party_key']??null;
        if(!is_string($payer)||preg_match('/^verified-receipt-[a-f0-9]{64}$/D',$payer)!==1){
            throw new \DomainException('UC090 source has no independently verified payer.');
        }
        $lots=$slice['selected_fund_lots'];
        usort($lots,static fn(array $a,array $b):int=>strcmp(
            (string)($a['uuid_movement']??''),(string)($b['uuid_movement']??'')));
        $seen=[];$verified=[];$sum=0;$exact=[];
        foreach($lots as $lot){
            if(!is_array($lot)||array_keys($lot)!==['uuid_movement','line_ref','return_cents']){
                throw new \DomainException('UC090 source lot fields changed.');
            }
            $uuid=LateDiscountFamilyData::uuid($lot['uuid_movement']);
            $cents=LateDiscountFamilyData::integer($lot['return_cents'],99999999999);
            if($cents<1||isset($seen[$uuid]))throw new \DomainException('UC090 duplicated or empty lot.');
            $seen[$uuid]=true;
            $row=LateDiscountFamilyData::one($db,
                'SELECT m.UUID_MOVEMENT,m.UUID_PAYMENT,m.UUID_FACTURA,m.ID_FACTURA_LINIA,'
                .'m.ID_INSC_DESTI,m.ID_INSC_ORIGEN,m.MOVEMENT_TYPE,m.IMPORT,m.CURRENCY,'
                .'p.TIPUS_MOVIMENT AS PAYMENT_TYPE,p.ESTAT AS PAYMENT_STATUS '
                .'FROM enrollment_fund_movement m JOIN payment_transaction p '
                .'ON p.UUID_PAYMENT=m.UUID_PAYMENT WHERE m.UUID_MOVEMENT=? LIMIT 2 FOR UPDATE',[$uuid]);
            if($row===null||($row['UUID_MOVEMENT']??null)!==$uuid
                ||($row['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
                ||($row['CURRENCY']??null)!=='EUR'
                ||(string)($row['ID_INSC_DESTI']??'')!==(string)$idInsc
                ||($row['ID_INSC_ORIGEN']??null)!==null
                ||($row['PAYMENT_TYPE']??null)!=='CHARGE'
                ||($row['PAYMENT_STATUS']??null)!=='CONFIRMED'){
                throw new \DomainException('UC090 original owner receipt is not confirmed or attributable.');
            }
            $line=LateDiscountFamilyData::uuid($row['UUID_FACTURA']??null).':'
                .LateDiscountFamilyData::id($row['ID_FACTURA_LINIA']??null);
            if(($lot['line_ref']??null)!==$line
                ||LateDiscountFamilyData::cents($row['IMPORT']??null)<$cents){
                throw new \DomainException('UC090 source invoice, amount or line drifted.');
            }
            if(LateDiscountFamilyData::rows($db,
                "SELECT UUID_MOVEMENT FROM enrollment_fund_movement "
                ."WHERE REVERSES_UUID_MOVEMENT=? AND MOVEMENT_TYPE='REVERSAL' "
                ."ORDER BY ID LIMIT 2 FOR UPDATE",[$uuid],1)!==[]){
                throw new \DomainException('UC090 original receipt was reversed.');
            }
            if(LateDiscountFamilyData::rows($db,
                "SELECT p.UUID_MOVEMENT,p.IMPORT FROM enrollment_fund_movement_provenance p "
                ."WHERE p.UUID_SOURCE_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES' "
                ."ORDER BY p.ID LIMIT 301 FOR UPDATE",[$uuid])!==[]){
                throw new \DomainException('UC090 original receipt was already consumed.');
            }
            $payment=LateDiscountFamilyData::uuid($row['UUID_PAYMENT']??null);
            if(!isset($verified[$payment])){
                $v=(new LateDiscountVerifiedReceiptPayerReader())->inspect($db,$payment,$idInsc);
                if(($v['status']??null)!=='RECEIPT_PAYER_PROVIDER_OR_ACCOUNTING_VERIFIED'
                    ||($v['bank_payer_verified']??null)!==true
                    ||($v['payer_party_key']??null)!==$payer
                    ||($v['payer_consent_verified']??null)!==false){
                    throw new \DomainException('UC090 independent bank/accounting owner changed.');
                }
                $verified[$payment]=true;
            }
            $exact[]=[
                'uuid_movement'=>$uuid,
                'uuid_payment'=>$payment,
                'uuid_factura'=>LateDiscountFamilyData::uuid($row['UUID_FACTURA']),
                'invoice_line_id'=>LateDiscountFamilyData::id($row['ID_FACTURA_LINIA']),
                'line_ref'=>$line,
                'payer_party_key'=>$payer,
                'return_cents'=>$cents
            ];
            $sum+=$cents;
            if($sum>99999999999)throw new \DomainException('UC090 source sum exceeds allowed cents.');
        }
        if($sum!==($slice['candidate_cents']??null)){
            throw new \DomainException('UC090 current receipts differ from frozen payer amount.');
        }
        return [
            'status'=>'FAMILY_ORIGINAL_PAYER_LOTS_LOCKED_VERIFIED',
            'source_scope_fingerprint'=>LateDiscountFamilyData::digest([
                'version'=>'UC090_FAMILY_ORIGINAL_LOT_SCOPE_V1',
                'payer'=>$payer,'id_insc'=>$idInsc,'lots'=>$exact
            ]),
            'payer_party_key'=>$payer,
            'candidate_cents'=>$sum,
            'original_lots'=>$exact,
            'payer_consent_verified'=>false,
            'financial_effect_authorized'=>false,
            'settlement_ready'=>false,
        ];
    }
}
