<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;

/**
 * Stages the accepted educational obligation, never a fiscal recipient.
 * Input is a server-read commercial family, not a checkout/browser snapshot.
 * UC-088 fiscal bindings live separately from academic participants/payers.
 */
final class SharedRecipientCommercialStager
{
    public function stage(\PDO $db, array $snapshot, string $sourceType, int $idpag, string $createdBy): array
    {
        (new RecipientScopedPaymentRuntimePolicy())->assertDatabase($db);
        if (!$db->inTransaction() || !in_array($sourceType, ['PACK', 'GRUP'], true)
            || $idpag <= 0 || trim($createdBy) === '' || strlen($createdBy) > 100
            || !is_array($snapshot['items'] ?? null) || !array_is_list($snapshot['items'])
            || count($snapshot['items']) < ($sourceType === 'PACK' ? 2 : 1)
            || count($snapshot['items']) > 500) {
            throw SifException::validation('Invalid authoritative shared commercial family');
        }
        $packId = null;
        if ($sourceType === 'PACK') {
            $packId = self::positiveId($snapshot['pack']['ID_PACK'] ?? $snapshot['pack']['id_pack'] ?? null);
        }
        [$prepared, $gross, $discount, $net] = self::prepareFamily($snapshot, $sourceType, $idpag, $packId);
        $sourceId = 'IDPAG:' . $idpag . ($sourceType === 'PACK' ? '|PACK:' . $packId : '');
        $operationSource = $sourceType === 'PACK' ? 'PACK_PAYMENT' : 'GRUP_INVOICE';
        $key = $sourceType === 'PACK' ? 'UC015|PACK_PAYMENT|' . $sourceId : 'UC016|GROUP_INVOICE|' . $sourceId;
        $operations = new CommercialOperationRepository();
        $operation = $operations->findByIdempotencyKey($db, $key, true);
        if ($operation === null) {
            try {
                $uuid = (new UuidGenerator())->generate();
                $operations->insert($db, [
                    'uuid_operation' => $uuid, 'idempotency_key' => $key,
                    'operation_type' => $sourceType === 'PACK' ? 'PACK_PAYMENT' : 'GROUP_INVOICE',
                    'source_channel' => 'WEB', 'source_type' => $operationSource, 'source_id' => $sourceId,
                    'product_type' => $sourceType, 'product_code' => $sourceType . '-' . ($packId ?? $idpag),
                    'product_edition' => null, 'classification' => 'BILLABLE',
                    'classification_reason' => 'RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION',
                    'status' => $sourceType === 'PACK' ? 'READY_FOR_PAYMENT' : 'READY_FOR_INVOICE',
                    'currency' => 'EUR', 'gross_amount' => DecimalAmount::format($gross),
                    'discount_amount' => DecimalAmount::format($discount), 'net_amount' => DecimalAmount::format($net),
                    'price_snapshot_json' => self::json(['source' => 'authoritative_shared_family',
                        'idpag' => $idpag, 'items' => array_column($prepared, 'commercial')]),
                    'capacity_snapshot_json' => null,
                    'tax_snapshot_json' => self::json(['regime' => 'EXEMPT', 'rate' => '0.00', 'exemption_reason' => 'E1']),
                    'expires_at' => null, 'created_by' => $createdBy,
                ]);
                $operation = $operations->findByUuid($db, $uuid, true);
            } catch (\PDOException $error) {
                if ((string) $error->getCode() !== '23000') throw $error;
                $operation = $operations->findByIdempotencyKey($db, $key, true);
                if ($operation === null) throw $error;
            }
        }
        if (!is_array($operation) || ($operation['SOURCE_TYPE'] ?? null) !== $operationSource
            || ($operation['SOURCE_ID'] ?? null) !== $sourceId || ($operation['CLASSIFICATION'] ?? null) !== 'BILLABLE'
            || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || self::cents($operation['GROSS_AMOUNT']) !== $gross
            || self::cents($operation['DISCOUNT_AMOUNT']) !== $discount
            || self::cents($operation['NET_AMOUNT']) !== $net
            || !in_array($operation['STATUS'] ?? null,
                ['READY_FOR_PAYMENT', 'READY_FOR_INVOICE', 'CONFIRMED', 'PARTIALLY_PAID', 'PAID'], true)) {
            throw SifException::conflict('Authoritative commercial family changed after staging');
        }
        $uuid = $operation['UUID_OPERATION'];
        $family = $operations->findBySource($db, $operationSource, $sourceId, true);
        if (count($family) !== 1 || $family[0]['UUID_OPERATION'] !== $uuid) {
            throw SifException::conflict('Duplicate shared commercial source requires reconciliation');
        }
        $lineRepository = new CommercialOperationLineRepository();
        $partyRepository = new CommercialOperationPartyRepository();
        $snapshot['items'] = [];
        $lineUuids = [];
        foreach ($prepared as $entry) {
            $c = $entry['commercial']; $item = $entry['item']; $ordinal = $c['ordinal'];
            $line = $lineRepository->findByOperationAndOrder($db, $uuid, $ordinal, true);
            if ($line === null) {
                $partyKey = 'enrollment:' . $c['source_id'];
                $person = $item['inscription'];
                if ($partyRepository->find($db, $uuid, $partyKey, 'PARTICIPANT', true) === null) {
                    $partyRepository->insert($db, [
                        'uuid_operation' => $uuid, 'party_key' => $partyKey, 'party_role' => 'PARTICIPANT',
                        'legacy_person_id' => null, 'nif_cif' => null,
                        'nom_rao' => trim((string) ($person['NOM'] ?? '') . ' ' . (string) ($person['COGNOMS'] ?? ''))
                            ?: 'Inscripcio ' . $c['source_id'],
                        'email' => null, 'product_code' => null, 'product_edition' => null,
                        'line_amount' => $c['net_amount'],
                        'snapshot_json' => self::json(['source_type' => 'INSCRIPCIO', 'source_id' => $c['source_id']]),
                    ]);
                }
                $lineUuid = (new UuidGenerator())->generate();
                $lineRepository->insert($db, [
                    'uuid_line' => $lineUuid, 'uuid_operation' => $uuid, 'parent_uuid_line' => null,
                    'line_type' => 'PRODUCT', 'order' => $ordinal, 'product_type' => 'CURS',
                    'product_code' => $c['product_code'], 'product_edition' => $c['product_edition'],
                    'participant_party_key' => $partyKey, 'description' => $c['course_title'],
                    'quantity' => '1.00', 'unit_price' => $c['gross_amount'], 'gross_amount' => $c['gross_amount'],
                    'discount_amount' => $c['discount_amount'], 'net_amount' => $c['net_amount'],
                    'tax_regime' => 'EXEMPT', 'tax_rate' => '0.00', 'tax_amount' => '0.00',
                    'exemption_reason' => 'E1', 'price_rule_version' => 'UC088-SCOPED-V1',
                    'snapshot_json' => self::json($c), 'status' => 'ACTIVE',
                ]);
                $line = $lineRepository->findByOperationAndOrder($db, $uuid, $ordinal, true);
            }
            $original = json_decode((string) ($line['SNAPSHOT_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($original) || ($original['source_type'] ?? null) !== 'INSCRIPCIO'
                || (string) ($original['source_id'] ?? '') !== (string) $c['source_id']
                || ($line['LINE_TYPE'] ?? null) !== 'PRODUCT' || ($line['TAX_REGIME'] ?? null) !== 'EXEMPT'
                || ($line['PRODUCT_CODE'] ?? null) !== $c['product_code']
                || ($line['PRODUCT_EDITION'] ?? null) !== $c['product_edition']
                || ($line['EXEMPTION_OR_NON_SUBJECT_REASON'] ?? null) !== 'E1'
                || self::cents($line['GROSS_AMOUNT']) !== self::cents($c['gross_amount'])
                || self::cents($line['DISCOUNT_AMOUNT']) !== self::cents($c['discount_amount'])
                || self::cents($line['NET_AMOUNT']) !== self::cents($c['net_amount'])
                || (isset($c['discount_origin']) && (($original['discount_origin'] ?? null) !== $c['discount_origin']
                    || ($original['discount_text'] ?? null) !== $c['discount_text']))
                || (array_key_exists('academic_group', $original) && $original['academic_group'] !== $c['academic_group'])
                || (array_key_exists('course_title', $original) && $original['course_title'] !== $c['course_title'])) {
                throw SifException::conflict('Shared accepted enrollment line changed after staging');
            }
            $item['ordinal'] = $ordinal;
            $item['operation_line_uuid'] = $line['UUID_LINE'];
            $snapshot['items'][] = $item;
            $lineUuids[$ordinal] = $line['UUID_LINE'];
        }
        $count = $db->prepare('SELECT UUID_LINE FROM commercial_operation_line WHERE UUID_OPERATION = ? ORDER BY ORDRE FOR UPDATE');
        $count->execute([$uuid]);
        if (count($count->fetchAll(\PDO::FETCH_COLUMN)) !== count($prepared)) {
            throw SifException::conflict('Shared commercial scope contains additional unconfirmed lines');
        }
        Uc004MultilineCommercialBinding::bindStaged($db,$uuid,$sourceType,$idpag);
        $snapshot['source_type'] = $sourceType;
        $snapshot['uuid_operation'] = $uuid;
        $snapshot['operation'] = ['uuid' => $uuid, 'line_uuids_by_ordinal' => $lineUuids];
        $snapshot['payment'] = ['idpag' => $idpag, 'amount' => DecimalAmount::format($net)];
        return $snapshot;
    }

    /** Reuse the exact immutable UC088 family in qualified UC004/UC091
     * admission. Unlike stage(), this path cannot insert missing products,
     * introduce a PAYER party, or bind new fiscal recipients. The caller has
     * independently verified any net-only vs original UC091 tariff alias. */
    public function assertExistingGroup(
        \PDO $db, array $operation, array $snapshot, int $idpag,
        bool $netOnly, array $selectedIds, array $billing
    ): array {
        if (!$db->inTransaction() || getenv('SIF_ENV') !== 'development'
            || !ManualLinkedRuntime::fenceEnabled() || $idpag <= 0
            || !is_array($snapshot['items'] ?? null) || !array_is_list($snapshot['items'])
            || count($snapshot['items']) < 1 || count($snapshot['items']) > 500) {
            throw SifException::conflict('Group commercial scoped owner is not qualified');
        }
        [$prepared, $gross, $discount, $net] = self::prepareFamily($snapshot, 'GRUP', $idpag, null);
        if ($netOnly) {
            $gross = $net; $discount = 0;
            foreach ($prepared as &$entry) {
                $c = &$entry['commercial'];
                $c['gross_amount'] = $c['net_amount'];
                $c['discount_amount'] = '0.00';
                unset($c['discount_origin'], $c['discount_text']);
                unset($c);
            }
            unset($entry);
        }
        $uuid = $operation['UUID_OPERATION'] ?? null;
        if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1
            || ($operation['IDEMPOTENCY_KEY'] ?? null) !== 'UC016|GROUP_INVOICE|IDPAG:' . $idpag
            || ($operation['SOURCE_TYPE'] ?? null) !== 'GRUP_INVOICE'
            || ($operation['SOURCE_ID'] ?? null) !== 'IDPAG:' . $idpag
            || ($operation['OPERATION_TYPE'] ?? null) !== 'GROUP_INVOICE'
            || ($operation['SOURCE_CHANNEL'] ?? null) !== 'WEB'
            || ($operation['PRODUCT_TYPE'] ?? null) !== 'GRUP'
            || ($operation['PRODUCT_CODE'] ?? null) !== 'GRUP-' . $idpag
            || ($operation['PRODUCT_EDITION'] ?? null) !== null
            || ($operation['CLASSIFICATION'] ?? null) !== 'BILLABLE'
            || ($operation['CLASSIFICATION_REASON'] ?? null) !== 'RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION'
            || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || !in_array($operation['STATUS'] ?? null,
                ['READY_FOR_PAYMENT', 'READY_FOR_INVOICE', 'CONFIRMED', 'PARTIALLY_PAID', 'PAID'], true)
            || !self::jsonMatches($operation['TAX_SNAPSHOT_JSON'] ?? null,
                ['regime'=>'EXEMPT','rate'=>'0.00','exemption_reason'=>'E1'])) {
            throw SifException::conflict('Group commercial scoped operation identity conflicts with authoritative snapshot');
        }
        if (!self::amountMatches($operation['GROSS_AMOUNT'] ?? null, $gross)
            || !self::amountMatches($operation['DISCOUNT_AMOUNT'] ?? null, $discount)
            || !self::amountMatches($operation['NET_AMOUNT'] ?? null, $net)
            || !self::jsonMatches($operation['PRICE_SNAPSHOT_JSON'] ?? null, [
                'source'=>'authoritative_shared_family','idpag'=>$idpag,'items'=>array_column($prepared,'commercial')
            ])) {
            throw SifException::conflict('Group commercial scoped price snapshot conflicts with authoritative snapshot');
        }
        $operations = new CommercialOperationRepository();
        $family = $operations->findBySource($db, 'GRUP_INVOICE', 'IDPAG:' . $idpag, true);
        if (count($family) !== 1 || ($family[0]['UUID_OPERATION'] ?? null) !== $uuid) {
            throw SifException::conflict('Group commercial scoped operation identity conflicts with authoritative snapshot');
        }
        $stored = self::lockedRows($db, 'SELECT * FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY ORDRE,UUID_LINE FOR UPDATE', [$uuid]);
        $parties = self::lockedRows($db, 'SELECT * FROM commercial_operation_party WHERE UUID_OPERATION=? ORDER BY PARTY_KEY,PARTY_ROLE FOR UPDATE', [$uuid]);
        $partyMap = []; $participantCount = 0;
        foreach ($parties as $party) {
            $key = ($party['PARTY_KEY'] ?? '') . '|' . ($party['PARTY_ROLE'] ?? '');
            if (isset($partyMap[$key])) throw SifException::conflict('Group commercial scoped participant is ambiguous');
            $partyMap[$key] = $party;
            if (($party['PARTY_ROLE'] ?? null) === 'PARTICIPANT') ++$participantCount;
        }
        if (count($stored) !== count($prepared) || $participantCount !== count($prepared)) {
            throw SifException::conflict('Group commercial scoped member scope conflicts with authoritative snapshot');
        }
        $byId = []; $byUuid = [];
        foreach ($prepared as $index => $entry) {
            $c = $entry['commercial']; $line = $stored[$index]; $id = $c['source_id'];
            $lineUuid = $line['UUID_LINE'] ?? null;
            $partyKey = 'enrollment:' . $id;
            $party = $partyMap[$partyKey . '|PARTICIPANT'] ?? null;
            $person = $entry['item']['inscription'];
            $name = trim((string) ($person['NOM'] ?? '') . ' ' . (string) ($person['COGNOMS'] ?? ''))
                ?: 'Inscripcio ' . $id;
            if (!is_array($party) || ($party['UUID_OPERATION'] ?? null) !== $uuid
                || ($party['NIF_CIF'] ?? null) !== null || ($party['NOM_RAO'] ?? null) !== $name
                || !self::amountMatches($party['LINE_AMOUNT'] ?? null,self::cents($c['net_amount']))
                || !self::jsonMatches($party['SNAPSHOT_JSON'] ?? null,['source_type'=>'INSCRIPCIO','source_id'=>$id])) {
                throw SifException::conflict('Group commercial scoped participant conflicts with authoritative snapshot');
            }
            if (!is_string($lineUuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$lineUuid)!==1
                || isset($byUuid[$lineUuid]) || (int)($line['ORDRE'] ?? 0) !== $c['ordinal']
                || ($line['UUID_OPERATION'] ?? null) !== $uuid || ($line['PARENT_UUID_LINE'] ?? null) !== null
                || ($line['LINE_TYPE'] ?? null) !== 'PRODUCT' || ($line['PRODUCT_TYPE'] ?? null) !== 'CURS'
                || ($line['PRODUCT_CODE'] ?? null) !== $c['product_code']
                || ($line['PRODUCT_EDITION'] ?? null) !== $c['product_edition']
                || ($line['PARTICIPANT_PARTY_KEY'] ?? null) !== $partyKey
                || ($line['PRICE_RULE_VERSION'] ?? null) !== 'UC088-SCOPED-V1'
                || ($line['DESCRIPTION'] ?? null) !== $c['course_title']
                || ($line['TAX_REGIME'] ?? null) !== 'EXEMPT' || ($line['EXEMPTION_OR_NON_SUBJECT_REASON'] ?? null) !== 'E1'
                || !self::amountMatches($line['TAX_RATE'] ?? null,0) || !self::amountMatches($line['TAX_AMOUNT'] ?? null,0)
                || !self::amountMatches($line['QUANTITY'] ?? null,100)
                || !self::amountMatches($line['UNIT_PRICE'] ?? null,self::cents($c['gross_amount']))
                || !self::amountMatches($line['GROSS_AMOUNT'] ?? null,self::cents($c['gross_amount']))
                || !self::amountMatches($line['DISCOUNT_AMOUNT'] ?? null,self::cents($c['discount_amount']))
                || !self::amountMatches($line['NET_AMOUNT'] ?? null,self::cents($c['net_amount']))
                || !self::jsonMatches($line['SNAPSHOT_JSON'] ?? null,$c)) {
                throw SifException::conflict('Group commercial scoped line conflicts with authoritative snapshot');
            }
            $byId[$id] = $lineUuid; $byUuid[$lineUuid] = $id;
        }
        $selected = [];
        foreach ($selectedIds as $id) {
            if (!is_int($id) || !isset($byId[$id]) || isset($selected[$id])) {
                throw SifException::conflict('Group commercial scoped member scope conflicts with authoritative snapshot');
            }
            $selected[$id] = true;
        }
        if ($selected === []) throw SifException::conflict('Group commercial scoped member scope is empty');
        // Explicit UC088 recipient bindings are a separate fiscal choice.
        // Never reinterpret a PARTICIPANT as payer or overwrite a preexisting
        // recipient when the operator has selected another receiver.
        $bindings = self::lockedRows($db, 'SELECT * FROM commercial_operation_line_recipient
            WHERE UUID_OPERATION=? OR UUID_LINE IN (SELECT UUID_LINE FROM commercial_operation_line WHERE UUID_OPERATION=?)
            ORDER BY UUID_LINE FOR UPDATE', [$uuid,$uuid]);
        $seenBindings = [];
        foreach ($bindings as $binding) {
            $lineUuid = $binding['UUID_LINE'] ?? null;
            $party = $partyMap[($binding['PARTY_KEY'] ?? '') . '|BILLING_RECIPIENT'] ?? null;
            if (!is_string($lineUuid) || !isset($byUuid[$lineUuid]) || isset($seenBindings[$lineUuid])
                || ($binding['UUID_OPERATION'] ?? null) !== $uuid || ($binding['PARTY_ROLE'] ?? null) !== 'BILLING_RECIPIENT'
                || !is_string($binding['CONSENT_SHA256'] ?? null) || preg_match('/^[a-f0-9]{64}$/D',$binding['CONSENT_SHA256'])!==1
                || !is_array($party) || !is_string($party['NIF_CIF'] ?? null) || preg_match('/^[A-Z0-9]{9}$/D',$party['NIF_CIF'])!==1) {
                throw SifException::conflict('Group commercial scoped fiscal recipient binding is invalid');
            }
            $seenBindings[$lineUuid] = true;
            if (isset($selected[$byUuid[$lineUuid]])) {
                // Same presentation normalization as the locked UC088
                // reader; only national NIF can match an existing binding.
                $type=$billing['id_type'] ?? (($billing['country'] ?? 'ES')==='ES'?'NIF':null);
                $candidate=$billing;
                if ($type==='NIF' && is_string($candidate['nif'] ?? null)) {
                    $candidate['nif']=strtoupper((string)preg_replace('/[\s.\-]/u','',$candidate['nif']));
                }
                try { $identity=FiscalRecipientIdentificationBoundary::toAeatIdentifier($candidate); }
                catch (SifException) { throw SifException::conflict('Group commercial scoped fiscal recipient conflicts with selected receiver'); }
                if (($identity['NIF'] ?? null) !== $party['NIF_CIF']) {
                    throw SifException::conflict('Group commercial scoped fiscal recipient conflicts with selected receiver');
                }
            }
        }
        return $byId;
    }

    private static function lockedRows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) throw SifException::unavailable('Group scoped commercial read unavailable');
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>2000) throw SifException::conflict('Group commercial scoped member scope exceeds bounded reconciliation');
        return $rows;
    }

    private static function amountMatches(mixed $value, int $expected): bool
    {
        try { return self::cents($value) === $expected; }
        catch (SifException | \InvalidArgumentException) { return false; }
    }

    private static function jsonMatches(mixed $value,array $expected): bool
    {
        if (!is_string($value)) return false;
        try { $actual = json_decode($value,true,32,JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return false; }
        return is_array($actual) && self::canonical($actual) === self::canonical($expected);
    }
    private static function canonical(array $value): array
    {
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as $key=>$part) if (is_array($part)) $value[$key]=self::canonical($part);
        return $value;
    }

    /** The same deterministic commercial representation used at first UC088
     * staging and the read-only compatibility check. */
    private static function prepareFamily(array $snapshot,string $sourceType,int $idpag,?int $packId): array
    {
        $items = $snapshot['items'];
        $hasOrdinals = array_filter($items, static fn($item) => is_array($item) && array_key_exists('ordinal', $item));
        if ($hasOrdinals !== []) {
            if (count($hasOrdinals) !== count($items)) {
                throw SifException::conflict('Shared commercial family has incomplete ordinals');
            }
            usort($items, static fn($a, $b) => self::positiveId($a['ordinal']) <=> self::positiveId($b['ordinal']));
        } else {
            // Legacy GROUP repository has an authoritative ID order. PACK
            // must carry accepted ordinals to preserve its discount order.
            if ($sourceType === 'PACK') {
                throw SifException::conflict('PACK scoped checkout requires accepted commercial ordinals');
            }
            usort($items, static fn($a, $b) => self::positiveId($a['inscription']['ID'] ?? null)
                <=> self::positiveId($b['inscription']['ID'] ?? null));
        }
        $seen = []; $prepared = []; $gross = $discount = $net = 0;
        foreach ($items as $index => $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)
                || !is_array($item['course'] ?? null)
                || (isset($item['ordinal']) && self::positiveId($item['ordinal']) !== $index + 1)) {
                throw SifException::validation('Invalid shared commercial item');
            }
            $inscription = $item['inscription'];
            $id = self::positiveId($inscription['ID'] ?? null);
            if (isset($seen[$id]) || self::positiveId($inscription['IDPAG'] ?? null) !== $idpag) {
                throw SifException::conflict('Shared commercial enrollment family differs from IDPAG');
            }
            $seen[$id] = true;
            if ($sourceType === 'PACK' && isset($inscription['ID_PACK'])
                && self::positiveId($inscription['ID_PACK']) !== $packId) {
                throw SifException::conflict('PACK enrollment belongs to another accepted product');
            }
            $netCents = self::cents($inscription['TOTAL'] ?? $inscription['total'] ?? $inscription['A_PAGAR'] ?? null);
            $base = $inscription['IMPORT_BASE'] ?? $inscription['import_base'] ?? null;
            $deduction = $inscription['DESC_IMPORT'] ?? $inscription['discount_amount'] ?? null;
            if ($sourceType === 'PACK' && ($base === null || $deduction === null)) {
                throw SifException::conflict('PACK accepted gross and discount are required');
            }
            $grossCents = $base === null ? $netCents : self::cents($base);
            $discountCents = $deduction === null ? $grossCents - $netCents : self::cents($deduction);
            if ($netCents <= 0 || $discountCents < 0 || $grossCents - $discountCents !== $netCents) {
                throw SifException::conflict('Shared commercial original price and discount do not balance');
            }
            foreach ([$inscription, $item['course']] as $taxSource) {
                if ((isset($taxSource['iva_regim']) && $taxSource['iva_regim'] !== 'EXEMPT')
                    || (isset($taxSource['exemption_reason']) && $taxSource['exemption_reason'] !== 'E1')) {
                    throw SifException::conflict('This shared educational checkout requires qualified EXEMPT E1 services');
                }
            }
            $title = trim((string) ($item['course']['NOM_CURS'] ?? $item['course']['TITOL']
                ?? $item['course']['title'] ?? ''));
            if ($title === '' || mb_strlen($title) > 400 || !FiscalTextXmlGuard::hasMeaningfulXmlCharacters($title)) {
                throw SifException::validation('Shared commercial course title is unavailable');
            }
            $courseCode = $inscription['CURS'] ?? null;
            $year = self::positiveId($inscription['ANY'] ?? null);
            $month = $inscription['MES'] ?? null;
            $academicGroup = $inscription['Grup'] ?? $inscription['GRUP'] ?? '';
            if ((!is_string($courseCode) && !is_int($courseCode)) || trim((string) $courseCode) === ''
                || mb_strlen((string) $courseCode) > 80 || $year > 9999
                || (!is_string($month) && !is_int($month)) || trim((string) $month) === ''
                || mb_strlen((string) $month) > 16 || (!is_string($academicGroup) && !is_int($academicGroup))) {
                throw SifException::validation('Shared accepted course identity is incomplete');
            }
            $commercial = [
                'source_type' => 'INSCRIPCIO', 'source_id' => $id, 'idpag' => $idpag,
                'ordinal' => $index + 1, 'gross_amount' => DecimalAmount::format($grossCents),
                'discount_amount' => DecimalAmount::format($discountCents),
                'net_amount' => DecimalAmount::format($netCents), 'course_title' => $title,
                'product_code' => trim((string) $courseCode),
                'product_edition' => $year . '/' . str_pad(trim((string) $month), 2, '0', STR_PAD_LEFT),
                'academic_group' => (string) $academicGroup,
                'tax_regime' => 'EXEMPT', 'exemption_reason' => 'E1',
            ];
            if ($discountCents > 0) {
                // Same accepted PACK/GRUP provenance as the existing builders,
                // frozen once so each installment can show its own exact share.
                $commercial['discount_origin'] = $inscription['DESC_ORIGEN'] ?? $inscription['discount_origin'] ?? $sourceType;
                $commercial['discount_text'] = $inscription['DESC_TEXT'] ?? $inscription['discount_text']
                    ?? ($sourceType === 'PACK' ? 'Descompte pack' : 'Descompte grup');
                foreach (['discount_origin' => 80, 'discount_text' => 250] as $field => $limit) {
                    if (!is_string($commercial[$field]) || mb_strlen($commercial[$field]) > $limit
                        || !FiscalTextXmlGuard::hasMeaningfulXmlCharacters($commercial[$field])) {
                        throw SifException::validation('Shared accepted discount provenance is incomplete');
                    }
                    $commercial[$field] = trim($commercial[$field]);
                }
            }
            $prepared[] = ['item' => $item, 'commercial' => $commercial];
            $gross += $grossCents; $discount += $discountCents; $net += $netCents;
        }
        return [$prepared,$gross,$discount,$net];
    }

    private static function positiveId(mixed $value): int
    {
        if ((!is_int($value) && (!is_string($value) || preg_match('/^[1-9][0-9]{0,17}$/D', $value) !== 1))
            || (int) $value <= 0) throw SifException::validation('Invalid shared commercial identifier');
        return (int) $value;
    }

    private static function cents(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', (string) $value) !== 1) {
            throw SifException::validation('Shared commercial amount must use exact nonnegative cents');
        }
        return DecimalAmount::cents($value);
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
