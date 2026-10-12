<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Planning ONLY for a future multi-invoice PACK transaction.
 *
 * The caller MUST supply SIF/WEB-reconciled, trusted snapshot items under a
 * fiscal lock. No issued F1, partial payment, browser-only billing or REVIEW
 * operation can enter this planner. It does not issue invoices or charge money.
 */
final class PackMultiRecipientFiscalPlan
{
    public static function build(array $items, int $idpag, string $fullAmount): array
    {
        if ($idpag <= 0 || count($items) < 2 || count($items) > 2000) {
            throw SifException::validation('PACK fiscal coverage must contain two or more inscriptions');
        }
        $expectedCents = self::cents($fullAmount);
        if ($expectedCents <= 0) {
            throw SifException::validation('PACK full fiscal coverage must be positive');
        }

        $seenIds = [];
        $recipients = [];
        $rows = [];
        $sum = 0;
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                throw SifException::validation('PACK fiscal plan requires trusted inscription rows');
            }
            $row = $item['inscription'];
            $id = self::positiveId($row['ID'] ?? null);
            if (isset($seenIds[$id]) || self::positiveId($row['IDPAG'] ?? null) !== $idpag) {
                throw SifException::conflict('PACK fiscal plan contains duplicate or foreign inscription');
            }
            $seenIds[$id] = true;
            foreach (['FACTURA_RELACIONADA','factura_relacionada','UUID_FACTURA'] as $existingKey) {
                $existing = $row[$existingKey] ?? null;
                if ($existing !== null && trim((string) $existing) !== '' && trim((string) $existing) !== '0') {
                    throw SifException::conflict('PACK fiscal plan cannot reissue a prior invoice');
                }
            }
            if (self::cents($row['PAGAMENT'] ?? '0.00') !== 0) {
                throw SifException::conflict('PACK partially paid coverage requires separate settlement');
            }
            $cents = self::cents($row['TOTAL'] ?? null);
            if (array_key_exists('A_PAGAR', $row) && self::cents($row['A_PAGAR']) !== $cents) {
                throw SifException::conflict('PACK inscription total differs from its fiscal line');
            }
            if (array_key_exists('IMPORT_BASE', $row) || array_key_exists('DESC_IMPORT', $row)) {
                if (!array_key_exists('IMPORT_BASE', $row)
                    || !array_key_exists('DESC_IMPORT', $row)
                    || self::cents($row['IMPORT_BASE']) - self::cents($row['DESC_IMPORT']) !== $cents) {
                    throw SifException::conflict('PACK commercial discount is not consistent with total');
                }
            }
            if ($cents <= 0) {
                throw SifException::validation('PACK fiscal line amount must be positive');
            }
            $recipient = self::recipient($row);
            $key = $recipient['nif'];
            if (isset($recipients[$key]) && $recipients[$key]['billing'] !== $recipient) {
                throw SifException::conflict('PACK fiscal identity conflicts for one recipient document');
            }
            if (!isset($recipients[$key])) {
                $recipients[$key] = ['billing' => $recipient, 'inscription_ids' => [], 'cents' => 0];
            }
            $recipients[$key]['inscription_ids'][] = $id;
            $recipients[$key]['cents'] += $cents;
            $rows[] = ['id_insc' => $id, 'recipient_nif' => $key, 'amount' => self::money($cents)];
            $sum += $cents;
        }
        if ($sum !== $expectedCents) {
            throw SifException::conflict('PACK recipients do not cover exact commercial amount');
        }

        usort($rows, static fn(array $a, array $b): int => $a['id_insc'] <=> $b['id_insc']);
        $out = [];
        foreach ($recipients as $recipient) {
            sort($recipient['inscription_ids'], SORT_NUMERIC);
            $out[] = [
                'billing' => $recipient['billing'],
                'inscription_ids' => $recipient['inscription_ids'],
                'full_amount' => self::money($recipient['cents']),
            ];
        }
        usort($out, static fn(array $a, array $b): int => $a['inscription_ids'][0] <=> $b['inscription_ids'][0]);
        return [
            'idpag' => $idpag,
            'currency' => 'EUR',
            'full_amount' => self::money($sum),
            'recipient_count' => count($out),
            'recipients' => $out,
            'allocation_order' => $rows,
        ];
    }

    private static function recipient(array $row): array
    {
        $name = trim((string) ($row['NOM'] ?? '') . ' ' . (string) ($row['COGNOMS'] ?? ''));
        $nif = strtoupper((string) preg_replace('/[\\s.\\-]/', '', trim((string) ($row['DNI'] ?? ''))));
        $fields = [
            'name' => $name,
            'nif' => $nif,
            'address' => trim((string) ($row['ADRECA'] ?? '')),
            'cp' => trim((string) ($row['Codi_Postal'] ?? '')),
            'city' => trim((string) ($row['Poblacio'] ?? '')),
            'country' => strtoupper(trim((string) ($row['PAIS'] ?? 'ES'))),
            'email' => trim((string) ($row['CORREU'] ?? '')),
        ];
        if (strlen($name) < 2 || !preg_match('/^[A-Z0-9]{5,20}$/D', $nif)
            || strlen($fields['address']) < 3 || $fields['cp'] === ''
            || $fields['city'] === '' || !preg_match('/^[A-Z]{2}$/D', $fields['country'])
            || filter_var($fields['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::validation('Incomplete PACK legal fiscal recipient');
        }
        return $fields;
    }

    private static function positiveId(mixed $value): int
    {
        $raw = is_int($value) || is_string($value) ? (string) $value : '';
        if (!preg_match('/^[1-9][0-9]*$/D', $raw)
            || (int) $raw <= 0 || (string) (int) $raw !== $raw) {
            throw SifException::validation('Invalid PACK inscription identifier');
        }
        return (int) $raw;
    }

    private static function cents(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('PACK amount cannot be a float');
        }
        $raw = trim((string) $value);
        if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $raw)) {
            throw SifException::validation('PACK amount has extra decimal precision');
        }
        [$euro, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euro * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
