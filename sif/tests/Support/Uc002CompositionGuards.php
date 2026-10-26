<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

/** Token-based source checks only: never loads or executes the supplied source. */
final class Uc002CompositionGuards
{
    public static function projectionHasCommittedScope(string $source): bool
    {
        $caller = self::method($source, 'afterCommit');
        $guard = self::method($source, 'assertCommittedReceiptIdentity');
        return $caller !== null && $guard !== null
            && self::before($caller, 'self::assertCommittedReceiptIdentity(', 'self::writerConfig(')
            && str_contains($guard, self::compact("(\$row['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT'"))
            && str_contains($guard, self::compact('throw SifException::conflict('))
            && str_contains($source, 'pa.TIPUS_ASSIGNACIO');
    }

    public static function replayHasOriginalPlan(string $orderedSource, string $allocatorSource): bool
    {
        $derive = self::method($orderedSource, 'derive');
        $allocate = self::method($allocatorSource, 'allocate');
        if ($derive === null || $allocate === null) { return false; }
        $missing = "if (\$uc002Ordinary && (\$paymentResult['idempotency_reused'] ?? false) === true) { throw SifException::conflict(";
        $insert = '$this->movements->insertOrReuseExternalAllocation(';
        return str_contains($derive, self::compact('$this->payments->findByIdempotencyKey('))
            && str_contains($derive, self::compact('$this->payments->findByExternalReceipt('))
            && str_contains($derive, self::compact('$this->funds->findExternalAllocationsForPayment('))
            && str_contains($derive, self::compact('if ($original === []) throw SifException::conflict('))
            && str_contains($allocate, self::compact('$this->assertExistingPlanMatches($existing, $plan, $uc002Ordinary)'))
            && self::before($allocate, $missing, $insert);
    }

    private static function before(string $body, string $first, string $second): bool
    {
        $left = strpos($body, self::compact($first));
        $right = strpos($body, self::compact($second));
        return $left !== false && $right !== false && $left < $right;
    }

    private static function method(string $source, string $name): ?string
    {
        try { $tokens = token_get_all($source, TOKEN_PARSE); }
        catch (\ParseError) { return null; }
        $found = [];
        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) { continue; }
            $j = $i + 1;
            while ($j < $count && is_array($tokens[$j])
                && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) { $j++; }
            if (!is_array($tokens[$j] ?? null) || $tokens[$j][0] !== T_STRING || $tokens[$j][1] !== $name) { continue; }
            while ($j < $count && $tokens[$j] !== '{' && $tokens[$j] !== ';') { $j++; }
            if (($tokens[$j] ?? null) !== '{') { return null; }
            $body = []; $depth = 1;
            while (++$j < $count) {
                $token = $tokens[$j];
                if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) { $depth++; }
                if ($token === '}' && --$depth === 0) { break; }
                $body[] = $token;
            }
            if ($depth !== 0) { return null; }
            $found[] = self::normalize($body);
        }
        // Ambiguous methods in a multi-class source are not accepted silently.
        return count($found) === 1 ? $found[0] : null;
    }

    private static function compact(string $fragment): string
    {
        return self::normalize(token_get_all('<?php ' . $fragment));
    }

    private static function normalize(array $tokens): string
    {
        $result = '';
        foreach ($tokens as $token) {
            if (!is_array($token)) { $result .= $token; continue; }
            if (in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) { continue; }
            // Encode string tokens so a quoted example of a guard cannot pass
            // as executable syntax. Source and expected fragments use the same encoding.
            $result .= $token[0] === T_CONSTANT_ENCAPSED_STRING
                ? '<string:' . base64_encode($token[1]) . '>' : $token[1];
        }
        return $result;
    }
}
