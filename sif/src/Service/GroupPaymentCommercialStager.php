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

    public function stage(\PDO $db, array $snapshot, string $requestedAmount, string $createdBy): array
    {
        $responsible = $this->requiredArray($snapshot, 'responsible');
        $items = $this->requiredArray($snapshot, 'items');
        $payment = $this->requiredArray($snapshot, 'payment');
        if ($items === []) {
            throw SifException::validation('GRUP commercial staging requires participants');
        }

        $idpag = $this->positiveInt($payment['idpag'] ?? null, 'group payment.idpag');
        $requested = $this->money($requestedAmount, 'group requested amount');

        usort($items, static fn (array $a, array $b): int =>
            (int) (($a['inscription']['ID'] ?? 0)) <=> (int) (($b['inscription']['ID'] ?? 0))
        );

        $totalCents = 0;
        $paidBeforeCents = 0;
        $lineData = [];
        foreach ($items as $index => $item) {
            $inscription = $this->requiredArray($item, 'inscription');
            $course = $this->requiredArray($item, 'course');
            $inscriptionId = $this->positiveInt($inscription['ID'] ?? null, 'group inscription.ID');
            if ($this->positiveInt($inscription['IDPAG'] ?? $idpag, 'group inscription.IDPAG') !== $idpag) {
                throw SifException::conflict('Group inscription IDPAG mismatch');
            }

            $lineTotal = $this->money($inscription['A_PAGAR'] ?? null, 'group inscription total');
            $paid = $this->money($inscription['PAGAMENT'] ?? '0.00', 'group inscription paid');
            if ($this->cents($paid) > $this->cents($lineTotal)) {
                throw SifException::conflict('Group inscription paid amount exceeds total');
            }

            $base = isset($inscription['IMPORT_BASE'])
                ? $this->money($inscription['IMPORT_BASE'], 'group inscription base')
                : $lineTotal;
            $discount = isset($inscription['DESC_IMPORT'])
                ? $this->money($inscription['DESC_IMPORT'], 'group inscription discount')
                : number_format((float) $base - (float) $lineTotal, 2, '.', '');
            if ($this->cents($base) - $this->cents($discount) !== $this->cents($lineTotal)) {
                throw SifException::conflict('Group line base/discount/total do not reconcile');
            }

            $courseCode = trim((string) ($inscription['CURS'] ?? ''));
            $courseTitle = trim((string) ($course['NOM_CURS'] ?? ''));
            $year = $this->positiveInt($inscription['ANY'] ?? null, 'group inscription.ANY');
            $month = trim((string) ($inscription['MES'] ?? ''));
            if ($courseCode === '' || $courseTitle === '' || $month === '') {
                throw SifException::validation('Incomplete group course identity');
            }

            $participantName = trim(
                (string) ($inscription['NOM'] ?? '') . ' ' . (string) ($inscription['COGNOMS'] ?? '')
            );
            $participantNif = trim((string) ($inscription['DNI'] ?? ''));
            if ($participantName === '' || $participantNif === '') {
                throw SifException::validation('Incomplete group participant identity');
            }

            $totalCents += $this->cents($lineTotal);
            $paidBeforeCents += $this->cents($paid);
            $lineData[] = [
                'ordinal' => $index + 1,
                'inscription_id' => $inscriptionId,
                'product_code' => $courseCode,
                'product_edition' => $year . '/' . str_pad($month, 2, '0', STR_PAD_LEFT),
                'description' => 'Grup ' . $courseTitle . ' - ' . $participantName,
                'gross' => $base,
                'discount' => $discount,
                'net' => $lineTotal,
                'participant_nif' => $participantNif,
                'participant_name' => $participantName,
                'participant_email' => trim((string) ($inscription['CORREU'] ?? '')),
            ];
        }

        $pendingCents = $totalCents - $paidBeforeCents;
        $requestedCents = $this->cents($requested);
        if ($pendingCents <= 0 || $requestedCents <= 0 || $requestedCents > $pendingCents) {
            throw SifException::conflict('Invalid group payment against current pending balance');
        }

        $obligationKey = 'UC016|GRUP_OBLIGATION|IDPAG:' . $idpag;
        $obligation = $this->operations->findByIdempotencyKey($db, $obligationKey, true);
        if ($obligation === null) {
            $uuid = $this->uuids->generate();
            $discountCents = array_sum(array_map(
                fn (array $line): int => $this->cents($line['discount']),
                $lineData
            ));
            $this->operations->insert($db, [
                'uuid_operation' => $uuid,
                'idempotency_key' => $obligationKey,
                'operation_type' => 'GROUP_OBLIGATION',
                'source_channel' => 'WEB',
                'source_type' => 'GRUP',
                'source_id' => (string) $idpag,
                'product_type' => 'GRUP',
                'product_code' => 'GRUP-' . $idpag,
                'product_edition' => null,
                'classification' => 'BILLABLE',
                'classification_reason' => 'GROUP_FULL_OBLIGATION',
                'status' => 'READY_FOR_PAYMENT',
                'currency' => 'EUR',
                'gross_amount' => $this->amount($totalCents + $discountCents),
                'discount_amount' => $this->amount($discountCents),
                'net_amount' => $this->amount($totalCents),
                'price_snapshot_json' => $this->json([
                    'idpag' => $idpag,
                    'total' => $this->amount($totalCents),
                    'lines' => $lineData,
                ]),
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
            $obligation = $this->operations->findByUuid($db, $uuid, true);
        }

        if ($obligation === null
            || (string) ($obligation['SOURCE_TYPE'] ?? '') !== 'GRUP'
            || (string) ($obligation['SOURCE_ID'] ?? '') !== (string) $idpag
            || !$this->moneyEquals($obligation['NET_AMOUNT'] ?? null, $this->amount($totalCents))
        ) {
            throw SifException::conflict('Group obligation conflicts with authoritative snapshot');
        }

        $uuidObligation = (string) $obligation['UUID_OPERATION'];
        $payerNif = trim((string) ($responsible['DNI'] ?? ''));
        $payerName = trim(
            (string) ($responsible['NOM'] ?? '') . ' ' . (string) ($responsible['COGNOMS'] ?? '')
        );
        if ($payerNif === '' || $payerName === '') {
            throw SifException::validation('Group responsible identity is incomplete');
        }
        $payerKey = 'group-payer:' . hash('sha256', strtoupper($payerNif));
        if ($this->parties->find($db, $uuidObligation, $payerKey, 'PAYER', true) === null) {
            $this->parties->insert($db, [
                'uuid_operation' => $uuidObligation,
                'party_key' => $payerKey,
                'party_role' => 'PAYER',
                'legacy_person_id' => null,
                'nif_cif' => $payerNif,
                'nom_rao' => $payerName,
                'email' => trim((string) ($responsible['CORREU'] ?? '')) ?: null,
                'product_code' => 'GRUP-' . $idpag,
                'product_edition' => null,
                'line_amount' => $this->amount($totalCents),
                'snapshot_json' => $this->json(['idpag' => $idpag]),
            ]);
        }

        $lineUuids = [];
        foreach ($lineData as $line) {
            $participantKey = 'group-participant:' . hash(
                'sha256',
                strtoupper($line['participant_nif']) . '|' . $line['inscription_id']
            );
            if ($this->parties->find($db, $uuidObligation, $participantKey, 'PARTICIPANT', true) === null) {
                $this->parties->insert($db, [
                    'uuid_operation' => $uuidObligation,
                    'party_key' => $participantKey,
                    'party_role' => 'PARTICIPANT',
                    'legacy_person_id' => null,
                    'nif_cif' => $line['participant_nif'],
                    'nom_rao' => $line['participant_name'],
                    'email' => $line['participant_email'] ?: null,
                    'product_code' => $line['product_code'],
                    'product_edition' => $line['product_edition'],
                    'line_amount' => $line['net'],
                    'snapshot_json' => $this->json(['inscription_id' => $line['inscription_id']]),
                ]);
            }

            $existing = $this->lines->findByOperationAndOrder(
                $db,
                $uuidObligation,
                $line['ordinal'],
                true
            );
            if ($existing === null) {
                $uuidLine = $this->uuids->generate();
                $this->lines->insert($db, [
                    'uuid_line' => $uuidLine,
                    'uuid_operation' => $uuidObligation,
                    'parent_uuid_line' => null,
                    'line_type' => 'PRODUCT',
                    'order' => $line['ordinal'],
                    'product_type' => 'CURS',
                    'product_code' => $line['product_code'],
                    'product_edition' => $line['product_edition'],
                    'participant_party_key' => $participantKey,
                    'description' => $line['description'],
                    'quantity' => '1.00',
                    'unit_price' => $line['gross'],
                    'gross_amount' => $line['gross'],
                    'discount_amount' => $line['discount'],
                    'net_amount' => $line['net'],
                    'tax_regime' => 'EXEMPT',
                    'tax_rate' => '0.00',
                    'tax_amount' => '0.00',
                    'exemption_reason' => 'E1',
                    'price_rule_version' => 'group-obligation-v1',
                    'snapshot_json' => $this->json(['inscription_id' => $line['inscription_id']]),
                    'status' => 'READY_FOR_PAYMENT',
                ]);
            } else {
                if (!$this->moneyEquals($existing['NET_AMOUNT'] ?? null, $line['net'])) {
                    throw SifException::conflict('Group commercial line amount changed');
                }
                $uuidLine = (string) $existing['UUID_LINE'];
            }
            $lineUuids[$line['inscription_id']] = $uuidLine;
        }

        $eventSourceId = 'IDPAG:' . $idpag . '|PAID_BEFORE:' . $paidBeforeCents;
        $eventKey = 'UC016|GRUP_PAYMENT|' . $eventSourceId;
        $event = $this->operations->findByIdempotencyKey($db, $eventKey, true);
        if ($event === null) {
            $uuidEvent = $this->uuids->generate();
            $this->operations->insert($db, [
                'uuid_operation' => $uuidEvent,
                'idempotency_key' => $eventKey,
                'operation_type' => 'GROUP_PAYMENT',
                'source_channel' => 'WEB',
                'source_type' => 'GRUP_PAYMENT',
                'source_id' => $eventSourceId,
                'product_type' => 'GRUP',
                'product_code' => 'GRUP-' . $idpag,
                'product_edition' => null,
                'classification' => 'PAYMENT',
                'classification_reason' => 'GROUP_PAYMENT_EVENT',
                'status' => 'READY_FOR_PAYMENT',
                'currency' => 'EUR',
                'gross_amount' => $requested,
                'discount_amount' => '0.00',
                'net_amount' => $requested,
                'price_snapshot_json' => $this->json([
                    'idpag' => $idpag,
                    'paid_before' => $this->amount($paidBeforeCents),
                    'pending_before' => $this->amount($pendingCents),
                    'requested' => $requested,
                ]),
                'capacity_snapshot_json' => null,
                'tax_snapshot_json' => null,
                'expires_at' => null,
                'created_by' => $createdBy,
            ]);
            $event = $this->operations->findByUuid($db, $uuidEvent, true);
        }

        if ($event === null || !$this->moneyEquals($event['NET_AMOUNT'] ?? null, $requested)) {
            throw SifException::conflict('Group payment event conflicts with current pending state');
        }

        return [
            'uuid_obligation' => $uuidObligation,
            'uuid_payment_event' => (string) $event['UUID_OPERATION'],
            'uuid_intent' => trim((string) ($event['UUID_INTENT'] ?? '')) ?: null,
            'line_uuids_by_inscription' => $lineUuids,
            'idpag' => $idpag,
            'paid_before' => $this->amount($paidBeforeCents),
            'pending_before' => $this->amount($pendingCents),
            'requested_amount' => $requested,
            'event_source_id' => $eventSourceId,
            'invoice_uuid' => trim((string) ($obligation['UUID_FACTURA'] ?? '')) ?: null,
        ];
    }

    public function attachIntent(\PDO $db, string $uuidPaymentEvent, string $uuidIntent): void
    {
        $this->operations->linkIntent($db, $uuidPaymentEvent, $uuidIntent);
        $this->operations->updateStatus($db, $uuidPaymentEvent, 'INTENT_CREATED');
    }

    private function requiredArray(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if (!is_array($value)) {
            throw SifException::validation('Missing group snapshot ' . $key);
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

    private function money(mixed $value, string $label): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid ' . $label);
        }
        $normalized = number_format((float) $value, 2, '.', '');
        if ((float) $normalized < 0) {
            throw SifException::validation('Invalid ' . $label);
        }
        return $normalized;
    }

    private function cents(string $value): int
    {
        return (int) round((float) $value * 100);
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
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
}
