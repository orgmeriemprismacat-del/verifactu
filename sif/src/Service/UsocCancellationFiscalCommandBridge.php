<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-013 bridge into the SAME UC-005 preview/confirm command used by the
 * authenticated rectification API, with separately configured fiscal roles.
 */
final class UsocCancellationFiscalCommandBridge
{
    public function __construct(
        private RectificationCommandService $commands,
        private InternalRectificationScopeResolver $scopes
    ) {
    }

    public function authorizedActor(
        string $actorId,
        array $roles,
        string $requestId,
        string $payerRole
    ): array {
        if (!in_array($payerRole, ['student', 'entity'], true)) {
            throw SifException::validation('Unknown USOC fiscal payer role');
        }
        return $this->scopes->resolve([
            'actor_id' => $actorId,
            'roles' => $roles,
            'request_id' => 'USOC|CANCEL|'
                . substr(hash('sha256', $requestId), 0, 32)
                . '|ROLE:' . strtoupper($payerRole) . '|UC005',
            'source_channel' => 'INTERNAL_API',
        ]);
    }

    public function preview(
        array $actor,
        string $invoiceUuid,
        array $approval,
        string $requestId,
        string $payerRole
    ): array {
        return $this->commands->preview(
            $actor,
            $invoiceUuid,
            $this->correction($approval),
            $this->classification($approval),
            ['correlation_id' => $this->correlation($requestId, $payerRole)]
        );
    }

    public function confirm(
        array $actor,
        string $invoiceUuid,
        array $approval,
        string $fingerprint,
        string $requestId,
        string $payerRole
    ): array {
        return $this->commands->confirm(
            $actor,
            $invoiceUuid,
            $this->correction($approval),
            $this->classification($approval),
            $fingerprint,
            [
                'correlation_id' => $this->correlation($requestId, $payerRole),
                'reject_previously_rectified_original' => true,
            ]
        );
    }

    private function correction(array $approval): array
    {
        if (!is_array($approval['input'] ?? null)) {
            throw SifException::conflict('USOC fiscal approval correction was not resolved');
        }
        return $approval['input'];
    }

    private function classification(array $approval): array
    {
        if (!is_array($approval['classification'] ?? null)) {
            throw SifException::conflict('USOC fiscal approval classification was not resolved');
        }
        return $approval['classification'];
    }

    private function correlation(string $requestId, string $role): string
    {
        return 'USOC|CANCEL|' . substr(hash('sha256', $requestId), 0, 32)
            . '|ROLE:' . strtoupper($role) . '|FISCAL';
    }
}
