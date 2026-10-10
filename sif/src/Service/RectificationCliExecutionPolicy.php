<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Emergency guard for legacy CLI rectification tools. This is NOT UC-074 approval.
 * Only non-production synthetic/manual development actions can pass this gate.
 */
final class RectificationCliExecutionPolicy
{
    private const NON_PRODUCTION = ['LOCAL', 'DEV', 'DEVELOPMENT', 'TEST', 'TESTING'];
    private const ACTIVE_RECTIFICATION_TYPES = ['R1', 'R3', 'R4'];

    public function assertAllowed(
        string $environment,
        array $input,
        bool $willIssue,
        bool $explicitDevelopmentOptIn
    ): void {
        $environment = strtoupper(trim($environment));
        if (!in_array($environment, self::NON_PRODUCTION, true)) {
            throw SifException::forbidden(
                'Legacy rectification CLI is disabled outside LOCAL/DEV/TEST: use UC-074/UC-005'
            );
        }

        if ($willIssue && !$explicitDevelopmentOptIn) {
            throw SifException::forbidden(
                'Legacy rectification CLI issue requires explicit development-only opt-in'
            );
        }

        $type = strtoupper(trim((string) ($input['type'] ?? '')));
        if (!in_array($type, self::ACTIVE_RECTIFICATION_TYPES, true)) {
            throw SifException::validation(
                'Legacy rectification CLI requires an explicit in-scope type R1/R3/R4'
            );
        }

        $mode = strtoupper(trim((string) ($input['mode'] ?? '')));
        if (!in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
            throw SifException::validation('Missing or invalid rectification mode');
        }

        $reason = trim((string) ($input['reason'] ?? ''));
        $reference = trim((string) ($input['reference'] ?? ''));
        if ($reason === '' || $reference === '') {
            throw SifException::validation(
                'Legacy rectification CLI requires reason and unique reference'
            );
        }

        if (!isset($input['amount']) || !is_numeric($input['amount'])) {
            throw SifException::validation('Legacy rectification CLI amount is missing or invalid');
        }
        if ($mode === 'SUBSTITUCIO' && (float) $input['amount'] <= 0.0) {
            throw SifException::validation(
                'Legacy rectification CLI substitution requires the corrected positive final amount, not a delta'
            );
        }

        foreach (['aeat_fields', 'aeat_header', 'aeat_desglose'] as $native) {
            if (array_key_exists($native, $input)) {
                throw SifException::validation('Native AEAT fields are not accepted by rectification CLI');
            }
        }
    }
}
