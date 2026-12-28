<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Private FTP-visible execution receipt: counts and stage only. This class
 * is not a source of approval, and never contains a signed document or PII. */
final class Fac044CronStatus
{
    private array $state;
    private $lock;

    private function __construct(private string $dir,private string $name,$lock)
    {
        $this->lock=$lock;
        $this->state=['schema'=>'FAC044_CRON_STATUS_V1','run_id'=>bin2hex(random_bytes(16)),
            'started_at'=>gmdate('c'),'status'=>'RUNNING','stage'=>'bootstrap'];
        $this->write();
        register_shutdown_function(function():void {
            try {
                if ($this->state['status']==='RUNNING') $this->fail('WORKER_EXIT_BEFORE_ACK');
            } catch (\Throwable) {fwrite(STDERR,"FAC044_STATUS_UNAVAILABLE\n");}
            finally {fclose($this->lock);}
        });
    }

    /** Return null only if the matching worker is already running. A
     * malformed or unwritable directory is fatal, not an unlocked execution. */
    public static function start(string $root,string $name):?self
    {
        if (PHP_SAPI!=='cli'||preg_match('/^fac044-[a-z-]+-status$/D',$name)!==1)
            throw new \RuntimeException('FAC044 status identifier invalid');
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($root);
        $path=$dir.'/'.$name.'.lock';
        if (is_link($path)) throw new \RuntimeException('Unsafe FAC044 status lock');
        $mask=umask(0077);
        try {$lock=@fopen($path,'c+b');} finally {umask($mask);}
        if ($lock===false) throw new \RuntimeException('FAC044 status lock unavailable');
        $opened=fstat($lock);$current=@lstat($path);
        if (!is_array($opened)||!is_array($current)||$opened['ino']!==$current['ino']
            ||$opened['dev']!==$current['dev']||($opened['mode']&0170000)!==0100000
            ||($opened['mode']&0077)!==0||$opened['nlink']!==1) {
            fclose($lock);throw new \RuntimeException('Unsafe FAC044 status lock');
        }
        if (!flock($lock,LOCK_EX|LOCK_NB)) {fclose($lock);return null;}
        try {return new self($dir,$name,$lock);}
        catch (\Throwable $e) {fclose($lock);throw $e;}
    }

    public function report(string $status,string $stage,array $counts=[]):void
    {
        // Explicit caller-owned counters only. No raw messages or references.
        foreach ($counts as $value)
            if (!is_int($value)&&!is_bool($value)) throw new \LogicException('Unsafe FAC044 status count');
        $this->state['status']=$status;$this->state['stage']=$stage;
        if ($counts!==[]) {
            $this->state['details']=$counts;
            $this->state['details_stage']=$stage;
        }
        $this->write();
    }

    /** Record a controlled code without losing the last durable stage/details.
     * Never persist exception messages, paths, credentials or evidence. */
    public function fail(string $code,array $counts=[]):void
    {
        if (preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D',$code)!==1)
            throw new \LogicException('Unsafe FAC044 status code');
        foreach ($counts as $value)
            if (!is_int($value)&&!is_bool($value)) throw new \LogicException('Unsafe FAC044 status count');
        $this->state['status']='ERROR';
        $this->state['error_code']=$code;
        if ($counts!==[]) $this->state['error_details']=$counts;
        $this->write();
    }

    private function write():void
    {
        $this->state['updated_at']=gmdate('c');
        $bytes=json_encode($this->state,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
        $target=$this->dir.'/'.$this->name.'.json';
        if (is_link($target)) throw new \RuntimeException('Unsafe FAC044 status target');
        $tmp=$this->dir.'/fac044-status-'.bin2hex(random_bytes(16)).'.tmp';
        $mask=umask(0077);
        try {$f=@fopen($tmp,'x+b');} finally {umask($mask);}
        if ($f===false) throw new \RuntimeException('FAC044 status output unavailable');
        try {
            try {
                if (fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))
                    throw new \RuntimeException('FAC044 status output uncertain');
            } finally {fclose($f);}
            if (!rename($tmp,$target)) throw new \RuntimeException('FAC044 status output uncertain');
        } finally {if (is_file($tmp)) @unlink($tmp);}
    }
}
