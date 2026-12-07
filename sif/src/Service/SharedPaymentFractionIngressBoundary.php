<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-088: do not silently drop a buyer's per-recipient payment selection.
 *
 * The current PACK/GRUP intent writers still stage the COMPLETE obligation
 * under one historical commercial fiscal PAYER. Until a locked per-line fiscal
 * scope, intent and atomic settlement are wired, any explicit selection of
 * some enrollments/recipient for the NEXT payment must be rejected BEFORE
 * creating a bank order. A whole-PACK/GRUP confirmation stays compatible.
 *
 * This is an input boundary only: it does not authorize any fiscal recipient,
 * validate amounts, reserve DS_ORDER or create a CHARGE.
 */
final class SharedPaymentFractionIngressBoundary
{
    private const UNSUPPORTED = [
        'selected_inscription_ids',
        'selected_line_uuids',
        'line_allocations',
        'selected_payment_scope',
        'confirmed_payment_scope',
        'payment_scope',
        'recipient_payment_scope',
        'confirmed_recipient_payment_scope',
        'payment_recipient_key',
        'receipt_recipient_key',
        'fraction_recipient_key',
        'payment_inscription_ids',
        'fraction_inscription_ids',
        'fiscal_payment_recipient',
        // A partial/multiple fiscal recipient map is also a selected scope.
        // Even when hidden in unrelated metadata, the ordinary GRUP/PACK
        // writer may not silently drop it and charge the full operation.
        // UC088_V1 has its own separate recipient-scoped command.
        'uc088_scope',
        'recipient_scoped_protocol',
        'confirmed_pack_recipients',
        'confirmed_group_recipients',
        'confirmed_recipients',
        'confirmed_fiscal_recipients',
        'group_recipients',
        'pack_recipients',
        'billing_recipients',
        'recipient_partitions',
        'recipient_map',
        'fiscal_recipients',
        'billing_by_inscription',
        'recipient_by_inscription',
        'recipient_key',
    ];

    public static function assertNoIgnoredSelection(array $input): void
    {
        // Guard the entire trusted internal-API command, not just the form.
        // This also catches a selector hidden in a nested billing confirmation
        // or a frozen enrollment without granting authority to browser fields.
        self::inspect($input, 0, 0);
    }

    private static function inspect(array $node, int $depth, int $visited): int
    {
        if ($depth > 20 || $visited > 100000) {
            throw SifException::validation('UC-088 payment selection exceeds the bounded input structure');
        }
        foreach ($node as $key => $value) {
            ++$visited;
            if ($visited > 100000) {
                throw SifException::validation('UC-088 payment selection exceeds the bounded input structure');
            }
            if (is_string($key) && in_array($key, self::UNSUPPORTED, true)) {
                // Presence is material even for null/empty, never normalize
                // an unsupported buyer selection away as ordinary metadata.
                throw SifException::conflict(
                    'UC-088 selected fiscal payment fractions require verified per-recipient SIF settlement'
                );
            }
            if (is_array($value)) {
                $visited = self::inspect($value, $depth + 1, $visited);
            }
        }
        return $visited;
    }
}
