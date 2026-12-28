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
        string $sourceChannel = 'REDSYS',
        ?array $fiscalScope = null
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
        $priceSnapshot = $this->priceSnapshot($idpag, $gross, $discount, $net, count($invoiceLines));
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

        $uuidOperation = (string) $operation['UUID_OPERATION'];
        if (($operation['CLASSIFICATION_REASON'] ?? null) === 'RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION') {
            $byId = $this->assertScopedGroup($db,$operation,$snapshot,$invoicePayload,$idpag,$allowSharedPartialCoverage,$fiscalScope);
            $lineUuids = [];
            foreach ($invoiceLines as $index=>$line) {
                $id=$this->positiveInt($line['source_id'] ?? null,'group invoice line source_id');
                $lineUuids[$index]=$byId[$id] ?? throw SifException::conflict('Group commercial scoped line is missing');
            }
        } else {
            $netOnly = $this->assertOperationMatches(
                $operation, $sourceId, $gross, $discount, $net, $priceSnapshot,
                $snapshot, $invoiceLines, $idpag, $allowSharedPartialCoverage
            );
            if ($netOnly) {
                // Validate every pre-existing member and payer before binding any
                // fiscal coverage. This is a read of the original commercial
                // representation, never an update to historical price evidence.
                $this->assertExistingMembers($db, $operation, $snapshot, $invoicePayload, $idpag, true);
            }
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
                    $sourceInscriptionId,
                    false,
                    $netOnly
                );
            }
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

    /** Same commercial admission as staging, but without creating a row,
     * claiming a participant, reserving a number or modifying old evidence. */
    public function assertExistingSnapshot(
        \PDO $db, array $snapshot, array $invoicePayload, int $idpag, ?array $fiscalScope = null
    ): void {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Group commercial preflight requires transaction');
        }
        $sourceId = 'IDPAG:' . $idpag;
        $operation = $this->operations->findByIdempotencyKey($db, 'UC016|GROUP_INVOICE|' . $sourceId, true);
        $bySource = $this->operations->findBySource($db, 'GRUP_INVOICE', $sourceId, true);
        if ($operation === null && $bySource === []) {
            return;
        }
        if ($operation === null || count($bySource) !== 1
            || $bySource[0]['UUID_OPERATION'] !== $operation['UUID_OPERATION']) {
            throw SifException::conflict('Group commercial operation identity conflicts with authoritative snapshot');
        }
        if (($operation['CLASSIFICATION_REASON'] ?? null) === 'RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION') {
            $this->assertScopedGroup($db,$operation,$snapshot,$invoicePayload,$idpag,true,$fiscalScope);
            return;
        }
        $lines = $this->requiredArray($invoicePayload, 'lines');
        $totals = $this->requiredArray($invoicePayload, 'totals');
        $gross = $this->money($totals['import_base'] ?? null, 'group gross amount');
        $discount = $this->money($totals['discount'] ?? '0.00', 'group discount amount');
        $net = $this->positiveMoney($totals['total'] ?? null, 'group net amount');
        $netOnly = $this->assertOperationMatches(
            $operation, $sourceId, $gross, $discount, $net,
            $this->priceSnapshot($idpag, $gross, $discount, $net, count($lines)),
            $snapshot, $lines, $idpag, true
        );
        $this->assertExistingMembers($db, $operation, $snapshot, $invoicePayload, $idpag, $netOnly);
    }

    /** UC088 staged the educational family on WEB without making an
     * immutable payer part of the commercial line. Reuse its original line
     * keys under its own provenance rules rather than translating them into
     * UC016 legacy payer/participant records. */
    private function assertScopedGroup(
        \PDO $db,array $op,array $snapshot,array $payload,int $idpag,bool $allowShared,
        ?array $fiscalScope
    ): array {
        if (!$allowShared || getenv('SIF_ENV')!=='development' || !ManualLinkedRuntime::fenceEnabled()) {
            throw SifException::conflict('Group commercial scoped owner is not qualified');
        }
        $lines=$this->requiredArray($payload,'lines');
        $totals=$this->requiredArray($payload,'totals');
        $gross=$this->money($totals['import_base'] ?? null,'group gross amount');
        $discount=$this->money($totals['discount'] ?? '0.00','group discount amount');
        $net=$this->positiveMoney($totals['total'] ?? null,'group net amount');
        if (!$this->moneyEquals($op['NET_AMOUNT'] ?? null,$net)) {
            throw SifException::conflict('Group commercial operation net conflicts with authoritative snapshot');
        }
        $same=$this->moneyEquals($op['GROSS_AMOUNT'] ?? null,$gross)
            && $this->moneyEquals($op['DISCOUNT_AMOUNT'] ?? null,$discount);
        $netOnly=!$same && !$this->moneyEquals($discount,'0.00')
            && $this->moneyEquals($op['GROSS_AMOUNT'] ?? null,$net)
            && $this->moneyEquals($op['DISCOUNT_AMOUNT'] ?? null,'0.00')
            && $this->acceptedOriginalPrices($snapshot,$lines,$gross,$discount,$net);
        if (!$same && !$netOnly) {
            throw SifException::conflict('Group commercial operation gross/discount conflicts with authoritative snapshot');
        }
        $scope=$fiscalScope ?? ['billing'=>$payload['billing'] ?? null,'ids'=>array_map(
            fn(array $line):int=>$this->positiveInt($line['source_id'] ?? null,'group invoice line source_id'),$lines)];
        if (!is_array($scope['billing'] ?? null) || !is_array($scope['ids'] ?? null) || !array_is_list($scope['ids'])) {
            throw SifException::conflict('Group commercial scoped fiscal recipient scope is invalid');
        }
        $byId=(new SharedRecipientCommercialStager())->assertExistingGroup($db,$op,$snapshot,$idpag,$netOnly,$scope['ids'],$scope['billing']);
        // Check a bijection against the native fiscal builder, even if a
        // receipt call did not supply an explicit UC004 selection.
        $expected=array_column((new LegacyGroupInvoicePayloadBuilder())->build($snapshot)['lines'],null,'source_id');
        $seen=[];
        foreach ($lines as $line) {
            $id=$this->positiveInt($line['source_id'] ?? null,'group invoice line source_id');
            if (isset($seen[$id]) || !isset($byId[$id],$expected[$id])) throw SifException::conflict('Group commercial scoped member scope differs from invoice');
            foreach (['import_base','discount_amount','total'] as $field) {
                if (!$this->moneyEquals($line[$field] ?? null,$expected[$id][$field] ?? null))
                    throw SifException::conflict('Group commercial scoped line differs from authoritative invoice amounts');
            }
            $seen[$id]=true;
        }
        if (count($seen)!==count($byId)) throw SifException::conflict('Group commercial scoped member scope differs from invoice');
        return $byId;
    }

    private function assertExistingMembers(
        \PDO $db, array $operation, array $snapshot, array $payload, int $idpag, bool $netOnly
    ): void {
        $uuid = (string) $operation['UUID_OPERATION'];
        $items = $this->requiredArray($snapshot, 'items');
        $lines = $this->requiredArray($payload, 'lines');
        if ($items === [] || count($items) !== count($lines)) {
            throw SifException::conflict('Group commercial snapshot and invoice lines do not have the same cardinality');
        }
        if ($netOnly) {
            // A net-only alias is permitted only for a complete, already
            // staged family, not a way to repair or manufacture missing lots.
            $stmt = \Prisma\Sif\Repository\CommercialPdoBoundary::run($db,
                'SELECT UUID_LINE FROM commercial_operation_line WHERE UUID_OPERATION=? FOR UPDATE', [$uuid]);
            $storedLines = \Prisma\Sif\Repository\CommercialPdoBoundary::all($stmt);
            $parties = \Prisma\Sif\Repository\CommercialPdoBoundary::all(
                \Prisma\Sif\Repository\CommercialPdoBoundary::run($db,
                    "SELECT PARTY_ROLE FROM commercial_operation_party WHERE UUID_OPERATION=? AND PARTY_ROLE IN ('PARTICIPANT','PAYER') FOR UPDATE", [$uuid]));
            $roles = array_count_values(array_column($parties, 'PARTY_ROLE'));
            if (count($storedLines) !== count($items)
                || ($roles['PARTICIPANT'] ?? 0) !== count($items)
                || ($roles['PAYER'] ?? 0) !== 1) {
                throw SifException::conflict('Group commercial net-only family completeness conflicts with authoritative snapshot');
            }
        }
        $this->ensureResponsible($db, $uuid, $this->requiredArray($snapshot, 'responsible'),
            $payload, $idpag, $snapshot, true, $netOnly);
        $seen = [];
        foreach ($lines as $index => $line) {
            if (!is_array($line)) throw SifException::validation('Invalid group invoice line');
            $id = $this->positiveInt($line['source_id'] ?? null, 'group invoice line source_id');
            if (isset($seen[$id])) throw SifException::conflict('Group commercial duplicate member');
            $seen[$id] = true;
            $this->ensureParticipantAndLine($db, $uuid, $index + 1,
                $this->itemForInscription($items, $id), $line, $id, true, $netOnly);
        }
    }

    private function priceSnapshot(int $idpag, string $gross, string $discount, string $net, int $lineCount): string
    {
        return $this->json([
            'source' => 'legacy_group_authoritative_snapshot',
            'idpag' => $idpag,
            'gross_amount' => $gross,
            'discount_amount' => $discount,
            'net_amount' => $net,
            'line_count' => $lineCount,
        ]);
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
        array $snapshot,
        bool $readOnly = false,
        bool $netOnly = false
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
            if ($netOnly && (!$this->moneyEquals($existing['LINE_AMOUNT'] ?? null, $invoicePayload['totals']['total'] ?? null)
                || ($existing['PRODUCT_CODE'] ?? null) !== 'GRUP-' . $idpag
                || $this->canonicalJson((string) ($existing['SNAPSHOT_JSON'] ?? ''))
                    !== $this->canonicalJson($this->json(['source' => 'legacy_respGrups','idpag' => $idpag])))) {
                throw SifException::conflict('Group commercial net-only payer conflicts with authoritative snapshot');
            }
            return;
        }
        if ($netOnly) throw SifException::conflict('Group commercial net-only payer is missing');
        if ($readOnly) return;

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
        int $inscriptionId,
        bool $readOnly = false,
        bool $netOnly = false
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
            if ($netOnly) throw SifException::conflict('Group commercial net-only participant is missing');
            if (!$readOnly) {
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
            }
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

        if ($netOnly) {
            // The original ledger stored only A_PAGAR as its gross. The
            // separately accepted quote owns today's documentary breakdown.
            $gross = $lineTotal;
            $discount = '0.00';
        }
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

            if ($netOnly) {
                $source = json_decode((string) ($existing['SNAPSHOT_JSON'] ?? ''), true);
                if (!is_array($source) || ($source['source_type'] ?? null) !== 'INSCRIPCIO'
                    || ($source['source_id'] ?? null) !== $inscriptionId
                    || ($source['ordinal'] ?? null) !== $ordinal
                    || ($source['idpag'] ?? null) !== (int) ($inscription['IDPAG'] ?? 0)
                    || ($source['discount_origin'] ?? null) !== null || ($source['discount_text'] ?? null) !== null
                    || ($existing['LINE_TYPE'] ?? null) !== 'PRODUCT'
                    || ($existing['PRODUCT_TYPE'] ?? null) !== 'CURS'
                    || ($existing['PARENT_UUID_LINE'] ?? null) !== null
                    || !$this->moneyEquals($existing['QUANTITY'] ?? null, '1.00')
                    || !$this->moneyEquals($existing['UNIT_PRICE'] ?? null, $lineTotal)
                    || ($existing['TAX_REGIME'] ?? null) !== 'EXEMPT'
                    || ($existing['EXEMPTION_OR_NON_SUBJECT_REASON'] ?? null) !== 'E1'
                    || !$this->moneyEquals($existing['TAX_RATE'] ?? null, '0.00')
                    || !$this->moneyEquals($existing['TAX_AMOUNT'] ?? null, '0.00')) {
                    throw SifException::conflict('Group commercial net-only line provenance conflicts with authoritative snapshot');
                }
            }
            return (string) $existing['UUID_LINE'];
        }
        if ($netOnly) throw SifException::conflict('Group commercial net-only product is missing');
        if ($readOnly) return '';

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

    /** True means a strictly proven historical net-only representation.
     * Its snapshot and lines stay immutable; native invoice lines do not
     * lose the originally accepted gross/discount breakdown. */
    private function assertOperationMatches(
        array $operation,
        string $sourceId,
        string $gross,
        string $discount,
        string $net,
        string $priceSnapshot,
        array $snapshot,
        array $lines,
        int $idpag,
        bool $allowSharedPartialCoverage
    ): bool {
        if ((string) ($operation['SOURCE_TYPE'] ?? '') !== 'GRUP_INVOICE'
            || (string) ($operation['SOURCE_ID'] ?? '') !== $sourceId
            || (string) ($operation['PRODUCT_TYPE'] ?? '') !== 'GRUP'
            || (string) ($operation['CURRENCY'] ?? '') !== 'EUR') {
            throw SifException::conflict('Group commercial operation identity conflicts with authoritative snapshot');
        }
        if (!$this->moneyEquals($operation['NET_AMOUNT'] ?? null, $net)) {
            throw SifException::conflict('Group commercial operation net conflicts with authoritative snapshot');
        }
        $stored = $this->canonicalJson((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''));
        $grossMatches = $this->moneyEquals($operation['GROSS_AMOUNT'] ?? null, $gross)
            && $this->moneyEquals($operation['DISCOUNT_AMOUNT'] ?? null, $discount);
        if ($grossMatches && $stored === $this->canonicalJson($priceSnapshot)) {
            return false;
        }
        // Only the existing transitional shared owner can use the accepted
        // UC091 tariff. Other callers keep the original strict comparison.
        if ($allowSharedPartialCoverage && getenv('SIF_ENV') === 'development'
            && ManualLinkedRuntime::fenceEnabled()
            && !$this->moneyEquals($discount, '0.00')
            && ($operation['OPERATION_TYPE'] ?? null) === 'GROUP_INVOICE'
            && ($operation['CLASSIFICATION'] ?? null) === 'BILLABLE'
            && ($operation['CLASSIFICATION_REASON'] ?? null) === 'GROUP_OBLIGATION'
            && ($operation['PRODUCT_CODE'] ?? null) === 'GRUP-' . $idpag
            && ($operation['PRODUCT_EDITION'] ?? null) === null
            && $this->canonicalJson((string) ($operation['TAX_SNAPSHOT_JSON'] ?? ''))
                === $this->canonicalJson($this->json(['regime'=>'EXEMPT','rate'=>'0.00','tax_amount'=>'0.00','exemption_reason'=>'E1']))
            && $this->moneyEquals($operation['GROSS_AMOUNT'] ?? null, $net)
            && $this->moneyEquals($operation['DISCOUNT_AMOUNT'] ?? null, '0.00')
            && $stored === $this->canonicalJson($this->priceSnapshot($idpag, $net, '0.00', $net, count($lines)))
            && $this->acceptedOriginalPrices($snapshot, $lines, $gross, $discount, $net)) {
            return true;
        }
        if ($grossMatches) {
            throw SifException::conflict('Group commercial operation price snapshot conflicts with authoritative snapshot');
        }
        throw SifException::conflict('Group commercial operation gross/discount conflicts with authoritative snapshot');
    }

    /** Snapshot comes from the authenticated UC091 reader/enricher, never
     * from the UI; the hashes alone do not authenticate the quote. Verify
     * the exact member prices here before accepting a net-only alias. */
    private function acceptedOriginalPrices(array $snapshot, array $lines, string $totalGross, string $totalDiscount, string $net): bool
    {
        foreach (['uc091_accepted_quote_sha256','uc091_group_payload_sha256',
            'uc091_group_quoted_snapshot_sha256','uc091_acceptance_token_sha256'] as $key) {
            if (!is_string($snapshot[$key] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $snapshot[$key]) !== 1) return false;
        }
        $pricing = $snapshot['pricing'] ?? null;
        if (!is_array($pricing) || ($pricing['source'] ?? null) !== 'descomptes_grup'
            || ($pricing['participant_count'] ?? null) !== count($lines)
            || count($lines) < 3
            || !$this->moneyEquals($snapshot['uc091_commercial_total'] ?? null, $net)) return false;
        $gross = $pricing['unit_base_amount'] ?? null;
        $unitNet = $pricing['unit_group_amount'] ?? null;
        if (!is_string($gross) || !is_string($unitNet)) return false;
        try {
            $grossCents = \Prisma\Sif\Domain\DecimalAmount::cents($gross);
            $netCents = \Prisma\Sif\Domain\DecimalAmount::cents($unitNet);
            if ($netCents <= 0 || $grossCents <= $netCents
                || $netCents * count($lines) !== \Prisma\Sif\Domain\DecimalAmount::cents($net)
                || $grossCents * count($lines) !== \Prisma\Sif\Domain\DecimalAmount::cents($totalGross)
                || ($grossCents - $netCents) * count($lines) !== \Prisma\Sif\Domain\DecimalAmount::cents($totalDiscount)) return false;
            $discount = \Prisma\Sif\Domain\DecimalAmount::format($grossCents - $netCents);
        } catch (\InvalidArgumentException) { return false; }
        $items = $this->requiredArray($snapshot, 'items');
        if (count($items) !== count($lines)) return false;
        $seen = [];
        foreach ($lines as $line) {
            $id = $this->positiveInt($line['source_id'] ?? null, 'group invoice line source_id');
            if (isset($seen[$id])) return false;
            $seen[$id] = true;
            $item = $this->itemForInscription($items, $id)['inscription'];
            foreach ([[$line['import_base'] ?? null,$gross],[$line['discount_amount'] ?? null,$discount],
                [$line['total'] ?? null,$unitNet],[$item['IMPORT_BASE'] ?? null,$gross],
                [$item['DESC_IMPORT'] ?? null,$discount],[$item['TOTAL'] ?? null,$unitNet]] as [$left,$right]) {
                if (!$this->moneyEquals($left,$right)) return false;
            }
        }
        return true;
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

