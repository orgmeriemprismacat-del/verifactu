<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Fixed location outside the PAY DocumentRoot. Only the trusted reconciliation
 * producer may publish evidence. No request parameter, HTTP endpoint or URL. */
final class ExpiredRedsysRecoveryInbox
{
    private function __construct(private readonly string $directory, private readonly string $environment) {}

    public static function open(string $root, string $environment = 'development'): ?self
    {
        if (!in_array($environment, ['development','production'], true)) throw new \RuntimeException('RECOVERY_ENVIRONMENT_MISMATCH');
        $root = realpath($root);
        if ($root === false) throw new \RuntimeException('RECOVERY_ROOT_INVALID');
        $base = $root.'/private';
        $directory = $base.'/redsys-expired-recovery';
        if (!file_exists($directory) && !is_link($directory)) return null;
        if (!is_dir($base) || is_link($base) || realpath($base)!==$base
            || !is_dir($directory) || is_link($directory) || realpath($directory)!==$directory
            || realpath($root.'/public')!==$root.'/public' || !is_dir($root.'/public')) {
            throw new \RuntimeException('RECOVERY_PRIVATE_DIRECTORY_INVALID');
        }
        return new self($directory,$environment);
    }

    public function assertEnvironment(string $environment): void
    {
        if ($this->environment !== $environment) throw new \RuntimeException('RECOVERY_INBOX_ENVIRONMENT_MISMATCH');
    }

    private function read(string $path,int $limit): ?string
    {
        if (!file_exists($path) && !is_link($path)) return null;
        if (is_link($path) || !is_file($path) || realpath($path)!==$path) throw new \RuntimeException('RECOVERY_PRIVATE_FILE_INVALID');
        $data = @file_get_contents($path,false,null,0,$limit+1);
        if (!is_string($data) || $data==='' || strlen($data)>$limit) throw new \RuntimeException('RECOVERY_PRIVATE_FILE_UNREADABLE');
        return $data;
    }

    /** Local exclusive cron lock. DB source/order locks still serialize actual retirements. */
    public function underLock(callable $run): array
    {
        $path=$this->directory.'/cron.lock';
        if(is_link($path) || (file_exists($path)&&(!is_file($path)||realpath($path)!==$path))) throw new \RuntimeException('RECOVERY_LOCK_INVALID');
        $lock=@fopen($path,'c');
        if($lock===false) throw new \RuntimeException('RECOVERY_LOCK_UNAVAILABLE');
        try {
            if(!@chmod($path,0600)) throw new \RuntimeException('RECOVERY_LOCK_PERMISSIONS');
            if(!flock($lock,LOCK_EX|LOCK_NB)) return ['status'=>'ALREADY_RUNNING'];
            return $run();
        } finally { fclose($lock); }
    }

    /** Evidence must be present in immutable private custody and match the digest. */
    public function proofs(string $key,string $merchant): ?array
    {
        if(!ExpiredRedsysRecoveryProof::merchantCode($merchant))throw new \RuntimeException('RECOVERY_MERCHANT_UNAVAILABLE');
        $manifest=$this->read($this->directory.'/verified-orders.json',262144);
        if($manifest===null)return null;
        return ExpiredRedsysRecoveryProof::authenticate($manifest,$key,$merchant,function(string $digest):?string {
            $directory=$this->directory.'/evidence';
            if(!is_dir($directory)||is_link($directory)||realpath($directory)!==$directory)return null;
            $data=$this->read($directory.'/'.$digest.'.bin',2097152);
            return $data===null?null:hash('sha256',$data);
        }, null, $this->environment);
    }

    /** Previous private request is merely a pagination cursor, never bank proof. */
    public function cursor(string $merchant): string
    {
        if(!ExpiredRedsysRecoveryProof::merchantCode($merchant))throw new \RuntimeException('RECOVERY_MERCHANT_UNAVAILABLE');
        $old=$this->read($this->directory.'/requests.json',262144);
        if($old===null)return '';
        $value=json_decode($old,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($value)||($value['version']??null)!==1||($value['environment']??null)!==$this->environment
            ||($value['merchant_code']??null)!==$merchant)throw new \RuntimeException('RECOVERY_REQUEST_SCOPE_CHANGED');
        $cursor=$value['next_cursor']??null;
        if($cursor!==''&&!ExpiredRedsysRecoveryProof::order($cursor))throw new \RuntimeException('RECOVERY_REQUEST_CURSOR_INVALID');
        return $cursor;
    }

    /** Atomic publication; no raw identifiers in stdout or server logs. */
    public function publish(string $merchant,array $rows,string $cursor):void
    {
        if(!ExpiredRedsysRecoveryProof::merchantCode($merchant))throw new \RuntimeException('RECOVERY_MERCHANT_UNAVAILABLE');
        $path=$this->directory.'/requests.json';
        if(is_link($path)||(file_exists($path)&&(!is_file($path)||realpath($path)!==$path)))throw new \RuntimeException('RECOVERY_REQUEST_PATH_INVALID');
        $body=json_encode(['version'=>1,'environment'=>$this->environment,'merchant_code'=>$merchant,
            'generated_at'=>gmdate('Y-m-d H:i:s'),'next_cursor'=>$cursor,'orders'=>$rows],JSON_THROW_ON_ERROR);
        $temp=@tempnam($this->directory,'request-');
        if($temp===false)throw new \RuntimeException('RECOVERY_REQUEST_TEMP_UNAVAILABLE');
        try {
            if(dirname($temp)!==$this->directory||!@chmod($temp,0600)||@file_put_contents($temp,$body)!==strlen($body)||!@rename($temp,$path)) {
                throw new \RuntimeException('RECOVERY_REQUEST_WRITE_FAILED');
            }
        } finally {if(is_file($temp))@unlink($temp);}
    }
}
