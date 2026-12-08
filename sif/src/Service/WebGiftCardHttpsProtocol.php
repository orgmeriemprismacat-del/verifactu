<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Purpose-separated backend protocol. SIF is the payment authority. */
final class WebGiftCardHttpsProtocol
{
    public const PATH = '/ajax/uc017GiftCardInternal.php';
    public const MAX_PDF = 20971520;
    public const MAX_REQUEST = 4096;
    public const SKEW = 90;

    public static function enabled(): bool
    {
        return getenv('SIF_GIFT_WEB_CARD_HTTPS_ENABLED') === '1';
    }

    public static function host(string $environment): string
    {
        return match ($environment) {
            'development'=>'web-dev.prisma.cat', 'preproduction'=>'web-pre.prisma.cat',
            'production'=>'www.prisma.cat',
            default=>throw new \RuntimeException('GIFT_WEB_HTTPS_ENV_UNAVAILABLE'),
        };
    }

    public static function hex(mixed $v, int $length=64): bool
    {
        return is_string($v) && strlen($v)===$length && preg_match('/^[a-f0-9]+$/D',$v)===1;
    }

    private static function keys(array $v,array $expected): bool
    {
        $keys=array_keys($v); sort($keys); sort($expected); return $keys===$expected;
    }

    public static function proof(mixed $p,int $id,string $env,string $cardHash): array
    {
        if (!is_array($p) || !self::keys($p,['version','environment','gift_id','card_sha256','pdf_sha256','size'])
            || $p['version']!==1 || $p['environment']!==$env || $p['gift_id']!==$id
            || $p['card_sha256']!==$cardHash || !self::hex($p['pdf_sha256'])
            || !is_int($p['size']) || $p['size']<1 || $p['size']>self::MAX_PDF) {
            throw new \RuntimeException('GIFT_WEB_HTTPS_PROOF_INVALID');
        }
        return $p;
    }

    public static function same(array $a,array $b): bool
    {
        ksort($a); ksort($b); return $a===$b;
    }

