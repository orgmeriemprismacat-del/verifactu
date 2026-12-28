<?php
declare(strict_types=1);

namespace Prisma\ExternalAttestor;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource as Source;

final class PrivateAttestorFiles
{
    /** No private input or signer key may enter a public/aliased path. */
    public static function read(string $path,int $limit):string
    {
        Source::assertPrivateDirectory(dirname($path));
        return Source::readPrivateFile($path,$limit);
    }

    public static function json(string $path,int $limit):array
    {
        $data=json_decode(self::read($path,$limit),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data)||array_is_list($data))throw SifException::validation('Attestor JSON must be an object');
        return $data;
    }

    public static function privateOutputDirectory(string $path):string
    {
        $dir=Source::assertPrivateDirectory($path);
        if((fileperms($dir)&0077)!==0)throw SifException::unavailable('Attestor output directory must be private (0700)');
        return $dir;
    }

    /** Publish complete immutable files, with no overwrite even on a race.
     * Same bytes can be retried after interruption without a new identity. */
    public static function publish(string $dir,string $name,string $bytes):void
    {
        $dir=self::privateOutputDirectory($dir);
        if(!preg_match('/^[a-f0-9]{64}\.(?:source|json|payload\.json|message)$/D',$name)||$bytes==='')
            throw SifException::validation('Invalid immutable attestor output');
        $path=$dir.'/'.$name;
        $matches=static function()use($path,$bytes):bool{
            return hash_equals($bytes,Source::readPrivateFile($path,strlen($bytes)));
        };
        if(file_exists($path)||is_link($path)){
            if(!$matches())throw SifException::conflict('Immutable attestor output differs');
            return;
        }
        $tmp=$dir.'/.uc028-'.bin2hex(random_bytes(16));
        $f=@fopen($tmp,'xb');
        if($f===false)throw SifException::unavailable('Could not reserve private attestor output');
        try {
            if(!chmod($tmp,0600))throw SifException::unavailable('Could not protect attestor output');
            for($offset=0,$size=strlen($bytes);$offset<$size;){
                $n=fwrite($f,substr($bytes,$offset));
                if(!is_int($n)||$n<1)throw SifException::unavailable('Attestor output not completely written');
                $offset+=$n;
            }
            if(!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw SifException::unavailable('Attestor output not flushed');
            // link() is an exclusive same-directory publication, not rename
            // over another party's output. If another won, compare exact bytes.
            if(!@link($tmp,$path)&&!file_exists($path))throw SifException::unavailable('Attestor publication not confirmed');
            if(!$matches())throw SifException::conflict('Attestor publication differs from expected bytes');
        } finally {
            fclose($f);
            @unlink($tmp);
        }
    }
}
