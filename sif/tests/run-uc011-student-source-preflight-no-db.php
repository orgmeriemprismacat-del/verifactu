<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalStudentHistorySourcePreflight as Preflight;

if (PHP_SAPI !== 'cli') exit(2);
$passed = 0;
$failed = 0;
$test = static function (string $title, callable $execute) use (&$passed, &$failed): void {
    try { $execute(); $passed++; echo "PASS {$title}\n"; }
    catch (Throwable $error) { $failed++; echo "FAIL {$title}: " . $error->getMessage() . "\n"; }
};
$assert = static function (bool $condition): void {
    if (!$condition) throw new RuntimeException('ASSERTION_FAILED');
};
$reject = static function (array $rows, string $expected) use ($assert): void {
    try { Preflight::inspect($rows); }
    catch (InvalidArgumentException $error) {
        $assert($error->getMessage() === $expected);
        return;
    }
    throw new RuntimeException('EXPECTED_' . $expected);
};
$enroll = static fn (string $id, string $dni): array => ['ID' => $id, 'DNI' => $dni];
$good = [$enroll('11','00000000X'),$enroll('12','00000000X'),$enroll('20','11111111X')];
$test('valid-source-and-group-count', static function () use ($good,$assert): void {
    $out=Preflight::inspect($good);
    $assert($out === ['enrollments'=>3,'student_groups'=>2,'invalid_identity_rows'=>0]);
});
$test('generator-source-supported', static function () use ($good,$assert): void {
    $generator = (static function () use ($good): Generator {
        foreach ($good as $row) yield $row;
    })();
    $assert(Preflight::inspect($generator)['enrollments'] === 3);
});
$test('same-student-duplicate-source-id-is-rejected', static function () use ($enroll,$reject): void {
    $reject([$enroll('11','00000000X'),$enroll('11','00000000X')], 'DUPLICATE_SOURCE_ENROLLMENT_ID');
});
$test('cross-student-duplicate-source-id-is-rejected', static function () use ($enroll,$reject): void {
    $reject([$enroll('11','00000000X'),$enroll('11','11111111X')], 'DUPLICATE_SOURCE_ENROLLMENT_ID');
});
$test('leading-zero-alias-of-enrollment-id-is-rejected', static function () use ($enroll,$reject): void {
    $reject([$enroll('11','00000000X'),$enroll('00011','11111111X')], 'DUPLICATE_SOURCE_ENROLLMENT_ID');
});
$test('reappearing-student-group-fails-before-output', static function () use ($enroll,$reject): void {
    $reject([$enroll('11','00000000X'),$enroll('12','11111111X'),$enroll('13','00000000X')], 'INPUT_NOT_GROUPED_BY_STUDENT');
});
$test('non-increasing-ids-in-same-group-are-rejected', static function () use ($enroll,$reject): void {
    $reject([$enroll('12','00000000X'),$enroll('11','00000000X')], 'SOURCE_ENROLLMENT_IDS_NOT_ORDERED');
});
$test('case-insensitive-trimmed-dni-groups', static function () use ($enroll,$assert): void {
    $out=Preflight::inspect([$enroll('11',' x1234567a '),$enroll('12','X1234567A')]);
    $assert($out['student_groups'] === 1);
});
$test('invalid-identity-rows-are-isolated', static function () use ($enroll,$assert): void {
    $out=Preflight::inspect([$enroll('11',''),$enroll('12','!')]);
    $assert($out === ['enrollments'=>2,'student_groups'=>2,'invalid_identity_rows'=>2]);
});
$test('empty-export-is-rejected', static fn () => $reject([], 'EMPTY_SOURCE_ENROLLMENT_EXPORT'));
$test('zero-id-rejected', static fn () => $reject([$enroll('0','00000000X')], 'INVALID_SOURCE_ENROLLMENT_ID'));
$test('non-numeric-id-rejected', static fn () => $reject([$enroll('1; DROP','00000000X')], 'INVALID_SOURCE_ENROLLMENT_ID'));
$test('very-large-id-rejected', static fn () => $reject([$enroll('999999999999999999999','00000000X')], 'INVALID_SOURCE_ENROLLMENT_ID'));
$test('missing-identity-field-rejected', static fn () => $reject([['ID'=>'11']], 'INVALID_SOURCE_ENROLLMENT_ROW'));
$test('list-row-rejected', static fn () => $reject([['11','00000000X']], 'INVALID_SOURCE_ENROLLMENT_ROW'));
$test('twenty-thousand-inscriptions-in-one-student-allowed', static function () use ($assert): void {
    $rows=(static function (): Generator {
        for ($id=1; $id<=20000; $id++) yield ['ID'=>(string)$id,'DNI'=>'00000000X'];
    })();
    $out=Preflight::inspect($rows);
    $assert($out['enrollments']===20000 && $out['student_groups']===1);
});
$test('twenty-thousand-and-one-inscriptions-rejected-before-batch', static function () use ($assert): void {
    $rows=(static function (): Generator {
        for ($id=1; $id<=20001; $id++) yield ['ID'=>(string)$id,'DNI'=>'00000000X'];
    })();
    try { Preflight::inspect($rows); }
    catch (InvalidArgumentException $error) {
        $assert($error->getMessage()==='UNBOUNDED_STUDENT_INSCRIPTIONS');
        return;
    }
    throw new RuntimeException('EXPECTED_GROUP_BOUND');
});
$test('canonical-id-removes-leading-zero-alias', static function () use ($assert): void {
    $assert(Preflight::canonicalId('00011') === 11);
    $assert(Preflight::canonicalId('11') === 11);
    $assert(Preflight::canonicalId(11) === 11);
});
$test('canonical-origin-index-matches-zero-prefixed-enrollment', static function () use ($assert): void {
    $originIndex=[11=>['invoice-1'=>true]];
    $assert(!isset($originIndex['00011'])); // Existing bug in unnormalized batch lookup.
    $assert(isset($originIndex[Preflight::canonicalId('00011')]['invoice-1']));
});
$test('canonical-id-never-truncates-18-digit-source-ids', static function () use ($assert): void {
    $assert(Preflight::canonicalId('999999999999999999') === 999999999999999999);
    $assert(Preflight::canonicalId('000999999999999999999') === 999999999999999999);
});
$test('known-sif-origin-zero-alias-resolves-source-enrollment', static function () use ($assert): void {
    $known = [11 => true, 12 => true];
    $assert(Preflight::requireKnownId('00011', $known) === 11);
    $assert(Preflight::requireKnownId('12', $known) === 12);
});
$test('orphan-sif-origin-rejected-before-any-projection', static function () use ($assert): void {
    try { Preflight::requireKnownId('999', [11 => true]); }
    catch (InvalidArgumentException $error) {
        $assert($error->getMessage() === 'ORPHAN_SOURCE_ENROLLMENT_LINK');
        return;
    }
    throw new RuntimeException('EXPECTED_ORPHAN_SOURCE_ENROLLMENT_LINK');
});
echo json_encode(['suite'=>'UC011_STUDENT_SOURCE_PREFLIGHT','passed'=>$passed,'failed'=>$failed,
    'mysql'=>'NOT_EXECUTED','source'=>'SYNTHETIC'],JSON_THROW_ON_ERROR),"\n";
exit($failed===0 && $passed===22?0:1);