    public static function request(mixed $data,string $env): array
    {
        self::host($env);
        if (!is_array($data) || !self::keys($data,['operation','environment','gift_id','card_sha256','proof','authority'])
            || !in_array($data['operation'],['metadata','download'],true)
            || $data['environment']!==$env || !is_int($data['gift_id']) || $data['gift_id']<1
            || !self::hex($data['card_sha256'])) {
            throw new \RuntimeException('GIFT_WEB_HTTPS_REQUEST_INVALID');
        }
        if ($data['proof']!==null) self::proof($data['proof'],$data['gift_id'],$env,$data['card_sha256']);
        if ($data['operation']==='metadata') {
            if ($data['authority']!==null) throw new \RuntimeException('GIFT_WEB_HTTPS_REQUEST_INVALID');
        } else {
            // SIF's dedicated signing key attests that PaidGiftCardService has
            // already checked the committed payment, entitlement and recipient.
            // These identifiers are evidence, not browser claims or standalone proof.
            $a=$data['authority'];
            if ($data['proof']===null || !is_array($a) || !self::keys($a,
                ['uuid_payment','uuid_invoice','uuid_entitlement','uuid_notification'])) {
                throw new \RuntimeException('GIFT_WEB_HTTPS_AUTHORITY_INVALID');
            }
            foreach ($a as $uuid) {
                if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)!==1) {
                    throw new \RuntimeException('GIFT_WEB_HTTPS_AUTHORITY_INVALID');
                }
            }
        }
        return $data;
    }

    private static function secret(string $operation): string
    {
        $meta=(string)getenv('UC017_WEB_GIFT_META_HMAC_SECRET');
        $download=(string)getenv('UC017_WEB_GIFT_DOWNLOAD_HMAC_SECRET');
        if (strlen($meta)<32 || strlen($meta)>256 || strlen($download)<32 || strlen($download)>256
            || hash_equals($meta,$download)) throw new \RuntimeException('GIFT_WEB_HTTPS_KEYS_UNAVAILABLE');
        foreach (['SIF_INTERNAL_API_SECRET','UC017_GIFT_CHECKOUT_HMAC_SECRET','UC111_PORTAL_EVIDENCE_HMAC_SECRET'] as $name) {
            $other=(string)getenv($name);
            if ($other!=='' && (hash_equals($other,$meta)||hash_equals($other,$download))) {
                throw new \RuntimeException('GIFT_WEB_HTTPS_KEY_REUSE');
            }
        }
        return match($operation) {
            'metadata'=>$meta,'download'=>$download,
            default=>throw new \RuntimeException('GIFT_WEB_HTTPS_OPERATION_INVALID'),
        };
    }

    private static function mac(string $body,string $operation,string $env,string $stamp,string $nonce): string
    {
        return hash_hmac('sha256',implode("\n",['prisma:uc017:gift-card:v1','POST',self::PATH,
            $env,$operation,$stamp,$nonce,hash('sha256',$body)]),self::secret($operation));
    }

    public static function sign(array $data,?int $now=null,?string $nonce=null): array
    {
        $env=(string)getenv('SIF_ENV');
        self::request($data,$env);
        $body=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $stamp=(string)($now??time()); $nonce??=bin2hex(random_bytes(16));
        if (strlen($body)>self::MAX_REQUEST || !preg_match('/^[0-9]{10}$/D',$stamp)
            || !self::hex($nonce,32)) throw new \RuntimeException('GIFT_WEB_HTTPS_SIGN_INVALID');
        return ['body'=>$body,'headers'=>['Content-Type: application/json',
            'X-UC017-Operation: '.$data['operation'],'X-UC017-Timestamp: '.$stamp,
            'X-UC017-Nonce: '.$nonce,'X-UC017-Signature: '.self::mac($body,$data['operation'],$env,$stamp,$nonce)]];
    }

    public static function verify(array $server,string $body,?int $now=null): array
    {
        $env=(string)getenv('SIF_ENV');
        $op=$server['HTTP_X_UC017_OPERATION']??null;
        $stamp=$server['HTTP_X_UC017_TIMESTAMP']??null;
        $nonce=$server['HTTP_X_UC017_NONCE']??null;
        $sig=$server['HTTP_X_UC017_SIGNATURE']??null;
        if (($server['REQUEST_METHOD']??null)!=='POST' || ($server['CONTENT_TYPE']??null)!=='application/json'
            || ($server['HTTP_HOST']??null)!==self::host($env)
            || !in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true)
            || !in_array($op,['metadata','download'],true)
            || !is_string($stamp) || !preg_match('/^[0-9]{10}$/D',$stamp)
            || abs(($now??time())-(int)$stamp)>self::SKEW
            || !self::hex($nonce,32) || !self::hex($sig) || $body==='' || strlen($body)>self::MAX_REQUEST
            || !hash_equals(self::mac($body,$op,$env,$stamp,$nonce),$sig)) {
            throw new \RuntimeException('GIFT_WEB_HTTPS_NOT_AUTHORIZED',403);
        }
        $data=self::request(json_decode($body,true,16,JSON_THROW_ON_ERROR),$env);
        if ($data['operation']!==$op) throw new \RuntimeException('GIFT_WEB_HTTPS_NOT_AUTHORIZED',403);
        return ['data'=>$data,'nonce'=>$nonce,'timestamp'=>(int)$stamp];
    }

    /** Exclusive nonce admission on WEB only. Same nonce is rejected across both operations. */
    public static function admitNonce(string $privateRoot,string $nonce,int $timestamp,?int $now=null): void
    {
        $now??=time();
        if (!self::hex($nonce,32) || abs($now-$timestamp)>self::SKEW
            || realpath($privateRoot)!==$privateRoot || !is_dir($privateRoot)
            || (fileperms($privateRoot)&0077)!==0) throw new \RuntimeException('GIFT_WEB_HTTPS_NONCE_ROOT_INVALID');
        $dir=$privateRoot.'/.uc017-https-nonces';
        if (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) {
            throw new \RuntimeException('GIFT_WEB_HTTPS_NONCE_ROOT_INVALID');
        }
        if (is_link($dir)||realpath($dir)!==$dir||(fileperms($dir)&0077)!==0) {
            throw new \RuntimeException('GIFT_WEB_HTTPS_NONCE_ROOT_INVALID');
        }
        $path=$dir.'/'.$nonce;
        $f=@fopen($path,'x');
        if ($f===false) throw new \RuntimeException('GIFT_WEB_HTTPS_REPLAY_OR_UNAVAILABLE',403);
        try {
            if (!chmod($path,0600)||!fflush($f)) throw new \RuntimeException('GIFT_WEB_HTTPS_NONCE_UNAVAILABLE');
        } finally { fclose($f); }
        // Only authenticated traffic can trigger this bounded cleanup. Never
        // remove within the full +/- skew window, even for future timestamps.
        $scan=opendir($dir);
        if ($scan!==false) {
            try {
                for ($i=0;$i<128&&($entry=readdir($scan))!==false;$i++) {
                    if (!self::hex($entry,32)||$entry===$nonce) continue;
                    $p=$dir.'/'.$entry; $mtime=@filemtime($p);
                    if (is_int($mtime)&&$mtime<$now-2*self::SKEW-60&&!is_link($p)&&is_file($p)) @unlink($p);
                }
            } finally {closedir($scan);}
        }
    }
}
