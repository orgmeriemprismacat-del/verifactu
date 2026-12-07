<?php
declare(strict_types=1);

/** Backend-only client: callers must authenticate session, CSRF and case first. */
final class SifInternalDiscountEvidenceClient
{
    private const PATH='/api/discount-evidence/manage.php';
    public function __construct(private string $url,private string $keyId,private string $secret,private string $environment)
    {
        $expected=['development'=>'pay-dev.prisma.cat','preproduction'=>'pay-pre.prisma.cat','production'=>'pay.prisma.cat'];
        $p=parse_url($url);
        if(!is_array($p)||($p['scheme']??'')!=='https'||($p['host']??'')!==($expected[$environment]??null)
            ||($p['path']??'')!==self::PATH||isset($p['user'])||isset($p['pass'])
            ||isset($p['query'])||isset($p['fragment'])||isset($p['port'])&&$p['port']!==443
            ||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$keyId)||strlen($secret)<32)
            throw new RuntimeException('UC116 internal endpoint is not configured safely.',503);
    }
    /** Public for deterministic signing tests; never expose this through HTTP. */
    public function prepare(string $actor,array $roles,array $payload): array
    {
        if(!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)||$roles===[])
            throw new RuntimeException('Invalid UC116 authenticated actor.',401);
        $roles=array_values(array_unique($roles));
        foreach($roles as $r)if(!is_string($r)||!preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$r))throw new RuntimeException('Invalid UC116 actor role.',401);
        if(!in_array($payload['action']??null,['submit','preview','download','resolve',
            'prepare-enrollment','review-state','resolve-without-evidence','payment-access'],true))throw new InvalidArgumentException('Unknown UC116 action.');
        $body=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(strlen($body)>3000000)throw new InvalidArgumentException('UC116 request is too large.');
        $random=random_bytes(16);$random[6]=chr((ord($random[6])&0x0f)|0x40);$random[8]=chr((ord($random[8])&0x3f)|0x80);
        $id=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($random),4));$time=(string)time();$joined=implode(',',$roles);
        if(strlen($joined)>500)throw new RuntimeException('UC116 actor roles are too long.',401);
        $canonical=implode("\n",['POST',self::PATH,$time,$id,$actor,$joined,hash('sha256',$body)]);
        return ['body'=>$body,'headers'=>[
            'Content-Type: application/json; charset=utf-8','Accept: application/json',
            'X-SIF-Key-Id: '.$this->keyId,'X-SIF-Timestamp: '.$time,'X-SIF-Request-Id: '.$id,
            'X-SIF-Actor-Id: '.$actor,'X-SIF-Actor-Roles: '.$joined,
            'X-SIF-Signature: '.hash_hmac('sha256',$canonical,$this->secret),
        ]];
    }
    /**
     * Bounded, privacy-safe description of a malformed upstream reply.
     * This must not return any response bytes, headers or document metadata.
     */
    public static function invalidJsonShape(string $body, mixed $contentType): string
    {
        $media = is_string($contentType)
            ? strtolower(trim(explode(';', $contentType, 2)[0])) : '';
        $mime = match (true) {
            $media === 'application/json' || str_ends_with($media, '+json') => 'JSON',
            $media === 'text/html' || $media === 'application/xhtml+xml' => 'HTML',
            $media === 'text/plain' => 'TEXT',
            $media === '' => 'UNKNOWN',
            default => 'OTHER',
        };
        $prefix = ltrim(substr($body, 0, 256));
        $shape = match (true) {
            $body === '' || trim($body) === '' => 'EMPTY',
            str_starts_with($body, "\xEF\xBB\xBF") => 'UTF8_BOM',
            preg_match('/^<!doctype\\s+html|^<html\\b/i', $prefix) === 1 => 'HTML_PAGE',
            str_starts_with($prefix, '<') => 'MARKUP_PREFIX',
            str_starts_with($prefix, '{') || str_starts_with($prefix, '[') => 'JSON_PREFIX',
            default => 'OTHER_TEXT',
        };
        return $shape . '_' . $mime;
    }

    public function call(string $actor,array $roles,array $payload): array
    {
        $request=$this->prepare($actor,$roles,$payload);
        if(!function_exists('curl_init'))throw new RuntimeException('UC116 secure transport is unavailable.',503);
        $curl=curl_init($this->url);if($curl===false)throw new RuntimeException('UC116 secure transport is unavailable.',503);
        $response='';
        try {
            curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request['body'],CURLOPT_HTTPHEADER=>$request['headers'],
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$response):int {
                    if(strlen($response)+strlen($chunk)>4000000)return 0;
                    $response.=$chunk;return strlen($chunk);
                }]);
            if(curl_exec($curl)===false)throw new RuntimeException('UC116 response is uncertain; reconcile or retry with the same business request id.',503);
            $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            // The upstream status is safe to log, unlike the response body or
            // transport headers. No untrusted content reaches the exception.
            if($status===409){
                // Only the fixed public 409 taxonomy is allowed to cross the
                // signed PAY->INTRA boundary. Never forward arbitrary text.
                $reason='UC116_DOCUMENT_CONFLICT';
                if(strlen($response)<=1024){
                    $failure=json_decode($response,true,8);
                    if(is_array($failure) && ($failure['ok']??null)===false
                        && in_array($failure['code']??null,[
                            'UC116_CASE_RESOLVED','UC116_DOCUMENT_ABSENT',
                            'UC116_DOCUMENT_INTEGRITY','UC116_DOCUMENT_CONFLICT',
                        ],true)) $reason=$failure['code'];
                }
                throw new RuntimeException('UC116_UPSTREAM_CONFLICT_'.$reason,409);
            }
            if($status!==200)
                throw new RuntimeException('UC116_UPSTREAM_HTTP_'.$status,
                    in_array($status,[401,403,422,503],true)?$status:503);
            try {$decoded=json_decode($response,true,16,JSON_THROW_ON_ERROR);}
            catch(JsonException) {
                $shape=self::invalidJsonShape($response, curl_getinfo($curl,CURLINFO_CONTENT_TYPE));
                throw new RuntimeException('UC116_UPSTREAM_JSON_INVALID_'.$shape,503);
            }
            if(!is_array($decoded)||($decoded['ok']??null)!==true||!is_array($decoded['result']??null))
                throw new RuntimeException('UC116_UPSTREAM_REPLY_INVALID',503);
            return $decoded['result'];
        }finally{curl_close($curl);}
    }
}
