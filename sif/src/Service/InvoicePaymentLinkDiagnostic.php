<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Bounded operational evidence only. No exception messages, query, invoice
 * UUID, recipient, credentials, bearer or bank identifiers enter a report. */
final class InvoicePaymentLinkDiagnostic
{
    private const STAGES=['ISSUE','RECOVER','READ_SCOPE','MAIL_OWNER','MAIL_PREFLIGHT','MAIL_PUBLISH','CHECKOUT','MAIL_WAIT','UNKNOWN'];
    private const STATES=['NOT_CREATED','NOT_CREATED_REVIEW','ACTIVE','ACTIVE_REVIEW','PENDING','PENDING_REVIEW',
        'SETTLED','SETTLED_REVIEW','REVOKED','REVOKED_REVIEW','EXPIRED','EXPIRED_REVIEW','UNKNOWN','FOREIGN_ROOT','READ_ONLY','DIAGNOSTIC_MISSING'];

    public static function failure(string $stage,\Throwable $e):array
    {
        $stage=in_array($stage,self::STAGES,true)?$stage:'UNKNOWN';
        // Preserve the exact domain/SQL origin of deliberate wrapper
        // exceptions, without exposing exception strings or arbitrary data.
        $origin=$e;
        for($i=0;$i<6&&$origin->getPrevious()!==null;++$i)$origin=$origin->getPrevious();
        $file=basename($origin->getFile());$line=$origin->getLine();
        if($origin instanceof SifException&&$file==='SifException.php'){
            foreach($origin->getTrace() as $frame){
                $candidate=basename((string)($frame['file']??''));
                if($candidate!==''&&$candidate!=='SifException.php'&&preg_match('/^[A-Za-z0-9_-]+[.]php$/D',$candidate)===1){
                    $file=$candidate;$line=(int)($frame['line']??0);break;
                }
            }
        }
        $sqlstate=$origin instanceof \PDOException?(string)($origin->errorInfo[0]??''):'';
        $errno=$origin instanceof \PDOException?(int)($origin->errorInfo[1]??0):0;
        return ['stage'=>$stage,'code'=>(int)$e->getCode(),
            'source'=>preg_match('/^[A-Za-z0-9_-]{1,120}[.]php$/D',$file)?$file:'UNKNOWN',
            'line'=>max(0,$line),'sqlstate'=>preg_match('/^[A-Z0-9]{5}$/D',$sqlstate)?$sqlstate:'NONE',
            'mysql_errno'=>max(0,$errno),'state'=>null];
    }

    public static function waiting(string $state):array
    {
        return ['stage'=>'MAIL_WAIT','code'=>0,'source'=>$state==='DIAGNOSTIC_MISSING'?'UNKNOWN':'ManualWorkspaceInvoiceMail.php','line'=>0,
            'sqlstate'=>'NONE','mysql_errno'=>0,'state'=>in_array($state,self::STATES,true)?$state:'UNKNOWN'];
    }

    /** Re-validate at every output boundary; select fields, not arbitrary
     * payload keys. No user-provided data is needed for these diagnostics. */
    public static function normalize(mixed $value):?array
    {
        if(!is_array($value)||!in_array($value['stage']??null,self::STAGES,true)
            ||!is_int($value['code']??null)||$value['code']<0||$value['code']>999999
            ||!is_string($value['source']??null)||preg_match('/^(?:[A-Za-z0-9_-]{1,120}[.]php|UNKNOWN)$/D',$value['source'])!==1
            ||!is_int($value['line']??null)||$value['line']<0||$value['line']>1000000
            ||!is_string($value['sqlstate']??null)||preg_match('/^(?:[A-Z0-9]{5}|NONE)$/D',$value['sqlstate'])!==1
            ||!is_int($value['mysql_errno']??null)||$value['mysql_errno']<0||$value['mysql_errno']>999999
            ||($value['stage']==='MAIL_WAIT'?!in_array($value['state']??null,self::STATES,true):($value['state']??null)!==null))return null;
        return ['stage'=>$value['stage'],'code'=>$value['code'],'source'=>$value['source'],'line'=>$value['line'],
            'sqlstate'=>$value['sqlstate'],'mysql_errno'=>$value['mysql_errno'],'state'=>$value['state']??null];
    }

