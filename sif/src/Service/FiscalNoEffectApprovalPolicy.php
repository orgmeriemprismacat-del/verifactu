<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail-closed business boundary for explicit non-fiscal UC-074 decisions.
 * A human statement alone is never a licence to change an issued invoice.
 */
final class FiscalNoEffectApprovalPolicy
{
    private array $reasons;
    private array $operations;
    private string $version;

    public function __construct(string $version, array $reasonCodes, array $operationTypes)
    {
        $this->version = trim($version);
        $this->reasons = $this->normalizeAllowlist($reasonCodes);
        $this->operations = $this->normalizeAllowlist($operationTypes);
    }

    public function classify(array $input): array
    {
        if ($this->version === '' || strlen($this->version) > 40
            || $this->reasons === [] || $this->operations === []
        ) {
            throw SifException::unavailable('UC-074 NO_FISCAL_EFFECT policy is not configured');
        }

        $expected = [
            'reason_code', 'source_operation_type', 'source_operation_id',
            'approval_evidence',
        ];
        $this->assertKeys($input, $expected);
        $reason = $this->code($input['reason_code'] ?? null, 'reason_code', 80);
        $operation = $this->code($input['source_operation_type'] ?? null, 'source_operation_type', 80);
        $sourceId = $input['source_operation_id'] ?? null;
        if (!is_string($sourceId) || preg_match('/^[A-Za-z0-9._:|-]{1,120}$/D', $sourceId) !== 1) {
            throw SifException::validation('Invalid UC-074 source_operation_id');
        }
        if (!isset($this->reasons[$reason]) || !isset($this->operations[$operation])) {
            throw SifException::forbidden('UC-074 no-effect reason or source operation is not authorized');
        }

        $evidence = $input['approval_evidence'] ?? null;
        if (!is_array($evidence)) {
            throw SifException::validation('UC-074 no-effect approval_evidence is required');
        }
        $this->assertKeys($evidence, ['legal_basis', 'business_facts', 'no_fiscal_change_confirmed']);
        $basis = $evidence['legal_basis'] ?? null;
        $facts = $evidence['business_facts'] ?? null;
        if (!is_string($basis) || !is_string($facts)
            || mb_strlen(trim($basis), 'UTF-8') < 12
            || mb_strlen(trim($basis), 'UTF-8') > 2000
            || mb_strlen(trim($facts), 'UTF-8') < 12
            || mb_strlen(trim($facts), 'UTF-8') > 4000
            || ($evidence['no_fiscal_change_confirmed'] ?? null) !== true
        ) {
            throw SifException::validation('UC-074 requires explicit non-fiscal justification and confirmation');
        }

        return [
            'classification' => [
                'decision' => 'NO_FISCAL_EFFECT',
                'source_uc' => 'UC-74',
                'reason_code' => $reason,
                'policy_version' => $this->version,
                'source_operation_type' => $operation,
                'source_operation_id' => $sourceId,
            ],
            'approval_evidence' => [
                'legal_basis' => trim($basis),
                'business_facts' => trim($facts),
                'no_fiscal_change_confirmed' => true,
            ],
        ];
    }

    private function code(mixed $value, string $name, int $limit): string
    {
        if (!is_string($value)) {
            throw SifException::validation('Invalid UC-074 ' . $name);
        }
        $code = strtoupper(trim($value));
        if ($code === '' || strlen($code) > $limit
            || preg_match('/^[A-Z0-9_.:-]+$/D', $code) !== 1
        ) {
            throw SifException::validation('Invalid UC-074 ' . $name);
        }
        return $code;
    }

    private function normalizeAllowlist(array $values): array
    {
        $normalized = [];
        foreach ($values as $v) {
            $code = $this->code($v, 'allowlist', 80);
            $normalized[$code] = true;
        }
        return $normalized;
    }

    private function assertKeys(array $payload, array $allowed): void
    {
        $unknown = array_diff(array_keys($payload), $allowed);
        if ($unknown !== []) {
            throw SifException::validation('Unsupported UC-074 no-effect field: ' . (string) reset($unknown));
        }
    }
}
