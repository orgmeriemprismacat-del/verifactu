<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{SifAuditEventRepository, FiscalQueueTerminalResolutionRepository};

final class FiscalSubsanationExecutionAudit implements FiscalRecordExecutionObserver
{
    public function __construct(private array $actor, private string $environment) {}

    public function recorded(\PDO $db, array $result, string $approvalUuid): void
    {
        if (!$db->inTransaction() || ($this->actor['fiscal_record_execution_scope'] ?? false) !== true) {
            throw SifException::forbidden('Subsanation execution audit requires an authorized transaction');
        }
        $executionUuid = (new SifAuditEventRepository())->append($db, [
            'request_id' => $this->actor['request_id'],
            'correlation_id' => $this->actor['request_id'],
            'causation_id' => $approvalUuid,
            'action' => 'FISCAL_SUBSANATION_EXECUTED', 'result' => 'SUCCEEDED',
            'resource_type' => 'FACTURA', 'resource_id' => $result['uuid_factura'],
            'source_environment' => $this->environment, 'source_channel' => 'INTERNAL_API',
            'actor_type' => 'HUMAN', 'actor_id' => $this->actor['actor_id'],
            'actor_role' => $this->actor['fiscal_record_execution_role'],
            'changeset' => ['classification_event_uuid' => $approvalUuid, 'fiscal_record' => $result],
        ]);
        (new FiscalQueueTerminalResolutionRepository())->record(
            $db, $result, $approvalUuid, $executionUuid, $this->actor, $this->environment
        );
    }
}
