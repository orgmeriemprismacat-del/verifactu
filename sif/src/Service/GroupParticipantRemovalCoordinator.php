<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\GroupParticipantAcademicGatewayInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\GroupParticipantChangeExecutionRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

final class GroupParticipantRemovalCoordinator
{
    public function __construct(
        private GroupParticipantRemovalPreviewService $previewService,
        private GroupParticipantRemovalDecisionService $decisionService,
        private GroupParticipantChangeFingerprint $fingerprints,
        private GroupParticipantChangeExecutionRepository $executions,
        private GroupParticipantAcademicGatewayInterface $academic,
        private ManualRectificationService $rectifications,
        private ManualRefundService $refunds,
        private CreditBalanceService $credits,
        private EnrollmentFundMovementRepository $funds
    ) {
    }

    public function preview(\PDO $sifDb, string $uuidFactura, int $idInsc): array
    {
        $preview = $this->previewService->preview($sifDb, $uuidFactura, $idInsc);
        $preview['fingerprint'] = $this->fingerprints->calculate($preview);

        return $preview;
    }

    public function confirm(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $uuidFactura,
        int $idInsc,
        string $expectedFingerprint,
        array $decision,
        array $context
    ): array {
        $actorId = trim((string) ($context['actor_id'] ?? ''));
        $correlationId = trim((string) ($context['correlation_id'] ?? ''));
        $idempotencyKey = trim((string) ($context['idempotency_key'] ?? ''));
        if ($actorId === '' || $correlationId === '' || $idempotencyKey === '') {
            throw SifException::forbidden(
                'Group participant removal confirmation requires actor, correlation and idempotency context'
            );
        }

        $expectedFingerprint = strtolower(trim($expectedFingerprint));
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
            throw SifException::validation('Invalid group removal expected fingerprint');
        }

        $decisionHash = $this->fingerprints->calculate($decision);
        $execution = $this->executions->findByIdempotencyKey($sifDb, $idempotencyKey, true);
        $preview = null;
        $plan = null;
        $actualFingerprint = $expectedFingerprint;

        if ($execution !== null) {
            if ((string) $execution['CHANGE_TYPE'] !== 'REMOVE'
                || (string) $execution['UUID_FACTURA'] !== trim($uuidFactura)
                || (int) $execution['ID_INSC'] !== $idInsc
                || (string) $execution['DECISION_HASH'] !== $decisionHash
                || (string) $execution['EXPECTED_FINGERPRINT'] !== $expectedFingerprint
            ) {
                throw SifException::conflict(
                    'Group participant removal idempotency key belongs to another command'
                );
            }

            $plan = json_decode((string) $execution['PLAN_JSON'], true);
            if (!is_array($plan)) {
                throw new \RuntimeException('Stored group participant removal plan is invalid');
            }

            if ((string) $execution['STATUS'] === 'COMPLETED') {
                return $this->storedExecutionResult($execution, true);
            }
        } else {
            $preview = $this->previewService->preview($sifDb, $uuidFactura, $idInsc);
            $actualFingerprint = $this->fingerprints->calculate($preview);
            if (!hash_equals($expectedFingerprint, $actualFingerprint)) {
                throw SifException::conflict(
                    'Group participant removal preview changed before confirmation'
                );
            }

            $plan = $this->decisionService->plan($preview, $decision);
            if (($plan['executable'] ?? false) !== true) {
                return [
                    'ok' => false,
                    'action' => 'confirm',
                    'status' => 'REVIEW_REQUIRED',
                    'fingerprint' => $actualFingerprint,
                    'plan' => $plan,
                ];
            }

            $execution = $this->executions->createOrReuse($sifDb, [
                'idempotency_key' => $idempotencyKey,
                'change_type' => 'REMOVE',
                'uuid_factura' => $uuidFactura,
                'id_insc' => $idInsc,
                'idpag' => $preview['idpag'] ?? null,
                'expected_fingerprint' => $actualFingerprint,
                'decision_hash' => $decisionHash,
                'correlation_id' => $correlationId,
                'actor_id' => $actorId,
                'plan' => $plan,
            ]);
        }

