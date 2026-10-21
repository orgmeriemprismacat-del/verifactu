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

        // The DB terminal STATUS is independent from the persisted response
        // JSON and the two optional projection columns. Compare every field
        // available, even on older rows where the JSON lacks estado_registro.
        $expectedLineState = match ($terminalStatus) {
            'ACCEPTED' => 'Correcto',
            'ACCEPTED_WITH_ERRORS' => 'AceptadoConErrores',
            'REJECTED' => 'Incorrecto',
        };

        if (array_key_exists('estado_registro', $response)) {
            if (!is_string($response['estado_registro'])
                || !hash_equals($expectedLineState, $response['estado_registro'])
            ) {
                throw SifException::conflict('AEAT terminal result conflicts with the recorded line state');
            }
        }

        $responseCode = $attempt['RESPONSE_CODE'] ?? null;
        if ($responseCode !== null
            && (!is_string($responseCode)
                || !hash_equals($expectedLineState, $responseCode))
        ) {
            throw SifException::conflict('AEAT terminal response code conflicts with the terminal status');
        }

        // The parser records these two independent review projections.
        // A terminal REJECTED / ACCEPTED_WITH_ERRORS result or AEAT duplicate
        // cannot simultaneously claim that no review is required. However a
        // Correcto response may still require review for a local transport
        // warning such as FLOW_WAIT_PERSIST_FAILED; do not reject that case.
        // Historic attempts without these optional fields remain readable.
        $duplicatePresent = array_key_exists('duplicate', $response);
        $reviewPresent = array_key_exists('requires_review', $response);
        if (($duplicatePresent && !is_bool($response['duplicate']))
            || ($reviewPresent && !is_bool($response['requires_review']))
        ) {
            throw SifException::conflict('AEAT terminal review flags are malformed');
        }
        $mustReview = $terminalStatus !== 'ACCEPTED'
            || ($duplicatePresent && $response['duplicate'] === true);
        if ($mustReview && $reviewPresent && $response['requires_review'] !== true) {
            throw SifException::conflict('AEAT terminal review flag contradicts persisted remote outcome');
        }

        $responseCsv = $attempt['RESPONSE_CSV'] ?? null;
        if ($responseCsv !== null
            && (!is_string($response['csv'] ?? null)
                || !hash_equals((string) $responseCsv, $response['csv']))) {
            throw SifException::conflict('AEAT terminal CSV conflicts with the persisted response');
        }
    }
}
