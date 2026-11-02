<?php
declare(strict_types=1);

/**
 * Classify explicitly pending professional profiles without manufacturing
 * accreditations for a new school year.
 *
 * A pending profile is read from informacio.ID_PERFILS_PENDENT for a pack
 * component and removed only when that component already has a matching
 * confirmed record in perfils for its own school year, hours and GTAF.
 *
 * No SQL, writes, financial implications or unverified carry-forward.
 */
final class WebPendingProfiles
{
    /** @return list<int> */
    public static function parseIds(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }
        $ids = [];
        foreach (explode('|', $raw) as $token) {
            $token = trim($token);
            if (preg_match('/^[1-9][0-9]{0,9}$/D', $token) !== 1) {
                continue;
            }
            $id = (int) $token;
            if ($id > 0 && !isset($ids[$id])) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /**
     * @param list<array{pack:string, component:string, pending:?string, confirmed:?int}> $rows
     * @return array<string, list<int>>
     */
    public static function groupPendingByPack(array $rows): array
    {
        $components = [];
        foreach ($rows as $row) {
            $packId = (string) $row['pack'];
            $componentId = (string) $row['component'];
            if ($packId === '' || $componentId === '') {
                continue;
            }
            foreach (self::parseIds($row['pending']) as $id) {
                $components[$packId][$componentId]['pending'][$id] = true;
            }
            $confirmed = $row['confirmed'];
            if ($confirmed !== null && $confirmed > 0) {
                $components[$packId][$componentId]['confirmed'][$confirmed] = true;
            }
        }

        $out = [];
        foreach ($components as $packId => $componentRows) {
            $ids = [];
            foreach ($componentRows as $component) {
                foreach ($component['pending'] ?? [] as $id => $_present) {
                    // Existing accreditation takes precedence only within the
                    // same component/edition; other components can stay pending.
                    if (!isset($component['confirmed'][$id])) {
                        $ids[$id] = (int) $id;
                    }
                }
            }
            if ($ids !== []) {
                $out[$packId] = array_values($ids);
            }
        }
        return $out;
    }

    /**
     * Marketing ETIQ_PERFIL ("80_1|40_2") is not proof of accreditation.
     * @return list<int>
     */
    public static function parseMarketingIds(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }
        $ids = [];
        foreach (explode('|', $raw) as $entry) {
            if (preg_match('/^[0-9]+_([1-9][0-9]{0,9})$/D', trim($entry), $match) === 1) {
                $id = (int) $match[1];
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }
}
