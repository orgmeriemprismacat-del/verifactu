<?php

declare(strict_types=1);

/** DEV-only internal HMAC client for UC-020b pending case registration. */
final class SifInternalSensitiveDiscountIntakeClient
{
    private const PATH='/api/discount-sensitive/intake.php';

    public function __construct(private string $url,private string $keyId,private string $secret)
    {
        $p=parse_url($url);
        if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC020B_INTAKE_DEV_ENABLED')!=='1'
            || !is_array($p) || ($p['scheme']??'')!=='https'
            || ($p['host']??'')!==(getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat')
            || ($p['path']??'')!==self::PATH
            || isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])
            || (isset($p['port'])&&$p['port']!==443)
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$keyId)!==1
            || strlen($secret)<32) {
            throw new \RuntimeException('UC020b private intake client not configured.',503);
        }
    }

    /** Deterministic shape; transport nonce/signature change per attempt. */
    public function prepare(string $actor,array $roles,array $payload):array
    {
        if(!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)||$roles===[]) {
            throw new \RuntimeException('UC020b authenticated actor unavailable.',401);
        }
        $normalized=[];
        foreach($roles as $role) {
            if(!is_string($role)||preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1) {
                throw new \RuntimeException('UC020b signed roles invalid.',401);
            }
            $normalized[$role]=true;
        }
        $keys=array_keys($payload);sort($keys);
        if($keys!==['action','discount_type','request_id','subject_party_key','uuid_operation']
            || ($payload['action']??null)!=='request') {
            throw new \RuntimeException('UC020b intake body is not allowlisted.',422);
        }
        $body=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(strlen($body)>4096)throw new \RuntimeException('UC020b intake body too large.',422);
        $random=random_bytes(16);
        $random[6]=chr((ord($random[6])&0x0f)|0x40);
        $random[8]=chr((ord($random[8])&0x3f)|0x80);
        $transportId=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($random),4));
        $timestamp=(string)time();
        $rolesHeader=implode(',',array_keys($normalized));
        $canonical=implode("\n",[
            'POST',self::PATH,$timestamp,$transportId,$actor,$rolesHeader,hash('sha256',$body)
        ]);
        return ['body'=>$body,'headers'=>[
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,
            'X-SIF-Timestamp: '.$timestamp,
            'X-SIF-Request-Id: '.$transportId,
            'X-SIF-Actor-Id: '.$actor,
            'X-SIF-Actor-Roles: '.$rolesHeader,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
        ]];
    }

    public function register(string $actor,array $roles,array $request):array
    {
        $prepared=$this->prepare($actor,$roles,$request);
        if(!function_exists('curl_init'))throw new \RuntimeException('UC020b signed transport unavailable.',503);
        $curl=curl_init($this->url);
        if($curl===false)throw new \RuntimeException('UC020b signed transport unavailable.',503);
        $response='';
        try {
            curl_setopt_array($curl,[
                CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$prepared['body'],
                CURLOPT_HTTPHEADER=>$prepared['headers'],
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$response):int{
                    if(strlen($response)+strlen($chunk)>8192)return 0;
                    $response.=$chunk;return strlen($chunk);
                }
            ]);
            if(curl_exec($curl)===false) {
                throw new \RuntimeException('UC020b transport uncertain; retry the same business request id.',503);
            }
            $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            try{$body=json_decode($response,true,16,JSON_THROW_ON_ERROR);}
            catch(\JsonException $e){throw new \RuntimeException('UC020b intake response unavailable.',503);}
            if($status!==200||!is_array($body)||($body['ok']??null)!==true
                || !is_array($body['result']??null)) {
                throw new \RuntimeException('UC020b intake was not confirmed.',
                    in_array($status,[401,403,409,422,503],true)?$status:503);
            }
            $result=$body['result'];
            if(($result['status']??null)!=='PENDING'
                || !is_string($result['uuid_validation']??null)
                || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$result['uuid_validation'])!==1
                || ($result['commercial_applied']??null)!==false
                || ($result['payment_enabled']??null)!==false
                || !is_bool($result['idempotency_reused']??null)) {
                throw new \RuntimeException('UC020b durable case response inconsistent.',409);
            }
            return [
                'uuid_validation'=>$result['uuid_validation'],
                'status'=>'PENDING',
                'idempotency_reused'=>$result['idempotency_reused'],
                'commercial_applied'=>false,'payment_enabled'=>false,
            ];
        }finally{curl_close($curl);}
    }
}
