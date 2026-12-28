<?php
declare(strict_types=1);

/** FAC-001: private custody of the original accepted CSV, for FTP only.
 * Not accounting evidence, an analysis history, or a download service. */
final class IntranetTpvCsvArchive
{
    private const MAX_BYTES = 10000000;
    private const DIRECTORY = 'analitzador-tpv';

    private static function below(string $path,string $root): bool
    {
        return $path===$root || str_starts_with($path,rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR);
    }

    private static function folder(): string
    {
        $base=dirname(__DIR__);
        $private=$base.'/private';
        $public=realpath($base.'/public');
        $documentRoot=$_SERVER['DOCUMENT_ROOT']??null;
        $actualPublic=is_string($documentRoot)&&$documentRoot!==''?realpath($documentRoot):false;
        if (realpath($private)!==$private || !is_dir($private)
            || ($public!==false && self::below($private,$public))
            || ($actualPublic!==false && self::below($private,$actualPublic))) {
            throw new RuntimeException('TPV_ARCHIVE_PRIVATE_ROOT');
        }
        $folder=$private.'/'.self::DIRECTORY;
        $created=false;
        if (!is_dir($folder) && !is_link($folder)) {
            $created=@mkdir($folder,0700);
            if (!$created && !is_dir($folder)) throw new RuntimeException('TPV_ARCHIVE_DIRECTORY');
        }
        if (realpath($folder)!==$folder || !is_dir($folder) || !is_writable($folder)) {
            throw new RuntimeException('TPV_ARCHIVE_DIRECTORY');
        }
        if ($created && !@chmod($folder,0700)) throw new RuntimeException('TPV_ARCHIVE_PERMISSIONS');
        clearstatcache(true,$folder);
        $permissions=@fileperms($folder);
        if (!is_int($permissions) || ($permissions&0022)!==0) throw new RuntimeException('TPV_ARCHIVE_PERMISSIONS');
        return $folder;
    }

    /** Caller has already validated the uploaded CSV and the analysis row limit.
     * Each analysis has its own file: never overwrite previous imports. */
    public static function save(string $source,string $originalName,string $expectedHash,?DateTimeImmutable $now=null): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$expectedHash)) throw new RuntimeException('TPV_ARCHIVE_HASH');
        $size=@filesize($source);
        if (!is_int($size) || $size<1 || $size>self::MAX_BYTES || !is_file($source) || is_link($source)) {
            throw new RuntimeException('TPV_ARCHIVE_SOURCE');
        }
        $folder=self::folder();
        $name=basename(str_replace('\\','/',$originalName));
        $stem=preg_replace('/\.csv$/iD','',$name);
        $stem=trim(substr((string)preg_replace('/[^A-Za-z0-9_-]+/','_',$stem),0,100),'_-');
        if ($stem==='') $stem='redsys';
        $date=($now??new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('Europe/Madrid'))->format('Ymd-His');
        $suffix=bin2hex(random_bytes(12));
        $filename=$date.'_'.$stem.'_'.$suffix.'.csv';
        $target=$folder.'/'.$filename;
        $temp=$folder.'/.'.$suffix.'.tmp';
        $in=@fopen($source,'rb');
        if ($in===false) throw new RuntimeException('TPV_ARCHIVE_READ');
        $out=null;
        $created=false;
        try {
            // Create with private permissions before any bytes are written.
            $oldMask=umask(0077);
            try { $out=@fopen($temp,'xb'); } finally { umask($oldMask); }
            if ($out===false) throw new RuntimeException('TPV_ARCHIVE_WRITE');
            $created=true;
            if (!@chmod($temp,0600)) throw new RuntimeException('TPV_ARCHIVE_PERMISSIONS');
            clearstatcache(true,$temp);
            $permissions=@fileperms($temp);
            if (!is_int($permissions) || ($permissions&0077)!==0) throw new RuntimeException('TPV_ARCHIVE_PERMISSIONS');
            $copied=@stream_copy_to_stream($in,$out,self::MAX_BYTES+1);
            if ($copied!==$size || !@fflush($out)) throw new RuntimeException('TPV_ARCHIVE_WRITE');
            fclose($out);
            $out=null;
            $actual=@hash_file('sha256',$temp);
            if (!is_string($actual) || !hash_equals($expectedHash,$actual)) throw new RuntimeException('TPV_ARCHIVE_HASH');
            if (file_exists($target) || is_link($target) || !@rename($temp,$target)) throw new RuntimeException('TPV_ARCHIVE_PUBLISH');
            return $filename;
        } finally {
            if (is_resource($out)) fclose($out);
            fclose($in);
            if ($created && is_file($temp) && !is_link($temp)) @unlink($temp);
        }
    }
}
