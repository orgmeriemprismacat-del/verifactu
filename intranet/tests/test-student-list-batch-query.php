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
    $check(substr_count($sql, ' UNION ALL ') === $n - 1, 'One ordinal per input');
    $check(str_contains($sql, 'SELECT ' . ($n - 1) . ' AS pos'), 'Last ordinal present');
    $check(str_contains($sql, 'LEFT JOIN inscripcions'), 'Missing DNI retained');
    $check(str_contains($sql, 'ORDER BY e.DATA_INSC ASC, e.ID ASC LIMIT 1'), 'Earliest enrollment and stable tie');
    $check(str_contains($sql, 'COLLATE latin1_spanish_ci'), 'Original DNI collation');
    $check(str_ends_with($sql, 'ORDER BY requested.pos'), 'Preserve input order');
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
echo 'STUDENT_LIST_BATCH_QUERY: ' . $checks . ' PASS (PHP CLI; SQL generation only, no MySQL)' . PHP_EOL;
