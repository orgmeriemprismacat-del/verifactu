<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Custody review only. REVIEW_REQUIRED is never a spendable receipt. */
final class RedsysQuarantinedReceiptOwner
{
    private static function need(bool $ok):void
    {
        if (!$ok) throw new \DomainException('FAC044 quarantine requires review');
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \RuntimeException('FAC044 quarantine read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function candidates(PDO $db,string $after=''):array
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled());
        if ($after!=='') RedsysUnallocatedReceiptOwner::identity($after);
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $rows=self::rows($db,"SELECT DISTINCT DS_ORDER FROM redsys_signed_callback_evidence
            WHERE STATUS='REVIEW_REQUIRED' AND DS_ORDER>? ORDER BY DS_ORDER LIMIT 101",[$after]);
        $more=count($rows)>100;$rows=array_slice($rows,0,100);
        return ['rows'=>$rows,'next_after'=>$more?end($rows)['DS_ORDER']:null];
    }

    public function process(PDO $db,string $order,array $roster,bool $apply=false):string
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&!$db->inTransaction());
        RedsysUnallocatedReceiptOwner::identity($order);
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try {
            if (!$db->beginTransaction()) throw new \RuntimeException('Quarantine transaction unavailable');
            try {
                $cases=new PendingRefundCases($db);
                $out=$cases->revisitCustodyBalance($order,$apply);
                if ($out===null) {
                    $out=$cases->recordQuarantinedReceiptReview($order,$roster,$apply);
                    if ($out==='REUSED') $out=$cases->resolveQuarantinedReceipt($order,$apply);
                }
                if ($apply ? !$db->commit() : !$db->rollBack()) throw new \RuntimeException('Quarantine transaction uncertain');
                return $out;
            } catch (\Throwable $e) {
                if ($db->inTransaction()&&!$db->rollBack()) throw new \RuntimeException('Quarantine cleanup uncertain',0,$e);
                throw $e;
            }
        } finally {RedsysOrderCriticalSection::release($db,$lock);}
    }

    public static function lockedProof(PDO $db,string $order):array
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&$db->inTransaction());
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $lock='sif:redsys:order:'.substr(hash('sha256',$order),0,40);
        $q=$db->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');
        self::need($q->execute([$lock])&&(int)$q->fetchColumn()===1);
        return self::currentProof($db,$order);
    }

    public static function currentProof(PDO $db,string $order,bool $requireQuarantine=true):array
    {
        self::need($db->inTransaction());
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        return self::proof($order,self::rows($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,SIGNATURE_VERSION,
            SIGNED_PAYLOAD_JSON,STATUS FROM redsys_signed_callback_evidence WHERE DS_ORDER=? ORDER BY PAYLOAD_HASH LIMIT 101 FOR UPDATE',[$order]),$requireQuarantine);
    }

    /** Preserve every conflicting evidence hash. Never select one of several
     * reported amounts or claim independent verification of a retired key. */
    public static function proof(string $order,array $rows,bool $requireQuarantine=true):array
    {
        RedsysUnallocatedReceiptOwner::identity($order);
        self::need(count($rows)>0&&count($rows)<=100);
        $entries=[];$quarantined=false;$approved=false;
        foreach ($rows as $r) {
            $s=json_decode((string)($r['SIGNED_PAYLOAD_JSON']??''),true,16,JSON_THROW_ON_ERROR);
            $hash=$r['PAYLOAD_HASH']??null;$amount=$r['IMPORT']??null;$response=$r['RESPONSE_CODE']??null;
            $status=$r['STATUS']??null;
            self::need(is_array($s)&&($s['schema']??null)==='REDSYS_SIGNED_CALLBACK/1'
                && ($r['DS_ORDER']??null)===$order&&($s['ds_order']??null)===$order
                && is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash)===1&&!isset($entries[$hash])
                && ($s['signed_parameters_sha256']??null)===$hash&&is_string($s['merchant_parameters']??null)
                && hash_equals($hash,hash('sha256',$s['merchant_parameters']))
                && is_string($s['received_signature']??null)&&$s['received_signature']!==''
                && in_array($status,['CAPTURED','REVIEW_REQUIRED'],true)
                && in_array($r['SIGNATURE_VERSION']??null,['HMAC_SHA256_V1','HMAC_SHA512_V2'],true)
                && ($s['signature_version']??null)===$r['SIGNATURE_VERSION']
                && ($s['currency']??null)==='EUR'
                && is_string($amount)&&preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$amount)===1&&$amount!=='0.00'
                && ($s['amount']??null)===$amount&&is_string($response)&&preg_match('/^[0-9]{1,4}$/D',$response)===1
                && ($s['response_code']??null)===$response);
            $quarantined=$quarantined||$status==='REVIEW_REQUIRED';
            $approved=$approved||(int)$response<=99;
            $entries[$hash]=['sha256'=>$hash,'reported_cents'=>(int)str_replace('.','',$amount),'response'=>$response,'status'=>$status];
        }
        self::need(!$requireQuarantine||$quarantined);
        ksort($entries,SORT_STRING);
        return ['schema'=>'FAC044_QUARANTINE_V1','ds_order'=>$order,'evidence'=>array_values($entries),'reported_cents'=>count($entries)===1&&$approved?reset($entries)['reported_cents']:null];
    }

    /** Diagnostic only: a unique authorized bank capture larger than the
     * immutable reserved checkout amount. This is not a fiscal excess or an
     * authorization to refund, and never selects from conflicting approvals. */
    public static function overcaptureCents(array $proof,int $expected):?int
    {
        if ($expected<=0) return null;
        $approved=array_values(array_filter($proof['evidence']??[],static fn(array $e):bool=>
            isset($e['response'],$e['reported_cents'])&&ctype_digit((string)$e['response'])&&(int)$e['response']<=99));
        if (count($approved)!==1||!is_int($approved[0]['reported_cents'])||$approved[0]['reported_cents']<=$expected) return null;
        return $approved[0]['reported_cents']-$expected;
    }

    /** Re-read real intent under the existing order lock; preserve the
     * custody fingerprint unchanged and never use a browser-supplied price. */
    public static function overcapture(PDO $db,string $order,array $proof):?int
    {
        self::need($db->inTransaction()&&($proof['ds_order']??null)===$order);
        $rows=self::rows($db,"SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,EXPECTED_AMOUNT,SNAPSHOT_JSON
            FROM redsys_payment_intent WHERE DS_ORDER=? LIMIT 2 FOR UPDATE",[$order]);
        if (count($rows)!==1) return null;
        $r=$rows[0];$amount=$r['EXPECTED_AMOUNT'];
        if (!in_array($r['SOURCE_TYPE'],['CURS','PACK','GRUP','USOC_ALUMNE','REGAL'],true)
            || !is_string($amount)||preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$amount)!==1) return null;
        try {RedsysUnallocatedReceiptOwner::specialistScope($r);}
        catch (\DomainException|\JsonException) {return null;}
        return self::overcaptureCents($proof,(int)str_replace('.','',$amount));
    }

    public static function display(array $proof):array
    {
        return ['reference'=>$proof['ds_order'],'student'=>'Titular pendent d’acreditar','dni'=>'',
            'course'=>'Redsys','course_code'=>'Custòdia bancària','origin'=>'Rebut en quarantena','enrollment_ids'=>[],
            'charges'=>[],'invoices'=>[],'reason'=>'Rebut amb confiança o coherència pendent de verificar; no acredita un cobrament disponible.',
            'unallocated_receipt'=>true,'allocation_status'=>'QUARANTINE_REVIEW','fiscal_status'=>'PENDING_REVIEW',
            'reported_cents'=>$proof['reported_cents'],'quarantine_fingerprint'=>hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR))];
    }
}
