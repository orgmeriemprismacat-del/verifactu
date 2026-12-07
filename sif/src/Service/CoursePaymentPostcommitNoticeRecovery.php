<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * UC-058 read-only proof or narrowly gated, idempotent OUTBOX-only recovery.
 *
 * The Redsys CHARGE and F1 have already been committed. Never call an invoice,
 * bank, fiscal, WEB writer, queue transition, SMTP or document service here.
 *
 * Intentional limit: one payment and one fiscal allocation for the enrollment,
 * with no historic opening balance. Other/mixed/fraction-family histories
 * require individual reconciliation, never guessed cumulative totals.
 */
final class CoursePaymentPostcommitNoticeRecovery
{
    private string $stage = 'INITIAL';

    public function stage(): string
    {
        return $this->stage;
    }

    /** @return array<string, mixed> */
    public function run(\PDO $sif, \PDO $web, string $order, bool $apply = false): array
    {
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order)) {
            throw SifException::validation('Invalid course recovery order');
        }
        if ($sif->inTransaction()) {
            throw SifException::conflict('Recovery requires its own SIF transaction');
        }
        // Even direct internal callers cannot write outside specifically
        // enabled DEV. No browser/HTTP action can invoke this service.
        if ($apply && (
            !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC058_COURSE_RECOVERY_DEV_ENABLED') !== '1'
        )) {
            throw SifException::forbidden('Course notice recovery write is disabled');
        }

        if ($apply && !$sif->beginTransaction()) {
            throw SifException::unavailable('Recovery transaction unavailable');
        }

        try {
            $result = $this->inspect($sif, $web, $order, $apply);
            if ($apply && $result['status'] === 'READY_TO_ENQUEUE') {
                $this->stage = 'OUTBOX_ENQUEUE';
                $service = new CoursePaymentNotificationService(
                    new NotificationOutboxRepository(new UuidGenerator())
                );
                $enqueue = $service->enqueue(
                    $sif, $order,
                    $result['_snapshot'],
                    $result['_invoice'],
                    $result['_projection']
                );
                if (($enqueue['status'] ?? null) !== 'PENDING'
                    || !is_string($enqueue['uuid_notification'] ?? null)
                    || (bool) ($enqueue['idempotency_reused'] ?? true)
                ) {
                    throw SifException::conflict('Recovery outbox write not uniquely acknowledged');
                }
                $result['status'] = 'ENQUEUED';
                $result['uuid_notification'] = $enqueue['uuid_notification'];
            }
            if ($apply && !$sif->commit()) {
                throw SifException::unavailable('Recovery outbox commit not acknowledged');
            }

            unset($result['_snapshot'], $result['_invoice'], $result['_projection']);
            return $result;
        } catch (\Throwable $exception) {
            if ($apply && $sif->inTransaction()) {
                $sif->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array<string, mixed> */
    private function inspect(\PDO $sif, \PDO $web, string $order, bool $locked): array
    {
        $this->stage = 'BANK_INTENT_AND_QUEUE';
        $bank = $this->one($sif,
            'SELECT i.IDPAG, i.SOURCE_ID, i.SOURCE_TYPE, i.CURRENCY, i.EXPECTED_AMOUNT,
                    i.SNAPSHOT_JSON, q.UUID_JOB, q.STATUS AS QUEUE_STATUS,
                    q.ATTEMPTS, q.LAST_ERROR, n.STATUS AS NOTICE_STATUS,
                    n.SIGNATURE_VALID, n.RESPONSE_CODE, n.CURRENCY_CODE,
                    n.IDPAG AS NOTICE_IDPAG, n.IMPORT AS NOTICE_AMOUNT
             FROM redsys_payment_intent i
             JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
             JOIN redsys_callback_queue q ON q.UUID_INTENT = i.UUID_INTENT
                                          AND q.NOTIFICATION_ID = n.ID
             WHERE i.DS_ORDER = ? AND BINARY i.DS_ORDER = BINARY ?'
             . ($locked ? ' FOR UPDATE' : ''),
            [$order, $order]
        );
        if ($bank === null
            || ($bank['SOURCE_TYPE'] ?? null) !== 'CURS'
            || ($bank['CURRENCY'] ?? null) !== 'EUR'
            || ($bank['QUEUE_STATUS'] ?? null) !== 'INCIDENT'
            || (int) ($bank['ATTEMPTS'] ?? 0) < 1
            || ($bank['LAST_ERROR'] ?? null) !== 'Invalid course notification recipient'
            || ($bank['NOTICE_STATUS'] ?? null) !== 'VALIDATED'
            || (int) ($bank['SIGNATURE_VALID'] ?? 0) !== 1
            || !preg_match('/^[0-9]{4}$/D', (string) ($bank['RESPONSE_CODE'] ?? ''))
            || (int) $bank['RESPONSE_CODE'] >= 100
            || !in_array($bank['CURRENCY_CODE'] ?? null, [null, '', '978'], true)
        ) {
            throw SifException::conflict('Redsys course notice incident is not eligible');
        }
        $idpag = self::positive($bank['IDPAG'] ?? null);
        $idInsc = self::positive($bank['SOURCE_ID'] ?? null);
        if ($idpag === 0 || $idInsc === 0 || (string) ($bank['NOTICE_IDPAG'] ?? '') !== (string) $idpag) {
            throw SifException::conflict('Course recovery frozen receipt identity differs');
        }
        $receiptCents = self::cents($bank['EXPECTED_AMOUNT'] ?? null);
        if ($receiptCents <= 0 || self::cents($bank['NOTICE_AMOUNT'] ?? null) !== $receiptCents) {
            throw SifException::conflict('Course recovery signed amount differs');
        }
        try {
            $snapshot = json_decode((string) ($bank['SNAPSHOT_JSON'] ?? ''),
                true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Course recovery frozen snapshot is invalid');
        }
        if (!is_array($snapshot) || !is_array($snapshot['inscription'] ?? null)
            || !is_array($snapshot['payment'] ?? null)
            || !is_array($snapshot['course'] ?? null)
            || (string) ($snapshot['inscription']['ID'] ?? '') !== (string) $idInsc
            || (string) ($snapshot['inscription']['IDPAG'] ?? '') !== (string) $idpag
            || (string) ($snapshot['payment']['idpag'] ?? '') !== (string) $idpag
            || self::cents($snapshot['payment']['amount'] ?? null) !== $receiptCents
        ) {
            throw SifException::conflict('Course recovery immutable scope differs');
        }

        $this->stage = 'FROZEN_BILLING_CONTACT';
        // Validated by PAY at checkout, revalidated here; never WEB.CORREU.
        CoursePaymentBillingRecipient::fromSnapshot($snapshot);

        $contract = self::cents($snapshot['payment']['contract_total'] ?? null);
        if ($contract <= 0 || $receiptCents > $contract
            || self::cents($snapshot['inscription']['A_PAGAR'] ?? null) !== $contract) {
            throw SifException::conflict('Course recovery contract is not immutable');
        }
        foreach (['paid_before', 'sif_confirmed_before', 'opening_legacy_paid'] as $field) {
            if (array_key_exists($field, $snapshot['payment'])
                && self::cents($snapshot['payment'][$field]) !== 0) {
                throw SifException::conflict('Course recovery has a nonzero opening balance');
            }
        }

        $this->stage = 'INCIDENT_EVIDENCE';
        $incident = $this->one($sif,
            "SELECT ID FROM errors_verifactu
             WHERE RESOURCE_TYPE = 'REDSYS_CALLBACK_JOB' AND RESOURCE_ID = ?
               AND REASON_CODE = 'CALLBACK_PROCESSING_FAILED' AND ESTAT = 'OPEN'",
            [(string) $bank['UUID_JOB']]
        );
        if ($incident === null) {
            throw SifException::conflict('Course recovery lacks original incident evidence');
        }

        $this->stage = 'SETTLED_PAYMENT';
        $payment = $this->one($sif,
            'SELECT UUID_PAYMENT, IDPAG, TIPUS_MOVIMENT, METODE, ESTAT, IMPORT
             FROM payment_transaction WHERE DS_ORDER = ?',
            [$order]
        );
        if ($payment === null
            || (string) ($payment['IDPAG'] ?? '') !== (string) $idpag
            || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($payment['METODE'] ?? null) !== 'REDSYS'
            || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
            || self::cents($payment['IMPORT'] ?? null) !== $receiptCents
        ) {
            throw SifException::conflict('Course recovery has no unique confirmed charge');
        }
        // Never reconstruct historical cumulative amounts from a later mutable
        // WEB projection or a different bank charge. Mixed histories = REVIEW.
        $all = $this->rows($sif,
            'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG = ?',
            [$idpag]
        );
        if (count($all) !== 1 || ($all[0]['UUID_PAYMENT'] ?? null) !== $payment['UUID_PAYMENT']) {
            throw SifException::conflict('Course recovery has another payment or reversal');
        }

        $this->stage = 'FISCAL_COVERAGE';
        $fiscal = $this->one($sif,
            'SELECT ID_INSC, IDPAG, UUID_FACTURA, UUID_PAYMENT, IMPORT
             FROM course_payment_fiscal_link WHERE DS_ORDER = ?',
            [$order]
        );
        if ($fiscal === null
            || (string) ($fiscal['ID_INSC'] ?? '') !== (string) $idInsc
            || (string) ($fiscal['IDPAG'] ?? '') !== (string) $idpag
            || ($fiscal['UUID_PAYMENT'] ?? null) !== $payment['UUID_PAYMENT']
            || self::cents($fiscal['IMPORT'] ?? null) !== $receiptCents
        ) {
            throw SifException::conflict('Course recovery fiscal owner differs');
        }
        $invoice = $this->one($sif,
            'SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA, TOTAL
             FROM factura WHERE UUID_FACTURA = ?',
            [(string) $fiscal['UUID_FACTURA']]
        );
        if ($invoice === null
            || ($invoice['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
            || !is_string($invoice['NUM_VISIBLE'] ?? null)
            || trim($invoice['NUM_VISIBLE']) === ''
            || self::cents($invoice['TOTAL'] ?? null) < $receiptCents
        ) {
            throw SifException::conflict('Course recovery fiscal invoice is not issued');
        }

        $alloc = $this->one($sif,
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             FROM payment_allocation WHERE UUID_PAYMENT = ?',
            [(string) $payment['UUID_PAYMENT']]
        );
        if ($alloc === null
            || ($alloc['UUID_FACTURA'] ?? null) !== $fiscal['UUID_FACTURA']
            || self::cents($alloc['IMPORT_ASSIGNAT'] ?? null) !== $receiptCents
            || !in_array($alloc['TIPUS_ASSIGNACIO'] ?? null,
                ['PAYMENT', 'INVOICE_PAYMENT'], true)
        ) {
            throw SifException::conflict('Course recovery receipt is not fully allocated');
        }
        $origin = $this->one($sif,
            "SELECT UUID_FACTURA FROM fact_rels
             WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'INSCRIPCIO'
               AND SOURCE_ID = ? AND RELATION_TYPE = 'ORIGIN'",
            [(string) $fiscal['UUID_FACTURA'], (string) $idInsc]
        );
        if ($origin === null) {
            throw SifException::conflict('Course recovery has no original fiscal ownership');
        }

        $this->stage = 'WEB_PAYMENT_PROJECTION';
        $webState = $this->one($web,
            'SELECT IDPAG, A_PAGAR, PAGAMENT
             FROM inscripcions WHERE ID = ? AND IDPAG = ?',
            [$idInsc, $idpag]
        );
        if ($webState === null
            || self::cents($webState['A_PAGAR'] ?? null) !== $contract
            || self::cents($webState['PAGAMENT'] ?? null) !== $receiptCents
        ) {
            throw SifException::conflict('Course recovery WEB projection is not reconciled');
        }

        $this->stage = 'NOTIFICATION_IDEMPOTENCY';
        $key = 'NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:' . $order;
        $existing = $this->one($sif,
            'SELECT UUID_NOTIFICATION, STATUS FROM notification_outbox WHERE IDEMPOTENCY_KEY = ?'
            . ($locked ? ' FOR UPDATE' : ''),
            [$key]
        );
        if ($existing !== null) {
            return [
                'ds_order' => $order,
                'status' => 'EXISTING_NOTICE_REQUIRES_REVIEW',
                'notice_status' => (string) ($existing['STATUS'] ?? ''),
                'uuid_notification' => (string) ($existing['UUID_NOTIFICATION'] ?? ''),
            ];
        }

        $projection = [
            'idpag' => $idpag,
            'id_insc' => $idInsc,
            'projected_payment' => self::money($receiptCents),
            'confirmed_amount' => self::money($receiptCents),
            'status' => $receiptCents === $contract ? 'PAID' : 'PARTIALLY_PAID',
        ];
        return [
            'ds_order' => $order,
            'status' => 'READY_TO_ENQUEUE',
            'invoice_number' => (string) $invoice['NUM_VISIBLE'],
            'recipient' => 'FROZEN_PAY_BILLING_EMAIL_HASH',
            '_snapshot' => $snapshot,
            '_projection' => $projection,
            '_invoice' => [
                'uuid_factura' => (string) $fiscal['UUID_FACTURA'],
                'uuid_payment' => (string) $payment['UUID_PAYMENT'],
                'num_visible' => (string) $invoice['NUM_VISIBLE'],
            ],
        ];
    }

    /** @return array<string,mixed>|null */
    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $rows = $this->rows($db, $sql, $params);
        if (count($rows) > 1) {
            throw SifException::conflict('Recovery source is ambiguous');
        }
        return $rows[0] ?? null;
    }

    /** @return array<int,array<string,mixed>> */
    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw SifException::unavailable('Recovery read is not acknowledged');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || ($stmt->errorCode() !== null
            && !in_array($stmt->errorCode(), ['00000', '02000'], true))) {
            throw SifException::unavailable('Recovery read failed');
        }
        return $rows;
    }

    private static function positive(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1) {
            return 0;
        }
        $n = (int) $value;
        return $n > 0 && (string) $n === (string) $value ? $n : 0;
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount) && !is_int($amount)) {
            return -1;
        }
        $raw = (string) $amount;
        if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',
            $raw, $m)) {
            return -1;
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
