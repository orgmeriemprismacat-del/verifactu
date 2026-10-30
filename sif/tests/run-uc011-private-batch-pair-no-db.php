<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalStudentPrivateAtomicPublisher as FilePublisher;
use Prisma\Sif\Service\HistoricalStudentPrivateBatchPairPublisher as Pair;

if (PHP_SAPI !== 'cli') exit(2);
$body = static fn (string $tag): string => json_encode([
    'contract' => 'UC011-STUDENT-HISTORY-V1',
    'student_key' => hash('sha256', 'UC011-SYNTHETIC|' . $tag),
    'read_only' => true, 'ready_for_import' => false,
    'error_code' => 'STUDENT_RECONSTRUCTION_REVIEW_REQUIRED',
    'record_count' => 1, 'issues' => ['INVALID_STUDENT_HISTORY'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
$meta = static fn (string $payload, string $name): string => json_encode([
    'contract' => 'UC011-STUDENT-BATCH-V1',
    'source_fingerprint_sha256' => hash('sha256', 'synthetic-frozen-sources'),
    'batch' => (int) substr($name, strlen('batch-')), 'count' => 1,
    'jsonl_sha256' => hash('sha256', $payload),
    'read_only' => true, 'ledger_written' => false, 'fully_reconciled' => false,
], JSON_THROW_ON_ERROR) . "\n";
if (($argv[1] ?? '') === '--child') {
    try {
        $directory = (string) ($argv[2] ?? '');
        $name = (string) ($argv[3] ?? '');
        $payload = $body((string) ($argv[4] ?? 'X'));
        $state = Pair::publishOrReuse($directory, $name, $payload, $meta($payload, $name));
        exit(match ($state) {
            Pair::WRITTEN => 0, Pair::REUSED => 10, Pair::RECOVERED => 12,
            default => 13,
        });
    } catch (RuntimeException $error) {
        exit($error->getMessage() === 'IMMUTABLE_BATCH_CONFLICT' ? 11 : 13);
    }
}
$root = sys_get_temp_dir() . '/uc011_pair_' . bin2hex(random_bytes(7));
if (!mkdir($root, 0700)) exit(2);
$passed = 0; $failed = 0;
$assert = static function (bool $ok): void { if (!$ok) throw new RuntimeException('ASSERTION_FAILED'); };
$expect = static function (callable $fn, string $message): void {
    try { $fn(); } catch (RuntimeException $error) {
        if ($error->getMessage() === $message) return;
        throw $error;
    }
    throw new RuntimeException('MISSING_' . $message);
};
$check = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try { $fn(); $passed++; echo "PASS {$name}\n"; }
    catch (Throwable $error) { $failed++; echo "FAIL {$name}: {$error->getMessage()}\n"; }
};
$directory = static function (string $suffix) use ($root): string {
    $path = $root . '/' . $suffix;
    if (!mkdir($path, 0700)) throw new RuntimeException('FIXTURE_MKDIR_FAILED');
    return $path;
};
$runWorkers = static function (string $dir, string $name, array $tags) use ($assert): array {
    if (!function_exists('proc_open')) throw new RuntimeException('PROC_OPEN_REQUIRED');
    $processes = [];
    foreach ($tags as $tag) {
        $process = proc_open([PHP_BINARY, __FILE__, '--child', $dir, $name, $tag],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('PROC_START_FAILED');
        fclose($pipes[0]);
        $processes[] = [$process, $pipes];
    }
    $exits = [];
    foreach ($processes as [$process, $pipes]) {
        stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exits[] = proc_close($process);
    }
    $assert(count($exits) === count($tags));
    return $exits;
};
$cleanup = static function (string $path) use (&$cleanup): void {
    if (is_link($path) || is_file($path)) { unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $cleanup($path . '/' . $item);
    }
    rmdir($path);
};
try {
    $check('write-private-pair-with-hashes', static function () use ($directory, $body, $meta, $assert): void {
        $dir = $directory('write'); $data = $body('A');
        $assert(Pair::publishOrReuse($dir, 'batch-000001', $data, $meta($data, 'batch-000001')) === Pair::WRITTEN);
        $assert(file_get_contents($dir . '/batch-000001.jsonl') === $data);
        $assert(file_get_contents($dir . '/batch-000001.manifest.json') === $meta($data, 'batch-000001'));
        foreach (['batch-000001.jsonl', 'batch-000001.manifest.json', '.batch-000001.lock', '.batch-000001.intent.json'] as $name) {
            $assert((fileperms($dir . '/' . $name) & 0077) === 0);
        }
    });
    $check('exact-replay-is-reused', static function () use ($root, $body, $meta, $assert): void {
        $data = $body('A');
        $assert(Pair::publishOrReuse($root . '/write', 'batch-000001', $data, $meta($data, 'batch-000001')) === Pair::REUSED);
    });
    $check('same-snapshot-can-continue-at-another-batch-number',
        static function () use ($directory, $body, $meta, $assert): void {
            $dir = $directory('same-snapshot-two-batches');
            foreach ([31, 32] as $number) {
                $name = 'batch-' . str_pad((string) $number, 6, '0', STR_PAD_LEFT);
                $data = $body((string) $number);
                $assert(Pair::publishOrReuse($dir, $name, $data, $meta($data, $name)) === Pair::WRITTEN);
            }
            $binding = $dir . '/.uc011-source-binding.json';
            $assert(is_file($binding) && (fileperms($binding) & 0077) === 0);
        });
    $check('different-snapshot-cannot-create-a-different-batch',
        static function () use ($directory, $body, $meta, $expect, $assert): void {
            $dir = $directory('mixed-snapshot-blocked');
            $one = $body('snapshot-one');
            Pair::publishOrReuse($dir, 'batch-000033', $one, $meta($one, 'batch-000033'));
            $two = $body('snapshot-two');
            $altered = json_decode($meta($two, 'batch-000034'), true, 32, JSON_THROW_ON_ERROR);
            $altered['source_fingerprint_sha256'] = str_repeat('b', 64);
            $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000034', $two,
                json_encode($altered, JSON_THROW_ON_ERROR) . "\n"), 'IMMUTABLE_BATCH_CONFLICT');
            $assert(!file_exists($dir . '/batch-000034.jsonl'));
            $assert(is_file($dir . '/batch-000033.manifest.json'));
        });
    $check('legacy-complete-pairs-adopt-one-snapshot-without-rewriting',
        static function () use ($directory, $body, $meta, $assert): void {
            $dir = $directory('legacy-source-adoption');
            $one = $body('legacy-one');
            Pair::publishOrReuse($dir, 'batch-000035', $one, $meta($one, 'batch-000035'));
            $before = hash_file('sha256', $dir . '/batch-000035.jsonl');
            unlink($dir . '/.uc011-source-binding.json'); // older producer did not bind the directory
            $two = $body('legacy-two');
            $assert(Pair::publishOrReuse($dir, 'batch-000036', $two,
                $meta($two, 'batch-000036')) === Pair::WRITTEN);
            $assert(hash_file('sha256', $dir . '/batch-000035.jsonl') === $before);
            $assert(is_file($dir . '/.uc011-source-binding.json'));
        });
    $check('unbound-legacy-directory-with-divergent-batches-is-rejected',
        static function () use ($directory, $body, $meta, $expect, $assert): void {
            $dir = $directory('legacy-divergent');
            $other = $directory('legacy-divergent-other');
            $one = $body('first');
            Pair::publishOrReuse($dir, 'batch-000037', $one, $meta($one, 'batch-000037'));
            $two = $body('second');
            $changed = json_decode($meta($two, 'batch-000038'), true, 32, JSON_THROW_ON_ERROR);
            $changed['source_fingerprint_sha256'] = str_repeat('c', 64);
            Pair::publishOrReuse($other, 'batch-000038', $two,
                json_encode($changed, JSON_THROW_ON_ERROR) . "\n");
            unlink($dir . '/.uc011-source-binding.json');
            foreach (['jsonl', 'manifest.json'] as $suffix) {
                $name = 'batch-000038.' . $suffix;
                $assert(rename($other . '/' . $name, $dir . '/' . $name));
            }
            $three = $body('third');
            $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000039', $three,
                $meta($three, 'batch-000039')), 'IMMUTABLE_BATCH_CONFLICT');
            $assert(!file_exists($dir . '/.uc011-source-binding.json'));
            $assert(!file_exists($dir . '/batch-000039.jsonl'));
        });
    $check('interrupted-valid-jsonl-recovered-not-overwritten', static function () use ($directory, $body, $meta, $assert): void {
        $dir = $directory('recover'); $data = $body('B');
        Pair::publishOrReuse($dir, 'batch-000002', $data, $meta($data, 'batch-000002'));
        unlink($dir . '/batch-000002.manifest.json'); // simulate crash after JSONL
        $before = hash_file('sha256', $dir . '/batch-000002.jsonl');
        $assert(Pair::publishOrReuse($dir, 'batch-000002', $data, $meta($data, 'batch-000002')) === Pair::RECOVERED);
        $assert(hash_file('sha256', $dir . '/batch-000002.jsonl') === $before);
        $assert(Pair::publishOrReuse($dir, 'batch-000002', $data, $meta($data, 'batch-000002')) === Pair::REUSED);
    });
    $check('different-interrupted-jsonl-is-a-hard-conflict', static function () use ($directory, $body, $meta, $expect, $assert): void {
        $dir = $directory('different'); $source = $body('C');
        Pair::publishOrReuse($dir, 'batch-000003', $source, $meta($source, 'batch-000003'));
        unlink($dir . '/batch-000003.manifest.json');
        $other = $body('D');
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000003', $other, $meta($other, 'batch-000003')), 'IMMUTABLE_BATCH_CONFLICT');
        $assert(file_get_contents($dir . '/batch-000003.jsonl') === $source);
        $assert(!file_exists($dir . '/batch-000003.manifest.json'));
    });
    $check('manifest-without-jsonl-is-not-recovered', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('meta-only'); $data = $body('E');
        Pair::publishOrReuse($dir, 'batch-000004', $data, $meta($data, 'batch-000004'));
        unlink($dir . '/batch-000004.jsonl');
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000004', $data, $meta($data, 'batch-000004')), 'IMMUTABLE_BATCH_CONFLICT');
    });
    $check('unmarked-legacy-jsonl-orphan-requires-review', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('no-intent'); $data = $body('L');
        FilePublisher::publish($dir . '/batch-000013.jsonl', $data);
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000013', $data, $meta($data, 'batch-000013')), 'IMMUTABLE_BATCH_CONFLICT');
    });
    $check('intent-only-crash-resumes-the-same-snapshot', static function () use ($directory, $body, $meta, $assert): void {
        $dir = $directory('intent-only'); $data = $body('M');
        Pair::publishOrReuse($dir, 'batch-000014', $data, $meta($data, 'batch-000014'));
        unlink($dir . '/batch-000014.jsonl');
        unlink($dir . '/batch-000014.manifest.json');
        $assert(Pair::publishOrReuse($dir, 'batch-000014', $data, $meta($data, 'batch-000014')) === Pair::RECOVERED);
        $assert(file_get_contents($dir . '/batch-000014.jsonl') === $data);
    });
    $check('complete-legacy-pair-without-intent-is-reusable', static function () use ($directory, $body, $meta, $assert): void {
        $dir = $directory('legacy-pair'); $data = $body('N');
        Pair::publishOrReuse($dir, 'batch-000015', $data, $meta($data, 'batch-000015'));
        unlink($dir . '/.batch-000015.intent.json');
        $assert(Pair::publishOrReuse($dir, 'batch-000015', $data, $meta($data, 'batch-000015')) === Pair::REUSED);
        $assert(!file_exists($dir . '/.batch-000015.intent.json'));
    });
    $check('existing-manifest-mismatch-never-overwritten', static function () use ($directory, $body, $meta, $expect, $assert): void {
        $dir = $directory('meta-conflict'); $data = $body('F');
        Pair::publishOrReuse($dir, 'batch-000005', $data, $meta($data, 'batch-000005'));
        $path = $dir . '/batch-000005.manifest.json';
        $before = hash_file('sha256', $path);
        $wrong = json_decode($meta($data, 'batch-000005'), true, 32, JSON_THROW_ON_ERROR);
        $wrong['source_fingerprint_sha256'] = str_repeat('a', 64);
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000005', $data,
            json_encode($wrong, JSON_THROW_ON_ERROR) . "\n"), 'IMMUTABLE_BATCH_CONFLICT');
        $assert(hash_file('sha256', $path) === $before);
    });
    $check('symlinks-never-followed', static function () use ($directory, $body, $meta, $expect, $assert): void {
        $dir = $directory('links'); $source = $dir . '/protected';
        file_put_contents($source, 'original');
        foreach (['.batch-000006.lock', 'batch-000007.jsonl', 'batch-000008.manifest.json', '.batch-000012.intent.json'] as $target) {
            $link = $dir . '/' . $target;
            symlink($source, $link);
            $name = preg_match('/batch-[0-9]{6}/', $target, $m) ? $m[0] : 'batch-000006';
            $data = $body('G');
            try {
                $expect(static fn () => Pair::publishOrReuse($dir, $name, $data, $meta($data, $name)), 'IMMUTABLE_BATCH_CONFLICT');
                $assert(file_get_contents($source) === 'original');
            } finally { unlink($link); }
        }
    });
    $check('invalid-batch-name-and-permissive-dir-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('invalid'); $data = $body('H');
        $expect(static fn () => Pair::publishOrReuse($dir, '../batch-000001', $data, $meta($data, 'batch-000001')), 'UNSAFE_PRIVATE_BATCH_DIRECTORY');
        chmod($dir, 0755);
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000001', $data, $meta($data, 'batch-000001')), 'UNSAFE_PRIVATE_BATCH_DIRECTORY');
        chmod($dir, 0700);
    });
    $check('eight-same-payload-workers-write-once-then-reuse', static function () use ($directory, $runWorkers, $body, $meta, $assert): void {
        $dir = $directory('parallel-same');
        $codes = $runWorkers($dir, 'batch-000009', array_fill(0, 8, 'I'));
        $assert(count(array_filter($codes, static fn ($n) => $n === 0)) === 1);
        $assert(count(array_filter($codes, static fn ($n) => $n === 10)) === 7);
        $data = $body('I');
        $assert(file_get_contents($dir . '/batch-000009.jsonl') === $data);
        $assert(file_get_contents($dir . '/batch-000009.manifest.json') === $meta($data, 'batch-000009'));
    });
    $check('eight-different-payload-workers-one-winner-seven-conflicts', static function () use ($directory, $runWorkers, $body, $meta, $assert): void {
        $dir = $directory('parallel-different');
        $tags = ['A','B','C','D','E','F','G','H'];
        $codes = $runWorkers($dir, 'batch-000010', $tags);
        $assert(count(array_filter($codes, static fn ($n) => $n === 0)) === 1);
        $assert(count(array_filter($codes, static fn ($n) => $n === 11)) === 7);
        $file = file_get_contents($dir . '/batch-000010.jsonl');
        $assert(in_array($file, array_map($body, $tags), true));
        $assert(file_get_contents($dir . '/batch-000010.manifest.json') === $meta($file, 'batch-000010'));
    });
    $check('orphan-recovery-is-serialized-under-concurrency', static function () use ($directory, $runWorkers, $body, $meta, $assert): void {
        $dir = $directory('parallel-recovery'); $data = $body('K');
        Pair::publishOrReuse($dir, 'batch-000011', $data, $meta($data, 'batch-000011'));
        unlink($dir . '/batch-000011.manifest.json');
        $codes = $runWorkers($dir, 'batch-000011', array_fill(0, 8, 'K'));
        $assert(count(array_filter($codes, static fn ($n) => $n === 12)) === 1);
        $assert(count(array_filter($codes, static fn ($n) => $n === 10)) === 7);
        $assert(file_get_contents($dir . '/batch-000011.manifest.json') === $meta($data, 'batch-000011'));
    });
    $check('manifest-hash-mismatch-rejected-before-lock-creation', static function () use ($directory, $body, $meta, $expect, $assert): void {
        $dir = $directory('bad-hash'); $jsonl = $body('P');
        $bad = json_decode($meta($jsonl, 'batch-000020'), true, 32, JSON_THROW_ON_ERROR);
        $bad['jsonl_sha256'] = str_repeat('f', 64);
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000020', $jsonl,
            json_encode($bad, JSON_THROW_ON_ERROR) . "\n"), 'INVALID_PRIVATE_BATCH_MANIFEST');
        $assert(!file_exists($dir . '/.batch-000020.lock'));
    });
    $check('manifest-wrong-batch-number-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('wrong-number'); $jsonl = $body('Q');
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000021', $jsonl,
            $meta($jsonl, 'batch-000020')), 'INVALID_PRIVATE_BATCH_MANIFEST');
    });
    $check('manifest-inaccurate-row-count-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('bad-count'); $jsonl = $body('R');
        $bad = json_decode($meta($jsonl, 'batch-000022'), true, 32, JSON_THROW_ON_ERROR);
        $bad['count'] = 2;
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000022', $jsonl,
            json_encode($bad, JSON_THROW_ON_ERROR) . "\n"), 'INVALID_PRIVATE_BATCH_MANIFEST');
    });
    $check('manifest-missing-source-fingerprint-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('missing-origin'); $jsonl = $body('S');
        $bad = json_decode($meta($jsonl, 'batch-000023'), true, 32, JSON_THROW_ON_ERROR);
        unset($bad['source_fingerprint_sha256']);
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000023', $jsonl,
            json_encode($bad, JSON_THROW_ON_ERROR) . "\n"), 'INVALID_PRIVATE_BATCH_MANIFEST');
    });
    $check('manifest-false-readonly-claim-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('bad-flag'); $jsonl = $body('T');
        $bad = json_decode($meta($jsonl, 'batch-000024'), true, 32, JSON_THROW_ON_ERROR);
        $bad['ledger_written'] = true;
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000024', $jsonl,
            json_encode($bad, JSON_THROW_ON_ERROR) . "\n"), 'INVALID_PRIVATE_BATCH_MANIFEST');
    });
    $check('malformed-manifest-json-rejected', static function () use ($directory, $body, $expect): void {
        $dir = $directory('malformed'); $jsonl = $body('U');
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000025', $jsonl,
            '{"contract":'), 'INVALID_PRIVATE_BATCH_MANIFEST');
    });
    $check('jsonl-without-newline-rejected-even-when-hash-matches', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('no-newline'); $jsonl = rtrim($body('V'), "\n");
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000026', $jsonl,
            $meta($jsonl, 'batch-000026')), 'INVALID_PRIVATE_BATCH_MANIFEST');
    });
    $check('exact-live-finishBatch-shape-accepted-with-two-jsonl-records', static function () use ($directory, $body, $assert): void {
        $dir = $directory('live-shape');
        $jsonl = $body('a') . $body('b');
        $meta = json_encode([
            'contract' => 'UC011-STUDENT-BATCH-V1',
            'source_fingerprint_sha256' => str_repeat('c', 64),
            'batch' => 27, 'count' => 2, 'jsonl_sha256' => hash('sha256', $jsonl),
            'read_only' => true, 'ledger_written' => false, 'fully_reconciled' => false,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $assert(Pair::publishOrReuse($dir, 'batch-000027', $jsonl, $meta) === Pair::WRITTEN);
        $assert(Pair::publishOrReuse($dir, 'batch-000027', $jsonl, $meta) === Pair::REUSED);
        $assert(file_get_contents($dir . '/batch-000027.manifest.json') === $meta);
    });
    $check('zero-batch-identity-rejected-before-publishing', static function () use ($directory, $body, $meta, $expect, $assert): void {
        $dir = $directory('zero-batch'); $jsonl = $body('X');
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000000', $jsonl,
            $meta($jsonl, 'batch-000000')), 'INVALID_PRIVATE_BATCH_MANIFEST');
        $assert(!file_exists($dir . '/.batch-000000.lock'));
    });
    $check('non-json-row-rejected-even-with-correct-manifest-hash', static function () use ($directory, $meta, $expect, $assert): void {
        $dir = $directory('invalid-jsonl'); $jsonl = "NOT_JSON\n";
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000028', $jsonl,
            $meta($jsonl, 'batch-000028')), 'INVALID_PRIVATE_BATCH_RECORD');
        $assert(!file_exists($dir . '/.batch-000028.lock'));
    });
    $check('non-object-row-rejected', static function () use ($directory, $meta, $expect): void {
        $dir = $directory('non-object'); $jsonl = "[]\n";
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000029', $jsonl,
            $meta($jsonl, 'batch-000029')), 'INVALID_PRIVATE_BATCH_RECORD');
    });
    $check('unrecognized-contract-row-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('wrong-contract'); $jsonl = str_replace('UC011-STUDENT-HISTORY-V1', 'WRONG', $body('C'));
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000030', $jsonl,
            $meta($jsonl, 'batch-000030')), 'INVALID_PRIVATE_BATCH_RECORD');
    });
    $check('personally-identifying-top-level-field-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('person-data'); $r = json_decode($body('D'),true,32,JSON_THROW_ON_ERROR);
        $r['DNI'] = 'TEST-NIF'; $jsonl = json_encode($r,JSON_THROW_ON_ERROR)."\n";
        $expect(static fn () => Pair::publishOrReuse($dir, 'batch-000031', $jsonl,
            $meta($jsonl, 'batch-000031')), 'INVALID_PRIVATE_BATCH_RECORD');
    });
    $check('duplicate-student-key-rejected-within-batch', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('same-subject'); $jsonl = $body('D') . $body('D');
        $m = json_decode($meta($jsonl,'batch-000032'),true,32,JSON_THROW_ON_ERROR);
        $m['count']=2;
        $expect(static fn () => Pair::publishOrReuse($dir,'batch-000032',$jsonl,
            json_encode($m,JSON_THROW_ON_ERROR)."\n"), 'INVALID_PRIVATE_BATCH_RECORD');
    });
    $check('per-student-error-cannot-claim-ready-for-import', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('fake-ready'); $r = json_decode($body('E'),true,32,JSON_THROW_ON_ERROR);
        $r['ready_for_import']=true; $jsonl=json_encode($r,JSON_THROW_ON_ERROR)."\n";
        $expect(static fn () => Pair::publishOrReuse($dir,'batch-000033',$jsonl,
            $meta($jsonl,'batch-000033')), 'INVALID_PRIVATE_BATCH_RECORD');
    });
    $check('invalid-error-code-rejected', static function () use ($directory, $body, $meta, $expect): void {
        $dir = $directory('fake-error'); $r = json_decode($body('F'),true,32,JSON_THROW_ON_ERROR);
        $r['error_code']='SUCCESS';$jsonl=json_encode($r,JSON_THROW_ON_ERROR)."\n";
        $expect(static fn () => Pair::publishOrReuse($dir,'batch-000034',$jsonl,
            $meta($jsonl,'batch-000034')), 'INVALID_PRIVATE_BATCH_RECORD');
    });
    $check('valid-readonly-student-projection-is-accepted', static function () use ($directory, $meta, $assert): void {
        $dir = $directory('real-projection');$r=[
            'contract'=>'UC011-STUDENT-HISTORY-V1',
            'student_key'=>str_repeat('a',64),'read_only'=>true,
            'economic_ledger_mutations'=>false,'fiscal_ledger_mutations'=>false,
            'fully_reconciled'=>false,'authoritative_pending_balance_cents'=>null,
            'enrollment_count'=>1,'enrollments'=>[['enrollment_id'=>123]],
            'totals'=>[],'events'=>[],'issues'=>[],'requires_review'=>true,
        ];
        $r['projection_sha256']=hash('sha256',json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $jsonl=json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        $assert(Pair::publishOrReuse($dir,'batch-000035',$jsonl,$meta($jsonl,'batch-000035'))===Pair::WRITTEN);
    });
    $check('forged-student-projection-hash-rejected', static function () use ($directory, $meta, $expect): void {
        $dir = $directory('wrong-projection-hash');$r=[
            'contract'=>'UC011-STUDENT-HISTORY-V1',
            'student_key'=>str_repeat('b',64),'read_only'=>true,
            'economic_ledger_mutations'=>false,'fiscal_ledger_mutations'=>false,
            'fully_reconciled'=>false,'authoritative_pending_balance_cents'=>null,
            'enrollment_count'=>1,'enrollments'=>[['enrollment_id'=>123]],
            'totals'=>[],'events'=>[],'issues'=>[],'requires_review'=>true,
            'projection_sha256'=>str_repeat('0',64),
        ];
        $jsonl=json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        $expect(static fn () => Pair::publishOrReuse($dir,'batch-000036',$jsonl,$meta($jsonl,'batch-000036')),
            'INVALID_PRIVATE_BATCH_RECORD');
    });
    $check('non-authoritative-balance-cannot-be-claimed', static function () use ($directory, $meta, $expect): void {
        $dir = $directory('fake-authority');$r=[
            'contract'=>'UC011-STUDENT-HISTORY-V1',
            'student_key'=>str_repeat('c',64),'read_only'=>true,
            'economic_ledger_mutations'=>false,'fiscal_ledger_mutations'=>false,
            'fully_reconciled'=>false,'authoritative_pending_balance_cents'=>100,
            'enrollment_count'=>1,'enrollments'=>[['enrollment_id'=>123]],
            'totals'=>[],'events'=>[],'issues'=>[],'requires_review'=>true,
        ];
        $r['projection_sha256']=hash('sha256',json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $jsonl=json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        $expect(static fn () => Pair::publishOrReuse($dir,'batch-000037',$jsonl,$meta($jsonl,'batch-000037')),
            'INVALID_PRIVATE_BATCH_RECORD');
    });
    // A checksum proves integrity, not that an unreviewed nested field lacks
    // personal data. Recalculate both projection and manifest SHA in each
    // adversarial fixture so only the schema gate can reject the payload.
    $makeNestedProjection = static function(): array {
        return [
            'contract'=>'UC011-STUDENT-HISTORY-V1',
            'student_key'=>str_repeat('d',64),'read_only'=>true,
            'economic_ledger_mutations'=>false,'fiscal_ledger_mutations'=>false,
            'fully_reconciled'=>false,'authoritative_pending_balance_cents'=>null,
            'enrollment_count'=>1,'enrollments'=>[['enrollment_id'=>123]],
            'totals'=>[],'events'=>[],'issues'=>[],'requires_review'=>true,
        ];
    };
    $nestedJson = static function(array $row): string {
        $row['projection_sha256'] = hash('sha256',json_encode($row,
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        return json_encode($row,
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    };
    $nestedInvalid = [
        'nested-DNI-in-enrollment' => static function(array &$row):void {
            $row['enrollments'][0]['DNI']='SYNTHETIC_PRIVATE_ID';
        },
        'nested-email-in-event' => static function(array &$row):void {
            $row['events'][]=['type'=>'SIF_CHARGE','enrollment_id'=>123,
                'date'=>null,'amount_cents'=>10,'evidence_class'=>'SIF_CONFIRMED_OTHER_SOURCE',
                'reference'=>null,'email'=>'never@published.invalid'];
        },
        'nested-name-in-issue' => static function(array &$row):void {
            $row['issues'][]=['enrollment_id'=>123,'code'=>'REVIEW_REQUIRED','name'=>'SYNTHETIC'];
        },
        'nested-NIF-in-event-reference' => static function(array &$row):void {
            $row['events'][]=['type'=>'SIF_CHARGE','enrollment_id'=>123,
                'date'=>null,'amount_cents'=>10,'evidence_class'=>'SIF_CONFIRMED_OTHER_SOURCE',
                'reference'=>['uuid_payment'=>'payment-1','NIF'=>'SYNTHETIC_PRIVATE_ID']];
        },
        'nested-unreviewed-total' => static function(array &$row):void {
            $row['totals']['unreviewed_amount']='999.00';
        },
        'nested-object-in-uuid-list' => static function(array &$row):void {
            $row['enrollments'][0]['sif_invoice_uuids']=[['DNI'=>'SYNTHETIC_PRIVATE_ID']];
        },
    ];
    $nestedIndex=38;
    foreach ($nestedInvalid as $label => $mutate) {
        $check($label.' rejected despite matching hashes',static function() use (
            $directory,$makeNestedProjection,$nestedJson,$meta,$expect,$mutate,$nestedIndex
        ):void {
            $dir=$directory('nested-'.$nestedIndex);
            $row=$makeNestedProjection();
            $mutate($row);
            $jsonl=$nestedJson($row);
            $name='batch-'.str_pad((string)$nestedIndex,6,'0',STR_PAD_LEFT);
            $expect(static fn()=>Pair::publishOrReuse($dir,$name,$jsonl,$meta($jsonl,$name)),
                'INVALID_PRIVATE_BATCH_RECORD');
        });
        $nestedIndex++;
    }
    $check('valid complete nested projection is accepted',static function() use (
        $directory,$makeNestedProjection,$nestedJson,$meta,$assert
    ):void {
        $dir=$directory('valid-nested');
        $row=$makeNestedProjection();
        $row['enrollments'][0]=[
            'enrollment_id'=>123,'course_code'=>'CURS1','course_year'=>'2024',
            'course_month'=>'04','inscription_type'=>'STANDARD',
            'enrolled_at'=>'2024-04-01','idpag'=>null,'billing_group_id'=>null,
            'contracted_cents'=>100,'legacy_paid_snapshot_cents'=>0,
            'legacy_paid_at_indicator'=>null,'installment_indicator'=>null,
            'fraction_note_present'=>false,'sif_charge_cents'=>100,
            'sif_refund_cents'=>0,'sif_compensation_cents'=>0,
            'sif_invoice_uuids'=>['invoice-1'],
            'pending_balance_authoritative_cents'=>null,
            'reconciliation_status'=>'REVIEW_REQUIRED',
            'sif_net_attributed_cents'=>100,
            'legacy_vs_sif_net_difference_cents'=>-100,
            'indicative_uncovered_cents'=>0,
        ];
        $row['totals']=[
            'contracted_cents'=>100,'legacy_paid_snapshot_cents'=>0,
            'sif_charge_cents'=>100,'sif_refund_cents'=>0,
            'sif_compensation_cents'=>0,
        ];
        $row['events'][]=['type'=>'SIF_CHARGE','enrollment_id'=>123,
            'date'=>'2024-04-01','amount_cents'=>100,
            'evidence_class'=>'SIF_CONFIRMED_MIGRATION_PROVENANCE',
            'reference'=>['uuid_payment'=>'payment-1','uuid_factura'=>'invoice-1','allocation_id'=>10]];
        $row['issues'][]=['enrollment_id'=>123,'code'=>'LEGACY_PAID_SNAPSHOT_DIFFERS_FROM_SIF'];
        $name='batch-000044';$jsonl=$nestedJson($row);
        $assert(Pair::publishOrReuse($dir,$name,$jsonl,$meta($jsonl,$name))===Pair::WRITTEN);
    });
} finally { $cleanup($root); }
echo json_encode(['suite' => 'UC011_PRIVATE_BATCH_PAIR', 'passed' => $passed,
    'failed' => $failed, 'mysql' => 'NOT_EXECUTED'], JSON_THROW_ON_ERROR), "\n";
exit($passed === 44 && $failed === 0 ? 0 : 1);
