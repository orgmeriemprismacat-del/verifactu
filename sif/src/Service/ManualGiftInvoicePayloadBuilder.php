<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class ManualGiftInvoicePayloadBuilder
{
    private LegacyGiftInvoicePayloadBuilder $giftPayloads;

    public function __construct(?LegacyGiftInvoicePayloadBuilder $giftPayloads = null)
    {
        $this->giftPayloads = $giftPayloads ?? new LegacyGiftInvoicePayloadBuilder();
    }

    public function buildFromSnapshot(array $snapshot, array $input, bool $specialistInstallments = false, ?ManualExternalTpvFirstIssue $external=null): array
    {
        $gift = $this->requiredArray($snapshot, 'gift');
        $giftId = $this->giftId($gift);
        $amount = $this->amount($this->required($input, ['amount', 'import', 'pagament'], 'payment amount'));
        $movementDate = $this->requiredString($input, ['movement_date', 'data_pag', 'dataPag'], 'movement_date');
        $method = $external===null?$this->method($this->optionalString($input, ['method'], 'TRANSFERENCIA')):'REDSYS';
        if($external!==null&&(!$specialistInstallments||$amount!==$external->amount()||$movementDate!==$external->paymentInput()['movement_date']))throw SifException::conflict('Original external gift receipt differs');
        $reference = $this->optionalString($input, ['reference', 'referencia', 'referencia_bancaria']);
        $bank = $this->optionalString($input, ['bank', 'banc']);

        $invoiceKey = $external===null?$this->invoiceIdempotencyKey($method, $giftId, $amount, $movementDate, $reference, $bank):$external->invoiceKey('INTRANET|EXTERNAL_TPV_FIRST|REGAL|');
        if (array_key_exists('manual_billing_confirmation', $input)) {
            $confirmation = $input['manual_billing_confirmation'];
            if (!is_array($confirmation) || ($confirmation['gift_id'] ?? null) !== $giftId
                || !is_array($confirmation['billing'] ?? null)) {
                throw SifException::validation('Manual fiscal confirmation must identify this gift and recipient');
            }
            // Do not reinterpret a previously frozen online recipient or fabricate a PAY payer.
            foreach (['confirmed_billing', 'declared_payer', 'billing_confirmed_at', 'confirmed_gift_scope', 'fiscal_checkout_evidence'] as $field) {
                if (array_key_exists($field, $snapshot)) {
                    throw SifException::conflict('Frozen gift fiscal confirmation cannot be replaced by manual input');
                }
            }
            $snapshot['confirmed_billing'] = CourseBillingConfirmationPolicy::normalizeBilling($confirmation['billing']);
        }
        $payload = $this->giftPayloads->build($snapshot);
        if ($specialistInstallments && $amount !== $this->amount($payload['totals']['total'] ?? null)) {
            if (($external===null&&($method !== 'TRANSFERENCIA' || $reference === null || !in_array($bank, ['BBVA','CAIXA'], true)))
                || !isset($input['manual_billing_confirmation'])
                || ManualLinkedSettlementPolicy::cents($amount) >= ManualLinkedSettlementPolicy::cents($payload['totals']['total'])) {
                throw SifException::validation('Partial gift requires an exact specialist transfer below the original total');
            }
        } else {
            $this->assertAmountMatchesInvoiceTotal($amount, $payload);
        }

        $payload['idempotency_key'] = $invoiceKey;
        $payload['source_channel'] = 'INTRANET';
        $payload['created_by'] = $this->optionalString($input, ['created_by', 'user', 'usuari'], 'passar-pagaments-regal');
        $payload['payment'] = $external===null?$this->paymentBlock($invoiceKey, $amount, $movementDate, $method, $reference, $bank, $input):$external->paymentBlock(null);

        return $payload;
    }

    private function paymentBlock(
        string $invoiceKey,
        string $amount,
        string $movementDate,
        string $method,
        ?string $reference,
        ?string $bank,
        array $input
    ): array {
        $payment = [
            'idempotency_key' => 'PAYMENT|' . $invoiceKey,
            'movement_type' => 'CHARGE',
            'method' => $method,
            'source_channel' => 'INTRANET',
            'amount' => $amount,
            'movement_date' => $movementDate,
            'provider_ref' => $reference ?? $invoiceKey,
            'allocation_type' => 'INVOICE_PAYMENT',
        ];

        foreach ([
            'reference' => $reference,
            'bank' => $bank,
            'notes' => $this->optionalString($input, ['notes', 'obs', 'observations']),
        ] as $key => $value) {
            if ($value !== null) {
                $payment[$key] = $value;
            }
        }

        return $payment;
    }

    private function invoiceIdempotencyKey(
        string $method,
        int $giftId,
        string $amount,
        string $movementDate,
        ?string $reference,
        ?string $bank
    ): string {
        if ($reference !== null) {
            return $method . '|REGAL|ID:' . $giftId . '|REF:' . $this->keyPart($reference);
        }

        return $method
            . '|REGAL|ID:' . $giftId
            . '|DATA:' . $this->keyPart(substr($movementDate, 0, 10))
            . '|IMPORT:' . $amount
            . '|BANC:' . $this->keyPart($bank ?? 'NULL');
    }

    private function assertAmountMatchesInvoiceTotal(string $amount, array $payload): void
    {
        $total = $this->amount($payload['totals']['total'] ?? null);
        if ($amount !== $total) {
            throw SifException::validation('Manual gift payment amount must match gift invoice total');
        }
    }

    private function giftId(array $gift): int
    {
        $value = $this->optional($gift, ['ID', 'id']);
        if ($value === null || $value === '' || !is_numeric($value)) {
            throw SifException::validation('Missing gift ID');
        }

        $giftId = (int) $value;
        if ($giftId <= 0) {
            throw SifException::validation('Invalid gift ID');
        }

        return $giftId;
    }

    private function method(?string $value): string
    {
        $method = strtoupper(trim((string) $value));
        if (!in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)) {
            throw SifException::validation('Invalid manual payment method');
        }

        return $method;
    }

    private function amount(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid payment amount');
        }

        $amount = (float) $value;
        if ($amount <= 0.0) {
            throw SifException::validation('Invalid payment amount');
        }

        return number_format($amount, 2, '.', '');
    }

    private function requiredArray(array $data, string $key): array
    {
        if (!array_key_exists($key, $data) || !is_array($data[$key])) {
            throw SifException::validation("Missing snapshot {$key}");
        }

        return $data[$key];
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
