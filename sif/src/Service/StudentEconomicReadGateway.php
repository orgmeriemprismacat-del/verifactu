<?php

namespace Prisma\Sif\Service;

final class StudentEconomicReadGateway
{
    public function __construct(
        private InternalStudentEconomicScopeResolver $scopeResolver,
        private StudentEconomicReadService $service,
        private string $environment
    ) {
    }

    public function view(
        array $authenticatedActor,
        int $anchorEnrollmentId,
        ?string $correlationId = null,
        bool $documentsOnly = false
    ): array {
        $actor = $documentsOnly ? $this->scopeResolver->resolveFull($authenticatedActor) : $this->scopeResolver->resolve($authenticatedActor);
        $requestId = strtolower(trim((string) ($actor['request_id'] ?? '')));
        $correlationId = trim((string) $correlationId);
        if ($correlationId === '') {
            $correlationId = $requestId;
        }

        $method=$documentsOnly?'viewDocuments':'view';
        return $this->service->{$method}(
            $actor,
            $anchorEnrollmentId,
            [
                'request_id' => $requestId,
                'correlation_id' => $correlationId,
                'source_environment' => $this->auditEnvironment($this->environment),
                'source_channel' => 'INTRANET',
                'actor_type' => 'HUMAN',
            ]
        );
    }

    private function auditEnvironment(string $environment): string
    {
        return match (strtolower(trim($environment))) {
            'production', 'prod' => 'PRODUCTION',
            'preproduction', 'pre', 'staging' => 'PREPRODUCTION',
            'test', 'testing' => 'TEST',
            'migration' => 'MIGRATION',
            default => 'DEVELOPMENT',
        };
    }
}
