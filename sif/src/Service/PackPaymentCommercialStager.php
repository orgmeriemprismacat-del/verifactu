<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;

final class PackPaymentCommercialStager
{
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

    public function stage(
        \PDO $db,
        array $snapshot,
        int $idpag,
        string $expectedAmount,
        string $createdBy
    ): array {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid PACK IDPAG');
        }

        $pack = $this->requiredArray($snapshot, 'pack');
        $billing = $this->requiredArray($snapshot, 'billing');
        $items = $this->orderedItems($this->requiredArray($snapshot, 'items'));

        if (count($items) < 2) {
            throw SifException::validation('PACK commercial staging requires at least two items');
        }

        $packId = $this->positiveInt(
            $pack['ID_PACK'] ?? $pack['id_pack'] ?? $pack['id'] ?? null,
            'pack.ID_PACK'
        );
        $packCode = trim((string) ($pack['CODI'] ?? $pack['code'] ?? ''));
        if ($packCode === '') {
            $packCode = 'PACK-' . $packId;
        }
        $packTitle = trim((string) ($pack['TITOL'] ?? $pack['title'] ?? ''));
        if ($packTitle === '') {
            throw SifException::validation('Missing pack.TITOL');
        }

        $expectedCents = $this->positiveCents($expectedAmount, 'PACK expected amount');
        $sourceId = 'IDPAG:' . $idpag . '|PACK:' . $packId;
        $idempotencyKey = 'UC015|PACK_PAYMENT|' . $sourceId;
        $originalReceiver = $this->billingParty($billing);
        $payer = $originalReceiver;
        $payerSource = 'pack_authoritative_checkout';
        if (is_array($snapshot['declared_payer'] ?? null)) {
            $declared = $snapshot['declared_payer'];
            if (($declared['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
                || !is_string($declared['name'] ?? null)
                || !is_string($declared['document'] ?? null)
                || trim($declared['name']) === ''
                || trim($declared['document']) === '') {
                throw SifException::validation('Invalid PACK PAY declared payer');
            }
            // Do not turn the cardholder's declaration into proof of bank ownership.
            $payer = [
                'name' => trim($declared['name']),
                'nif' => strtoupper(trim($declared['document'])),
                'email' => null,
            ];
            $payerSource = 'pay_checkout_declared';
        }
        $partyKey = ($payerSource === 'pay_checkout_declared'
            ? 'pay-declared-nif-sha256:' : 'legacy-nif-sha256:')
            . hash('sha256', $this->canonicalNif($payer['nif']));

        $grossCents = 0;
        $discountCents = 0;
        $netCents = 0;
        $lineSnapshots = [];

        foreach ($items as $item) {
            $inscription = $this->requiredArray($item, 'inscription');
            $course = $this->requiredArray($item, 'course');
            $this->assertBillingMatchesInscription($originalReceiver, $inscription);
            $ordinal = $this->positiveInt($item['ordinal'] ?? null, 'PACK item ordinal');
            $inscriptionId = $this->positiveInt(
                $inscription['ID'] ?? $inscription['id'] ?? null,
                'PACK inscription.ID'
            );
            $itemIdpag = $this->positiveInt(
                $inscription['IDPAG'] ?? $inscription['idpag'] ?? null,
                'PACK inscription.IDPAG'
            );
            if ($itemIdpag !== $idpag) {
                throw SifException::conflict('PACK item IDPAG does not match commercial purchase');
            }

            $baseCents = $this->nonNegativeCents(
                $inscription['IMPORT_BASE'] ?? $inscription['import_base'] ?? null,
                'PACK item base'
            );
            $itemDiscountCents = $this->nonNegativeCents(
                $inscription['DESC_IMPORT'] ?? $inscription['discount_amount'] ?? '0.00',
                'PACK item discount'
            );
            $totalCents = $this->nonNegativeCents(
                $inscription['TOTAL'] ?? $inscription['total'] ?? $inscription['A_PAGAR'] ?? null,
                'PACK item total'
            );
            if ($baseCents - $itemDiscountCents !== $totalCents) {
                throw SifException::conflict('PACK item base/discount/total do not reconcile');
            }

            $courseCode = trim((string) ($inscription['CURS'] ?? $inscription['curs'] ?? ''));
            if ($courseCode === '') {
                throw SifException::validation('Missing PACK inscription.CURS');
            }
            $year = $this->positiveInt(
                $inscription['ANY'] ?? $inscription['any'] ?? null,
                'PACK inscription.ANY'
            );
            $month = trim((string) ($inscription['MES'] ?? $inscription['mes'] ?? ''));
            if ($month === '') {
                throw SifException::validation('Missing PACK inscription.MES');
            }
            $courseTitle = trim((string) (
                $course['NOM_CURS'] ?? $course['TITOL'] ?? $course['title'] ?? ''
            ));
            if ($courseTitle === '') {
                throw SifException::validation('Missing PACK course title');
            }

            $grossCents += $baseCents;
            $discountCents += $itemDiscountCents;
            $netCents += $totalCents;
            $lineSnapshots[$ordinal] = [
                'ordinal' => $ordinal,
                'source_type' => 'INSCRIPCIO',
                'source_id' => $inscriptionId,
                'product_code' => $courseCode,
                'product_edition' => $year . '/' . str_pad($month, 2, '0', STR_PAD_LEFT),
                'description' => $courseTitle,
                'gross_amount' => $this->amount($baseCents),
                'discount_amount' => $this->amount($itemDiscountCents),
                'net_amount' => $this->amount($totalCents),
            ];
        }

        if ($netCents !== $expectedCents) {
            throw SifException::conflict('PACK commercial total does not match expected payment amount');
        }

        $priceSnapshot = $this->json([
            'source' => 'pack_authoritative_checkout',
            'idpag' => $idpag,
            'pack_id' => $packId,
            'pack_code' => $packCode,
            'gross_amount' => $this->amount($grossCents),
            'discount_amount' => $this->amount($discountCents),
            'net_amount' => $this->amount($netCents),
            'items' => array_values($lineSnapshots),
        ]);
        $taxSnapshot = $this->json([
            'regime' => 'EXEMPT',
            'rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
        ]);

        $operation = $this->operations->findByIdempotencyKey($db, $idempotencyKey, true);
        $created = false;

        if ($operation === null) {
            $uuidOperation = $this->uuids->generate();
            try {
                $this->operations->insert($db, [
                    'uuid_operation' => $uuidOperation,
                    'idempotency_key' => $idempotencyKey,
                    'operation_type' => 'PACK_PAYMENT',
                    'source_channel' => 'WEB',
                    'source_type' => 'PACK_PAYMENT',
                    'source_id' => $sourceId,
                    'product_type' => 'PACK',
                    'product_code' => $packCode,
                    'product_edition' => null,
                    'classification' => 'BILLABLE',
                    'classification_reason' => 'PACK_FULL_PAYMENT',
                    'status' => 'READY_FOR_PAYMENT',
                    'currency' => 'EUR',
                    'gross_amount' => $this->amount($grossCents),
                    'discount_amount' => $this->amount($discountCents),
                    'net_amount' => $this->amount($netCents),
                    'price_snapshot_json' => $priceSnapshot,
                    'capacity_snapshot_json' => null,
                    'tax_snapshot_json' => $taxSnapshot,
                    'expires_at' => null,
                    'created_by' => $createdBy,
                ]);
                $operation = $this->operations->findByUuid($db, $uuidOperation, true);
                $created = true;
            } catch (\PDOException $exception) {
                if ((string) $exception->getCode() !== '23000') {
                    throw $exception;
                }
                $operation = $this->operations->findByIdempotencyKey(
                    $db,
                    $idempotencyKey,
                    true
                );
                if ($operation === null) {
                    throw $exception;
                }
            }
        }

        if ($operation === null) {
            throw new \RuntimeException('PACK commercial operation could not be staged');
        }

        $this->assertOperationMatches(
            $operation,
            $sourceId,
            $packCode,
            $grossCents,
            $discountCents,
            $netCents,
            $priceSnapshot
        );

        if (trim((string) ($operation['UUID_FACTURA'] ?? '')) !== ''
            && !(new SharedReceiptRuntimePolicy())->enabled()) {
            throw SifException::conflict('PACK purchase is already invoiced');
        }
        // Opt-in fractional PACK may have earlier, already issued F1s.
        // The signed intent and SIF fiscal-family reader (inside locks) are
        // responsible for validating that no covered cent is reissued.

        $uuidOperation = (string) $operation['UUID_OPERATION'];
        $this->ensureParty(
            $db,
            $uuidOperation,
            $partyKey,
            $payer,
            $packCode,
            $this->amount($netCents),
            $packId,
            $idpag,
            $payerSource
        );

        $lineUuids = [];
        foreach ($lineSnapshots as $ordinal => $lineSnapshot) {
            $lineUuids[$ordinal] = $this->ensureLine(
                $db,
                $uuidOperation,
                $partyKey,
                $lineSnapshot,
                $packId,
                $idpag
            );
        }

        return [
            'uuid_operation' => $uuidOperation,
            'operation_created' => $created,
            'uuid_intent' => $this->nullableString($operation['UUID_INTENT'] ?? null),
            'line_uuids_by_ordinal' => $lineUuids,
            'idempotency_key' => $idempotencyKey,
            'source_id' => $sourceId,
        ];
    }

    public function attachIntent(\PDO $db, string $uuidOperation, string $uuidIntent): void
    {
        $this->operations->linkIntent($db, $uuidOperation, $uuidIntent);
        $this->operations->updateStatus($db, $uuidOperation, 'INTENT_CREATED');
    }

    private function ensureParty(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        array $party,
        string $packCode,
        string $amount,
        int $packId,
        int $idpag,
        string $payerSource
    ): void {
        $existing = $this->parties->find($db, $uuidOperation, $partyKey, 'PAYER', true);
        if ($existing !== null) {
            if ((string) $existing['NIF_CIF'] !== $party['nif']
                || (string) $existing['NOM_RAO'] !== $party['name']
                || (string) $existing['PRODUCT_CODE'] !== $packCode
                || !$this->moneyEquals($existing['LINE_AMOUNT'] ?? null, $amount)
            ) {
                throw SifException::conflict(
                    'PACK commercial payer conflicts with authoritative checkout'
                );
            }
            return;
        }

        $this->parties->insert($db, [
            'uuid_operation' => $uuidOperation,
            'party_key' => $partyKey,
            'party_role' => 'PAYER',
            'legacy_person_id' => null,
            'nif_cif' => $party['nif'],
            'nom_rao' => $party['name'],
            'email' => $party['email'],
            'product_code' => $packCode,
            'product_edition' => null,
            'line_amount' => $amount,
            'snapshot_json' => $this->json([
                'source' => $payerSource,
                'bank_holder_verified' => false,
                'pack_id' => $packId,
                'idpag' => $idpag,
            ]),
        ]);
    }

    private function ensureLine(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        array $lineSnapshot,
        int $packId,
        int $idpag
    ): string {
        $ordinal = (int) $lineSnapshot['ordinal'];
        $existing = $this->lines->findByOperationAndOrder(
            $db,
            $uuidOperation,
            $ordinal,
            true
        );

        if ($existing !== null) {
            if ((string) $existing['PRODUCT_TYPE'] !== 'CURS'
                || (string) $existing['PRODUCT_CODE'] !== $lineSnapshot['product_code']
                || (string) $existing['PRODUCT_EDITION'] !== $lineSnapshot['product_edition']
                || (string) $existing['PARTICIPANT_PARTY_KEY'] !== $partyKey
                || !$this->moneyEquals(
                    $existing['GROSS_AMOUNT'] ?? null,
                    $lineSnapshot['gross_amount']
                )
                || !$this->moneyEquals(
                    $existing['DISCOUNT_AMOUNT'] ?? null,
                    $lineSnapshot['discount_amount']
                )
                || !$this->moneyEquals(
                    $existing['NET_AMOUNT'] ?? null,
                    $lineSnapshot['net_amount']
                )
                || (string) $existing['PRICE_RULE_VERSION'] !== 'pack-authoritative-v1'
            ) {
                throw SifException::conflict(
                    'PACK commercial line conflicts with authoritative checkout'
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
            'order' => $ordinal,
            'product_type' => 'CURS',
            'product_code' => $lineSnapshot['product_code'],
            'product_edition' => $lineSnapshot['product_edition'],
            'participant_party_key' => $partyKey,
            'description' => $lineSnapshot['description'],
            'quantity' => '1.00',
            'unit_price' => $lineSnapshot['gross_amount'],
            'gross_amount' => $lineSnapshot['gross_amount'],
            'discount_amount' => $lineSnapshot['discount_amount'],
            'net_amount' => $lineSnapshot['net_amount'],
            'tax_regime' => 'EXEMPT',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
            'price_rule_version' => 'pack-authoritative-v1',
            'snapshot_json' => $this->json([
                'source_type' => $lineSnapshot['source_type'],
                'source_id' => $lineSnapshot['source_id'],
                'pack_id' => $packId,
                'idpag' => $idpag,
                'ordinal' => $ordinal,
                'gross_amount' => $lineSnapshot['gross_amount'],
                'discount_amount' => $lineSnapshot['discount_amount'],
                'net_amount' => $lineSnapshot['net_amount'],
                // Trusted commercial provenance for future exact fractions.
                // Old staged lines without this immutable evidence remain
                // REVIEW rather than silently manufacturing a discount label.
                'discount_origin' => $lineSnapshot['discount_amount'] === '0.00'
                    ? null : 'PACK',
                'discount_text' => $lineSnapshot['discount_amount'] === '0.00'
                    ? null : 'Descompte pack',
            ]),
            'status' => 'READY_FOR_PAYMENT',
        ]);

        return $uuidLine;
    }

    private function assertOperationMatches(
        array $operation,
        string $sourceId,
        string $packCode,
        int $grossCents,
        int $discountCents,
        int $netCents,
        string $priceSnapshot
    ): void {
        if ((string) ($operation['SOURCE_TYPE'] ?? '') !== 'PACK_PAYMENT'
            || (string) ($operation['SOURCE_ID'] ?? '') !== $sourceId
            || (string) ($operation['PRODUCT_TYPE'] ?? '') !== 'PACK'
            || (string) ($operation['PRODUCT_CODE'] ?? '') !== $packCode
            || (string) ($operation['CURRENCY'] ?? '') !== 'EUR'
            || !$this->moneyEquals($operation['GROSS_AMOUNT'] ?? null, $this->amount($grossCents))
            || !$this->moneyEquals(
                $operation['DISCOUNT_AMOUNT'] ?? null,
                $this->amount($discountCents)
            )
            || !$this->moneyEquals($operation['NET_AMOUNT'] ?? null, $this->amount($netCents))
            || $this->canonicalJson((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''))
                !== $this->canonicalJson($priceSnapshot)
        ) {
            throw SifException::conflict(
                'PACK commercial operation conflicts with authoritative checkout'
            );
        }
    }

    private function orderedItems(array $items): array
    {
        if ($items === []) {
            throw SifException::validation('Missing PACK items');
        }
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw SifException::validation('Invalid PACK item');
            }
        }

        usort($items, static fn (array $left, array $right): int =>
            (int) ($left['ordinal'] ?? 0) <=> (int) ($right['ordinal'] ?? 0)
        );

        $expected = 1;
        foreach ($items as $item) {
            $ordinal = $this->positiveInt($item['ordinal'] ?? null, 'PACK item ordinal');
            if ($ordinal !== $expected) {
                throw SifException::validation(
                    'PACK item ordinals must be contiguous from 1'
                );
            }
            $expected++;
        }

        return $items;
    }

