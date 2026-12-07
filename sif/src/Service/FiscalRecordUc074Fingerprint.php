<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Frozen business command, not an XML/hash-chain fingerprint.
 * Ignore server-owned actor and the reference to the approving event itself.
 */
final class FiscalRecordUc074Fingerprint
{
    public function calculate(string $recordType, array $input): string
    {
        $type = strtoupper(trim($recordType));
        if (!in_array($type, ['ANULACIO', 'SUBSANACIO'], true)) {
            throw SifException::validation('Unsupported UC-074 fiscal record type');
        }
        foreach ([
            'classification_event_uuid', 'created_by', 'user', 'usuari',
            'request_id', 'correlation_id', 'actor_type', 'actor_role',
        ] as $key) {
            unset($input[$key]);
        }
        return (new PayloadIdempotencyValidator())->calculateHash([
            'record_type' => $type,
            'approved_input' => $input,
        ]);
    }
}
