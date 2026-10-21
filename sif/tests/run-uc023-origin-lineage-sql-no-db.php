<?php

declare(strict_types=1);

// This is a read-only source-contract test, not a MySQL execution.
$source = file_get_contents(__DIR__ . '/../scripts/verify-manual-installment-evidence.php');
if ($source === false) {
    fwrite(STDERR, "FAIL UC-023 inspector SQL source unavailable\n");
    exit(1);
}

$extract = static function (string $php): ?string {
    $pattern = '/\bEXISTS\s*\(\s*SELECT\s+1\s+FROM\s+fact_rels\s+fr\b(.*?)\)\s+AS\s+HAS_LINE_ENROLLMENT_LINK\b/s';
    if (preg_match_all($pattern, $php, $matches) !== 1) {
        return null;
    }
    return $matches[1][0];
};
$clause = $extract($source);
if ($clause === null) {
    fwrite(STDERR, "FAIL missing or ambiguous UC-023 line enrollment EXISTS\n");
    exit(1);
}
$checks = [
    'exact invoice ownership' => '/\bfr\.UUID_FACTURA\s*=\s*m\.UUID_FACTURA\b/',
    'exact fiscal line ownership' => '/\bfr\.ID_FACTURA_LINIA\s*=\s*m\.ID_FACTURA_LINIA\b/',
    'inscription source type' => "/\\bfr\\.SOURCE_TYPE\\s*=\\s*'INSCRIPCIO'/",
    'destination inscription identity' => '/\bfr\.SOURCE_ID\s*=\s*m\.ID_INSC_DESTI\b/',
    'origin-only or historical null relation' => "/\\bfr\\.RELATION_TYPE\\s+IS\\s+NULL\\s+OR\\s+fr\\.RELATION_TYPE\\s*=\\s*'ORIGIN'/",
];
$validate = static function (string $sql) use ($checks): bool {
    foreach ($checks as $regex) {
        if (preg_match($regex, $sql) !== 1) {
            return false;
        }
    }
    return preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|ALTER|DROP)\b/i', $sql) !== 1;
};
$pass = 0;
$fail = 0;
$assert = static function (string $label, bool $condition) use (&$pass, &$fail): void {
    if ($condition) {
        ++$pass;
        echo "PASS {$label}\n";
    } else {
        ++$fail;
        fwrite(STDERR, "FAIL {$label}\n");
    }
};
foreach ($checks as $label => $regex) {
    $assert($label, preg_match($regex, $clause) === 1);
}
$assert('complete lineage contract is accepted', $validate($clause));
foreach ([
    'wrong invoice' => 'fr.UUID_FACTURA = m.UUID_FACTURA',
    'unbound invoice line' => 'fr.ID_FACTURA_LINIA = m.ID_FACTURA_LINIA',
    'other source type' => "fr.SOURCE_TYPE = 'INSCRIPCIO'",
    'other recipient' => 'fr.SOURCE_ID = m.ID_INSC_DESTI',
    'origin requirement removed' => "fr.RELATION_TYPE IS NULL OR fr.RELATION_TYPE = 'ORIGIN'",
] as $label => $needle) {
    $assert($label . ' is rejected', $validate(str_replace($needle, '', $clause)) === false);
}
$assert('non-origin relationship does not certify enrollment',
    $validate(str_replace("'ORIGIN'", "'CREDIT_NOTE'", $clause)) === false);
$assert('SQL mutation appended is rejected', $validate($clause . ' UPDATE ledger') === false);
$assert('second link query is not silently accepted',
    $extract($source . "\nEXISTS (SELECT 1 FROM fact_rels fr) AS HAS_LINE_ENROLLMENT_LINK") === null);
echo "UC023 fiscal line origin SQL contract: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 && $pass === 14 ? 0 : 1);
