<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-014 GRUP signed PAY -> SIF boundary.
 *
 * Prevents a confirmation covering just one enrolment, a stale amount or
 * another IDPAG from creating a GRUP Redsys intent. The authoritative
 * enrolment list is always rebuilt from the SIF legacy repository.
 */
final class GroupBillingConfirmationPolicy
{
    public static function normalize(mixed $input, array $trustedSnapshot, int $idpag, string $amount): array
    {
        // Reject unsupported recipient selection before normalization can drop
        // fields and turn a partial fiscal consent into a full-group charge.
        if (is_array($input)) {
            SharedSingleRecipientWorkerBoundary::assertSupported($input, 'GRUP');
            SharedSingleRecipientWorkerBoundary::assertSupported([
                'confirmed_group_scope' => $input['group_scope'] ?? null,
            ], 'GRUP');
        }
        SharedSingleRecipientWorkerBoundary::assertSupported($trustedSnapshot, 'GRUP');
        if (is_array($input)) {
            SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);
        }
        // F-01: group participants and a group responsible do not establish
        // multiple confirmed F1 recipients. Reject unsupported fiscal maps
        // instead of ignoring them and invoicing the one stored PAYER.
        if (is_array($input)) {
            foreach (['recipients', 'group_recipients', 'fiscal_recipients',
                'billing_by_inscription', 'recipient_by_inscription',
                'confirmed_group_recipients'] as $field) {
                if (array_key_exists($field, $input)) {
                    throw SifException::conflict(
                        'GRUP multi-recipient billing requires a separate verified settlement'
                    );
                }
            }
        }
        $confirmed = CourseBillingConfirmationPolicy::normalize($input);
        $scope = is_array($input) ? ($input['group_scope'] ?? null) : null;
        if (!is_array($scope)
            || !is_int($scope['idpag'] ?? null)
            || $scope['idpag'] !== $idpag
            || !is_string($scope['amount'] ?? null)
            || $scope['amount'] !== $amount
            || !is_array($scope['inscription_ids'] ?? null)) {
            throw SifException::conflict('Group billing confirmation has mismatched IDPAG or amount');
        }

        // No hidden recipient table inside group_scope: the active worker
        // accepts only a single confirmed F1 recipient. Ignore nothing.
        if (array_diff(array_keys($scope), ['idpag', 'amount', 'inscription_ids']) !== []) {
            throw SifException::conflict('Unsupported GRUP fiscal recipient fields inside group scope');
        }

        $actual = self::idsFromSnapshot($trustedSnapshot);
        $claimed = $scope['inscription_ids'];
        if (count($claimed) !== count($actual)) {
            throw SifException::conflict('Group billing confirmation does not cover all inscriptions');
        }
        foreach ($claimed as $index => $rawId) {
            if (!is_int($rawId) || $rawId !== $actual[$index]) {
                throw SifException::conflict('Group billing inscription ordering or identity changed');
            }
        }
        $confirmed['group_scope'] = [
            'idpag' => $idpag,
            'amount' => $amount,
            'inscription_ids' => $actual,
        ];
        return $confirmed;
    }

    /** @return list<int> */
    public static function idsFromSnapshot(array $snapshot): array
    {
        $items = $snapshot['items'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 2000) {
            throw SifException::validation('Group fiscal confirmation requires bounded inscriptions');
        }
        $ids = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                throw SifException::validation('Invalid group fiscal confirmation inscription');
            }
            $value = $item['inscription']['ID'] ?? null;
            $raw = is_int($value) || is_string($value) ? (string) $value : '';
            if (!preg_match('/^[1-9][0-9]*$/D', $raw)
                || (int) $raw <= 0 || (string) (int) $raw !== $raw) {
                throw SifException::validation('Invalid group inscription ID');
            }
            $id = (int) $raw;
            if (isset($ids[$id])) {
                throw SifException::conflict('Duplicate group inscription ID');
            }
            $ids[$id] = true;
        }
        $result = array_keys($ids);
        sort($result, SORT_NUMERIC);
        return $result;
    }

    public static function assertSameFrozen(array $storedSnapshot, array $confirmation): void
    {
        CourseBillingConfirmationPolicy::assertSameFrozen($storedSnapshot, $confirmation);
        if (!is_array($storedSnapshot['confirmed_group_scope'] ?? null)
            || $storedSnapshot['confirmed_group_scope'] !== $confirmation['group_scope']) {
            throw SifException::conflict(
                'Pending group intent has a different confirmed inscription scope'
            );
        }
    }
}
