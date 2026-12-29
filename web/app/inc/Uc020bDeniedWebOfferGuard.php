<?php
declare(strict_types=1);

/** WEB display/preflight only. SIF still verifies both DONE journals before any bank intent. */
final class Uc020bDeniedWebOfferGuard
{
    public static function find(mysqli|WebReadOnlySession $db,int $id,int $payer,int $type,mixed $amount):?array
    {
        if(!in_array($type,[0,1],true)||$id<1||$payer<1)return null;
        if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)||getenv('SIF_UC020B_PROJECTION_DEV_ENABLED')!=='1')return null;
        if(getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'||getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1')
            throw new RuntimeException('UC020B_DENIAL_SIF_ONLY',409);
        $s=$db->prepare("SELECT i.ID,i.IDPAG,i.TIPUS_DESC,i.VALID_DESC,i.A_PAGAR,r.REQUEST_ID,r.UUID_VALIDATION,r.UUID_OPERATION,
            r.DECISION_CODE,r.PROPOSAL_SHA256,r.CONFIRMATION_SHA256,r.QUOTE_REVISION,r.OLD_NET,r.NEW_NET,
            r.VALID_DESC,r.TIPUS_DESC,r.RECORDED_AT_UTC,r.RECEIPT_SHA256
            FROM inscripcions i JOIN uc020b_web_projection_receipt r ON r.ID_INSC=i.ID
            WHERE i.ID=? AND i.IDPAG=? LIMIT 2");
        if($s===false)throw new RuntimeException('UC020B_DENIAL_WEB_LOOKUP_UNAVAILABLE',503);
        try{
            if(!$s->bind_param('ii',$id,$payer)||!$s->execute()||!$s->store_result())
                throw new RuntimeException('UC020B_DENIAL_WEB_LOOKUP_UNAVAILABLE',503);
            if($s->num_rows===0)return null;
            if($s->num_rows!==1)throw new RuntimeException('UC020B_DENIAL_WEB_AMBIGUOUS',409);
            if(!$s->bind_result($idRow,$payerRow,$typeRow,$validRow,$amountRow,$request,$validation,$operation,
                $decision,$proposal,$authorization,$revision,$old,$net,$valid,$target,$at,$digest)||!$s->fetch())
                throw new RuntimeException('UC020B_DENIAL_WEB_LOOKUP_UNAVAILABLE',503);
            return self::qualify(['ID'=>$idRow,'IDPAG'=>$payerRow,'TIPUS_DESC'=>$typeRow,'VALID_DESC'=>$validRow,'A_PAGAR'=>$amountRow],
                ['request_id'=>$request,'uuid_validation'=>$validation,'uuid_operation'=>$operation,'id_insc'=>(int)$idRow,
                    'decision'=>$decision,'proposal_sha256'=>$proposal,'confirmation_sha256'=>$authorization,'quote_revision'=>$revision,
                    'old_net'=>$old,'net'=>$net,'valid_desc'=>(int)$valid,'discount_type'=>(int)$target,'recorded_at_utc'=>$at],
                (string)$digest,$id,$payer,$type,$amount);
        }finally{$s->close();}
    }
    public static function qualify(array $row,array $receipt,string $digest,int $id,int $payer,int $type,mixed $amount):array
    {
        $expectedKeys=['request_id','uuid_validation','uuid_operation','id_insc','decision','proposal_sha256','confirmation_sha256',
            'quote_revision','old_net','net','valid_desc','discount_type','recorded_at_utc'];
        $actual=array_keys($receipt);$sorted=$expectedKeys;sort($actual);sort($sorted);
        if($actual!==$sorted||(int)($row['ID']??0)!==$id||(int)($row['IDPAG']??0)!==$payer
            ||!in_array($type,[0,1],true)||(string)($row['TIPUS_DESC']??'')!==(string)$type
            ||(string)($row['VALID_DESC']??'')!=='2'||($receipt['id_insc']??null)!==$id
            ||($receipt['decision']??null)!=='REJECTED'||($receipt['valid_desc']??null)!==2
            ||($receipt['discount_type']??null)!==$type)
            throw new RuntimeException('UC020B_DENIAL_WEB_BINDING_CHANGED',409);
        foreach(['uuid_validation','uuid_operation'] as $key)
            if(!is_string($receipt[$key])||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$receipt[$key]))
                throw new RuntimeException('UC020B_DENIAL_WEB_BINDING_CHANGED',409);
        foreach(['proposal_sha256','confirmation_sha256'] as $key)
            if(!is_string($receipt[$key])||!preg_match('/^[a-f0-9]{64}$/D',$receipt[$key]))
                throw new RuntimeException('UC020B_DENIAL_WEB_BINDING_CHANGED',409);
        if(!is_string($receipt['request_id'])||!preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$receipt['request_id'])
            ||!is_string($receipt['quote_revision'])||!preg_match('/^[A-Za-z0-9._:-]{2,80}$/D',$receipt['quote_revision']))
            throw new RuntimeException('UC020B_DENIAL_WEB_BINDING_CHANGED',409);
        $canonical=[];foreach($expectedKeys as $key)$canonical[$key]=$receipt[$key];
        if(!preg_match('/^[a-f0-9]{64}$/D',$digest)||!hash_equals($digest,hash('sha256',json_encode($canonical,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))))
            throw new RuntimeException('UC020B_DENIAL_WEB_RECEIPT_CHANGED',409);
        $net=self::cents($receipt['net']);
        if($net<=0||self::cents($receipt['old_net'])<=0||self::cents($row['A_PAGAR']??null)!==$net||self::cents($amount)!==$net)
            throw new RuntimeException('UC020B_DENIAL_WEB_PRICE_CHANGED',409);
        return ['target_type'=>$type,'request_id'=>$receipt['request_id'],'amount'=>$receipt['net'],'source'=>'UC020B_WEB_DENIAL_PREVIEW_ONLY'];
    }
    private static function cents(mixed $raw):int
    {
        if((!is_string($raw)&&!is_int($raw))||!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',(string)$raw))
            throw new RuntimeException('UC020B_DENIAL_WEB_AMOUNT_INVALID',409);
        [$whole,$decimal]=array_pad(explode('.',(string)$raw,2),2,'');
        return (int)$whole*100+(int)str_pad($decimal,2,'0');
    }
}
