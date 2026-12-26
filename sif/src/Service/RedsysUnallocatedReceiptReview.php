<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;

/**
 * Diagnostic only. Called after a functional settlement rejection, under the
 * current order lock. Never constructs a CHARGE, fiscal link, lot or FAC044
 * reservation out of an unallocated bank receipt.
 */
final class RedsysUnallocatedReceiptReview
{
    private const SOURCES = ['CURS', 'PACK', 'GRUP', 'USOC_ALUMNE', 'REGAL'];

    public function inspect(\PDO $db, array $job, SifException $failure): ?array
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_PENDING_REFUNDS_DEV') !== '1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV') !== '1'
            || $db->inTransaction() || !in_array($job['SOURCE_TYPE'] ?? null, self::SOURCES, true)) {
            return null;
        }
        // Diagnostic is deliberately restricted to the existing DEV database.
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') return null;
        if (!$db->beginTransaction()) throw new \RuntimeException('Receipt evidence transaction unavailable');
        try {
            $current = $this->rows($db, self::receiptSql() . ' WHERE q.ID = ? LIMIT 2', [(int) $job['ID']]);
            if (count($current) !== 1 || !self::authenticated($current[0])) return null;
            $new = $current[0];
            if ($new['DS_ORDER'] !== ($job['DS_ORDER'] ?? null)
                || $new['UUID_INTENT'] !== ($job['UUID_INTENT'] ?? null)
                || $new['SOURCE_TYPE'] !== ($job['SOURCE_TYPE'] ?? null)
                || $new['SOURCE_ID'] !== ($job['SOURCE_ID'] ?? null)
                || (int)$new['NOTIFICATION_ID'] !== (int)$job['NOTIFICATION_ID']
                || $new['QUEUE_STATUS'] !== 'PROCESSING') return null;
            $payments = new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator());
            if ($payments->findByExternalReceipt($db, ['ds_order' => $new['DS_ORDER']]) !== null) return null;
            // Do not infer duplicates from DNI, amount, IDPAG or a second
            // callback alone. Exact frozen business operation AND receipt.
            $prior = $this->rows($db, self::receiptSql() . "
                WHERE i.SOURCE_TYPE = ? AND i.SOURCE_ID = ?
                  AND i.DS_ORDER <> ? AND q.STATUS = 'PROCESSED'
                ORDER BY q.ID DESC LIMIT 101",
                [$new['SOURCE_TYPE'], $new['SOURCE_ID'], $new['DS_ORDER']]);
            if (count($prior) > 100) return null; // bounded, never sample and claim uniqueness
            $matches = [];
            foreach ($prior as $old) {
                if (!self::sameObligation($new, $old)) continue;
                $p = $payments->findByExternalReceipt($db, ['ds_order' => $old['DS_ORDER']]);
                if (!is_array($p)) continue;
                $allocation = $this->rows($db, 'SELECT COUNT(*) AS N, SUM(IMPORT_ASSIGNAT) AS TOTAL
                    FROM payment_allocation WHERE UUID_PAYMENT = ?', [$p['UUID_PAYMENT']]);
                if (self::settled($old, $p, $allocation[0] ?? [])) $matches[] = $old;
            }
            $base = ['source_type'=>$new['SOURCE_TYPE'], 'source_id'=>$new['SOURCE_ID'],
                'uuid_intent'=>$new['UUID_INTENT'], 'ds_order'=>$new['DS_ORDER'],
                'receipt_sha256'=>$new['PAYLOAD_HASH'], 'bank_amount'=>$new['IMPORT'],
                'currency'=>'EUR', 'available_for_refund'=>false];
            if (count($matches) === 1) {
                $old = $matches[0];
                return $base + ['classification'=>'DUPLICATE_UNALLOCATED',
                    'original_ds_order'=>$old['DS_ORDER'], 'original_uuid_payment'=>$old['UUID_PAYMENT'],
                    'original_receipt_sha256'=>$old['PAYLOAD_HASH']];
            }
            if ($matches !== []) return null; // conflicting original candidates
            $excess = $failure->courseExcessEvidence();
            if ($new['SOURCE_TYPE'] === 'CURS' && self::validExcess($new, $excess)) {
                return $base + ['classification'=>'EXCESS_UNALLOCATED',
                    'contract_cents'=>$excess['contract_cents'],
                    'confirmed_cents'=>$excess['confirmed_cents'],
                    'excess_cents'=>$excess['excess_cents']];
            }
            return null;
        } finally {
            // No writes; never commit another owner's transaction.
            if (!$db->inTransaction() || !$db->rollBack()) {
                throw new \RuntimeException('Receipt evidence transaction cleanup uncertain');
            }
        }
    }

    public static function receiptSql(): string
    {
        return "SELECT i.UUID_INTENT,i.DS_ORDER,i.SOURCE_TYPE,i.SOURCE_ID,i.IDPAG,
            i.EXPECTED_AMOUNT,i.CURRENCY,i.TERMINAL,i.EXPIRES_AT,i.SNAPSHOT_JSON,
            q.STATUS AS QUEUE_STATUS,q.UUID_PAYMENT,q.NOTIFICATION_ID,
            n.IDPAG AS NOTIFICATION_IDPAG,n.IMPORT,n.RESPONSE_CODE,n.SIGNATURE_VALID,n.STATUS AS NOTIFICATION_STATUS,
            n.PAYLOAD_HASH,e.STATUS AS CUSTODY_STATUS,e.SIGNED_PAYLOAD_JSON,
            e.IMPORT AS CUSTODY_AMOUNT,e.RESPONSE_CODE AS CUSTODY_RESPONSE,
            (SELECT COUNT(*) FROM redsys_signed_callback_evidence z
                WHERE z.DS_ORDER=i.DS_ORDER) AS CUSTODY_COUNT
            FROM redsys_callback_queue q JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
            JOIN redsys_notifications n ON n.ID=q.NOTIFICATION_ID AND BINARY n.DS_ORDER=BINARY i.DS_ORDER
            JOIN redsys_signed_callback_evidence e ON BINARY e.DS_ORDER=BINARY i.DS_ORDER
                AND BINARY e.PAYLOAD_HASH=BINARY n.PAYLOAD_HASH";
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $s=$db->prepare($sql);
        if ($s===false || !$s->execute($params)) throw new \RuntimeException('Receipt evidence read failed');
        return $s->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function authenticated(array $r): bool
    {
        $e=json_decode((string)($r['SIGNED_PAYLOAD_JSON']??''),true);
        return in_array($r['SOURCE_TYPE']??null,self::SOURCES,true)
            && array_key_exists('NOTIFICATION_IDPAG',$r) && $r['NOTIFICATION_IDPAG'] === ($r['IDPAG']??null)
            && (int)($r['CUSTODY_COUNT']??0)===1 && ($r['CUSTODY_STATUS']??null)==='CAPTURED'
            && ($r['NOTIFICATION_STATUS']??null)==='VALIDATED' && (int)($r['SIGNATURE_VALID']??0)===1
            && is_array($e) && ($e['schema']??null)==='REDSYS_SIGNED_CALLBACK/1'
            && ($e['ds_order']??null)===($r['DS_ORDER']??null)
            && ($e['currency']??null)==='EUR' && ($r['CURRENCY']??null)==='EUR'
            && (string)($e['terminal']??'')===(string)($r['TERMINAL']??'') && !empty($e['terminal'])
            && !empty($e['merchant_code']) && !empty($e['received_signature'])
            && in_array($e['signature_version']??null,['HMAC_SHA256_V1','HMAC_SHA512_V2'],true)
            && self::cents($r['IMPORT']??null)>0
            && ($r['IMPORT']??null)===($r['CUSTODY_AMOUNT']??null)
            && ($r['IMPORT']??null)===($r['EXPECTED_AMOUNT']??null)
            && ($r['IMPORT']??null)===($e['amount']??null)
            && ctype_digit((string)($r['RESPONSE_CODE']??'')) && (int)$r['RESPONSE_CODE']<=99
            && $r['RESPONSE_CODE']===($r['CUSTODY_RESPONSE']??null)
            && $r['RESPONSE_CODE']===($e['response_code']??null)
            && is_string($e['merchant_parameters']??null)
            && is_string($r['PAYLOAD_HASH']??null)
            && hash_equals($r['PAYLOAD_HASH'],hash('sha256',$e['merchant_parameters']))
            && ($e['signed_parameters_sha256']??null)===$r['PAYLOAD_HASH'];
    }

    public static function sameObligation(array $a,array $b): bool
    {
        if (!self::authenticated($a)||!self::authenticated($b)
            || $a['DS_ORDER']===$b['DS_ORDER'] || $a['UUID_INTENT']===$b['UUID_INTENT']
            || $a['PAYLOAD_HASH']===$b['PAYLOAD_HASH'] || ($b['QUEUE_STATUS']??null)!=='PROCESSED') return false;
        foreach (['SOURCE_TYPE','SOURCE_ID','IDPAG','IMPORT','CURRENCY','TERMINAL'] as $key) {
            if ($a[$key]!==$b[$key]) return false;
        }
        $x=json_decode((string)$a['SNAPSHOT_JSON'],true);
        $y=json_decode((string)$b['SNAPSHOT_JSON'],true);
        // An identical amount or purchase description is never enough:
        // require the SAME durable commercial operation, not two installments.
        if (!is_array($x)||!is_array($y)) return false;
        $op=$x['operation']['uuid']??null;
        $ex=json_decode($a['SIGNED_PAYLOAD_JSON'],true);
        $ey=json_decode($b['SIGNED_PAYLOAD_JSON'],true);
        return is_string($op) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$op)===1
            && ($y['operation']['uuid']??null)===$op
            && $ex['merchant_code']===$ey['merchant_code']
            && ($x===$y||self::sameScopedRequest($a,$b,$x,$y));
    }

    /** Scoped PACK/GRUP retries may renew a checkout timestamp/deadline.
     * Compare the native validated request identity AND all commercial
     * allocations/recipient/payer/price data. Never compare only IDPAG or
     * aggregate amount; distinct installment/request keys are not duplicates. */
    private static function sameScopedRequest(array $a,array $b,array $x,array $y):bool
    {
        if (!array_key_exists('recipient_scoped_protocol',$x)||!array_key_exists('recipient_scoped_protocol',$y)) return false;
        try {
            $first=RecipientScopedReceiptContract::fromIntent($a);
            $second=RecipientScopedReceiptContract::fromIntent($b);
            foreach (['uuid_operation','request_key','recipient_key','receipt_amount','selected_inscription_ids',
                'allocations','scope_sha256','billing','declared_payer'] as $k)
                if ($first[$k]!==$second[$k]) return false;
            foreach ([$x,$y] as $snapshot) if (!is_array($snapshot['scoped_receipt']??null)) return false;
            // Only transport timing may differ; all pricing and business state stays exact.
            unset($x['billing_confirmed_at'],$y['billing_confirmed_at'],
                $x['scoped_receipt']['expires_at'],$y['scoped_receipt']['expires_at'],
                $x['scoped_receipt']['requested_expires_at'],$y['scoped_receipt']['requested_expires_at']);
            return $x===$y;
        } catch (SifException|\JsonException) {return false;}
    }

    public static function settled(array $r,array $p,array $allocation): bool
    {
        return !empty($r['UUID_PAYMENT']) && ($p['UUID_PAYMENT']??null)===$r['UUID_PAYMENT']
            && ($p['DS_ORDER']??null)===$r['DS_ORDER'] && (string)($p['IDPAG']??'')===(string)$r['IDPAG']
            && ($p['TIPUS_MOVIMENT']??null)==='CHARGE' && ($p['METODE']??null)==='REDSYS'
            && ($p['ESTAT']??null)==='CONFIRMED' && ($p['IMPORT']??null)===$r['IMPORT']
            && (int)($allocation['N']??0)>0 && ($allocation['TOTAL']??null)===$r['IMPORT'];
    }

    public static function validExcess(array $r,?array $e): bool
    {
        if ($e===null || !self::authenticated($r)) return false;
        $s=json_decode((string)$r['SNAPSHOT_JSON'],true);
        $amount=self::cents($r['IMPORT']);
        return ($e['id_insc']??0)===(int)$r['SOURCE_ID'] && ($e['idpag']??0)===(int)$r['IDPAG']
            && ($e['receipt_cents']??0)===$amount
            && ($e['contract_cents']??0)===self::cents($s['payment']['contract_total']??$s['inscription']['A_PAGAR']??null)
            && $e['contract_cents']>0 && $e['confirmed_cents']>=0
            && $e['excess_cents']===$e['confirmed_cents']+$amount-$e['contract_cents']
            && $e['excess_cents']>0 && $e['excess_cents']<=$amount;
    }

    private static function cents(mixed $v): int
    {
        if (!is_string($v) || preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$v)!==1) return -1;
        return (int)str_replace('.','',$v);
    }
}
