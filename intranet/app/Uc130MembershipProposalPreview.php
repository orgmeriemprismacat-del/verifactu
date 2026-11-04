<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/Uc130GroupProposalPreview.php';

/** Composition wrapper; delegates all monetary rules to the exact #1310 helper.
 * Sources must be resolved and authorized on the server, never from request prices.
 * This class does not fetch tariffs, persist drafts or authorize confirmation.
 */
final class Uc130MembershipProposalPreview
{
    /** @param list<array<string,mixed>> $before @param list<array<string,mixed>> $after */
    public static function build(array $before, array $after, string $version): array
    {
        $old = $before === [] ? null : Uc130GroupProposalPreview::build($before, $version);
        $next = Uc130GroupProposalPreview::build($after, $version);
        $oldRows = [];
        foreach ($old['entries'] ?? [] as $row) $oldRows[$row['id_insc']] = $row;
        $newRows = [];
        foreach ($next['entries'] as $row) $newRows[$row['id_insc']] = $row;
        $ids = array_unique(array_merge(array_keys($oldRows), array_keys($newRows)));
        sort($ids, SORT_NUMERIC);
        $changes = [];
        foreach ($ids as $id) {
            $left = $oldRows[$id] ?? null;
            $right = $newRows[$id] ?? null;
            $changes[] = [
                'id_insc' => $id,
                'membership' => $left === null ? 'ADDED' : ($right === null ? 'REMOVED' : 'RETAINED'),
                'before' => $left,
                'after' => $right,
            ];
        }
        return [
            'source_version' => $version,
            'changes' => $changes,
            'before_total_cents' => $old['current_total_cents'] ?? 0,
            'after_total_cents' => $next['candidate_total_cents'],
            'difference_total_cents' => $next['candidate_total_cents'] === null ? null
                : $next['candidate_total_cents'] - ($old['current_total_cents'] ?? 0),
            'effective_members' => array_keys($oldRows),
            'effective_total_cents' => $old['current_total_cents'] ?? 0,
            'complete' => $next['complete'],
            'requires_fiscal_review' => ($old['requires_fiscal_review'] ?? false) || $next['requires_fiscal_review'],
            'can_apply' => false,
            'writes_performed' => false,
            'authoritative_fiscal_balance' => null,
        ];
    }
}
