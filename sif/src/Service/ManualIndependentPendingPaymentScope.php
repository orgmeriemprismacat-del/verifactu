<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * SIF-owned, opt-in UC002 eligibility for a subsequent transfer on a
 * pre-issued INDEPENDENT F1. This class never creates money. After the gate,
 * the ORIGINAL PaymentService/PaymentRepository creates the sole CHARGE and
 * assigns it to the very same F1 under its outstanding-balance lock.
 */
final class ManualIndependentPendingPaymentScope
{
    /** Classification from a SIF-locked invoice, never from the browser. */
    public static function isCandidate(array $invoice): bool
    {
        return ($invoice['SOURCE_CHANNEL'] ?? null) === 'INTRANET'
            && ($invoice['TIPUS_SERIE'] ?? null) === 'A'
            && ($invoice['TIPUS_FACTURA'] ?? null) === 'F1'
            && (int)($invoice['EMESA_ABANS_COBRAMENT'] ?? 0) === 1
            && is_string($invoice['IDEMPOTENCY_KEY'] ?? null)
            && preg_match(
                '/^INTRANET\|INDEPENDENT\|[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                $invoice['IDEMPOTENCY_KEY']
            ) === 1;
    }

    /**
     * Cross-route fence: a signed internal caller must not evade the new
     * independent-F1 eligibility guard by changing command idempotency,
     * flow_variant or disabling the ordinary UC002 pilot.
     *
     * Locks every target invoice in stable UUID order before the shared
     * PaymentService can record money. Existing course and shared payment
     * contracts are not reclassified.
     */
    public function assertNoBypass(
        PDO $db,array $payload,bool $ordinaryPilot,bool $manualValidated
    ):void {
        if (!$db->inTransaction()) {
            throw new \LogicException('Manual independent payment fence requires SIF transaction');
        }
        // Do not skip an authenticated SIF_API/CLI/ADMIN_TOOL consumer:
        // otherwise a caller could avoid the UC002 gate by changing its
        // source_channel or method while targeting the same independent F1.
        $allocations=$payload['allocations']??null;
        if (!is_array($allocations)) {
            return; // PaymentPayloadValidator rejects missing/non-array allocations.
        }
        // PaymentPayloadValidator currently accepts associative allocation
        // arrays. Scan their invoice targets too: skipping this fence would
        // allow an authenticated alternate channel to reach an independent
        // manual F1 with a non-list JSON object.
        $listShape=array_is_list($allocations);
        $targets=[];
        foreach($allocations as $allocation) {
            if (!is_array($allocation))continue;
            $uuid=$allocation['uuid_factura']??null;
            if (is_string($uuid)
                && preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',
                    $uuid
                )===1) {
                $targets[strtolower($uuid)]=true;
            }
        }
        ksort($targets,SORT_STRING);
        foreach(array_keys($targets) as $invoiceUuid) {
            $q=$db->prepare(
                'SELECT SOURCE_CHANNEL, IDEMPOTENCY_KEY, TIPUS_FACTURA,'
                . ' TIPUS_SERIE, EMESA_ABANS_COBRAMENT'
                . ' FROM factura WHERE UUID_FACTURA=? FOR UPDATE'
            );
            if (!$q instanceof \PDOStatement || !$q->execute([$invoiceUuid])) {
                throw SifException::unavailable('Cannot check original invoice source');
            }
            $invoice=$q->fetch(PDO::FETCH_ASSOC);
            if (!is_array($invoice)) {
                continue; // The ordinary payment validator rejects absent invoices.
            }
            $key=(string)($invoice['IDEMPOTENCY_KEY']??'');
            if (($invoice['SOURCE_CHANNEL']??null)==='INTRANET'
                && str_starts_with($key,'INTRANET|INDEPENDENT|')) {
                if (!$ordinaryPilot || !$manualValidated
                    || ($payload['source_channel']??null)!=='INTRANET'
                    || ($payload['method']??null)!=='TRANSFERENCIA'
                    || !$listShape
                    || count($targets)!==1 || count($allocations)!==1
                    || !self::isCandidate($invoice)) {
                    throw SifException::conflict(
                        'Independent manual invoice may only settle through the approved UC002 branch'
                    );
                }
            }
        }
    }

    /** One shared UC086 attestation contract for both signed UC002 ingress paths. */
    public static function withBankReviewAudit(array $result,array $payload):array
    {
        if(($payload['bank_reviewed']??null)!==true)throw SifException::conflict('Explicit bank review required for audit');
        $prior=$result['payment_audit_changeset']??[];
        if(!is_array($prior))throw SifException::conflict('Manual transfer audit changeset invalid');
        $result['payment_audit_changeset']=array_merge($prior,['manual_independent_review'=>[
            'scope'=>'MANUAL_INDEPENDENT_PENDING_SETTLEMENT',
            'attestation_source'=>'HUMAN_BANK_VIEWED',
            'bank'=>$payload['bank'],
            'reference_sha256'=>hash('sha256',$payload['reference']),
            'uuid_factura'=>(string)$payload['allocations'][0]['uuid_factura'],
        ]]);
        return $result;
    }

    public function assertEligible(PDO $db, array $payload, array $invoice, string $invoiceUuid): void
    {
        if (!$db->inTransaction()
            || getenv('SIF_ENV') !== 'development'
            || getenv('SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED') !== '1'
            || !self::isCandidate($invoice)
            || ($invoice['ESTAT_FACTURA'] ?? null) !== 'ISSUED') {
            throw SifException::conflict('Manual independent pending settlement is not authorized');
        }
        // The operator must explicitly attest a real BBVA/Caixa transfer
        // using an authorized UC002 payment screen. This is human review,
        // NEVER a bank-certified signature.
        $reference = $payload['reference'] ?? null;
        $bank = $payload['bank'] ?? null;
        if (($payload['movement_type'] ?? null) !== 'CHARGE'
            || ($payload['source_channel'] ?? null) !== 'INTRANET'
            || ($payload['method'] ?? null) !== 'TRANSFERENCIA'
            || ($payload['bank_reviewed'] ?? null) !== true
            || !in_array($bank, ['BBVA', 'CAIXA'], true)
            || !is_string($reference) || trim($reference) !== $reference
            || $reference === '' || strlen($reference) > 120
            || preg_match('//u', $reference) !== 1
            || preg_match('/[\x00-\x1f\x7f<>]/', $reference) === 1
            || !is_string($payload['movement_date'] ?? null)
            || ($payload['flow_variant'] ?? 'CURS') !== 'CURS'
            || !empty($payload['enrollment_allocations'])
            || !empty($payload['derive_enrollment_order'])
            || !empty($payload['inscription_id'])
            || !empty($payload['ds_order'])
            || !empty($payload['provider_ref'])) {
            throw SifException::conflict('Independent F1 requires reviewed bank transfer with no academic or PSP alias');
        }
        $allocations = $payload['allocations'] ?? null;
        if (!is_array($allocations) || count($allocations) !== 1
            || !array_is_list($allocations) || !is_array($allocations[0])
            || ($allocations[0]['uuid_factura'] ?? null) !== $invoiceUuid
            || ($allocations[0]['allocation_type'] ?? null) !== 'INVOICE_PAYMENT'
            || !is_string($allocations[0]['amount'] ?? null)
            || ($allocations[0]['amount'] ?? null) !== ($payload['amount'] ?? null)) {
            throw SifException::conflict('Independent transfer must allocate exactly to the original F1');
        }

        $this->assertOriginal($db,$invoice,$invoiceUuid);
    }

    /** Shared immutable F1 proof, independent of the payment method. */
    public function assertOriginal(PDO $db,array $invoice,string $invoiceUuid):void
    {
        if (!$db->inTransaction() || !self::isCandidate($invoice)
            || ($invoice['ESTAT_FACTURA']??null)!=='ISSUED') {
            throw SifException::conflict('Original independent F1 required');
        }
        $q = $db->prepare(
            'SELECT COMMAND_ID,UUID_FACTURA,OPERATION_DATE,TOTAL,ATTESTATION_SOURCE'
            . ' FROM manual_invoice_independent_pending_audit'
            . ' WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE'
        );
        if (!$q instanceof \PDOStatement || !$q->execute([$invoiceUuid])) {
            throw SifException::unavailable('Manual pending invoice audit unavailable');
        }
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1
            || ($rows[0]['UUID_FACTURA'] ?? null) !== $invoiceUuid
            || ($rows[0]['ATTESTATION_SOURCE'] ?? null) !== 'HUMAN_SERVICE_COMPLETED'
            || 'INTRANET|INDEPENDENT|' . ($rows[0]['COMMAND_ID'] ?? '')
                !== $invoice['IDEMPOTENCY_KEY']
            || (string)($rows[0]['TOTAL'] ?? '') !== (string)($invoice['TOTAL'] ?? '')
            || (string)($rows[0]['OPERATION_DATE'] ?? '')
                !== substr((string)($invoice['DATA_OPERACIO'] ?? ''), 0, 10)
        ) {
            throw SifException::conflict('Manual F1 cannot be proven from immutable pending audit');
        }

        // Do not turn an academic, PACK, group, gift or rectified invoice
        // into a generic independent payment by changing a payload variant.
        $correction = $db->prepare(
            'SELECT 1 FROM factura_rectificacio'
            . ' WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE'
        );
        if (!$correction instanceof \PDOStatement || !$correction->execute([$invoiceUuid])
            || $correction->fetchColumn() !== false) {
            throw SifException::conflict('Manual F1 has a rectified fiscal family');
        }
        foreach ([
            'SELECT SOURCE_TYPE FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',
            'SELECT SOURCE_TYPE FROM factura_linia WHERE UUID_FACTURA=? LIMIT 31 FOR UPDATE',
        ] as $sql) {
            $stmt = $db->prepare($sql);
            if (!$stmt instanceof \PDOStatement || !$stmt->execute([$invoiceUuid])) {
                throw SifException::unavailable('Independent F1 academic coverage lookup failed');
            }
            $types = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if (!is_array($types) || ($stmt->errorCode() !== '00000'
                && $stmt->errorCode() !== '02000')) {
                throw SifException::conflict('Independent F1 source incomplete');
            }
            foreach ($types as $type) {
                if ($type !== null && trim((string)$type) !== '') {
                    throw SifException::conflict('Invoice contains non-independent fiscal lines');
                }
            }
            if (str_contains($sql, 'FROM fact_rels') && $types !== []) {
                throw SifException::conflict('Independent F1 has forbidden fiscal relations');
            }
            if (str_contains($sql, 'FROM factura_linia')
                && (count($types) < 1 || count($types) > 30)) {
                throw SifException::conflict('Independent F1 lines not fully qualified');
            }
        }
        // PaymentService / PaymentRepository perform the definitive
        // monetary idempotency/external-reference/outstanding validation.
    }
}
