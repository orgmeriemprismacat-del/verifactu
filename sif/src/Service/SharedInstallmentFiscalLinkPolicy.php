<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Verify the NET commercial materializations of a multi-product installment.
 *
 * A gross positive fiscal row may be followed by one or more unattributed
 * negative discount rows. Neither the positive gross nor the whole invoice
 * total is the commercial line's linked net amount. The explicit manifest
 * produced by SharedInstallmentFiscalLineBuilder is authoritative only after
 * the caller has reconciled it against locked SIF commercial evidence.
 *
 * This class is deliberately PURE: it does not grant permission to issue an
 * invoice and does not replace the transaction's coverage/recipient checks.
 */
final class SharedInstallmentFiscalLinkPolicy
{
    /**
     * @param array<string,mixed> $payload
     * @return array<int,array{uuid_operation_line:string,id_insc:int,net_amount:string}>
     */
    public function validate(array $payload): array
    {
        $lines = $payload['lines'] ?? null;
        $links = $payload['shared_net_line_links'] ?? null;
        if (!is_array($lines) || !array_is_list($lines)
            || $lines === [] || count($lines) > 500
            || !is_array($links) || !array_is_list($links)
            || $links === [] || count($links) > count($lines)) {
            throw SifException::validation('Shared fiscal installment requires bounded lines and net manifest');
        }
        $operation = strtolower(trim((string) ($payload['uuid_operation'] ?? '')));
        if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $operation)) {
            throw SifException::validation('Shared installment requires a canonical commercial operation');
        }

        $mapped = [];
        $seenCommercial = [];
        $linkedSum = 0;
        foreach ($links as $link) {
            if (!is_array($link)) {
                throw SifException::validation('Invalid shared net line manifest entry');
            }
            $index = $link['fiscal_line_index'] ?? null;
            $uuid = $link['uuid_operation_line'] ?? null;
            $idInsc = $link['id_insc'] ?? null;
            $net = $link['net_amount'] ?? null;
            if (!is_int($index) || !isset($lines[$index])
                || isset($mapped[$index]) || !is_string($uuid)
                || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid)
                || isset($seenCommercial[$uuid])
                || !is_int($idInsc) || $idInsc <= 0) {
                throw SifException::conflict('Duplicate or mismatched shared commercial materialization');
            }
            $fiscal = $lines[$index];
            if (!is_array($fiscal)
                || (string) ($fiscal['uuid_operation_line'] ?? '') !== $uuid
                || (string) ($fiscal['source_type'] ?? '') !== 'INSCRIPCIO'
                || ($fiscal['source_id'] ?? null) !== $idInsc) {
                throw SifException::conflict('Shared net link does not match the immutable fiscal product');
            }
            $netCents = $this->cents($net);
            $grossCents = $this->cents($fiscal['total'] ?? null);
            if ($netCents <= 0 || $grossCents < $netCents) {
                throw SifException::conflict('Linked commercial net exceeds its positive fiscal product');
            }
            $mapped[$index] = [
                'uuid_operation_line' => $uuid,
                'id_insc' => $idInsc,
                'net_amount' => $this->money($netCents),
            ];
            $seenCommercial[$uuid] = true;
            $linkedSum += $netCents;
        }

        $grossSum = 0;
        $discountSum = 0;
        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw SifException::validation('Invalid shared installment fiscal line');
            }
            if (isset($mapped[$index])) {
                $grossSum += $this->cents($line['total']);
                continue;
            }
            // Negative discount rows must NEVER be linked to an enrollment.
            if (isset($line['uuid_operation_line']) || isset($line['source_type'])
                || isset($line['source_id'])) {
                throw SifException::conflict('Unmapped positive product or attributed discount line');
            }
            $negative = $this->signedCents($line['total'] ?? null);
            $discount = $this->cents($line['discount_amount'] ?? null);
            if ($negative >= 0 || $discount <= 0 || $discount !== -$negative) {
                throw SifException::conflict('Shared installment has an invalid unlinked discount row');
            }
            $discountSum += $discount;
        }
        if ($grossSum <= 0 || $grossSum - $discountSum !== $linkedSum
            || $linkedSum !== $this->cents($payload['totals']['total'] ?? null)
            || $grossSum !== $this->cents($payload['totals']['import_base'] ?? null)
            || $discountSum !== $this->cents($payload['totals']['discount'] ?? null)) {
            throw SifException::conflict('Shared fiscal net manifest does not reconcile with invoice totals');
        }
        ksort($mapped, SORT_NUMERIC);
        return $mapped;
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('Shared fiscal money must use exact decimal cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function signedCents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^-(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('Shared discount must use exact negative decimal cents');
        }
        return -$this->cents(substr($amount, 1));
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
