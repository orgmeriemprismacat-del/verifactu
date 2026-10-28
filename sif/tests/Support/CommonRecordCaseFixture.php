<?php
declare(strict_types=1);

/** Shared test fixture only: real services + SQLite memory, no hosting or MySQL. */
require_once __DIR__ . '/Fixtures.php';
require_once __DIR__ . '/SubsanationDatabase.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{FiscalCorrectionCaseRuntime, InternalFiscalCorrectionScopeResolver};
use Prisma\Sif\Tests\Support\SubsanationDatabase;

function commonRecordFixture(string $state = 'ACCEPTED'): object
{
    $db = new SubsanationDatabase($state);
    // SQLite json_extract returns scalar strings already unquoted.
    $db->sqliteCreateFunction('JSON_UNQUOTE', static fn (mixed $value): mixed => $value);
    $actor = (new InternalFiscalCorrectionScopeResolver(['SYNTHETIC_STAFF']))->resolve([
        'actor_id' => 'common-record-synthetic-staff', 'roles' => ['SYNTHETIC_STAFF'],
        'request_id' => '10000000-0000-4000-8000-000000000001',
    ]);
    $config = ['env' => 'test', 'fiscal_correction' => ['enabled' => true,
        'workflow_enabled' => true, 'policy_version' => 'SYNTHETIC-COMMON-RECORD-V1',
        'write_roles' => ['SYNTHETIC_STAFF'], 'workflow_record_write_roles' => ['SYNTHETIC_STAFF']],
        'fiscal_record_correction' => ['approval_enabled' => true, 'execution_enabled' => true,
            'approval_roles' => ['SYNTHETIC_STAFF'], 'execution_roles' => ['SYNTHETIC_STAFF'],
            'allowed_record_types' => ['ANULACIO', 'SUBSANACIO'],
            'anulacio_reason_codes' => ['IMPROPER_REGISTRATION'],
            'subsanacio_reason_codes' => ['REGISTRATION_REPAIR']]];
    $core = FiscalCorrectionCaseRuntime::make($db, $config);
    return (object) compact('db', 'actor', 'config', 'core');
}
function commonRecordRequest(object $f, string $type = 'ANULACIO'): array
{
    return ['action' => 'propose_case', 'operation_request_id' => '20000000-0000-4000-8000-000000000001',
        'uuid_factura' => $f->db->uuid,
        'cause' => $type === 'ANULACIO' ? 'REGISTRATION_CANCELLATION' : 'REGISTRATION_SUBSANATION',
        'source_type' => 'INVOICE_REVIEW', 'source_id' => $f->db->uuid,
        'business_facts' => 'Synthetic documented registration review; no real customer data.',
        'legal_basis' => 'Synthetic test evidence only; this is not fiscal approval.',
        'details' => $type === 'ANULACIO'
            ? ['detail' => 'Synthetic improper fiscal registration.']
            : ['correction_summary' => 'Regenerate from the exact immutable issued invoice.']];
}
function commonRecordConfirm(object $f, array $proposed): array
{
    return $f->core->handle($f->actor, ['action' => 'confirm_case', 'case_uuid' => $proposed['case_uuid'],
        'proposal_fingerprint' => $proposed['proposal_fingerprint'], 'confirmed' => true]);
}
function commonRecordAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function commonRecordReject(callable $work, int $status): void
{
    try { $work(); }
    catch (SifException $e) {
        commonRecordAssert($e->getCode() === $status, "Expected $status, got {$e->getCode()}: {$e->getMessage()}");
        return;
    }
    throw new RuntimeException('Expected rejection');
}
