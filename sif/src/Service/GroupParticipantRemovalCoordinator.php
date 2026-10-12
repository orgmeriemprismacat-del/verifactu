<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\GroupParticipantChangeExecutionRepository;

final class GroupParticipantRemovalCoordinator
{
    public function __construct(
        private GroupParticipantRemovalPreviewService $previewService,
        private GroupParticipantRemovalDecisionService $decisionService,
        private GroupParticipantChangeFingerprint $fingerprints,
        private GroupParticipantChangeExecutionRepository $executions
    ) {
    }

    public function preview(
        \PDO $sifDb,
        string $uuidFactura,
        int $idInsc
    ): array {
        $preview = $this->previewService->preview(
            $sifDb,
            $uuidFactura,
            $idInsc
        );
        $preview['fingerprint'] = $this->fingerprints->calculate($preview);

        return $preview;
    }

    /**
     * UC-016B deliberately never performs academic, fiscal or economic side
     * effects directly. It freezes the reviewed group-specific plan in the
     * execution journal and hands control to the canonical UC-027/072
     * cancellation engine.
     */
    public function confirm(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $uuidFactura,
        int $idInsc,
        string $expectedFingerprint,
        array $decision,
        array $context
    ): array {
        unset($legacyDb);

        $actorId = trim((string) ($context['actor_id'] ?? ''));
        $correlationId = trim((string) ($context['correlation_id'] ?? ''));
        $idempotencyKey = trim((string) (
            $context['idempotency_key'] ?? ''
        ));
        if ($actorId === ''
            || $correlationId === ''
            || $idempotencyKey === ''
        ) {
            throw SifException::forbidden(
                'Group participant removal confirmation requires actor, '
                . 'correlation and idempotency context'
            );
        }

        $expectedFingerprint = strtolower(trim($expectedFingerprint));
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
            throw SifException::validation(
                'Invalid group removal expected fingerprint'
            );
        }

        $decisionHash = $this->fingerprints->calculate($decision);
        $execution = $this->executions->findByIdempotencyKey(
            $sifDb,
            $idempotencyKey,
            true
        );
        $actualFingerprint = $expectedFingerprint;

        if ($execution !== null) {
            $this->assertSameCommand(
                $execution,
                $uuidFactura,
                $idInsc,
                $expectedFingerprint,
                $decisionHash,
                $actorId
            );

            $plan = json_decode(
                (string) $execution['PLAN_JSON'],
                true
            );
            if (!is_array($plan)) {
                throw new \RuntimeException(
                    'Stored group participant removal plan is invalid'
                );
            }
        } else {
            $preview = $this->previewService->preview(
                $sifDb,
                $uuidFactura,
                $idInsc
            );
            $actualFingerprint = $this->fingerprints->calculate($preview);
            if (!hash_equals(
                $expectedFingerprint,
                $actualFingerprint
            )) {
                throw SifException::conflict(
                    'Group participant removal preview changed '
                    . 'before confirmation'
                );
            }

            $plan = $this->decisionService->plan($preview, $decision);
            if (($plan['executable'] ?? false) !== true) {
                return [
                    'ok' => false,
                    'action' => 'confirm',
                    'status' => 'REVIEW_REQUIRED',
                    'fingerprint' => $actualFingerprint,
                    'fingerprint_verified' => true,
                    'plan' => $plan,
                ];
            }

            if (($plan['execution_mode'] ?? '')
                !== 'CANONICAL_CANCELLATION'
            ) {
                throw SifException::conflict(
                    'UC-016B removal plan is not canonical-cancellation safe'
                );
            }

            $execution = $this->executions->createOrReuse(
                $sifDb,
                [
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
                ]
            );
        }

        if (($plan['execution_mode'] ?? '')
            !== 'CANONICAL_CANCELLATION'
        ) {
            throw SifException::conflict(
                'Stored UC-016B removal plan cannot execute directly'
            );
        }

        $uuidExecution = (string) $execution['UUID_EXECUTION'];
        $result = [
            'ok' => false,
            'action' => 'confirm',
            'status' => 'WAITING_EXTERNAL',
            'uuid_execution' => $uuidExecution,
            'fingerprint' => $actualFingerprint,
            'fingerprint_verified' => true,
            'waiting_step' => 'CANONICAL_CANCELLATION',
            'reason' =>
                'UC-016B must execute through the canonical UC-027/072 '
                . 'cancellation engine before any academic mutation',
            'plan' => $plan,
            'steps' => [],
            'idempotency_reused' =>
                (bool) ($execution['idempotency_reused'] ?? false),
        ];

        $this->executions->markWaitingExternal(
            $sifDb,
            $uuidExecution,
            'CANONICAL_CANCELLATION',
            $result
        );

        return $result;
    }

    private function assertSameCommand(
        array $execution,
        string $uuidFactura,
        int $idInsc,
        string $expectedFingerprint,
        string $decisionHash,
        string $actorId
    ): void {
        if ((string) ($execution['ACTOR_ID'] ?? '') !== $actorId
            || (string) $execution['CHANGE_TYPE'] !== 'REMOVE'
            || (string) $execution['UUID_FACTURA']
                !== trim($uuidFactura)
            || (int) $execution['ID_INSC'] !== $idInsc
            || (string) $execution['DECISION_HASH'] !== $decisionHash
            || (string) $execution['EXPECTED_FINGERPRINT']
                !== $expectedFingerprint
        ) {
            throw SifException::conflict(
                'Group participant removal idempotency key '
                . 'belongs to another command'
            );
        }
    }
}
