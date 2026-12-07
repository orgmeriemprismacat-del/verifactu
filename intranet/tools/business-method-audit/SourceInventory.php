<?php
declare(strict_types=1);

namespace Prisma\Intranet\Audit;

/** Offline source inspection only: never include or instantiate the audited class. */
final class SourceInventory
{
    public static function methods(string $source): array
    {
        $tokens = token_get_all($source);
        $offsets = [];
        $offset = 0;
        foreach ($tokens as $i => $token) {
            $offsets[$i] = $offset;
            $offset += strlen(is_array($token) ? $token[1] : $token);
        }
        $result = [];
        $skipUntil = -1;
        foreach ($tokens as $i => $token) {
            if ($i <= $skipUntil) continue;
            if (!is_array($token) || $token[0] !== T_FUNCTION) continue;
            $j = $i + 1;
            while (isset($tokens[$j]) && (self::trivia($tokens[$j])
                || $tokens[$j] === '&'
                || (is_array($tokens[$j]) && in_array($tokens[$j][0],
                    [T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG], true)))) $j++;
            if (!isset($tokens[$j]) || !is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING) continue;
            $name = $tokens[$j][1];
            while (isset($tokens[$j]) && $tokens[$j] !== '{' && $tokens[$j] !== ';') $j++;
            if (!isset($tokens[$j]) || $tokens[$j] !== '{') continue;
            $depth = 1;
            $end = $j;
            while ($depth > 0 && isset($tokens[++$end])) {
                $current = $tokens[$end];
                if ($current === '{' || (is_array($current)
                    && in_array($current[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $depth++;
                if ($current === '}') $depth--;
            }
            if ($depth !== 0) throw new \RuntimeException("Unclosed method: $name");
            $skipUntil = $end;
            if (isset($result[$name])) throw new \RuntimeException("Ambiguous method: $name");
            $start = $i;
            for ($k = $i - 1; $k >= 0; $k--) {
                if (self::trivia($tokens[$k])) continue;
                if (is_array($tokens[$k]) && in_array($tokens[$k][0],
                    [T_PUBLIC, T_PRIVATE, T_PROTECTED, T_STATIC, T_FINAL, T_ABSTRACT], true)) $start = $k;
                else break;
            }
            $body = substr($source, $offsets[$start], $offsets[$end] + 1 - $offsets[$start]);
            $code = '';
            foreach (array_slice($tokens, $start, $end - $start + 1) as $part) {
                $code .= is_array($part) && in_array($part[0], [T_COMMENT, T_DOC_COMMENT], true)
                    ? ' ' : (is_array($part) ? $part[1] : $part);
            }
            preg_match_all('/\$this->(\w+)\s*\(/', $code, $calls);
            preg_match_all('/\$this->(consultesBD_\w+)\s*\[\s*[\'"](\w+)[\'"]\s*\]/', $code, $queries, PREG_SET_ORDER);
            $queryRefs = [];
            foreach ($queries as $query) $queryRefs[$query[1] . '.' . $query[2]] = true;
            $inlineSql = [];
            foreach (array_slice($tokens, $start, $end - $start + 1) as $relative => $part) {
                if (!is_array($part) || $part[0] !== T_STRING || strtolower($part[1]) !== 'prepare') continue;
                $q = $start + $relative + 1;
                while (isset($tokens[$q]) && self::trivia($tokens[$q])) $q++;
                if (($tokens[$q] ?? null) !== '(') continue;
                $q++;
                while (isset($tokens[$q]) && self::trivia($tokens[$q])) $q++;
                if (is_array($tokens[$q] ?? null) && $tokens[$q][0] === T_CONSTANT_ENCAPSED_STRING)
                    $inlineSql[] = ['line' => $tokens[$q][2], 'sql_literal' => $tokens[$q][1]];
            }
            $result[$name] = [
                'start_line' => substr_count(substr($source, 0, $offsets[$start]), "\n") + 1,
                'end_line' => substr_count(substr($source, 0, $offsets[$end]), "\n") + 1,
                'sha256' => hash('sha256', $body),
                'calls' => array_values(array_unique($calls[1])),
                'query_references' => array_keys($queryRefs),
                'inline_sql_literals' => $inlineSql,
                // Source is returned to the caller for comparison, never evaluated.
                'source' => $body,
            ];
        }
        return $result;
    }

    public static function requireMethods(string $source, array $names): array
    {
        $methods = self::methods($source);
        $selected = [];
        foreach ($names as $name) {
            if (!isset($methods[$name])) throw new \RuntimeException("Missing method: $name");
            $selected[$name] = $methods[$name];
        }
        return $selected;
    }

    /** SQL literal provenance. No eval; duplicate definitions are preserved. */
    public static function queryDefinitions(string $source, array $references): array
    {
        $wanted = array_fill_keys($references, true);
        $tokens = token_get_all($source);
        $scope = null;
        $definitions = [];
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[0] === T_STRING
                && str_starts_with($token[1], 'consultesBD_')) {
                $j = $i + 1;
                while (isset($tokens[$j]) && self::trivia($tokens[$j])) $j++;
                if (($tokens[$j] ?? null) === '=') $scope = $token[1];
            }
            if ($scope === null || !is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) continue;
            $name = substr($token[1], 1, -1);
            $ref = "$scope.$name";
            if (!isset($wanted[$ref])) continue;
            $j = $i + 1;
            while (isset($tokens[$j]) && self::trivia($tokens[$j])) $j++;
            if (!is_array($tokens[$j] ?? null) || $tokens[$j][0] !== T_DOUBLE_ARROW) continue;
            $j++;
            while (isset($tokens[$j]) && self::trivia($tokens[$j])) $j++;
            if (!is_array($tokens[$j] ?? null) || $tokens[$j][0] !== T_CONSTANT_ENCAPSED_STRING) {
                throw new \RuntimeException("Nonliteral SQL requires manual inspection: $ref");
            }
            $definitions[] = ['reference' => $ref, 'line' => $token[2], 'sql_literal' => $tokens[$j][1]];
        }
        foreach ($references as $ref) {
            if (!in_array($ref, array_column($definitions, 'reference'), true))
                throw new \RuntimeException("Unresolved query definition: $ref");
        }
        return $definitions;
    }

    private static function trivia(mixed $token): bool
    {
        return is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
    }
}
