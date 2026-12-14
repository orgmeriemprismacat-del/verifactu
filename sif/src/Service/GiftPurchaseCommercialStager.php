<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;

final class GiftPurchaseCommercialStager
{
    public const OPERATION_KEY_PREFIX = 'GIFT|PURCHASE|REGAL:';

    private CommercialOperationRepository $operations;
    private CommercialOperationPartyRepository $parties;
    private CommercialOperationLineRepository $lines;

    public function __construct(
        private UuidGenerator $uuids,
        ?CommercialOperationRepository $operations = null,
        ?CommercialOperationPartyRepository $parties = null,
        ?CommercialOperationLineRepository $lines = null
    ) {
        $this->operations = $operations ?? new CommercialOperationRepository();
        $this->parties = $parties ?? new CommercialOperationPartyRepository();
        $this->lines = $lines ?? new CommercialOperationLineRepository();
    }

    public function stage(\PDO $db, array $gift, string $createdBy, ?array $declaredPayer = null): array
    {
        $giftId = $this->positiveInt($gift['ID'] ?? $gift['id'] ?? null, 'gift.ID');
        $amount = $this->money($gift['IMPORT'] ?? $gift['amount'] ?? null, 'gift.IMPORT');
        $code = $this->required($gift['CODI'] ?? $gift['code'] ?? null, 'gift.CODI');
        $courseTitle = $this->required(
            $gift['NOM_CURS'] ?? $gift['course_title'] ?? null,
            'gift.NOM_CURS'
        );
        $courseCode = strtoupper(trim((string) ($gift['CCURS'] ?? 'GIFT')));
        if ($courseCode === '') {
            $courseCode = 'GIFT';
        }

        $buyerName = $this->required($gift['NOMC'] ?? null, 'gift.NOMC');
        $buyerNif = $this->required($gift['NIFC'] ?? null, 'gift.NIFC');
        $buyerEmail = trim((string) ($gift['MAILC'] ?? ''));
        // Prior versions keyed a declared PAYER by the original buyer's NIF.
        $legacyBuyerKey = 'legacy-nif-sha256:' . hash('sha256', $this->canonicalNif($buyerNif));
        if ($declaredPayer !== null) {
            if (($declaredPayer['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
                || !is_string($declaredPayer['name'] ?? null)
                || !is_string($declaredPayer['document'] ?? null)) {
                throw SifException::validation('Gift PAY declared payer source is invalid');
            }
            $buyerName = $this->required($declaredPayer['name'], 'declared payer name');
            $buyerNif = $this->required($declaredPayer['document'], 'declared payer document');
            // The buyer's gift email is not necessarily the declared payer's email.
            $buyerEmail = '';
        }
        // The PAYER is the confirmed declared payer, not necessarily the gift buyer.
        // Derive the immutable key after applying the PAY confirmation.
        $partyKey = 'legacy-nif-sha256:' . hash('sha256', $this->canonicalNif($buyerNif));
        $operationKey = self::OPERATION_KEY_PREFIX . $giftId;

        $priceSnapshot = $this->json([
            'source' => 'authoritative_legacy_gift',
            'legacy_gift_id' => $giftId,
            'legacy_course_code' => $courseCode,
            'face_value' => $amount,
            'currency' => 'EUR',
            'gift_code_hash' => hash('sha256', $code),
        ]);
        $taxSnapshot = $this->json([
            'source' => 'gift_purchase_invoice',
            'regime' => 'EXEMPT',
            'taxable_base' => $amount,
            'tax' => '0.00',
            'exemption_reason' => 'E1',
        ]);

        $operation = $this->operations->findByIdempotencyKey($db, $operationKey, true);
        $created = false;

        if ($operation === null) {
            // Preserve the established PAYER role limit; the academic 30-char
            // migration is not authority to widen a payer/fiscal identifier.
            CommercialOperationPartyDocumentCapacityGuard::assertRoleValue('PAYER', $buyerNif);
            $uuidOperation = $this->uuids->generate();
            try {
                $this->operations->insert($db, [
                    'uuid_operation' => $uuidOperation,
                    'idempotency_key' => $operationKey,
                    'operation_type' => 'GIFT_PURCHASE',
                    'source_channel' => 'WEB',
                    'source_type' => 'REGAL',
                    'source_id' => (string) $giftId,
                    'product_type' => 'REGAL',
                    'product_code' => 'GIFT',
                    'product_edition' => null,
                    'classification' => 'BILLABLE',
                    'classification_reason' => 'GIFT_PURCHASE',
                    'status' => 'READY_FOR_PAYMENT',
                    'currency' => 'EUR',
                    'gross_amount' => $amount,
                    'discount_amount' => '0.00',
                    'net_amount' => $amount,
                    'price_snapshot_json' => $priceSnapshot,
                    'capacity_snapshot_json' => null,
                    'tax_snapshot_json' => $taxSnapshot,
                    'expires_at' => null,
                    'created_by' => trim($createdBy) === '' ? 'pay-prisma-cat' : trim($createdBy),
                ]);
                $operation = $this->operations->findByUuid($db, $uuidOperation, true);
                $created = true;
            } catch (\PDOException $exception) {
                if ((string) $exception->getCode() !== '23000') {
                    throw $exception;
                }
                $operation = $this->operations->findByIdempotencyKey(
                    $db,
                    $operationKey,
                    true
                );
                if ($operation === null) {
                    throw $exception;
                }
            }
        }

        if ($operation === null) {
            throw new \RuntimeException('Gift purchase operation could not be staged');
        }

        $this->assertOperation($operation, $giftId, $amount, $priceSnapshot);
        if (trim((string) ($operation['UUID_FACTURA'] ?? '')) !== ''
            || trim((string) ($operation['UUID_PAYMENT'] ?? '')) !== ''
            || in_array(
                strtoupper(trim((string) ($operation['STATUS'] ?? ''))),
                ['PAID', 'INVOICED', 'COMPLETED'],
                true
            )
        ) {
            throw SifException::conflict('Gift purchase is already fiscally covered');
        }

        $uuidOperation = (string) $operation['UUID_OPERATION'];
        $partyKey = $this->ensurePayer(
            $db,
            $uuidOperation,
            $partyKey,
            $buyerName,
            $buyerNif,
            $buyerEmail,
            $amount,
            $giftId,
            $declaredPayer === null ? 'legacy_gift_buyer' : 'pay_checkout_declared',
            $legacyBuyerKey
        );
        $uuidLine = $this->ensureLine(
            $db,
            $uuidOperation,
            $partyKey,
            $courseCode,
            $courseTitle,
            $amount,
            $giftId,
            $priceSnapshot
        );

        return [
            'uuid_operation' => $uuidOperation,
            'uuid_operation_line' => $uuidLine,
            'uuid_intent' => $this->nullable($operation['UUID_INTENT'] ?? null),
            'operation_created' => $created,
            'idempotency_key' => $operationKey,
        ];
    }

    public function attachIntent(\PDO $db, string $uuidOperation, string $uuidIntent): void
    {
        $this->operations->linkIntent($db, $uuidOperation, $uuidIntent);
        $this->operations->updateStatus($db, $uuidOperation, 'INTENT_CREATED');
    }

    private function assertOperation(
        array $operation,
        int $giftId,
        string $amount,
        string $priceSnapshot
    ): void {
        $status = strtoupper(trim((string) ($operation['STATUS'] ?? '')));
        if ((string) ($operation['IDEMPOTENCY_KEY'] ?? '') !== self::OPERATION_KEY_PREFIX . $giftId
            || strtoupper((string) ($operation['OPERATION_TYPE'] ?? '')) !== 'GIFT_PURCHASE'
            || strtoupper((string) ($operation['SOURCE_TYPE'] ?? '')) !== 'REGAL'
            || (string) ($operation['SOURCE_ID'] ?? '') !== (string) $giftId
            || strtoupper((string) ($operation['CURRENCY'] ?? '')) !== 'EUR'
            || !$this->moneyEquals($operation['GROSS_AMOUNT'] ?? null, $amount)
            || !$this->moneyEquals($operation['DISCOUNT_AMOUNT'] ?? null, '0.00')
            || !$this->moneyEquals($operation['NET_AMOUNT'] ?? null, $amount)
            || !in_array(
                $status,
                ['READY_FOR_PAYMENT', 'INTENT_CREATED', 'PAID', 'INVOICED', 'COMPLETED'],
                true
            )
            || $this->canonicalJson((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''))
                !== $this->canonicalJson($priceSnapshot)
        ) {
            throw SifException::conflict(
                'Gift purchase operation conflicts with authoritative legacy gift'
            );
        }
    }

    private function ensurePayer(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        string $name,
        string $nif,
        string $email,
        string $amount,
        int $giftId,
        string $payerSource,
        string $legacyBuyerKey
    ): string {
        // Lock all existing payer rows before checking the idempotent replay.
        // Different confirmed payers must not create multiple PAYER identities.
        $payerRows = $db->prepare(
            "SELECT PARTY_KEY FROM commercial_operation_party
             WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PAYER' FOR UPDATE"
        );
        if (!$payerRows || $payerRows->execute([$uuidOperation]) !== true) {
            throw SifException::unavailable('Frozen gift payer evidence is unavailable');
        }
        $frozenPayers = $payerRows->fetchAll(\PDO::FETCH_COLUMN);
        if ($payerRows->errorCode() !== '00000') {
            throw SifException::unavailable('Frozen gift payer evidence is unavailable');
        }
        if (count($frozenPayers) > 1) {
            throw SifException::conflict('Gift purchase already has multiple payer identities');
        }
        if (count($frozenPayers) === 1 && (string) $frozenPayers[0] !== $partyKey) {
            // Recover only the exact old key, never rewrite a frozen identity.
            // The NIF, name, amount, gift ID and provenance are still checked below.
            if ($payerSource !== 'pay_checkout_declared'
                || (string) $frozenPayers[0] !== $legacyBuyerKey
            ) {
                throw SifException::conflict('Gift purchase already has a different declared payer');
            }
            $partyKey = (string) $frozenPayers[0];
        }

        $existing = $this->parties->find($db, $uuidOperation, $partyKey, 'PAYER', true);
        if ($existing === null && $frozenPayers !== []) {
            throw SifException::conflict('Frozen gift payer could not be resolved');
        }
        if ($existing !== null) {
            $storedProvenance = json_decode((string) ($existing['SNAPSHOT_JSON'] ?? ''), true);
            if (!is_array($storedProvenance)
                || (string) ($storedProvenance['source'] ?? '') !== $payerSource
                || (string) ($storedProvenance['gift_id'] ?? '') !== (string) $giftId
                || !$this->matchesFrozenPayerDocument((string) $existing['NIF_CIF'], $nif, $payerSource)
                || (string) $existing['NOM_RAO'] !== $name
                || !$this->moneyEquals($existing['LINE_AMOUNT'] ?? null, $amount)
            ) {
                throw SifException::conflict(
                    'Gift purchase payer differs from frozen operational identity or source'
                );
            }
            return $partyKey;
        }

        $this->parties->insert($db, [
            'uuid_operation' => $uuidOperation,
            'party_key' => $partyKey,
            'party_role' => 'PAYER',
            'legacy_person_id' => null,
            'nif_cif' => $nif,
            'nom_rao' => $name,
            'email' => $email === '' ? null : $email,
            'product_code' => 'GIFT',
            'product_edition' => null,
            'line_amount' => $amount,
            'snapshot_json' => $this->json([
                'source' => $payerSource,
                'gift_id' => $giftId,
            ]),
        ]);
        return $partyKey;
    }

    private function ensureLine(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        string $courseCode,
        string $courseTitle,
        string $amount,
        int $giftId,
        string $priceSnapshot
    ): string {
        $existing = $this->lines->findByOperationAndOrder($db, $uuidOperation, 1, true);
        if ($existing !== null) {
            if ((string) $existing['PRODUCT_TYPE'] !== 'REGAL'
                || (string) $existing['PRODUCT_CODE'] !== $courseCode
                || (string) $existing['PARTICIPANT_PARTY_KEY'] !== $partyKey
                || !$this->moneyEquals($existing['NET_AMOUNT'] ?? null, $amount)
                || (string) $existing['PRICE_RULE_VERSION'] !== 'gift-purchase-v1'
            ) {
                throw SifException::conflict(
                    'Gift purchase line conflicts with authoritative legacy gift'
                );
            }
            return (string) $existing['UUID_LINE'];
        }

        $uuidLine = $this->uuids->generate();
        $this->lines->insert($db, [
            'uuid_line' => $uuidLine,
            'uuid_operation' => $uuidOperation,
            'parent_uuid_line' => null,
            'line_type' => 'PRODUCT',
            'order' => 1,
            'product_type' => 'REGAL',
            'product_code' => $courseCode,
            'product_edition' => null,
            'participant_party_key' => $partyKey,
            'description' => 'Regal ' . $courseTitle,
            'quantity' => '1.00',
            'unit_price' => $amount,
            'gross_amount' => $amount,
            'discount_amount' => '0.00',
            'net_amount' => $amount,
            'tax_regime' => 'EXEMPT',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
            'price_rule_version' => 'gift-purchase-v1',
            'snapshot_json' => $priceSnapshot,
            'status' => 'READY_FOR_PAYMENT',
        ]);

        return $uuidLine;
    }

    private function positiveInt(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }
        return (int) $raw;
    }

    private function required(mixed $value, string $label): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw SifException::validation('Missing ' . $label);
        }
        return $value;
    }

    private function money(mixed $value, string $label): string
    {
        try {
            if (is_float($value)) {
                throw new \InvalidArgumentException('Gift amount lost its original precision');
            }
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid ' . $label);
        }
        if ($cents <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }
        return DecimalAmount::format($cents);
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        try {
            if (is_float($left) || is_float($right)) {
                return false;
            }
            return DecimalAmount::cents($left) === DecimalAmount::cents($right);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /** Keep the historical party key, but never treat it as documentary proof.
     * Neither a declared PAYER nor a legacy buyer has reliable type/country in
     * this frozen row. A separator difference requires reconciliation; do not
     * infer a Spanish document or rewrite the stored key to make a replay pass.
     */
    private function matchesFrozenPayerDocument(string $stored, string $declared, string $source): bool
    {
        if (!in_array($source, ['pay_checkout_declared', 'legacy_gift_buyer'], true)) {
            return false;
        }
        $stored = strtoupper(trim($stored));
        $declared = strtoupper(trim($declared));
        return $stored !== '' && $stored === $declared;
    }

    private function canonicalNif(string $value): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($value)));
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        return $value === '' ? null : $value;
    }

    private function json(array $value): string
    {
        return json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function canonicalJson(string $json): string
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $json;
        }
        return json_encode(
            $this->canonicalize($decoded),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }
        if (!$this->isList($value)) {
            ksort($value);
        }
        return $value;
    }

    private function isList(array $value): bool
    {
        $expected = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $expected) {
                return false;
            }
            $expected++;
        }
        return true;
    }
}
