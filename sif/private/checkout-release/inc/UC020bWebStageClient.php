<?php
declare(strict_types=1);
require_once __DIR__ . '/WebRuntimeSecrets.php';

/** Backend-only HMAC transport for provisional WEB→SIF commercial staging. */
final class UC020bWebStageClient
{
    private const PATH='/api/discount-sensitive/stage-pending.php';
    private const WEB_STAGE_ACTOR='web-uc020b';
    private const WEB_STAGE_ROLE='WEB_PENDING_OPERATOR';

    public function __construct(
        private string $url,private string $keyId,private string $secret,
        private string $actor,private array $roles
    ){
        $p=parse_url($url);
        if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            ||WebRuntimeSecrets::databaseValue('WEB_DB_NAME')!==(getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
            ||getenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED')!=='1'
            ||!is_array($p)||($p['scheme']??null)!=='https'
            ||($p['host']??null)!==(getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat')
            ||($p['path']??null)!==self::PATH
            ||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])
            ||(isset($p['port'])&&$p['port']!==443)
            ||preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$keyId)!==1
            ||strlen($secret)<32||preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)!==1
            ||$roles===[]){
            throw new RuntimeException('UC020b signed WEB→SIF stage is not configured.',503);
        }
        foreach($roles as $role){
            if(!is_string($role)||preg_match('/^[A-Z][A-Z0-9_.:-]{0,63}$/D',$role)!==1){
                throw new RuntimeException('UC020b stage role invalid.',503);
            }
        }
    }

    public static function fromEnvironment():self{
        return new self(
            (string)(getenv('WEB_UC020B_SIF_STAGE_URL')?:''),
            (string)(getenv('SIF_INTERNAL_API_KEY_ID')?:''),
            (string)(getenv('SIF_INTERNAL_API_SECRET')?:''),
            self::WEB_STAGE_ACTOR,
            [self::WEB_STAGE_ROLE]
        );
    }

    /** Useful for deterministic offline signature tests, never send headers to browser. */
    public function prepare(int $idInsc,string $requestHash):array
    {
        if($idInsc<1||$idInsc>2147483647
            ||preg_match('/^[a-f0-9]{64}$/D',$requestHash)!==1){
            throw new RuntimeException('UC020b signed stage binding invalid.',422);
        }
        $body=json_encode(['action'=>'stage','id_insc'=>$idInsc,'request_hash'=>$requestHash],
            JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $random=random_bytes(16);
        $random[6]=chr((ord($random[6])&15)|64);
        $random[8]=chr((ord($random[8])&63)|128);
        $transport=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($random),4));
        $timestamp=(string)time();
        $roles=implode(',',array_values(array_unique($this->roles)));
        $canonical=implode("\n",['POST',self::PATH,$timestamp,$transport,
            $this->actor,$roles,hash('sha256',$body)]);
        return ['body'=>$body,'headers'=>[
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json','X-SIF-Key-Id: '.$this->keyId,
            'X-SIF-Timestamp: '.$timestamp,'X-SIF-Request-Id: '.$transport,
            'X-SIF-Actor-Id: '.$this->actor,'X-SIF-Actor-Roles: '.$roles,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
        ]];
    }

    /** No identity, PII, discount eligibility or secret enters client body. */
    public function stage(int $idInsc,string $requestHash):array
    {
        $signed=$this->prepare($idInsc,$requestHash);
        if(!function_exists('curl_init'))throw new RuntimeException('UC020b signed transport unavailable.',503);
        $curl=curl_init($this->url);
        if($curl===false)throw new RuntimeException('UC020b signed transport unavailable.',503);
        $result='';
        try{
            if (curl_setopt_array($curl,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$signed['body'],
                CURLOPT_HTTPHEADER=>$signed['headers'],
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>20,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$result):int{
                    if(strlen($result)+strlen($chunk)>4096)return 0;
                    $result.=$chunk;return strlen($chunk);
                }
            ]) !== true) {
                // A partial cURL option failure is not permission to send
                // using the extension's defaults (TLS/redirect/body limits).
                throw new RuntimeException('UC020b signed transport configuration unavailable.',503);
            }
            if(curl_exec($curl)===false){
                throw new RuntimeException('UC020b stage transport uncertain; retry the same WEB capability.',503);
            }
            $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            try{$response=json_decode($result,true,16,JSON_THROW_ON_ERROR);}
            catch(JsonException $e){throw new RuntimeException('UC020b signed stage response invalid.',503);}
            if($status!==200||!is_array($response)||($response['ok']??null)!==true
                ||!is_array($response['result']??null)){
                throw new RuntimeException('UC020b SIF operation staging not confirmed.',
                    in_array($status,[401,403,409,422,503],true)?$status:503);
            }
            return self::verifiedResponse($response['result'],$idInsc);
        }finally{curl_close($curl);}
    }
    /** Public for deterministic negative tests; this never authorizes payment. */
    public static function verifiedResponse(mixed $op,int $idInsc):array
    {
        if(!is_array($op)
            ||!is_string($op['uuid_operation']??null)
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$op['uuid_operation'])!==1
            ||($op['subject_party_key']??null)!=='INSCRIPCIO:'.$idInsc
            ||($op['id_insc']??null)!==$idInsc
            ||!is_bool($op['idempotency_reused']??null)
            // Canonical UC020b staging is only PENDING_VALIDATION.
            // A deny-list can miss an unrecognized terminal/revoked status
            // and incorrectly report it to the WEB buyer as STAGED.
            ||($op['status']??null)!=='PENDING_VALIDATION'
            ||($op['sif_case_created']??null)!==false
            ||($op['payment_enabled']??null)!==false
            ||($op['fiscal_authorized']??null)!==false){
            throw new RuntimeException('UC020b SIF staging binding inconsistent.',409);
        }
        return ['uuid_operation'=>$op['uuid_operation'],'id_insc'=>$idInsc,
            'status'=>'SIF_OPERATION_STAGED','idempotency_reused'=>$op['idempotency_reused'],
            'sif_case_created'=>false,'payment_enabled'=>false,'fiscal_authorized'=>false];
    }

}
