<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Writes WEB group -> confirmed SIF document links ONLY.
 * Never creates invoices, payments, SIF fact_rels, or student download rights.
 * An R-document is traced via factura_rectificacio -> original SIF origins;
 * no new INSCRIPCIO line is invented for a rectification.
 */
final class WebInvoiceRelationWriter
{
    public function __construct(private ?WebSifInvoiceBridgePlanner $planner = null)
    {
        $this->planner ??= new WebSifInvoiceBridgePlanner();
    }

    /** @return string DONE or SKIPPED (no explicit enrollment origin). */
    public function sync(PDO $sif, PDO $web, string $uuid): string
    {
        $uuid = strtolower(trim($uuid));
        if (!self::isUuid($uuid)) self::conflict('INVALID_UUID');

        $stmt = $sif->prepare(
            'SELECT UUID_FACTURA, TIPUS_FACTURA, ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL
             FROM factura WHERE UUID_FACTURA=?'
        );
        $stmt->execute([$uuid]);
        $invoice = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($invoice) !== 1) self::conflict('INVOICE_NOT_UNIQUE');
        $invoice = $invoice[0];
        $fiscalType = strtoupper((string) $invoice['TIPUS_FACTURA']);
        if (!in_array($fiscalType, ['F1','F2','R1','R3','R4'], true)) {
            self::conflict('FISCAL_TYPE_OUT_OF_SCOPE');
        }
        // A valid original may already be RECTIFIED when the queued event runs.
        // Fiscal status changes do not erase the original issued document.
        if (!in_array((string) $invoice['ESTAT_FACTURA'], ['ISSUED', 'RECTIFIED'], true)
            || $invoice['ESTAT_AEAT'] === 'NO_VERIFACTU'
            || $invoice['SOURCE_CHANNEL'] === 'MIGRACIO') {
            self::conflict('DOCUMENT_NOT_CURRENT_ISSUED');
        }
        $type = str_starts_with($fiscalType, 'R') ? 'RECTIFICATIVA' : 'INVOICE';

        $relations = $this->readOrigins($sif, $uuid, $type === 'RECTIFICATIVA');
        if ($relations === []) return 'SKIPPED';

        $sourceIds = [];
        foreach ($relations as $rel) {
            if ($rel['source_type'] !== 'INSCRIPCIO') continue;
            $id = self::positiveId($rel['source_id']);
            if ($id === null) self::conflict('INVALID_SIF_SOURCE');
            $sourceIds[$id] = true;
        }
        if ($sourceIds === []) return 'SKIPPED';
        if (count($sourceIds) > 1000) self::conflict('EXCESSIVE_SIF_SOURCES');

        $web->beginTransaction();
        try {
            $ids = array_keys($sourceIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $web->prepare(
                "SELECT ID, FACTURA_RELACIONADA, `ANY`, ENTITAT
                 FROM inscripcions WHERE ID IN ($placeholders) ORDER BY ID FOR UPDATE"
            );
            $stmt->execute($ids);
            $enrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($enrollments) !== count($ids)) self::conflict('SIF_ORIGIN_MISSING_IN_WEB');
            $groups = [];
            foreach ($enrollments as $enrollment) {
                $group = self::positiveId($enrollment['FACTURA_RELACIONADA']);
                if ($group === null) self::conflict('WEB_GROUP_MISSING');
                $groups[$group] = true;
            }
            $groupIds = array_keys($groups);
            $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
            // WEB's idx_insc_fact_rel supports next-key locks at REPEATABLE READ.
            $stmt = $web->prepare(
                "SELECT ID, FACTURA_RELACIONADA, `ANY`, ENTITAT
                 FROM inscripcions WHERE FACTURA_RELACIONADA IN ($placeholders)
                 ORDER BY FACTURA_RELACIONADA, ID FOR UPDATE"
            );
            $stmt->execute($groupIds);
            $allRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($allRows) > 5000) self::conflict('EXCESSIVE_WEB_GROUP');
            $webOrigins = array_map(static fn(array $r): array => [
                'id' => $r['ID'],
                'factura_relacionada' => $r['FACTURA_RELACIONADA'],
                'academic_year' => $r['ANY'],
                'entity' => $r['ENTITAT'],
            ], $allRows);
            $planned = $this->planner->plan([
                'uuid_factura' => $uuid,
                'document_type' => $type,
                'confirmed_in_sif' => true,
            ], $relations, $webOrigins);
            // The read-only planner *never* authorizes a write by itself.
            // These two reasons are its deliberate pending-write disclaimers;
            // any additional reason means a real validation conflict.
            $pendingReasons = [
                'LIVE_SIF_AND_SCOPE_REVALIDATION_REQUIRED',
                'GROUP_MEMBERSHIP_NOT_INDIVIDUAL_AUTHORIZATION',
            ];
            if ($planned['reason_codes'] !== $pendingReasons || $planned['candidates'] === []) {
                self::conflict('SIF_WEB_ORIGIN_SCOPE_CONFLICT');
            }

