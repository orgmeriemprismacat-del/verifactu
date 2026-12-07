<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc107RecoverySignedProtocol.php');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

/**
 * Campus / Intranet backend connector. Has a dedicated HMAC key per channel,
 * NEVER the WEB confirmation AES key, WEB DB password or another role's key.
 */
final class Uc107RecoveryPrivateClient
{
    /**
     * The live Moodle principal is signed as a whole. WEB must independently
     * verify its stable user ID and origin against an attested enrollment
     * binding; the username is informational, never WEB.USUARI identity.
     * @param array{origin:string,user_id:string,username:string} $principal
     */
    public static function portal(array $principal, string $id): string
    {
        $origin = $principal['origin'] ?? null;
        $userId = $principal['user_id'] ?? null;
        $username = $principal['username'] ?? null;
        if (!is_string($origin) || !is_string($userId) || !is_string($username)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 403);
        }
        return self::request('PORTAL',[
            'channel'=>'PORTAL','idInsc'=>$id,'moodleOrigin'=>$origin,
            'moodleUserId'=>$userId,'username'=>$username,
        ]);
    }

    public static function secretary(
        string $actor,array $roles,string $id,string $reference,bool $verified
    ): string {
        if (!$verified || !self::staffAuthorized($roles)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED',403);
        }
        return self::request('SECRETARIA',[
            'actor'=>$actor,'channel'=>'SECRETARIA','idInsc'=>$id,
            'roles'=>array_values($roles),'verificationRef'=>$reference,
            'verified'=>$verified,
        ]);
    }

    public static function staffAuthorized(array $roles): bool
    {
        $raw=getenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES');
        if (!is_string($raw) || $raw==='' || strlen($raw)>1024) return false;
        $allowed=[];
        foreach (explode(',',strtoupper($raw)) as $role) {
            $role=trim($role);
            if (preg_match('/^(?:[1-9]|[A-Z0-9_-]{2,50})$/D',$role)!==1) return false;
            $allowed[]=$role;
        }
        foreach ($roles as $role) {
            if (is_string($role) && in_array(strtoupper(trim($role)),$allowed,true)) return true;
        }
        return false;
    }

    /** Pure preparation usable by offline tests; never creates a WEB token. */
    public static function prepare(
        string $channel,array $payload,?int $timestamp=null,?string $nonce=null
    ): array {
        if (getenv('UC107_CONFIRMATION_RECOVERY_ENABLED')!=='1') {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        }
        $name=$channel==='PORTAL'?'UC107_RECOVERY_PORTAL_HMAC_SECRET':
            ($channel==='SECRETARIA'?'UC107_RECOVERY_SECRETARY_HMAC_SECRET':null);
        if ($name===null) throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED',403);
        $secret=getenv($name);
        if (!is_string($secret)) throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        $body=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $headers=Uc107RecoverySignedProtocol::sign($channel,$body,$secret,$timestamp,$nonce);
        return ['body'=>$body,'headers'=>$headers,
            'url'=>PrismaPayUrls::webBase().Uc107RecoverySignedProtocol::PATH];
    }

    private static function request(string $channel,array $payload): string
    {
        $prepared=self::prepare($channel,$payload);
        if (!function_exists('curl_init')) throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        $handle=curl_init($prepared['url']);
        if ($handle===false) throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        $response='';
        try {
            $headers=[];
            foreach ($prepared['headers'] as $key=>$value) $headers[]=$key.': '.$value;
            // curl_setopt_array may stop on the first rejected option.
            // Never send the signed request unless TLS verification, HTTPS-only
            // protocol, redirect refusal, timeout and bounded response handler
            // were ALL installed successfully.
            if (curl_setopt_array($handle,[
                CURLOPT_POST=>true,
                CURLOPT_POSTFIELDS=>$prepared['body'],
                CURLOPT_HTTPHEADER=>$headers,
                CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_CONNECTTIMEOUT=>5,
                CURLOPT_TIMEOUT=>15,
                CURLOPT_SSL_VERIFYPEER=>true,
                CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION=>static function($unused,string $chunk)use(&$response):int{
                    if (strlen($response)+strlen($chunk)>2048) return 0;
                    $response.=$chunk;
                    return strlen($chunk);
                },
            ]) !== true) {
                throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
            }
            if (curl_exec($handle)===false) {
                throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
            }
            $status=(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
            if ($status!==200) {
                throw new RuntimeException('UC107_RECOVERY_REFUSED',
                    in_array($status,[401,403,409],true)?$status:503);
            }
        } finally {curl_close($handle);}
        try { $data=json_decode($response,true,4,JSON_THROW_ON_ERROR); }
        catch(Throwable $exception){throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);}
        if (!is_array($data) || ($data['ok']??null)!==true
            || !is_string($data['url']??null)) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        }
        $url=$data['url'];
        $parts=parse_url($url);
        if (!is_array($parts) || ($parts['scheme']??null)!=='https'
            || ($parts['host']??null)!==parse_url(PrismaPayUrls::base(),PHP_URL_HOST)
            || isset($parts['port']) || isset($parts['query'])
            || isset($parts['user']) || isset($parts['pass'])
            || !in_array($parts['path']??'', ['/confirmacio/','/tallers/confirmacio/'],true)
            || !preg_match('/^uc107v2\.[A-Za-z0-9_-]{39,240}$/D',$parts['fragment']??'')) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        }
        return $url;
    }
}
