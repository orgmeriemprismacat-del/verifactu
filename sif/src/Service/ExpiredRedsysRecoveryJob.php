<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Discovery + authenticated proof + canonical owner. Never creates a DS_ORDER,
 * a payment, invoice, callback, checkout, or new commercial obligation. */
final class ExpiredRedsysRecoveryJob
{
    // Discovery is an optimization, NOT the authority for retirement. All six
    // custody checks are repeated by the existing owners under their own locks.
    private const DISCOVERY = "FROM redsys_payment_intent i
        WHERE i.SOURCE_TYPE IN ('CURS','PACK','GRUP','USOC_ALUMNE','REGAL')
          AND i.STATUS='PENDING' AND i.EXPIRES_AT IS NOT NULL AND i.EXPIRES_AT<=UTC_TIMESTAMP()
          AND i.DS_ORDER REGEXP '^[0-9]{4}[A-Za-z0-9]{0,8}$'
          AND NOT EXISTS(SELECT 1 FROM redsys_notifications n WHERE n.DS_ORDER=i.DS_ORDER)
          AND NOT EXISTS(SELECT 1 FROM redsys_signed_callback_evidence e WHERE e.DS_ORDER=i.DS_ORDER)
          AND NOT EXISTS(SELECT 1 FROM payment_transaction p WHERE p.DS_ORDER=i.DS_ORDER)
          AND NOT EXISTS(SELECT 1 FROM redsys_callback_queue q WHERE q.UUID_INTENT=i.UUID_INTENT)
          AND NOT EXISTS(SELECT 1 FROM payment_external_receipt_claim c WHERE c.RECEIPT_KEY=CONCAT('DS_ORDER|',i.DS_ORDER))
          AND NOT EXISTS(SELECT 1 FROM course_payment_fiscal_link f WHERE f.DS_ORDER=i.DS_ORDER)
          AND NOT EXISTS(SELECT 1 FROM redsys_verified_intent_retirement r WHERE r.UUID_INTENT=i.UUID_INTENT)
          AND NOT EXISTS(SELECT 1 FROM redsys_payment_intent_revocation v WHERE v.UUID_INTENT=i.UUID_INTENT)";

    public function __construct(private readonly \PDO $db,private readonly string $merchant,private readonly string $actor)
    {
        if(!ExpiredRedsysRecoveryProof::merchantCode($merchant))throw new \RuntimeException('RECOVERY_MERCHANT_UNAVAILABLE');
    }

