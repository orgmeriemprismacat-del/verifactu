<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Bounded, cyclic recovery of fiscal candidates from the committed Redsys
 * queue. No new fiscal/payment job, no mutation of the bank callback, no SMTP.
 * Checkpoint contains only a numeric queue ID, never fiscal or personal data.
 */
final class GiftFiscalDeliverySweep
{
    /** $connect returns a fresh, independent SIF connection for every enqueue. */
    public function run(\PDO $scan, callable $connect, string $sifRoot, string $documentRoot, int $limit=20): array
    {
        $summary=['scanned'=>0,'enqueued'=>0,'waiting'=>0,'buyer_scope'=>0,'review'=>0,'blocked'=>0];
        if (!GiftFiscalDeliveryProducer::enabled()) return $summary;
        if ($limit<1 || $limit>100 || $scan->inTransaction()
            || $scan->getAttribute(\PDO::ATTR_ERRMODE)!==\PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('REGAL fiscal sweep requires independent committed reads');
        }
        GiftFiscalDeliveryPolicy::assertRuntime($scan);
        // Separate from per-invoice fence; the scan connection never runs a producer.
        $lock='uc017_fiscal_sweep_v1';
        if ($this->lock($scan,'SELECT GET_LOCK(?,0)',$lock)!=='1') {
            $summary['blocked']=1;
            return $summary;
        }
        try {
            $directory=$sifRoot.'/private/logs';
            if (!is_dir($directory) || realpath($directory)!==$directory || is_link($directory)) {
                throw SifException::unavailable('REGAL fiscal sweep checkpoint unavailable');
            }
            $path=$directory.'/regal-fiscal-sweep-'.getenv('SIF_ENV').'.cursor';
            $cursor=$this->readCursor($path);
            $stmt=$scan->prepare("SELECT q.ID, q.UUID_FACTURA FROM redsys_callback_queue q
                JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
                WHERE q.ID>? AND q.STATUS='PROCESSED' AND q.UUID_FACTURA IS NOT NULL
                  AND q.UUID_PAYMENT IS NOT NULL AND i.SOURCE_TYPE='REGAL'
                  AND JSON_CONTAINS_PATH(i.SNAPSHOT_JSON,'one','$.fiscal_checkout_evidence')=1
                  AND NOT EXISTS (SELECT 1 FROM notification_outbox n
                    WHERE n.UUID_FACTURA=q.UUID_FACTURA AND n.TEMPLATE_CODE=?)
                ORDER BY q.ID ASC LIMIT ".$limit);
            if (!$stmt||$stmt->execute([$cursor,GiftFiscalDeliveryPlanner::TEMPLATE])!==true) {
                throw SifException::unavailable('REGAL fiscal sweep selection unavailable');
            }
            $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)||!in_array($stmt->errorCode(),['00000','02000'],true)) {
                throw SifException::unavailable('REGAL fiscal sweep selection unavailable');
            }
            $stmt->closeCursor();
            $last=$cursor;
            foreach ($rows as $row) {
                if (!GiftFiscalDeliveryProducer::enabled()) {++$summary['blocked']; return $summary;}
                $id=self::cursor($row['ID']??null);
                if ($id==='0' || self::compareCursor($id,$last)<=0) {
                    throw SifException::conflict('REGAL fiscal sweep queue order invalid');
                }
                // Advance BEFORE work so a permanently corrupt record, crash,
                // or uncertain commit cannot starve the following invoice.
                // All skipped work is revisited after wrap; outbox idempotency
                // handles replay if COMMIT succeeded before a process died.
                $this->storeCursor($path,$id);
                $last=$id;
                ++$summary['scanned'];
                $db=null;
                try {
                    $invoice=$row['UUID_FACTURA']??null;
                    if (!is_string($invoice)||!PrivatePaymentNotificationWorker::validNotificationUuid($invoice)) {
                        throw SifException::conflict('REGAL fiscal sweep invoice invalid');
                    }
                    $db=$connect();
                    if (!$db instanceof \PDO || $db===$scan) {
                        throw SifException::conflict('REGAL fiscal producer connection not independent');
                    }
                    $result=(new GiftFiscalDeliveryProducer())->enqueue($db,$invoice,$documentRoot);
                    $bucket=match ($result['state']??null) {
                        'PENDING'=>($result['queued']??false)===true?'enqueued':'review',
                        'WAITING_PDF','EXISTING_PENDING'=>'waiting',
                        'BUYER_SCOPE'=>'buyer_scope',
                        'POLICY_DISABLED'=>'blocked',
                        default=>'review',
                    };
                    ++$summary[$bucket];
                } catch (\Throwable) {
                    // No exception text, email, PDF path or payload in output.
                    ++$summary['review'];
                } finally {
                    // Never reuse a possibly uncertain producer connection.
                    $db=null;
                }
            }
            if (count($rows)<$limit) $this->storeCursor($path,'0');
            return $summary;
        } finally {
            if ($this->lock($scan,'SELECT RELEASE_LOCK(?)',$lock)!=='1') {
                throw SifException::unavailable('REGAL fiscal sweep lock release uncertain');
            }
        }
    }

    /** Canonical unsigned BIGINT text, no float coercion. */
    public static function cursor(mixed $value): string
    {
        if ((!is_string($value)&&!is_int($value))
            || preg_match('/^(?:0|[1-9][0-9]{0,19})$/D',(string)$value)!==1
            || self::compareCursor((string)$value,'18446744073709551615')>0) {
            throw SifException::conflict('REGAL fiscal sweep cursor invalid');
        }
        return (string)$value;
    }

    private static function compareCursor(string $a,string $b): int
    {
        return strlen($a)<=>strlen($b) ?: strcmp($a,$b);
    }

    private function readCursor(string $path): string
    {
        if (is_link($path)) throw SifException::conflict('REGAL fiscal checkpoint alias forbidden');
        if (!file_exists($path)) return '0';
        if (!is_file($path) || (fileperms($path)&0077)!==0) {
            throw SifException::unavailable('REGAL fiscal checkpoint permissions invalid');
        }
        $bytes=file_get_contents($path,false,null,0,24);
        if (!is_string($bytes)||preg_match('/^(?:0|[1-9][0-9]{0,19})\n$/D',$bytes)!==1) {
            throw SifException::conflict('REGAL fiscal checkpoint malformed');
        }
        return self::cursor(substr($bytes,0,-1));
    }

    private function storeCursor(string $path,string $id): void
    {
        $id=self::cursor($id);
        if (is_link($path)) throw SifException::conflict('REGAL fiscal checkpoint alias forbidden');
        $tmp=dirname($path).'/.regal-fiscal-'.bin2hex(random_bytes(12));
        $fh=fopen($tmp,'x');
        if ($fh===false) throw SifException::unavailable('REGAL fiscal checkpoint create failed');
        try {
            try {
                if (!chmod($tmp,0600)||fwrite($fh,$id."\n")!==strlen($id)+1||!fflush($fh)) {
                    throw SifException::unavailable('REGAL fiscal checkpoint write failed');
                }
            } finally {fclose($fh);}
            if (is_link($path)||!rename($tmp,$path)) {
                throw SifException::unavailable('REGAL fiscal checkpoint publish failed');
            }
        } finally {if (is_file($tmp)) unlink($tmp);}
    }

    private function lock(\PDO $db,string $sql,string $name): string
    {
        $stmt=$db->prepare($sql);
        if (!$stmt||$stmt->execute([$name])!==true) throw SifException::unavailable('REGAL fiscal sweep lock unavailable');
        $value=$stmt->fetchColumn();
        if (!is_string($value)&&!is_int($value)) throw SifException::unavailable('REGAL fiscal sweep lock uncertain');
        return (string)$value;
    }
}
