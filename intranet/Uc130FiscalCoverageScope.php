<?php
declare(strict_types=1);

/**
 * UC-130: commercial-group enrollment scope required BEFORE asking the SIF
 * reader whether editing is allowed. Never derive group identity from IDPAG.
 *
 * This function does not attest that the upstream membership/history queries
 * were complete. Its caller must prove completeness from authoritative DB
 * queries and pass it explicitly; false is fail-closed. All sources are
 * server-side, not identifiers from the browser.
 */
final class Uc130FiscalCoverageScope
{
    /**
     * @param list<int> $effectiveIds active commercial-group memberships
     * @param list<int> $proposedIds members in draft, including new additions
     * @param list<int> $historicalIds all historical group memberships
     * @return list<int> unique, sorted enrollment IDs requiring SIF inspection
     */
    public static function build(array $effectiveIds, array $proposedIds,
        array $historicalIds, bool $historyComplete): array
    {
        if (!$historyComplete) {
            throw new RuntimeException('UC130_COVERAGE_HISTORY_INCOMPLETE', 503);
        }
        $seen = [];
        foreach ([$effectiveIds, $proposedIds, $historicalIds] as $source) {
            if (!array_is_list($source) || count($source) > 5000) {
                throw new InvalidArgumentException('UC130_COVERAGE_SCOPE_INVALID', 422);
            }
            foreach ($source as $id) {
                if (!is_int($id) || $id < 1 || $id > 2147483647) {
                    throw new InvalidArgumentException('UC130_COVERAGE_ID_INVALID', 422);
                }
                $seen[$id] = true;
            }
        }
        if ($seen === [] || count($seen) > 5000) {
            throw new InvalidArgumentException('UC130_COVERAGE_SCOPE_INVALID', 422);
        }
        $ids = array_keys($seen);
        sort($ids, SORT_NUMERIC);
        return $ids;
    }
}
