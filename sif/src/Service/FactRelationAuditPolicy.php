<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-044: conservative comparison of already-read SIF and WEB relation snapshots.
 * No persistence, payment/fiscal inference, repair authorization or student access.
 * Caller must authenticate its operator and supply complete trusted read snapshots.
 */
final class FactRelationAuditPolicy
{
    public function inspect(
        string $invoiceUuid,
        array $sifRelations,
        array $webEnrollments,
        array $webDocumentLinks,
        bool $snapshotsComplete
    ): array {
        $reasons = [];
        $add = static function (string $code) use (&$reasons): void {
            $reasons[$code] = true;
        };
        $uuid = strtolower(trim($invoiceUuid));
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1) {
            $add('INVALID_INVOICE_UUID');
        }
        if (!$snapshotsComplete) {
            $add('INCOMPLETE_SNAPSHOT');
        }
        if (count($sifRelations) > 200 || count($webEnrollments) > 200 || count($webDocumentLinks) > 500) {
            $add('EXCESSIVE_EVIDENCE');
        }

        $sources = [];
        $groupEvidence = [];
        foreach ($sifRelations as $relation) {
            if (!is_array($relation)) {
                $add('INVALID_SIF_RELATION');
                continue;
            }
            if (strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? ''))) !== 'INSCRIPCIO') {
                continue; // RECTIFIES and other source types do not grant an enrollment scope.
            }
            $id = self::positiveId($relation['SOURCE_ID'] ?? null);
            if ($id === null) {
                $add('INVALID_SIF_ENROLLMENT_ID');
                continue;
            }
            $groupRaw = $relation['FACTURA_RELACIONADA'] ?? null;
            $group = $groupRaw === null || $groupRaw === '' ? null : self::positiveId($groupRaw);
            if ($groupRaw !== null && $groupRaw !== '' && $group === null) {
                $add('INVALID_SIF_GROUP');
            }
            $groupEvidence[$id][$group === null ? 'ABSENT' : 'PRESENT'] = true;
            if (count($groupEvidence[$id]) > 1) {
                $add('MIXED_SIF_GROUP_EVIDENCE');
            }
            if (isset($sources[$id]) && $sources[$id] !== $group && $group !== null
                && $sources[$id] !== null) {
                $add('CONFLICTING_SIF_GROUPS');
            }
            if (!array_key_exists($id, $sources) || $sources[$id] === null) {
                $sources[$id] = $group;
            }
            if (($relation['ID_FACTURA_LINIA'] ?? null) === null
                && ($relation['RELATION_RESOLUTION'] ?? 'DIRECT') === 'DIRECT') {
                // Informational only: a group source is not necessarily a unique fiscal line.
                $add('DIRECT_LINE_NOT_DETERMINED');
            }
        }
        if ($sources === []) {
            $add('NO_EXPLICIT_ENROLLMENT_SOURCE');
        }

        $webGroups = [];
        $seenWeb = [];
        foreach ($webEnrollments as $row) {
            if (!is_array($row)) {
                $add('INVALID_WEB_ENROLLMENT');
                continue;
            }
            $id = self::positiveId($row['ID'] ?? null);
            if ($id === null || !array_key_exists($id, $sources)) {
                $add('UNEXPECTED_WEB_SOURCE');
                continue;
            }
            if (isset($seenWeb[$id])) {
                $add('DUPLICATED_WEB_SOURCE');
                continue;
            }
            $seenWeb[$id] = true;
            $groupRaw = $row['FACTURA_RELACIONADA'] ?? null;
            $group = $groupRaw === null || $groupRaw === '' ? null : self::positiveId($groupRaw);
            if ($group === null) {
                $add('WEB_GROUP_ABSENT_OR_INVALID');
                continue;
            }
            if ($sources[$id] !== null && $sources[$id] !== $group) {
                $add('SIF_WEB_GROUP_CONFLICT');
            }
            $webGroups[$group] = true;
        }
        if (count($seenWeb) !== count($sources)) {
            $add('WEB_SOURCE_MISSING');
        }

        $linksByGroup = [];
        foreach ($webDocumentLinks as $link) {
            if (!is_array($link)) {
                $add('INVALID_WEB_LINK');
                continue;
            }
            $linkUuid = strtolower(trim((string) ($link['SIF_UUID_FACTURA'] ?? '')));
            $group = self::positiveId($link['FACTURA_RELACIONADA'] ?? null);
            if ($linkUuid !== $uuid || $group === null) {
                $add('INVALID_WEB_DOCUMENT_LINK');
                continue;
            }
            $linksByGroup[$group] = ($linksByGroup[$group] ?? 0) + 1;
            if ($linksByGroup[$group] > 1) {
                $add('DUPLICATED_WEB_GROUP_DOCUMENT_LINK');
            }
            if (!isset($webGroups[$group])) {
                $add('WEB_LINK_WITHOUT_MATCHED_SOURCE');
            }
            if (strtoupper(trim((string) ($link['SYNC_STATE'] ?? ''))) !== 'VERIFIED') {
                $add('WEB_LINK_NOT_VERIFIED');
            }
        }
        foreach (array_keys($webGroups) as $group) {
            if (!isset($linksByGroup[$group])) {
                // In particular, #838 writer may not yet be active: not proof of fiscal error.
                $add('WEB_PROJECTION_NOT_EVIDENCED');
            }
        }
        if ($reasons === []) {
            $add('NO_CONFLICT_IN_PROVIDED_SNAPSHOTS');
        }
        $codes = array_keys($reasons);
        sort($codes, SORT_STRING);
        return [
            'status' => 'REVIEW_REQUIRED',
            'read_only' => true,
            'ready_for_write' => false,
            'fiscal_mutation_authorized' => false,
            'payment_authorized' => false,
            'individual_invoice_access_authorized' => false,
            'cross_database_atomic_snapshot' => false,
            'reason_codes' => $codes,
            'counts' => [
                'sif_relation_rows' => count($sifRelations),
                'explicit_enrollment_sources' => count($sources),
                'web_source_rows' => count($webEnrollments),
                'web_document_link_rows' => count($webDocumentLinks),
            ],
        ];
    }

    private static function positiveId(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1)) {
            return null;
        }
        $string = (string) $value;
        if (strlen($string) > 10 || (strlen($string) === 10 && strcmp($string, '2147483647') > 0)) {
            return null;
        }
        $id = (int) $string;
        return $id > 0 ? $id : null;
    }
}
