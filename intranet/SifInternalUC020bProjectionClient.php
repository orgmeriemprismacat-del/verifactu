<?php

declare(strict_types=1);

/**
 * Intranet-only UC-020b HMAC client. Its caller supplies a CURRENT authenticated
 * actor/session/roles, never values from the browser body. It sends no quote,
 * documentary category, reason, filename, storage reference or payment token.
 */
final class SifInternalUC020bProjectionClient
{
    private const PATH='/api/discount-sensitive/projection.php';
    private const ACTIONS=[
        'inspect','bind-approved-amount','prepare','acknowledge','complete',
        'reconcile','reconcile-notification',
    ];

    public function __construct(
        private string $url, private string $keyId, private string $secret
    ) {
        $parsed=parse_url($url);
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED')!=='1'
            || !is_array($parsed)
            || ($parsed['scheme']??null)!=='https'
            || ($parsed['host']??null)!=='pay-dev.prisma.cat'
            || ($parsed['path']??null)!==self::PATH
            || isset($parsed['user'])||isset($parsed['pass'])
            || isset($parsed['query'])||isset($parsed['fragment'])
            || (isset($parsed['port'])&&$parsed['port']!==443)
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$keyId)!==1
            || strlen($secret)<32) {
            throw new RuntimeException('UC020b private projection transport not configured.',503);
        }
    }

    public function prepare(
        string $actor,array $roles,string $action,string $validation,
        string $businessId,?string $proof=null
    ):array {
        if(preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)!==1
            ||!in_array($action,self::ACTIONS,true)
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$validation)!==1
            ||preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$businessId)!==1
            ||!array_is_list($roles)||$roles===[]) {
            throw new RuntimeException('UC020b signed case request malformed.',422);
        }
        $unique=[];
        foreach($roles as $role){
            if(!is_string($role)
                ||preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1){
                throw new RuntimeException('UC020b current roles malformed.',401);
            }
            $unique[$role]=true;
        }
        if($action==='acknowledge'){
            if(!is_string($proof)||strlen($proof)<16||strlen($proof)>4096
                ||strpbrk($proof,"\0\r\n")!==false){
                throw new RuntimeException('UC020b reconfirmation capability invalid.',422);
            }
        }elseif($proof!==null){
            throw new RuntimeException('UC020b only reconfirmation accepts an opaque proof.',422);
        }
        $payload=['action'=>$action,'uuid_validation'=>$validation,'request_id'=>$businessId];
        if($action==='acknowledge')$payload['proof']=$proof;
        $body=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(strlen($body)>4096)throw new RuntimeException('UC020b signed payload too large.',422);
        $nonce=random_bytes(16);
        $nonce[6]=chr((ord($nonce[6])&0x0f)|0x40);
        $nonce[8]=chr((ord($nonce[8])&0x3f)|0x80);
        $transportId=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($nonce),4));
        $timestamp=(string)time();
        $rolesHeader=implode(',',array_keys($unique));
        $canonical=implode("\n",[
            'POST',self::PATH,$timestamp,$transportId,$actor,$rolesHeader,hash('sha256',$body),
        ]);
        return ['body'=>$body,'headers'=>[
            'Content-Type: application/json; charset=utf-8','Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,
            'X-SIF-Timestamp: '.$timestamp,
            'X-SIF-Request-Id: '.$transportId,
            'X-SIF-Actor-Id: '.$actor,
            'X-SIF-Actor-Roles: '.$rolesHeader,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
        ]];
    }

    public function call(
        string $actor,array $roles,string $action,string $validation,
        string $businessId,?string $proof=null
    ):array {
        $wire=$this->prepare($actor,$roles,$action,$validation,$businessId,$proof);
        if(!function_exists('curl_init')){
            throw new RuntimeException('UC020b secure transport unavailable.',503);
        }
        $curl=curl_init($this->url);
        if($curl===false)throw new RuntimeException('UC020b secure transport unavailable.',503);
        $response='';
        try{
            if(curl_setopt_array($curl,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$wire['body'],
                CURLOPT_HTTPHEADER=>$wire['headers'],
                CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,
                CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$response):int{
                    if(strlen($response)+strlen($chunk)>8192)return 0;
                    $response.=$chunk;return strlen($chunk);
                }
            ])!==true){
                throw new RuntimeException('UC020b secure transport options unavailable.',503);
            }
            if(curl_exec($curl)===false){
                throw new RuntimeException('UC020b private projection result uncertain; use same business request id.',503);
            }
            $http=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            try{$reply=json_decode($response,true,16,JSON_THROW_ON_ERROR);}
            catch(JsonException){throw new RuntimeException('UC020b projection response invalid.',503);}
            if($http!==200||!is_array($reply)||($reply['ok']??null)!==true
                ||!is_array($reply['result']??null)){
                throw new RuntimeException('UC020b projection not confirmed.',
                    in_array($http,[401,403,409,422,503],true)?$http:503);
            }
            $result=$reply['result'];
            if(($result['payment_enabled']??null)!==false
                ||($action!=='inspect' && ($result['request_id']??null)!==$businessId)
                ||!is_string($result['status']??null)
                ||!in_array($result['status'],[
                    'QUOTE_PREVIEW','APPROVED_AMOUNT_BOUND','WAITING_RECONFIRMATION','READY_FOR_WEB',
                    'DONE','NOTIFICATION_RECORDED',
                ],true)
                ||($action==='inspect'&&$result['status']!=='QUOTE_PREVIEW')
                ||($action==='bind-approved-amount'&&$result['status']!=='APPROVED_AMOUNT_BOUND')
                ||($action==='prepare'&&!in_array($result['status'],
                    ['WAITING_RECONFIRMATION','READY_FOR_WEB'],true))
                ||($action==='acknowledge'&&$result['status']!=='READY_FOR_WEB')
                ||in_array($action,['complete','reconcile'],true)
                    &&$result['status']!=='DONE'
                ||($action==='reconcile-notification'
                    &&$result['status']!=='NOTIFICATION_RECORDED')
                ||array_key_exists('personal_reason',$result)
                ||array_key_exists('evidence_ref',$result)) {
                throw new RuntimeException('UC020b response contract inconsistent.',409);
            }
            return $result;
        }finally{curl_close($curl);}
    }
}
