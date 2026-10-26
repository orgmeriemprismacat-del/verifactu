<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Read-only, bounded two-host reader. Each source owns a repeatable-read transaction. */
final class PdoLegacyDivergenceSource implements LegacyDivergenceSource
{
    public function __construct(private PDO $sif, private PDO $web)
    {
        if ($sif === $web) throw SifException::conflict('UC-053 requires separate SIF/WEB sessions');
    }

    public function read(array $scope): array
    {
        $scope = LegacyDivergenceContract::scope($scope);
        if ($this->sif->inTransaction() || $this->web->inTransaction()) {
            throw SifException::conflict('UC-053 cannot join an invoice/payment transaction');
        }
        $this->engines($this->sif, ['factura', 'fact_rels', 'payment_transaction',
            'payment_allocation', 'factura_rectificacio', 'enrollment_fund_movement']);
        $this->engines($this->web, ['inscripcions', 'fact_rels']);
        // Only treat OBSERVACIONS as the live summary before any part of
        // UC-047's versioned schema is installed. Partial migrations fail closed.
        $versionedSummary = $this->versionedSummaryAvailable();
        foreach ([$this->sif, $this->web] as $db) {
            if ($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false) {
                throw SifException::unavailable('UC-053 could not select read isolation');
            }
            if ($db->exec('SET TRANSACTION READ ONLY') === false) {
                throw SifException::unavailable('UC-053 could not select read-only source transaction');
            }
        }
        try {
            if (!$this->sif->beginTransaction() || !$this->web->beginTransaction()) {
                throw SifException::unavailable('UC-053 could not start source reads');
            }
            $started = gmdate('Y-m-d\TH:i:s\Z');
            $uuids = $scope['invoice_uuids'];
            $ids = $scope['enrollment_ids'];
            // Close the bipartite enrollment/invoice scope, with a hard bound.
            // Never label a truncated LIMIT result complete.
            for ($pass = 0; $pass < 20; $pass++) {
                $before = [$uuids, $ids];
                $where = $args = [];
                if ($uuids !== []) {
                    $where[] = 'UUID_FACTURA IN (' . $this->marks($uuids) . ')';
                    array_push($args, ...$uuids);
                }
                if ($ids !== []) {
                    $where[] = "(SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN (" . $this->marks($ids) . '))';
                    array_push($args, ...$ids);
                }
                $relations = $this->rows($this->sif,
                    'SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, ID_FACTURA_LINIA,
                     FACTURA_RELACIONADA, IDPAG, DS_ORDER FROM fact_rels WHERE '
                    . implode(' OR ', $where) . ' ORDER BY UUID_FACTURA, ID LIMIT 5001', $args);
                foreach ($relations as $r) {
                    $uuids[] = strtolower((string) $r['UUID_FACTURA']);
                    if ($r['SOURCE_TYPE'] === 'INSCRIPCIO') $ids[] = (string) $r['SOURCE_ID'];
                }
                $uuids = array_values(array_unique($uuids)); sort($uuids, SORT_STRING);
                $ids = array_values(array_unique($ids)); sort($ids, SORT_STRING);
                // In versioned mode the current summary is structured; do
                // not even fetch the historical free-text OBSERVACIONS column.
                $notes = $versionedSummary ? 'NULL AS OBSERVACIONS' : 'OBSERVACIONS';
                $legacy = $ids === [] ? [] : $this->rows($this->web,
                    'SELECT ID, IDPAG, FACTURA_RELACIONADA, A_PAGAR, PAGAMENT, `DATA PAG`, '
                     . $notes . ' FROM inscripcions WHERE ID IN (' . $this->marks($ids) . ') ORDER BY ID', $ids);
                $groups = array_values(array_unique(array_filter(array_column($legacy, 'FACTURA_RELACIONADA'),
                    static fn(mixed $v): bool => $v !== null && (string) $v !== '' && (string) $v !== '0')));
                $links = $groups === [] ? [] : $this->rows($this->web,
                    'SELECT FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT, SYNC_STATE
                     FROM fact_rels WHERE FACTURA_RELACIONADA IN (' . $this->marks($groups) . ')
                     ORDER BY FACTURA_RELACIONADA, SIF_UUID_FACTURA, ID LIMIT 5001', $groups);
                foreach ($links as $link) $uuids[] = LegacyDivergenceContract::uuid($link['SIF_UUID_FACTURA']);
                $uuids = array_values(array_unique($uuids)); sort($uuids, SORT_STRING);
                if (count($uuids) > 1000 || count($ids) > 1000) {
                    throw SifException::conflict('UC-053 related scope exceeds safe bound');
                }
                if ($before === [$uuids, $ids]) break;
                if ($pass === 19) throw SifException::conflict('UC-053 related scope did not converge');
            }
            $invoices = $uuids === [] ? [] : $this->rows($this->sif,
                'SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_FACTURA, ESTAT_FACTURA, ESTAT_COBRAMENT,
                 ESTAT_AEAT, TOTAL FROM factura WHERE UUID_FACTURA IN (' . $this->marks($uuids) . ') ORDER BY UUID_FACTURA', $uuids);
            $snapshot = ['inventory_mode' => 'FULL', 'detail_version' => 1, 'scope_complete' => true, 'requested_scope' => $scope,
                'sif_invoices' => [], 'sif_relations' => [], 'legacy_inscriptions' => [], 'web_relations' => []];
            if ($versionedSummary) {
                $snapshot['summary_contract'] = 'UC047_VERSIONED_V1';
                $snapshot['web_summary_states'] = [];
                $snapshot['web_summary_history_latest'] = [];
                $snapshot['sif_summary_revisions'] = [];
                $snapshot['sif_summary_projections'] = [];
                $snapshot['sif_summary_projection_items'] = [];
                $states = $ids === [] ? [] : $this->rows($this->web,
                    "SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO, NUM_VISIBLE,
                        ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY
                     FROM sif_legacy_summary_state WHERE SOURCE_TYPE='INSCRIPCIO'
                         AND SOURCE_ID IN (" . $this->marks($ids) . ")
                     ORDER BY SOURCE_ID, UUID_FACTURA LIMIT 5001", $ids);
                $history = $ids === [] ? [] : $this->rows($this->web,
                    "SELECT h.UUID_FACTURA, h.SOURCE_TYPE, h.SOURCE_ID, h.VERSION_NO,
                            h.NUM_VISIBLE, h.ESTAT_COBRAMENT, h.SNAPSHOT_HASH, h.PROJECTION_KEY
                     FROM sif_legacy_summary_history h
                     JOIN (SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID,
                                  MAX(VERSION_NO) AS LAST_VERSION
                           FROM sif_legacy_summary_history
                           WHERE SOURCE_TYPE='INSCRIPCIO'
                             AND SOURCE_ID IN (" . $this->marks($ids) . ")
                           GROUP BY UUID_FACTURA, SOURCE_TYPE, SOURCE_ID) last_revision
                       ON last_revision.UUID_FACTURA=h.UUID_FACTURA
                      AND last_revision.SOURCE_TYPE=h.SOURCE_TYPE
                      AND last_revision.SOURCE_ID=h.SOURCE_ID
                      AND last_revision.LAST_VERSION=h.VERSION_NO
                     ORDER BY h.SOURCE_ID,h.UUID_FACTURA LIMIT 5001", $ids);
                $revisions = $uuids === [] ? [] : $this->rows($this->sif,
                    'SELECT UUID_FACTURA, VERSION_NO, SNAPSHOT_HASH
                     FROM sif_legacy_summary_revision WHERE UUID_FACTURA IN ('
                     . $this->marks($uuids) . ') ORDER BY UUID_FACTURA LIMIT 5001', $uuids);
                foreach ($states as $row) {
                    $key = $row['PROJECTION_KEY'] ?? null;
                    if (!is_string($key) || preg_match('/^[a-f0-9]{64}$/D', $key) !== 1) {
                        throw SifException::conflict('UC-053 versioned summary projection identity invalid');
                    }
                }
                // Also read prior journal entries when WEB current/history have
                // vanished; otherwise a lost projection could look never created.
                $projectionRows = $uuids === [] ? [] : $this->rows($this->sif,
                    'SELECT PROJECTION_KEY, UUID_FACTURA, STATUS FROM sif_legacy_summary_projection
                     WHERE UUID_FACTURA IN (' . $this->marks($uuids)
                     . ') ORDER BY PROJECTION_KEY LIMIT 5001', $uuids);
                // The journal header alone does not prove this enrollment's
                // projection completed: verify the per-source UC-047 checkpoint.
                $projectionItems = ($uuids === [] || $ids === []) ? [] : $this->rows($this->sif,
                    "SELECT pi.PROJECTION_KEY, pi.SOURCE_TYPE, pi.SOURCE_ID, pi.RESULT, pi.LAST_ERROR_CODE
                     FROM sif_legacy_summary_projection_item pi
                     INNER JOIN sif_legacy_summary_projection p ON p.PROJECTION_KEY=pi.PROJECTION_KEY
                     WHERE p.UUID_FACTURA IN (" . $this->marks($uuids) . ")
                       AND pi.SOURCE_TYPE='INSCRIPCIO'
                       AND pi.SOURCE_ID IN (" . $this->marks($ids) . ")
                     ORDER BY pi.PROJECTION_KEY, pi.SOURCE_ID LIMIT 5001", [...$uuids, ...$ids]);
                foreach ($projectionItems as $row) $snapshot['sif_summary_projection_items'][] = [
                    'projection_key' => $row['PROJECTION_KEY'], 'source_type' => $row['SOURCE_TYPE'],
                    'source_id' => $row['SOURCE_ID'], 'result' => $row['RESULT'],
                    'last_error_code' => $row['LAST_ERROR_CODE'],
                ];
                foreach ($states as $row) $snapshot['web_summary_states'][] = $this->summaryRow($row);
                foreach ($history as $row) $snapshot['web_summary_history_latest'][] = $this->summaryRow($row);
                foreach ($revisions as $row) $snapshot['sif_summary_revisions'][] = [
                    'uuid_factura' => strtolower((string) $row['UUID_FACTURA']),
                    'version_no' => $row['VERSION_NO'],
                    'snapshot_hash' => $row['SNAPSHOT_HASH'],
                ];
                foreach ($projectionRows as $row) $snapshot['sif_summary_projections'][] = [
                    'projection_key' => $row['PROJECTION_KEY'],
                    'uuid_factura' => strtolower((string) $row['UUID_FACTURA']),
                    'status' => $row['STATUS'],
                ];
            }
            foreach ($relations as $r) {
                $snapshot['sif_relations'][] = ['uuid_factura' => strtolower((string) $r['UUID_FACTURA']),
                    'source_type' => $r['SOURCE_TYPE'], 'source_id' => $r['SOURCE_ID'],
                    'relation_type' => $r['RELATION_TYPE'] ?: 'ORIGIN', 'line_id' => $r['ID_FACTURA_LINIA'],
                    'factura_relacionada' => $r['FACTURA_RELACIONADA'], 'idpag' => $r['IDPAG'], 'ds_order' => $r['DS_ORDER']];
            }
            foreach ($legacy as $r) {
                // Once the versioned summary is installed, legacy notes
                // remain historical and are never used to assert live state.
                $markers = [];
                if (!$versionedSummary) {
                    if (strlen((string) $r['OBSERVACIONS']) > 100000) throw SifException::conflict('UC-053 summary exceeds safe bound');
                    preg_match_all('/(?:^|\n)SIF[ \t]+(\S+)[ \t]+(\S+)[ \t]+([a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12})(?=\s|$)/i',
                        (string) $r['OBSERVACIONS'], $matches, PREG_SET_ORDER);
                    $markers = array_map(static fn(array $m): array => ['num_visible' => $m[1],
                        'estat_cobrament' => $m[2], 'uuid_factura' => strtolower($m[3])], $matches);
                }
                // Discard free-text notes and all personal/account fields.
                $snapshot['legacy_inscriptions'][] = ['id' => $r['ID'], 'idpag' => $r['IDPAG'],
                    'factura_relacionada' => $r['FACTURA_RELACIONADA'],
                    'due_amount' => DecimalAmount::normalize($r['A_PAGAR']),
                    'paid_amount' => DecimalAmount::normalize($r['PAGAMENT']),
                    'payment_date' => $r['DATA PAG'], 'summary_markers' => $markers];
            }
            foreach ($links as $r) $snapshot['web_relations'][] = ['factura_relacionada' => $r['FACTURA_RELACIONADA'],
                'uuid_factura' => strtolower((string) $r['SIF_UUID_FACTURA']),
                'document_type' => $r['TIPUS_DOCUMENT'], 'sync_state' => $r['SYNC_STATE']];
            foreach ($invoices as $r) {
                $uuid = strtolower((string) $r['UUID_FACTURA']);
                $origins = [];
                foreach ($relations as $rel) if (strtolower((string) $rel['UUID_FACTURA']) === $uuid
                    && $rel['SOURCE_TYPE'] === 'INSCRIPCIO') $origins[(string) $rel['SOURCE_ID']] = true;
                $simple = count($origins) === 1;
                if ($simple) {
                    $id = (string) array_key_first($origins);
                    $lifecycle = $this->rows($this->sif,
                        'SELECT ID FROM enrollment_fund_movement WHERE (ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?)
                         AND MOVEMENT_TYPE NOT IN (\'EXTERNAL_ALLOCATION\') LIMIT 1', [$id, $id]);
                    $rectifications = $this->rows($this->sif,
                        'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
                         WHERE UUID_FACTURA_RECTIFICATIVA=? OR UUID_FACTURA_RECTIFICADA=? LIMIT 1', [$uuid, $uuid]);
                    $simple = $lifecycle === [] && $rectifications === [];
                }
                $balance = (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice($this->sif, $uuid);
                if ($simple) {
                    $idpags = [];
                    foreach ($relations as $rel) if (strtolower((string) $rel['UUID_FACTURA']) === $uuid
                        && $rel['SOURCE_TYPE'] === 'INSCRIPCIO' && $rel['IDPAG'] !== null) $idpags[(string) $rel['IDPAG']] = true;
                    if (count($idpags) !== 1) $simple = false;
                    else {
                        $unscoped = $this->rows($this->sif,
                            "SELECT pt.UUID_PAYMENT FROM payment_transaction pt
                             WHERE pt.IDPAG=? AND pt.ESTAT='CONFIRMED' AND NOT EXISTS (
                               SELECT 1 FROM payment_allocation pa WHERE pa.UUID_PAYMENT=pt.UUID_PAYMENT AND pa.UUID_FACTURA=?
                             ) LIMIT 1", [(string) array_key_first($idpags), $uuid]);
                        $refunds = $this->rows($this->sif,
                            "SELECT pt.UUID_PAYMENT FROM payment_allocation pa
                             INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT
                             WHERE pa.UUID_FACTURA=? AND pt.ESTAT='CONFIRMED' AND pt.TIPUS_MOVIMENT='REFUND' LIMIT 1", [$uuid]);
                        if ($unscoped !== [] || $refunds !== []) $simple = false;
                    }
                }
                $snapshot['sif_invoices'][] = ['uuid_factura' => $uuid, 'num_visible' => $r['NUM_VISIBLE'],
                    'tipus_factura' => $r['TIPUS_FACTURA'], 'estat_factura' => $r['ESTAT_FACTURA'],
                    'estat_cobrament' => $r['ESTAT_COBRAMENT'], 'estat_aeat' => $r['ESTAT_AEAT'],
                    'total' => DecimalAmount::normalize($r['TOTAL']), 'paid_amount' => $balance,
                    'calculated_payment_state' => $simple
                        ? (new \Prisma\Sif\Domain\PaymentStatusCalculator())->calculate((string) $r['TOTAL'], $balance, '0.00') : null,
                    'enrollment_count' => count($origins), 'economic_scope_simple' => $simple];
            }
            if (!$this->web->commit() || !$this->sif->commit()) throw SifException::unavailable('UC-053 read completion failed');
            // Read timestamps are evidence, but not part of state equality hashing.
            return ['snapshot' => $snapshot, 'read_started_at' => $started,
                'read_finished_at' => gmdate('Y-m-d\TH:i:s\Z'),
                'state_hash' => LegacyDivergenceContract::hash($snapshot)];
        } catch (\Throwable $error) {
            foreach ([$this->web, $this->sif] as $db) if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    /** UC-047 versioned contract: SIF revision plus full three-table journal; WEB state/history. */
    private function versionedSummaryAvailable(): bool
    {
        // UC-047 journal (projection + item + event) and revision are a single
        // operational contract. Without either audit/detail table a partial
        // deployment must not be mistaken for a usable versioned summary.
        $sifTables = ['sif_legacy_summary_revision', 'sif_legacy_summary_projection',
            'sif_legacy_summary_projection_item', 'sif_legacy_summary_projection_event'];
        $webTables = ['sif_legacy_summary_state', 'sif_legacy_summary_history'];
        $sifRows = $this->rows($this->sif,
            'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
             AND TABLE_NAME IN (' . $this->marks($sifTables) . ')', $sifTables);
        $webRows = $this->rows($this->web,
            'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
             AND TABLE_NAME IN (?, ?)', $webTables);
        if ($sifRows === [] && $webRows === []) return false;
        foreach ([[$sifRows, $sifTables], [$webRows, $webTables]] as [$rows, $expected]) {
            $found = [];
            foreach ($rows as $row) {
                $name = (string) ($row['TABLE_NAME'] ?? '');
                if (!in_array($name, $expected, true) || isset($found[$name])
                    || strtoupper((string) ($row['ENGINE'] ?? '')) !== 'INNODB') {
                    throw SifException::conflict('UC-053 versioned summary schema is inconsistent');
                }
                $found[$name] = true;
            }
            if (count($found) !== count($expected)) {
                throw SifException::conflict('UC-053 versioned summary cutover is incomplete');
            }
        }
        return true;
    }

    private function summaryRow(array $row): array
    {
        return [
            'uuid_factura' => strtolower((string) $row['UUID_FACTURA']),
            'source_type' => $row['SOURCE_TYPE'],
            'source_id' => $row['SOURCE_ID'],
            'version_no' => $row['VERSION_NO'],
            'num_visible' => $row['NUM_VISIBLE'],
            'estat_cobrament' => $row['ESTAT_COBRAMENT'],
            'snapshot_hash' => $row['SNAPSHOT_HASH'],
            'projection_key' => $row['PROJECTION_KEY'],
        ];
    }

    private function marks(array $values): string { return implode(',', array_fill(0, count($values), '?')); }

    private function rows(PDO $db, string $sql, array $args): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($args)) throw SifException::unavailable('UC-053 source query failed');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 5000) throw SifException::conflict('UC-053 source query exceeds safe bound');
        return $rows;
    }

    private function engines(PDO $db, array $tables): void
    {
        $rows = $this->rows($db, 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (' . $this->marks($tables) . ')', $tables);
        if (count($rows) !== count($tables)) throw SifException::conflict('UC-053 source schema incomplete');
        foreach ($rows as $row) if (strtoupper((string) $row['ENGINE']) !== 'INNODB') {
            throw SifException::conflict('UC-053 requires transactional source tables');
        }
    }
}
