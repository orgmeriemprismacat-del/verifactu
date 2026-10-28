<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Opt-in atomic journal + notification intent boundary for UC-090.
 * Caller MUST hold the SIF transaction and roll back on every exception.
 * Does not handle HTTP, authenticate payers or dispatch messages/money.
 */
final class LateDiscountNotificationCoordinator
{
    public function __construct(
        private LateDiscountChoiceJournal $choices,
        private LateDiscountCanonicalOutcomeJournal $outcomes,
        private LateDiscountNotificationOutbox $outbox
    ) {}

    public function openAndQueue(
        \PDO $db, string $caseId, string $sourceRef, string $payerKey
    ): array {
        $this->requireTransaction($db);
        $journal = $this->choices->openCase($db, $caseId, $sourceRef, $payerKey);
        if (($journal['case_id'] ?? null) !== $caseId
            || !in_array($journal['status'] ?? null,
                ['AWAITING_CHOICE', 'CHOICE_RECORDED_PENDING_SETTLEMENT'], true)) {
            throw new \DomainException('UC090 choice journal did not acknowledge opening.');
        }
        return $this->response($journal, $this->outbox->enqueue($db, $caseId, 'CHOICE_REQUESTED'));
    }

    public function chooseAndQueue(
        \PDO $db, string $caseId, string $requestId, string $actorId,
        string $payerKey, string $choice
    ): array {
        $this->requireTransaction($db);
        $journal = $this->choices->choose($db, $caseId, $requestId, $actorId, $payerKey, $choice);
        if (($journal['case_id'] ?? null) !== $caseId
            || ($journal['status'] ?? null) !== 'CHOICE_RECORDED_PENDING_SETTLEMENT'
            || ($journal['choice'] ?? null) !== $choice
            || ($journal['financial_effect_authorized'] ?? null) !== false) {
            throw new \DomainException('UC090 verified payer choice not acknowledged.');
        }
        return $this->response($journal, $this->outbox->enqueue($db, $caseId, 'CHOICE_RECORDED'));
    }

    public function recordCanonicalAndQueue(
        \PDO $db, string $caseId, string $settlementRequestId
    ): array {
        $this->requireTransaction($db);
        $journal = $this->outcomes->record($db, $caseId, $settlementRequestId);
        if (($journal['case_id'] ?? null) !== $caseId
            || ($journal['status'] ?? null) !== 'CANONICAL_EFFECTS_RECORDED'
            || ($journal['financial_effect_authorized'] ?? null) !== false) {
            throw new \DomainException('UC090 canonical terminal outcome not acknowledged.');
        }
        return $this->response($journal, $this->outbox->enqueue($db, $caseId, 'SETTLEMENT_VERIFIED'));
    }

    private function requireTransaction(\PDO $db): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 atomic outbox requires a caller-owned SIF transaction.');
        }
    }

    private function response(array $journal, array $notice): array
    {
        if (!isset($notice['event_key'], $notice['status'])) {
            // Keep the outbox state; never infer delivery from journal success.
            throw new \DomainException('UC090 notification intent not in queueable state.');
        }
        return [
            'journal' => $journal,
            'notification' => $notice,
            'notification_dispatched_by_this_call' => false,
            'financial_effect_authorized' => false,
        ];
    }
}
