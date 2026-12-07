<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use RuntimeException;

/**
 * UC-011: read-only SIF -> WEB factual grouping preflight.
 *
 * PDO connections MUST be SELECT-only. No cross-database transaction or
 * personal invoice authorization is inferred from this projection.
 */
final class WebSifInvoiceBridgeReadService
{
    public function __construct(
        private ?WebSifInvoiceBridgePlanner $planner = null
    ) {
        $this->planner ??= new WebSifInvoiceBridgePlanner();
    }

    public function preview(PDO $sif, PDO $web, string $uuid): array
    {
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1) {
            return self::review('INVALID_DOCUMENT_UUID');
        }
        $uuid = strtolower($uuid);
        // Never read unrelated databases (especially production). Caller must
        // inject the intended SELECT-only connections and verify credentials.
        $sifDatabase = (string) $sif->query('SELECT DATABASE()')->fetchColumn();
        $webDatabase = (string) $web->query('SELECT DATABASE()')->fetchColumn();
        if ($sifDatabase !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev') || $webDatabase !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) {
            return self::review('DEV_DATABASE_PAIR_REQUIRED');
        }

        $statement = $sif->prepare(
            'SELECT UUID_FACTURA, TIPUS_FACTURA, ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL
             FROM factura WHERE UUID_FACTURA = ? LIMIT 2'
        );
        $statement->execute([$uuid]);
        $invoices = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($invoices) !== 1) {
            return self::review('SIF_DOCUMENT_MISSING_OR_DUPLICATE');
        }
        $invoice = $invoices[0];
        // Historical invoices must remain HISTORICAL/NO_VERIFACTU.
        if ($invoice['ESTAT_FACTURA'] !== 'HISTORICAL'
            || $invoice['ESTAT_AEAT'] !== 'NO_VERIFACTU'
            || $invoice['SOURCE_CHANNEL'] !== 'MIGRACIO') {
            return self::review('NOT_VERIFIED_HISTORICAL_DOCUMENT');
        }
        $fiscalType = strtoupper(trim((string) $invoice['TIPUS_FACTURA']));
        $docType = in_array($fiscalType, ['F1','F2'], true) ? 'INVOICE'
            : (in_array($fiscalType, ['R1','R2','R3','R4','R5'], true)
                ? 'RECTIFICATIVA' : null);
        if ($docType === null) return self::review('UNSUPPORTED_SIF_FISCAL_TYPE');

        $relations = $sif->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, FACTURA_RELACIONADA
             FROM fact_rels WHERE UUID_FACTURA = ? LIMIT 1001'
        );
        $relations->execute([$uuid]);
        $sifRows = $relations->fetchAll(PDO::FETCH_ASSOC);
        if (count($sifRows) > 1000) return self::review('EXCESSIVE_SIF_RELATIONS');
        $sources = [];
        $sifLinks = [];
        $legacyOrigins = 0;
        foreach ($sifRows as $row) {
            $kind = strtoupper(trim((string) ($row['SOURCE_TYPE'] ?? '')));
            if ($kind === 'HISTORIC_WEB_FACTURES') $legacyOrigins++;
            if ($kind === 'INSCRIPCIO') {
                $id = $row['SOURCE_ID'] ?? null;
                if (!is_numeric($id) || (int) $id < 1 || (string)(int)$id !== (string)$id) {
                    return self::review('INVALID_SIF_SOURCE_ID');
                }
                $sources[(int) $id] = true;
            }
            $sifLinks[] = [
                'source_type' => $kind,
                'source_id' => $row['SOURCE_ID'],
                'factura_relacionada' => $row['FACTURA_RELACIONADA'],
            ];
        }
        if ($legacyOrigins !== 1) return self::review('LEGACY_ORIGIN_NOT_UNIQUE');
        if ($sources === []) return self::review('NO_EXPLICIT_SIF_ENROLLMENT_RELATIONS');

        $inscriptionIds = array_keys($sources);
        $marks = implode(',', array_fill(0, count($inscriptionIds), '?'));
        $sourceWeb = $web->prepare(
            "SELECT ID, FACTURA_RELACIONADA, `ANY`, ENTITAT
             FROM inscripcions WHERE ID IN ($marks)"
        );
        $sourceWeb->execute($inscriptionIds);
        $selected = $sourceWeb->fetchAll(PDO::FETCH_ASSOC);
        if (count($selected) !== count($inscriptionIds)) {
            return self::review('SIF_ENROLLMENTS_NOT_FOUND_IN_WEB');
        }
        $groups = [];
        foreach ($selected as $row) {
            $group = $row['FACTURA_RELACIONADA'] ?? null;
            if (!is_numeric($group) || (int) $group < 1
                || (string)(int)$group !== (string)$group) {
                return self::review('WEB_GROUP_ABSENT_OR_AMBIGUOUS');
            }
            $groups[(int)$group] = true;
        }

        // For every SIF source group, load ALL WEB members to detect reused
        // group numbers across academic years/entities before offering a link.
        $groupIds = array_keys($groups);
        $groupMarks = implode(',', array_fill(0, count($groupIds), '?'));
        $allWeb = $web->prepare(
            "SELECT ID, FACTURA_RELACIONADA, `ANY`, ENTITAT
             FROM inscripcions WHERE FACTURA_RELACIONADA IN ($groupMarks) LIMIT 5001"
        );
        $allWeb->execute($groupIds);
        $allRows = $allWeb->fetchAll(PDO::FETCH_ASSOC);
        if (count($allRows) > 5000) return self::review('EXCESSIVE_GROUP_MEMBERSHIP');

        $webRows = array_map(static fn (array $row): array => [
            'id' => $row['ID'],
            'factura_relacionada' => $row['FACTURA_RELACIONADA'],
            'academic_year' => $row['ANY'],
            'entity' => $row['ENTITAT'],
        ], $allRows);
        $result = $this->planner->plan([
            'uuid_factura' => $uuid,
            'document_type' => $docType,
            'confirmed_in_sif' => true,
        ], $sifLinks, $webRows);
        $result['live_sif_verified'] = true;
        $result['cross_database_atomic_snapshot'] = false;
        return $result;
    }

    private static function review(string $reason): array
    {
        return [
            'status' => 'REVIEW_REQUIRED',
            'ready_for_write' => false,
            'payment_authorized' => false,
            'invoice_download_authorized' => false,
            'reason_codes' => [$reason],
            'candidates' => [],
            'live_sif_verified' => false,
            'cross_database_atomic_snapshot' => false,
        ];
    }
}
