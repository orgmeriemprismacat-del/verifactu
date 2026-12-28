<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** No HTTP-supplied business data. A private FTP request is the one-shot authorization. */
final class HistoricalTpvRecoveryCron
{
    public static function tokenFromHttp(array $server): ?string
    {
        if (($server['REQUEST_METHOD'] ?? '') !== 'GET'
            || strtolower((string)($server['HTTPS'] ?? '')) !== 'on'
            || strtolower((string)($server['HTTP_HOST'] ?? '')) !== 'pay-dev.prisma.cat'
            || ($server['QUERY_STRING'] ?? '') !== ''
            || !preg_match('~^/maintenance/historical-tpv-recovery(?:/([a-f0-9]{64})|-([a-f0-9]{64})\.php)$~D',
                (string)($server['REQUEST_URI'] ?? ''), $m)) return null;
        return $m[1]!==''?$m[1]:$m[2];
    }

    /** Returns canonical options or throws; the URL token is only an authentication capability. */
    public static function validate(array $job, string $token, int $now): array
    {
        $action=$job['action']??null;
        $rectified=in_array($action,['PREVIEW_RECTIFIED','APPLY_RECTIFIED'],true);
        $mode=$rectified?str_replace('_RECTIFIED','',$action):$action;
        $fields=['job_id','token','action','expires_at'];
        if ($mode==='APPLY') $fields=array_merge($fields,['manifest_sha256','maintenance_confirmed','batch','continue_batches']);
        elseif ($mode!=='PREVIEW') throw new RuntimeException('INVALID_ACTION');
        $keys=array_keys($job); sort($keys);sort($fields);
        if ($keys!==$fields
            || !is_string($job['job_id']) || !preg_match('/^[a-z0-9][a-z0-9-]{7,63}$/D',$job['job_id'])
            || !is_string($job['token']) || !preg_match('/^[a-f0-9]{64}$/D',$job['token'])
            || !hash_equals($job['token'],$token)
            || !is_string($job['expires_at'])) throw new RuntimeException('INVALID_REQUEST');
        $expiry=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$job['expires_at'],new DateTimeZone('UTC'));
        if (!$expiry || $expiry->format('Y-m-d\TH:i:s\Z')!==$job['expires_at']
            || $expiry->getTimestamp()<=$now || $expiry->getTimestamp()>$now+86400)
            throw new RuntimeException('REQUEST_EXPIRED_OR_INVALID');
        if ($mode==='APPLY' && ($job['maintenance_confirmed']!==true
            || !is_string($job['manifest_sha256']) || !preg_match('/^[a-f0-9]{64}$/D',$job['manifest_sha256'])
            || !is_bool($job['continue_batches'])
            || !is_int($job['batch']) || $job['batch']<1 || $job['batch']>100))
            throw new RuntimeException('APPLY_REQUIRES_APPROVED_MANIFEST');
        return ['id'=>$job['job_id'],'apply'=>$mode==='APPLY'?$job['manifest_sha256']:null,
            'batch'=>$mode==='APPLY'?$job['batch']:100,'list'=>$mode==='PREVIEW','rectified'=>$rectified];
    }

    /** The caller supplies a directory located outside DocumentRoot. No creation by HTTP. */
    public static function tick(string $dir,string $token,callable $run): int
    {
        if (is_link($dir)||!is_dir($dir)||!is_writable($dir)) return 404;
        $lockPath=$dir.'/cron.lock';
        if (is_link($lockPath)|| (file_exists($lockPath)&&!is_file($lockPath))) return 404;
        $lock=@fopen($lockPath,'c');
        if (!$lock) return 404;
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) return 404;
            $request=$dir.'/request.json';
            if (is_link($request)||!is_file($request)) return 404;
            $raw=@file_get_contents($request,false,null,0,8193);
            if (!is_string($raw)||strlen($raw)>8192) return 404;
            try {
                $job=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
                if (!is_array($job)) return 404;
                $args=self::validate($job,$token,time());
            } catch (\Throwable) {return 404;}
            $base=$dir.'/'.$args['id'];
            $claimed=$base.'.claimed.json';$report=$base.'.jsonl';
            if (file_exists($claimed)||is_link($claimed)||file_exists($report)||is_link($report)) return 404;
            // Atomic rename consumes the FTP authorization before any financial operation.
            // A crash leaves the claim and never automatically retries an uncertain commit.
            if (!@rename($request,$claimed)) return 404;
            @chmod($claimed,0600);
            $fp=@fopen($report,'x');
            if (!$fp) return 500;
            @chmod($report,0600);
            try {
                $summary=null;
                $write=static function(array $row) use ($fp,&$summary):void {
                    $line=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
                    if (fwrite($fp,$line)!==strlen($line)||!fflush($fp)) throw new RuntimeException('PRIVATE_REPORT_WRITE_FAILED');
                    if (($row['ok']??null)===true) $summary=$row;
                };
                $write(['job_id'=>$args['id'],'status'=>'STARTED','at'=>gmdate('c')]);
                $exit=$run($args['apply'],$args['batch'],$args['list'],$write,$args['rectified']);
                $write(['status'=>'FINISHED','exit_code'=>$exit,'at'=>gmdate('c')]);
                if ($exit===0 && $args['apply']!==null && $job['continue_batches']===true) {
                    if (!is_array($summary)||($summary['mode']??null)!=='APPLY'
                        || !is_int($summary['remaining_in_manifest']??null)
                        || !is_int($summary['committed']??null))
                        throw new RuntimeException('INVALID_CONTINUATION_SUMMARY');
                    if ($summary['remaining_in_manifest']>0) {
                        if ($summary['committed']<1 || !is_string($summary['next_sha256']??null)
                            || !preg_match('/^[a-f0-9]{64}$/D',$summary['next_sha256']))
                            throw new RuntimeException('INVALID_CONTINUATION_HASH');
                        $next=$job;
                        $next['job_id']=substr($args['id'],0,45).'-'.bin2hex(random_bytes(6));
                        $next['manifest_sha256']=$summary['next_sha256'];
                        // Do not renew the original maintenance authorization, or
                        // replace a request independently uploaded by the operator.
                        self::validate($next,$token,time());
                        $nextRaw=json_encode($next,JSON_THROW_ON_ERROR);
                        if (is_link($request)||!($pending=@fopen($request,'x'))) {
                            $write(['status'=>'CONTINUATION_NOT_QUEUED']);
                            return 500;
                        }
                        try {
                            @chmod($request,0600);
                            if (fwrite($pending,$nextRaw)!==strlen($nextRaw)||!fflush($pending))
                                throw new RuntimeException('CONTINUATION_WRITE_FAILED');
                        } finally {fclose($pending);}
                        $write(['status'=>'CONTINUATION_QUEUED','next_job_id'=>$next['job_id']]);
                    }
                }
                return $exit===0?204:500;
            } catch (\Throwable) {
                // A missing FINISHED line requires reconciliation and a new preview.
                return 500;
            } finally {fclose($fp);}
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
}

