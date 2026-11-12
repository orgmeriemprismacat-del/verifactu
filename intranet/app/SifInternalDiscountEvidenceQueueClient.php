<?php
declare(strict_types=1);
/** Narrow internal queue reader; case grants are rechecked by SIF. */
final class SifInternalDiscountEvidenceQueueClient
{
    public function __construct(private string $environment,private string $keyId,private string $secret)
    {
        if(!in_array($environment,['development','preproduction'],true)
            ||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$keyId)||strlen($secret)<32){
            throw new RuntimeException('UC116_QUEUE_CLIENT_CONFIG_INVALID',503);
        }
    }
    public function prepare(string $actor,array $roles,?string $after):array
    {
        if($after!==null&&!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$after))throw new InvalidArgumentException('UC116_QUEUE_CURSOR_INVALID');
        return $this->preparePayload($actor,$roles,['action'=>'list','after'=>$after]);
    }
    public function prepareLookup(string $actor,array $roles,int $id):array
    {
        if($id<1||$id>2147483647)throw new InvalidArgumentException('UC116_LOOKUP_ID_INVALID');
        return $this->preparePayload($actor,$roles,['action'=>'lookup','id_insc'=>$id]);
    }
    private function preparePayload(string $actor,array $roles,array $payload):array
    {
        $hosts=['development'=>'pay-dev.prisma.cat','preproduction'=>'pay-pre.prisma.cat'];
        $path='/api/discount-evidence/queue.php';
        if(!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)||$roles===[])throw new RuntimeException('UC116_QUEUE_ACTOR_INVALID',401);
        foreach($roles as $role)if(!is_string($role)||!preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role))throw new RuntimeException('UC116_QUEUE_ROLE_INVALID',401);
        $body=json_encode($payload,JSON_THROW_ON_ERROR);
        $roles=array_values(array_unique($roles));$joined=implode(',',$roles);
        if(strlen($joined)>500)throw new RuntimeException('UC116_QUEUE_ROLES_TOO_LONG',401);
        $random=random_bytes(16);$random[6]=chr((ord($random[6])&15)|64);$random[8]=chr((ord($random[8])&63)|128);
        $nonce=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($random),4));
        $timestamp=(string)time();
        $canonical=implode("\n",['POST',$path,$timestamp,$nonce,$actor,$joined,hash('sha256',$body)]);
        $headers=['Content-Type: application/json','Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,'X-SIF-Timestamp: '.$timestamp,
            'X-SIF-Request-Id: '.$nonce,'X-SIF-Actor-Id: '.$actor,
            'X-SIF-Actor-Roles: '.$joined,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret)];
        return ['url'=>'https://'.$hosts[$this->environment].$path,'body'=>$body,'headers'=>$headers];
    }
    public function call(string $actor,array $roles,?string $after):array
    {
        return $this->send($this->prepare($actor,$roles,$after));
    }
    public function lookup(string $actor,array $roles,int $id):array
    {
        $result=$this->send($this->prepareLookup($actor,$roles,$id));
        $keys=array_keys($result);sort($keys);
        if($keys!==['id_insc','uuid_validation']||($result['id_insc']??null)!==$id
            ||!is_string($result['uuid_validation']??null)
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$result['uuid_validation'])!==1)
            throw new RuntimeException('UC116_LOOKUP_RESPONSE_INVALID',503);
        return $result;
    }
    private function send(array $prepared):array
    {
        if(!function_exists('curl_init'))throw new RuntimeException('UC116_QUEUE_TLS_TRANSPORT_UNAVAILABLE',503);
        $handle=curl_init($prepared['url']);
        if($handle===false)throw new RuntimeException('UC116_QUEUE_TLS_TRANSPORT_UNAVAILABLE',503);
        $response='';
        try {
            curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$prepared['body'],CURLOPT_HTTPHEADER=>$prepared['headers'],
                CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($h,string $chunk)use(&$response):int{
                    if(strlen($response)+strlen($chunk)>100000)return 0;
                    $response.=$chunk;return strlen($chunk);
                }]);
            if(curl_exec($handle)===false||curl_getinfo($handle,CURLINFO_RESPONSE_CODE)!==200)
                throw new RuntimeException('UC116_QUEUE_NOT_CONFIRMED',503);
            $data=json_decode($response,true,12,JSON_THROW_ON_ERROR);
            if(!is_array($data)||($data['ok']??null)!==true||!is_array($data['result']??null))
                throw new RuntimeException('UC116_QUEUE_RESPONSE_INVALID',503);
            return $data['result'];
        }finally{curl_close($handle);}
    }
}
