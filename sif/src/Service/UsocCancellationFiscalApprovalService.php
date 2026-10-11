<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;

final class UsocCancellationFiscalApprovalService
{
    private FiscalCorrectionDecisionResolver $resolver;

    public function __construct(?FiscalCorrectionDecisionResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard()
        );
    }

    public function correctionForPayer(
        string $requestId,
        string $actorId,
        string $role,
        array $decision
    ): array {
        if (!in_array($role, ['student', 'entity'], true)
            || ($decision['fiscal_action'] ?? '') !== 'RECTIFY'
        ) {
            throw SifException::validation('USOC fiscal correction must identify a rectifying payer');
        }
        return [
            'amount' => $decision['rectification_amount'],
            'reason' => $decision['rectification_reason'],
            'mode' => $decision['rectification_mode'],
            'concept' => 'Baixa USOC · ' . $role,
            'detail' => $decision['fiscal_reason'],
            'created_by' => $actorId,
            'reference' => 'USOC|CANCEL|' . substr(hash('sha256', $requestId), 0, 32)
                . '|ROLE:' . strtoupper($role) . '|RECT',
        ];
    }

    public function approve(
        \PDO $db,
        string $requestId,
        string $actorId,
        array $payerPlans,
        array $request
    ): array {
        $approved = [];
        $seen = [];
        foreach (['student', 'entity'] as $role) {
            $decision = $request[$role] ?? null;
            $plan = $payerPlans[$role] ?? null;
            if (!is_array($decision) || !is_array($plan)) {
                throw SifException::conflict('Missing USOC fiscal payer data');
            }
            if (($decision['fiscal_action'] ?? '') !== 'RECTIFY') {
                continue;
            }

            $invoiceUuid = trim((string) ($plan['invoice_uuid'] ?? ''));
            $eventUuid = strtolower(trim((string) ($decision['uc74_decision_event_uuid'] ?? '')));
            if ($invoiceUuid === '' || $eventUuid === '') {
                throw SifException::validation(
                    'USOC ' . $role . ' requires an approved UC-074 decision linked to its invoice'
                );
            }
            if (isset($seen[$eventUuid])) {
                throw SifException::conflict('USOC payers cannot share one UC-074 decision');
            }
            $seen[$eventUuid] = true;

            $input = $this->correctionForPayer($requestId, $actorId, $role, $decision);
            $classification = $this->resolver->resolve($db, $eventUuid, $invoiceUuid, $input);
            if (preg_match(
                '/^[a-f0-9]{64}$/D',
                (string) ($classification['source_fingerprint'] ?? '')
            ) !== 1) {
                throw SifException::conflict(
                    'USOC requires modern UC-074 approval with immutable fiscal source evidence'
                );
            }
            $input['type'] = $classification['invoice_type'];
            $approved[$role] = ['input' => $input, 'classification' => $classification];
        }

        return $approved;
    }
}
