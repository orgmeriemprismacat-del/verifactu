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
            throw SifException::validation('Invalid GRUP IDPAG');
        }

        $responsible = $this->requiredArray($snapshot, 'responsible');
        $billing = $this->requiredArray($snapshot, 'billing');
        $items = $this->requiredArray($snapshot, 'items');
        if ($items === []) {
            throw SifException::validation('GRUP commercial staging requires participants');
        }

        $expectedAmount = $this->positiveMoney($expectedAmount, 'GRUP expected amount');
        $paidBefore = $this->nonNegativeMoney(
            $snapshot['payment']['paid_before'] ?? '0.00',
            'GRUP paid before'
        );
        if ($paidBefore !== '0.00') {
            throw SifException::conflict(
                'Partially paid GRUP requires reconciliation before SIF checkout'
            );
        }

        $sourceId = 'IDPAG:' . $idpag . '|PAID_BEFORE:0';
        $idempotencyKey = 'UC016|GROUP_PAYMENT|' . $sourceId;
        $payerKey = 'responsible-nif-sha256:' . hash(
            'sha256',
            $this->canonicalNif((string) ($billing['nif'] ?? ''))
        );

        $totalCents = 0;
        $lineSnapshots = [];
        $ordinal = 1;

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw SifException::validation('Invalid GRUP item');
            }
            $inscription = $this->requiredArray($item, 'inscription');
            $course = $this->requiredArray($item, 'course');

            $inscriptionId = $this->positiveInt(
                $inscription['ID'] ?? null,
                'GRUP inscription.ID'
            );
            $itemIdpag = $this->positiveInt(
                $inscription['IDPAG'] ?? null,
                'GRUP inscription.IDPAG'
            );
            if ($itemIdpag !== $idpag) {
                throw SifException::conflict('GRUP item IDPAG mismatch');
            }

            $amount = $this->positiveMoney(
                $inscription['TOTAL'] ?? $inscription['A_PAGAR'] ?? null,
                'GRUP item amount'
            );
            $amountCents = $this->moneyToCents($amount);
            $paid = $this->nonNegativeMoney(
                $inscription['PAGAMENT'] ?? '0.00',
                'GRUP item paid'
            );
            if ($paid !== '0.00') {
                throw SifException::conflict(
                    'Partially paid GRUP item requires reconciliation'
                );
            }

            $courseCode = trim((string) ($inscription['CURS'] ?? ''));
            $year = $this->positiveInt($inscription['ANY'] ?? null, 'GRUP inscription.ANY');
            $month = trim((string) ($inscription['MES'] ?? ''));
            $courseTitle = trim((string) ($course['NOM_CURS'] ?? ''));
            $participantName = trim(
                (string) ($inscription['NOM'] ?? '')
                . ' '
                . (string) ($inscription['COGNOMS'] ?? '')
            );
            $participantNif = trim((string) ($inscription['DNI'] ?? ''));
            if ($courseCode === '' || $month === '' || $courseTitle === ''
                || $participantName === '' || $participantNif === ''
            ) {
                throw SifException::validation('Incomplete GRUP participant snapshot');
            }

            $participantKey = 'inscription:' . $inscriptionId;
            $lineSnapshots[] = [
                'ordinal' => $ordinal++,
                'inscription_id' => $inscriptionId,
                'participant_key' => $participantKey,
                'participant_name' => $participantName,
                'participant_nif' => $participantNif,
                'participant_email' => trim((string) ($inscription['CORREU'] ?? '')),
                'product_code' => $courseCode,
                'product_edition' => $year . '/' . str_pad($month, 2, '0', STR_PAD_LEFT),
                'description' => 'Grup ' . $courseTitle . ' - ' . $participantName,
                'amount' => $amount,
            ];
            $totalCents += $amountCents;
        }

        if ($this->amount($totalCents) !== $expectedAmount) {
            throw SifException::conflict(
                'GRUP commercial total does not match expected Redsys amount'
            );
        }

        $priceSnapshot = $this->json([
            'source' => 'group_authoritative_checkout',
            'idpag' => $idpag,
            'paid_before' => '0.00',
            'net_amount' => $expectedAmount,
            'participants' => array_map(
                static fn (array $line): array => [
                    'ordinal' => $line['ordinal'],
                    'inscription_id' => $line['inscription_id'],
                    'amount' => $line['amount'],
                ],
                $lineSnapshots
            ),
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
                    'product_code' => 'GRUP-' . $idpag,
                    'product_edition' => null,
                    'classification' => 'BILLABLE',
                    'classification_reason' => 'GROUP_FULL_PENDING_PAYMENT',
                    'status' => 'READY_FOR_PAYMENT',
                    'currency' => 'EUR',
                    'gross_amount' => $expectedAmount,
                    'discount_amount' => '0.00',
                    'net_amount' => $expectedAmount,
                    'price_snapshot_json' => $priceSnapshot,
                    'capacity_snapshot_json' => null,
                    'tax_snapshot_json' => $this->json([
                        'regime' => 'EXEMPT',
                        'rate' => '0.00',
                        'tax_amount' => '0.00',
                        'exemption_reason' => 'E1',
                    ]),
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
            throw new \RuntimeException('GRUP commercial operation could not be staged');
        }
        if ((string) ($operation['SOURCE_TYPE'] ?? '') !== 'GROUP_PAYMENT'
            || (string) ($operation['SOURCE_ID'] ?? '') !== $sourceId
            || !$this->moneyEquals($operation['NET_AMOUNT'] ?? null, $expectedAmount)
            || $this->canonicalJson((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''))
                !== $this->canonicalJson($priceSnapshot)
        ) {
            throw SifException::conflict(
                'GRUP commercial operation conflicts with authoritative checkout'
            );
        }
        if (trim((string) ($operation['UUID_FACTURA'] ?? '')) !== '') {
            throw SifException::conflict('GRUP payment event is already invoiced');
        }

        $uuidOperation = (string) $operation['UUID_OPERATION'];
        $this->ensureParty(
            $db,
            $uuidOperation,
            $payerKey,
            'PAYER',
            null,
            $this->billingName($billing),
            (string) ($billing['nif'] ?? ''),
            (string) ($billing['email'] ?? ''),
            $expectedAmount,
            ['source' => 'respGrups', 'idpag' => $idpag]
        );

        $lineUuids = [];
        foreach ($lineSnapshots as $line) {
            $this->ensureParty(
                $db,
                $uuidOperation,
                $line['participant_key'],
                'PARTICIPANT',
                $line['inscription_id'],
                $line['participant_name'],
                $line['participant_nif'],
                $line['participant_email'],
                $line['amount'],
                ['source' => 'inscripcions', 'source_id' => $line['inscription_id']]
            );
            $lineUuids[$line['ordinal']] = $this->ensureLine(
                $db,
                $uuidOperation,
                $line
            );
        }

        return [
            'uuid_operation' => $uuidOperation,
            'operation_created' => $created,
            'uuid_intent' => $this->nullableString($operation['UUID_INTENT'] ?? null),
            'line_uuids_by_ordinal' => $lineUuids,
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
        ?int $legacyPersonId,
        string $name,
        string $nif,
        string $email,
        string $amount,
        array $snapshot
    ): void {
        $existing = $this->parties->find($db, $uuidOperation, $partyKey, $role, true);
        if ($existing !== null) {
            if ((string) $existing['NIF_CIF'] !== $nif
                || (string) $existing['NOM_RAO'] !== $name
                || !$this->moneyEquals($existing['LINE_AMOUNT'] ?? null, $amount)
            ) {
                throw SifException::conflict('GRUP commercial party snapshot conflict');
            }
            return;
        }

        $this->parties->insert($db, [
            'uuid_operation' => $uuidOperation,
            'party_key' => $partyKey,
            'party_role' => $role,
            'legacy_person_id' => $legacyPersonId,
            'nif_cif' => $nif,
            'nom_rao' => $name,
            'email' => trim($email) === '' ? null : trim($email),
            'product_code' => 'GRUP',
            'product_edition' => null,
            'line_amount' => $amount,
            'snapshot_json' => $this->json($snapshot),
        ]);
    }

    private function ensureLine(\PDO $db, string $uuidOperation, array $line): string
    {
        $existing = $this->lines->findByOperationAndOrder(
            $db,
            $uuidOperation,
            (int) $line['ordinal'],
            true
        );
        if ($existing !== null) {
            if ((string) $existing['PRODUCT_TYPE'] !== 'CURS'
                || (string) $existing['PRODUCT_CODE'] !== $line['product_code']
                || (string) $existing['PRODUCT_EDITION'] !== $line['product_edition']
                || (string) $existing['PARTICIPANT_PARTY_KEY'] !== $line['participant_key']
                || !$this->moneyEquals($existing['NET_AMOUNT'] ?? null, $line['amount'])
            ) {
                throw SifException::conflict('GRUP commercial line snapshot conflict');
            }
            return (string) $existing['UUID_LINE'];
        }

        $uuidLine = $this->uuids->generate();
        $this->lines->insert($db, [
            'uuid_line' => $uuidLine,
            'uuid_operation' => $uuidOperation,
            'parent_uuid_line' => null,
            'line_type' => 'PRODUCT',
            'order' => (int) $line['ordinal'],
            'product_type' => 'CURS',
            'product_code' => $line['product_code'],
            'product_edition' => $line['product_edition'],
            'participant_party_key' => $line['participant_key'],
            'description' => $line['description'],
            'quantity' => '1.00',
            'unit_price' => $line['amount'],
            'gross_amount' => $line['amount'],
            'discount_amount' => '0.00',
            'net_amount' => $line['amount'],
            'tax_regime' => 'EXEMPT',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
            'price_rule_version' => 'group-authoritative-v1',
            'snapshot_json' => $this->json([
                'source_type' => 'INSCRIPCIO',
                'source_id' => $line['inscription_id'],
                'ordinal' => $line['ordinal'],
                'amount' => $line['amount'],
            ]),
            'status' => 'READY_FOR_PAYMENT',
        ]);

        return $uuidLine;
    }

    private function billingName(array $billing): string
    {
        $name = trim((string) ($billing['name'] ?? ''));
        $nif = trim((string) ($billing['nif'] ?? ''));
        if ($name === '' || $nif === '') {
            throw SifException::validation('GRUP billing name and NIF are required');
        }

        return $name;
    }

    private function canonicalNif(string $nif): string
    {
        $nif = strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($nif)));
        if ($nif === '') {
            throw SifException::validation('GRUP billing NIF is required');
        }

        return $nif;
    }

    private function requiredArray(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            throw SifException::validation('Missing GRUP ' . $key);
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

    private function positiveMoney(mixed $value, string $label): string
    {
        $money = $this->nonNegativeMoney($value, $label);
        if ($money === '0.00') {
            throw SifException::validation('Invalid ' . $label);
        }

        return $money;
    }

    private function nonNegativeMoney(mixed $value, string $label): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid ' . $label);
        }
        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros
            . '.'
            . str_pad($decimals, 2, '0');
    }

    private function moneyToCents(string $value): int
    {
        [$euros, $decimals] = array_pad(explode('.', $value, 2), 2, '0');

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
        ksort($decoded);

        return json_encode(
            $decoded,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}
