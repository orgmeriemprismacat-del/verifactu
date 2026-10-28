<?php
declare(strict_types=1);

// Execute the exact reporting loop from the worker with fake I/O boundaries.
// This tests orchestration, NOT CLI bootstrap, SQL, locking or real fencing.
// Optional argument permits a negative regression against the baseline source.
$path = $argv[1] ?? dirname(__DIR__) . '/scripts/sync-web-invoice-relations.php';
$source = file_get_contents($path);
$start = strpos($source, "    \$counts = ['DONE'");
$end = strrpos($source, "\n} catch (Throwable \$error) {");
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('Worker reporting-loop boundaries changed; revalidate test');
}
$body = substr($source, $start, $end - $start);
// No copied implementation: the closure runs the selected worker's own loop.
$execute = static function (array $outcomes, array $finishes) use ($body): array {
    $outbox = new class($outcomes, $finishes) {
        private int $next = 0;
        public function __construct(private array $outcomes, private array $finishes) {}
        public function claim(mixed $db): ?array {
            if ($this->next >= count($this->outcomes)) return null;
            return ['uuid' => (string) $this->next++, 'token' => 'synthetic'];
        }
        public function finish(mixed $db, array $claim, string $state, string $code): bool {
            return $this->finishes[(int) $claim['uuid']];
        }
    };
    $writer = new class($outcomes) {
        public function __construct(private array $outcomes) {}
        public function sync(mixed $sif, mixed $web, string $uuid): string {
            $outcome = $this->outcomes[(int) $uuid];
            if ($outcome === 'REVIEW') throw new DomainException('SYNTHETIC_CONFLICT');
            if ($outcome === 'RETRY') throw new RuntimeException('synthetic outage');
            return $outcome;
        }
    };
    $sif = $web = null;
    $max = 20;
    ob_start();
    try {
        eval($body);
        return json_decode(ob_get_contents(), true, 64, JSON_THROW_ON_ERROR);
    } finally {
        ob_end_clean();
    }
};
$cases = [
    'no claim' => [[], [], 0, 0, []],
    'confirmed DONE' => [['DONE'], [true], 1, 0, ['DONE' => 1]],
    'confirmed SKIPPED' => [['SKIPPED'], [true], 1, 0, ['SKIPPED' => 1]],
    'confirmed REVIEW_REQUIRED' => [['REVIEW'], [true], 1, 0, ['REVIEW_REQUIRED' => 1]],
    'confirmed RETRY' => [['RETRY'], [true], 1, 0, ['RETRY' => 1]],
    'lost lease after WEB success' => [['DONE'], [false], 0, 1, []],
    'lost lease after WEB outage' => [['RETRY'], [false], 0, 1, []],
    'lost lease after business conflict' => [['REVIEW'], [false], 0, 1, []],
    'lost lease then accepted next claim' => [['DONE', 'DONE'], [false, true], 1, 1, ['DONE' => 1]],
];
$pass = $fail = 0;
foreach ($cases as $name => [$outcomes, $finishes, $processed, $lost, $states]) {
    $expected = array_replace(['DONE' => 0, 'RETRY' => 0, 'REVIEW_REQUIRED' => 0, 'SKIPPED' => 0], $states);
    $actual = $execute($outcomes, $finishes);
    $ok = ($actual['processed'] ?? null) === $processed
        && ($actual['lease_lost'] ?? 0) === $lost
        && ($actual['states'] ?? null) === $expected;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
}
echo "WEB relation worker reporting: {$pass} PASS / {$fail} FAIL (fake I/O, actual source loop).\n";
exit($fail > 0 ? 1 : 0);
