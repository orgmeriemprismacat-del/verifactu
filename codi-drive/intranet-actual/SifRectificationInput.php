<?php

final class SifRectificationInput
{
    public static function normalizeCorrection(mixed $value): array
    {
        if (!is_array($value)) {
            throw new RuntimeException('Bloc de correcció invàlid', 422);
        }

        $reason = strtoupper(trim((string) ($value['reason'] ?? $value['motiu'] ?? '')));
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > 80) {
            throw new RuntimeException('Motiu de rectificació invàlid', 422);
        }

        $mode = strtoupper(trim((string) ($value['mode'] ?? $value['mode_rectificacio'] ?? '')));
        if (!in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
            throw new RuntimeException('Mode de rectificació invàlid', 422);
        }

        $result = [
            'reason' => $reason,
            'mode' => $mode,
        ];

        $amount = $value['amount'] ?? $value['import'] ?? null;
        if ($amount !== null && $amount !== '') {
            $result['amount'] = self::normalizeDecimal(
                $amount,
                'Import de rectificació invàlid'
            );
        }

        foreach ([
            'concept' => 180,
            'detail' => 1000,
            'reference' => 100,
            'operation_description' => 500,
        ] as $field => $maxLength) {
            $aliases = match ($field) {
                'concept' => ['concept', 'concepte'],
                'detail' => ['detail', 'details', 'detall'],
                'reference' => ['reference', 'referencia'],
                'operation_description' => ['operation_description'],
            };
            foreach ($aliases as $alias) {
                if (!array_key_exists($alias, $value)) {
                    continue;
                }
                $text = trim((string) $value[$alias]);
                if ($text !== '' && mb_strlen($text, 'UTF-8') > $maxLength) {
                    throw new RuntimeException(
                        'Camp de rectificació massa llarg: ' . $field,
                        422
                    );
                }
                if ($text !== '') {
                    $result[$field] = $text;
                }
                break;
            }
        }

        if (array_key_exists('fiscal', $value)) {
            $result['fiscal'] = self::normalizeFiscal($value['fiscal']);
        }

        if (array_key_exists('billing', $value)) {
            if ($mode !== 'SUBSTITUCIO') {
                throw new RuntimeException(
                    'El receptor només es pot corregir en SUBSTITUCIO',
                    422
                );
            }
            $result['billing'] = self::normalizeBilling($value['billing']);
        }

