<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Resolve canonical enrollment coverage without rewriting legacy payment events. */
final class CourseCommercialReceiptScope
{
    public function resolve(array $operation, int $enrollmentId, int $idpag, string $receipt): array
    {
        $type = (string) ($operation['SOURCE_TYPE'] ?? '');
        $source = (string) ($operation['SOURCE_ID'] ?? '');
        if ($enrollmentId < 1 || $idpag < 1 || ($operation['CURRENCY'] ?? '') !== 'EUR') {
            throw SifException::conflict('Course commercial receipt has no canonical EUR scope');
        }
        if ($type === 'CURS' && $source === (string) $enrollmentId) {
            $contract = $this->cents((string) ($operation['NET_AMOUNT'] ?? ''));
            if ($this->cents($receipt) > $contract) {
                throw SifException::conflict('Course receipt exceeds commercial contract');
            }
        } elseif ($type === 'CURS_PAYMENT'
            && preg_match('/^ID_INSC:([1-9][0-9]*)\|IDPAG:([1-9][0-9]*)\|PAID_BEFORE:([0-9]+)$/D', $source, $matches) === 1
            && $matches[1] === (string) $enrollmentId && $matches[2] === (string) $idpag) {
            $price = json_decode((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''), true);
            if (!is_array($price) || ($price['source'] ?? '') !== 'legacy_pending_balance') {
                throw SifException::conflict('Course payment event lacks frozen commercial price');
            }
            $contract = $this->cents((string) ($price['contract_total'] ?? ''));
            $prior = $this->cents((string) ($price['paid_before'] ?? ''));
            $event = $this->cents((string) ($price['requested_amount'] ?? ''));
            if ((string) $prior !== $matches[3]
                || $event !== $this->cents((string) ($operation['NET_AMOUNT'] ?? ''))
                || $event !== $this->cents($receipt) || $event <= 0
                || $prior + $event > $contract) {
                throw SifException::conflict('Course payment event and confirmed receipt do not match');
            }
        } else {
            throw SifException::conflict('Commercial event belongs to another enrollment or receipt context');
        }
        if ($contract <= 0) {
            throw SifException::conflict('Course commercial contract must be positive');
        }
        return ['source_type' => 'CURS', 'source_id' => (string) $enrollmentId,
            'contract_total' => $this->money($contract)];
    }

    private function cents(string $amount): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('Course commercial scope requires exact EUR amounts');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
