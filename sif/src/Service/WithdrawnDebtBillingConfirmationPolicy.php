<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * A checkout of an already issued F1 may CONFIRM its existing legal recipient;
 * it cannot change that recipient on the browser or replace an issued invoice.
 */
final class WithdrawnDebtBillingConfirmationPolicy
{
    public static function snapshot(array $invoice): array
    {
        $billing = [];
        foreach ([
            'BILLING_NOM_RAO' => 'name',
            'BILLING_NIF_CIF' => 'nif',
            'BILLING_ADRECA' => 'address',
            'BILLING_CP' => 'cp',
            'BILLING_POBLACIO' => 'city',
            'BILLING_PROVINCIA' => 'province',
            'BILLING_PAIS' => 'country',
            'BILLING_EMAIL' => 'email',
        ] as $column => $field) {
            $value = $invoice[$column] ?? null;
            if ($value === null && in_array($field, ['province', 'email'], true)) {
                $value = '';
            }
            if (!is_string($value) || strlen(trim($value)) > 190) {
                throw SifException::conflict('Original fiscal invoice billing is incomplete');
            }
            $billing[$field] = trim($value);
        }
        if (strlen($billing['name']) < 2 || strlen($billing['nif']) < 5
            || strlen($billing['address']) < 3 || strlen($billing['cp']) < 2
            || strlen($billing['city']) < 2 || strlen($billing['country']) !== 2
            || !preg_match('/^[A-Z0-9]{5,20}$/D',
                strtoupper(preg_replace('/[\s.\-]/', '', $billing['nif']))
            )
        ) {
            throw SifException::conflict('Original F1 recipient requires fiscal review');
        }
        if ($billing['email'] !== '' && filter_var($billing['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::conflict('Invalid original invoice recipient email');
        }
        $billing['nif'] = strtoupper(preg_replace('/[\s.\-]/', '', $billing['nif']));
        $billing['country'] = strtoupper($billing['country']);

        foreach ($billing as $value) {
            if (preg_match('/[\x00-\x1F\x7F<>]/', $value)) {
                throw SifException::conflict('Invalid characters in original fiscal recipient');
            }
        }

        return $billing;
    }

    public static function fingerprint(array $invoice): string
    {
        $data = self::snapshot($invoice);
        return hash(
            'sha256',
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
    }

    public static function confirmedPayer(array $payer): array
    {
        $name = $payer['name'] ?? null;
        $document = $payer['document'] ?? null;
        if (!is_string($name) || !is_string($document)
            || ($payer['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
        ) {
            throw SifException::validation('Payer must be declared in PAY checkout');
        }
        $name = trim($name);
        $document = strtoupper(preg_replace('/[\s.\-]/', '', trim($document)));
        if (strlen($name) < 2 || strlen($name) > 150
            || !preg_match('/^[A-Z0-9]{5,20}$/D', $document)
            || preg_match('/[\x00-\x1F\x7F<>]/', $name)
        ) {
            throw SifException::validation('Invalid declared payer identity');
        }
        return [
            'name' => $name, 'document' => $document,
            'source' => 'PAY_CHECKOUT_DECLARED',
        ];
    }
}
