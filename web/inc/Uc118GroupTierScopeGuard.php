<?php
declare(strict_types=1);

/**
 * UC-118/091: reject a tier that belongs to a different commercial scope.
 * This does NOT invent a priority between a TOTS rule and a specific rule.
 * Readers must independently require exactly ONE effective tier for the
 * accepted number of members; ambiguity always remains fail-closed.
 */
final class Uc118GroupTierScopeGuard
{
    public static function assertApplicable(
        mixed $tierCourse, mixed $tierEdition,
        string $selectedCourse, string $selectedEdition,
        mixed $selectedHours
    ): void {
        if (!is_string($tierCourse) || !is_string($tierEdition)
            || $tierCourse === '' || $tierEdition === ''
            || $selectedCourse === '' || $selectedEdition === ''
            || !preg_match('/^[A-Za-z0-9_-]{1,10}$/D', $selectedCourse)
            || !preg_match('/^[A-Za-z0-9]{1,2}$/D', $selectedEdition)
            || $tierCourse !== trim($tierCourse)
            || $tierEdition !== trim($tierEdition)
        ) {
            throw new DomainException('UC118_GROUP_TIER_SCOPE_INVALID');
        }

        // The legacy schema documents CURS as TOTS/course code/course hours;
        // MES is either TOTS or an academic edition code, not a calendar month.
        $courseMatches = strcasecmp($tierCourse, 'TOTS') === 0
            || strcasecmp($tierCourse, $selectedCourse) === 0;
        if (!$courseMatches && $selectedHours !== null) {
            if ((!is_string($selectedHours) && !is_int($selectedHours))
                || !preg_match('/^[1-9][0-9]{0,7}$/D', (string) $selectedHours)
                || (string) (int) $selectedHours !== (string) $selectedHours) {
                throw new DomainException('UC118_GROUP_TIER_SCOPE_INVALID');
            }
            $courseMatches = $tierCourse === (string) $selectedHours;
        }
        $editionMatches = strcasecmp($tierEdition, 'TOTS') === 0
            || strcasecmp($tierEdition, $selectedEdition) === 0;

        if (!$courseMatches || !$editionMatches) {
            throw new DomainException('UC118_GROUP_TIER_SCOPE_MISMATCH');
        }
    }
}
