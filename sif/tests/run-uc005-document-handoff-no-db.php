<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }

// Execute the exact document block inside the real confirmation callback.
// This is NOT the full confirm()/SQL integration test: the issuer result is a
// fixture and PDO records unexpected writes without connecting to a database.
require dirname(__DIR__) . '/src/autoload.php';

final class Uc005DocumentHandoffPdo extends PDO
{
    public int $inserts = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'document_job')) throw new RuntimeException('Unexpected SQL');
        if (str_contains($query, 'INSERT')) ++$this->inserts;
        return new Uc005DocumentHandoffStatement();
    }
    public function lastInsertId(?string $name = null): string|false { return '1'; }
}
final class Uc005DocumentHandoffStatement extends PDOStatement
{
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
}

$source = file_get_contents(dirname(__DIR__) . '/src/Service/RectificationCommandService.php');
$callback = strpos($source, '$confirmedClassification =');
$start = $callback === false ? false : strpos($source, '$documentJobs =', $callback);
$end = strpos($source, '$after =', $start === false ? 0 : $start);
if ($start === false || $end === false) throw new RuntimeException('Cannot locate confirmation document block');
$block = substr($source, $start, $end - $start);
$run = eval('return function (PDO $db, array $issued, array $audit): array {' . $block . ' return $documentJobs; };');
// Legacy properties let this same probe reproduce the baseline's extra writes.
$context = new class {
    public object $documentJobs;
    public string $documentGeneratorVersion = 'legacy-command-v1';
    public function __construct() { $this->documentJobs = new Prisma\Sif\Repository\DocumentJobRepository(); }
};
$job = ['id' => 1, 'uuid_job' => '22222222-2222-4222-8222-222222222222',
    'type' => 'PDF', 'generator_version' => 'issuer-v1', 'status' => 'PENDING', 'reused' => false];
$passed = 0;
$failed = 0;
foreach (['first', 'replay', 'error', 'historical-ready'] as $case) {
    $db = new Uc005DocumentHandoffPdo();
    $issued = ['uuid_factura' => '11111111-1111-4111-8111-111111111111',
        'document_status' => 'PENDING', 'document_job' => $job];
    if ($case === 'replay') $issued['document_job']['reused'] = true;
    if ($case === 'error') $issued['document_job']['status'] = $issued['document_status'] = 'ERROR';
    if ($case === 'historical-ready') {
        unset($issued['document_job']);
        $issued['document_status'] = 'READY';
    }
    $expected = isset($issued['document_job']) ? [$issued['document_job']] : [];
    $actual = $run->call($context, $db, $issued, ['correlation_id' => 'uc005-document-handoff']);
    foreach (['same issuer evidence' => $actual === $expected, 'no second enqueue' => $db->inserts === 0] as $check => $ok) {
        echo ($ok ? '[PASS] ' : '[FAIL] '), $case, ': ', $check, PHP_EOL;
        $ok ? ++$passed : ++$failed;
    }
}
echo "UC-005 exact callback document block: {$passed} passed, {$failed} failed (no DB; not full confirm)\n";
exit($failed > 0 ? 1 : 0);
