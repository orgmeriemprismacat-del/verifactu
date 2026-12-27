<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

final class CoursePaymentNotificationService
{
    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    public function enqueue(
        \PDO $db,
        string $dsOrder,
        array $snapshot,
        array $invoiceResult,
        array $legacyPaymentSync
    ): array {
        $dsOrder = trim($dsOrder);
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)) {
            throw SifException::validation('Missing course notification DS_ORDER');
        }

        $inscription = $snapshot['inscription'] ?? null;
        $course = $snapshot['course'] ?? null;
        $payment = $snapshot['payment'] ?? null;
        if (!is_array($inscription) || !is_array($course) || !is_array($payment)) {
            throw SifException::validation('Invalid course notification snapshot');
        }

        // The person/entity paying may use a different mailbox from WEB's
        // academic enrollment. PAY already validated confirmed_billing.email
        // before signing this immutable Redsys intent. Never use CORREU here.
        $recipient = CoursePaymentBillingRecipient::fromSnapshot($snapshot);
        $email = $recipient['email'];

        $idpag = $this->positiveInt(
            $legacyPaymentSync['idpag'] ?? $payment['idpag'] ?? $inscription['IDPAG'] ?? null,
            'Missing course notification IDPAG'
        );
        $idInsc = $this->positiveInt(
            $legacyPaymentSync['id_insc'] ?? $inscription['ID'] ?? null,
            'Missing course notification inscription ID'
        );

        $snapshotIdpag = $payment['idpag'] ?? $inscription['IDPAG'] ?? null;
        $snapshotIdInsc = $inscription['ID'] ?? null;
        if ($snapshotIdpag !== null
            && $this->positiveInt($snapshotIdpag, 'Invalid course notification snapshot IDPAG') !== $idpag) {
            throw SifException::conflict('Course notification IDPAG does not match payment sync');
        }
        if ($snapshotIdInsc !== null
            && $this->positiveInt($snapshotIdInsc, 'Invalid course notification snapshot inscription ID') !== $idInsc) {
            throw SifException::conflict('Course notification inscription does not match payment sync');
        }

        $uuidFacturaRaw = $invoiceResult['uuid_factura'] ?? null;
        $uuidPaymentRaw = $invoiceResult['uuid_payment'] ?? null;
        $numVisibleRaw = $invoiceResult['num_visible'] ?? null;
        // Avoid converting unexpected arrays/floats to strings (or emitting
        // PHP warnings) while validating a fiscal/economic identifier.
        $uuidFactura = is_string($uuidFacturaRaw) ? trim($uuidFacturaRaw) : '';
        $uuidPayment = is_string($uuidPaymentRaw) ? trim($uuidPaymentRaw) : '';
        $numVisible = is_string($numVisibleRaw) || is_int($numVisibleRaw)
            ? trim((string) $numVisibleRaw) : '';
        // The notification may only refer to actual SIF identifiers, never
        // free-form callback/browser values that merely look nonempty.
        $uuidPattern = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di';
        if (!preg_match($uuidPattern, $uuidFactura)
            || !preg_match($uuidPattern, $uuidPayment) || $numVisible === '') {
            throw SifException::conflict('Course notification lacks persisted invoice/payment identity');
        }

        $paymentAmountCents = $this->cents(
            $payment['amount'] ?? null,
            'Missing course notification payment amount'
        );
        $contractTotalCents = $this->cents(
            $inscription['A_PAGAR'] ?? $payment['contract_total'] ?? null,
            'Missing course notification contract total'
        );
        $projectedPaymentCents = $this->cents(
            $legacyPaymentSync['projected_payment'] ?? null,
            'Missing course notification projected payment'
        );
        $confirmedAmountCents = $this->cents(
            $legacyPaymentSync['confirmed_amount'] ?? null,
            'Missing course notification confirmed amount'
        );

        $paymentAmount = $this->amount($paymentAmountCents);
        $contractTotal = $this->amount($contractTotalCents);
        $projectedPayment = $this->amount($projectedPaymentCents);
        $confirmedAmount = $this->amount($confirmedAmountCents);

        $paymentStatus = strtoupper(trim((string) ($legacyPaymentSync['status'] ?? '')));
        if (!in_array($paymentStatus, ['PARTIALLY_PAID', 'PAID'], true)) {
            throw SifException::validation('Invalid course notification payment status');
        }

        $remainingAfterCents = max(0, $contractTotalCents - $projectedPaymentCents);
        $remainingAfter = $this->amount($remainingAfterCents);
        if ($paymentStatus === 'PAID' && $remainingAfterCents !== 0) {
            throw SifException::conflict('Course notification PAID status conflicts with projected balance');
        }
        if ($paymentStatus === 'PARTIALLY_PAID' && $remainingAfterCents === 0) {
            throw SifException::conflict('Course notification partial status conflicts with projected balance');
        }

        $courseCode = trim((string) ($inscription['CURS'] ?? $inscription['curs'] ?? ''));
        $courseTitle = trim((string) ($course['NOM_CURS'] ?? $course['nom_curs'] ?? ''));
        if ($courseCode === '' || $courseTitle === '') {
            throw SifException::validation('Missing course notification course identity');
        }

        $message = [
            'idempotency_key' => 'NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:' . $dsOrder,
            'template_code' => 'COURSE_PAYMENT_CONFIRMED',
            'template_version' => 'v1',
            'recipient_type' => 'ALUMNE',
            'recipient_hash' => hash('sha256', $email),
            'uuid_factura' => $uuidFactura,
            'uuid_payment' => $uuidPayment,
            'correlation_id' => 'REDSYS|' . $dsOrder,
            'payload' => [
                'source_type' => ($snapshot['usoc_checkout_model'] ?? null) === UsocCheckoutModelPolicy::ENTITY_FINANCING ? 'USOC_ALUMNE' : 'CURS',
                'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'inscription_id' => $idInsc,
                'course_code' => $courseCode,
                'course_title' => $courseTitle,
                'payment_amount' => $paymentAmount,
                'confirmed_amount' => $confirmedAmount,
                'projected_payment' => $projectedPayment,
                'contract_total' => $contractTotal,
                'remaining_after' => $remainingAfter,
                'payment_status' => $paymentStatus,
                'num_visible' => $numVisible,
                'recipient_resolution' => CoursePaymentBillingRecipient::RESOLUTION,
            ],
        ];

        if(isset($snapshot['payment']['uc004_student_collection'])){
            (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
            $message['payload']['student_installment_version']='UC004_V7';
        }elseif(array_key_exists('student_installment',$snapshot)){
            (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
            $message['payload']['student_installment_version']='UC019A_V1';
        }
        // Preserve academic dates from the signed checkout snapshot. The
        // private mailer must not consult mutable WEB course editions.
        $mailDetails = OriginalPaymentMailSnapshot::course($course);
        if ($mailDetails !== []) {
            $message['payload']['mail_details'] = $mailDetails;
        }

        // A Redsys job may replay after another confirmed installment changed
        // the aggregate WEB projection. The original receipt's immutable
        // message must remain frozen: never replace its PAID/remaining snapshot
        // with the current total on replay. Let the outbox repository compare
        // every other field, UUID, recipient and correlation strictly.
        if (($message['payload']['source_type'] ?? null) === 'USOC_ALUMNE') {
            UsocStudentPaymentNoticeVerifier::assertPayload($message['payload']);
        }

        $existing = $this->outbox->findByIdempotencyKey(
            $db, (string) $message['idempotency_key']
        );
        if ($existing !== null) {
            $storedPayload = json_decode((string) ($existing['PAYLOAD_JSON'] ?? ''), true);
            if (!is_array($storedPayload)) {
                throw SifException::conflict('Stored course notification payload is invalid');
            }
            // Historical outboxes are immutable, including those already
            // SENT. Do not change the payload shape on an old DS_ORDER replay.
            if (!array_key_exists('mail_details', $storedPayload)) {
                unset($message['payload']['mail_details']);
            }
            foreach (['confirmed_amount', 'projected_payment',
                      'remaining_after', 'payment_status'] as $aggregateField) {
                if (!isset($storedPayload[$aggregateField])
                    || !is_string($storedPayload[$aggregateField])) {
                    throw SifException::conflict('Stored course notification snapshot is incomplete');
                }
                $message['payload'][$aggregateField] = $storedPayload[$aggregateField];
            }
            if (($message['payload']['source_type'] ?? null) === 'USOC_ALUMNE') {
                UsocStudentPaymentNoticeVerifier::assertPayload($message['payload']);
            }
        }

        return $this->outbox->enqueue($db, $message);
    }

    private function positiveInt(mixed $value, string $message): int
    {
        // Never coerce fractional/scientific IDs, booleans or an overflowing
        // numeric string into another enrolment's identity.
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation($message);
        }
        $raw = (string) $value;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1) {
            throw SifException::validation($message);
        }
        $id = (int) $raw;
        if ($id < 1 || (string) $id !== $raw) {
            throw SifException::validation($message);
        }

        return $id;
    }

    private function cents(mixed $value, string $message): int
    {
        // A float has already lost its original decimal precision.
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation($message);
        }
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation($message);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

