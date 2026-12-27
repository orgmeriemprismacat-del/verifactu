<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetStudentListReader.php';

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
};
foreach ([1, 2, 200] as $n) {
    $sql = IntranetStudentListReader::queryForBatch($n);
    $check(substr_count($sql, '?') === $n, 'One bound parameter per input');
    $check(str_contains($sql, 'e.DNI IN ('), 'Bound IN predicate');
    $check(str_contains($sql, 'BINARY i.DNI=BINARY e.DNI'), 'Exact document match');
    $check(str_contains($sql, 'ORDER BY i.DATA_INSC ASC,i.ID ASC LIMIT 1'), 'Earliest enrollment and stable tie');
    $check(!str_contains($sql, 'COLLATE'), 'Compatible with migrated charset');
    $check(!preg_match('/\b(UPDATE|DELETE|INSERT|CREATE|ALTER)\b/i', $sql), 'Read only');
}
foreach ([0, -1, 201] as $n) {
    try { IntranetStudentListReader::queryForBatch($n); $rejected = false; }
    catch (InvalidArgumentException $expected) { $rejected = true; }
    $check($rejected, 'Reject invalid batch sizes');
}
$check(count(array_chunk(range(1, 300), IntranetStudentListReader::BATCH_SIZE)) === 2, '300 inputs: two batches');
$check(count(array_chunk(range(1, 2000), IntranetStudentListReader::BATCH_SIZE)) === 10, '2000 inputs: ten batches');
$check(IntranetStudentListReader::read([]) === [], 'Empty list requires no database');
$rows=[['D3','alumne 10','z'],['D2','Alumne 2','z'],['D1','alumne 2','z']];
$asc=IntranetStudentListReader::render($rows,'nom',1);
$desc=IntranetStudentListReader::render($rows,'nom',0);
$check(strpos($asc,'id="D1"')<strpos($asc,'id="D2"') && strpos($asc,'id="D2"')<strpos($asc,'id="D3"'),'Original natural insensitive order and deterministic tie-breaker');
$check(strpos($desc,'id="D3"')<strpos($desc,'id="D2"') && strpos($desc,'id="D2"')<strpos($desc,'id="D1"'),'Reverse natural order');
$check(substr_count($asc,'class="v12-sort-column"')===3,'Native keyboard-sortable buttons');
$check(str_contains($asc,'id="th-nom" class="sorting asc" aria-sort="ascending"'),'Accessible ascending order');
$check(str_contains($desc,'id="th-nom" class="sorting desc" aria-sort="descending"'),'Accessible descending order');
$check(str_contains($asc,'<th scope="col">Accions</th>'),'Explicit actions column');
$check(str_contains($asc,'data-v12-result-count="3"'),'Displayed count reflects exact rows');
$check(str_contains(IntranetStudentListReader::render([],'cog',1),'data-v12-result-count="0"'),'Zero current rows are explicit');

echo 'STUDENT_LIST_BATCH_QUERY: ' . $checks . ' PASS (PHP CLI; SQL generation and rendering, no MySQL)' . PHP_EOL;
