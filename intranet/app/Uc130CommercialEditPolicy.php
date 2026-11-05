<?php
declare(strict_types=1);

/** Pure policy over a trusted SIF adapter result. Never pass browser data here.
 * No payment authorization is granted by this policy. The economic owner must
 * authorize remaining instalments independently, including when editing is locked.
 */
final class Uc130CommercialEditPolicy
{
    /**
     * The reader must cover ALL effective members and historical obligations,
     * including removed members. A single IDPAG lookup is insufficient.
     * @param list<int> $requiredEnrollmentIds server-resolved coverage scope
     * @param list<array{id_insc:int,state:string}> $observations authoritative SIF facts
     * @return array{state:string,can_edit:bool,http_status:int,reason:string}
     */
    public static function evaluate(array $requiredEnrollmentIds, array $observations,
        bool $readerComplete, bool $previouslyLocked): array
    {
        if ($previouslyLocked) {
            return self::result('LOCKED', false, 409, 'FIRST_CONFIRMED_RECEIPT');
        }
        if (!array_is_list($requiredEnrollmentIds) || !array_is_list($observations)) {
            return self::review();
        }
        $required = [];
        foreach ($requiredEnrollmentIds as $id) {
            if (!is_int($id) || $id < 1 || isset($required[$id])) return self::review();
            $required[$id] = true;
        }
        $seen = [];
        $uncertain = !$readerComplete || $required === [];
        $pending = false;
        $confirmed = false;
        foreach ($observations as $row) {
            if (!is_array($row)) { $uncertain = true; continue; }
            $id = $row['id_insc'] ?? null;
            $state = $row['state'] ?? null;
            if (!is_int($id) || !isset($required[$id]) || isset($seen[$id])
                || !in_array($state, ['NONE', 'PENDING', 'CONFIRMED', 'UNCERTAIN'], true)) {
                $uncertain = true;
                continue;
            }
            $seen[$id] = true;
            $confirmed = $confirmed || $state === 'CONFIRMED';
            $pending = $pending || $state === 'PENDING';
            $uncertain = $uncertain || $state === 'UNCERTAIN';
        }
        if ($confirmed) return self::result('LOCKED', false, 409, 'FIRST_CONFIRMED_RECEIPT');
        if ($uncertain || count($seen) !== count($required)) return self::review();
        // An active PENDING attempt is not a confirmed receipt. However it can
        // settle during commercial editing; prohibit mutation until UC112/016
        // reconciles or definitively revokes it. Do not claim PAID or unlock.
        if ($pending) return self::result('REVIEW', false, 503, 'PAYMENT_ATTEMPT_PENDING');
        // This permits a *read-only preview* in the absence of coverage.
        // Confirmation still needs cross-system fencing and a durable lock.
        return self::result('EDITABLE', true, 200, 'NO_CONFIRMED_RECEIPT');
    }

    public static function assertEditable(array $decision): void
    {
        if (($decision['state'] ?? null) !== 'EDITABLE' || ($decision['can_edit'] ?? null) !== true) {
            $status = ($decision['state'] ?? null) === 'LOCKED' ? 409 : 503;
            throw new RuntimeException($status === 409 ? 'UC130_COMMERCIAL_LOCKED' : 'UC130_REVIEW', $status);
        }
    }

    private static function review(): array
    {
        return self::result('REVIEW', false, 503, 'COVERAGE_UNCERTAIN');
    }

    private static function result(string $state, bool $editable, int $status, string $reason): array
    {
        return ['state' => $state, 'can_edit' => $editable, 'http_status' => $status, 'reason' => $reason];
    }
}
