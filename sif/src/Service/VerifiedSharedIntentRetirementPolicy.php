<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Frozen attempt versus locked shared fiscal ledger. Never mutates earlier money. */
final class VerifiedSharedIntentRetirementPolicy
{
    public static function assertCompatible(array $intent, array $snapshot, array $operation, array $fiscal): void
    {
        $type = $intent['SOURCE_TYPE'];
        $idpag = (int) $intent['IDPAG'];
        $uuid = (string) ($snapshot['operation']['uuid'] ?? '');
        $legacyPack = $type === 'PACK' && !array_key_exists('payment', $snapshot);
        $frozenIdpag = $snapshot['payment']['idpag'] ?? null;
        if (!in_array($type, ['GRUP', 'PACK'], true)
            || strtolower((string) ($operation['UUID_OPERATION'] ?? '')) !== strtolower($uuid)
            || strtolower((string) ($fiscal['uuid_operation'] ?? '')) !== strtolower($uuid)
            || ($fiscal['source_type'] ?? null) !== $type
            || (!$legacyPack && ((!is_int($frozenIdpag) && !is_string($frozenIdpag))
                || (string) $frozenIdpag !== (string) $idpag))
            || !in_array((string) ($operation['STATUS'] ?? ''),
                ['READY_FOR_PAYMENT', 'READY_FOR_INVOICE', 'INTENT_CREATED', 'INVOICED'], true)) {
            throw SifException::conflict('Shared retirement scope or operation state is inconsistent');
        }
        $amount = self::cents($intent['EXPECTED_AMOUNT'] ?? null);
        $contract = self::cents($fiscal['contract_total'] ?? null);
        $paid = self::cents($fiscal['paid_before'] ?? null);
        $pointer = (string) ($operation['UUID_INTENT'] ?? '');
        if ($pointer !== '' && $pointer !== (string) $intent['UUID_INTENT'] && $paid === 0) {
            throw SifException::conflict('Unsettled commercial intent pointer is not this receipt');
        }
        if ($amount <= 0 || $contract <= 0 || $paid > $contract || $amount > $contract - $paid
            || (!$legacyPack && self::cents($snapshot['payment']['amount'] ?? null) !== $amount)) {
            throw SifException::conflict('Shared attempt no longer fits its locked fiscal balance');
        }
        if ($legacyPack) {
            // The original full PACK producer freezes items, not payment.
            // Never infer a fraction/paid state from absence of the new block.
            if ($paid !== 0 || $amount !== $contract || ($fiscal['issued_coverage'] ?? null) !== []) {
                throw SifException::conflict('Legacy PACK recovery requires a first full unissued receipt');
            }
            self::assertLegacyPackItems($snapshot, $idpag, $contract);
        }
        if ($type === 'GRUP') {
            if (($operation['SOURCE_TYPE'] ?? '') !== 'GRUP_INVOICE'
                || ($operation['SOURCE_ID'] ?? '') !== 'IDPAG:' . $idpag
                || $intent['SOURCE_ID'] !== 'IDPAG:' . $idpag . '|PAID_BEFORE:' . $paid
                || self::cents($snapshot['payment']['paid_before'] ?? null) !== $paid
                || self::cents($snapshot['payment']['total'] ?? null) !== $contract) {
                throw SifException::conflict('Frozen GRUP receipt state differs from the current obligation');
            }
        } else {
            $pack = $snapshot['pack']['ID_PACK'] ?? $snapshot['pack']['id_pack'] ?? $snapshot['pack']['id'] ?? null;
            if ((!is_int($pack) && !is_string($pack)) || preg_match('/^[1-9][0-9]*$/D', (string) $pack) !== 1
                || (string) $intent['SOURCE_ID'] !== (string) $pack
                || ($operation['SOURCE_TYPE'] ?? '') !== 'PACK_PAYMENT'
                || ($operation['SOURCE_ID'] ?? '') !== 'IDPAG:' . $idpag . '|PACK:' . $pack) {
                throw SifException::conflict('Frozen PACK attempt differs from its commercial obligation');
            }
            PackSharedProjectedBalanceGuard::assertMatches(
                $snapshot, (string) $fiscal['contract_total'], (string) $fiscal['paid_before'],
                (string) $intent['EXPECTED_AMOUNT']
            );
        }
    }

    private static function assertLegacyPackItems(array $snapshot, int $idpag, int $contract): void
    {
        $items = $snapshot['items'] ?? null;
        if (!is_array($items) || count($items) < 2) {
            throw SifException::conflict('Legacy PACK has no complete frozen purchase');
        }
        $seen = []; $lines = []; $ordinals = []; $total = 0;
        foreach ($items as $item) {
            $inscription = is_array($item) ? ($item['inscription'] ?? null) : null;
            if (!is_array($inscription)) throw SifException::conflict('Legacy PACK item is invalid');
            $payer = $inscription['IDPAG'] ?? $inscription['idpag'] ?? null;
            $id = $inscription['ID'] ?? $inscription['id'] ?? null;
            $ordinal = $item['ordinal'] ?? null;
            $line = $item['operation_line_uuid'] ?? null;
            if ((!is_int($payer) && !is_string($payer)) || (string) $payer !== (string) $idpag
                || (!is_int($id) && !is_string($id)) || preg_match('/^[1-9][0-9]*$/D', (string) $id) !== 1
                || (!is_int($ordinal) && !is_string($ordinal)) || preg_match('/^[1-9][0-9]*$/D', (string) $ordinal) !== 1
                || !is_string($line) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $line) !== 1
                || isset($seen[(string) $id]) || isset($ordinals[(string) $ordinal]) || isset($lines[strtolower($line)])) {
                throw SifException::conflict('Legacy PACK purchase identity is inconsistent');
            }
            $seen[(string) $id] = $ordinals[(string) $ordinal] = $lines[strtolower($line)] = true;
            $total += self::cents($inscription['TOTAL'] ?? $inscription['total'] ?? $inscription['A_PAGAR'] ?? null);
        }
        if ($total !== $contract) throw SifException::conflict('Legacy PACK items differ from the locked contract');
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('Shared retirement requires exact nonnegative monetary strings');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
