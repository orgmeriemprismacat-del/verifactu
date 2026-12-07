<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * Only for an INDEPENDENT, server-confirmed withdrawn-debt Redsys intent.
 * Never issues an invoice, reactivates enrollment or uses the old course link.
 *
 * The complete economic settlement (one CHARGE, one invoice allocation,
 * one original-enrollment fund lot, authorization state) is committed once.
 */
final class RedsysWithdrawnDebtSettlementHandler implements RedsysIntentHandler
{
    public function __construct(
        private \PDO $legacyDb,
        private PaymentService $payments,
        private RedsysNotificationRepository $notifications,
        private ?CourseEnrollmentFundAllocationService $funds = null
    ) {
        $this->funds ??= new CourseEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        );
    }

    public function sourceType(): string
    {
        return 'WITHDRAWN_COURSE_DEBT';
    }

    public function issueFromIntentSnapshot(\PDO $db, string $dsOrder, array $snapshot): array
    {
        $this->assertEnabled($db);
        $uuidAuth = trim((string) ($snapshot['withdrawn_course']['uuid_auth'] ?? ''));
        $idInsc = $snapshot['withdrawn_course']['id_insc'] ?? null;
        $idpag = $snapshot['withdrawn_course']['idpag'] ?? null;
        $expectedInvoice = trim((string) ($snapshot['withdrawn_course']['uuid_factura'] ?? ''));
        $amount = trim((string) ($snapshot['withdrawn_course']['amount'] ?? ''));
        $fingerprint = trim((string) ($snapshot['withdrawn_course']['debt_fingerprint'] ?? ''));
        if (!preg_match('/^[0-9a-f-]{36}$/D', $uuidAuth)
            || !is_int($idInsc) || $idInsc <= 0
            || !is_int($idpag) || $idpag <= 0
            || !preg_match('/^[0-9a-f-]{36}$/D', $expectedInvoice)
            || !preg_match('/^[0-9a-f]{64}$/D', $fingerprint)
            || !preg_match('/^(?:0|[1-9]\d{0,9})\.\d{2}$/D', $amount)
            || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)
        ) {
            throw SifException::conflict('Withdrawn debt settlement has incomplete frozen fiscal identity');
        }
        if ($db->inTransaction()) {
            throw new \LogicException('Withdrawn debt Redsys settlement requires its own transaction boundary');
        }

        $db->beginTransaction();
        try {
            // Common SIF enrollment row lock also used for cancel/UC-021,
            // source-block updates, normal course checkout and debt inspection.
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $idInsc);

            $stmt = $db->prepare(
                'SELECT UUID_AUTH, ID_INSC, IDPAG, UUID_FACTURA, AMOUNT,
                        SNAPSHOT_SHA256, STATE, UUID_INTENT, DS_ORDER,
                        BILLING_SNAPSHOT_HASH
                 FROM withdrawn_course_debt_authorization
                 WHERE UUID_AUTH = ? FOR UPDATE'
            );
            $stmt->execute([$uuidAuth]);
            $auth = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($auth)
                || (int) $auth['ID_INSC'] !== $idInsc
                || (int) $auth['IDPAG'] !== $idpag
                || (string) $auth['UUID_FACTURA'] !== $expectedInvoice
                || (string) $auth['AMOUNT'] !== $amount
                || !hash_equals((string) $auth['SNAPSHOT_SHA256'], $fingerprint)
                || (string) $auth['DS_ORDER'] !== $dsOrder
            ) {
                throw SifException::conflict('Redsys intent does not match the original withdrawn-debt authority');
            }

            $billingHash = trim((string) ($snapshot['withdrawn_course']['billing_sha256'] ?? ''));
            if (!preg_match('/^[a-f0-9]{64}$/D', $billingHash)
                || !hash_equals((string) ($auth['BILLING_SNAPSHOT_HASH'] ?? ''), $billingHash)
            ) {
                throw SifException::conflict('Missing or changed confirmed fiscal billing snapshot');
            }
            // Freeze the distinction between the legal recipient of
            // the existing F1 and the person declared at PAY. Neither may
            // silently mutate between checkout confirmation and the callback.
            $invoiceBilling = $db->prepare(
                'SELECT BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_ADRECA,
                        BILLING_CP, BILLING_POBLACIO, BILLING_PROVINCIA,
                        BILLING_PAIS, BILLING_EMAIL
                 FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
            );
            $invoiceBilling->execute([$expectedInvoice]);
            $fiscalRecipient = $invoiceBilling->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($fiscalRecipient)
                || !hash_equals(
                    WithdrawnDebtBillingConfirmationPolicy::fingerprint($fiscalRecipient),
                    $billingHash
                )
            ) {
                throw SifException::conflict('Original F1 billing recipient changed before bank settlement');
            }
            $confirmedPayer = $snapshot['payer'] ?? null;
            $storedPayer = json_decode(
                (string) ($auth['PAYER_SNAPSHOT_JSON'] ?? ''), true
            );
            if (!is_array($confirmedPayer) || !is_array($storedPayer)
                || $storedPayer !== WithdrawnDebtBillingConfirmationPolicy::confirmedPayer($confirmedPayer)
            ) {
                throw SifException::conflict('PAY payer identity differs from the frozen bank authorization');
            }

            $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder, true);
            if (!is_array($intent)
                || (string) $intent['SOURCE_TYPE'] !== $this->sourceType()
                || (string) $intent['SOURCE_ID'] !== $uuidAuth
                || (int) ($intent['IDPAG'] ?? 0) !== $idpag
                || (string) $intent['CURRENCY'] !== 'EUR'
                || (string) $intent['EXPECTED_AMOUNT'] !== $amount
                || (string) $intent['UUID_INTENT'] !== (string) ($auth['UUID_INTENT'] ?? '')
            ) {
                throw SifException::conflict('Redsys intent differs from withdrawn-debt authorization');
            }

            $immutable = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
            if (!is_array($immutable)
                || (new PayloadIdempotencyValidator())->calculateHash($immutable)
                   !== (new PayloadIdempotencyValidator())->calculateHash($snapshot)
            ) {
                throw SifException::conflict('Withdrawn-debt worker received a modified frozen Redsys snapshot');
            }
            $notification = $this->notifications->findByDsOrder($db, $dsOrder, true);
            if (!is_array($notification)
                || (string) ($notification['STATUS'] ?? '') !== 'VALIDATED'
                || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
                || (int) ($notification['IDPAG'] ?? 0) !== $idpag
                || (string) ($notification['IMPORT'] ?? '') !== $amount
            ) {
                throw SifException::conflict('Withdrawn-debt settlement lacks a matching signed bank receipt');
            }

            // Replay must read the immutable original receipt. A settled
            // invoice's current unpaid balance is zero and must NOT cause
            // legitimate callback retries to create a second CHARGE.
            $paymentStmt = $db->prepare(
                'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, ESTAT, IMPORT,
                        DS_ORDER, IDPAG
                 FROM payment_transaction WHERE DS_ORDER = ? FOR UPDATE'
            );
            $paymentStmt->execute([$dsOrder]);
            $existing = $paymentStmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($existing) > 1) {
                throw SifException::conflict('Duplicate Redsys receipt transactions require review');
            }
            if ($existing !== []) {
                $result = $this->replay($db, $existing[0], $auth, $expectedInvoice, $amount);
                $db->commit();
                return $result;
            }

            if ((string) $auth['STATE'] !== 'REDSYS_PENDING'
                || (string) $intent['STATUS'] !== 'PENDING'
            ) {
                throw SifException::conflict('Withdrawal debt is not authorized for a new bank settlement');
            }

            $preview = (new WithdrawalDebtEligibilityService())->inspect($db, $this->legacyDb, $idInsc);
            if ((int) $preview['idpag'] !== $idpag
                || (string) $preview['uuid_factura'] !== $expectedInvoice
                || (string) $preview['amount'] !== $amount
                || !hash_equals((string) $preview['fingerprint'], $fingerprint)
            ) {
                throw SifException::conflict('Withdrawn-course debt changed before bank settlement');
            }

            $date = (new ConfirmedRedsysReceiptDate())->fromNotification($notification)
                ?? (string) ($notification['CREATED_AT'] ?? '');
            if ($date === '') {
                throw SifException::conflict('Signed bank receipt has no valid movement date');
            }
            $payload = [
                'idempotency_key' => 'PAYMENT|REDSYS|WITHDRAWN:' . $dsOrder,
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => $amount,
                'movement_date' => $date,
                'provider_ref' => $dsOrder,
                'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'inscription_id' => $idInsc,
                'allocations' => [[
                    'uuid_factura' => $expectedInvoice,
                    'amount' => $amount,
                    'allocation_type' => 'INVOICE_PAYMENT',
                ]],
            ];
            $registered = $this->payments->registerPaymentInTransaction(
                $db,
                $payload,
                function (\PDO $tx, array $command, array $created)
                    use ($dsOrder, $idInsc, $idpag, $expectedInvoice, $amount): void {
                    $allocation = $this->funds->allocate(
                        $tx,
                        $dsOrder,
                        [
                            'inscription' => ['ID' => $idInsc],
                            'payment' => ['amount' => $amount, 'idpag' => $idpag],
                        ],
                        [
                            'uuid_factura' => $expectedInvoice,
                            'uuid_payment' => (string) $created['uuid_payment'],
                            'invoice_allocations' => [[
                                'uuid_factura' => $expectedInvoice,
                                'amount' => $amount,
                            ]],
                        ]
                    );
                    if (($allocation['count'] ?? 0) !== 1
                        || (string) ($allocation['amount'] ?? '') !== $amount
                    ) {
                        throw SifException::conflict('Withdrawn-debt receipt fund lot was not fully recorded');
                    }
                }
            );
            $uuidPayment = trim((string) ($registered['uuid_payment'] ?? ''));
            if ($uuidPayment === '') {
                throw SifException::conflict('Withdrawn-debt CHARGE returned no immutable identity');
            }
            $done = $db->prepare(
                "UPDATE withdrawn_course_debt_authorization
                 SET STATE = 'SETTLED' WHERE UUID_AUTH = ? AND STATE = 'REDSYS_PENDING'"
            );
            $done->execute([$uuidAuth]);
            if ($done->rowCount() !== 1) {
                throw SifException::conflict('Withdrawn-course authorization changed before settlement commit');
            }
            $db->commit();
            return [
                'ok' => true,
                'idempotency_reused' => (bool) ($registered['idempotency_reused'] ?? false),
                'uuid_payment' => $uuidPayment,
                'uuid_factura' => $expectedInvoice,
                'no_new_invoice' => true,
            ];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    private function replay(
        \PDO $db, array $payment, array $auth, string $uuidInvoice, string $amount
    ): array {
        if ((string) $auth['STATE'] !== 'SETTLED'
            || (string) $payment['DS_ORDER'] !== (string) $auth['DS_ORDER']
            || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || (string) $payment['METODE'] !== 'REDSYS'
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
            || (string) $payment['IMPORT'] !== $amount
            || (int) $payment['IDPAG'] !== (int) $auth['IDPAG']
        ) {
            throw SifException::conflict('Withdrawn-course replay differs from committed bank receipt');
        }
        $uuidPayment = (string) $payment['UUID_PAYMENT'];
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT FROM payment_allocation
             WHERE UUID_PAYMENT = ? FOR UPDATE'
        );
        $stmt->execute([$uuidPayment]);
        $allocated = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($allocated) !== 1
            || (string) $allocated[0]['UUID_FACTURA'] !== $uuidInvoice
            || (string) $allocated[0]['IMPORT_ASSIGNAT'] !== $amount
        ) {
            throw SifException::conflict('Withdrawn-course replay has incomplete invoice allocation');
        }
        $lots = $db->prepare(
            "SELECT UUID_PAYMENT, UUID_FACTURA, ID_INSC_DESTI, IMPORT
             FROM enrollment_fund_movement
             WHERE UUID_PAYMENT = ? AND MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
             FOR UPDATE"
        );
        $lots->execute([$uuidPayment]);
        $rows = $lots->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1
            || (string) $rows[0]['UUID_FACTURA'] !== $uuidInvoice
            || (int) $rows[0]['ID_INSC_DESTI'] !== (int) $auth['ID_INSC']
            || (string) $rows[0]['IMPORT'] !== $amount
        ) {
            throw SifException::conflict('Withdrawn-course replay has incomplete enrollment fund lot');
        }
        return [
            'ok' => true, 'idempotency_reused' => true,
            'uuid_factura' => $uuidInvoice,
            'uuid_payment' => $uuidPayment,
            'no_new_invoice' => true,
        ];
    }

    private function assertEnabled(\PDO $db): void
    {
        if (getenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED') !== '1'
            || getenv('SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test', 'preproduction'], true)
        ) {
            throw SifException::conflict('Withdrawn-course Redsys settlement is disabled');
        }
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if ($database !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
            && preg_match('/^sif_test(?:_[a-z0-9]+)*$/D', $database) !== 1
        ) {
            throw SifException::conflict('Withdrawn-course Redsys settlement is restricted to DEV/TEST');
        }
    }
}
