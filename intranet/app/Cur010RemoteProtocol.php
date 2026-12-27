<?php
declare(strict_types=1);

/** Fixed, domain-separated PAY -> INTRA protocol. No browser/session credential,
 * DB address or password is exchanged. The callback nonce is claimed at PAY. */
final class Cur010RemoteProtocol
{
    const PATH='/cur010-owner-callback.php';
    const PAY_PATH='/api/courses/course-status.php';
    const MAX_BODY=262144;
    public static function scope(array $s):array
    {
        if (array_keys($s)!==['edition_id','request_id','actor']
            || !is_string($s['edition_id']) || !preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$s['edition_id'])
            || !is_string($s['request_id']) || !preg_match('/^[a-f0-9]{32}$/D',$s['request_id'])
            || !is_string($s['actor']) || trim($s['actor'])!==$s['actor'] || $s['actor']==='' || strlen($s['actor'])>120
            || preg_match('/[\x00-\x1f\x7f]/',$s['actor']))
            throw new DomainException('CUR010_CALLBACK_SCOPE',422);
        return $s;
    }
    private static function json(array $a):string
    {return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
    private static function signature(array $m,string $secret):string
    {
        return hash_hmac('sha256',implode("\n",['CUR010_CALLBACK_V1','POST',self::PATH,
            $m['key'],$m['time'],$m['nonce'],$m['hash'],(string)$m['lease'],self::json($m['scope'])]),$secret);
    }
    public static function seal(array $scope,int $lease,string $action,array $args,string $key,string $secret):array
    {
        self::scope($scope);
        $body=self::json(['scope'=>$scope,'lease'=>$lease,'action'=>$action,'args'=>$args]);
        $bytes=random_bytes(16);$bytes[6]=chr(ord($bytes[6])&15|64);$bytes[8]=chr(ord($bytes[8])&63|128);
        $hex=bin2hex($bytes);$nonce=vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split($hex,4));
        $meta=['key'=>$key,'time'=>(string)time(),'nonce'=>$nonce,'hash'=>hash('sha256',$body),'lease'=>$lease,'scope'=>$scope];
        $meta['sig']=self::signature($meta,$secret);
        self::verify($meta,$key,$secret);
        if (strlen($body)>self::MAX_BODY) throw new DomainException('CUR010_CALLBACK_SIZE',413);
        return [$body,$meta];
    }
    public static function verify(array $m,string $key,string $secret,?int $now=null):void
    {
        if (array_diff(array_keys($m),['key','time','nonce','hash','lease','scope','sig'])!==[] || count($m)!==7
            || $key==='' || preg_match('/[\x00-\x1f\x7f]/',$key) || $secret==='' || ($m['key']??null)!==$key
            || !is_string($m['time']??null) || !preg_match('/^[0-9]{10}$/D',$m['time'])
            || abs(($now??time())-(int)$m['time'])>180
            || !is_string($m['nonce']??null) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$m['nonce'])
            || !is_string($m['hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$m['hash'])
            || !is_int($m['lease']??null) || $m['lease']<1 || !is_array($m['scope']??null)
            || !is_string($m['sig']??null) || !preg_match('/^[a-f0-9]{64}$/D',$m['sig']))
            throw new DomainException('CUR010_CALLBACK_SIGNATURE',403);
        self::scope($m['scope']);
        if (!hash_equals(self::signature($m,$secret),$m['sig'])) throw new DomainException('CUR010_CALLBACK_SIGNATURE',403);
    }
    public static function claimNonce(string $nonce):string
    {
        $h=substr(hash('sha256','CUR010_CALLBACK_CLAIM_V1:'.$nonce),0,32);
        $h[12]='4';$h[16]='8';
        return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split($h,4));
    }
    public static function decode(string $raw,array $server,string $key,string $secret):array
    {
        if (strlen($raw)>self::MAX_BODY) throw new DomainException('CUR010_CALLBACK_SIZE',413);
        $p=json_decode($raw,true,20,JSON_THROW_ON_ERROR);
        if (!is_array($p) || array_keys($p)!==['scope','lease','action','args'] || !is_array($p['args']) || !is_string($p['action']))
            throw new DomainException('CUR010_CALLBACK_BODY',422);
        $m=['key'=>$server['HTTP_X_CUR010_KEY']??null,'time'=>$server['HTTP_X_CUR010_TIME']??null,
            'nonce'=>$server['HTTP_X_CUR010_NONCE']??null,'hash'=>hash('sha256',$raw),
            'lease'=>$p['lease'],'scope'=>$p['scope'],'sig'=>$server['HTTP_X_CUR010_SIGNATURE']??null];
        self::verify($m,$key,$secret);
        return [$p,$m];
    }
}
