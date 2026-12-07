<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * New, short-lived authority for an original withdrawn-course F1 debt.
 *
 * Admin issues ONE opaque bearer link. PAY confirms the EXISTING invoice
 * recipient, declares the ACTUAL checkout payer, and creates a distinct SIF
 * Redsys intent. The old CURS IDPAG link remains revoked forever.
 */
final class WithdrawnDebtPaymentLinkService
{
    public function publish(\PDO $db, \PDO $webDb, string $uuidAuth, int $expectedEnrollmentId): array
    {
        $this->assertEnabled($db, 'SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED');
        $uuidAuth = $this->uuid($uuidAuth);
        $scope = $this->scopeByAuth($db, $uuidAuth);
        if ($expectedEnrollmentId < 1 || $scope['id_insc'] !== $expectedEnrollmentId) {
            throw SifException::conflict('Withdrawn-debt publication scope differs from original enrollment');
        }
        $db->beginTransaction();
        try {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $scope['id_insc']);
            $auth = $this->lockedAuth($db, $scope['uuid_auth']);
            if ((string) $auth['STATE'] !== 'PREPARED_NOT_PAYABLE'
                || $auth['LINK_TOKEN_SHA256'] !== null
                || $auth['UUID_INTENT'] !== null
            ) {
                throw SifException::conflict('Withdrawn debt authorization already has an immutable link state');
            }
            $this->assertSameEligibility($db, $webDb, $auth);

            $publicBase = trim((string) getenv('SIF_WITHDRAWN_DEBT_PAY_PUBLIC_BASE_URL'));
            $expected = strtolower((string) parse_url($publicBase, PHP_URL_HOST));
            if (!str_starts_with($publicBase, 'https://')
                || !in_array($expected, [(getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat'), 'pay-test.prisma.cat'], true)
                || !in_array((string) parse_url($publicBase, PHP_URL_PATH), ['', '/'], true)
                || parse_url($publicBase, PHP_URL_QUERY) !== null
                || parse_url($publicBase, PHP_URL_FRAGMENT) !== null
            ) {
                throw SifException::conflict('Withdrawn course PAY origin must be isolated DEV/TEST');
            }
            $token = bin2hex(random_bytes(32));
            $expires = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
                ->modify('+30 minutes')->format('Y-m-d H:i:s.u');
            $stmt = $db->prepare(
                "UPDATE withdrawn_course_debt_authorization
                 SET STATE = 'LINK_ISSUED', LINK_TOKEN_SHA256 = ?,
                     LINK_EXPIRES_AT = ?
                 WHERE UUID_AUTH = ? AND STATE = 'PREPARED_NOT_PAYABLE'"
            );
            $stmt->execute([hash('sha256', $token), $expires, $uuidAuth]);
            if ($stmt->rowCount() !== 1) {
                throw SifException::conflict('Withdrawn course payment link changed during publication');
            }
            $db->commit();
            // Only displayed ONCE to the authenticated Intranet actor.
            // URL query is consumed in PAY and immediately redirected to a
            // clean URL before billing/payer information is rendered.
            return [
                'ok' => true, 'state' => 'LINK_ISSUED',
                'url' => rtrim($publicBase, '/') . '/deute-baixa?token=' . $token,
                'expires_at' => $expires, 'can_start_redsys' => false,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel the NEW bearer link or its still-unnotified pending Redsys order.
     * A bank outcome must always be reconciled, never silently cancelled.
     */
    public function cancel(
        \PDO $db, string $uuidAuth, int $expectedEnrollmentId, string $actorId
    ): array {
        $this->assertCancellationAllowed($db);
        $uuidAuth = $this->uuid($uuidAuth);
        if ($expectedEnrollmentId < 1
            || $actorId === '' || trim($actorId) !== $actorId
            || strlen($actorId) > 120
        ) {
            throw SifException::validation('Invalid new withdrawn debt link cancellation identity');
        }
        $scope = $this->scopeByAuth($db, $uuidAuth);
        if ($scope['id_insc'] !== $expectedEnrollmentId) {
            throw SifException::conflict('Cancellation refers to a different original enrollment');
        }
        $db->beginTransaction();
        try {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription(
                $db, $scope['id_insc']
            );
            $auth = $this->lockedAuth($db, $uuidAuth);

            $old = $db->prepare(
                'SELECT ACTOR_ID, REASON_CODE
                 FROM withdrawn_course_debt_link_cancellation
                 WHERE UUID_AUTH = ? FOR UPDATE'
            );
            $old->execute([$uuidAuth]);
            $audit = $old->fetch(\PDO::FETCH_ASSOC);
            if ((string) $auth['STATE'] === 'CANCELLED'
                && is_array($audit)
                && (string) $audit['ACTOR_ID'] === $actorId
                && (string) $audit['REASON_CODE'] === 'ADMIN_INVALIDATION'
            ) {
                $db->commit();
                return ['ok' => true, 'state' => 'CANCELLED', 'idempotency_reused' => true];
            }
            if (is_array($audit)
                || !in_array((string) $auth['STATE'], ['LINK_ISSUED', 'REDSYS_PENDING'], true)
            ) {
                throw SifException::conflict('New payment link cannot be cancelled from its fiscal state');
            }

            if ((string) $auth['STATE'] === 'LINK_ISSUED') {
                WithdrawnDebtLinkCancellationPolicy::assertRevocable(
                    $auth, null, false, false
                );
            }
            if ((string) $auth['STATE'] === 'REDSYS_PENDING') {
                $order = trim((string) ($auth['DS_ORDER'] ?? ''));
                $intentUuid = trim((string) ($auth['UUID_INTENT'] ?? ''));
                if ($order === '' || $intentUuid === '') {
                    throw SifException::conflict('Redsys intent identity must be reconciled before cancellation');
                }
                $intent = (new RedsysPaymentIntentRepository())->findByDsOrder(
                    $db, $order, true
                );
                if (!is_array($intent)
                    || (string) $intent['UUID_INTENT'] !== $intentUuid
                    || (string) $intent['SOURCE_TYPE'] !== 'WITHDRAWN_COURSE_DEBT'
                    || (string) $intent['SOURCE_ID'] !== $uuidAuth
                    || (int) $intent['IDPAG'] !== (int) $auth['IDPAG']
                    || (string) $intent['STATUS'] !== 'PENDING'
                ) {
                    throw SifException::conflict('Pending bank order identity has changed');
                }
                $notified = $db->prepare(
                    'SELECT ID FROM redsys_notifications
                     WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                );
                $notified->execute([$order]);
                $charged = $db->prepare(
                    'SELECT UUID_PAYMENT FROM payment_transaction
                     WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                );
                $charged->execute([$order]);
                WithdrawnDebtLinkCancellationPolicy::assertRevocable(
                    $auth, $intent,
                    $notified->fetchColumn() !== false,
                    $charged->fetchColumn() !== false
                );
                $update = $db->prepare(
                    "UPDATE redsys_payment_intent SET STATUS = 'CANCELLED'
                     WHERE UUID_INTENT = ? AND STATUS = 'PENDING'"
                );
                $update->execute([$intentUuid]);
                if ($update->rowCount() !== 1) {
                    throw SifException::conflict('Bank order changed during cancellation');
                }
                $record = $db->prepare(
                    'INSERT INTO redsys_payment_intent_revocation
                        (UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                         REASON_CODE, ACTOR_ID)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $record->execute([
                    $intentUuid, $order, (int) $auth['IDPAG'],
                    'WITHDRAWN_COURSE_DEBT', $uuidAuth,
                    'ADMIN_INVALIDATION', $actorId,
                ]);
            }

            $mark = $db->prepare(
                "UPDATE withdrawn_course_debt_authorization
                 SET STATE = 'CANCELLED'
                 WHERE UUID_AUTH = ?
                   AND STATE IN ('LINK_ISSUED', 'REDSYS_PENDING')"
            );
            $mark->execute([$uuidAuth]);
            if ($mark->rowCount() !== 1) {
                throw SifException::conflict('New debt link changed during cancellation');
            }
            $record = $db->prepare(
                'INSERT INTO withdrawn_course_debt_link_cancellation
                    (UUID_AUTH, ACTOR_ID, REASON_CODE) VALUES (?, ?, ?)'
            );
            $record->execute([$uuidAuth, $actorId, 'ADMIN_INVALIDATION']);
            $db->commit();
            return ['ok' => true, 'state' => 'CANCELLED', 'idempotency_reused' => false];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public function preview(\PDO $db, string $token): array
    {
        $this->assertEnabled($db, 'SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED');
        $auth = $this->authByToken($db, $token);
        if (!in_array((string) $auth['STATE'], ['LINK_ISSUED', 'REDSYS_PENDING'], true)
            || !$this->isCurrent($auth['LINK_EXPIRES_AT'] ?? null)
        ) {
            throw SifException::conflict('Withdrawn course payment link is no longer usable');
        }
        $invoice = $this->invoice($db, (string) $auth['UUID_FACTURA']);
        return [
            'ok' => true, 'read_only' => true,
            'course_enrollment_id' => (int) $auth['ID_INSC'],
            'amount' => (string) $auth['AMOUNT'],
            'invoice_number' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
            'billing' => WithdrawnDebtBillingConfirmationPolicy::snapshot($invoice),
            'billing_fingerprint' => WithdrawnDebtBillingConfirmationPolicy::fingerprint($invoice),
            'can_start_redsys' => false,
        ];
    }

    public function start(
        \PDO $db, \PDO $webDb, string $token,
        string $confirmedBillingHash, array $payer, string $terminal
    ): array {
        $this->assertEnabled($db, 'SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED');
        $normalizedPayer = WithdrawnDebtBillingConfirmationPolicy::confirmedPayer($payer);
        if (!preg_match('/^[a-f0-9]{64}$/D', $confirmedBillingHash)
            || !preg_match('/^[0-9]{1,3}$/D', $terminal)
        ) {
            throw SifException::validation('Invalid confirmed billing snapshot or Redsys terminal');
        }
        $scope = $this->authByToken($db, $token);
        $db->beginTransaction();
        try {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, (int) $scope['ID_INSC']);
            $auth = $this->lockedAuth($db, (string) $scope['UUID_AUTH']);
            if (!hash_equals((string) ($auth['LINK_TOKEN_SHA256'] ?? ''), hash('sha256', $token))
                || !$this->isCurrent($auth['LINK_EXPIRES_AT'] ?? null)
            ) {
                throw SifException::conflict('Expired or replaced withdrawn course link');
            }
            $billing = $this->invoice($db, (string) $auth['UUID_FACTURA'], true);
            $hash = WithdrawnDebtBillingConfirmationPolicy::fingerprint($billing);
            if (!hash_equals($hash, $confirmedBillingHash)) {
                throw SifException::conflict('Fiscal recipient changed after PAY billing confirmation');
            }

            if ((string) $auth['STATE'] === 'REDSYS_PENDING') {
                $order = trim((string) ($auth['DS_ORDER'] ?? ''));
                // Never re-present an existing order once Redsys has sent a
                // callback, regardless of whether the worker finished SIF.
                $notification = $db->prepare(
                    'SELECT ID FROM redsys_notifications WHERE DS_ORDER = ? FOR UPDATE'
                );
                $notification->execute([$order]);
                $charge = $db->prepare(
                    'SELECT UUID_PAYMENT FROM payment_transaction
                     WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                );
                $charge->execute([$order]);
                if ($notification->fetchColumn() !== false
                    || $charge->fetchColumn() !== false
                ) {
                    throw SifException::conflict(
                        'Existing withdrawn debt Redsys order has an outcome; reconcile before retry'
                    );
                }
                // An order not yet notified is not automatically still payable:
                // withdraw/correction/charge changes after the first POST
                // must block replay before another presentation to Redsys.
                $this->assertSameEligibility($db, $webDb, $auth);
                $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $order, true);
                $storedPayer = json_decode((string) ($auth['PAYER_SNAPSHOT_JSON'] ?? ''), true);
                if (!is_array($intent) || (string) $intent['STATUS'] !== 'PENDING'
                    || !is_array($storedPayer) || $storedPayer !== $normalizedPayer
                    || !hash_equals((string) ($auth['BILLING_SNAPSHOT_HASH'] ?? ''), $hash)
                    || (string) $intent['EXPECTED_AMOUNT'] !== (string) $auth['AMOUNT']
                    || (string) $intent['TERMINAL'] !== $terminal
                ) {
                    throw SifException::conflict('Existing bank order cannot be reused with changed payer or billing');
                }
                $db->commit();
                return [
                    'ok' => true, 'ds_order' => $order,
                    'amount' => (string) $auth['AMOUNT'],
                    'terminal' => $terminal,
                    'idpag' => (int) $auth['IDPAG'],
                    'idempotency_reused' => true,
                ];
            }
            if ((string) $auth['STATE'] !== 'LINK_ISSUED'
                || $auth['UUID_INTENT'] !== null || $auth['DS_ORDER'] !== null
            ) {
                throw SifException::conflict('Withdrawn-course link already processed or under review');
            }
            $this->assertSameEligibility($db, $webDb, $auth);

            $dsOrder = (new RedsysDsOrderGenerator())->generate();
            $snapshot = [
                'withdrawn_course' => [
                    'uuid_auth' => (string) $auth['UUID_AUTH'],
                    'id_insc' => (int) $auth['ID_INSC'],
                    'idpag' => (int) $auth['IDPAG'],
                    'uuid_factura' => (string) $auth['UUID_FACTURA'],
                    'amount' => (string) $auth['AMOUNT'],
                    'debt_fingerprint' => (string) $auth['SNAPSHOT_SHA256'],
                    'billing_sha256' => $hash,
                ],
                'billing' => WithdrawnDebtBillingConfirmationPolicy::snapshot($billing),
                'payer' => $normalizedPayer,
            ];
            $intent = (new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(), new UuidGenerator()
            ))->create($db, [
                'ds_order' => $dsOrder,
                'idpag' => (int) $auth['IDPAG'],
                'source_type' => 'WITHDRAWN_COURSE_DEBT',
                'source_id' => (string) $auth['UUID_AUTH'],
                'expected_amount' => (string) $auth['AMOUNT'],
                'currency' => 'EUR',
                'terminal' => $terminal,
                'snapshot' => $snapshot,
                'created_by' => 'pay-prisma-cat',
                'expires_at' => substr((string) $auth['LINK_EXPIRES_AT'], 0, 19),
            ]);
            $stmt = $db->prepare(
                "UPDATE withdrawn_course_debt_authorization
                 SET UUID_INTENT = ?, DS_ORDER = ?, BILLING_SNAPSHOT_HASH = ?,
                     PAYER_SNAPSHOT_JSON = ?, STATE = 'REDSYS_PENDING'
                 WHERE UUID_AUTH = ? AND STATE = 'LINK_ISSUED'"
            );
            $stmt->execute([
                $intent['uuid_intent'], $dsOrder, $hash,
                json_encode($normalizedPayer, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                (string) $auth['UUID_AUTH'],
            ]);
            if ($stmt->rowCount() !== 1) {
                throw SifException::conflict('Withdrawn course Redsys intent changed before commit');
            }
            $db->commit();
            return [
                'ok' => true, 'ds_order' => $dsOrder,
                'amount' => (string) $auth['AMOUNT'],
                'terminal' => $terminal, 'idpag' => (int) $auth['IDPAG'],
                'idempotency_reused' => false,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private function scopeByAuth(\PDO $db, string $uuidAuth): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_AUTH, ID_INSC FROM withdrawn_course_debt_authorization WHERE UUID_AUTH = ?'
        );
        $stmt->execute([$uuidAuth]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('Withdrawn-course authorization not found');
        }
        return ['uuid_auth' => (string) $row['UUID_AUTH'], 'id_insc' => (int) $row['ID_INSC']];
    }

    private function authByToken(\PDO $db, string $token): array
    {
        if (!preg_match('/^[0-9a-f]{64}$/D', $token)) {
            throw SifException::validation('Invalid withdrawn course bearer token');
        }
        $stmt = $db->prepare(
            'SELECT * FROM withdrawn_course_debt_authorization WHERE LINK_TOKEN_SHA256 = ?'
        );
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('Withdrawn course bearer token not found');
        }
        return $row;
    }

    private function lockedAuth(\PDO $db, string $uuidAuth): array
    {
        $stmt = $db->prepare(
            'SELECT * FROM withdrawn_course_debt_authorization WHERE UUID_AUTH = ? FOR UPDATE'
        );
        $stmt->execute([$uuidAuth]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('Withdrawn course authorization disappeared');
        }
        return $row;
    }

    private function assertSameEligibility(\PDO $db, \PDO $webDb, array $auth): void
    {
        $preview = (new WithdrawalDebtEligibilityService())->inspect(
            $db, $webDb, (int) $auth['ID_INSC']
        );
        if ((int) $preview['idpag'] !== (int) $auth['IDPAG']
            || (string) $preview['uuid_factura'] !== (string) $auth['UUID_FACTURA']
            || (string) $preview['amount'] !== (string) $auth['AMOUNT']
            || !hash_equals((string) $preview['fingerprint'], (string) $auth['SNAPSHOT_SHA256'])
        ) {
            throw SifException::conflict('Original-course fiscal debt has changed since authorization');
        }
    }

    private function invoice(\PDO $db, string $uuid, bool $lock = false): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, NUM_VISIBLE, BILLING_NOM_RAO, BILLING_NIF_CIF,
                    BILLING_ADRECA, BILLING_CP, BILLING_POBLACIO, BILLING_PROVINCIA,
                    BILLING_PAIS, BILLING_EMAIL
             FROM factura WHERE UUID_FACTURA = ?'
             . ($lock ? ' FOR UPDATE' : '')
        );
        $stmt->execute([$uuid]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('Original issued fiscal invoice was not found');
        }
        return $row;
    }

    private function isCurrent(mixed $value): bool
    {
        if (!is_string($value) || trim($value) === '') {
            return false;
        }
        $time = \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s.u', $value, new \DateTimeZone('UTC')
        );
        if (!$time) {
            $time = \DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s', substr($value, 0, 19), new \DateTimeZone('UTC')
            );
        }
        return $time instanceof \DateTimeImmutable
            && $time > new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    private function uuid(string $raw): string
    {
        if (!preg_match('/^[0-9a-f-]{36}$/D', $raw)) {
            throw SifException::validation('Invalid withdrawn-course authorization ID');
        }
        return $raw;
    }

    /**
     * A published bearer token must remain revocable when its ability to
     * publish new links is paused. Do not reuse issuance/settlement feature
     * switches as authorization to cancel an existing unpaid link.
     * Human authorization is enforced by the signed Intranet ACL in the API.
     */
    private function assertCancellationAllowed(\PDO $db): void
    {
        if (!in_array(strtolower((string) getenv('SIF_ENV')), [
            'dev', 'development', 'test', 'preproduction'], true)) {
            throw SifException::conflict('Withdrawn-debt cancellation is restricted to DEV/TEST');
        }
        $databaseQuery = $db->query('SELECT DATABASE()');
        if ($databaseQuery === false) {
            throw SifException::unavailable('SIF database identity unavailable');
        }
        $database = (string) $databaseQuery->fetchColumn();
        if ($database !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
            && preg_match('/^sif_test(?:_[a-z0-9]+)*$/D', $database) !== 1
        ) {
            throw SifException::conflict('Withdrawn-debt cancellation requires isolated SIF DEV/TEST');
        }
    }

    private function assertEnabled(\PDO $db, string $flag): void
    {
        if (getenv($flag) !== '1'
            || getenv('SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED') !== '1'
            || getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
            || getenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test', 'preproduction'], true)
        ) {
            throw SifException::conflict('Withdrawn course payment links are disabled');
        }
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if ($database !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
            && preg_match('/^sif_test(?:_[a-z0-9]+)*$/D', $database) !== 1
        ) {
            throw SifException::conflict('Withdrawn course payment links require isolated DEV/TEST');
        }
    }
}
