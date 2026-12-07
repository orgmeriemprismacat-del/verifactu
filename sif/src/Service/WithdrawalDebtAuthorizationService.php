<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * Admin-only preparation of withdrawn-course debt payment authorization.
 *
 * Deliberately DOES NOT expose a bearer link, create a Redsys DS_ORDER, nor
 * register a CHARGE. No transfer to a third-party payer. PREPARED_NOT_PAYABLE
 * remains inactive until a separate audited fiscal/checkout connector exists.
 */
final class WithdrawalDebtAuthorizationService
{
    public function inspect(\PDO $sifDb, \PDO $webDb, int $idInsc): array
    {
        $this->guardEnvironment($sifDb);
        if ($sifDb->inTransaction()) {
            throw new \LogicException('Withdrawn-course preview owns its transaction');
        }
        $sifDb->beginTransaction();
        try {
            $preview = (new WithdrawalDebtEligibilityService())->inspect(
                $sifDb, $webDb, $idInsc
            );
            $sifDb->commit();
            return $preview;
        } catch (\Throwable $error) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $error;
        }
    }

    public function prepare(
        \PDO $sifDb, \PDO $webDb, int $idInsc,
        string $actorId, string $expectedFingerprint
    ): array {
        $this->guardEnvironment($sifDb);
        if ($sifDb->inTransaction()) {
            throw new \LogicException('Withdrawn-course authorization owns its transaction');
        }
        if ($actorId === '' || $actorId !== trim($actorId) || strlen($actorId) > 120
            || preg_match('/^[0-9a-f]{64}$/D', $expectedFingerprint) !== 1
        ) {
            throw SifException::validation('Invalid finance actor or withdrawal debt fingerprint');
        }

        $sifDb->beginTransaction();
        try {
            // The exact same locked SIF source and fiscal family used in preview.
            // All data are re-read at confirmation: never trust browser amount.
            $preview = (new WithdrawalDebtEligibilityService())->inspect(
                $sifDb, $webDb, $idInsc
            );
            if (!hash_equals($preview['fingerprint'], $expectedFingerprint)) {
                throw SifException::conflict(
                    'Withdrawn-course debt changed between preview and confirmation'
                );
            }
            $stmt = $sifDb->prepare(
                "SELECT UUID_AUTH, IDPAG, UUID_FACTURA, AMOUNT,
                        SNAPSHOT_SHA256, STATE
                 FROM withdrawn_course_debt_authorization
                 WHERE ID_INSC = ? AND STATE = 'PREPARED_NOT_PAYABLE'
                 FOR UPDATE"
            );
            $stmt->execute([$idInsc]);
            $prior = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (is_array($prior)) {
                if ((int) $prior['IDPAG'] !== $preview['idpag']
                    || (string) $prior['UUID_FACTURA'] !== $preview['uuid_factura']
                    || (string) $prior['AMOUNT'] !== $preview['amount']
                    || !hash_equals((string) $prior['SNAPSHOT_SHA256'], $expectedFingerprint)
                ) {
                    throw SifException::conflict(
                        'Existing withdrawn-course authorization requires explicit cancellation and reconciliation'
                    );
                }
                $sifDb->commit();
                return [
                    'ok' => true, 'uuid_auth' => (string) $prior['UUID_AUTH'],
                    'status' => 'PREPARED_NOT_PAYABLE',
                    'idempotency_reused' => true,
                    'amount' => $preview['amount'],
                    'can_start_redsys' => false,
                ];
            }

            $uuid = (new UuidGenerator())->generate();
            $insert = $sifDb->prepare(
                "INSERT INTO withdrawn_course_debt_authorization
                 (UUID_AUTH, ID_INSC, IDPAG, UUID_FACTURA, AMOUNT,
                  SNAPSHOT_SHA256, STATE, ACTOR_ID)
                 VALUES (?, ?, ?, ?, ?, ?, 'PREPARED_NOT_PAYABLE', ?)"
            );
            $insert->execute([
                $uuid, $idInsc, $preview['idpag'], $preview['uuid_factura'],
                $preview['amount'], $expectedFingerprint, $actorId,
            ]);
            $sifDb->commit();
            return [
                'ok' => true, 'uuid_auth' => $uuid,
                'status' => 'PREPARED_NOT_PAYABLE',
                'idempotency_reused' => false,
                'amount' => $preview['amount'],
                'can_start_redsys' => false,
            ];
        } catch (\Throwable $error) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $error;
        }
    }

    private function guardEnvironment(\PDO $db): void
    {
        if (getenv('SIF_WITHDRAWAL_DEBT_AUTHORIZATION_ENABLED') !== '1'
            || getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test', 'preproduction'], true)
        ) {
            throw SifException::conflict('Withdrawal debt authorization is disabled');
        }
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if ($database !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
            && preg_match('/^sif_test(?:_[a-z0-9]+)*$/D', $database) !== 1
        ) {
            throw SifException::conflict('Withdrawal debt authorization requires isolated DEV/TEST');
        }
    }
}
