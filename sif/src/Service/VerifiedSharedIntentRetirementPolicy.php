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
        $frozenIdpag = $snapshot['payment']['idpag'] ?? null;
        if (!in_array($type, ['GRUP', 'PACK'], true)
            || strtolower((string) ($operation['UUID_OPERATION'] ?? '')) !== strtolower($uuid)
            || strtolower((string) ($fiscal['uuid_operation'] ?? '')) !== strtolower($uuid)
            || ($fiscal['source_type'] ?? null) !== $type
            || (!is_int($frozenIdpag) && !is_string($frozenIdpag))
            || (string) $frozenIdpag !== (string) $idpag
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
            || self::cents($snapshot['payment']['amount'] ?? null) !== $amount) {
            throw SifException::conflict('Shared attempt no longer fits its locked fiscal balance');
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

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('Shared retirement requires exact nonnegative monetary strings');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
