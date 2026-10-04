<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Apply after idempotency lookup, both for read-only preview and creation. */
final class FiscalRecordTransitionValidator
{
    public function validate(array $invoice, array $previous, array $payload): void
    {
        $recordType = (string) $payload['record_type'];
        $rejectedCancellation = $recordType === 'ANULACIO'
            && $previous['TIPUS_REGISTRE'] === 'ANULACIO'
            && $previous['ESTAT_AEAT'] === 'REJECTED'
            && ($payload['cancellation_mode'] ?? '') === 'RECHAZO_PREVIO';

        if ($recordType === 'ANULACIO'
            && $previous['TIPUS_REGISTRE'] === 'ANULACIO'
            && !$rejectedCancellation
        ) {
            throw SifException::conflict('Invoice already has a cancellation record');
        }
        if ($recordType === 'SUBSANACIO' && $invoice['ESTAT_FACTURA'] === 'CANCELLED') {
            throw SifException::conflict('Cancelled invoices do not accept subsanation records');
        }

        if (!isset($payload['aeat_original'])) {
            return;
        }

        $previousAeatState = strtoupper((string) ($previous['ESTAT_AEAT'] ?? ''));
        $queueStatus = strtoupper((string) ($previous['QUEUE_STATUS'] ?? ''));
        $queueAttempts = $previous['QUEUE_ATTEMPTS'] ?? null;
        $subsanationKind = strtoupper((string) ($payload['subsanation_kind'] ?? ''));
        $cancellationMode = strtoupper((string) ($payload['cancellation_mode'] ?? ''));

        if (in_array($queueStatus, ['REVIEW', 'PROCESSING'], true)) {
            throw SifException::conflict(
                'Previous AEAT delivery is unresolved and must be reconciled before another fiscal record'
            );
        }

        if (in_array($subsanationKind, ['RECHAZO_PREVIO', 'SUBSANACION_RECHAZADA'], true)
            || $cancellationMode === 'RECHAZO_PREVIO'
        ) {
            if ($previousAeatState !== 'REJECTED') {
                throw SifException::conflict('Previous AEAT rejection is required for this operation');
            }
        }

        if ($subsanationKind === 'SUBSANACION'
            && !in_array($previousAeatState, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true)
        ) {
            throw SifException::conflict(
                'Ordinary subsanation requires a previously registered AEAT record'
            );
        }

        if ($subsanationKind === 'SIN_REGISTRO_PREVIO'
            || $cancellationMode === 'SIN_REGISTRO_PREVIO'
        ) {
            if ($previousAeatState !== 'PENDING'
                || $queueStatus !== 'PENDING'
                || $queueAttempts !== 0
            ) {
                throw SifException::conflict(
                    'Without-previous-record mode requires an AEAT record that has never been attempted'
                );
            }
        }
    }
}
