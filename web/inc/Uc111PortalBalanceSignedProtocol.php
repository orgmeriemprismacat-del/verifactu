<?php
declare(strict_types=1);

/** Narrow HMAC contract for a VERIFIED Moodle account to read a JASOM balance. */
final class Uc111PortalBalanceSignedProtocol
{
    public const PATH='/ajax/uc111PortalBalanceInternal.php';
    private const PURPOSE='prisma:uc111:verified-holder-balance:v1';

    public static function webOrigin(string $url,string $environment): void
    {
        $host=match($environment){
            'development'=>'web-dev.prisma.cat',
            'preproduction'=>'web-pre.prisma.cat',
            'production'=>'www.prisma.cat',
            default=>'',
        };
        $u=parse_url($url);
        if($host===''||!is_array($u)||($u['scheme']??null)!=='https'
            ||($u['host']??null)!==$host||isset($u['port'])||isset($u['user'])
            ||isset($u['pass'])||isset($u['query'])||isset($u['fragment'])
            ||!in_array($u['path']??'', ['', '/'],true)
            ||str_contains($url,'\\')||preg_match('/[\x00-\x20]/',$url)) {
            throw new RuntimeException('UC111_BALANCE_ORIGIN_UNAVAILABLE',503);
        }
    }
    public static function sign(string $body,string $secret,?int $timestamp=null,?string $nonce=null):array
    {
        self::secret($secret);
        if($body===''||strlen($body)>1024)throw new RuntimeException('UC111_BALANCE_INVALID',422);
        $timestamp??=time();$nonce??=bin2hex(random_bytes(16));
        if($timestamp<1||preg_match('/^[a-f0-9]{32}$/D',$nonce)!==1)throw new RuntimeException('UC111_BALANCE_INVALID',422);
        $stamp=(string)$timestamp;
        return ['Content-Type'=>'application/json','Accept'=>'application/json',
            'X-UC111-Balance-Timestamp'=>$stamp,
            'X-UC111-Balance-Nonce'=>$nonce,
            'X-UC111-Balance-Signature'=>self::mac($body,$secret,$stamp,$nonce)];
    }
    public static function verify(array $server,string $body,?int $now=null):array
    {
        if(($server['REQUEST_METHOD']??null)!=='POST'||($server['CONTENT_TYPE']??null)!=='application/json'
            ||$body===''||strlen($body)>1024)throw new RuntimeException('UC111_BALANCE_NOT_AUTHORIZED',403);
        $stamp=$server['HTTP_X_UC111_BALANCE_TIMESTAMP']??null;
        $nonce=$server['HTTP_X_UC111_BALANCE_NONCE']??null;
        $sig=$server['HTTP_X_UC111_BALANCE_SIGNATURE']??null;
        if(!is_string($stamp)||preg_match('/^[0-9]{10}$/D',$stamp)!==1
            ||!is_string($nonce)||preg_match('/^[a-f0-9]{32}$/D',$nonce)!==1
            ||!is_string($sig)||preg_match('/^[a-f0-9]{64}$/D',$sig)!==1
            ||abs(($now??time())-(int)$stamp)>90)throw new RuntimeException('UC111_BALANCE_NOT_AUTHORIZED',403);
        $secret=getenv('UC111_PORTAL_BALANCE_HMAC_SECRET');
        if(!is_string($secret))throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
        self::secret($secret);
        foreach(['UC111_PORTAL_EVIDENCE_HMAC_SECRET','SIF_INTERNAL_API_SECRET',
                 'UC107_RECOVERY_PORTAL_HMAC_SECRET'] as $name){
            $other=getenv($name);
            if(is_string($other)&&$other!==''&&hash_equals($secret,$other)){
                throw new RuntimeException('UC111_BALANCE_KEY_REUSED',503);
            }
        }
        if(!hash_equals(self::mac($body,$secret,$stamp,$nonce),$sig)){
            throw new RuntimeException('UC111_BALANCE_NOT_AUTHORIZED',403);
        }
        try {$data=json_decode($body,true,8,JSON_THROW_ON_ERROR);}
        catch(Throwable $ignored){throw new RuntimeException('UC111_BALANCE_INVALID',422);}
        return self::validate($data);
    }
    public static function validate(mixed $data):array
    {
        if(!is_array($data)||array_is_list($data))throw new RuntimeException('UC111_BALANCE_INVALID',422);
        $keys=array_keys($data);sort($keys);
        $expected=['id_insc','moodle_origin','moodle_user_id','moodle_username'];sort($expected);
        $id=$data['id_insc']??null;$moodle=$data['moodle_user_id']??null;
        $origin=$data['moodle_origin']??null;$username=$data['moodle_username']??null;
        $u=is_string($origin)?parse_url($origin):false;
        if($keys!==$expected||!is_string($id)||!preg_match('/^[1-9][0-9]*$/D',$id)
            ||filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false
            ||!is_string($moodle)||!preg_match('/^[1-9][0-9]*$/D',$moodle)
            ||filter_var($moodle,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false
            ||!is_string($username)||$username===''||strlen($username)>100
            ||preg_match('/[\x00-\x20\x7f]/',$username)
            ||!is_array($u)||($u['scheme']??null)!=='https'
            ||!is_string($u['host']??null)||$u['host']===''
            ||isset($u['path'])||isset($u['port'])||isset($u['query'])
            ||isset($u['user'])||isset($u['pass'])||isset($u['fragment'])){
            throw new RuntimeException('UC111_BALANCE_INVALID',422);
        }
        return $data;
    }
    private static function secret(string $v):void
    {
        if(strlen($v)<32||strlen($v)>4096)throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
    }
    private static function mac(string $body,string $key,string $stamp,string $nonce):string
    {
        return hash_hmac('sha256',implode("\n",[
            self::PURPOSE,'POST',self::PATH,$stamp,$nonce,hash('sha256',$body)
        ]),$key);
    }
}
