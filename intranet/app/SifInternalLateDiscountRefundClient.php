<?php

declare(strict_types=1);

/** Staff HMAC transport to the independent bank-confirmed REFUND SIF boundary. */
final class SifInternalLateDiscountRefundClient
{
    private const PATH='/api/late-discount/settle-refund.php';

    public function __construct(private string $keyId,private string $secret)
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || strlen($secret)<32
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$keyId)!==1) {
            throw new RuntimeException('UC090_REFUND_TRANSPORT_DISABLED',503);
        }
    }

    public function prepare(string $actor,array $roles,array $payload):array
    {
        if (preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)!==1
            || !in_array($payload['action']??null,['preview','confirm','status'],true)) {
            throw new InvalidArgumentException('UC090_REFUND_TRANSPORT_INVALID',422);
        }
        $expected=['action','case_id'];
        if ($payload['action']==='confirm')array_push($expected,'request_id','expected_fingerprint');
        elseif($payload['action']==='status')$expected[]='request_id';
        $actual=array_keys($payload);
        sort($expected,SORT_STRING);sort($actual,SORT_STRING);
        if ($expected!==$actual || !is_string($payload['case_id']??null)
            || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D',$payload['case_id'])!==1) {
            throw new InvalidArgumentException('UC090_REFUND_FORBIDDEN_FIELDS',422);
        }
        if ($payload['action']!=='preview'
            && (!is_string($payload['request_id']??null)
                || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                    $payload['request_id'])!==1)) {
            throw new InvalidArgumentException('UC090_REFUND_IDEMPOTENCY_REQUIRED',422);
        }
        if ($payload['action']==='confirm'
            && (!is_string($payload['expected_fingerprint']??null)
                || preg_match('/^[a-f0-9]{64}$/D',$payload['expected_fingerprint'])!==1)) {
            throw new InvalidArgumentException('UC090_REFUND_PREVIEW_REQUIRED',422);
        }
        $claims=[];
        foreach($roles as $role){
            if (!is_string($role)
                || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1) {
                throw new RuntimeException('UC090_REFUND_UNTRUSTED_ROLE',403);
            }
            $claims[$role]=true;
        }
        $joined=implode(',',array_keys($claims));
        if ($joined==='' || strlen($joined)>500) {
            throw new RuntimeException('UC090_REFUND_STAFF_ROLE_REQUIRED',403);
        }
        $body=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        if (strlen($body)>2048)throw new InvalidArgumentException('UC090_REFUND_REQUEST_TOO_LARGE',422);
        $b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);
        $h=bin2hex($b);
        $id=substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
        $at=(string)time();
        $mac=hash_hmac('sha256',implode("\n",
            ['POST',self::PATH,$at,$id,$actor,$joined,hash('sha256',$body)]),$this->secret);
        return ['body'=>$body,'headers'=>[
            'Content-Type: application/json; charset=utf-8','Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,'X-SIF-Timestamp: '.$at,
            'X-SIF-Request-Id: '.$id,'X-SIF-Actor-Id: '.$actor,
            'X-SIF-Actor-Roles: '.$joined,'X-SIF-Signature: '.$mac,
        ]];
    }

    public function call(string $actor,array $roles,array $payload):array
    {
        $request=$this->prepare($actor,$roles,$payload);
        if (!function_exists('curl_init'))throw new RuntimeException('UC090_REFUND_HTTPS_DISABLED',503);
        $curl=curl_init((getenv('SIF_ENV') === 'preproduction' ? 'https://pay-pre.prisma.cat' : 'https://pay-dev.prisma.cat').self::PATH);
        if ($curl===false)throw new RuntimeException('UC090_REFUND_HTTPS_DISABLED',503);
        $answer='';
        try {
            if (!curl_setopt_array($curl,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request['body'],
                CURLOPT_HTTPHEADER=>$request['headers'],
                CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,
                CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($h,string $part)use(&$answer):int{
                    if(strlen($answer)+strlen($part)>8192)return 0;
                    $answer.=$part;return strlen($part);
                },
            ]) || curl_exec($curl)===false) {
                throw new RuntimeException('UC090_REFUND_ACK_UNKNOWN_USE_SAME_REQUEST',503);
            }
            $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            $json=json_decode($answer,true,16,JSON_THROW_ON_ERROR);
            if ($status!==200 || !is_array($json)
                || ($json['ok']??null)!==true || !is_array($json['result']??null)) {
                throw new RuntimeException('UC090_REFUND_ACK_REVIEW_REQUIRED',
                    in_array($status,[401,403,409,422,503],true)?$status:503);
            }
            return $json['result'];
        } finally {curl_close($curl);}
    }
}
