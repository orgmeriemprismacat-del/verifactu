<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail closed when a persisted AEAT line result contradicts its terminal ledger status.
 *
 * Historic attempts without estado_registro remain readable/reconcilable by the
 * existing anchored-result contract; the missing field is not retroactively forged.
 */
final class AeatTerminalResponseConsistency
{
    public static function assertConsistent(array $attempt, array $response): void
    {
        $terminalStatus = strtoupper(trim((string) ($attempt['STATUS'] ?? '')));
        if (!in_array($terminalStatus, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)) {
            throw SifException::conflict('AEAT terminal attempt status is not valid for reconciliation');
        }

        if (!array_key_exists('estado_registro', $response)) {
            // A legacy persisted response can lack this optional line field.
            // Preserve existing gates for it; never invent an AEAT acceptance.
            return;
        }

        $lineState = $response['estado_registro'];
        $mappedStatus = is_string($lineState) ? match ($lineState) {
            'Correcto' => 'ACCEPTED',
            'AceptadoConErrores' => 'ACCEPTED_WITH_ERRORS',
            'Incorrecto' => 'REJECTED',
            default => null,
        } : null;
        if ($mappedStatus === null || !hash_equals($terminalStatus, $mappedStatus)) {
            throw SifException::conflict('AEAT terminal result conflicts with the recorded line state');
        }

        $responseCode = $attempt['RESPONSE_CODE'] ?? null;
        if ($responseCode !== null && !hash_equals((string) $responseCode, $lineState)) {
            throw SifException::conflict('AEAT terminal response code conflicts with the recorded line state');
        }

        $responseCsv = $attempt['RESPONSE_CSV'] ?? null;
        if ($responseCsv !== null
            && (!is_string($response['csv'] ?? null)
                || !hash_equals((string) $responseCsv, $response['csv']))) {
            throw SifException::conflict('AEAT terminal CSV conflicts with the persisted response');
        }
    }
}
