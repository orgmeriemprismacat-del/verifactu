<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use RuntimeException;

/** Private, content-addressed snapshots of the already approved exact candidate manifest. */
final class HistoricalTpvRecoveryManifestStore
{
    private const MAX_BYTES=4194304;

    public function __construct(private string $dir,private bool $rectified=false)
    {
        if (is_link($dir)||!is_dir($dir)||realpath($dir)!==$dir||!is_writable($dir))
            throw new RuntimeException('PRIVATE_MANIFEST_DIRECTORY_UNAVAILABLE');
    }

    private function path(string $hash):string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new RuntimeException('INVALID_MANIFEST_HASH');
        return $this->dir.'/manifest-'.($this->rectified?'rectified-':'').$hash.'.json';
    }

    public static function decode(string $raw,string $hash,bool $rectified=false):array
    {
        if (strlen($raw)>self::MAX_BYTES||!hash_equals($hash,hash('sha256',$raw)))
            throw new RuntimeException('PRIVATE_MANIFEST_HASH_MISMATCH');
        $items=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($items)||count($items)>1519) throw new RuntimeException('INVALID_PRIVATE_MANIFEST');
        $rows=[];
        foreach ($items as $id=>$item) {
            $p=$item['payload']??null;
            $date=$item['original_payment_date']??null;
            if (!is_array($item)||!array_key_exists('original_payment_date',$item)
                ||($date!==null&&!is_string($date))||!is_array($p)
                ||!is_array($p['allocations'][0]??null))
                throw new RuntimeException('INVALID_PRIVATE_MANIFEST');
            $rows[]=['legacy_id'=>(string)$id,'ds_order'=>$p['ds_order']??null,
                'movement_date'=>$p['movement_date']??null,'amount'=>$p['amount']??null,
                'uuid_factura'=>$p['allocations'][0]['uuid_factura']??null,
                'invoice_payment_date'=>$date]+($rectified?($item['rectification']??[]):[]);
        }
        // Recreate canonical payload, amount/identity ceilings, order and uniqueness.
        $m=HistoricalTpvRecoveryPlan::manifest($rows,$rectified);
        if (!hash_equals($hash,$m['sha256'])) throw new RuntimeException('PRIVATE_MANIFEST_NOT_CANONICAL');
        return $m;
    }

    public function load(string $hash):?array
    {
        $path=$this->path($hash);
        if (is_link($path)) throw new RuntimeException('PRIVATE_MANIFEST_SYMLINK');
        if (!file_exists($path)) return null;
        if (!is_file($path)) throw new RuntimeException('PRIVATE_MANIFEST_NOT_FILE');
        $raw=@file_get_contents($path,false,null,0,self::MAX_BYTES+1);
        if (!is_string($raw)) throw new RuntimeException('PRIVATE_MANIFEST_READ_FAILED');
        return self::decode($raw,$hash,$this->rectified);
    }

    public function save(array $items):string
    {
        $raw=json_encode($items,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $hash=hash('sha256',$raw);
        self::decode($raw,$hash,$this->rectified);
        $path=$this->path($hash);
        if ($this->load($hash)!==null) return $hash;
        // Exclusive publication; a crash or incomplete file fails closed on load.
        // Never overwrite an existing content-addressed file.
        $old=umask(0077);
        try {$fp=@fopen($path,'x');} finally {umask($old);}
        if (!$fp) throw new RuntimeException('PRIVATE_MANIFEST_CREATE_FAILED');
        try {
            if (!@chmod($path,0600)||fwrite($fp,$raw)!==strlen($raw)||!fflush($fp))
                throw new RuntimeException('PRIVATE_MANIFEST_WRITE_FAILED');
        } finally {fclose($fp);}
        return $hash;
    }
}
