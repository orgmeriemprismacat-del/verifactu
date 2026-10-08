<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;

final class GroupPaymentCommercialStager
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
            throw SifException::validation('Invalid group IDPAG');
        }

        $responsible = $this->requiredArray($snapshot, 'responsible');
        $items = $this->orderedItems($this->requiredArray($snapshot, 'items'));
        if ($items === []) {
            throw SifException::validation('Group commercial staging requires participants');
        }

        $payer = $this->responsibleParty($responsible);
        $payerKey = 'legacy-nif-sha256:' . hash(
            'sha256',
            $this->canonicalNif($payer['nif'])
        );
        $expectedCents = $this->positiveCents($expectedAmount, 'group expected amount');

        $grossCents = 0;
        $discountCents = 0;
        $netCents = 0;
        $lineSnapshots = [];

        foreach ($items as $ordinal => $item) {
            $inscription = $this->requiredArray($item, 'inscription');
            $course = $this->requiredArray($item, 'course');

            $itemIdpag = $this->positiveInt(
                $inscription['IDPAG'] ?? $inscription['idpag'] ?? null,
                'group inscription.IDPAG'
            );
            if ($itemIdpag !== $idpag) {
                throw SifException::conflict(
                    'Group inscription IDPAG does not match commercial purchase'
                );
            }
            if (strtoupper(trim((string) ($inscription['TIPUS_INSC'] ?? ''))) !== 'G') {
                throw SifException::conflict(
                    'Group commercial staging requires TIPUS_INSC=G'
                );
            }

            $paidCents = $this->nonNegativeCents(
                $inscription['PAGAMENT'] ?? '0.00',
                'group inscription payment'
            );
            if ($paidCents !== 0) {
                throw SifException::conflict(
                    'Partially paid group requires reconciliation before SIF cutover'
                );
            }

            $relatedInvoice = $inscription['FACTURA_RELACIONADA']
                ?? $inscription['factura_relacionada']
                ?? null;
            if ($relatedInvoice !== null
                && trim((string) $relatedInvoice) !== ''
                && is_numeric($relatedInvoice)
                && (int) $relatedInvoice > 0
            ) {
                throw SifException::conflict(
                    'Group inscription already has legacy invoice relation'
                );
            }

            $inscriptionId = $this->positiveInt(
                $inscription['ID'] ?? $inscription['id'] ?? null,
                'group inscription.ID'
            );
            $courseCode = trim((string) ($inscription['CURS'] ?? $inscription['curs'] ?? ''));
            $year = $this->positiveInt(
                $inscription['ANY'] ?? $inscription['any'] ?? null,
                'group inscription.ANY'
            );
            $month = trim((string) ($inscription['MES'] ?? $inscription['mes'] ?? ''));
            $courseTitle = trim((string) (
                $course['NOM_CURS'] ?? $course['TITOL'] ?? $course['title'] ?? ''
            ));
            if ($courseCode === '' || $month === '' || $courseTitle === '') {
                throw SifException::validation('Incomplete group course identity');
            }

            $participant = $this->participantParty($inscription);
            $participantKey = 'legacy-inscription:' . $inscriptionId
                . ':nif-sha256:'
                . hash('sha256', $this->canonicalNif($participant['nif']));
            $amounts = $this->lineAmounts($inscription);

            $grossCents += $amounts['gross_cents'];
            $discountCents += $amounts['discount_cents'];
            $netCents += $amounts['net_cents'];

            $lineSnapshots[] = [
                'ordinal' => $ordinal + 1,
                'inscription_id' => $inscriptionId,
                'product_code' => $courseCode,
                'product_edition' => $year . '/' . str_pad($month, 2, '0', STR_PAD_LEFT),
                'description' => 'Grup ' . $courseTitle . ' - ' . $participant['name'],
                'participant' => $participant,
                'participant_key' => $participantKey,
                'gross_amount' => $this->amount($amounts['gross_cents']),
                'discount_amount' => $this->amount($amounts['discount_cents']),
                'net_amount' => $this->amount($amounts['net_cents']),
            ];
        }

        if ($netCents !== $expectedCents) {
            throw SifException::conflict(
                'Group commercial total does not match expected payment amount'
            );
        }

        $sourceId = 'IDPAG:' . $idpag;
        $idempotencyKey = 'GROUP_PAYMENT|IDPAG:' . $idpag;
        $priceSnapshot = $this->json([
            'source' => 'group_authoritative_checkout',
            'idpag' => $idpag,
            'gross_amount' => $this->amount($grossCents),
            'discount_amount' => $this->amount($discountCents),
            'net_amount' => $this->amount($netCents),
            'items' => array_map(
                static fn (array $line): array => [
                    'ordinal' => $line['ordinal'],
                    'inscription_id' => $line['inscription_id'],
                    'product_code' => $line['product_code'],
                    'product_edition' => $line['product_edition'],
                    'gross_amount' => $line['gross_amount'],
                    'discount_amount' => $line['discount_amount'],
                    'net_amount' => $line['net_amount'],
                ],
                $lineSnapshots
            ),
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
                    'operation_type' => 'GROUP_PAYMENT',
                    'source_channel' => 'WEB',
                    'source_type' => 'GROUP_PAYMENT',
                    'source_id' => $sourceId,
                    'product_type' => 'GRUP',
                    'product_code' => 'IDPAG-' . $idpag,
                    'product_edition' => null,
                    'classification' => 'BILLABLE',
                    'classification_reason' => 'GROUP_FULL_PAYMENT',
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
            throw new \RuntimeException('Group commercial operation could not be staged');
        }

        $this->assertOperationMatches(
            $operation,
            $sourceId,
            $grossCents,
            $discountCents,
            $netCents,
            $priceSnapshot
        );

        if (trim((string) ($operation['UUID_FACTURA'] ?? '')) !== '') {
            throw SifException::conflict('Group purchase is already invoiced');
        }

        $uuidOperation = (string) $operation['UUID_OPERATION'];
        $this->ensureParty(
            $db,
            $uuidOperation,
            $payerKey,
            'PAYER',
            $payer,
            null,
            $this->amount($netCents),
            [
                'source' => 'group_responsible',
                'idpag' => $idpag,
            ]
        );

        $lineUuids = [];
        foreach ($lineSnapshots as $lineSnapshot) {
            $this->ensureParty(
                $db,
                $uuidOperation,
                $lineSnapshot['participant_key'],
                'PARTICIPANT',
                $lineSnapshot['participant'],
                $lineSnapshot['product_code'],
                $lineSnapshot['net_amount'],
                [
                    'source' => 'group_inscription',
                    'idpag' => $idpag,
                    'inscription_id' => $lineSnapshot['inscription_id'],
                ]
            );

            $lineUuids[(int) $lineSnapshot['ordinal']] = $this->ensureLine(
                $db,
                $uuidOperation,
                $lineSnapshot,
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
        string $role,
        array $party,
        ?string $productCode,
        string $amount,
        array $snapshot
    ): void {
        $existing = $this->parties->find($db, $uuidOperation, $partyKey, $role, true);
        if ($existing !== null) {
            if ((string) $existing['NIF_CIF'] !== $party['nif']
                || (string) $existing['NOM_RAO'] !== $party['name']
                || $this->nullableString($existing['PRODUCT_CODE'] ?? null) !== $productCode
                || !$this->moneyEquals($existing['LINE_AMOUNT'] ?? null, $amount)
            ) {
                throw SifException::conflict(
                    'Group commercial party conflicts with authoritative checkout'
                );
            }
            return;
        }

        $this->parties->insert($db, [
            'uuid_operation' => $uuidOperation,
            'party_key' => $partyKey,
            'party_role' => $role,
            'legacy_person_id' => null,
            'nif_cif' => $party['nif'],
            'nom_rao' => $party['name'],
            'email' => $party['email'],
            'product_code' => $productCode,
            'product_edition' => null,
            'line_amount' => $amount,
            'snapshot_json' => $this->json($snapshot),
        ]);
    }

    private function ensureLine(
        \PDO $db,
        string $uuidOperation,
        array $line,
        int $idpag
    ): string {
        $ordinal = (int) $line['ordinal'];
        $existing = $this->lines->findByOperationAndOrder(
            $db,
            $uuidOperation,
            $ordinal,
            true
        );

        if ($existing !== null) {
            if ((string) $existing['PRODUCT_TYPE'] !== 'CURS'
                || (string) $existing['PRODUCT_CODE'] !== $line['product_code']
                || (string) $existing['PRODUCT_EDITION'] !== $line['product_edition']
                || (string) $existing['PARTICIPANT_PARTY_KEY'] !== $line['participant_key']
                || !$this->moneyEquals($existing['GROSS_AMOUNT'] ?? null, $line['gross_amount'])
                || !$this->moneyEquals(
                    $existing['DISCOUNT_AMOUNT'] ?? null,
                    $line['discount_amount']
                )
                || !$this->moneyEquals($existing['NET_AMOUNT'] ?? null, $line['net_amount'])
                || (string) $existing['PRICE_RULE_VERSION'] !== 'group-authoritative-v1'
            ) {
                throw SifException::conflict(
                    'Group commercial line conflicts with authoritative checkout'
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
            'product_code' => $line['product_code'],
            'product_edition' => $line['product_edition'],
            'participant_party_key' => $line['participant_key'],
            'description' => $line['description'],
            'quantity' => '1.00',
            'unit_price' => $line['gross_amount'],
            'gross_amount' => $line['gross_amount'],
            'discount_amount' => $line['discount_amount'],
            'net_amount' => $line['net_amount'],
            'tax_regime' => 'EXEMPT',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
            'price_rule_version' => 'group-authoritative-v1',
            'snapshot_json' => $this->json([
                'source_type' => 'INSCRIPCIO',
                'source_id' => $line['inscription_id'],
                'idpag' => $idpag,
                'ordinal' => $ordinal,
                'gross_amount' => $line['gross_amount'],
                'discount_amount' => $line['discount_amount'],
                'net_amount' => $line['net_amount'],
            ]),
            'status' => 'READY_FOR_PAYMENT',
        ]);

        return $uuidLine;
    }

    private function assertOperationMatches(
        array $operation,
        string $sourceId,
        int $grossCents,
        int $discountCents,
        int $netCents,
        string $priceSnapshot
    ): void {
        if ((string) ($operation['SOURCE_TYPE'] ?? '') !== 'GROUP_PAYMENT'
            || (string) ($operation['SOURCE_ID'] ?? '') !== $sourceId
            || (string) ($operation['PRODUCT_TYPE'] ?? '') !== 'GRUP'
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
                'Group commercial operation conflicts with authoritative checkout'
            );
        }
    }

    private function orderedItems(array $items): array
    {
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw SifException::validation('Invalid group snapshot item');
            }
        }

        $hasOrdinals = array_reduce(
            $items,
            static fn (bool $has, array $item): bool =>
                $has || array_key_exists('ordinal', $item),
            false
        );
        if (!$hasOrdinals) {
            return array_values($items);
        }

        foreach ($items as $item) {
            if (!array_key_exists('ordinal', $item)) {
                throw SifException::validation(
                    'Group snapshot mixes items with and without ordinal'
                );
            }
        }

        usort(
            $items,
            static fn (array $left, array $right): int =>
                (int) $left['ordinal'] <=> (int) $right['ordinal']
        );

        foreach ($items as $index => $item) {
            $ordinal = $this->positiveInt(
                $item['ordinal'] ?? null,
                'group item ordinal'
            );
            if ($ordinal !== $index + 1) {
                throw SifException::validation(
                    'Group item ordinals must be contiguous from 1'
                );
            }
        }

        return array_values($items);
    }

    private function responsibleParty(array $responsible): array
    {
        $name = trim(
            (string) ($responsible['NOM'] ?? '')
            . ' '
            . (string) ($responsible['COGNOMS'] ?? '')
        );
        $nif = trim((string) ($responsible['DNI'] ?? $responsible['NIF'] ?? ''));
        $email = trim((string) ($responsible['CORREU'] ?? $responsible['email'] ?? ''));
        if ($name === '' || $nif === '') {
            throw SifException::validation('Group responsible name and NIF are required');
        }

        return [
            'name' => $name,
            'nif' => $nif,
            'email' => $email === '' ? null : $email,
        ];
    }

    private function participantParty(array $inscription): array
    {
        $name = trim(
            (string) ($inscription['NOM'] ?? '')
            . ' '
            . (string) ($inscription['COGNOMS'] ?? '')
        );
        $nif = trim((string) ($inscription['DNI'] ?? $inscription['NIF'] ?? ''));
        $email = trim((string) ($inscription['CORREU'] ?? $inscription['email'] ?? ''));
        if ($name === '' || $nif === '') {
            throw SifException::validation('Group participant name and NIF are required');
        }

        return [
            'name' => $name,
            'nif' => $nif,
            'email' => $email === '' ? null : $email,
        ];
    }

    private function lineAmounts(array $inscription): array
    {
        $netCents = $this->nonNegativeCents(
            $inscription['TOTAL']
                ?? $inscription['total']
                ?? $inscription['A_PAGAR']
                ?? null,
            'group line total'
        );
        if ($netCents <= 0) {
            throw SifException::validation('Group line total must be positive');
        }

        $explicitBase = $inscription['IMPORT_BASE']
            ?? $inscription['import_base']
            ?? $inscription['BASE']
            ?? null;
        $explicitDiscount = $inscription['DESC_IMPORT']
            ?? $inscription['discount_amount']
            ?? null;

        if ($explicitBase === null || trim((string) $explicitBase) === '') {
            return [
                'gross_cents' => $netCents,
                'discount_cents' => 0,
                'net_cents' => $netCents,
            ];
        }

        $grossCents = $this->nonNegativeCents($explicitBase, 'group line base');
        $discountCents = $explicitDiscount === null || trim((string) $explicitDiscount) === ''
            ? $grossCents - $netCents
            : $this->nonNegativeCents($explicitDiscount, 'group line discount');

        if ($grossCents < $netCents
            || $discountCents < 0
            || $grossCents - $discountCents !== $netCents
        ) {
            throw SifException::conflict('Group line commercial amounts are inconsistent');
        }

        return [
            'gross_cents' => $grossCents,
            'discount_cents' => $discountCents,
            'net_cents' => $netCents,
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
            throw SifException::validation('Missing group ' . $key);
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
        return is_numeric($left)
            && is_numeric($right)
            && number_format((float) $left, 2, '.', '')
                === number_format((float) $right, 2, '.', '');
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
