<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail closed while the shared PACK/GRUP worker supports a single fiscal
 * recipient. A map of recipients is not permission to collapse their invoices
 * onto the one confirmed_billing field. The future N-F1/one-CHARGE executor
 * must use its own fully verified, atomic route instead.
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

        // A preexisting immutable intent may predate today's ingress guard.
        // An explicit per-payment selection cannot be silently treated as
        // a full commercial obligation by the one-receiver worker.
        SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($snapshot);

        foreach ([
            'confirmed_pack_recipients',
            'confirmed_group_recipients',
            'confirmed_recipients',
            'confirmed_fiscal_recipients',
            'billing_recipients',
            'recipient_partitions',
            'recipient_map',
        ] as $key) {
            if (array_key_exists($key, $snapshot)) {
                self::unsupported();
            }
        }

        $scopeKey = $sourceType === 'PACK' ? 'confirmed_pack_scope' : 'confirmed_group_scope';
        $scope = $snapshot[$scopeKey] ?? null;
        if (is_array($scope)) {
            // Keep GRUP's historical billing shape unchanged. PACK
            // must reject extra maps hidden within confirmed_pack_scope.
            $scopeFields = [
                'recipients', 'billing_recipients', 'recipient_partitions', 'recipient_map',
                'confirmed_pack_recipients', 'confirmed_group_recipients',
                'confirmed_fiscal_recipients',
            ];
            if ($sourceType === 'PACK') {
                $scopeFields = array_merge($scopeFields, [
                    'fiscal_recipients', 'billing_by_inscription',
                    'recipient_by_inscription', 'recipient_key',
                ]);
            }
            foreach ($scopeFields as $key) {
                if (array_key_exists($key, $scope)) {
                    self::unsupported();
                }
            }
        }

        // Historical PACK intents may predate the hardened PAY ingress.
        // Reject the same fiscal selector fields here before issuing one F1.
        $itemFiscalFields = ['billing_recipient', 'fiscal_recipient', 'recipient_key'];
        if ($sourceType === 'PACK') {
            foreach ([
                'recipients', 'fiscal_recipients', 'billing_by_inscription',
                'recipient_by_inscription',
            ] as $key) {
                if (array_key_exists($key, $snapshot)) {
                    self::unsupported();
                }
            }
            $itemFiscalFields = array_merge($itemFiscalFields, [
                'billing', 'recipient', 'recipients',
                'fiscal_recipients', 'billing_recipients',
                'billing_by_inscription', 'recipient_by_inscription',
                'recipient_map', 'recipient_partitions',
            ]);
        }

        // Present-but-null item lists are malformed. Omission remains
        // supported for historical snapshots without a member list.
        if (array_key_exists('items', $snapshot)) {
            if (!is_array($snapshot['items'])) {
                throw SifException::validation('Invalid frozen shared receipt items');
            }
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
                // An omitted wrapper is a valid historical shape, while an
                // explicit null wrapper must fail closed before settlement.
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
            'Multi-recipient frozen fiscal scope requires an audited N-invoice/one-CHARGE executor'
        );
    }
}
