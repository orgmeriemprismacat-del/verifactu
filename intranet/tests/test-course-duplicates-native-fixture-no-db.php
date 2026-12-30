<?php
declare(strict_types=1);
// Regression for the native MySQL fixture, not evidence that MySQL or DEV ran.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/CourseDuplicateReader.php';
function fixtureCheck(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
$fixture = file_get_contents(__DIR__ . '/fixtures/cur011-duplicates-native-mysql-dev.sql');
if (!is_string($fixture)) throw new RuntimeException('fixture missing');
foreach ([1 => 0, 2 => 50] as $page => $offset) {
    $re = '~/\* CUR011_READER_PAGE' . $page . '_BEGIN \*/\n(.*?)\n/\* CUR011_READER_PAGE' . $page . '_END \*/~s';
    fixtureCheck(preg_match($re, $fixture, $match) === 1 &&
        $match[1] === str_replace('OFFSET ?', 'OFFSET ' . $offset, CourseDuplicateReader::sql()),
        'native page ' . $page . ' is canonical reader with bound offset');
}
$plain = trim((string) preg_replace('~^--[^\n]*\n|/\*.*?\*/~ms', '', $fixture));
fixtureCheck(str_starts_with($plain, 'WITH RECURSIVE') && substr_count($plain, ';') === 1 &&
    preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE\s+INTO|DROP|TRUNCATE|CREATE|ALTER|GRANT|REVOKE|CALL|LOAD\s+DATA|INTO\s+(?:OUTFILE|DUMPFILE))\b/i', $plain) === 0 &&
    str_contains($plain, "DATABASE() <> 'web_dev'") && str_contains($plain, "'WRONG_DATABASE'"),
    'one read-only CTE statement; wrong database never reports PASS');
fixtureCheck(str_contains($plain, 'inscripcions(ID,') && str_contains($plain, 'informacio(CODI_CURS, DERIVA, ESTAT)') &&
    !preg_match('/\bFROM\s+`?\w+`?\s*\./i', $plain), 'CTEs shadow table names; no schema-qualified source');
// Validate the fixture and its expected pages on SQLite, using only date syntax
// adaptation and CONCAT. The native MySQL aggregate checks remain for DEV.
if (!class_exists(SQLite3::class)) { fwrite(STDERR, "SQLite3 required\n"); exit(2); }
$split = explode(",\ndetected AS (", $fixture, 2);
fixtureCheck(count($split) === 2, 'fixture includes both canonical pages');
$prefix = preg_replace_callback("~TIMESTAMP\\(DATE_SUB\\(CURDATE\\(\\), INTERVAL (\\d+) DAY\\),'(\\d{2}:\\d{2}:\\d{2})'\\)~",
    static function (array $m): string {
        $date = (new DateTimeImmutable('2026-12-30 UTC'))->modify('-' . (int)$m[1] . ' days');
        return "'" . $date->format('Y-m-d') . ' ' . $m[2] . "'";
    }, $split[0], -1, $fixtureDates);
$prefix = str_replace('DATE_SUB(CURDATE(), INTERVAL 30 DAY)', "'2026-11-30'", $prefix, $readerDates);
fixtureCheck($fixtureDates === 31 && $readerDates === 2, 'only date syntax adjusted for local SQLite replay');
$db = new SQLite3(':memory:');
$db->enableExceptions(true);
$db->createFunction('CONCAT', static fn(...$args) => in_array(null,$args,true) ? null : implode('', $args));
function fixtureRows(SQLite3 $db, string $prefix, int $page): array {
    $rs = $db->query($prefix . ' SELECT * FROM page' . $page . ' ORDER BY dni,curs,data_insc DESC,id DESC');
    $rows = [];
    while ($row = $rs->fetchArray(SQLITE3_ASSOC)) $rows[] = $row;
    $rs->finalize();
    return $rows;
}
$first = fixtureRows($db, $prefix, 1);
$second = fixtureRows($db, $prefix, 2);
$ids = static fn(array $rows): array => array_map('intval', array_column($rows,'id'));
fixtureCheck($ids($first) === array_merge([2,1,3,5,15,20,24,28],range(152,110)) &&
    $ids($second) === range(110,100), '61 synthetic matches; stable 50+1 sentinel and second page');
$small = array_filter($first, static fn(array $r): bool => (int)$r['id'] < 100);
$reasons = array_column($small, 'motiu', 'id'); ksort($reasons);
fixtureCheck($reasons === [1=>'DUPLICAT',2=>'DUPLICAT',3=>'REALITZAT',5=>'DERIVAT',15=>'DUPLICAT',20=>'DUPLICAT',24=>'REALITZAT',28=>'DUPLICAT'],
    'exact three reasons, precedence, reviewed/null, inactive, identity, date and exclusion cases');
fixtureCheck((string)$first[0]['estat'] === '1' && (int)$first[0]['pendent'] === 0 &&
    (string)$first[1]['estat'] === '0' && (int)$first[1]['pendent'] === 1 &&
    (int)$first[1]['a_pagar'] === 60 && (int)$first[1]['pagament'] === 0,
    'enrolled/unpaid and WEB amounts');
$row15 = array_column($small,null,'id')[15];
fixtureCheck($row15['pagament'] === null && (int)$row15['pendent'] === 1,
    'NULL WEB payment preserved and highlighted as pending');
$db->close();
echo "NOT VERIFIED: native MySQL/DEV; execute the SQL fixture in web_dev for 21 PASS rows\n";
