<?php
declare(strict_types=1);

/** Single active external receipt per authenticated workspace. Keep the
 * precise already-confirmed proof across a timeout; never create a second
 * command to resolve an uncertain outcome. */
final class ManualExternalTpvWorkspaceSession
{
    private const KEY='manual_external_tpv_workspace';
    private static function &state(array &$s,string $actor):array
    {
        if(($s[self::KEY]['actor']??null)!==$actor)$s[self::KEY]=['actor'=>$actor,'draft'=>null,'pending'=>null];
        return $s[self::KEY];
    }
    public static function pending(array &$s,string $actor):?array
    { $v=&self::state($s,$actor);return $v['pending']; }
    public static function current(array &$s,string $actor):?array
    {
        $p=self::pending($s,$actor);
        return $p===null?null:['token'=>$p['token'],'mode'=>$p['mode'],'order'=>$p['proof']['ds_order']??$p['proof']['order']];
    }
    public static function record(array &$s,string $actor,string $mode,array $proof,array $result):?string
    {
        $v=&self::state($s,$actor);
        if($v['pending']!==null)throw new RuntimeException('Recupera primer el cobrament enviat.',409);
        $v['draft']=null;
        $registered=($result['status']??null)==='REGISTERED';
        if(in_array($result['status']??null,['CONSUMED','AUTHORIZED','RECONCILED'],true)||$mode==='REVIEW'||($result['execution_available']??false)!==true)return null;
        if($mode==='ASSIGN'){
            if(!is_array($result['candidate']??null)||!is_string($result['uuid_payment']??null))return null;
            $confirmation=['candidate'=>$result['candidate'],'uuid_payment'=>$result['uuid_payment']];
        }else{
            if(!$registered&&(!is_string($result['fingerprint']??null)||!preg_match('/^[a-f0-9]{64}$/D',$result['fingerprint'])))return null;
            $confirmation=['fingerprint'=>$result['fingerprint']??null,'registered'=>$registered];
        }
        $token=bin2hex(random_bytes(32));
        $v['draft']=['token'=>$token,'mode'=>$mode,'proof'=>$proof,'confirmation'=>$confirmation,'expires'=>time()+600];
        return $token;
    }
    public static function reserve(array &$s,string $actor,string $token,bool $apply):array
    {
        $v=&self::state($s,$actor);
        $p=$v['pending'];
        if($p!==null){
            if(!hash_equals($p['token'],$token))throw new RuntimeException('Recupera primer l’operació enviada.',409);
            return $p;
        }
        if(!$apply){
            $completed=$v['completed']??null;
            if($completed!==null&&$completed['expires']>=time()&&hash_equals($completed['token'],$token))return $completed;
        }
        $p=$v['draft'];
        if(!$apply||$p===null||$p['expires']<time()||!hash_equals($p['token'],$token))
            throw new RuntimeException('La comprovació ha caducat. Torna a previsualitzar.',409);
        $v['pending']=$p;$v['draft']=null;
        return $p;
    }
    public static function complete(array &$s,string $actor,string $token,array $r):void
    {
        $v=&self::state($s,$actor);$p=$v['pending'];
        if($p===null||!hash_equals($p['token'],$token))return;
        if(($p['mode']==='ASSIGN'&&($r['status']??null)==='HISTORICAL_RECEIPT_COMMITTED'&&($r['uuid_payment']??null)===$p['confirmation']['uuid_payment'])
            ||($p['mode']==='CORRECT'&&($r['status']??null)==='CORRECTION_COMMITTED'&&is_string($r['uuid_payment']??null))
            ||($p['mode']==='REPORT_INDEPENDENT'&&in_array($r['status']??null,['AUTHORIZED','CONSUMED'],true))
            ||($p['mode']==='REPORT_INDEPENDENT_EXISTING'&&($r['status']??null)==='RECONCILED'&&is_string($r['uuid_factura']??null)&&$r['uuid_factura']===($p['proof']['native']['invoice_uuid']??null))
            ||(!in_array($p['mode'],['ASSIGN','CORRECT'],true)&&($r['status']??null)==='PROJECTED'&&is_string($r['uuid_payment']??null))){
            if(in_array($p['mode'],['REPORT_FIRST','REPORT_INVOICE','REPORT_INDEPENDENT_EXISTING'],true)){
                $p['expires']=time()+1800;$v['completed']=$p;
            }
            $v['pending']=null;
        }
    }
}
