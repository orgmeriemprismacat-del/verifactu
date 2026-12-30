<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure, fail-closed parser for the private UC-023 CLI entrypoint.
 * Never resolves a payment, fiscal invoice, or bank receipt.
 */
final class ManualInstallmentCliArguments
{
    private const ALIASES = [
        'uuid-factura' => 'uuid', 'uuid' => 'uuid',
        'num-visible' => 'num_visible', 'num-fact' => 'num_visible',
        'id-insc' => 'id_insc', 'id-inscripcio' => 'id_insc', 'inscription-id' => 'id_insc',
        'user' => 'user', 'usuari' => 'user', 'created-by' => 'user',
        'reference' => 'reference', 'referencia' => 'reference', 'referencia-bancaria' => 'reference',
        'ds-order' => 'ds_order', 'ds_order' => 'ds_order',
        'operation-id' => 'operation_id', 'operation_id' => 'operation_id',
        'external-event-id' => 'operation_id', 'receipt-id' => 'operation_id',
        'bank' => 'bank', 'banc' => 'bank',
        'notes' => 'notes', 'obs' => 'notes', 'observations' => 'notes',
        'allocation-type' => 'allocation_type',
    ];

    /** @return array{0: array{type:string,value:string},1:array<string,string>} */
    public static function parse(array $args): array
    {
        $selector = null;
        $options = [];
        $positionals = [];
        foreach ($args as $arg) {
            if (!is_string($arg)) {
                throw SifException::validation('Non-textual manual installment CLI argument');
            }
            if (!str_starts_with($arg, '--')) {
                $positionals[] = $arg;
                continue;
            }
            $equals = strpos($arg, '=');
            if ($equals === false) {
                throw SifException::validation('Unknown or incomplete manual installment CLI option');
            }
            $name = substr($arg, 2, $equals - 2);
            $key = self::ALIASES[$name] ?? null;
            if ($key === null) {
                throw SifException::validation('Unknown manual installment CLI option');
            }
            $value = trim(substr($arg, $equals + 1));
            if ($value === '') {
                throw SifException::validation('Empty manual installment CLI option');
            }
            if ($key === 'uuid' || $key === 'num_visible') {
                if ($selector !== null) {
                    throw SifException::validation('Exactly one invoice selector is required');
                }
                $selector = ['type' => $key, 'value' => $value];
                continue;
            }
            if (array_key_exists($key, $options)) {
                throw SifException::validation('Duplicate manual installment CLI option');
            }
            $options[$key] = $value;
        }

        if ($selector === null || count($positionals) !== 2) {
            throw SifException::validation('Exactly one invoice selector, amount and movement date are required');
        }
        if (!isset($options['user'], $options['id_insc'])) {
            throw SifException::validation('Manual installment CLI requires --user and --id-insc');
        }
        // A positive but out-of-range decimal must not silently saturate when
        // the domain builder casts the string to an integer.
        if (!ctype_digit($options['id_insc'])) {
            throw SifException::validation('Invalid manual installment inscription');
        }
        $normalizedId = ltrim($options['id_insc'], '0');
        $maxId = (string) PHP_INT_MAX;
        if ($normalizedId === ''
            || strlen($normalizedId) > strlen($maxId)
            || (strlen($normalizedId) === strlen($maxId) && strcmp($normalizedId, $maxId) > 0)
        ) {
            throw SifException::validation('Invalid manual installment inscription');
        }
        // A manual fraction always has the INSTALLMENT_PAYMENT ledger type.
        // Never let an option reclassify the same CHARGE as another movement.
        if (isset($options['allocation_type']) && $options['allocation_type'] !== 'INSTALLMENT_PAYMENT') {
            throw SifException::validation('Invalid manual installment allocation type');
        }
        $date = trim($positionals[1]);
        if ($date === '') {
            throw SifException::validation('Missing manual installment movement date');
        }
        $input = [
            'amount' => ManualCliMoneyAmount::normalize($positionals[0]),
            'movement_date' => $date,
        ];
        foreach ($options as $key => $value) {
            $input[$key] = $value;
        }
        return [$selector, $input];
    }
}
