<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\OperationLineInvoiceLinkRepository;

final class GroupInvoiceCommercialStager
{
    private CommercialOperationRepository $operations;
    private CommercialOperationPartyRepository $parties;
    private CommercialOperationLineRepository $lines;
    private InvoiceBeforePaymentCoverageRepository $beforePaymentCoverage;
    private OperationLineInvoiceLinkRepository $operationLineLinks;

    public function __construct(
        private UuidGenerator $uuids,
        ?CommercialOperationRepository $operations = null,
        ?CommercialOperationPartyRepository $parties = null,
        ?CommercialOperationLineRepository $lines = null,
        ?InvoiceBeforePaymentCoverageRepository $beforePaymentCoverage = null,
        ?OperationLineInvoiceLinkRepository $operationLineLinks = null
    ) {
        $this->operations = $operations ?? new CommercialOperationRepository();
        $this->parties = $parties ?? new CommercialOperationPartyRepository();
        $this->lines = $lines ?? new CommercialOperationLineRepository();
        $this->beforePaymentCoverage = $beforePaymentCoverage
            ?? new InvoiceBeforePaymentCoverageRepository();
        $this->operationLineLinks = $operationLineLinks
            ?? new OperationLineInvoiceLinkRepository();
    }

    public function stageAndEnrich(
        \PDO $db,
        array $snapshot,
        array $invoicePayload,
        int $idpag,
        bool $allowSharedPartialCoverage = false,
        string $sourceChannel = 'REDSYS'
    ): array {
        if ($idpag <= 0 || !in_array($sourceChannel, ['REDSYS','INTRANET'], true)) {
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
            // Preserve UC-087 main's participant-capacity preflight before creating
            // a new fiscal commercial operation. This is not a browser-derived scope.
            $participantDocuments = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw SifException::validation('Invalid group participant snapshot');
                }
                $inscription = $this->requiredArray($item, 'inscription');
                $participantDocuments[] = trim((string) ($inscription['DNI'] ?? ''));
            }
            CommercialOperationPartyDocumentCapacityGuard::assertParticipantsFit($db, $participantDocuments);
            $uuidOperation = $this->uuids->generate();
            try {
                $this->operations->insert($db, [
                    'uuid_operation' => $uuidOperation,
                    'idempotency_key' => $idempotencyKey,
                    'operation_type' => 'GROUP_INVOICE',
                    'source_channel' => $sourceChannel,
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

        $this->ensureResponsible($db, $uuidOperation, $responsible, $invoicePayload, $idpag, $snapshot);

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

        // The legacy reuse gate requires one fully covered F1. For the
        // explicit Redsys shared-receipt path, a locked fiscal-family route
        // instead decides how an existing partial F1 is collected and how
        // only uncovered cents are issued. Manual/legacy callers keep the
        // strict preinvoice guard by default.
        if ($allowSharedPartialCoverage) {
            Uc004MultilineCommercialBinding::bindStaged($db,$uuidOperation,'GRUP',$idpag);
            // A legacy preinvoice claim outside this immutable commercial
            // fiscal family must never be silently ignored. The shared
            // planner may split existing coverage only if its original
            // per-enrollment links are already attributable to this operation.
            $this->assertSharedClaimsBelongToFiscalFamily(
                $db,
                $uuidOperation,
                $invoicePayload
            );
        } else {
            $this->reuseBeforePaymentInvoiceIfCovered(
                $db,
                $uuidOperation,
                $invoicePayload
            );
        }

        return $invoicePayload;
    }

    /**
     * A partial existing invoice is not a license to bypass an unrelated
     * invoice-before-payment claim. The receipt router will lock and price
     * these same operation_line_invoice_link records before settlement.
     */
    private function assertSharedClaimsBelongToFiscalFamily(
        \PDO $db,
        string $uuidOperation,
        array $invoicePayload
    ): void {
        $relations = $invoicePayload['relations'] ?? null;
        if (!is_array($relations) || $relations === []) {
            throw SifException::validation('Shared group preinvoice requires enrollment relations');
        }
        $claims = $this->beforePaymentCoverage->findClaims($db, $relations);
        if ($claims === []) {
            return;
        }
        if (!$db->inTransaction()) {
            throw SifException::conflict('Shared preinvoice check requires locked transaction');
        }
        $linked = $db->prepare(
            "SELECT l.UUID_LINE
             FROM operation_line_invoice_link l
             JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
               AND fl.UUID_FACTURA = ?
               AND fl.SOURCE_TYPE = 'INSCRIPCIO'
               AND fl.SOURCE_ID = ?
               AND l.LINK_TYPE = 'MATERIALISED_AS'
             LIMIT 1 FOR UPDATE"
        );
        $seen = [];
        foreach ($claims as $claim) {
            $id = $this->positiveInt(
                $claim['SOURCE_ID'] ?? null,
                'claimed group enrollment'
            );
            $invoice = trim((string) ($claim['UUID_FACTURA'] ?? ''));
            if ($invoice === '' || isset($seen[$id])) {
                throw SifException::conflict('Invalid duplicated shared group preinvoice claim');
            }
            $seen[$id] = true;
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$invoice)!==null){
                $a=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$invoice);
                $member=$a['targets']['M:'.$id]??null;
                if($member===null)throw SifException::conflict('UC004 group claim has no signed member');
                Uc004MultilineCommercialBinding::assertLinked($db,$a,$uuidOperation,'GRUP',$member['idpag']);
                continue;
            }
            $linked->execute([$uuidOperation, $invoice, $id]);
            if ($linked->fetchColumn() === false) {
                throw SifException::conflict(
                    'Group preinvoice claim is outside the locked commercial fiscal family'
                );
            }
            $linked->closeCursor();
        }
    }

    private function reuseBeforePaymentInvoiceIfCovered(
        \PDO $db,
        string $uuidOperation,
        array $invoicePayload
    ): void {
        $relations = $invoicePayload['relations'] ?? [];
        if (!is_array($relations) || $relations === []) {
            throw SifException::validation(
                'Group commercial staging requires invoice relations'
            );
        }

        $claims = $this->beforePaymentCoverage->findClaims($db, $relations);
        if ($claims === []) {
            return;
        }

        $sourceIds = [];
        foreach ((array) ($invoicePayload['lines'] ?? []) as $line) {
            if (!is_array($line)
                || strtoupper(trim((string) ($line['source_type'] ?? ''))) !== 'INSCRIPCIO'
            ) {
                throw SifException::conflict(
                    'Group before-payment reuse requires one INSCRIPCIO source per line'
                );
            }
            $sourceId = $this->positiveInt(
                $line['source_id'] ?? null,
                'group invoice line source_id'
            );
            if (isset($sourceIds[$sourceId])) {
                throw SifException::conflict(
                    'Group before-payment reuse has duplicate inscription coverage'
                );
            }
            $sourceIds[$sourceId] = true;
        }

        if (count($claims) !== count($sourceIds)) {
            throw SifException::conflict(
                'Group has partial invoice-before-payment coverage and requires reconciliation'
            );
        }

        $invoiceUuids = [];
        $claimedIds = [];
        foreach ($claims as $claim) {
            $sourceId = $this->positiveInt(
                $claim['SOURCE_ID'] ?? null,
                'invoice-before-payment source ID'
            );
            $uuidFactura = trim((string) ($claim['UUID_FACTURA'] ?? ''));
            if ($uuidFactura === '') {
                throw SifException::conflict(
                    'Invoice-before-payment coverage has no invoice UUID'
                );
            }
            $claimedIds[$sourceId] = true;
            $invoiceUuids[$uuidFactura] = true;
        }

        if (array_keys($claimedIds) !== array_keys($sourceIds)) {
            $expected = array_keys($sourceIds);
            $actual = array_keys($claimedIds);
            sort($expected, SORT_NUMERIC);
            sort($actual, SORT_NUMERIC);
            if ($expected !== $actual) {
                throw SifException::conflict(
                    'Group invoice-before-payment coverage does not match all participants'
                );
            }
        }

        if (count($invoiceUuids) !== 1) {
            throw SifException::conflict(
                'Group participants are covered by multiple before-payment invoices'
            );
        }
        $uuidFactura = (string) array_key_first($invoiceUuids);

        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, EMESA_ABANS_COBRAMENT, ESTAT_FACTURA,
                    TIPUS_SERIE, TIPUS_FACTURA,
                    BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_ADRECA,
                    BILLING_CP, BILLING_POBLACIO, BILLING_PROVINCIA, BILLING_PAIS,
                    IMPORT_BASE, DESC_IMPORT, BASE_IMPOSABLE, IVA_REGIM,
                    IVA_PCT, IVA_IMPORT, CAUSA_EXEMPCIO_NO_SUBJECTA, TOTAL
             FROM factura
             WHERE UUID_FACTURA = ?
             FOR UPDATE'
        );
        $stmt->execute([$uuidFactura]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($invoice === false
            || (int) ($invoice['EMESA_ABANS_COBRAMENT'] ?? 0) !== 1
            || strtoupper(trim((string) ($invoice['ESTAT_FACTURA'] ?? ''))) !== 'ISSUED'
        ) {
            throw SifException::conflict(
                'Group before-payment coverage references a non-payable invoice'
            );
        }

        $billing = $this->requiredArray($invoicePayload, 'billing');
        $totals = $this->requiredArray($invoicePayload, 'totals');
        $headerMatches = (string) ($invoice['TIPUS_SERIE'] ?? '') === (string) ($invoicePayload['series'] ?? '')
            && (string) ($invoice['TIPUS_FACTURA'] ?? '') === (string) ($invoicePayload['type'] ?? '')
            && trim((string) ($invoice['BILLING_NOM_RAO'] ?? ''))
                === trim((string) ($billing['name'] ?? ''))
            && $this->canonicalNif((string) ($invoice['BILLING_NIF_CIF'] ?? ''))
                === $this->canonicalNif((string) ($billing['nif'] ?? ''))
            && trim((string) ($invoice['BILLING_ADRECA'] ?? ''))
                === trim((string) ($billing['address'] ?? ''))
            && trim((string) ($invoice['BILLING_CP'] ?? ''))
                === trim((string) ($billing['cp'] ?? ''))
            && trim((string) ($invoice['BILLING_POBLACIO'] ?? ''))
                === trim((string) ($billing['city'] ?? ''))
            && trim((string) ($invoice['BILLING_PROVINCIA'] ?? ''))
                === trim((string) ($billing['province'] ?? ''))
            && strtoupper(trim((string) ($invoice['BILLING_PAIS'] ?? 'ES')))
                === strtoupper(trim((string) ($billing['country'] ?? 'ES')))
            && $this->moneyEquals($invoice['IMPORT_BASE'] ?? null, $totals['import_base'] ?? null)
            && $this->moneyEquals($invoice['DESC_IMPORT'] ?? null, $totals['discount'] ?? '0.00')
            && $this->moneyEquals($invoice['BASE_IMPOSABLE'] ?? null, $totals['taxable_base'] ?? null)
            && strtoupper(trim((string) ($invoice['IVA_REGIM'] ?? '')))
                === strtoupper(trim((string) ($totals['iva_regim'] ?? 'EXEMPT')))
            && $this->moneyEquals($invoice['IVA_PCT'] ?? null, $totals['iva_pct'] ?? '0.00')
            && $this->moneyEquals($invoice['IVA_IMPORT'] ?? null, $totals['iva_import'] ?? '0.00')
            && strtoupper(trim((string) ($invoice['CAUSA_EXEMPCIO_NO_SUBJECTA'] ?? '')))
                === strtoupper(trim((string) ($totals['exemption_reason'] ?? '')))
            && $this->moneyEquals($invoice['TOTAL'] ?? null, $totals['total'] ?? null);

        if (!$headerMatches) {
            throw SifException::conflict(
                'Group before-payment invoice does not match current obligation'
            );
        }

        $rels = $db->prepare(
            "SELECT SOURCE_ID
             FROM fact_rels
             WHERE UUID_FACTURA = ?
               AND SOURCE_TYPE = 'INSCRIPCIO'
               AND RELATION_TYPE = 'ORIGIN'
             ORDER BY SOURCE_ID"
        );
        $rels->execute([$uuidFactura]);
        $invoiceOrigins = array_map(
            'intval',
            $rels->fetchAll(\PDO::FETCH_COLUMN) ?: []
        );
        $expectedOrigins = array_keys($sourceIds);
        sort($expectedOrigins, SORT_NUMERIC);
        sort($invoiceOrigins, SORT_NUMERIC);
        if ($invoiceOrigins !== $expectedOrigins) {
            throw SifException::conflict(
                'Group before-payment invoice covers a different participant set'
            );
        }

        foreach ((array) $invoicePayload['lines'] as $line) {
            $sourceId = (int) $line['source_id'];
            $uuidOperationLine = trim((string) ($line['uuid_operation_line'] ?? ''));
            if ($uuidOperationLine === '') {
                throw SifException::conflict(
                    'Group commercial line UUID is missing during before-payment reuse'
                );
            }

            $lineStmt = $db->prepare(
                "SELECT ID, CONCEPTE, QUANTITAT, PREU_UNITARI, IMPORT_BASE,
                        DESC_IMPORT, BASE_IMPOSABLE, IVA_REGIM, IVA_PCT,
                        IVA_IMPORT, CAUSA_EXEMPCIO_NO_SUBJECTA, TOTAL
                 FROM factura_linia
                 WHERE UUID_FACTURA = ?
                   AND SOURCE_TYPE = 'INSCRIPCIO'
                   AND SOURCE_ID = ?
                 ORDER BY ID"
            );
            $lineStmt->execute([$uuidFactura, $sourceId]);
            $invoiceLines = $lineStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $existingLine = $invoiceLines[0] ?? null;
            $lineMatches = is_array($existingLine)
                && trim((string) ($existingLine['CONCEPTE'] ?? ''))
                    === trim((string) ($line['concept'] ?? ''))
                && $this->moneyEquals($existingLine['QUANTITAT'] ?? null, $line['quantity'] ?? null)
                && $this->moneyEquals($existingLine['PREU_UNITARI'] ?? null, $line['unit_price'] ?? null)
                && $this->moneyEquals(
                    $existingLine['IMPORT_BASE'] ?? null,
                    $line['import_base'] ?? $line['base'] ?? null
                )
                && $this->moneyEquals(
                    $existingLine['DESC_IMPORT'] ?? null,
                    $line['discount_amount'] ?? '0.00'
                )
                && $this->moneyEquals(
                    $existingLine['BASE_IMPOSABLE'] ?? null,
                    $line['taxable_base'] ?? $line['base'] ?? null
                )
                && strtoupper(trim((string) ($existingLine['IVA_REGIM'] ?? '')))
                    === strtoupper(trim((string) ($line['iva_regim'] ?? 'EXEMPT')))
                && $this->moneyEquals($existingLine['IVA_PCT'] ?? null, $line['iva_pct'] ?? '0.00')
                && $this->moneyEquals($existingLine['IVA_IMPORT'] ?? null, $line['iva_import'] ?? '0.00')
                && strtoupper(trim((string) ($existingLine['CAUSA_EXEMPCIO_NO_SUBJECTA'] ?? '')))
                    === strtoupper(trim((string) ($line['exemption_reason'] ?? '')))
                && $this->moneyEquals($existingLine['TOTAL'] ?? null, $line['total'] ?? null);

            if (count($invoiceLines) !== 1 || !$lineMatches) {
                throw SifException::conflict(
                    'Group before-payment invoice line does not match commercial participant'
                );
            }

            $this->operationLineLinks->link(
                $db,
                $uuidOperationLine,
                (int) $invoiceLines[0]['ID'],
                (string) $line['total']
            );
        }

        $this->operations->linkInvoice($db, $uuidOperation, $uuidFactura);
    }

    private function ensureResponsible(
        \PDO $db,
        string $uuidOperation,
        array $responsible,
        array $invoicePayload,
        int $idpag,
        array $snapshot
    ): void {
        $billing = $this->requiredArray($invoicePayload, 'billing');
        $fiscalName = trim((string) ($billing['name'] ?? ''));
        $fiscalNif = trim((string) ($billing['nif'] ?? ''));
        if ($fiscalName === '' || $fiscalNif === '') {
            throw SifException::validation('Missing group billing receiver');
        }

        $snapshotName = trim(
            (string) ($responsible['NOM'] ?? '')
            . ' '
            . (string) ($responsible['COGNOMS'] ?? '')
        );
        $snapshotNif = trim((string) ($responsible['DNI'] ?? ''));
        if ($snapshotName === '' || $snapshotNif === '') {
            throw SifException::conflict('Group operational responsible has incomplete identity');
        }
        $confirmedFiscal = $snapshot['confirmed_billing'] ?? null;
        if ($confirmedFiscal !== null) {
            // Never turn a corrected invoice recipient into the group
            // responsible or bank payer by overwriting the commercial party.
            if (!is_array($confirmedFiscal) || $confirmedFiscal !== $billing) {
                throw SifException::conflict('Group confirmed billing differs from fiscal invoice payload');
            }
        } elseif ($snapshotName !== $fiscalName
            || $this->canonicalNif($snapshotNif) !== $this->canonicalNif($fiscalNif)) {
            throw SifException::conflict(
                'Group responsible does not match invoice billing receiver'
            );
        }
        $name = $snapshotName;
        $nif = $snapshotNif;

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

        $email = trim((string) ($responsible['CORREU'] ?? ''));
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
        $participantSnapshot = CommercialParticipantDocumentEvidence::freeze([
            'source' => 'legacy_inscripcions',
            'source_id' => $inscriptionId,
        ], $inscription, $inscriptionId);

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
                'snapshot_json' => $this->json($participantSnapshot),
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
        if ($participant !== null) {
            CommercialParticipantDocumentEvidence::assertMatches(
                $participant['SNAPSHOT_JSON'] ?? null, $participantSnapshot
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
                // Frozen textual provenance is needed to issue a later
                // fraction with the same discount, never guessed from WEB.
                'discount_origin' => $discount === '0.00'
                    ? null : (string) ($invoiceLine['discount_origin'] ?? ''),
                'discount_text' => $discount === '0.00'
                    ? null : (string) ($invoiceLine['discount_text'] ?? ''),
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
        // Invoice/source and enrollment IDs are literal positive integers.
        // Converting an overlarge number, float or leading-zero alias would
        // silently connect a different enrollment to fiscal coverage.
        if (is_int($value)) {
            if ($value > 0) return $value;
        } elseif (is_string($value)
            && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && (string) (int) $value === $value) {
            return (int) $value;
        }
        throw SifException::validation('Invalid ' . $label);
    }

    private function money(mixed $value, string $label): string
    {
        // Commercial and fiscal money may only be validated in exact cents.
        // PDO DECIMAL fields are strings; floats would lose source precision.
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid ' . $label);
        }
        try {
            $cents = \Prisma\Sif\Domain\DecimalAmount::cents($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid ' . $label);
        }
        if ($cents < 0) {
            throw SifException::validation('Invalid ' . $label);
        }
        return \Prisma\Sif\Domain\DecimalAmount::format($cents);
    }

    private function positiveMoney(mixed $value, string $label): string
    {
        $amount = $this->money($value, $label);
        if (\Prisma\Sif\Domain\DecimalAmount::cents($amount) <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }
        return $amount;
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        if ((!is_string($left) && !is_int($left))
            || (!is_string($right) && !is_int($right))) {
            return false;
        }
        try {
            return \Prisma\Sif\Domain\DecimalAmount::cents($left)
                === \Prisma\Sif\Domain\DecimalAmount::cents($right);
        } catch (\InvalidArgumentException) {
            return false;
        }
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

