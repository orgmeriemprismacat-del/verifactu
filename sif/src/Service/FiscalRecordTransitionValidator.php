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
        $cancellationMode = strtoupper((string) ($payload['cancellation_mode'] ?? ''));

        if (in_array($queueStatus, ['REVIEW', 'PROCESSING'], true)) {
            throw SifException::conflict(
                'Previous AEAT delivery is unresolved and must be reconciled before another fiscal record'
            );
        }

        // A known rejection must be declared in the new cancellation, including
        // when the caller omitted the mode and the builder defaulted to NORMAL.
        // Policy: decisio-rectificatives-subsanacions-anullacions-recuperacio,
        // sections 5-6. This does not classify the business reason for UC-074.
        if ($recordType === 'ANULACIO'
            && $previousAeatState === 'REJECTED'
            && $cancellationMode !== 'RECHAZO_PREVIO'
        ) {
            throw SifException::conflict('Cancellation after AEAT rejection must declare RECHAZO_PREVIO');
        }

        if ($recordType === 'SUBSANACIO') {
            $this->subsanation($previous, $payload);
            return;
        }

        if ($cancellationMode === 'RECHAZO_PREVIO') {
            if ($previousAeatState !== 'REJECTED') {
                throw SifException::conflict('Previous AEAT rejection is required for this operation');
            }
        }

        if ($cancellationMode === 'SIN_REGISTRO_PREVIO') {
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

    private function subsanation(array $previous, array $payload): void
    {
        $state = $payload['subsanation_state'] ?? null;
        $proof = is_array($state) ? ($state['latest_terminal'] ?? null) : null;
        $status = $previous['ESTAT_AEAT'] ?? null;
        $type = $previous['TIPUS_REGISTRE'] ?? null;
        $attempts = $previous['QUEUE_ATTEMPTS'] ?? null;
        if (!is_array($state) || !is_array($proof)
            || ($state['protocol_version'] ?? null) !== FiscalSubsanationAeatState::PROTOCOL_VERSION
            || !is_string($state['remote_presence'] ?? null)
            || !is_string($state['history_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $state['history_sha256']) !== 1
            || !is_string($status) || !is_string($type)
            || !is_int($attempts) || $attempts < 1
            || ($proof['status'] ?? null) !== $status || ($proof['record_type'] ?? null) !== $type
            || ($proof['queue_status'] ?? null) !== ($previous['QUEUE_STATUS'] ?? null)
            || ($proof['queue_status'] ?? null) !== ($status === 'REJECTED' ? 'DEAD_LETTER' : 'SENT')
            || ($proof['queue_attempts'] ?? null) !== $attempts || ($proof['attempt_no'] ?? null) !== $attempts
            || ($proof['duplicate'] ?? null) !== false
            || !is_int($proof['record_id'] ?? null) || $proof['record_id'] < 1
            || (string) $proof['record_id'] !== (string) ($previous['ID'] ?? '')
            || !is_int($proof['fiscal_order'] ?? null) || $proof['fiscal_order'] < 1
            || (string) $proof['fiscal_order'] !== (string) ($previous['FISCAL_ORDER'] ?? '')
            || !is_string($proof['record_hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $proof['record_hash']) !== 1
            || $proof['record_hash'] !== ($previous['HASH_FACT'] ?? null)) {
            throw SifException::conflict('Subsanation requires the current server-owned terminal AEAT proof');
        }
        $allowed = FiscalSubsanationAeatState::allowedKinds($status, $type, $state['remote_presence']);
        if (($state['allowed_kinds'] ?? null) !== $allowed
            || ($state['recommended_kind'] ?? null) !== $allowed[0]
            || !in_array($payload['subsanation_kind'] ?? null, $allowed, true)) {
            throw SifException::conflict('Subsanation mode does not match the proved remote registration state');
        }
    }
}
