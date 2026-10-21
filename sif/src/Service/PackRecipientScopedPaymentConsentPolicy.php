<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-088 — immutable, one-recipient payment selection, NOT an authorization.
 *
 * This binds a PAY-confirmed billing recipient and payer to the exact
 * participant subset and cents computed by a SIF-locked fiscal planner.
 * It does not prove who has a legal right to invoice, does not select fiscal
 * recipients from learners or existing PAY payer data, and MUST NOT be
 * reachable from a bank writer until those rights are verified server-side.
 *
 * In particular the legacy IDPAG-wide billing confirmation alone cannot
 * authorize a charge for a subset of mixed-receiver PACK enrollments.
 */
final class PackRecipientScopedPaymentConsentPolicy
{
    /**
     * @param array<string,mixed> $trustedPackSnapshot Full SIF/PAY signed
     *    commercial scope rebuilt by PAY and checked independently in SIF.
     * @param array<string,mixed> $rawConfirmation Full fiscal recipient,
     *    separate declared payer, full-pack scope and explicit receiver slice.
     * @return array<string,mixed> Read-only candidate to freeze in SIF
     */
    public static function bind(
        PackRecipientPaymentSlicePlanner $planner,
        array $trustedPackSnapshot,
        array $rawConfirmation,
        int $idpag,
        int $packId,
        string $receiptAmount,
        string $recipientKey
    ): array {
        if ($idpag <= 0 || $packId <= 0
            || preg_match('/^NIF:[A-Z0-9]{9}$/D', $recipientKey) !== 1) {
            throw SifException::validation('Invalid UC088 selected fiscal recipient');
        }

        // Reuses UC087 ID classification, Unicode/XML, name/address and payer
        // rules; explicit IDOtro continues OFF. Its PACK scope is a signed
        // commercial-snapshot fingerprint, not enrollment-level authority.
        // The existing legacy PACK writer correctly rejects these scoped
        // fields (UC088/#1208). Only this independent, PURE binder may
        // separate the canonical whole-PACK billing validation from its
        // mandatory per-payment selection, without ever calling the writer.
        foreach (['confirmed_recipient_payment_scope', 'selected_inscription_ids',
                  'recipient_key'] as $unsupported) {
            if (array_key_exists($unsupported, $rawConfirmation)) {
                throw SifException::conflict('Ambiguous PACK fiscal confirmation scope');
            }
        }
        if (!is_array($rawConfirmation['recipient_payment_scope'] ?? null)) {
            throw SifException::conflict('One-recipient PACK payment scope is required');
        }
        $baseConfirmation = $rawConfirmation;
        unset($baseConfirmation['recipient_payment_scope']);
        $confirmed = PackBillingConfirmationPolicy::normalize(
            $baseConfirmation, $trustedPackSnapshot, $idpag, $packId, $receiptAmount
        );
        $billing = $confirmed['billing'];
        $payer = $confirmed['payer'];
        if (($billing['nif'] ?? null) !== substr($recipientKey, 4)
            || ($billing['id_type'] ?? 'NIF') !== 'NIF') {
            throw SifException::conflict(
                'Selected PACK payment recipient differs from confirmed fiscal recipient'
            );
        }
        $selectedIds = $rawConfirmation['recipient_payment_scope']['inscription_ids'] ?? null;
        if (!is_array($selectedIds)) {
            throw SifException::conflict('PACK recipient payment requires explicit selected enrollments');
        }
        $payment = $planner->selectPayment($recipientKey, $receiptAmount, $selectedIds);
        if ($payment['idpag'] !== $idpag) {
            throw SifException::conflict('PACK payment belongs to another locked IDPAG');
        }
        $ids = array_column($payment['allocations'], 'id_insc');
        sort($ids, SORT_NUMERIC);
        // A SIF-locked operation and a valid PAY full-pack confirmation
        // must also describe the SAME commercial family. A correctly
        // formed receiver-only slice outside that signed family is foreign.
        $signedMembers = $confirmed['pack_scope']['inscription_ids'];
        foreach ($ids as $id) {
            if (!in_array($id, $signedMembers, true)) {
                throw SifException::conflict('Selected PACK recipient line is outside signed commercial scope');
            }
        }
        // Require an explicit SIF-verifiable selected-subset commitment.
        // An old global PACK confirmation has no such field and fails CLOSED.
        $expected = [
            'idpag' => $idpag,
            'pack_id' => $packId,
            'recipient_key' => $recipientKey,
            'receipt_amount' => $payment['receipt_amount'],
            'inscription_ids' => $ids,
            'snapshot_sha256' => $confirmed['pack_scope']['snapshot_sha256'],
        ];
        if (($rawConfirmation['recipient_payment_scope'] ?? null) !== $expected) {
            throw SifException::conflict(
                'PACK fiscal consent does not cover exactly one verified payment slice'
            );
        }
        // This is a deterministic integrity commitment, not a signature or
        // evidence of legal authorization. The eventual SIF writer must still
        // lock and verify entitlement and available funds before issuance.
        $frozen = [
            'idpag' => $idpag,
            'pack_id' => $packId,
            'recipient_key' => $recipientKey,
            'billing' => $billing,
            'payer' => $payer,
            'confirmed_at' => $confirmed['confirmed_at'],
            'full_pack_scope' => $confirmed['pack_scope'],
            'recipient_payment_scope' => $expected,
            'allocations' => $payment['allocations'],
        ];
        $frozen['snapshot_sha256'] = hash('sha256', json_encode(
            $frozen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
        return $frozen;
    }
}
