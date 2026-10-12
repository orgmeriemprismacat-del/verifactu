<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure bank-outcome fence; the caller must lock authorization, intent and
 * bank rows in SIF before calling it.
 */
final class WithdrawnDebtLinkCancellationPolicy
{
    public static function assertRevocable(
        array $auth, ?array $intent, bool $hasNotification, bool $hasPayment
    ): void {
        $state = (string) ($auth['STATE'] ?? '');
        $uuidIntent = trim((string) ($auth['UUID_INTENT'] ?? ''));
        $order = trim((string) ($auth['DS_ORDER'] ?? ''));
        if ($hasNotification || $hasPayment) {
            throw SifException::conflict(
                'The bank may have processed this order; reconciliation is required'
            );
        }
        if ($state === 'LINK_ISSUED') {
            if ($intent !== null || $uuidIntent !== '' || $order !== '') {
                throw SifException::conflict(
                    'Published link already has an inconsistent bank order'
                );
            }
            return;
        }
        if ($state !== 'REDSYS_PENDING'
            || $uuidIntent === '' || $order === ''
            || !is_array($intent)
            || (string) ($intent['UUID_INTENT'] ?? '') !== $uuidIntent
            || (string) ($intent['DS_ORDER'] ?? '') !== $order
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'WITHDRAWN_COURSE_DEBT'
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) ($auth['UUID_AUTH'] ?? '')
            || (int) ($intent['IDPAG'] ?? 0) !== (int) ($auth['IDPAG'] ?? 0)
            || (string) ($intent['STATUS'] ?? '') !== 'PENDING'
        ) {
            throw SifException::conflict(
                'This new link has already been processed or its bank intent changed'
            );
        }
    }
}
