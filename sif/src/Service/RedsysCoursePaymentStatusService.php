<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysCoursePaymentStatusService
{
    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private RedsysNotificationRepository $notifications,
        private RedsysCallbackQueueRepository $queue
    ) {
    }

    /**
     * A signed DS_ORDER is an opaque literal identity. Never trim, cast, or
     * case-fold it before comparing with the stored intent. The status reader
     * retains the historical 4-40 ASCII lookup shape; newly issued bank orders
     * are separately restricted to the current 4-12 banking contract.
     */
    public static function assertLiteralOrder(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^[A-Za-z0-9]{4,40}$/D', $value) !== 1
        ) {
            throw SifException::validation('Invalid Redsys course payment status input');
        }

        return $value;
    }

    /**
     * IDPAG is a positive, canonical decimal identity, not a quantity.
     * Do not silently fold signed JSON strings with spaces, zero prefixes,
     * floats or integers greater than PHP_INT_MAX into another enrollment.
     * The PAY client sends an integer, and canonical decimal strings remain
     * accepted for historic internal callers.
     */
    public static function requireCanonicalIdpag(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value)
            && preg_match('/^[1-9][0-9]*$/D', $value) === 1
        ) {
            $max = (string) PHP_INT_MAX;
            $length = strlen($value);
            if ($length < strlen($max)
                || ($length === strlen($max) && strcmp($value, $max) <= 0)
            ) {
                return (int) $value;
            }
        }

        throw SifException::validation('Invalid IDPAG');
    }

    public function status(
        \PDO $db,
        string $dsOrder,
        int $idpag,
        ?\DateTimeImmutable $now = null
    ): array
    {
        self::assertLiteralOrder($dsOrder);
        if ($idpag < 1) {
            throw SifException::validation('Invalid Redsys course payment status input');
        }

        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if ($intent === null
            || (string) ($intent['DS_ORDER'] ?? '') !== $dsOrder
            || !in_array((string) ($intent['SOURCE_TYPE'] ?? ''), ['CURS', 'USOC_ALUMNE'], true)
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
        ) {
            // Do not disclose whether a different DS_ORDER or IDPAG exists.
            throw SifException::notFound('Course payment status not found');
        }

        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        // Signed custody may survive a failed callback transaction or quarantine
        // an already processed receipt. Presentation must honor that evidence.
        if ($this->signedEvidenceRequiresReview($db, $dsOrder, $notification)) {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }
        // The notification repository uses the database collation for its
        // lookup. A case-insensitive match is NOT a signed DS_ORDER match:
        // never project a different notification/job as a confirmed receipt.
        // SELECT * from redsys_notifications always supplies DS_ORDER; missing
        // or malformed identity also fails closed without queue access.
        if ($notification !== null
            && (!is_string($notification['DS_ORDER'] ?? null)
                || !hash_equals($dsOrder, $notification['DS_ORDER']))
        ) {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }
        // IDPAG may be NULL only in old signed receipts. When present it
        // must identify this exact enrollment; do not accept loose PHP numeric
        // coercions such as 701.9 or "0701" as a different payer's ID.
        $notificationIdpag = $notification['IDPAG'] ?? null;
        if ($notificationIdpag !== null
            && ((!is_int($notificationIdpag)
                    && (!is_string($notificationIdpag)
                        || preg_match('/^[1-9][0-9]*$/D', $notificationIdpag) !== 1))
                || (string) $notificationIdpag !== (string) $idpag)
        ) {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }
        // Every stored server callback that can drive a bank result is signed.
        // Legacy receipts pre-dating the append-only journal still have the
        // SIGNATURE_VALID column; absence/zero cannot become CONFIRMED or
        // REJECTED merely because an old queue job has a terminal state.
        if ($notification !== null
            && !in_array($notification['SIGNATURE_VALID'] ?? null, [1, '1', true], true)
        ) {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }
        $intentStatus = strtoupper(trim((string) ($intent['STATUS'] ?? '')));
        $notificationStatus = $notification === null
            ? '' : strtoupper(trim((string) ($notification['STATUS'] ?? '')));

        // An administrative block must never appear as a payable PENDING
        // intent. A callback that arrives after cancellation is preserved
        // for review, not turned into an automatic confirmed receipt.
        if ($intentStatus === 'CANCELLED') {
            return $this->result(
                $dsOrder, $idpag,
                $notification === null ? 'CANCELLED' : 'REVIEW',
                null, null, null
            );
        }
        if ($intentStatus === 'REVIEW' || $notificationStatus === 'REVIEW') {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }
        // Only these values occur in the canonical intent lifecycle. Unknown
        // states must not project a successful or awaiting bank outcome.
        if ($intentStatus !== 'PENDING') {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }
        if ($notification !== null
            && !in_array($notificationStatus, ['RECEIVED', 'VALIDATED', 'ERROR'], true)
        ) {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }
        if ($notification === null) {
            return $this->result(
                $dsOrder, $idpag,
                $this->pendingStatus($intent, $now),
                null, null, null
            );
        }

        // Do not interpret a signed terminal callback as this intent's
        // bank outcome unless its frozen amount and bank identity agree.
        // The signed ingress enforces this on new writes; the read boundary
        // also checks persisted/historical rows, without mutating them.
        if (in_array($notificationStatus, ['VALIDATED', 'ERROR'], true)
            && !$this->matchesFrozenBankTerms($intent, $notification, $notificationStatus)
        ) {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }

        if ($notificationStatus === 'ERROR') {
            return $this->result(
                $dsOrder,
                $idpag,
                'REJECTED',
                null,
                null,
                null
            );
        }

        if ($notificationStatus === 'RECEIVED') {
            return $this->result($dsOrder, $idpag, $this->pendingStatus($intent, $now), null, null, null);
        }

        // Avoid interpreting a corrupt or aliased notification identifier
        // as job ID 0 or another numeric row. A MySQL AUTO_INCREMENT PK is
        // represented as an integer or its canonical decimal string.
        $notificationId = $notification['ID'] ?? null;
        if ((!is_int($notificationId) && !is_string($notificationId))
            || preg_match('/^[1-9][0-9]*$/D', (string) $notificationId) !== 1
            || strlen((string) $notificationId) > strlen((string) PHP_INT_MAX)
            || (strlen((string) $notificationId) === strlen((string) PHP_INT_MAX)
                && strcmp((string) $notificationId, (string) PHP_INT_MAX) > 0)
        ) {
            return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
        }
        $job = $this->queue->findByNotificationId($db, (int) $notificationId);
        if ($job !== null) {
            // The queue's result can only describe the exact intent and the
            // exact signed notification that was just checked. Never publish
            // an unrelated job's fiscal UUIDs or terminal status.
            $intentUuid = $intent['UUID_INTENT'] ?? null;
            $jobUuid = $job['UUID_INTENT'] ?? null;
            $jobNotificationId = $job['NOTIFICATION_ID'] ?? null;
            if (!is_string($intentUuid) || $intentUuid === ''
                || !is_string($jobUuid) || !hash_equals($intentUuid, $jobUuid)
                || (!is_int($jobNotificationId) && !is_string($jobNotificationId))
                || (string) $jobNotificationId !== (string) $notificationId
            ) {
                return $this->result($dsOrder, $idpag, 'REVIEW', null, null, null);
            }
        }
        if ($job === null) {
            // VALIDATED and not yet materialised in the queue is treated as transient.
            return $this->result($dsOrder, $idpag, 'PROCESSING', null, null, null);
        }

        $queueStatus = strtoupper((string) ($job['STATUS'] ?? ''));
        if ($queueStatus === 'PROCESSED') {
            $uuidFactura = $this->nullableString($job['UUID_FACTURA'] ?? null);
            $uuidPayment = $this->nullableString($job['UUID_PAYMENT'] ?? null);
            if ($uuidFactura === null || $uuidPayment === null) {
                return $this->result($dsOrder, $idpag, 'REVIEW', $queueStatus, null, null);
            }
            // The worker writes these UUIDs and RESULT_JSON in one terminal
            // UPDATE. A historical/corrupt PROCESSED row without a matching
            // successful result is not independently credible as payment.
            $rawResult = $job['RESULT_JSON'] ?? null;
            if (!is_string($rawResult) || $rawResult === '') {
                return $this->result($dsOrder, $idpag, 'REVIEW', $queueStatus, null, null);
            }
            try {
                $workerResult = json_decode($rawResult, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                return $this->result($dsOrder, $idpag, 'REVIEW', $queueStatus, null, null);
            }
            if (!is_array($workerResult) || ($workerResult['ok'] ?? null) !== true
                || !$this->completedWorkerStatus($workerResult['status'] ?? null)
                || !is_string($workerResult['uuid_factura'] ?? null)
                || !is_string($workerResult['uuid_payment'] ?? null)
                || !hash_equals($uuidFactura, $workerResult['uuid_factura'])
                || !hash_equals($uuidPayment, $workerResult['uuid_payment'])
            ) {
                return $this->result($dsOrder, $idpag, 'REVIEW', $queueStatus, null, null);
            }

            return $this->result(
                $dsOrder,
                $idpag,
                'CONFIRMED',
                $queueStatus,
                $uuidFactura,
                $uuidPayment
            );
        }

        if ($queueStatus === 'INCIDENT') {
            return $this->result($dsOrder, $idpag, 'REVIEW', $queueStatus, null, null);
        }
        if (!in_array($queueStatus, ['QUEUED', 'RETRY', 'PROCESSING'], true)) {
            return $this->result($dsOrder, $idpag, 'REVIEW', $queueStatus, null, null);
        }

        return $this->result($dsOrder, $idpag, 'PROCESSING', $queueStatus, null, null);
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

    /**
     * Read-only presentation, never a renewal or an academic cancellation.
     * Confirmed/rejected bank evidence is handled before this fallback.
     * NULL is the historical no-expiry contract; malformed explicit dates
     * must not look like an unexpired intent. The clock is internal only.
     */
    private function pendingStatus(array $intent, ?\DateTimeImmutable $now): string
    {
        if (strtoupper(trim((string) ($intent['STATUS'] ?? ''))) !== 'PENDING') {
            return 'REVIEW';
        }
        if (array_key_exists('EXPIRES_AT', $intent) && $intent['EXPIRES_AT'] === null) {
            return 'PENDING';
        }
        $raw = $intent['EXPIRES_AT'] ?? '';
        if (!is_string($raw)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $raw) !== 1
        ) {
            return 'REVIEW';
        }
        $utc = new \DateTimeZone('UTC');
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        if (!$expiry instanceof \DateTimeImmutable
            || $expiry->format('Y-m-d H:i:s') !== $raw
        ) {
            return 'REVIEW';
        }
        $now ??= new \DateTimeImmutable('now', $utc);
        return $expiry > $now ? 'PENDING' : 'REVIEW';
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
        int $idpag,
        string $status,
        ?string $queueStatus,
        ?string $uuidFactura,
        ?string $uuidPayment
    ): array {
        return [
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'status' => $status,
            'queue_status' => $queueStatus,
            'uuid_factura' => $uuidFactura,
            'uuid_payment' => $uuidPayment,
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