            $this->persistCandidates($web, $uuid, $type, $planned['candidates']);
            $web->commit();
            return 'DONE';
        } catch (\Throwable $error) {
            if ($web->inTransaction()) $web->rollBack();
            throw $error;
        }
    }

    /**
     * Explicit, exact-plan historical route. The ordinary sync() keeps its
     * historical denial. The only SIF changes belong to the existing technical
     * outbox worker; this method never writes SIF or grants individual rights.
     */
    public function syncHistorical(PDO $sif, PDO $web, WebInvoiceHistoricalPlanJournal $journal, array $claim): string
    {
        $plan = $journal->plan();
        WebSifInvoiceBridgePlanner::assertHistoricalPlan($plan);
        $uuid = $claim['uuid'] ?? '';
        $cases = array_values(array_filter($plan['cases'], static fn(array $case): bool => $case['uuid_factura'] === $uuid));
        if (count($cases) !== 1 || $sif->inTransaction() || $web->inTransaction()) {
            self::conflict('HISTORICAL_CLAIM_OR_TRANSACTION_INVALID');
        }
        $case = $cases[0];
        return $journal->withCaseLock($uuid, function() use ($sif, $web, $journal, $claim, $plan, $case, $uuid): string {
            $read = new WebSifInvoiceBridgeReadService($this->planner);
            $web->beginTransaction();
            try {
                self::assertHistoricalLease($sif, $claim);
                $planned = $read->previewHistoricalCase($sif, $web, $plan, $case, true);
                // The complete immutable plan, actual target and exact lease are
                // durably bound BEFORE any WEB change or commit can escape.
                $journal->appendPrepared($case, $claim, $plan['targets']);
                self::assertHistoricalLease($sif, $claim);
                $this->persistCandidates($web, $uuid, $case['document_type'], $planned['candidates'], $case);
                self::assertHistoricalLease($sif, $claim);
                $web->commit();
                return 'DONE';
            } catch (\Throwable $error) {
                if ($web->inTransaction()) $web->rollBack();
                throw $error;
            }
        });
    }

    private static function assertHistoricalLease(PDO $sif, array $claim): void
    {
        $stmt=$sif->prepare('SELECT UUID_FACTURA,STATUS,ATTEMPTS,LEASE_TOKEN,
            (LEASE_UNTIL >= NOW(6)) AS LEASE_ACTIVE FROM web_invoice_relation_outbox WHERE UUID_FACTURA=?');
        if (!$stmt instanceof \PDOStatement || $stmt->execute([$claim['uuid']??''])!==true || $stmt->errorCode()!=='00000') {
            throw new \RuntimeException('HISTORICAL_OUTBOX_READ_FAILED');
        }
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($stmt->errorCode()!=='00000') throw new \RuntimeException('HISTORICAL_OUTBOX_READ_FAILED');
        if (count($rows)!==1 || ($rows[0]['STATUS']??null)!=='IN_PROGRESS'
            || ($rows[0]['LEASE_TOKEN']??null)!==($claim['token']??null)
            || (string)($rows[0]['ATTEMPTS']??'')!==(string)($claim['attempt']??'')
            || (string)($rows[0]['LEASE_ACTIVE']??'')!=='1') self::conflict('HISTORICAL_OUTBOX_LEASE_LOST');
    }

    private function persistCandidates(PDO $web, string $uuid, string $type, array $candidates, ?array $historicalCase = null): void
    {
        if ($historicalCase !== null) {
            $this->persistHistoricalCandidate($web, $uuid, $type, $candidates, $historicalCase);
            return;
        }
    $existingStmt = $web->prepare(
        'SELECT ID, FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT,
                SYNC_STATE, IDEMPOTENCY_KEY
         FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)=? ORDER BY ID FOR UPDATE'
    );
    $existingStmt->execute([$uuid]);
    $existing = $existingStmt->fetchAll(PDO::FETCH_ASSOC);
    $desired = [];
    foreach ($candidates as $candidate) {
        $group = (int) $candidate['factura_relacionada'];
        $desired[$group] = true;
    }
    $byGroup = [];
    foreach ($existing as $row) {
        $group = (int) $row['FACTURA_RELACIONADA'];
        if (!isset($desired[$group]) || isset($byGroup[$group])
            || (string) $row['TIPUS_DOCUMENT'] !== $type) {
            self::conflict('EXISTING_WEB_DOCUMENT_CONFLICT');
        }
        $byGroup[$group] = $row;
    }

    $keyLookup = $web->prepare(
        'SELECT ID, FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT
         FROM fact_rels WHERE IDEMPOTENCY_KEY IN (?, ?) FOR UPDATE'
    );
    $insert = $web->prepare(
        "INSERT INTO fact_rels
         (FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT,
          FORMA_PAGAMENT, SYNC_STATE, IDEMPOTENCY_KEY)
         VALUES (?, ?, ?, NULL, 'VERIFIED', ?)"
    );
    $mark = $web->prepare(
        "UPDATE fact_rels SET SYNC_STATE='VERIFIED'
         WHERE ID=? AND SYNC_STATE='PENDING'"
    );
    foreach ($candidates as $candidate) {
        $group = (int) $candidate['factura_relacionada'];
        $canonical = (string) $candidate['idempotency_key'];
        // Historical/earlier writer contract: hash without a prefix.
        $legacy = hash('sha256', 'SIF|WEB|FACT_RELS|V1|' . $group . '|' . $uuid);
        $keyLookup->execute([$canonical, $legacy]);
        foreach ($keyLookup->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((int) $row['FACTURA_RELACIONADA'] !== $group
                || strtolower((string) $row['SIF_UUID_FACTURA']) !== $uuid
                || (string) $row['TIPUS_DOCUMENT'] !== $type) {
                self::conflict('IDEMPOTENCY_KEY_REUSED_FOR_OTHER_DOCUMENT');
            }
        }
        if (isset($byGroup[$group])) {
            $row = $byGroup[$group];
            if ($row['SYNC_STATE'] === 'REVIEW_REQUIRED') {
                self::conflict('EXISTING_LINK_REQUIRES_REVIEW');
            }
            if ($row['SYNC_STATE'] === 'PENDING') {
                $mark->execute([$row['ID']]);
            } elseif ($row['SYNC_STATE'] !== 'VERIFIED') {
                self::conflict('INVALID_EXISTING_LINK_STATE');
            }
            // Never rotate a migrated IDEMPOTENCY_KEY.
            continue;
        }
        $insert->execute([$group, $uuid, $type, $canonical]);
    }

    }

    /** Same canonical table/key contract, with immutable historical metadata. */
    private function persistHistoricalCandidate(PDO $web, string $uuid, string $type, array $candidates, array $case): void
    {
        if (count($candidates) !== 1) self::conflict('HISTORICAL_CANDIDATE_NOT_UNIQUE');
        $candidate = $candidates[0];
        $group = (int) $candidate['factura_relacionada'];
        $canonical = (string) $candidate['idempotency_key'];
        $legacy = hash('sha256', 'SIF|WEB|FACT_RELS|V1|' . $group . '|' . $uuid);
        $existing = self::historicalWebRows($web,
            'SELECT * FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)=? ORDER BY ID FOR UPDATE', [$uuid]);
        $collisions = self::historicalWebRows($web,
            'SELECT * FROM fact_rels WHERE IDEMPOTENCY_KEY IN (?,?) FOR UPDATE', [$canonical,$legacy]);
        if (self::inspectHistoricalLink($case, $existing, $collisions) === 'REPLAY') return;
        $stmt = $web->prepare("INSERT INTO fact_rels
            (FACTURA_RELACIONADA,SIF_UUID_FACTURA,TIPUS_DOCUMENT,FORMA_PAGAMENT,SYNC_STATE,IDEMPOTENCY_KEY)
            VALUES (?,?,?,NULL,'VERIFIED',?)");
        if (!$stmt instanceof \PDOStatement) throw new \RuntimeException('HISTORICAL_WEB_WRITE_FAILED');
        try {
            if ($stmt->execute([$group,$uuid,$type,$canonical]) !== true || $stmt->errorCode() !== '00000'
                || $stmt->rowCount() !== 1) throw new \RuntimeException('HISTORICAL_WEB_WRITE_FAILED');
        } catch (\PDOException $error) {
            if ((string)$error->getCode() === '23000') self::conflict('EXISTING_WEB_DOCUMENT_CONFLICT');
            throw $error;
        }
        $after = self::historicalWebRows($web,
            'SELECT * FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)=? ORDER BY ID FOR UPDATE', [$uuid]);
        if (count($after) !== 1 || (string)$after[0]['FACTURA_RELACIONADA'] !== (string)$group
            || strtolower((string)$after[0]['SIF_UUID_FACTURA']) !== $uuid
            || $after[0]['TIPUS_DOCUMENT'] !== $type || $after[0]['FORMA_PAGAMENT'] !== null
            || $after[0]['SYNC_STATE'] !== 'VERIFIED' || $after[0]['IDEMPOTENCY_KEY'] !== $canonical) {
            self::conflict('HISTORICAL_WEB_POSTCONDITION_FAILED');
        }
    }

    /** Pure current-link classification, shared by preflight and the locked writer. */
    public static function inspectHistoricalLink(array $case, array $existing, array $collisions): string
    {
        $uuid=$case['uuid_factura']; $group=$case['source_group']; $type=$case['document_type'];
        $canonical='web-sif-group-v1:'.hash('sha256',$group.'|'.$uuid.'|'.$type);
        if (count($existing)>1) self::conflict('EXISTING_WEB_DOCUMENT_CONFLICT');
        foreach ($collisions as $row) {
            if ((string)$row['FACTURA_RELACIONADA']!==(string)$group
                || strtolower((string)$row['SIF_UUID_FACTURA'])!==$uuid
                || $row['TIPUS_DOCUMENT']!==$type) self::conflict('IDEMPOTENCY_KEY_REUSED_FOR_OTHER_DOCUMENT');
        }
        if ($existing===[]) {
            if ($case['expected_web_link']!==null) self::conflict('HISTORICAL_EXPECTED_LINK_DISAPPEARED');
            return 'CREATE';
        }
        $row=$existing[0];
        if (($row['SYNC_STATE']??null)!=='VERIFIED') self::conflict('EXISTING_LINK_REQUIRES_REVIEW');
        if ((string)$row['FACTURA_RELACIONADA']!==(string)$group
            || strtolower((string)$row['SIF_UUID_FACTURA'])!==$uuid
            || $row['TIPUS_DOCUMENT']!==$type) self::conflict('EXISTING_WEB_DOCUMENT_CONFLICT');
        if ($case['expected_web_link']!==null) {
            if (!self::sameHistoricalWebRow($case['expected_web_link'],$row)) self::conflict('HISTORICAL_EXISTING_LINK_CHANGED');
        } elseif ($row['FORMA_PAGAMENT']!==null || $row['IDEMPOTENCY_KEY']!==$canonical) {
            self::conflict('HISTORICAL_UNEXPECTED_EXISTING_LINK');
        }
        return 'REPLAY'; // No UPDATE, key rotation, state promotion or metadata rewrite.
    }

    private static function historicalWebRows(PDO $web, string $sql, array $params): array
    {
        $stmt = $web->prepare($sql);
        if (!$stmt instanceof \PDOStatement || $stmt->execute($params) !== true || $stmt->errorCode() !== '00000') {
            throw new \RuntimeException('HISTORICAL_WEB_READ_FAILED');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || $stmt->errorCode() !== '00000') throw new \RuntimeException('HISTORICAL_WEB_READ_FAILED');
        return $rows;
    }

    private static function sameHistoricalWebRow(array $before, array $current): bool
    {
        ksort($before); ksort($current);
        foreach ([$before,$current] as $index=>$row) {
            foreach ($row as $key=>$value) {
                if ($value !== null && !is_int($value) && !is_string($value)) return false;
                $row[$key]=$value===null?null:(string)$value;
            }
            if ($index===0) $before=$row; else $current=$row;
        }
        return $before===$current;
    }

    private function readOrigins(PDO $sif, string $uuid, bool $rectification): array
    {
        $originUuids = [$uuid];
        if ($rectification) {
            $stmt = $sif->prepare(
                'SELECT UUID_FACTURA_RECTIFICADA
                 FROM factura_rectificacio
                 WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY UUID_FACTURA_RECTIFICADA'
            );
            $stmt->execute([$uuid]);
            $originUuids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if ($originUuids === [] || count($originUuids) > 100) {
                self::conflict('RECTIFICATION_ORIGINAL_MISSING');
            }
            // The R document must explicitly refer to its original, but that
            // relation does not grant personal rights or copy original lines.
            $stmt = $sif->prepare(
                "SELECT COUNT(*) FROM fact_rels
                 WHERE UUID_FACTURA=? AND SOURCE_TYPE='RECTIFICATIVA'"
            );
            $stmt->execute([$uuid]);
            if ((int) $stmt->fetchColumn() === 0) {
                self::conflict('RECTIFICATION_SOURCE_LINK_MISSING');
            }
        }
        $placeholders = implode(',', array_fill(0, count($originUuids), '?'));
        $stmt = $sif->prepare(
            "SELECT r.UUID_FACTURA, r.SOURCE_TYPE, r.SOURCE_ID,
                    r.FACTURA_RELACIONADA, r.ID_FACTURA_LINIA,
                    l.UUID_FACTURA AS LINE_UUID,
                    l.SOURCE_TYPE AS LINE_SOURCE_TYPE,
                    l.SOURCE_ID AS LINE_SOURCE_ID
             FROM fact_rels r
             LEFT JOIN factura_linia l ON l.ID=r.ID_FACTURA_LINIA
             WHERE r.UUID_FACTURA IN ($placeholders) ORDER BY r.UUID_FACTURA,r.ID LIMIT 1001"
        );
        $stmt->execute($originUuids);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 1000) self::conflict('EXCESSIVE_SIF_RELATIONS');
        $relations = [];
        foreach ($rows as $row) {
            $kind = strtoupper(trim((string) $row['SOURCE_TYPE']));
            if ($kind !== 'INSCRIPCIO') continue;
            $sourceId = self::positiveId($row['SOURCE_ID']);
            if ($sourceId === null) self::conflict('INVALID_SIF_ORIGIN');
            if ($row['ID_FACTURA_LINIA'] !== null
                && ($row['LINE_UUID'] !== $row['UUID_FACTURA']
                    || ($row['LINE_SOURCE_TYPE'] !== null
                        && strtoupper((string) $row['LINE_SOURCE_TYPE']) !== 'INSCRIPCIO')
                    || ($row['LINE_SOURCE_ID'] !== null
                        && (string) $row['LINE_SOURCE_ID'] !== (string) $sourceId))) {
                self::conflict('SIF_ORIGIN_LINE_MISMATCH');
            }
            $relations[] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => $sourceId,
                'factura_relacionada' => $row['FACTURA_RELACIONADA'],
            ];
        }
        return $relations;
    }

    private static function positiveId(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value))) {
            return null;
        }
        $string = (string) $value;
        if (strlen($string) > 10 || (strlen($string) === 10 && strcmp($string,'2147483647') > 0)) {
            return null;
        }
        return (int) $string > 0 ? (int) $string : null;
    }

    private static function isUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) === 1;
    }

    private static function conflict(string $code): never
    {
        throw new \DomainException($code);
    }
}
