<?php
declare(strict_types=1);
require_once __DIR__.'/Uc111PortalBalanceSignedProtocol.php';

/** Authenticated Moodle server -> WEB only, not for browser fetch. */
final class Uc111PortalBalancePrivateClient
{
    public function request(array $principal,string $id):array
    {
        if(getenv('UC111_PORTAL_BALANCE_ENABLED')!=='1') {
            throw new RuntimeException('UC111_BALANCE_DISABLED',503);
        }
        $data=Uc111PortalBalanceSignedProtocol::validate([
            'id_insc'=>$id,
            'moodle_origin'=>$principal['origin']??null,
            'moodle_user_id'=>$principal['user_id']??null,
            'moodle_username'=>$principal['username']??null,
        ]);
        $base=trim((string)getenv('UC111_BALANCE_WEB_BASE_URL'));
        Uc111PortalBalanceSignedProtocol::webOrigin($base,(string)getenv('SIF_ENV'));
        $secret=getenv('UC111_PORTAL_BALANCE_HMAC_SECRET');
        if(!is_string($secret)||!function_exists('curl_init'))throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
        $body=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $headers=Uc111PortalBalanceSignedProtocol::sign($body,$secret);
        $curl=curl_init(rtrim($base,'/').Uc111PortalBalanceSignedProtocol::PATH);
        if($curl===false)throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
        $lines=[];foreach($headers as $k=>$v)$lines[]=$k.': '.$v;
        $reply='';
        try{
            curl_setopt_array($curl,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$lines,
                CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$reply):int{
                    if(strlen($reply)+strlen($chunk)>32768)return 0;
                    $reply.=$chunk;return strlen($chunk);
                },
            ]);
            if(defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTPS')){
                curl_setopt($curl,CURLOPT_PROTOCOLS,CURLPROTO_HTTPS);
            }
            $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            if($ok===false||$status!==200)throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
        }finally{curl_close($curl);}
        $result=json_decode($reply,true);
        if(!is_array($result)||($result['ok']??null)!==true||!is_array($result['balance']??null)){
            throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
        }
        return $result['balance'];
    }
}