        $uuidExecution = (string) $execution['UUID_EXECUTION'];

        if (($plan['execution_mode'] ?? '') === 'CANONICAL_CANCELLATION') {
            return $this->waitExternal(
                $sifDb,
                $uuidExecution,
                'CANONICAL_CANCELLATION',
                $actualFingerprint,
                $plan,
                [],
                'UC-016B must execute through the canonical UC-027/072 cancellation engine before any academic mutation'
            );
        }

        $idpag = isset($execution['IDPAG']) ? (int) $execution['IDPAG'] : null;
        $results = [];
        $order = 1;

        foreach ($plan['actions'] as $action) {
            $type = strtoupper((string) ($action['type'] ?? ''));

            if ($type === 'ACADEMIC_REMOVAL') {
                if (($plan['amounts']['undisposed_attributed_funds'] ?? '0.00') !== '0.00') {
                    return $this->waitExternal(
                        $sifDb,
                        $uuidExecution,
                        'ECONOMIC_DISPOSITION_PENDING',
                        $actualFingerprint,
                        $plan,
                        $results,
                        'Academic removal is blocked until all attributed participant funds have an explicit disposition'
                    );
                }

                $results[$type] = $this->runStep(
                    $sifDb,
                    $uuidExecution,
                    $type,
                    $order++,
                    $action,
                    fn(): array => $this->academic->removeParticipant(
                        $legacyDb,
                        $idInsc,
                        array_merge($context, [
                            'uuid_execution' => $uuidExecution,
                            'uuid_factura' => $uuidFactura,
                            'idpag' => $idpag,
                        ])
                    )
                );
                continue;
            }

            if ($type === 'RECTIFICATION') {
                $input = (array) ($action['input'] ?? []);
                $results[$type] = $this->runStep(
                    $sifDb,
                    $uuidExecution,
                    $type,
                    $order++,
                    $input,
                    fn(): array => $this->rectifications->issueByUuid(
                        $sifDb,
                        $uuidFactura,
                        $input
                    )
                );
                continue;
            }

            if ($type === 'REFUND') {
                $input = (array) ($action['input'] ?? []);
                $input['idempotency_key'] = 'UC016B|REFUND|EXEC:' . $uuidExecution;
                $input['source_enrollment_id'] = $idInsc;
                $input['correlation_id'] = $correlationId;
                $input['notes'] = trim((string) ($input['notes'] ?? 'UC-016B participant refund'));
                $results[$type] = $this->runStep(
                    $sifDb,
                    $uuidExecution,
                    $type,
                    $order++,
                    $input,
                    fn(): array => $this->refunds->registerByUuid(
                        $sifDb,
                        $uuidFactura,
                        $input
                    )
                );
                continue;
            }

            if ($type === 'CREDIT') {
                $input = (array) ($action['input'] ?? []);
                $input['idempotency_key'] = 'UC016B|CREDIT|EXEC:' . $uuidExecution;
                $input['source_enrollment_id'] = $idInsc;
                $input['correlation_id'] = $correlationId;
                $results[$type] = $this->runStep(
                    $sifDb,
                    $uuidExecution,
                    $type,
                    $order++,
                    $input,
                    fn(): array => $this->credits->createCredit($input)
                );
                continue;
            }

            if ($type === 'NON_RETURN') {
                $input = (array) ($action['input'] ?? []);
                $input['correlation_id'] = $correlationId;
                $results[$type] = $this->runStep(
                    $sifDb,
                    $uuidExecution,
                    $type,
                    $order++,
                    $input,
                    fn(): array => $this->registerNonReturn(
                        $sifDb,
                        $uuidExecution,
                        $uuidFactura,
                        $idInsc,
                        $input
                    )
                );
                continue;
            }

            if ($type === 'REPRICE_REMAINING_GROUP') {
                return $this->waitExternal(
                    $sifDb,
                    $uuidExecution,
                    $type,
                    $actualFingerprint,
                    $plan,
                    $results,
                    'Repricing remaining group requires separate approved fiscal classification'
                );
            }
        }

