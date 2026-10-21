<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-088: prepare immutable per-inscription fiscal party commands without
 * ever inferring recipient from a learner, a PAY cardholder, or the old PAYER.
 *
 * Input "payment" is a candidate from PackRecipientScopedPaymentConsentPolicy
 * evaluated over SIF-locked scope, not a browser map. The consuming SIF
 * transaction writer MUST independently re-read scope, verify legal
 * entitlement and current funds before any INSERT/UPDATE.
 *
 * Unselected enrollments are deliberately LEFT UNBOUND. Their fiscal
 * recipient may only be determined in their own later payment checkout.
 */
final class PackRecipientCommercialPartyPreparation
{
    /**
     * @param array<string,mixed> $payment SIF validated scoped consent candidate
     * @param list<array<string,mixed>> $commercialLines Complete locked operation lines
     * @return array{uuid_operation:string,idpag:int,recipient_key:string,
     *   confirmed_scope_hash:string,receipt_amount:string,party_key:string,
     *   recipient:array{nif:string,name:string,email:?string},
     *   commands:list<array{uuid_line:string,id_insc:int,party_key:string,commercial_net_amount:string,receipt_allocation:string}>,
     *   unselected_inscriptions:list<int>}
     */
    public static function prepare(
        string $uuidOperation,
        int $idpag,
        array $payment,
        array $commercialLines
    ): array {
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuidOperation) !== 1
            || $idpag <= 0 || !array_is_list($commercialLines)
            || count($commercialLines) < 2 || count($commercialLines) > 500) {
            throw SifException::validation('Invalid UC088 locked commercial family');
        }
        $key = $payment['recipient_key'] ?? null;
        $billing = $payment['billing'] ?? null;
        $scope = $payment['recipient_payment_scope'] ?? null;
        $full = $payment['full_pack_scope'] ?? null;
        $payer = $payment['payer'] ?? null;
        $stamp = $payment['snapshot_sha256'] ?? null;
        if (!is_string($key) || preg_match('/^NIF:[A-Z0-9]{9}$/D', $key) !== 1
            || !is_array($billing) || !is_array($scope) || !is_array($full)
            || !is_array($payer) || !is_string($stamp)
            || preg_match('/^[a-f0-9]{64}$/D', $stamp) !== 1
            || ($billing['nif'] ?? null) !== substr($key, 4)
            || ($payer['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
            || ($scope['idpag'] ?? null) !== $idpag
            || ($full['idpag'] ?? null) !== $idpag
            || ($scope['recipient_key'] ?? null) !== $key
            || ($scope['snapshot_sha256'] ?? null) !== ($full['snapshot_sha256'] ?? null)
            || !is_array($scope['inscription_ids'] ?? null)
            || !array_is_list($scope['inscription_ids'])
            || !is_array($payment['allocations'] ?? null)
            || !array_is_list($payment['allocations'])
            || !is_string($scope['receipt_amount'] ?? null)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D',
                $scope['receipt_amount']) !== 1) {
            throw SifException::conflict('UC088 recipient party lacks exact confirmed payment scope');
        }
        // This SHA is a consistency commitment only, not authorization.
        // Recompute the exact frozen consent candidate, not just the posted
        // receipt scope, to stop partial/modified projections.
        $candidate = $payment;
        unset($candidate['snapshot_sha256']);
        $recomputed = hash('sha256', json_encode(
            $candidate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
        if (!hash_equals($stamp, $recomputed)
            || ($billing['id_type'] ?? 'NIF') !== 'NIF') {
            throw SifException::conflict('UC088 fiscal consent candidate changed before commercial preparation');
        }
        $name = $billing['name'] ?? null;
        if (!FiscalTextXmlGuard::hasMeaningfulXmlCharacters($name)
            || (int) preg_match_all('/./us', $name) > 120
            || !is_string($billing['email'] ?? null)
            || filter_var($billing['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::validation('UC088 recipient party has invalid fiscal identity');
        }

        $byLine = [];
        $fullIds = [];
        foreach ($commercialLines as $row) {
            if (!is_array($row) || ($row['source_type'] ?? null) !== 'INSCRIPCIO'
                || ($row['idpag'] ?? null) !== $idpag
                || !is_int($row['id_insc'] ?? null) || $row['id_insc'] <= 0
                || !is_string($row['uuid_line'] ?? null)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',
                    $row['uuid_line']) !== 1
                || isset($byLine[$row['uuid_line']])
                || isset($fullIds[$row['id_insc']])) {
                throw SifException::conflict('UC088 has duplicate or untrusted commercial enrollment line');
            }
            // All pending caps must come from the same SIF-locked,
            // reconciled commercial family; a browser amount is never enough.
            $pending = $row['pending_amount'] ?? null;
            $commercialNet = $row['commercial_net_amount'] ?? null;
            if (!is_string($pending) || !is_string($commercialNet)
                || preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $pending) !== 1
                || preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $commercialNet) !== 1) {
                throw SifException::conflict('UC088 locked enrollment has no exact fiscal pending/commercial amount');
            }
            [$netWhole, $netFraction] = explode('.', $commercialNet, 2);
            [$pendingWhole, $pendingFraction] = explode('.', $pending, 2);
            $netCents = (int) $netWhole * 100 + (int) $netFraction;
            $pendingCents = (int) $pendingWhole * 100 + (int) $pendingFraction;
            if ($netCents <= 0 || $pendingCents > $netCents) {
                throw SifException::conflict('UC088 pending receipt cannot exceed frozen commercial line net');
            }
            $byLine[$row['uuid_line']] = $row;
            $fullIds[$row['id_insc']] = true;
        }
        $expectedFamily = array_keys($fullIds);
        sort($expectedFamily, SORT_NUMERIC);
        if (($full['inscription_ids'] ?? null) !== $expectedFamily) {
            throw SifException::conflict('UC088 signed PACK members differ from locked operation');
        }
        $selected = $scope['inscription_ids'];
        $selectedSet = [];
        if ($selected === [] || count($selected) > count($commercialLines)) {
            throw SifException::conflict('UC088 selected fiscal enrollment subset missing');
        }
        foreach ($selected as $id) {
            if (!is_int($id) || $id <= 0 || isset($selectedSet[$id]) || !isset($fullIds[$id])) {
                throw SifException::conflict('UC088 selected fiscal enrollment is invalid or outside PACK');
            }
            $selectedSet[$id] = true;
        }
        $sortedSelected = array_keys($selectedSet);
        sort($sortedSelected, SORT_NUMERIC);
        if ($sortedSelected !== $selected) {
            throw SifException::conflict('UC088 selected enrollments must be canonical sorted');
        }

        $partyKey = 'fiscal-inscription-nif:' . substr(hash('sha256', $key), 0, 32);
        $assigned = [];
        $total = 0;
        $commands = [];
        foreach ($payment['allocations'] as $allocation) {
            $id = $allocation['id_insc'] ?? null;
            $uuidLine = $allocation['uuid_line'] ?? null;
            $amount = $allocation['amount'] ?? null;
            if (!is_int($id) || !isset($selectedSet[$id])
                || !is_string($uuidLine) || !isset($byLine[$uuidLine])
                || ($byLine[$uuidLine]['id_insc'] ?? null) !== $id
                || isset($assigned[$id])
                || !is_string($amount)
                || preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $amount) !== 1) {
                throw SifException::conflict('UC088 scoped allocation differs from locked commercial line');
            }
            [$whole, $subunit] = explode('.', $amount, 2);
            $cents = (int) $whole * 100 + (int) $subunit;
            if ($cents <= 0) throw SifException::conflict('UC088 selected allocation is empty');
            [$maxWhole, $maxSubunit] = explode('.', $byLine[$uuidLine]['pending_amount'], 2);
            $maxCents = (int) $maxWhole * 100 + (int) $maxSubunit;
            if ($cents > $maxCents) {
                throw SifException::conflict('UC088 selected charge exceeds SIF locked enrollment pending amount');
            }
            $total += $cents;
            $assigned[$id] = true;
            $commands[] = [
                'uuid_line' => $uuidLine,
                'id_insc' => $id,
                'party_key' => $partyKey,
                // Never write a partial receipt into the immutable NET_AMOUNT
                // of a full commercial product line. They are distinct values.
                'commercial_net_amount' => $byLine[$uuidLine]['commercial_net_amount'],
                'receipt_allocation' => $amount,
            ];
        }
        $totalExpected = (int) substr($scope['receipt_amount'], 0, -3) * 100
            + (int) substr($scope['receipt_amount'], -2);
        if (count($assigned) !== count($selectedSet) || $total !== $totalExpected) {
            throw SifException::conflict('UC088 prepared fiscal enrollment amount does not reconcile');
        }

        usort($commands, static fn(array $a,array $b): int => $a['id_insc'] <=> $b['id_insc']);
        $unselected = array_keys(array_diff_key($fullIds, $selectedSet));
        sort($unselected, SORT_NUMERIC);
        return [
            'uuid_operation' => $uuidOperation,
            'idpag' => $idpag,
            'recipient_key' => $key,
            'receipt_amount' => $scope['receipt_amount'],
            'confirmed_scope_hash' => $stamp,
            'party_key' => $partyKey,
            'recipient' => [
                'nif' => substr($key, 4),
                'name' => $name,
                'email' => $billing['email'],
            ],
            'commands' => $commands,
            'unselected_inscriptions' => $unselected,
        ];
    }
}