    private function assertBillingMatchesInscription(array $party, array $inscription): void
    {
        $name = trim(
            (string) ($inscription['NOM'] ?? '')
            . ' '
            . (string) ($inscription['COGNOMS'] ?? '')
        );
        $nif = trim((string) ($inscription['DNI'] ?? $inscription['NIF'] ?? ''));
        if ($name === ''
            || $nif === ''
            || $name !== $party['name']
            || $this->canonicalNif($nif) !== $this->canonicalNif($party['nif'])
        ) {
            throw SifException::conflict(
                'PACK billing does not match inscription fiscal receiver'
            );
        }
    }

    private function billingParty(array $billing): array
    {
        $name = trim((string) ($billing['name'] ?? $billing['NOM'] ?? ''));
        $nif = trim((string) ($billing['nif'] ?? $billing['NIF'] ?? $billing['DNI'] ?? ''));
        if ($name === '' || $nif === '') {
            throw SifException::validation('PACK billing name and NIF are required');
        }

        $email = trim((string) ($billing['email'] ?? $billing['CORREU'] ?? ''));

        return [
            'name' => $name,
            'nif' => $nif,
            'email' => $email === '' ? null : $email,
        ];
    }

    private function canonicalNif(string $nif): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($nif)));
    }

    private function requiredArray(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            throw SifException::validation('Missing PACK ' . $key);
        }

        return $value;
    }

    private function positiveInt(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return (int) $raw;
    }

    private function positiveCents(mixed $value, string $label): int
    {
        $cents = $this->nonNegativeCents($value, $label);
        if ($cents <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return $cents;
    }

    private function nonNegativeCents(mixed $value, string $label): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid ' . $label);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        $normalize = static function (mixed $value): ?string {
            if (!is_string($value) && !is_int($value)) return null;
            $raw = trim((string) $value);
            if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $raw)) {
                return null;
            }
            [$whole, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
            return $whole . '.' . str_pad($decimals, 2, '0', STR_PAD_RIGHT);
        };
        $a = $normalize($left);
        return $a !== null && $a === $normalize($right);
    }

    private function json(array $value): string
    {
        return json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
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
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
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

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}
