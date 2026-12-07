<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-020b: after a documented rejection, propose a new price without ever
 * changing the enrollment, amount, fiscal invoice or payment link. The trusted
 * WEB price/Alumne-PrisMa resolver must provide the entire authoritative quote.
 */
final class SensitiveDiscountDenialOfferPlanner
{
    /** @return array{discount_type:int,amount:string,source_revision:string,requires_reconfirmation:true,commercial_applied:false,payment_enabled:false,public_text:string} */
    public function plan(array $case, array $operation, array $quote): array
    {
        if (($case['STATUS'] ?? null) !== 'REJECTED'
            || !in_array((string) ($case['DISCOUNT_TYPE'] ?? ''), ['5','6','7','8'], true)
            || trim((string) ($case['VALIDATED_BY'] ?? '')) === ''
            || trim((string) ($case['VALIDATED_AT'] ?? '')) === ''
            || (string) ($case['UUID_OPERATION'] ?? '') === ''
            || (string) ($case['UUID_OPERATION'] ?? '') !== (string) ($operation['UUID_OPERATION'] ?? '')
            || !empty($operation['UUID_FACTURA'])
            || !empty($operation['UUID_PAYMENT'])
            || !empty($operation['UUID_INTENT'])) {
            throw SifException::conflict('UC020b denied case requires a new approved financial route.');
        }
        $keys = array_keys($quote);
        sort($keys);
        if ($keys !== ['ap_eligible', 'ap_net', 'authoritative', 'base', 'basis', 'revision']
            || ($quote['authoritative'] ?? null) !== true
            || ($quote['basis'] ?? null) !== 'ORIGINAL_PRICE'
            || !is_bool($quote['ap_eligible'])
            || !is_string($quote['revision'])
            || preg_match('/^[A-Za-z0-9._:-]{2,80}$/D', $quote['revision']) !== 1) {
            throw SifException::unavailable('UC020b AP/ordinary quote is not authoritative or confirmed.');
        }
        try {
            $base = DecimalAmount::cents($quote['base']);
            $frozenBase = DecimalAmount::cents($operation['GROSS_AMOUNT'] ?? null);
            $frozenReduction = DecimalAmount::cents($operation['DISCOUNT_AMOUNT'] ?? null);
            $frozenNet = DecimalAmount::cents($operation['NET_AMOUNT'] ?? null);
        } catch (\InvalidArgumentException $error) {
            throw SifException::conflict('UC020b denied offer price is not exact.');
        }
        if ($base <= 0 || $base !== $frozenBase
            || $frozenReduction < 0 || $frozenNet < 0
            || $frozenBase !== $frozenReduction + $frozenNet) {
            throw SifException::conflict('UC020b denied offer differs from frozen course base.');
        }
        if ($quote['ap_eligible']) {
            try { $ap = DecimalAmount::cents($quote['ap_net']); }
            catch (\InvalidArgumentException $error) { throw SifException::conflict('UC020b AP net price is not exact.'); }
            if ($ap <= 0 || $ap > $base) {
                throw SifException::conflict('UC020b AP price outside approved course base.');
            }
            $amount = $ap;
            $type = 1;
        } else {
            if ($quote['ap_net'] !== null) {
                throw SifException::conflict('UC020b no AP eligibility but quote includes AP price.');
            }
            $amount = $base;
            $type = 0;
        }
        return [
            'discount_type' => $type,
            'amount' => DecimalAmount::format($amount),
            'source_revision' => $quote['revision'],
            'requires_reconfirmation' => true,
            'commercial_applied' => false,
            'payment_enabled' => false,
            'public_text' => 'Tarifa actualitzada',
        ];
    }
}
