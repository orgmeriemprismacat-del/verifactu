<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Aggregate-only operational diagnostics for the existing manual SMTP owner.
 * No fiscal or notification writes, no recipient/UUID/token in the report. */
final class ManualInvoiceMailCronReport
{
    /** A root configuration failure must not turn every queued PDF into FAILED. */
    public static function assertDocumentRoot(string $root,string $applicationRoot): void
    {
        $resolved=$root!==''?realpath($root):false;
        $app=realpath($applicationRoot);
        $public=realpath($applicationRoot.'/public');
        if ($resolved===false || $app===false || !is_dir($resolved) || !is_readable($resolved)
            || $resolved===$app || str_starts_with($app.DIRECTORY_SEPARATOR,rtrim($resolved,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)
            || ($public!==false && ($resolved===$public || str_starts_with($resolved.DIRECTORY_SEPARATOR,rtrim($public,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)
                || str_starts_with($public.DIRECTORY_SEPARATOR,rtrim($resolved,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)))) {
            throw new \RuntimeException('MANUAL_SMTP_DOCUMENT_ROOT_INVALID');
        }
    }

    /**
     * Serialize the recurring alias and historical CLI on this host. A busy
     * run does not overwrite the active report. Database claims still own
     * cross-host SMTP idempotency. Return an open handle for this process.
     * @return resource|null
     */
    public static function acquire(string $root)
    {
        $private=$root.'/private';$dir=$private.'/logs';
        if (!is_dir($private)||is_link($private)||realpath($private)!==$private
            || (!is_dir($dir)&&!@mkdir($dir,0700)&&!is_dir($dir))
            || is_link($dir)||realpath($dir)!==$dir) {
            throw new \RuntimeException('MANUAL_SMTP_LOCK_UNAVAILABLE');
        }
        $path=$dir.'/manual-invoice-mail.lock';
        if(is_link($path))throw new \RuntimeException('MANUAL_SMTP_LOCK_UNAVAILABLE');
        $handle=@fopen($path,'c+b');
        if($handle===false)throw new \RuntimeException('MANUAL_SMTP_LOCK_UNAVAILABLE');
        try {
            $stat=fstat($handle);clearstatcache(true,$path);$disk=@lstat($path);
            if(!is_array($stat)||!is_array($disk)||is_link($path)
                ||($stat['mode']&0170000)!==0100000
                ||$stat['dev']!==$disk['dev']||$stat['ino']!==$disk['ino']
                ||!@chmod($path,0600))throw new \RuntimeException('MANUAL_SMTP_LOCK_UNAVAILABLE');
            $wouldBlock=0;
            if(!flock($handle,LOCK_EX|LOCK_NB,$wouldBlock)){
                if($wouldBlock===1){fclose($handle);return null;}
                throw new \RuntimeException('MANUAL_SMTP_LOCK_UNAVAILABLE');
            }
            return $handle;
        }catch(\Throwable $e){fclose($handle);throw $e;}
    }

    public static function readBacklog(PDO $db,array $codes): array
    {
        if($codes===[])throw new \InvalidArgumentException('Manual mail scope is empty');
        $holders=implode(',',array_fill(0,count($codes),'?'));
        $q=$db->prepare("SELECT TEMPLATE_CODE,STATUS,COUNT(*) AS TOTAL,
               SUM(CASE WHEN STATUS='PENDING' AND NEXT_ATTEMPT_AT>? THEN 1 ELSE 0 END) AS DEFERRED
               FROM notification_outbox
               WHERE TEMPLATE_CODE IN ($holders) AND STATUS IN ('PENDING','SENDING','FAILED')
               GROUP BY TEMPLATE_CODE,STATUS");
        // Claim and scan use Europe/Madrid timestamps, including NULL (due now).
        $now=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u');
        if(!$q instanceof \PDOStatement||!$q->execute(array_merge([$now],$codes)))
            throw new \RuntimeException('Manual invoice outbox backlog query failed');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($q->errorCode(),['00000','02000'],true))
            throw new \RuntimeException('Manual invoice outbox backlog unavailable');
        return $rows;
    }

    private static function countValue(mixed $value): int
    {
        if((!is_int($value)&&(!is_string($value)||!ctype_digit($value)))
            ||(int)$value<0)throw new \RuntimeException('Manual mail backlog malformed');
        return (int)$value;
    }

    /** Pure summary; batch results and durable backlog are separate, not double counted. */
    public static function summarize(array $results,array $rows,array $allCodes,array $eligible): array
    {
        if(array_diff($eligible,$allCodes)!==[])throw new \InvalidArgumentException('Manual mail eligibility invalid');
        $sent=0;$waiting=0;$preparation=0;$review=0;$terminal=0;$waitDocument=0;$waitSettlement=0;
        $linkWaits=[];
        foreach($results as $result){
            $state=$result['status']??'';
            if($state==='SENT'&&($result['sent']??null)===true){++$sent;continue;}
            if(in_array($state,['WAIT_DOCUMENT','WAIT_SETTLEMENT','WAIT_AEAT','NOT_DUE','NOT_DUE_YET'],true)){
                ++$waiting;
                if($state==='WAIT_DOCUMENT')++$waitDocument;
                if($state==='WAIT_SETTLEMENT'){
                    ++$waitSettlement;
                    $d=InvoicePaymentLinkDiagnostic::normalize($result['link_wait']??null);
                    if($d!==null){
                        $key=json_encode($d,JSON_THROW_ON_ERROR);
                        if(!isset($linkWaits[$key]))$linkWaits[$key]=$d+['count'=>0];
                        ++$linkWaits[$key]['count'];
                    }
                }
            }elseif($state==='WAIT_PREPARATION'){++$waiting;++$preparation;}
            elseif(in_array($state,['ALREADY_SENT','SENT','CANCELLED','CANCELLED_OBSOLETE'],true)){++$terminal;}
            else ++$review;
        }
        $pending=0;$deferred=0;$due=0;$gated=0;$inflight=0;$failedExisting=0;
        foreach($rows as $row){
            $code=$row['TEMPLATE_CODE']??null;$state=$row['STATUS']??null;
            if(!in_array($code,$allCodes,true)||!in_array($state,['PENDING','SENDING','FAILED'],true))
                throw new \RuntimeException('Manual mail backlog scope invalid');
            $n=self::countValue($row['TOTAL']??null);$delay=self::countValue($row['DEFERRED']??null);
            if($delay>$n||($state!=='PENDING'&&$delay!==0))throw new \RuntimeException('Manual mail backlog malformed');
            if($state==='SENDING'){$inflight+=$n;continue;}
            if($state==='FAILED'){$failedExisting+=$n;continue;}
            $pending+=$n;$deferred+=$delay;
            if(!in_array($code,$eligible,true))$gated+=$n;
            else $due+=$n-$delay;
        }
        $requiresReview=$review>0||$preparation>0||$inflight>0||$failedExisting>0;
        $status=$requiresReview?'BATCH_REVIEW':($gated>0?'BATCH_GATED':
            ($due>0?'BATCH_PENDING':($pending>0?'BATCH_DEFERRED':'BATCH_COMPLETED')));
        $reason=$requiresReview?($preparation>0?'MANUAL_SMTP_PREPARATION_WAIT':'MANUAL_SMTP_REVIEW_REQUIRED')
            :($gated>0?'MANUAL_SMTP_GATED_LANES':null);
        return ['ok'=>!$requiresReview&&$gated===0,'status'=>$status,'reason'=>$reason,'selected'=>count($results),
            'processed'=>$sent,'failed'=>$review,'not_sent'=>$waiting,
            'wait_document'=>$waitDocument,'wait_settlement'=>$waitSettlement,'wait_preparation'=>$preparation,
            'already_terminal'=>$terminal,'pending'=>$pending,'deferred'=>$deferred,
            'eligible_due'=>$due,'gated_pending'=>$gated,'inflight'=>$inflight,'failed_existing'=>$failedExisting]
            +['link_diagnostic_schema'=>2]
            +($waitSettlement===0?[]:['link_waits'=>InvoicePaymentLinkDiagnostic::completeCounts(array_values($linkWaits),$waitSettlement)]);
    }
}
