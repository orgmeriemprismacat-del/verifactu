<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Private adapter boundary. Only an installed, authenticated bank integration
 * may supply the callable. It must verify final closure, unpaid AND non-payable
 * against the actual terminal contract. It must never map absence, timeouts,
 * browser returns, or locally supplied assertions to a final result.
 * No HTTP route, default provider, filesystem publisher or payment command.
 */
final class ExpiredRedsysRecoveryProducer
{
    /** @param callable(array): ?array $query Trusted bank adapter, not request input.
     * @return array{manifest:string,evidence:array<string,string>,unresolved:int}
     * Evidence must be committed to private custody before publishing manifest.
     */
    public static function collect(string $request,string $keyHex,string $merchant,string $environment,callable $query,?int $now=null):array
    {
        $now??=time();
        if(strlen($request)>262144||!ExpiredRedsysRecoveryProof::merchantCode($merchant)
            ||!in_array($environment,['development','production'],true)||!preg_match('/^[a-f0-9]{64}$/D',$keyHex)){
            throw new \RuntimeException('RECOVERY_PRODUCER_CONFIG_INVALID');
        }
        $batch=json_decode($request,true,24,JSON_THROW_ON_ERROR);
        $generated=ExpiredRedsysRecoveryProof::utc($batch['generated_at']??null);
        if(!is_array($batch)||($batch['version']??null)!==1||($batch['merchant_code']??null)!==$merchant
            ||($batch['environment']??null)!==$environment||!$generated||$generated->getTimestamp()>$now
            ||$generated->getTimestamp()<$now-ExpiredRedsysRecoveryProof::MAX_AGE
            ||!is_array($batch['orders']??null)||!array_is_list($batch['orders'])
            ||count($batch['orders'])>ExpiredRedsysRecoveryProof::MAX_BATCH){
            throw new \RuntimeException('RECOVERY_PRODUCER_REQUEST_INVALID');
        }
        $seen=[];$requests=[];
        foreach($batch['orders'] as $row){
            $expiry=ExpiredRedsysRecoveryProof::utc($row['expires_at']??null);
            if(!is_array($row)||!ExpiredRedsysRecoveryProof::order($row['ds_order']??null)
                ||!is_string($row['uuid_intent']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$row['uuid_intent'])
                ||!in_array($row['source_type']??null,ExpiredRedsysRecoveryProof::SOURCES,true)
                ||($row['currency']??null)!=='EUR'||!is_string($row['amount']??null)
                ||!preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$row['amount'])||$row['amount']==='0.00'
                ||!is_string($row['terminal']??null)||!preg_match('/^[0-9]{1,3}$/D',$row['terminal'])
                ||!$expiry||$expiry>$generated){
                throw new \RuntimeException('RECOVERY_PRODUCER_ORDER_INVALID');
            }
            $o='o:'.strtolower($row['ds_order']);$u='u:'.$row['uuid_intent'];
            if(isset($seen[$o])||isset($seen[$u]))throw new \RuntimeException('RECOVERY_PRODUCER_DUPLICATE');
            $seen[$o]=$seen[$u]=true;
            $requests[]=array_intersect_key($row,array_flip(['uuid_intent','ds_order','source_type','amount','currency','terminal','expires_at']))
                +['merchant_code'=>$merchant,'environment'=>$environment];
        }
        $orders=[];$evidence=[];$unresolved=0;
        foreach($requests as $row){
            $answer=$query($row);
            if($answer===null){++$unresolved;continue;}
            if(!is_array($answer))throw new \RuntimeException('RECOVERY_PRODUCER_ANSWER_INVALID');
            foreach(['ds_order','uuid_intent','source_type','amount','currency','terminal','merchant_code','environment'] as $key){
                if(($answer[$key]??null)!==$row[$key])throw new \RuntimeException('RECOVERY_PRODUCER_ANSWER_SCOPE');
            }
            if(($answer['outcome']??null)!=='FINAL_UNPAID'){++$unresolved;continue;}
            $verified=ExpiredRedsysRecoveryProof::utc($answer['verified_at']??null);
            $expiry=ExpiredRedsysRecoveryProof::utc($row['expires_at']);
            $bytes=$answer['authenticated_evidence']??null;
            if(!$verified||!$expiry||$verified<$expiry||!is_string($bytes)||$bytes===''||strlen($bytes)>2097152){
                throw new \RuntimeException('RECOVERY_PRODUCER_EVIDENCE_INVALID');
            }
            $digest=hash('sha256',$bytes);
            $evidence[$digest]=$bytes;
            $orders[]=array_intersect_key($answer,array_flip(['ds_order','uuid_intent','source_type','amount','currency','terminal',
                'outcome','verified_at','bank_final_closed','bank_verified_unpaid','bank_non_payable','bank_reference']))
                +['evidence_sha256'=>$digest];
        }
        $payload=json_encode(['version'=>1,'environment'=>$environment,'merchant_code'=>$merchant,
            'generated_at'=>gmdate('Y-m-d H:i:s',$now),'orders'=>$orders],JSON_THROW_ON_ERROR);
        $manifest=json_encode(['payload_b64'=>base64_encode($payload),
            'hmac_sha256'=>hash_hmac('sha256',ExpiredRedsysRecoveryProof::DOMAIN.$payload,hex2bin($keyHex))],JSON_THROW_ON_ERROR);
        // Reuse consumer validation, including all finality booleans and age.
        ExpiredRedsysRecoveryProof::authenticate($manifest,$keyHex,$merchant,
            static fn(string $hash):?string=>isset($evidence[$hash])?hash('sha256',$evidence[$hash]):null,$now,$environment);
        return ['manifest'=>$manifest,'evidence'=>$evidence,'unresolved'=>$unresolved];
    }
}
