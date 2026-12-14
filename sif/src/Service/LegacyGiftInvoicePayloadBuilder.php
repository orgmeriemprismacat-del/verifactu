<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class LegacyGiftInvoicePayloadBuilder
{
    private FiscalYearResolver $fiscalYears;

    public function __construct(
        private ?GiftAeatInvoicePayloadEnricher $aeatEnricher = null,
        ?FiscalYearResolver $fiscalYears = null
    ) {
        $this->fiscalYears = $fiscalYears ?? new FiscalYearResolver();
    }

    public function build(array $snapshot): array
    {
        $gift = $this->requiredArray($snapshot, 'gift');
        $giftId = (int) $this->required($gift, ['ID', 'id'], 'gift.ID');
        if ($giftId <= 0) {
            throw SifException::validation('Invalid gift.ID');
        }

        $amount = $this->money($this->required($gift, ['IMPORT', 'import', 'amount'], 'gift.IMPORT'));
        $code = $this->requiredString($gift, ['CODI', 'code', 'codi'], 'gift.CODI');
        $courseTitle = $this->requiredString($gift, ['NOM_CURS', 'course_title', 'nom_curs'], 'gift.NOM_CURS');
        $line = $this->line($giftId, $courseTitle, $amount);
        $operation = $snapshot['operation'] ?? null;
        if (is_array($operation)) {
            $uuidLine = trim((string) ($operation['line_uuid'] ?? ''));
            if ($uuidLine !== '') {
                $line['uuid_operation_line'] = $uuidLine;
            }
        }

        // A partially present confirmation is not a historical snapshot.
        // Never silently substitute the buyer for the fiscal recipient.
        $hasConfirmedBilling = array_key_exists('confirmed_billing', $snapshot);
        foreach (['declared_payer', 'billing_confirmed_at', 'confirmed_gift_scope', 'fiscal_checkout_evidence'] as $field) {
            if (array_key_exists($field, $snapshot) && !$hasConfirmedBilling) {
                throw SifException::conflict('Gift fiscal recipient confirmation is missing');
            }
        }

        // Typed (or partially classified) buyer data is not fiscal evidence.
        if (!$hasConfirmedBilling && (($gift['TIPUS_DOCUMENT_COMPRADOR'] ?? null) !== null
            || ($gift['PAIS_EMISSOR_DOCUMENT_COMPRADOR'] ?? null) !== null)) {
            throw SifException::conflict('Gift buyer document requires independent fiscal recipient confirmation');
        }

        // Online confirmation must identify the same commercial object at
        // settlement, even if cutover is OFF or the checkout is now expired.
        // Manual confirmation contains only confirmed_billing; completely
        // historic snapshots retain their existing compatibility path.
        $this->assertFrozenOnlineScope($snapshot, $giftId, $amount, $code);

        $payload = [
            'idempotency_key' => 'LEGACY|REGAL|ID:' . $giftId,
            'series' => 'A',
            'year' => $this->fiscalYears->currentIssueYear(),
            'type' => 'F1',
            'source_type' => 'REGAL',
            'source_channel' => 'REDSYS',
            'created_by' => 'legacy-gift',
            'billing' => $hasConfirmedBilling
                ? $this->confirmedBilling($snapshot['confirmed_billing'])
                : $this->billing($gift),
            'totals' => $this->totals($amount),
            'lines' => [$line],
            'relations' => [$this->relation($gift, $giftId)],
            'gift' => $this->giftMetadata($gift, $code),
        ];

        if (is_array($operation)) {
            $uuidOperation = trim((string) ($operation['uuid'] ?? ''));
            if ($uuidOperation !== '') {
                $payload['uuid_operation'] = $uuidOperation;
            }
        }

        if ($this->requiresOfficialAeatSnapshot()) {
            if ($this->aeatEnricher === null) {
                throw new \RuntimeException(
                    'UC-017 official AEAT snapshot requires configured GiftAeatInvoicePayloadEnricher'
                );
            }
            $payload = $this->aeatEnricher->enrich($payload);
        }

        return $payload;
    }

    private function assertFrozenOnlineScope(array $snapshot, int $giftId, string $amount, string $code): void
    {
        $online = ['declared_payer', 'billing_confirmed_at', 'confirmed_gift_scope', 'fiscal_checkout_evidence'];
        if (array_intersect_key($snapshot, array_fill_keys($online, true)) === []) {
            return;
        }

        // Do not call checkout normalize(): its 30-minute admission window
        // must not expire an already confirmed and paid bank order.
        GiftCheckoutFiscalEvidence::confirmationHash($snapshot);
        $scope = $snapshot['confirmed_gift_scope'];
        ksort($scope, SORT_STRING);
        $expected = ['amount' => $amount, 'code_sha256' => hash('sha256', $code), 'gift_id' => $giftId];
        if ($scope !== $expected) {
            throw SifException::conflict('Frozen gift fiscal confirmation scope mismatch');
        }
        if (array_key_exists('fiscal_checkout_evidence', $snapshot)) {
            if (!is_array($snapshot['fiscal_checkout_evidence'])) {
                throw SifException::conflict('Invalid frozen gift fiscal evidence');
            }
            GiftCheckoutFiscalEvidence::assertSnapshot($snapshot, $snapshot['fiscal_checkout_evidence']);
        }
    }

    private function confirmedBilling(mixed $billing): array
    {
        if (!is_array($billing)) {
            throw SifException::validation('Invalid gift confirmed fiscal recipient');
        }
        foreach (['name', 'nif', 'address', 'cp', 'city', 'country', 'email'] as $key) {
            if (!is_string($billing[$key] ?? null) || trim($billing[$key]) === '') {
                throw SifException::validation('Incomplete gift confirmed fiscal recipient');
            }
        }
        return $billing;
    }

    private function billing(array $gift): array
    {
        $name = $this->requiredString($gift, ['NOMC', 'buyer_name', 'nomc'], 'gift.NOMC');

        return [
            'name' => $name,
            'nif' => $this->requiredString($gift, ['NIFC', 'buyer_nif', 'nifc'], 'gift.NIFC'),
            'address' => $this->optionalString($gift, ['ADRECAC', 'address', 'adrecac']),
            'cp' => $this->optionalString($gift, ['CPC', 'cp', 'cpc']),
            'city' => $this->optionalString($gift, ['POBLEC', 'city', 'poblec']),
            'province' => $this->optionalString($gift, ['PROVINCIA', 'province']),
            'country' => $this->optionalString($gift, ['PAIS', 'country'], 'ES'),
            'email' => $this->optionalString($gift, ['MAILC', 'email', 'mailc']),
        ];
    }

    private function totals(string $amount): array
    {
        return [
            'import_base' => $amount,
            'discount' => '0.00',
            'taxable_base' => $amount,
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $amount,
        ];
    }

    private function line(int $giftId, string $courseTitle, string $amount): array
    {
        return [
            'concept' => 'Curs regal ' . $courseTitle,
            'detail' => 'Val regal',
            'quantity' => '1.00',
            'unit_price' => $amount,
            'base' => $amount,
            'import_base' => $amount,
            'discount_amount' => '0.00',
            'taxable_base' => $amount,
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $amount,
            'source_type' => 'REGAL',
            'source_id' => $giftId,
        ];
    }

    private function relation(array $gift, int $giftId): array
    {
        $relation = [
            'source_type' => 'REGAL',
            'source_id' => $giftId,
            'visible_alumne' => 0,
        ];

        $factRel = $this->optional($gift, ['FACT_REL', 'fact_rel', 'FACTURA_RELACIONADA']);
        // Purchase origin is REGAL:<gift_id>; enrollment only exists after UC-018.
        // A zero legacy marker is absent, never an invoice relation.
        if ($factRel !== null && trim((string) $factRel) !== ''
            && trim((string) $factRel) !== '0'
        ) {
            $raw = trim((string) $factRel);
            if (!ctype_digit($raw) || (int) $raw <= 0
                || (string) (int) $raw !== $raw
            ) {
                throw SifException::validation('Invalid pre-existing gift invoice reference');
            }
            $relation['factura_relacionada'] = (int) $raw;
        }

        return $relation;
    }

    private function giftMetadata(array $gift, string $code): array
    {
        return [
            'code' => $code,
            'buyer_name' => $this->requiredString($gift, ['NOMC', 'buyer_name', 'nomc'], 'gift.NOMC'),
            'recipient_name' => $this->optionalString($gift, ['DESTI', 'recipient_name', 'desti']),
            'origin_name' => $this->optionalString($gift, ['ORIGEN', 'origin_name', 'origen']),
            'legacy_fact_rel' => $this->optional($gift, ['FACT_REL', 'fact_rel']),
            'observations' => $this->optionalString($gift, ['OBSERVACIONS', 'observations']),
        ];
    }

    private function requiresOfficialAeatSnapshot(): bool
    {
        return in_array(
            strtoupper(trim((string) (getenv('SIF_ENV') ?: 'DEVELOPMENT'))),
            ['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION'],
            true
        );
    }

    private function money(mixed $value): string
    {
        // Preserve fiscal precision: never round or implicitly accept a PHP
        // float whose original number of decimal places is unavailable.
        try {
            if (is_float($value)) {
                throw new \InvalidArgumentException('Gift monetary precision unavailable');
            }
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid gift amount');
        }
        if ($cents <= 0) {
            throw SifException::validation('Invalid gift amount');
        }
        return DecimalAmount::format($cents);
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
        if ($value === null || $value === '') {
            return $default;
        }

        return trim((string) $value);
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
}
