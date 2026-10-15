<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class UsocCourseChangePreviewService
{
    public function __construct(
        private UsocLifecyclePlanService $lifecycle,
        private UsocCourseChangeTargetResolver $targets,
        private UsocCourseChangeFundPlanService $funds
    ) {
    }

    public function preview(
        \PDO $db,
        int $idInsc,
        int $idpag,
        array $targetInput
    ): array {
        $plan = $this->lifecycle->plan(
            $db,
            $idInsc,
            $idpag,
            'course_change'
        );

        if (($plan['requires_usoc_orchestration'] ?? false) !== true) {
            throw SifException::conflict(
                'USOC course change preview requires an orchestrated financing case'
            );
        }

        $target = $this->targets->resolve($targetInput);
        $reviewReasons = $this->reviewReasons($plan);

        if ($reviewReasons !== []) {
            return [
                'ok' => true,
                'operation' => 'course_change',
                'id_insc' => $idInsc,
                'idpag' => $idpag,
                'lifecycle_plan' => $plan,
                'target' => $target,
                'fund_plan' => null,
                'can_execute' => false,
                'requires_review' => true,
                'review_reasons' => $reviewReasons,
                'execution_status' => 'REVIEW_REQUIRED',
                'invariants' => [
                    'preview_has_no_fiscal_effect' => true,
                    'preview_has_no_economic_effect' => true,
                    'target_prices_are_server_resolved' => true,
                    'never_cross_payer_funds' => true,
                ],
            ];
        }

        $fundPlan = $this->funds->plan($plan, $target);

        return [
            'ok' => true,
            'operation' => 'course_change',
            'id_insc' => $idInsc,
            'idpag' => $idpag,
            'lifecycle_plan' => $plan,
            'target' => $target,
            'fund_plan' => $fundPlan,
            'can_execute' => false,
            'requires_review' => false,
            'review_reasons' => [],
            'execution_status' => 'PREVIEW_ONLY_REQUIRES_PREPARATION',
            'invariants' => [
                'preview_has_no_fiscal_effect' => true,
                'preview_has_no_economic_effect' => true,
                'target_prices_are_server_resolved' => true,
                'never_cross_payer_funds' => true,
            ],
        ];
    }

    private function reviewReasons(array $plan): array
    {
        $reasons = [];
        foreach ((array) ($plan['actions'] ?? []) as $action) {
            if (!is_array($action)) {
                continue;
            }

            if (
                strtoupper(trim((string) ($action['invoice_action'] ?? ''))) !== 'REVIEW_REQUIRED'
                && strtoupper(trim((string) ($action['economic_action'] ?? ''))) !== 'REVIEW_REQUIRED'
            ) {
                continue;
            }

            $role = strtolower(trim((string) ($action['payer_role'] ?? 'unknown')));
            $reason = strtoupper(trim((string) ($action['reason'] ?? 'REVIEW_REQUIRED')));
            $reasons[] = $role . ':' . $reason;
        }

        return array_values(array_unique($reasons));
    }
}
