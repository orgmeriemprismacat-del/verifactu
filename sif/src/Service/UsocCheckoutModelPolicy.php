<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-019/023. A legacy discount TYPE=4 is not evidence that USOC
 * contractually owes the difference. Only an explicit server-side
 * enrollment/course classification may choose a billing circuit.
 *
 * The browser MUST NOT supply or override this classification.
 */
final class UsocCheckoutModelPolicy
{
    public const AFFILIATE_DISCOUNT = 'AFFILIATE_DISCOUNT';
    public const ENTITY_FINANCING = 'ENTITY_FINANCING';

    public function resolve(array $context): string
    {
        $inscription = $context['inscription'] ?? null;
        $course = $context['course'] ?? null;
        if (!is_array($inscription) || !is_array($course)
            || (int) ($inscription['TIPUS_DESC'] ?? 0) !== 4
            || (int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
            throw SifException::conflict('USOC payment model requires a validated authoritative enrollment');
        }

        $explicit = trim((string) ($inscription['USOC_PAYMENT_MODEL'] ?? $course['USOC_PAYMENT_MODEL'] ?? ''));
        $origin = trim((string) ($inscription['DESC_ORIGEN'] ?? ''));
        $kind = $this->normalize($explicit !== '' ? $explicit : $origin);

        return match ($kind) {
            'AFFILIATE_DISCOUNT', 'USOC_AFFILIATE_DISCOUNT',
            'USOC_AFILIACIO', 'AFILIACIO_USOC', 'AFILIAT_USOC' => self::AFFILIATE_DISCOUNT,
            'ENTITY_FINANCING', 'USOC_ENTITY_FINANCING',
            'USOC_PERSONALITZAT', 'USOC_FINANCAMENT' => self::ENTITY_FINANCING,
            default => throw SifException::conflict(
                'USOC enrollment needs explicit affiliate-discount or contractual entity-financing classification'
            ),
        };
    }

    /**
     * Frozen and server-validated discount, for generic CURS receipt flow.
     */
    public function affiliateDiscount(array $context): array
    {
        if ($this->resolve($context) !== self::AFFILIATE_DISCOUNT) {
            throw SifException::conflict('Cannot apply affiliate discount to an entity-funded course');
        }
        $inscription = $context['inscription'];
        $gross = $this->cents((string) ($inscription['IMPORT_BASE'] ?? ''));
        $discount = $this->cents((string) ($inscription['DESC_IMPORT'] ?? ''));
        $net = $this->cents((string) ($inscription['A_PAGAR'] ?? ''));
        if ($gross <= 0 || $discount <= 0 || $net <= 0 || $gross - $discount !== $net) {
            throw SifException::conflict('USOC affiliate discount is not reconciled to the frozen enrollment price');
        }
        return [
            'origin' => 'AFILIACIO_USOC',
            'mode' => 'AMOUNT',
            'base' => $this->money($gross),
            'amount' => $this->money($discount),
            'text' => 'Descompte per afiliació USOC',
            'internal_reason' => 'Classificació comercial acreditada en la inscripció',
        ];
    }

    private function normalize(string $value): string
    {
        return strtoupper(str_replace(['-', ' '], '_', trim($value)));
    }

    private function cents(string $value): int
    {
        $value = trim($value);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid authoritative USOC money value');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

