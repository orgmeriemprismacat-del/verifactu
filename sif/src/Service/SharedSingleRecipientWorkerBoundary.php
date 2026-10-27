<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail closed while the shared PACK/GRUP worker supports a single fiscal
 * recipient. A map of recipients is not permission to collapse their invoices
 * onto the one confirmed_billing field. DEC-UC088 instead requires
 * different recipients to have independent bank CHARGEs/UUID_PAYMENT.
 * This one-recipient worker must not interpret a new selected scope.
 *
 * This guard does not infer fiscal recipients from student or payer identity.
 */
final class SharedSingleRecipientWorkerBoundary
{
    public static function assertSupported(array $snapshot, string $sourceType): void
    {
        if (!in_array($sourceType, ['PACK', 'GRUP'], true)) {
            throw SifException::validation('Unsupported shared receipt source');
        }

        // A frozen legacy snapshot must not hide UC088_V1 or fiscal selection
        // maps inside arbitrary nested metadata after the PAY ingress gate.
        // The separate recipient-scoped worker has its own protocol boundary.
        SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($snapshot);

        foreach ([
            'uc088_scope', 'recipient_scoped_protocol',
            'confirmed_pack_recipients',
            'confirmed_group_recipients',
            'confirmed_recipients',
            'confirmed_fiscal_recipients',
            'billing_recipients',
            'recipient_partitions',
            'recipient_map',
            'recipient_payment_scope', 'confirmed_recipient_payment_scope',
            'selected_inscription_ids', 'recipient_key', 'fiscal_recipients',
            'billing_by_inscription', 'recipient_by_inscription', 'recipients',
        ] as $key) {
            if (array_key_exists($key, $snapshot)) {
                self::unsupported();
            }
        }

        $scopeKey = $sourceType === 'PACK' ? 'confirmed_pack_scope' : 'confirmed_group_scope';
        $scope = $snapshot[$scopeKey] ?? null;
        if (is_array($scope)) {
            foreach ([
                'recipients', 'billing_recipients', 'recipient_partitions', 'recipient_map',
                'confirmed_pack_recipients', 'confirmed_group_recipients',
                'confirmed_fiscal_recipients',
                'recipient_payment_scope', 'confirmed_recipient_payment_scope',
                'selected_inscription_ids', 'recipient_key', 'fiscal_recipients',
                'billing_by_inscription', 'recipient_by_inscription',
            ] as $key) {
                if (array_key_exists($key, $scope)) {
                    self::unsupported();
                }
            }
        }

        if (array_key_exists('items', $snapshot)) {
            if (!is_array($snapshot['items'])) {
                throw SifException::validation('Invalid frozen shared receipt items');
            }
            // An item-level fiscal selection belongs to a newer separate
            // payment executor; do not infer it in this one-CHARGE worker.
            $itemFiscalFields = [
                'billing_recipient', 'fiscal_recipient', 'recipient_key',
                'recipient_payment_scope', 'confirmed_recipient_payment_scope',
                'selected_inscription_ids', 'recipient_map', 'recipient_partitions',
                'billing_recipients', 'fiscal_recipients', 'billing_by_inscription',
                'recipient_by_inscription', 'recipient',
            ];
            foreach ($snapshot['items'] as $item) {
                if (!is_array($item)) {
                    throw SifException::validation('Invalid frozen shared receipt item');
                }
                foreach ($itemFiscalFields as $key) {
                    if (array_key_exists($key, $item)) {
                        self::unsupported();
                    }
                }
                // WEB/PAY item snapshots wrap each learner in 'inscription'.
                // An explicit different fiscal recipient there cannot be
                // collapsed to one confirmed_billing either.
                $inscription = $item['inscription'] ?? null;
                // Explicit null is malformed; absent historical wrapper stays valid.
                if (array_key_exists('inscription', $item)) {
                    if (!is_array($inscription)) {
                        throw SifException::validation('Invalid frozen shared inscription');
                    }
                    foreach ($itemFiscalFields as $key) {
                        if (array_key_exists($key, $inscription)) {
                            self::unsupported();
                        }
                    }
                }
            }
        }
    }

    private static function unsupported(): never
    {
        throw SifException::conflict(
            'Different fiscal recipients require separate reconciled bank CHARGEs (DEC-UC088)'
        );
    }
}
