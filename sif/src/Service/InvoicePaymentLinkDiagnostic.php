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