    public function counts():array
    {
        $stmt=$this->db->query('SELECT i.SOURCE_TYPE,COUNT(1) AS N '.self::DISCOVERY.' GROUP BY i.SOURCE_TYPE');
        if(!$stmt instanceof \PDOStatement)throw new \RuntimeException('RECOVERY_DISCOVERY_UNAVAILABLE');
        $counts=array_fill_keys(ExpiredRedsysRecoveryProof::SOURCES,0);
        $found=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($found)||!in_array($stmt->errorCode(),[null,'00000','02000'],true))throw new \RuntimeException('RECOVERY_DISCOVERY_UNAVAILABLE');
        foreach($found as $row){
            if(!array_key_exists($row['SOURCE_TYPE'],$counts))throw new \RuntimeException('RECOVERY_DISCOVERY_SCOPE_INVALID');
            $counts[$row['SOURCE_TYPE']]=(int)$row['N'];
        }
        return $counts;
    }

    private function requests(string $cursor):array
    {
        $stmt=$this->db->prepare('SELECT i.UUID_INTENT,i.DS_ORDER,i.SOURCE_TYPE,i.EXPECTED_AMOUNT,i.CURRENCY,i.TERMINAL,i.EXPIRES_AT '.self::DISCOVERY.' AND i.DS_ORDER>? ORDER BY i.DS_ORDER LIMIT '.ExpiredRedsysRecoveryProof::MAX_BATCH);
        if(!$stmt||!$stmt->execute([$cursor]))throw new \RuntimeException('RECOVERY_DISCOVERY_UNAVAILABLE');
        $rows=[]; $discovered=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($discovered)||!in_array($stmt->errorCode(),[null,'00000','02000'],true))throw new \RuntimeException('RECOVERY_DISCOVERY_UNAVAILABLE');
        foreach($discovered as $row){
            if(!ExpiredRedsysRecoveryProof::order($row['DS_ORDER']))throw new \RuntimeException('RECOVERY_DISCOVERY_ORDER_INVALID');
            $cursor=$row['DS_ORDER'];
            // No fiscal/personal snapshot or customer identifier ever leaves SIF.
            if(ExpiredRedsysRecoveryProof::utc($row['EXPIRES_AT'])===null)continue;
            $rows[]=['uuid_intent'=>$row['UUID_INTENT'],'ds_order'=>$row['DS_ORDER'],'source_type'=>$row['SOURCE_TYPE'],
                'amount'=>$row['EXPECTED_AMOUNT'],'currency'=>$row['CURRENCY'],'terminal'=>$row['TERMINAL'],'expires_at'=>$row['EXPIRES_AT']];
        }
        // Wrap the keyset next run, including when all remaining rows resist
        // retirement. Newer eligible orders are not starved by older unknowns.
        return [$rows,count($discovered)===ExpiredRedsysRecoveryProof::MAX_BATCH?$cursor:''];
    }

    public function run(?ExpiredRedsysRecoveryInbox $inbox,string $key,bool $apply):array
    {
        ExpiredRedsysRecoveryPolicy::assertCli($this->db,$this->actor,$apply);
        if($inbox===null)return ['status'=>'WAITING_PRIVATE_INBOX','mode'=>$apply?'APPLY':'PREFLIGHT','candidates'=>$this->counts(),'retired'=>0];
        $inbox->assertEnvironment(ExpiredRedsysRecoveryPolicy::environment());
        return $inbox->underLock(function()use($inbox,$key,$apply):array {
            $counts=$this->counts();
            // Publish the next request even if no proof has arrived yet.
            [$requested,$cursor]=$this->requests($inbox->cursor($this->merchant));
            $inbox->publish($this->merchant,$requested,$cursor);
            $proofs=$inbox->proofs($key,$this->merchant);
            $report=['status'=>$proofs===null||$proofs===[]?'WAITING_BANK_EVIDENCE':'COMPLETED',
                'mode'=>$apply?'APPLY':'PREFLIGHT','candidates'=>$counts,'requested'=>count($requested),
                'proofs'=>count($proofs??[]),'eligible'=>0,'retired'=>0,'skipped'=>0,'review'=>0,'gated'=>0,'errors'=>0];
            foreach($proofs??[] as $proof){
                try{
                    $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($this->db,$proof->dsOrder());
                    if(!$intent||($intent['STATUS']??null)!=='PENDING'){$report['skipped']++;continue;}
                    $proof->assertMatches($intent);
                    ExpiredRedsysRecoveryPolicy::assertProof($proof);
                    $owner=ExpiredRedsysRecoveryPolicy::owner($proof->sourceType());
                    if($owner===SignedDeniedGiftIntentRetirement::class){
                        if(!SignedDeniedGiftIntentRetirement::enabled()){$report['gated']++;continue;}
                        $result=(new SignedDeniedGiftIntentRetirement())->retireAutomatically($this->db,$proof,$this->actor,$apply);
                    }else{
                        $result=(new $owner())->retire($this->db,$proof->canonical(),$this->actor,$apply,$proof);
                    }
                    if($apply&&($result['retired']??null)===true)$report['retired']++;
                    elseif(!$apply&&($result['eligible']??null)===true&&($result['retired']??null)===false)$report['eligible']++;
                    else throw new \RuntimeException('RECOVERY_OWNER_RESULT_UNCERTAIN');
                }catch(SifException $e){
                    if($e->getCode()===409||$e->getCode()===422||$e->getCode()===400){$report['review']++;continue;}
                    if($e->getCode()===403){$report['gated']++;continue;}
                    // An uncertain commit/DB failure is not safe to continue on
                    // this connection. The next run rereads canonical state.
                    $report['errors']++;$report['status']='ERROR';break;
                }catch(\Throwable){$report['errors']++;$report['status']='ERROR';break;}
            }
            return $report;
        });
    }
}
