<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysGiftPaymentStatusService
{
    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private RedsysNotificationRepository $notifications,
        private RedsysCallbackQueueRepository $queue
    ) {
    }

    public function status(\PDO $db, string $dsOrder, ?int $expectedGiftId = null): array
    {
        if (preg_match('/^[A-Za-z0-9]{4,40}$/D', $dsOrder) !== 1) {
            throw SifException::validation('Invalid Redsys gift payment status input');
        }

        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if ($intent === null || ($intent['DS_ORDER'] ?? null) !== $dsOrder || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'REGAL') {
            throw SifException::notFound('Gift payment status not found');
        }

        $rawGiftId = $intent['SOURCE_ID'] ?? null;
        $giftId = (int) $rawGiftId;
        if ($giftId < 1 || (string) $giftId !== (string) $rawGiftId) {
            throw SifException::conflict('Gift payment intent has invalid source identity');
        }

        if ($expectedGiftId !== null && $expectedGiftId !== $giftId) {
            throw SifException::notFound('Gift payment status not found');
        }
        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        if ($this->signedEvidenceRequiresReview($db, $dsOrder, $notification)) {
            return $this->result($dsOrder, $giftId, 'REVIEW', null, null, null);
        }
        if ($notification !== null && (($notification['DS_ORDER'] ?? null) !== $dsOrder
            || !in_array($notification['SIGNATURE_VALID'] ?? null, [1, '1', true], true))) {
            return $this->result($dsOrder, $giftId, 'REVIEW', null, null, null);
        }
        if (($intent['STATUS'] ?? null) === 'CANCELLED' && $notification === null) {
            return $this->result($dsOrder, $giftId, 'CANCELLED', null, null, null);
        }
        if (($intent['STATUS'] ?? null) !== 'PENDING'
            || ($notification['STATUS'] ?? null) === 'REVIEW') {
            return $this->result($dsOrder, $giftId, 'REVIEW', null, null, null);
        }
        if ($notification === null) {
            if ($this->intentExpired($intent)) {
                return $this->result($dsOrder, $giftId, 'REVIEW', 'INTENT_EXPIRED', null, null);
            }

            return $this->result($dsOrder, $giftId, 'PENDING', null, null, null);
        }

        $notificationStatus = strtoupper((string) ($notification['STATUS'] ?? ''));
        if (in_array($notificationStatus, ['VALIDATED', 'ERROR'], true)
            && !$this->matchesFrozenBankTerms($intent, $notification, $notificationStatus)) {
            return $this->result($dsOrder, $giftId, 'REVIEW', null, null, null);
        }
        if ($notificationStatus === 'ERROR') {
            return $this->result($dsOrder, $giftId, 'REJECTED', null, null, null);
        }

        if ($notificationStatus !== 'VALIDATED') {
            $pending = $notificationStatus === 'RECEIVED' && !$this->intentExpired($intent);
            return $this->result($dsOrder, $giftId, $pending ? 'PENDING' : 'REVIEW', null, null, null);
        }

        $job = $this->queue->findByNotificationId($db, (int) $notification['ID']);
        if ($job === null) {
            return $this->result($dsOrder, $giftId, 'PROCESSING', null, null, null);
        }

        if (!is_string($intent['UUID_INTENT'] ?? null)
            || ($job['UUID_INTENT'] ?? null) !== $intent['UUID_INTENT']
            || (string) ($job['NOTIFICATION_ID'] ?? '') !== (string) $notification['ID']) {
            return $this->result($dsOrder, $giftId, 'REVIEW', null, null, null);
        }
        $queueStatus = strtoupper((string) ($job['STATUS'] ?? ''));
        if ($queueStatus === 'PROCESSED') {
            $uuidFactura = $this->nullableString($job['UUID_FACTURA'] ?? null);
            $uuidPayment = $this->nullableString($job['UUID_PAYMENT'] ?? null);
            $worker = json_decode((string) ($job['RESULT_JSON'] ?? ''), true);
            if ($uuidFactura === null || $uuidPayment === null
                || !is_array($worker) || ($worker['ok'] ?? null) !== true
                || !$this->completedWorkerStatus($worker['status'] ?? null)
                || ($worker['uuid_factura'] ?? null) !== $uuidFactura
                || ($worker['uuid_payment'] ?? null) !== $uuidPayment) {
                return $this->result($dsOrder, $giftId, 'REVIEW', $queueStatus, null, null);
            }

            $snapshot=json_decode((string)($intent['SNAPSHOT_JSON']??''),true);
            $state='CONFIRMED';
            if(isset($snapshot['gift_first_charge'])){
                try{
                    $row=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=?',[$uuidPayment]);
                    if(!$row)throw SifException::conflict('REGAL first receipt missing');
                    GiftFirstCardInstallment::assertReceipt($db,$uuidFactura,$row,$intent);
                    $state='PARTIAL_CONFIRMED';
                }catch(\Throwable $e){
                    return $this->result($dsOrder,$giftId,'REVIEW',$queueStatus,null,null);
                }
            }
            return $this->result(
                $dsOrder,
                $giftId,
                $state,
                $queueStatus,
                $uuidFactura,
                $uuidPayment
            );
        }

        if (!in_array($queueStatus, ['QUEUED', 'RETRY', 'PROCESSING'], true)) {
            return $this->result($dsOrder, $giftId, 'REVIEW', $queueStatus, null, null);
        }

        return $this->result($dsOrder, $giftId, 'PROCESSING', $queueStatus, null, null);
    }

    /**
     * Compare exact monetary evidence without float coercion or rounding.
     * Signed historical rows may lack optional currency/terminal/response
     * fields; when populated they must agree with the immutable intent.
     * IMPORT and EXPECTED_AMOUNT are required DECIMAL(12,2) columns.
     */
    private function matchesFrozenBankTerms(array $intent, array $notification, string $status): bool
    {
        $expected = $intent['EXPECTED_AMOUNT'] ?? null;
        $received = $notification['IMPORT'] ?? null;
        $money = '/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D';
        if (!is_string($expected) || !is_string($received)
            || preg_match($money, $expected) !== 1
            || preg_match($money, $received) !== 1
            || $expected === '0.00' || !hash_equals($expected, $received)
            || ($intent['CURRENCY'] ?? null) !== 'EUR'
        ) {
            return false;
        }
        if (array_key_exists('CURRENCY_CODE', $notification)
            && $notification['CURRENCY_CODE'] !== null
            && $notification['CURRENCY_CODE'] !== '978'
        ) {
            return false;
        }
        if (array_key_exists('TERMINAL', $notification)
            && $notification['TERMINAL'] !== null
            && (!is_string($notification['TERMINAL'])
                || !is_string($intent['TERMINAL'] ?? null)
                || !RedsysTerminalIdentity::matches($intent['TERMINAL'], $notification['TERMINAL']))
        ) {
            return false;
        }
        $response = $notification['RESPONSE_CODE'] ?? null;
        if ($response !== null) {
            if (!is_string($response)
                || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
                || ((int) $response <= 99) !== ($status === 'VALIDATED')
            ) {
                return false;
            }
        }
        return true;
    }

    /** Minimal SELECT only: never return bank payloads, signatures or secrets. */
    private function signedEvidenceRequiresReview(\PDO $db, string $order, ?array $notification): bool
    {
        $stmt = $db->prepare(
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, STATUS
             FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
             LIMIT 3'
        );
        $stmt->execute([$order, $order]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) return false; // Existing pre-journal receipts remain readable.
        if (count($rows) !== 1 || ($rows[0]['STATUS'] ?? null) !== 'CAPTURED') return true;
        $receipt = $rows[0];
        $hash = $receipt['PAYLOAD_HASH'] ?? null;
        $response = $receipt['RESPONSE_CODE'] ?? null;
        $amount = $receipt['IMPORT'] ?? null;
        if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || !is_string($response) || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
            || !is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00' || $notification === null
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || !is_string($notification['PAYLOAD_HASH'] ?? null)
            || !hash_equals($hash, $notification['PAYLOAD_HASH'])
            || ($notification['IMPORT'] ?? null) !== $amount
            || ($notification['RESPONSE_CODE'] ?? null) !== $response
        ) return true;
        // A coherent signed KO remains rejected, not automatically REVIEW.
        return ($notification['STATUS'] ?? null) !== ((int) $response <= 99 ? 'VALIDATED' : 'ERROR');
    }

    /** InvoiceService returns its fiscal/document projection under status.
     * It describes asynchronous downstream work, separately from the settled
     * receipt already bound above to a successful queue job and both UUIDs.
     */
    private function completedWorkerStatus(mixed $status): bool
    {
        if ($status===null || $status==='' || $status==='PROCESSED') return true;
        if (!is_array($status) || array_is_list($status)) return false;
        $keys=array_keys($status);sort($keys,SORT_STRING);
        if ($keys!==['aeat','document','document_type','fiscal_queue','invoice','payment','pdf']
            || $status['invoice']!=='ISSUED'
            || !in_array($status['payment'],['PAID','PARTIALLY_PAID'],true)
            || !is_string($status['aeat']) || !is_string($status['pdf'])) return false;
        foreach ($status as $value) {
            if ($value!==null && (!is_string($value) || !preg_match('/^[A-Z][A-Z0-9_]{0,39}$/D',$value))) return false;
        }
        return true;
    }

    private function result(
        string $dsOrder,
        int $giftId,
        string $status,
        ?string $queueStatus,
        ?string $uuidFactura,
        ?string $uuidPayment
    ): array {
        return [
            'ds_order' => $dsOrder,
            'gift_id' => $giftId,
            'status' => $status,
            'queue_status' => $queueStatus,
            'uuid_factura' => $uuidFactura,
            'uuid_payment' => $uuidPayment,
        ];
    }

    private function intentExpired(array $intent): bool
    {
        $raw = $intent['EXPIRES_AT'] ?? null;
        if ($raw === null) return false;
        if (!is_string($raw)) return true;
        $utc = new \DateTimeZone('UTC');
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        return !$expiry instanceof \DateTimeImmutable || $expiry->format('Y-m-d H:i:s') !== $raw
            || $expiry <= new \DateTimeImmutable('now', $utc);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

