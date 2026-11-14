<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Compare the numeric identity of a Redsys terminal (documented as 3/N).
 *
 * The signed callback bytes remain immutable. This only treats an existing
 * stored "1" and Redsys' "001" as the same *numeric* terminal after signature
 * verification; it never coalesces malformed input or distinct terminals.
 */
final class RedsysTerminalNumber
{
    public static function same(mixed $intentTerminal, mixed $signedTerminal): bool
    {
        if (!is_string($intentTerminal) || !is_string($signedTerminal)
            || preg_match('/^[0-9]{1,3}$/D', $intentTerminal) !== 1
            || preg_match('/^[0-9]{1,3}$/D', $signedTerminal) !== 1
        ) {
            return false;
        }

        return hash_equals(
            str_pad($intentTerminal, 3, '0', STR_PAD_LEFT),
            str_pad($signedTerminal, 3, '0', STR_PAD_LEFT)
        );
    }
}
