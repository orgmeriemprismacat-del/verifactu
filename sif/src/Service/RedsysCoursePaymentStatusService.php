<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Read-only status of the canonical course checkout, including its USOC student leg. */
final class RedsysCoursePaymentStatusService
{
    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private RedsysNotificationRepository $notifications,
        private RedsysCallbackQueueRepository $queue
    ) {
    }

    public function status(\PDO $db, string $dsOrder, int $idpag): array
    {
        $dsOrder = trim($dsOrder);
        if ($dsOrder === '' || strlen($dsOrder) > 40 || $idpag < 1) {
            throw SifException::validation('Invalid Redsys course payment status input');
        }

        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if ($intent === null
            || (string) ($intent['DS_ORDER'] ?? '') !== $dsOrder
            // The canonical course checkout also creates the student's
            // funded USOC leg. This capability never covers USOC_ENTITAT.
            || !in_array((string) ($intent['SOURCE_TYPE'] ?? ''), ['CURS', 'USOC_ALUMNE'], true)
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
        ) {
            // Do not disclose whether a different DS_ORDER or IDPAG exists.
            throw SifException::notFound('Course payment status not found');
        }

        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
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
        if ($notification === null) {
            return $this->result(
                $dsOrder, $idpag,
                $intentStatus === 'PENDING' && !$this->intentExpired($intent) ? 'PENDING' : 'REVIEW',
                null, null, null
            );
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

        if ($notificationStatus !== 'VALIDATED') {
            return $this->result($dsOrder, $idpag, 'PENDING', null, null, null);
        }

        $job = $this->queue->findByNotificationId($db, (int) $notification['ID']);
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

        return $this->result($dsOrder, $idpag, 'PROCESSING', $queueStatus, null, null);
    }

    /** Read-only projection: expiry cannot undo a validated bank receipt. */
    private function intentExpired(array $intent): bool
    {
        $raw = trim((string) ($intent['EXPIRES_AT'] ?? ''));
        if ($raw === '') {
            return false; // Preserve historical NULL deadlines, as the intent producer does.
        }
        $utc = new \DateTimeZone('UTC');
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        return !$expiry instanceof \DateTimeImmutable
            || $expiry->format('Y-m-d H:i:s') !== $raw
            || $expiry <= new \DateTimeImmutable('now', $utc);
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
