<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Fail-closed selection of an audit correlation for a single UC-023 CHARGE.
 * One economic receipt can have repeated events but only one correlation may
 * be certified by this bounded read-only diagnostic. Other cases need review.
 */
final class Uc023TerminalCorrelationPolicy
{
    /** @param list<mixed> $terminalCorrelations */
    public function one(array $terminalCorrelations): ?string
    {
        if (count($terminalCorrelations) !== 1
            || !is_string($terminalCorrelations[0])) {
            return null;
        }

        // Identifiers are persisted as canonical, nonblank values. Trimming
        // a stored value here could silently conflate distinct audit keys.
        $value = $terminalCorrelations[0];
        if ($value === '' || trim($value) !== $value
            || strlen($value) > 120
            || preg_match('/[\\x00-\\x1F\\x7F]/', $value) === 1) {
            return null;
        }

        return $value;
    }
}
