<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordUc074ApiRequest;
use Prisma\Sif\Service\InternalFiscalRecordExecutionScopeResolver;

$check = new FiscalRecordUc074ApiRequest();
$uuid = 'b7f4db7f-1a1e-4977-b162-969de21a06d5';
$event = '7bbdfe22-4e6d-4aa2-97fb-115451c7a001';
$input = [
    'reason' => 'FACTURA_EMESA_PER_ERROR',
    'reference' => 'UC074-RECORD-COMMAND-1',
];
$approval = [
    'action' => 'approve_record',
    'uuid_factura' => $uuid,
    'record_type' => 'ANULACIO',
    'input' => $input,
    'approval_request_id' => 'uc074-record-command-1',
    'approval_evidence' => [
        'legal_basis' => 'This registration was issued by mistake',
        'business_facts' => 'The human operator verified the original record',
    ],
];
$execute = [
    'action' => 'execute_record',
    'uuid_factura' => $uuid,
    'record_type' => 'ANULACIO',
    'input' => $input,
    'classification_event_uuid' => $event,
];
$tests = [];
$tests['approve_record accepted with normalized mode'] = static function () use ($check, $approval): void {
    $parsed = $check->parse($approval);
    if ($parsed['input']['cancellation_mode'] !== 'NORMAL') {
        throw new \RuntimeException('Missing canonical NORMAL mode');
    }
};
$tests['execute_record keeps UUID binding'] = static function () use ($check, $execute, $event): void {
    if ($check->parse($execute)['classification_event_uuid'] !== $event) {
        throw new \RuntimeException('Incorrect approval identity');
    }
};
$reject = static function (array $payload, int $status) use ($check): void {
    try {
        $check->parse($payload);
    } catch (SifException $e) {
        if ($e->getCode() === $status) {
            return;
        }
        throw new \RuntimeException('Expected ' . $status . ', received ' . $e->getCode());
    }
    throw new \RuntimeException('Payload was accepted unexpectedly');
};
$tests['unknown action denied'] = static fn () => $reject(array_replace($approval, ['action' => 'delete']), 422);
$tests['native AEAT field denied'] = static fn () => $reject(array_replace($approval, ['input' => $input + ['aeat' => []]]), 422);
$tests['native corrected fields denied'] = static fn () => $reject(array_replace($approval, ['input' => $input + ['corrected_fields' => []]]), 422);
$tests['subsanation without mode and source preview denied'] = static fn () => $reject(array_replace($approval, ['record_type' => 'SUBSANACIO']), 422);
$tests['unknown root field denied'] = static fn () => $reject($approval + ['fiscal_effect' => 'NONE'], 422);
$tests['unknown cancellation mode denied'] = static fn () => $reject(array_replace($approval, ['input' => array_replace($input, ['cancellation_mode' => 'INVALID'])]), 422);
$tests['approval cannot bring execution event'] = static fn () => $reject($approval + ['classification_event_uuid' => $event], 422);
$tests['execution cannot bring approval evidence'] = static fn () => $reject($execute + ['approval_evidence' => $approval['approval_evidence']], 422);
$tests['execution must reference approved event'] = static fn () => $reject(array_replace($execute, ['classification_event_uuid' => 'not-uuid']), 422);
$tests['invalid invoice UUID denied'] = static fn () => $reject(array_replace($approval, ['uuid_factura' => '123']), 422);
$tests['executing roles must be configured'] = static function (): void {
    try {
        new InternalFiscalRecordExecutionScopeResolver([]);
        throw new \RuntimeException('Empty role configuration was accepted');
    } catch (SifException $e) {
        if ($e->getCode() !== 503) {
            throw $e;
        }
    }
};
$tests['execution and approval roles stay separate'] = static function (): void {
    $resolver = new InternalFiscalRecordExecutionScopeResolver(['FACTURACIO']);
    $actor = $resolver->resolve([
        'actor_id' => 'operator',
        'roles' => ['facturacio'],
        'request_id' => 'transport-hmac-request',
    ]);
    if (($actor['fiscal_record_execution_scope'] ?? null) !== true
        || isset($actor['fiscal_correction_scope']['approve_record_correction'])
    ) {
        throw new \RuntimeException('Scope escalation detected');
    }
};
$tests['forged execution role denied'] = static function (): void {
    $resolver = new InternalFiscalRecordExecutionScopeResolver(['FACTURACIO']);
    try {
        $resolver->resolve([
            'actor_id' => 'operator',
            'roles' => ['CONSULTA'],
            'request_id' => 'transport-hmac-request',
            'fiscal_record_execution_scope' => true,
        ]);
    } catch (SifException $e) {
        if ($e->getCode() === 403) {
            return;
        }
    }
    throw new \RuntimeException('Forged scope was accepted');
};

$pass = 0;
$fail = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo '[PASS] ' . $name . "\n";
        ++$pass;
    } catch (\Throwable $error) {
        echo '[FAIL] ' . $name . ': ' . $error->getMessage() . "\n";
        ++$fail;
    }
}
echo "UC-074 fiscal record signed API: {$pass} PASS / {$fail} FAIL\n";
exit($pass === count($tests) && $fail === 0 ? 0 : 1);
