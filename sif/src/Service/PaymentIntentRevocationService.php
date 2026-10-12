<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Backend-only primitive; NEVER expose this method directly to PAY/browser.
 *
 * Invalidates ONE old payment authorization without changing the historical
 * enrollment, its course obligation, invoices, payer or settled transactions.
 * The caller must be an authenticated/authorized intranet workflow.
 *
 * No replacement payment link is created here: its new commercial/fiscal
 * authorization must be explicitly reconciled in a separate workflow.
 */
final class PaymentIntentRevocationService
{
    public function revoke(\PDO $db, array $request): array
    {
        $this->assertDevelopmentOnly($db);
        PaymentIntentRevocationPolicy::assertRequest($request);
        if ($db->inTransaction()) {
            throw new \LogicException('Payment link revocation must own its SIF transaction');
        }

        $db->beginTransaction();
        try {
            // Same lock as RedsysCallbackService: revoke-versus-callback
            // gets a deterministic serial order.
            $stmt = $db->prepare(
                'SELECT UUID_INTENT, DS_ORDER, SOURCE_TYPE, SOURCE_ID, IDPAG, STATUS
                 FROM redsys_payment_intent WHERE UUID_INTENT = ? FOR UPDATE'
            );
            $stmt->execute([$request['uuid_intent']]);
            $intent = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($intent)) {
                throw SifException::conflict('Payment intent not found for revocation');
            }

            $stmt = $db->prepare(
                'SELECT UUID_INTENT, DS_ORDER, SOURCE_TYPE, SOURCE_ID, IDPAG,
                        REASON_CODE, ACTOR_ID
                 FROM redsys_payment_intent_revocation WHERE UUID_INTENT = ? FOR UPDATE'
            );
            $stmt->execute([$request['uuid_intent']]);
            $previous = $stmt->fetch(\PDO::FETCH_ASSOC);
            $previous = is_array($previous) ? $previous : null;

            $stmt = $db->prepare(
                'SELECT ID FROM redsys_notifications WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([$intent['DS_ORDER']]);
            $hasNotification = $stmt->fetchColumn() !== false;

            $stmt = $db->prepare(
                'SELECT UUID_PAYMENT FROM payment_transaction
                 WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([$intent['DS_ORDER']]);
            $hasTransaction = $stmt->fetchColumn() !== false;

            $reused = PaymentIntentRevocationPolicy::assertRevocable(
                $intent, $previous, $hasNotification ? 1 : 0,
                $hasTransaction ? 1 : 0, $request
            );
            if (!$reused) {
                $stmt = $db->prepare(
                    "UPDATE redsys_payment_intent SET STATUS = 'CANCELLED'
                     WHERE UUID_INTENT = ? AND STATUS = 'PENDING'"
                );
                $stmt->execute([$request['uuid_intent']]);
                if ($stmt->rowCount() !== 1) {
                    throw SifException::conflict('Payment intent changed before revocation');
                }
                $stmt = $db->prepare(
                    'INSERT INTO redsys_payment_intent_revocation (
                        UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                        REASON_CODE, ACTOR_ID
                     ) VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $request['uuid_intent'], $intent['DS_ORDER'], $request['idpag'],
                    $request['source_type'], $request['source_id'],
                    $request['reason_code'], $request['actor_id'],
                ]);
            }
            $db->commit();
            return [
                'ok' => true,
                'uuid_intent' => $request['uuid_intent'],
                'status' => 'CANCELLED',
                'idempotency_reused' => $reused,
            ];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    private function assertDevelopmentOnly(\PDO $db): void
    {
        if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'test'], true)
        ) {
            throw SifException::conflict('Payment link revocation is disabled');
        }
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if ($database !== 'sif_dev'
            && preg_match('/^sif_test(?:_[a-z0-9]+)*$/D', $database) !== 1
        ) {
            throw SifException::conflict('Payment link revocation is restricted to isolated DEV/TEST');
        }
    }
}
