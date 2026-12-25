<?php
declare(strict_types=1);
/** Opaque discovery/preview binding; never trust browser source IDs on confirm. */
final class ManualWorkspaceSpecialistSession
{
    private const KEY='manual_specialist_workspace';
    private static function uuid():string
    {
        $b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4));
    }
    private static function &state(array &$session,string $actor):array
    {
        if(($session[self::KEY]['actor']??null)!==$actor)$session[self::KEY]=['actor'=>$actor,'search'=>null,'preview'=>null,'pending'=>null];
        return $session[self::KEY];
    }
    public static function remember(array &$session,string $actor,string $search,array $items):void
    {
        $s=&self::state($session,$actor);
        $s['search']=['id'=>$search,'expires'=>time()+900,'items'=>array_map(static fn($x)=>['kind'=>$x['kind'],'id'=>$x['id']],$items)];
        $s['preview']=null;
    }
    public static function resolve(array &$session,string $actor,string $search,string $kind,int $id):void
    {
        $s=&self::state($session,$actor);$b=$s['search'];
        if(!$b||$b['id']!==$search||$b['expires']<time()||!in_array(['kind'=>$kind,'id'=>$id],$b['items'],true))
            throw new RuntimeException('Torna a cercar l’operació especialista.',409);
    }
    public static function preview(array &$session,string $actor,array $request,array $result):?string
    {
        $s=&self::state($session,$actor);$s['preview']=null;
        if($s['pending']!==null||($result['execution_available']??null)!==true)return null;
        $id=self::uuid();$s['preview']=['id'=>$id,'expires'=>time()+600,'request'=>$request,'fingerprint'=>$result['fingerprint'],'mail'=>$result['mail_previews']??null];
        return $id;
    }
    public static function reserve(array &$session,string $actor,string $id,mixed $destination):array
    {
        $s=&self::state($session,$actor);$p=$s['preview'];
        if($s['pending']!==null||!$p||$p['id']!==$id||$p['expires']<time())throw new RuntimeException('Previsualització especialista caducada o comanda pendent.',409);
        $delivery=null;
        if($p['request']['operation']==='ISSUE'){
            if(!in_array($destination,['GESTIO','CONTACT'],true)||!isset($p['mail'][$destination]['fingerprint']))
                throw new InvalidArgumentException('Confirma el destinatari del correu.',422);
            $delivery=['destination'=>$destination,'fingerprint'=>$p['mail'][$destination]['fingerprint']];
        }elseif($destination!==null)throw new InvalidArgumentException('El cobrament no és una emissió.',422);
        $s['pending']=$id;$s['preview']=null;
        return array_replace($p['request'],['action'=>'CONFIRM_SPECIALIST_WORKSPACE'])+
            ['command_id'=>$id,'fingerprint'=>$p['fingerprint'],'delivery'=>$delivery,'confirmed'=>true];
    }
    public static function pending(array &$session,string $actor):?string
    { $s=&self::state($session,$actor);return $s['pending']; }
    public static function reconcile(array &$session,string $actor,array $result):void
    {
        $s=&self::state($session,$actor);
        if($s['pending']!==null&&($result['command_id']??null)===$s['pending']&&($result['status']??null)==='SPECIALIST_COMMITTED')$s['pending']=null;
    }
}
