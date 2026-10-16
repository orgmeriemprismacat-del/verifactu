<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ManualInstallmentPaymentPayloadBuilder
{
    public function forExistingInvoice(string $uuidFactura, array $input): array
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing installment invoice UUID');
        }

        $amount = $this->amount($this->required($input, ['amount', 'import', 'pagament'], 'installment amount'));
        $movementDate = $this->requiredString($input, ['movement_date', 'data_pag', 'dataPag'], 'movement_date');
        $idInsc = $this->requiredInt($input, ['id_insc', 'id_inscripcio', 'inscription_id'], 'installment inscription');
        $user = $this->requiredString($input, ['user', 'usuari', 'created_by'], 'installment user');
        $reference = $this->optionalString($input, ['reference', 'referencia', 'referencia_bancaria']);
        $bank = $this->optionalString($input, ['bank', 'banc']);
        $dsOrder = $this->optionalString($input, ['ds_order', 'dsOrder']);
        $operationId = $this->optionalString($input, ['operation_id', 'installment_id', 'external_event_id', 'receipt_id']);

        $payload = [
            'idempotency_key' => $this->idempotencyKey($idInsc, $amount, $movementDate, $user, $operationId),
            'movement_type' => 'CHARGE',
            'method' => 'MANUAL',
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => $movementDate,
            'provider_ref' => $this->providerRef($idInsc, $user, $operationId, $amount, $movementDate),
            'inscription_id' => $idInsc,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => $this->installmentAllocationType($input),
            ]],
        ];

        // A bank reference or DS_ORDER identifies the actual receipt across channels.
        // A synthetic provider reference must not hide that stronger identity.
        if ($reference !== null || $dsOrder !== null) { unset($payload['provider_ref']); }

        foreach (['reference' => $reference, 'bank' => $bank, 'ds_order' => $dsOrder, 'notes' => $this->optionalString($input, ['notes', 'obs', 'observations'])] as $key => $value) {
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }

    private function idempotencyKey(
        int $idInsc,
        string $amount,
        string $movementDate,
        string $user,
        ?string $operationId = null
    ): string {
        if ($operationId !== null) {
            return 'MANUAL|FRACCIO|EVENT:' . $this->keyPart($operationId);
        }

        // Compatibilitat: mantenim exactament la clau històrica quan el canal encara
        // no disposa d'un identificador immutable del fet econòmic. Canviar-la
        // unilateralment faria que un reintent antic pogués crear un cobrament nou.
        return 'MANUAL|FRACCIO'
            . '|ID_INSC:' . $idInsc
            . '|DATA:' . $this->keyPart(substr($movementDate, 0, 10))
            . '|IMPORT:' . $amount
            . '|USUARI:' . $this->keyPart($user);
    }

    private function providerRef(int $idInsc, string $user, ?string $operationId, string $amount, string $date): string
    {
        if ($operationId !== null) {
            return 'FRACCIO|ID_INSC:' . $idInsc
                . '|EVENT:' . $this->keyPart($operationId);
        }

        return 'FRACCIO|LEGACY:' . substr(hash('sha256',
            $this->idempotencyKey($idInsc,$amount,$date,$user)),0,40);
    }

    /**
     * UC-023 must never let a caller relabel an installment as an ordinary
     * invoice allocation: the repository enforces inscription ownership only
     * for INSTALLMENT_PAYMENT.
     */
    private function installmentAllocationType(array $input): string
    {
        $provided = $this->optional($input, ['allocation_type']);
        if ($provided !== null
            && (!is_string($provided)
                || !in_array(trim($provided), ['', 'INSTALLMENT_PAYMENT'], true))
        ) {
            throw SifException::validation('Invalid installment allocation type');
        }

        return 'INSTALLMENT_PAYMENT';
    }

    private function amount(mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw SifException::validation('Invalid installment amount');
        }
        $raw = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid installment amount');
        }
        [$euros, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        if ($cents <= 0) {
            throw SifException::validation('Invalid installment amount');
        }

        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function requiredInt(array $data, array $keys, string $label): int
    {
        $value = $this->required($data, $keys, $label);
        if (is_int($value)) {
            if ($value > 0) {
                return $value;
            }

            throw SifException::validation("Invalid {$label}");
        }

        if (!is_string($value)) {
            throw SifException::validation("Invalid {$label}");
        }

        $raw = trim($value);
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1) {
            throw SifException::validation("Invalid {$label}");
        }

        $max = (string) PHP_INT_MAX;
        if (strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)
        ) {
            throw SifException::validation("Invalid {$label}");
        }

        return (int) $raw;
    }

    private function requiredString(array $data, array $keys, string $label): string
    {
        $value = $this->required($data, $keys, $label);
        $string = trim((string) $value);
        if ($string === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $string;
    }

    private function required(array $data, array $keys, string $label): mixed
    {
        $value = $this->optional($data, $keys);
        if ($value === null || $value === '') {
            throw SifException::validation("Missing {$label}");
        }

        return $value;
    }

    private function optionalString(array $data, array $keys, ?string $default = null): ?string
    {
        $value = $this->optional($data, $keys);
        if ($value === null) {
            return $default;
        }

        $string = trim((string) $value);

        return $string === '' ? $default : $string;
    }

    private function optional(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                return $data[$key];
            }
        }

        return null;
    }

    private function keyPart(string $value): string
    {
        $part = trim($value);
        $part = preg_replace('/\s+/', '_', $part);

        if ($part === null || $part === '') {
            return 'NULL';
        }

        return $part;
    }
}