    /** Every deferred settlement must have one safe classification. Missing
     * details can denote a mixed FTP release, but never invent the cause. */
    public static function completeCounts(mixed $rows,int $waiting):array
    {
        if($waiting<1||$waiting>20)return [];
        $out=self::sanitizeCounts($rows);
        $sum=array_sum(array_column($out,'count'));
        if($sum>$waiting){$sum=0;$out=[];}
        if($sum<$waiting){
            $missing=self::waiting('DIAGNOSTIC_MISSING');
            foreach($out as $i=>$row){
                if(array_diff_key($row,['count'=>true])===$missing){$out[$i]['count']+=$waiting-$sum;return $out;}
            }
            $out[]=$missing+['count'=>$waiting-$sum];
        }
        return $out;
    }

    /** Historical observation, not the current outcome. A zero-selection
     * run or STARTED marker must not erase the last observed wait. Clear
     * on queue drain or a new nonempty result without settlement waits.
     * Never copy arbitrary fields from the previous report. */
    public static function lastSettlementWait(array $current,?array $previous):?array
    {
        $environment=$current['environment']??null;
        $status=$current['status']??null;
        $result=$current['worker_result']??null;
        $now=$current['finished_at_utc']??$current['started_at_utc']??null;
        if(!in_array($environment,['development','test','preproduction','production'],true)
            ||!self::validUtc($now))return null;
        $fresh=self::settlementObservation($current);
        if($fresh!==null)return $fresh;
        // A nonempty run observed a different outcome or the queue drained:
        // do not present earlier waits as the latest observation.
        $carry=$status==='STARTED'||$status==='BLOCKED'
            ||(is_array($result)&&($result['selected']??null)===0
                &&is_int($result['pending']??null)&&$result['pending']>0);
        if(!$carry||($previous['environment']??null)!==$environment)return null;
        $last=$previous['last_settlement_wait']??self::settlementObservation($previous);
        if(!is_array($last)||!self::validUtc($last['observed_at_utc']??null)
            ||$last['observed_at_utc']>$now||!is_int($last['wait_settlement']??null)
            ||$last['wait_settlement']<1||$last['wait_settlement']>20)return null;
        // Expire old evidence independently from pending notifications.
        if(strtotime($now)-strtotime($last['observed_at_utc'])>86400)return null;
        return ['observed_at_utc'=>$last['observed_at_utc'],'wait_settlement'=>$last['wait_settlement'],
            'link_waits'=>self::completeCounts($last['link_waits']??null,$last['wait_settlement'])];
    }

    private static function settlementObservation(array $report):?array
    {
        $r=$report['worker_result']??null;$date=$report['finished_at_utc']??null;
        if(!is_array($r)||!self::validUtc($date)||!is_int($r['wait_settlement']??null)
            ||$r['wait_settlement']<1||$r['wait_settlement']>20
            ||!is_int($r['selected']??null)||$r['selected']<$r['wait_settlement']||$r['selected']>20)
            return null;
        return ['observed_at_utc'=>$date,'wait_settlement'=>$r['wait_settlement'],
            'link_waits'=>self::completeCounts($r['link_waits']??null,$r['wait_settlement'])];
    }

    private static function validUtc(mixed $value):bool
    {
        if(!is_string($value)||preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$value)!==1)return false;
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$value,new \DateTimeZone('UTC'));
        return $d!==false&&$d->format('Y-m-d\TH:i:s\Z')===$value;
    }

    /** Report only aggregated identical checks. Maximum batch = 20 in the
     * manual cron; bound again when the recorder consumes CLI JSON. */
    public static function sanitizeCounts(mixed $rows):array
    {
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>20)return [];
        $out=[];
        foreach($rows as $row){
            $d=self::normalize($row);$n=is_array($row)?($row['count']??null):null;
            if($d===null||!in_array($d['stage'],['MAIL_OWNER','MAIL_PREFLIGHT','MAIL_PUBLISH','MAIL_WAIT'],true)
                ||!is_int($n)||$n<1||$n>20)continue;
            $out[]=$d+['count'=>$n];
        }
        return $out;
    }
}
