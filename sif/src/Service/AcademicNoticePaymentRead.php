<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\StudentEconomicReadRepository;

/**
 * Read-only commercial snapshot for the original ACTIU notice.
 * Reuses UC42 readers and the existing confirmed-receipt ledger; not a new
 * monetary balance, fiscal approval, transfer or refund authority.
 * Complex/unattributed historical cases are REVIEW, never guessed.
 */
final class AcademicNoticePaymentRead
{
    private static function require(bool $valid):void
    {
        if (!$valid) throw new \RuntimeException('CUR010_PAYMENT_REVIEW',409);
    }
    private static function cents(mixed $v):int
    {
        self::require((is_int($v)||is_string($v)) && preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)===1);
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0',STR_PAD_RIGHT);
    }
    private static function id(mixed $v):int
    {
        self::require((is_int($v)||is_string($v)) && preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)===1 && (int)$v<=2147483647);
        return (int)$v;
    }

    /** Each receipt must be completely attributed to the same payment family.
     * No inference of commercial funds from invoice existence or a person total. */
    public static function directReceipts(array $members,array $movements,array $payments,array $allocations):array
    {
        self::require($members!==[] && count($members)<=200 && count($movements)<=1000 && count($payments)<=500 && count($allocations)<=1000);
        $paid=[];$methods=[];$charges=[];$allocated=[];$byReceipt=[];$seen=[];
        foreach ($members as $row) {
            $id=self::id($row['ID']??null);
            self::require(!isset($paid[$id]) && in_array((string)($row['INSC CURS']??''),['0','1','M'],true));
            $paid[$id]=0;$methods[$id]=[];
        }
        foreach ($payments as $p) {
            $key=(string)($p['UUID_PAYMENT']??'');
            $method=match($p['METODE']??null) {
                'REDSYS'=>'targeta de dèbit o crèdit',
                'TRANSFERENCIA'=>'transferència bancària',
                default=>null,
            };
            self::require($key!=='' && !isset($charges[$key]) && ($p['TIPUS_MOVIMENT']??null)==='CHARGE'
                && ($p['ESTAT']??null)==='CONFIRMED' && $method!==null);
            $n=self::cents($p['IMPORT']??null);self::require($n>0);
            $charges[$key]=['amount'=>$n,'method'=>$method];$byReceipt[$key]=0;
        }
        foreach ($allocations as $a) {
            $key=(string)($a['UUID_PAYMENT']??'');$invoice=(string)($a['UUID_FACTURA']??'');
            $n=self::cents($a['IMPORT_ASSIGNAT']??null);
            self::require(isset($charges[$key]) && $invoice!=='' && $n>0);
            $allocated[$key][$invoice]=($allocated[$key][$invoice]??0)+$n;
        }
        $used=[];
        foreach ($movements as $m) {
            $key=(string)($m['UUID_PAYMENT']??'');$invoice=(string)($m['UUID_FACTURA']??'');
            $movement=(string)($m['UUID_MOVEMENT']??'');$id=self::id($m['ID_INSC_DESTI']??null);
            $n=self::cents($m['IMPORT']??null);
            self::require($movement!=='' && !isset($seen[$movement]) && isset($paid[$id],$charges[$key],$allocated[$key][$invoice])
                && ($m['MOVEMENT_TYPE']??null)==='EXTERNAL_ALLOCATION' && ($m['CURRENCY']??null)==='EUR'
                && ($m['REVERSES_UUID_MOVEMENT']??null)===null && (int)($m['ID_INSC_ORIGEN']??0)===0
                && self::id($m['ID_FACTURA_LINIA']??null)>0 && $n>0);
            $seen[$movement]=true;
            $used[$key][$invoice]=($used[$key][$invoice]??0)+$n;
            $byReceipt[$key]+=$n;$paid[$id]+=$n;$methods[$id][$charges[$key]['method']]=true;
        }
        foreach ($charges as $key=>$charge) {
            $a=$allocated[$key]??[];$u=$used[$key]??[];ksort($a);ksort($u);
            self::require($byReceipt[$key]===$charge['amount'] && $a===$u);
        }
        foreach ($members as $row) {
            $id=self::id($row['ID']);
            $web=self::cents(in_array($row['PAGAMENT']??null,[null,''],true)?'0':$row['PAGAMENT']);
            self::require($paid[$id]===$web);
        }
        return ['paid'=>$paid,'methods'=>$methods];
    }

    public function prepare(PDO $web,PDO $sif,array $request,array $config,string $actor):array
    {
        self::require(getenv('SIF_ENV')==='development' && HistoricalPaymentAccess::enabled()
            && !$web->inTransaction() && !$sif->inTransaction()
            && $web->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            && $sif->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            && $web->query('SELECT DATABASE()')->fetchColumn()==='web_dev'
            && $sif->query('SELECT DATABASE()')->fetchColumn()==='sif_dev');
        $keys=['operation_id','year','month','course_code','enrollment_id','idpag','recipient_sha256'];
        self::require(count($request)===count($keys) && array_diff(array_keys($request),$keys)===[]
            && is_string($request['operation_id']) && preg_match('/^[a-f0-9]{32}$/D',$request['operation_id'])===1
            && is_string($request['year']) && preg_match('/^20[0-9]{2}$/D',$request['year'])===1
            && is_string($request['month']) && preg_match('/^(0[1-9]|1[0-2])$/D',$request['month'])===1
            && is_string($request['course_code']) && preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$request['course_code'])===1
            && is_string($request['recipient_sha256']) && preg_match('/^[a-f0-9]{64}$/D',$request['recipient_sha256'])===1);
        $id=self::id($request['enrollment_id']);$idpag=self::id($request['idpag']);
        $q=$web->prepare('SELECT ID,IDPAG,TIPUS_INSC,`INSC CURS`,`ANY`,MES,CURS,CORREU,A_PAGAR,PAGAMENT,
            TIPUS_DESC,VALID_DESC,correu_pendent_inici,correu_pendent_inici_gen
            FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 201');
        $q->execute([$idpag]);$members=$q->fetchAll(PDO::FETCH_ASSOC);
        $matched=array_values(array_filter($members,static fn(array $r):bool=>(int)$r['ID']===$id));
        self::require(count($matched)===1 && count($members)<=200);
        $row=$matched[0];$type=(string)$row['TIPUS_INSC'];
        $route=match($type) {'','I','R'=>'pagament','P','G'=>'pagaments',default=>throw new \RuntimeException('CUR010_PAYMENT_REVIEW',409)};
        HistoricalPaymentAccess::scope($members,$route);
        self::require([(string)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]===[$request['year'],$request['month'],$request['course_code']]
            && (string)$row['INSC CURS']==='0'
            && ((string)$row['correu_pendent_inici']==='1'||(string)$row['correu_pendent_inici_gen']==='1')
            && ((string)$row['TIPUS_DESC']!=='4'||(string)$row['VALID_DESC']==='1')
            && filter_var($row['CORREU'],FILTER_VALIDATE_EMAIL)!==false
            && hash_equals($request['recipient_sha256'],hash('sha256',strtolower(trim($row['CORREU'])))));
        $q=$web->prepare('SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2');
        $q->execute([$row['ANY'],$row['MES'],$row['CURS']]);
        $states=$q->fetchAll(PDO::FETCH_COLUMN);
        self::require(count($states)===1 && (string)$states[0]==='1');
        $repo=new StudentEconomicReadRepository();
        $ids=array_map(static fn(array $r):int=>(int)$r['ID'],$members);
        $invoices=$repo->findInvoiceUuidsForEnrollments($sif,$ids);
        $invoices=$repo->expandInvoiceRectificationClosure($sif,$invoices);
        $relations=$repo->findFactRelations($sif,$invoices);
        $movements=$repo->findFundMovements($sif,$ids);
        $payments=$repo->findPayments($sif,$invoices,$movements,array_merge($relations,[['IDPAG'=>$idpag]]));
        $uuids=array_column($payments,'UUID_PAYMENT');
        $allocations=$repo->findAllocations($sif,$uuids,$invoices);
        self::require($repo->findPendingPaymentActions($sif,$uuids)===[] && $repo->findPendingReconciliation($sif,$invoices,$uuids)===[]);
        // Every direct lot must also reference the exact persisted invoice
        // line for that enrollment. A receipt total alone is not attribution.
        self::require(count($movements)<=1000);
        $lineReader=$sif->prepare('SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? LIMIT 2');
        foreach ($movements as $m) {
            $lineReader->execute([self::id($m['ID_FACTURA_LINIA']??null)]);
            $lines=$lineReader->fetchAll(PDO::FETCH_ASSOC);
            self::require(count($lines)===1 && $lines[0]['UUID_FACTURA']===($m['UUID_FACTURA']??null)
                && $lines[0]['SOURCE_TYPE']==='INSCRIPCIO'
                && (string)$lines[0]['SOURCE_ID']===(string)($m['ID_INSC_DESTI']??''));
        }
        // No guessed receipt allocation. Existing unrelated/historical movements
        // outside this family fail closed in the read-only projection.
        $funds=self::directReceipts($members,$movements,$payments,$allocations);
        $total=self::cents($row['A_PAGAR']);$paid=$funds['paid'][$id];
        self::require($paid<=$total);
        $due=$total-$paid;
        $snapshot=['operation_id'=>$request['operation_id'],'edition_id'=>$request['year'].$request['course_code'].$request['month'],
            'enrollment_id'=>(string)$id,'idpag'=>(string)$idpag,'enrollment_type'=>$type,
            'total_cents'=>$total,'paid_cents'=>$paid,'outstanding_cents'=>$due,
            'payment_method_label'=>implode(' i ',array_keys($funds['methods'][$id]))];
        $url=null;
        if ($due>0) {
            $source=HistoricalPaymentAccess::scope($members,$route)['source'];
            HistoricalPaymentAccess::assertCanonicalGates($source);
            HistoricalPaymentAccess::assertPending($members);
            if ($source==='CURS') {
                // Existing OTP owner resolves the current authorized payer and
                // rotated invitation. Null means initial unversioned invitation only.
                $url=(new PaymentAccessOtpService($sif,$web,$config))->noticeInvitation($id,$idpag,$request['recipient_sha256'])
                    ?? (new CoursePaymentContinuationLink())->bookmarkableInvitationUrl($web,$idpag,'development');
            } else {
                // The existing group/pack invitation policy owns generation and TTL.
                // No rotation, no independent token issuer, no disclosure to a
                // student who is not also the current authorized payer.
                $contact=GroupedPaymentAccessIdentity::contact($sif,$web,['source'=>$source,'idpag'=>$idpag],false);
                self::require(hash_equals($contact['email_hash'],$request['recipient_sha256']));
                $current=GroupedPaymentInvitationPolicy::command($sif,$web,$source,$idpag,'READ',null,$actor);
                $event=GroupedPaymentInvitationPolicy::current($sif,$source,$idpag);
                $after=GroupedPaymentAccessIdentity::contact($sif,$web,['source'=>$source,'idpag'=>$idpag],false);
                self::require($contact===$after && ($current['status']??null)==='ROTATED'
                    && ($current['version']??null)===GroupedPaymentInvitationPolicy::version($event));
                GroupedPaymentInvitationPolicy::assertGeneration($event,$current['version'],$after);
                GroupedPaymentInvitationPolicy::assertNotExpired($event);
                // The existing owner returns a path URL; notices use the same
                // opaque token in PAY's privacy-preserving fragment exchange.
                $prefix='https://pay-dev.prisma.cat/pagaments/';
                $raw=$current['url']??null;
                self::require(is_string($raw) && str_starts_with($raw,$prefix));
                $token=substr($raw,strlen($prefix));
                self::require(HistoricalPaymentAccess::nativeShape('pagaments',$token));
                $url=$prefix.'#'.$token;
            }
            self::require(is_string($url) && $url!=='');
        }
        // Reject changed family, amount, eligibility or recipient during the read.
        // This is a read consistency check, not a continuous cross-channel fence.
        $q=$web->prepare('SELECT ID,IDPAG,TIPUS_INSC,`INSC CURS`,`ANY`,MES,CURS,CORREU,A_PAGAR,PAGAMENT,
            TIPUS_DESC,VALID_DESC,correu_pendent_inici,correu_pendent_inici_gen
            FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 201');
        $q->execute([$idpag]);
        self::require($q->fetchAll(PDO::FETCH_ASSOC)===$members);
        $q=$web->prepare('SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2');
        $q->execute([$row['ANY'],$row['MES'],$row['CURS']]);
        self::require($q->fetchAll(PDO::FETCH_COLUMN)===$states);
        return ['snapshot'=>$snapshot,'recipient_sha256'=>$request['recipient_sha256'],'url'=>$url];
    }
}
