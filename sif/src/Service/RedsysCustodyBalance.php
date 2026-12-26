<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentRepository;

/** Exclusive journal of captured money with no commercial/fiscal allocation.
 * No spendable lot or bank instruction. Every observed return is independently
 * signed, claimed and appended once. Open custody is NOT safe for UC071. */
final class RedsysCustodyBalance
{
    private function __construct(private PDO $db,private string $order,private string $fingerprint,
        private array $disposition,private ?array $previous) {}

    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('FAC044 custody balance requires reconciliation');}

    public static function facts(array $b):array
    {
        $gross=$b['amount_cents']??null;$date=$b['capture_date']??null;$list=$b['returns']??null;
        self::need(is_int($gross)&&$gross>0&&$gross<=999999999999&&RedsysReceiptDisposition::validDate($date)
            && is_array($list)&&array_is_list($list)&&count($list)<=100
            && ($b['original_payer_returned']??null)===true&&($b['no_fiscal_document_required']??null)===true
            && ($b['custody_only']??null)===true);
        $refs=[];$total=0;$normalized=[];
        foreach ($list as $r) {
            self::need(is_array($r)&&count($r)===3&&is_string($r['provider_ref']??null)
                && preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$r['provider_ref'])===1
                && !isset($refs[strtolower($r['provider_ref'])])
                && is_int($r['cents']??null)&&$r['cents']>0&&$r['cents']<=$gross-$total
                && RedsysReceiptDisposition::validDate($r['date']??null)&&strcmp($date,$r['date'])<=0);
            $refs[strtolower($r['provider_ref'])]=true;$total+=$r['cents'];
            $normalized[]=['provider_ref'=>$r['provider_ref'],'cents'=>$r['cents'],'date'=>$r['date']];
        }
        self::need(($b['bank_balance_cents']??null)===$gross-$total);
        return ['capture_date'=>$date,'returns'=>$normalized,'original_payer_returned'=>true,
            'no_fiscal_document_required'=>true,'custody_only'=>true,'return_cents'=>$total,'bank_balance_cents'=>$gross-$total];
    }

    /** Existing returns cannot disappear or change, even after new evidence. */
    public static function assertExtension(array $old,array $new):void
    {
        foreach (['receipt_sha256','amount_cents','capture_date'] as $k) self::need($old[$k]===$new[$k]);
        $oldReturns=self::facts($old)['returns'];$newReturns=self::facts($new)['returns'];
        self::need(count($newReturns)>=count($oldReturns)&&array_slice($newReturns,0,count($oldReturns))===$oldReturns);
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);if (!$q||!$q->execute($args)) throw new \RuntimeException('FAC044 custody read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function lock(PDO $db,string $order):void
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&$db->inTransaction());
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        self::need((int)self::rows($db,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS owned',
            ['sif:redsys:order:'.substr(hash('sha256',$order),0,40)])[0]['owned']===1);
    }

    private static function current(PDO $db,string $order):array
    {
        $proof=RedsysQuarantinedReceiptOwner::currentProof($db,$order,false);
        return [$proof,RedsysQuarantinedReceiptOwner::display($proof)['quarantine_fingerprint']];
    }

    private static function selected(array $proof,array $facts):void
    {
        self::need(count(array_filter($proof['evidence'],static fn(array $e):bool=>
            $e['sha256']===$facts['receipt_sha256']&&(int)$e['response']<=99&&$e['reported_cents']===$facts['amount_cents']))===1);
    }

    public static function fromCurrentSource(PDO $db,string $order,?array $previous):?self
    {
        self::lock($db,$order);[$proof,$fp]=self::current($db,$order);
        $d=RedsysReceiptDisposition::published($order,$fp);
        if ($d===null||$d['decision']!=='CUSTODY_BALANCE_UNALLOCATED') return null;
        self::selected($proof,$d);
        $owner=new self($db,$order,$fp,$d,$previous);
        $owner->commands($db); // validate preview without writing
        return $owner;
    }

    public static function payloads(string $order,array $d):array
    {
        RedsysUnallocatedReceiptOwner::identity($order);$facts=self::facts($d);
        $money=static fn(int $n):string=>intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);
        $base=['method'=>'REDSYS','source_channel'=>'RECONCILIATION','idpag'=>null,'allocations'=>[]];
        $out=['charge'=>$base+['idempotency_key'=>'FAC044|CUSTODY_BALANCE|CHARGE|'.$order,'movement_type'=>'CHARGE',
            'ds_order'=>$order,'amount'=>$money($d['amount_cents']),'movement_date'=>$facts['capture_date'],'notes'=>'FAC044 unallocated custody capture']];
        foreach ($facts['returns'] as $r) {
            self::need(strcasecmp($r['provider_ref'],$order)!==0);
            $k=hash('sha256',$r['provider_ref']);
            $out[$k]=$base+['idempotency_key'=>'FAC044|CUSTODY_BALANCE|REFUND|'.$order.'|'.$k,'movement_type'=>'REFUND',
                'provider_ref'=>$r['provider_ref'],'amount'=>$money($r['cents']),'movement_date'=>$r['date'],'notes'=>'FAC044 accredited custody return'];
        }
        return $out;
    }

    private static function assertNoFiscal(PDO $db,string $order):void
    {
        // Same exclusion as the full-return owner, for the complete custody lifecycle.
        RedsysUnallocatedReturn::assertNoFiscalHandoff($db,$order);
    }

    private static function assertRecorded(PDO $db,string $order,array $event,?array $assigned=null,?array $root=null):void
    {
        self::need(($event['schema']??null)==='FAC044_CUSTODY_BALANCE_V1'&&($event['ds_order']??null)===$order
            && ($event['decision']??null)==='CUSTODY_BALANCE_UNALLOCATED');
        foreach (['bank_sha256','commercial_sha256','source_sha256','pair_sha256','custody_fingerprint'] as $k)
            self::need(CourseReceiptOwnershipJournal::sha($event[$k]??null));
        self::assertNoFiscal($db,$order);
        $facts=self::facts($event);
        self::need(($event['return_cents']??null)===$facts['return_cents']);
        $commands=self::payloads($order,$event);$ids=$event['payments']??null;
        self::need(is_array($ids)&&array_diff_key($commands,$ids)===[]&&array_diff_key($ids,$commands)===[]&&count(array_unique($ids))===count($ids));
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        foreach ($commands as $k=>$p) {
            $uuid=$ids[$k];self::need(CourseReceiptOwnershipJournal::uuid($uuid));
            $row=$repo->findByIdempotencyKey($db,$p['idempotency_key'],true);
            $external=$repo->findByExternalReceipt($db,$p,true);
            $claim=$k==='charge'?'DS_ORDER|'.$order:'PROVIDER_REF|'.$p['provider_ref'];
            self::need(is_array($row)&&is_array($external)&&$row['UUID_PAYMENT']===$uuid&&$external['UUID_PAYMENT']===$uuid
                && self::rows($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY=? FOR UPDATE',[$claim])===[['UUID_PAYMENT'=>$uuid]]
                && $row['TIPUS_MOVIMENT']===$p['movement_type']&&$row['METODE']==='REDSYS'&&$row['SOURCE_CHANNEL']==='RECONCILIATION'
                && $row['ESTAT']==='CONFIRMED'&&$row['IMPORT']===$p['amount']&&$row['IDPAG']===null&&$row['DATA_MOVIMENT']===$p['movement_date']
                && (int)$row['PAYLOAD_HASH_VERSION']===2&&hash_equals($row['PAYLOAD_HASH'],(new PayloadIdempotencyValidator())->calculateHash($p))
                && self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',[$uuid])===($k==='charge'&&$assigned!==null?[$assigned]:[])
                && ($k==='charge'&&$root!==null
                    ?self::rows($db,"SELECT UUID_MOVEMENT,UUID_FACTURA,CAST(ID_FACTURA_LINIA AS CHAR) AS ID_FACTURA_LINIA,
                        CAST(ID_INSC_DESTI AS CHAR) AS ID_INSC_DESTI,IMPORT,ID_INSC_ORIGEN,UUID_CREDIT,REVERSES_UUID_MOVEMENT,CURRENCY
                        FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION' LIMIT 2 FOR UPDATE",[$uuid])===[$root+['ID_INSC_ORIGEN'=>null,'UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null,'CURRENCY'=>'EUR']]
                    :self::rows($db,'SELECT ID FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 1 FOR UPDATE',[$uuid])===[]));
        }
        // A crash cannot leave an extra movement hidden outside the versioned journal.
        $rows=self::rows($db,"SELECT UUID_PAYMENT FROM payment_transaction WHERE IDEMPOTENCY_KEY=? OR IDEMPOTENCY_KEY LIKE ?
            ORDER BY UUID_PAYMENT LIMIT 102 FOR UPDATE",['FAC044|CUSTODY_BALANCE|CHARGE|'.$order,'FAC044|CUSTODY_BALANCE|REFUND|'.$order.'|%']);
        $actual=array_column($rows,'UUID_PAYMENT');$expected=array_values($ids);sort($actual);sort($expected);self::need($actual===$expected);
    }

    /** Context for renewal after a CHARGE exists. The previous journal
     * is revalidated separately from the fresh complete custody fingerprint. */
    public static function existingContext(PDO $db,string $order):?array
    {
        self::lock($db,$order);
        $id=RedsysUnallocatedReceiptOwner::identity($order);
        $rows=self::rows($db,"SELECT e.allocation_json,e.action_name FROM pending_refund_case c
            JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=c.version
            WHERE c.origin_key=? LIMIT 2 FOR UPDATE",[hash('sha256',$id['origin_key'],true)]);
        if (count($rows)!==1||!in_array($rows[0]['action_name'],['custody_balance','custody_balance_settled'],true)) return null;
        $event=json_decode($rows[0]['allocation_json'],true,32,JSON_THROW_ON_ERROR);
        self::assertRecorded($db,$order,$event);
        [$proof,$fp]=self::current($db,$order);
        return ['proof'=>$proof,'fingerprint'=>$fp,'journal'=>$event,'previous'=>array_intersect_key($event,array_flip([
            'receipt_sha256','amount_cents','capture_date','returns','return_cents','bank_balance_cents','custody_fingerprint','payments']))];
    }

    public static function verify(PDO $db,string $order,array $event,bool $requireClosed=false,?array $assigned=null,?array $root=null):bool
    {
        try {
            self::need($db->inTransaction());[$proof,$fp]=self::current($db,$order);
            self::need($fp===($event['custody_fingerprint']??null)&&(!$requireClosed||($event['bank_balance_cents']??null)===0));
            self::selected($proof,$event);self::assertRecorded($db,$order,$event,$assigned,$root);return true;
        } catch (\DomainException|\JsonException|\Prisma\Sif\Exception\SifException) {return false;}
    }

    public function commands(PDO $db):array
    {
        self::need($db===$this->db);self::lock($db,$this->order);[$proof,$fp]=self::current($db,$this->order);
        self::need($fp===$this->fingerprint);self::selected($proof,$this->disposition);self::assertNoFiscal($db,$this->order);
        $all=self::payloads($this->order,$this->disposition);$existing=[];
        if ($this->previous!==null) {
            self::assertRecorded($db,$this->order,$this->previous);
            self::assertExtension($this->previous,$this->disposition);$existing=array_replace(array_intersect_key($all,$this->previous['payments']),$this->previous['payments']);
        } else RedsysReceiptDisposition::assertNoCapture($db,$this->order);
        $new=array_diff_key($all,$existing);$repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        foreach ($new as $p) self::need($repo->findByIdempotencyKey($db,$p['idempotency_key'],true)===null
            && $repo->findByExternalReceipt($db,$p,true)===null);
        return ['existing'=>$existing,'new'=>$new];
    }

    public function eventProof(array $payments):array
    {
        return ['schema'=>'FAC044_CUSTODY_BALANCE_V1','ds_order'=>$this->order,'custody_fingerprint'=>$this->fingerprint,
            'payments'=>$payments]+$this->disposition;
    }

    public function unchanged():bool
    {
        return $this->previous!==null&&$this->previous['custody_fingerprint']===$this->fingerprint
            && self::facts($this->previous)['returns']===self::facts($this->disposition)['returns'];
    }
}
