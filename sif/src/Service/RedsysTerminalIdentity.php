<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Compare the numeric terminal identifier, not its zero padding.
 * Never normalize a bank order, merchant, amount, or signature envelope. */
final class RedsysTerminalIdentity
{
    public static function matches(mixed $left,mixed $right):bool
    {
        if(!is_string($left)||!is_string($right)
            ||!preg_match('/^[0-9]{1,3}$/D',$left)||!preg_match('/^[0-9]{1,3}$/D',$right))return false;
        $a=ltrim($left,'0');$b=ltrim($right,'0');
        return $a!==''&&$a===$b;
    }
}
