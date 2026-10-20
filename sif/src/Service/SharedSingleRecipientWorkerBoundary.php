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

        // All these keys explicitly describe a plural/per-enrolment fiscal
        // recipient selection. A single confirmed_billing must not silently
        // discard aliases understood by upstream PACK confirmation policies.
        $recipientMapKeys = [
            'confirmed_pack_recipients',
            'confirmed_group_recipients',
            'confirmed_recipients',
            'confirmed_fiscal_recipients',
            'billing_recipients',
            'recipient_partitions',
            'recipient_map',
            'recipients',
            'pack_recipients',
            'group_recipients',
            'fiscal_recipients',
            'billing_by_inscription',
            'recipient_by_inscription',
        ];
        foreach ($recipientMapKeys as $key) {
            if (array_key_exists($key, $snapshot)) {
                self::unsupported();
            }
        }

        $scopeKey = $sourceType === 'PACK' ? 'confirmed_pack_scope' : 'confirmed_group_scope';
        foreach ([$scopeKey, 'confirmed_billing'] as $containerKey) {
            $scope = $snapshot[$containerKey] ?? null;
            if (!is_array($scope)) {
                continue;
            }
            foreach ($recipientMapKeys as $key) {
                if (array_key_exists($key, $scope)) {
                    self::unsupported();
                }
            }
        }

        // An explicitly null 'items' field is malformed, not an absent list.
        // isset() would silently skip the entire per-inscription boundary.
        if (array_key_exists('items', $snapshot)) {
            if (!is_array($snapshot['items'])) {
                throw SifException::validation('Invalid frozen shared receipt items');
            }
            foreach ($snapshot['items'] as $item) {
                if (!is_array($item)) {
                    throw SifException::validation('Invalid frozen shared receipt item');
                }
                // Check plural keys as well as explicit singular attribution:
                // item and its nested inscription are not trusted exceptions.
                foreach (array_merge(
                    ['billing', 'recipient', 'billing_recipient', 'fiscal_recipient', 'recipient_key'],
                    $recipientMapKeys
                ) as $key) {
                    if (array_key_exists($key, $item)) {
                        self::unsupported();
                    }
                }
                // WEB/PAY item snapshots wrap each learner in 'inscription'.
                // An explicit different fiscal recipient there cannot be
                // collapsed to one confirmed_billing either.
                $inscription = $item['inscription'] ?? null;
                // An absent inscription wrapper is supported by some legacy
                // snapshots, but an explicitly null wrapper must not bypass
                // the typed fiscal-item check.
                if (array_key_exists('inscription', $item)) {
                    if (!is_array($inscription)) {
                        throw SifException::validation('Invalid frozen shared inscription');
                    }
                    foreach (array_merge(
                        ['billing', 'recipient', 'billing_recipient', 'fiscal_recipient', 'recipient_key'],
                        $recipientMapKeys
                    ) as $key) {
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
