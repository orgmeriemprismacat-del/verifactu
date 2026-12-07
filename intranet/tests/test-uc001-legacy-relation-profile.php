<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc001LegacyRelationProfile.php';

$ok = 0;
$errors = [];
function uc001ProfileCheck(string $name, callable $check, ?int $errorCode = null): void
{
    global $ok, $errors;
    try {
        $passed = $check();
        if ($errorCode === null && $passed === true) {++$ok; return;}
        $errors[] = "$name: unexpected successful response";
    } catch (Throwable $e) {
        if ($errorCode !== null && $e->getCode() === $errorCode) {++$ok; return;}
        $errors[] = "$name: unexpected " . $e::class . ' code=' . $e->getCode();
    }
}

$queries = Uc001LegacyRelationProfile::aggregateSql();
$columns = Uc001LegacyRelationProfile::columns();
uc001ProfileCheck('only two approved tables', static fn() => array_keys($queries) === ['factures', 'inscripcions']);
uc001ProfileCheck('columns fixed', static fn() => $columns === [
    'factures' => 'factura_relacionada', 'inscripcions' => 'FACTURA_RELACIONADA',
]);
foreach ($queries as $table => $sql) {
    uc001ProfileCheck("$table SELECT only", static fn() => preg_match('/^SELECT COUNT\(\*\)/', $sql) === 1);
    uc001ProfileCheck("$table no write or timing SQL", static fn() =>
        preg_match('/\b(?:INSERT|UPDATE|DELETE|ALTER|DROP|INTO|OUTFILE|LOAD_FILE|FOR\s+UPDATE|SLEEP|GET_LOCK)\b/i', $sql) === 0);
    uc001ProfileCheck("$table no literals of student data", static fn() =>
        !str_contains($sql, 'DNI') && !str_contains($sql, 'EMAIL') && !str_contains($sql, 'IDPAG'));
    uc001ProfileCheck("$table grouped counts only", static fn() =>
        str_contains($sql, 'AS c_total') && str_contains($sql, 'AS c_null')
        && str_contains($sql, 'AS c_empty') && str_contains($sql, 'AS c_zero')
        && str_contains($sql, 'AS c_positive') && str_contains($sql, 'AS c_overflow')
        && str_contains($sql, 'AS c_malformed'));
    uc001ProfileCheck("$table positive with leading zeros", static fn() =>
        str_contains($sql, "REGEXP '^0*[1-9][0-9]*$'") && str_contains($sql, "TRIM(LEADING '0' FROM v)"));
    uc001ProfileCheck("$table overflow compared to PHP_INT_MAX", static fn() =>
        str_contains($sql, "BINARY '" . PHP_INT_MAX . "'"));
    uc001ProfileCheck("$table exact source only", static fn() =>
        str_contains($sql, 'FROM ' . $table . ') AS src')
        && str_contains($sql, 'CAST(' . $columns[$table] . ' AS CHAR)')
        && !str_contains($sql, 'TRIM(CAST('));
    uc001ProfileCheck("$table byte-exact empty string", static fn() =>
        str_contains($sql, "BINARY v = BINARY ''")
        && str_contains($sql, 'NOT (BINARY v = BINARY'));
    uc001ProfileCheck("$table malformed values are not silently normalized", static fn() =>
        str_contains($sql, 'AS c_malformed')
        && !str_contains($sql, "SUM(v = '')"));
}
uc001ProfileCheck('metadata SELECT with bound column/table', static fn() =>
    str_starts_with(Uc001LegacyRelationProfile::metadataSql(), 'SELECT DATA_TYPE, IS_NULLABLE')
    && substr_count(Uc001LegacyRelationProfile::metadataSql(), '?') === 2);

$valid = ['total' => '20', 'null' => '3', 'empty' => '2', 'zero' => '4',
    'positive' => '7', 'overflow' => '1', 'malformed' => '3'];
uc001ProfileCheck('complete numeric partition', static fn() =>
    Uc001LegacyRelationProfile::verifyCounts($valid) === array_map('intval', $valid));
uc001ProfileCheck('all zeros is valid', static fn() =>
    Uc001LegacyRelationProfile::verifyCounts(array_fill_keys(array_keys($valid), 0))['total'] === 0);
uc001ProfileCheck('partition mismatch returns 503', static fn() =>
    Uc001LegacyRelationProfile::verifyCounts(array_replace($valid, ['total' => '21'])), 503);
uc001ProfileCheck('negative count returns 503', static fn() =>
    Uc001LegacyRelationProfile::verifyCounts(array_replace($valid, ['zero' => -1])), 503);
uc001ProfileCheck('missing column returns 503', static fn() =>
    Uc001LegacyRelationProfile::verifyCounts(array_diff_key($valid, ['malformed' => true])), 503);
uc001ProfileCheck('boolean count returns 503', static fn() =>
    Uc001LegacyRelationProfile::verifyCounts(array_replace($valid, ['positive' => true])), 503);
uc001ProfileCheck('string count outside integer range returns 503', static fn() =>
    Uc001LegacyRelationProfile::verifyCounts(array_replace($valid, ['positive' => '99999999999999999999999'])), 503);
uc001ProfileCheck('sum cannot overflow', static fn() =>
    Uc001LegacyRelationProfile::verifyCounts([
        'total' => PHP_INT_MAX, 'null' => PHP_INT_MAX,
        'empty' => 1, 'zero' => 0, 'positive' => 0, 'overflow' => 0, 'malformed' => 0,
    ]), 503);

foreach ($errors as $message) fwrite(STDERR, "[FAIL] $message\n");
echo 'UC-001 legacy profile: ' . $ok . ' PASS / ' . count($errors) . " FAIL\n";
exit($errors === [] ? 0 : 1);