        if (($plan['amounts']['undisposed_attributed_funds'] ?? '0.00') !== '0.00') {
            return $this->waitExternal(
                $sifDb,
                $uuidExecution,
                'ECONOMIC_DISPOSITION_PENDING',
                $actualFingerprint,
                $plan,
                $results,
                'Attributed participant funds remain without an explicit disposition'
            );
        }

        $result = [
            'ok' => true,
            'action' => 'confirm',
            'status' => 'COMPLETED',
            'uuid_execution' => $uuidExecution,
            'fingerprint' => $actualFingerprint,
            'fingerprint_verified' => true,
            'plan' => $plan,
            'steps' => $results,
        ];
        $this->executions->completeExecution($sifDb, $uuidExecution, $result);

        return $result;
    }

    private function registerNonReturn(
        \PDO $sifDb,
        string $uuidExecution,
        string $uuidFactura,
        int $idInsc,
        array $input
    ): array {
        $amount = trim((string) ($input['amount'] ?? ''));
        $reason = trim((string) ($input['reason'] ?? ''));
        if ($amount === '' || $reason === '') {
            throw SifException::validation('Non-refundable group disposition requires amount and reason');
        }

        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $result = $this->funds->insertOrReuseNonReturnExit($sifDb, [
                'idempotency_key' => 'UC016B|NON_RETURN|EXEC:' . $uuidExecution,
                'order' => 1,
                'id_insc_origin' => $idInsc,
                'amount' => $amount,
                'currency' => 'EUR',
                'uuid_factura' => $uuidFactura,
                'correlation_id' => trim((string) ($input['correlation_id'] ?? '')),
                'notes' => $reason,
            ]);

            if ($ownsTransaction) {
                $sifDb->commit();
            }

            return $result;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    private function runStep(
        \PDO $sifDb,
        string $uuidExecution,
        string $stepName,
        int $order,
        array $input,
        callable $operation
    ): array {
        $inputHash = $this->fingerprints->calculate($input);
        $step = $this->executions->beginStep(
            $sifDb,
            $uuidExecution,
            $stepName,
            $order,
            $inputHash
        );

        if ((string) $step['STATUS'] === 'COMPLETED') {
            $stored = json_decode((string) ($step['RESULT_JSON'] ?? '{}'), true);
            return is_array($stored) ? $stored : [];
        }

        try {
            $result = $operation();
            $this->executions->completeStep($sifDb, $uuidExecution, $stepName, $result);
            return $result;
        } catch (\Throwable $exception) {
            $this->executions->failStep(
                $sifDb,
                $uuidExecution,
                $stepName,
                $exception::class,
                $exception->getMessage()
            );
            throw $exception;
        }
    }

    private function waitExternal(
        \PDO $sifDb,
        string $uuidExecution,
        string $stepName,
        string $fingerprint,
        array $plan,
        array $results,
        string $reason
    ): array {
        $result = [
            'ok' => false,
            'action' => 'confirm',
            'status' => 'WAITING_EXTERNAL',
            'uuid_execution' => $uuidExecution,
            'fingerprint' => $fingerprint,
            'fingerprint_verified' => true,
            'waiting_step' => $stepName,
            'reason' => $reason,
            'plan' => $plan,
            'steps' => $results,
        ];
        $this->executions->markWaitingExternal($sifDb, $uuidExecution, $stepName, $result);

        return $result;
    }

    private function storedExecutionResult(array $execution, bool $reused): array
    {
        $stored = json_decode((string) ($execution['RESULT_JSON'] ?? '{}'), true);
        if (!is_array($stored)) {
            $stored = [];
        }
        $stored['idempotency_reused'] = $reused;

        return $stored;
    }
}
