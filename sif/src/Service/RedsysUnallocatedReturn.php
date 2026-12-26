<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentRepository;

/**
 * An independently attested FULL bank return of an unbooked receipt.
 * No open/spendable suspense balance, no new fiscal document, no bank call.
 * The two immutable movements and FAC044 terminal event share a transaction.
 */
final class RedsysUnallocatedReturn
{
    private function __construct(private PDO $db,private string $order,private string $fingerprint,
        private array $disposition) {}

    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('FAC044 unallocated full bank return requires review');}

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('FAC044 full return evidence read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function ownerLock(PDO $db,string $order):void
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&$db->inTransaction());
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $q=$db->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');
        self::need($q->execute(['sif:redsys:order:'.substr(hash('sha256',$order),0,40)])&&(int)$q->fetchColumn()===1);
    }

    /** The real current set of signed hashes, for both normal and quarantined
     * custody. A normal receipt must also have the original worker incident. */
    public static function context(PDO $db,string $order,?int $job):array
    {
        self::ownerLock($db,$order);
        if ($job!==null) RedsysUnallocatedReceiptOwner::lockedProof($db,$job,$order);
        $proof=RedsysQuarantinedReceiptOwner::currentProof($db,$order,$job===null);
        return ['proof'=>$proof,'fingerprint'=>RedsysQuarantinedReceiptOwner::display($proof)['quarantine_fingerprint']];
    }

    public static function fromCurrentSource(PDO $db,string $order,?int $job):?self
    {
        $context=self::context($db,$order,$job);
        $d=RedsysReceiptDisposition::published($order,$context['fingerprint']);
        if ($d===null||$d['decision']!=='FULL_RETURN_UNALLOCATED') return null;
        self::assertSelectedReceipt($context['proof'],$d);
        $obj=new self($db,$order,$context['fingerprint'],$d);
        $obj->assertUnbooked($db);
        return $obj;
    }

    public static function assertSelectedReceipt(array $proof,array $d):void
    {
        self::need(($d['decision']??null)==='FULL_RETURN_UNALLOCATED'
            && ($d['original_payer_returned']??null)===true&&($d['no_fiscal_document_required']??null)===true
            && is_int($d['amount_cents']??null)&&$d['amount_cents']>0&&($d['return_cents']??null)===$d['amount_cents']);
        $selected=array_filter($proof['evidence']??[],static fn(array $e):bool=>
            $e['sha256']===$d['receipt_sha256']&&(int)$e['response']<=99&&$e['reported_cents']===$d['amount_cents']);
        self::need(count($selected)===1);
    }

    /** No concurrent worker or known fiscal/monetary materialization. A
     * preexisting invoice for another receipt is not changed. Commercial
     * authority MUST also attest that no fiscal document is due for this one. */
    public function assertUnbooked(PDO $db):void
    {
        self::need($db===$this->db);
        self::ownerLock($db,$this->order);
        $proof=RedsysQuarantinedReceiptOwner::currentProof($db,$this->order,false);
        self::need(RedsysQuarantinedReceiptOwner::display($proof)['quarantine_fingerprint']===$this->fingerprint);
        self::assertSelectedReceipt($proof,$this->disposition);
        RedsysReceiptDisposition::assertNoCapture($db,$this->order);
        self::assertNoFiscalHandoff($db,$this->order);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        self::need($repo->findByExternalReceipt($db,['provider_ref'=>$this->disposition['return_provider_ref']],true)===null);
        foreach (self::payloads($this->order,$this->disposition) as $p)
            self::need($repo->findByIdempotencyKey($db,$p['idempotency_key'],true)===null);
    }

    private static function assertNoFiscalHandoff(PDO $db,string $order):void
    {
        self::need(self::rows($db,"SELECT q.ID FROM redsys_callback_queue q LEFT JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
            LEFT JOIN redsys_notifications n ON n.ID=q.NOTIFICATION_ID
            WHERE (i.DS_ORDER=? OR n.DS_ORDER=?) AND (q.STATUS<>'INCIDENT' OR q.UUID_FACTURA IS NOT NULL OR q.UUID_PAYMENT IS NOT NULL
              OR q.RESULT_JSON IS NOT NULL OR q.PROCESSED_AT IS NOT NULL OR q.LOCKED_BY IS NOT NULL OR q.LOCKED_AT IS NOT NULL)
            LIMIT 1 FOR UPDATE",[$order,$order])===[]);
        self::need(self::rows($db,'SELECT ID FROM fact_rels WHERE DS_ORDER=? LIMIT 1 FOR UPDATE',[$order])===[]);
        self::need(self::rows($db,'SELECT 1 FROM course_payment_fiscal_allocation WHERE DS_ORDER=? LIMIT 1 FOR UPDATE',[$order])===[]);
    }

    /** Only the typed owner can invoke the private monetary port. Both
     * payloads use the canonical repository and external receipt claims. */
    public function commands(PDO $db):array
    {
        $this->assertUnbooked($db);
        return self::payloads($this->order,$this->disposition);
    }

    public function eventProof(array $payments):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($payments['charge_uuid']??null)
            && CourseReceiptOwnershipJournal::uuid($payments['refund_uuid']??null)
            && $payments['charge_uuid']!==$payments['refund_uuid']);
        return ['schema'=>'FAC044_UNALLOCATED_RETURN_V1','ds_order'=>$this->order,
            'custody_fingerprint'=>$this->fingerprint]+$payments+$this->disposition;
    }

    public static function payloads(string $order,array $d):array
    {
        RedsysUnallocatedReceiptOwner::identity($order);
        self::need(is_int($d['amount_cents']??null)&&$d['amount_cents']>0&&($d['return_cents']??null)===$d['amount_cents']
            && ($d['return_provider_ref']??null)!==$order);
        $n=$d['amount_cents'];
        $amount=intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);
        $base=['method'=>'REDSYS','source_channel'=>'RECONCILIATION','amount'=>$amount,'idpag'=>null,'allocations'=>[]];
        return [
            'charge'=>$base+['idempotency_key'=>'FAC044|CUSTODY_RETURN|CHARGE|'.$order,'movement_type'=>'CHARGE',
                'ds_order'=>$order,'movement_date'=>$d['capture_date'],'notes'=>'FAC044 verified unallocated full return: original capture'],
            'refund'=>$base+['idempotency_key'=>'FAC044|CUSTODY_RETURN|REFUND|'.$order,'movement_type'=>'REFUND',
                'provider_ref'=>$d['return_provider_ref'],'movement_date'=>$d['return_date'],'notes'=>'FAC044 verified unallocated full return: bank return'],
        ];
    }

    /** Independent current revalidation of the immutable two movements.
     * Never infer completion only from the display JSON. */
    public static function verifyTerminal(PDO $db,string $order,array $event):bool
    {
        try {
            self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::uuid($event['charge_uuid']??null)
                && CourseReceiptOwnershipJournal::uuid($event['refund_uuid']??null)&&$event['charge_uuid']!==$event['refund_uuid']
                && ($event['schema']??null)==='FAC044_UNALLOCATED_RETURN_V1'&&($event['ds_order']??null)===$order);
            $proof=RedsysQuarantinedReceiptOwner::currentProof($db,$order,false);
            self::need(RedsysQuarantinedReceiptOwner::display($proof)['quarantine_fingerprint']===($event['custody_fingerprint']??null));
            self::assertSelectedReceipt($proof,$event);
            foreach (['bank_sha256','commercial_sha256','source_sha256','pair_sha256'] as $key)
                self::need(CourseReceiptOwnershipJournal::sha($event[$key]??null));
            self::assertNoFiscalHandoff($db,$order);
            $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
            foreach (self::payloads($order,$event) as $kind=>$payload) {
                $uuid=$event[$kind.'_uuid'];
                $p=$repo->findByIdempotencyKey($db,$payload['idempotency_key'],true);
                $external=$repo->findByExternalReceipt($db,$payload,true);
                $claim=$kind==='charge'?'DS_ORDER|'.$order:'PROVIDER_REF|'.$event['return_provider_ref'];
                $claims=self::rows($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY=? FOR UPDATE',[$claim]);
                self::need(is_array($p)&&is_array($external)&&$p['UUID_PAYMENT']===$uuid&&$external['UUID_PAYMENT']===$uuid
                    && $claims===[['UUID_PAYMENT'=>$uuid]]
                    && (int)$p['PAYLOAD_HASH_VERSION']===2&&$p['SOURCE_CHANNEL']==='RECONCILIATION'
                    && $p['TIPUS_MOVIMENT']===$payload['movement_type']&&$p['METODE']==='REDSYS'&&$p['ESTAT']==='CONFIRMED'
                    && $p['IMPORT']===$payload['amount']&&$p['IDPAG']===null
                    && $p['DATA_MOVIMENT']===$payload['movement_date']
                    && hash_equals($p['PAYLOAD_HASH'],(new PayloadIdempotencyValidator())->calculateHash($payload))
                    && self::rows($db,'SELECT ID FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 1 FOR UPDATE',[$uuid])===[]
                    && self::rows($db,'SELECT ID FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 1 FOR UPDATE',[$uuid])===[]);
            }
            return true;
        } catch (\DomainException|\JsonException|\Prisma\Sif\Exception\SifException) {return false;}
    }
}
