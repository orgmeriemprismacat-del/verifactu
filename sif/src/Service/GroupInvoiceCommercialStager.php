<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;

final class GroupInvoiceCommercialStager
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

    public function stageAndEnrich(
        \PDO $db,
        array $snapshot,
        array $invoicePayload,
        int $idpag
    ): array {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid group IDPAG');
        }

        $responsible = $this->requiredArray($snapshot, 'responsible');
        $items = $this->requiredArray($snapshot, 'items');
        $invoiceLines = $invoicePayload['lines'] ?? null;
        if (!is_array($invoiceLines) || $invoiceLines === [] || count($invoiceLines) !== count($items)) {
            throw SifException::conflict(
                'Group commercial snapshot and invoice lines do not have the same cardinality'
            );
        }

        $totals = $this->requiredArray($invoicePayload, 'totals');
        $gross = $this->money($totals['import_base'] ?? null, 'group gross amount');
        $discount = $this->money($totals['discount'] ?? '0.00', 'group discount amount');
        $net = $this->positiveMoney($totals['total'] ?? null, 'group net amount');

        $sourceId = 'IDPAG:' . $idpag;
        $idempotencyKey = 'UC016|GROUP_INVOICE|' . $sourceId;
        $priceSnapshot = $this->json([
            'source' => 'legacy_group_authoritative_snapshot',
            'idpag' => $idpag,
            'gross_amount' => $gross,
            'discount_amount' => $discount,
            'net_amount' => $net,
            'line_count' => count($invoiceLines),
        ]);
        $taxSnapshot = $this->json([
            'regime' => 'EXEMPT',
            'rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
        ]);

        $operation = $this->operations->findByIdempotencyKey($db, $idempotencyKey, true);
        if ($operation === null) {
            $uuidOperation = $this->uuids->generate();
            try {
                $this->operations->insert($db, [
                    'uuid_operation' => $uuidOperation,
                    'idempotency_key' => $idempotencyKey,
                    'operation_type' => 'GROUP_INVOICE',
                    'source_channel' => 'REDSYS',
                    'source_type' => 'GRUP_INVOICE',
                    'source_id' => $sourceId,
                    'product_type' => 'GRUP',
                    'product_code' => 'GRUP-' . $idpag,
                    'product_edition' => null,
                    'classification' => 'BILLABLE',
                    'classification_reason' => 'GROUP_OBLIGATION',
                    'status' => 'READY_FOR_INVOICE',
                    'currency' => 'EUR',
                    'gross_amount' => $gross,
                    'discount_amount' => $discount,
                    'net_amount' => $net,
                    'price_snapshot_json' => $priceSnapshot,
                    'capacity_snapshot_json' => null,
                    'tax_snapshot_json' => $taxSnapshot,
                    'expires_at' => null,
                    'created_by' => (string) ($invoicePayload['created_by'] ?? 'redsys-group'),
                ]);
                $operation = $this->operations->findByUuid($db, $uuidOperation, true);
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

        $this->assertOperationMatches($operation, $sourceId, $gross, $discount, $net, $priceSnapshot);
        $uuidOperation = (string) $operation['UUID_OPERATION'];

        $this->ensureResponsible($db, $uuidOperation, $responsible, $invoicePayload, $idpag);

        $lineUuids = [];
        foreach ($invoiceLines as $index => $invoiceLine) {
            if (!is_array($invoiceLine)) {
                throw SifException::validation('Invalid group invoice line');
            }
            $sourceInscriptionId = $this->positiveInt(
                $invoiceLine['source_id'] ?? null,
                'group invoice line source_id'
            );
            $item = $this->itemForInscription($items, $sourceInscriptionId);
            $lineUuids[$index] = $this->ensureParticipantAndLine(
                $db,
                $uuidOperation,
                $index + 1,
                $item,
                $invoiceLine,
                $sourceInscriptionId
            );
        }

        $invoicePayload['uuid_operation'] = $uuidOperation;
        foreach ($lineUuids as $index => $uuidLine) {
            $invoicePayload['lines'][$index]['uuid_operation_line'] = $uuidLine;
        }

        return $invoicePayload;
    }

    private function ensureResponsible(
        \PDO $db,
        string $uuidOperation,
        array $responsible,
        array $invoicePayload,
        int $idpag
    ): void {
        $billing = $this->requiredArray($invoicePayload, 'billing');
        $name = trim((string) ($billing['name'] ?? ''));
        $nif = trim((string) ($billing['nif'] ?? ''));
        if ($name === '' || $nif === '') {
            throw SifException::validation('Missing group billing receiver');
        }

        $snapshotName = trim(
            (string) ($responsible['NOM'] ?? '')
            . ' '
            . (string) ($responsible['COGNOMS'] ?? '')
        );
        $snapshotNif = trim((string) ($responsible['DNI'] ?? ''));
        if ($snapshotName !== $name || $this->canonicalNif($snapshotNif) !== $this->canonicalNif($nif)) {
            throw SifException::conflict(
                'Group responsible does not match invoice billing receiver'
            );
        }

        $partyKey = 'group-responsible-idpag:' . $idpag;
        $existing = $this->parties->find($db, $uuidOperation, $partyKey, 'PAYER', true);
        if ($existing !== null) {
            if ((string) $existing['NIF_CIF'] !== $nif
                || (string) $existing['NOM_RAO'] !== $name
            ) {
                throw SifException::conflict(
                    'Group responsible party conflicts with authoritative snapshot'
                );
            }
            return;
        }

        $email = trim((string) ($billing['email'] ?? ''));
        $this->parties->insert($db, [
            'uuid_operation' => $uuidOperation,
            'party_key' => $partyKey,
            'party_role' => 'PAYER',
            'legacy_person_id' => null,
            'nif_cif' => $nif,
            'nom_rao' => $name,
            'email' => $email === '' ? null : $email,
            'product_code' => 'GRUP-' . $idpag,
            'product_edition' => null,
            'line_amount' => (string) ($invoicePayload['totals']['total'] ?? '0.00'),
            'snapshot_json' => $this->json([
                'source' => 'legacy_respGrups',
                'idpag' => $idpag,
            ]),
        ]);
    }

    private function ensureParticipantAndLine(
        \PDO $db,
        string $uuidOperation,
        int $ordinal,
        array $item,
        array $invoiceLine,
        int $inscriptionId
    ): string {
        $inscription = $this->requiredArray($item, 'inscription');
        $course = $this->requiredArray($item, 'course');

        $name = trim(
            (string) ($inscription['NOM'] ?? '')
            . ' '
            . (string) ($inscription['COGNOMS'] ?? '')
        );
        $nif = trim((string) ($inscription['DNI'] ?? ''));
        if ($name === '' || $nif === '') {
            throw SifException::validation('Missing group participant identity');
        }

        $courseCode = trim((string) ($inscription['CURS'] ?? ''));
        $year = $this->positiveInt($inscription['ANY'] ?? null, 'group inscription.ANY');
        $month = trim((string) ($inscription['MES'] ?? ''));
        $courseTitle = trim((string) ($course['NOM_CURS'] ?? $course['TITOL'] ?? ''));
        if ($courseCode === '' || $month === '' || $courseTitle === '') {
            throw SifException::validation('Missing group course identity');
        }

        $edition = $year . '/' . str_pad($month, 2, '0', STR_PAD_LEFT);
        $participantKey = 'legacy-inscription:' . $inscriptionId;
        $lineTotal = $this->positiveMoney($invoiceLine['total'] ?? null, 'group line total');

        $participant = $this->parties->find(
            $db,
            $uuidOperation,
            $participantKey,
            'PARTICIPANT',
            true
        );
        if ($participant === null) {
            $email = trim((string) ($inscription['CORREU'] ?? ''));
            $this->parties->insert($db, [
                'uuid_operation' => $uuidOperation,
                'party_key' => $participantKey,
                'party_role' => 'PARTICIPANT',
                'legacy_person_id' => null,
                'nif_cif' => $nif,
                'nom_rao' => $name,
                'email' => $email === '' ? null : $email,
                'product_code' => $courseCode,
                'product_edition' => $edition,
                'line_amount' => $lineTotal,
                'snapshot_json' => $this->json([
                    'source' => 'legacy_inscripcions',
                    'source_id' => $inscriptionId,
                ]),
            ]);
        } elseif ((string) $participant['NIF_CIF'] !== $nif
            || (string) $participant['NOM_RAO'] !== $name
            || (string) $participant['PRODUCT_CODE'] !== $courseCode
            || (string) $participant['PRODUCT_EDITION'] !== $edition
            || !$this->moneyEquals($participant['LINE_AMOUNT'] ?? null, $lineTotal)
        ) {
            throw SifException::conflict(
                'Group participant conflicts with authoritative snapshot'
            );
        }

        $existing = $this->lines->findByOperationAndOrder($db, $uuidOperation, $ordinal, true);
        $gross = $this->money($invoiceLine['import_base'] ?? null, 'group line gross');
        $discount = $this->money($invoiceLine['discount_amount'] ?? '0.00', 'group line discount');

        if ($existing !== null) {
            if ((string) $existing['PRODUCT_CODE'] !== $courseCode
                || (string) $existing['PRODUCT_EDITION'] !== $edition
                || (string) $existing['PARTICIPANT_PARTY_KEY'] !== $participantKey
                || !$this->moneyEquals($existing['GROSS_AMOUNT'] ?? null, $gross)
                || !$this->moneyEquals($existing['DISCOUNT_AMOUNT'] ?? null, $discount)
                || !$this->moneyEquals($existing['NET_AMOUNT'] ?? null, $lineTotal)
                || (string) $existing['PRICE_RULE_VERSION'] !== 'legacy-group-v1'
            ) {
                throw SifException::conflict(
                    'Group commercial line conflicts with authoritative snapshot'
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
            'product_code' => $courseCode,
            'product_edition' => $edition,
            'participant_party_key' => $participantKey,
            'description' => $courseTitle . ' - ' . $name,
            'quantity' => '1.00',
            'unit_price' => $gross,
            'gross_amount' => $gross,
            'discount_amount' => $discount,
            'net_amount' => $lineTotal,
            'tax_regime' => 'EXEMPT',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
            'price_rule_version' => 'legacy-group-v1',
            'snapshot_json' => $this->json([
                'source_type' => 'INSCRIPCIO',
                'source_id' => $inscriptionId,
                'ordinal' => $ordinal,
                'idpag' => (int) ($inscription['IDPAG'] ?? 0),
            ]),
            'status' => 'READY_FOR_INVOICE',
        ]);

        return $uuidLine;
    }

    private function itemForInscription(array $items, int $inscriptionId): array
    {
        $matches = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                throw SifException::validation('Invalid group item snapshot');
            }
            if ((int) ($item['inscription']['ID'] ?? 0) === $inscriptionId) {
                $matches[] = $item;
            }
        }

        if (count($matches) !== 1) {
            throw SifException::conflict(
                'Group invoice line cannot be matched uniquely to an inscription'
            );
        }

        return $matches[0];
    }

    private function assertOperationMatches(
        array $operation,
        string $sourceId,
        string $gross,
        string $discount,
        string $net,
        string $priceSnapshot
    ): void {
        if ((string) ($operation['SOURCE_TYPE'] ?? '') !== 'GRUP_INVOICE'
            || (string) ($operation['SOURCE_ID'] ?? '') !== $sourceId
            || (string) ($operation['PRODUCT_TYPE'] ?? '') !== 'GRUP'
            || (string) ($operation['CURRENCY'] ?? '') !== 'EUR'
            || !$this->moneyEquals($operation['GROSS_AMOUNT'] ?? null, $gross)
            || !$this->moneyEquals($operation['DISCOUNT_AMOUNT'] ?? null, $discount)
            || !$this->moneyEquals($operation['NET_AMOUNT'] ?? null, $net)
            || $this->canonicalJson((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''))
                !== $this->canonicalJson($priceSnapshot)
        ) {
            throw SifException::conflict(
                'Group commercial operation conflicts with authoritative snapshot'
            );
        }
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

    private function money(mixed $value, string $label): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid ' . $label);
        }

        $amount = number_format((float) $value, 2, '.', '');
        if ((float) $amount < 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return $amount;
    }

    private function positiveMoney(mixed $value, string $label): string
    {
        $amount = $this->money($value, $label);
        if ((float) $amount <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return $amount;
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        return is_numeric($left)
            && is_numeric($right)
            && number_format((float) $left, 2, '.', '')
                === number_format((float) $right, 2, '.', '');
    }

    private function canonicalNif(string $nif): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($nif)));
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
}