        return $result;
    }

    public static function normalizeApproval(mixed $value): array
    {
        if (!is_array($value)) {
            throw new RuntimeException('Bloc d’aprovació fiscal UC-074 invàlid', 422);
        }

        $allowed = ['reason_code', 'invoice_type', 'rectification_mode'];
        $unknown = array_diff(array_keys($value), $allowed);
        if ($unknown !== []) {
            throw new RuntimeException(
                'Camp d’aprovació UC-074 no permès: ' . (string) reset($unknown),
                422
            );
        }

        $reasonCode = strtoupper(trim((string) ($value['reason_code'] ?? '')));
        if ($reasonCode === ''
            || mb_strlen($reasonCode, 'UTF-8') > 80
            || preg_match('/^[A-Z0-9_.:-]+$/D', $reasonCode) !== 1
        ) {
            throw new RuntimeException('Codi de motiu fiscal UC-074 invàlid', 422);
        }

        $invoiceType = strtoupper(trim((string) ($value['invoice_type'] ?? '')));
        if (!in_array($invoiceType, ['R1', 'R2', 'R3', 'R4', 'R5'], true)) {
            throw new RuntimeException('Tipus fiscal UC-074 invàlid', 422);
        }

        $mode = strtoupper(trim((string) ($value['rectification_mode'] ?? '')));
        if (!in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)) {
            throw new RuntimeException('Mode fiscal UC-074 invàlid', 422);
        }

        return [
            'reason_code' => $reasonCode,
            'invoice_type' => $invoiceType,
            'rectification_mode' => $mode,
        ];
    }

    public static function isUuid(string $value): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            strtolower(trim($value))
        ) === 1;
    }

    private static function normalizeFiscal(mixed $value): array
    {
        if (!is_array($value)) {
            throw new RuntimeException('Bloc fiscal invàlid', 422);
        }

        $result = [];
        foreach (['import_base', 'taxable_base', 'iva_pct', 'iva_import', 'total'] as $field) {
            if (!array_key_exists($field, $value)) {
                throw new RuntimeException('Camp fiscal invàlid: ' . $field, 422);
            }
            $result[$field] = self::normalizeDecimal(
                $value[$field],
                'Camp fiscal invàlid: ' . $field
            );
        }

        $regime = strtoupper(trim((string) ($value['iva_regim'] ?? '')));
        if ($regime === '' || mb_strlen($regime, 'UTF-8') > 20) {
            throw new RuntimeException('Règim IVA invàlid', 422);
        }
        $result['iva_regim'] = $regime;

        $exemption = strtoupper(trim((string) (
            $value['exemption_reason'] ?? $value['causa_exempcio_no_subjecta'] ?? ''
        )));
        if ($exemption !== '') {
            if (preg_match('/^E[1-8]$/D', $exemption) !== 1) {
                throw new RuntimeException('Causa d’exempció invàlida', 422);
            }
            $result['exemption_reason'] = $exemption;
        }

        return $result;
    }

    private static function normalizeDecimal(mixed $value, string $error): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new RuntimeException($error, 422);
        }

        $text = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^([+-]?)(\\d{1,10})(?:\\.(\\d{1,2}))?$/D', $text, $match) !== 1) {
            throw new RuntimeException($error, 422);
        }

        $whole = ltrim($match[2], '0');
        if ($whole === '') {
            $whole = '0';
        }
        $decimals = str_pad((string) ($match[3] ?? ''), 2, '0');
        $normalized = $whole . '.' . substr($decimals, 0, 2);

        if ($normalized === '0.00') {
            return '0.00';
        }

        return ($match[1] ?? '') === '-' ? '-' . $normalized : $normalized;
    }

    private static function normalizeBilling(mixed $value): array
    {
        if (!is_array($value)) {
            throw new RuntimeException('Bloc de receptor invàlid', 422);
        }

        $aliases = [
            'name' => ['name', 'nom_rao', 'billing_name'],
            'nif' => ['nif', 'nif_cif', 'billing_nif'],
            'address' => ['address', 'adreca'],
            'cp' => ['cp', 'postal_code'],
            'city' => ['city', 'poblacio'],
            'province' => ['province', 'provincia'],
            'country' => ['country', 'pais'],
            'email' => ['email', 'correu'],
        ];
        $limits = [
            'name' => 120,
            'nif' => 9,
            'address' => 180,
            'cp' => 10,
            'city' => 120,
            'province' => 120,
            'country' => 2,
            'email' => 180,
        ];

        $result = [];
        foreach ($aliases as $target => $keys) {
            foreach ($keys as $key) {
                if (!array_key_exists($key, $value)) {
                    continue;
                }
                $text = trim((string) $value[$key]);
                if ($text !== '' && mb_strlen($text, 'UTF-8') > $limits[$target]) {
                    throw new RuntimeException(
                        'Camp de receptor massa llarg: ' . $target,
                        422
                    );
                }
                if ($text !== '') {
                    $result[$target] = in_array($target, ['country', 'nif'], true)
                        ? strtoupper($text)
                        : $text;
                }
                break;
            }
        }

        if (($result['name'] ?? '') === '' || ($result['nif'] ?? '') === '') {
            throw new RuntimeException(
                'El receptor corregit requereix nom i NIF/CIF',
                422
            );
        }
        if (preg_match('/^[A-Z0-9]{9}$/D', $result['nif']) !== 1) {
            throw new RuntimeException('NIF/CIF corregit invàlid', 422);
        }

        return $result;
    }
}
