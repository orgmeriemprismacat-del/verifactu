<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Make the visible course price and its discounts separate persisted invoice
 * lines while keeping the canonical fiscal header: gross - discount = net.
 *
 * Discount rows have IMPORT_BASE=0, DESC_IMPORT=positive discount amount,
 * BASE_IMPOSABLE and TOTAL=negative discount; the product row is gross.
 * A discount row does not carry SOURCE_TYPE/ID or UUID_OPERATION_LINE:
 * it never represents another enrollment or a second commercial obligation.
 *
 * Pass components ONLY when their invoice-level amounts have been verified
 * against the approved frozen discount snapshot; never infer stacking.
 */
final class InvoiceDiscountLineSplitter
{
    public function split(array $payload, ?array $components = null): array
    {
        $lines = $payload['lines'] ?? null;
        $totals = $payload['totals'] ?? null;
        if (!is_array($lines) || count($lines) !== 1 || !is_array($lines[0]) || !is_array($totals)) {
            throw SifException::validation('Separating invoice discount requires exactly one original course line');
        }

        $product = $lines[0];
        $gross = $this->cents((string) ($product['import_base'] ?? $product['base'] ?? ''));
        $discount = $this->cents((string) ($product['discount_amount'] ?? '0.00'));
        $net = $this->cents((string) ($product['total'] ?? ''));
        if ($gross <= 0 || $discount < 0 || $net <= 0 || $gross - $discount !== $net
            || $gross !== $this->cents((string) ($totals['import_base'] ?? ''))
            || $discount !== $this->cents((string) ($totals['discount'] ?? '0.00'))
            || $net !== $this->cents((string) ($totals['total'] ?? ''))
        ) {
            throw SifException::conflict('Original course, discount and invoice totals do not reconcile');
        }

        if ($discount === 0) {
            return $payload;
        }

        $components ??= [[
            'amount' => $this->money($discount),
            'origin' => (string) ($product['discount_origin'] ?? 'DESCOMPTE'),
            'text' => (string) ($product['discount_text'] ?? 'Descompte aplicat'),
            'mode' => (string) ($product['discount_mode'] ?? 'AMOUNT'),
            'code' => $product['discount_code'] ?? null,
            'id' => $product['discount_id'] ?? null,
            'pct' => $product['discount_pct'] ?? null,
            'internal_reason' => $product['discount_internal_reason'] ?? null,
        ]];
        if ($components === [] || count($components) > 20) {
            throw SifException::validation('Invalid approved invoice discount component breakdown');
        }

        $sum = 0;
        $negativeLines = [];
        foreach ($components as $component) {
            if (!is_array($component)) {
                throw SifException::validation('Invalid approved invoice discount component');
            }
            $amount = $this->cents((string) ($component['amount'] ?? ''));
            if ($amount <= 0) {
                throw SifException::validation('Invoice discount components must be positive amounts');
            }
            $sum += $amount;
            if ($sum > $discount) {
                throw SifException::conflict('Invoice discount components exceed the approved total');
            }
            $origin = trim((string) ($component['origin'] ?? 'DESCOMPTE'));
            $text = trim((string) ($component['text'] ?? 'Descompte aplicat'));
            if ($origin === '' || strlen($origin) > 30 || $text === '' || mb_strlen($text) > 165) {
                throw SifException::validation('Invalid invoice discount component identity');
            }
            $minus = '-' . $this->money($amount);
            $negativeLines[] = [
                'concept' => $text,
                'detail' => 'Descompte: ' . $origin,
                'quantity' => '1.00',
                'unit_price' => $minus,
                'base' => '0.00',
                'import_base' => '0.00',
                'discount_amount' => $this->money($amount),
                'discount_origin' => $origin,
                'discount_mode' => trim((string) ($component['mode'] ?? 'AMOUNT')) ?: 'AMOUNT',
                'discount_code' => $component['code'] ?? null,
                'discount_id' => $component['id'] ?? null,
                'discount_pct' => $component['pct'] ?? null,
                'discount_text' => $text,
                'discount_internal_reason' => $component['internal_reason'] ?? null,
                'taxable_base' => $minus,
                'iva_regim' => $product['iva_regim'] ?? 'EXEMPT',
                'exemption_reason' => $product['exemption_reason'] ?? 'E1',
                'iva_pct' => $product['iva_pct'] ?? '0.00',
                'iva_import' => '0.00',
                'total' => $minus,
            ];
        }
        if ($sum !== $discount) {
            throw SifException::conflict('Invoice discount components do not sum to approved discount');
        }

        // Keep the single attributed product line and its commercial-operation
        // line UUID. No second enrollment relation or fund allocation row.
        $product['discount_amount'] = '0.00';
        $product['taxable_base'] = $this->money($gross);
        $product['total'] = $this->money($gross);
        foreach ([
            'discount_origin', 'discount_mode', 'discount_id',
            'discount_code', 'discount_pct', 'discount_text',
            'discount_internal_reason'
        ] as $key) {
            unset($product[$key]);
        }
        $payload['lines'] = array_merge([$product], $negativeLines);
        return $payload;
    }

    private function cents(string $value): int
    {
        $value = trim($value);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid invoice discount money value');
        }
        [$whole, $part] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($part, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $value): string
    {
        return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }
}
