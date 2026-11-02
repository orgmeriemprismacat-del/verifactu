<?php

declare(strict_types=1);

/** Pure policy tests, plus the live writer's ordering contract; no DB/SMTP. */
require dirname(__DIR__) . '/app/inc/Uc111JasomEnrollmentLink.php';

$passed = 0;
function uc111Equal(mixed $expected, mixed $actual): void
{
    global $passed;
    if ($expected !== $actual) throw new RuntimeException('UC111 atomic expectation failed');
    ++$passed;
}
function uc111Denied(callable $call, string $code): void
{
    global $passed;
    try { $call(); }
    catch (RuntimeException $e) {
        if ($e->getMessage() !== $code) throw $e;
        ++$passed;
        return;
    }
    throw new RuntimeException('UC111 atomic policy accepted invalid input');
}

uc111Equal(true, Uc111JasomEnrollmentLink::applies('JASOM', true));
foreach ([['JASOM', false], ['USOC', true], ['CURS', true], ['', true]] as [$course, $novice]) {
    uc111Equal(false, Uc111JasomEnrollmentLink::applies($course, $novice));
}
foreach ([['inscripcions' => 'InnoDB', 'recent_titulat' => 'InnoDB'],
          ['inscripcions' => 'INNODB', 'recent_titulat' => 'innodb']] as $tables) {
    Uc111JasomEnrollmentLink::assertTransactionalTableMap($tables);
    ++$passed;
}
foreach ([[], ['inscripcions'=>'InnoDB'], ['recent_titulat'=>'InnoDB'],
          ['inscripcions'=>'MyISAM','recent_titulat'=>'InnoDB'],
          ['inscripcions'=>'InnoDB','recent_titulat'=>'MyISAM'],
          ['inscripcions'=>'InnoDB','recent_titulat'=>'InnoDB','other'=>'InnoDB'],
          ['inscripcions'=>'','recent_titulat'=>'InnoDB']] as $bad) {
    uc111Denied(static fn () => Uc111JasomEnrollmentLink::assertTransactionalTableMap($bad), 'UC111_JASOM_INNODB_REQUIRED');
}
uc111Equal(1, (function (): int { Uc111JasomEnrollmentLink::assertExactlyOneWrite(1); return 1; })());
foreach ([0, -1, 2, 10] as $count) {
    uc111Denied(static fn () => Uc111JasomEnrollmentLink::assertExactlyOneWrite($count), 'UC111_JASOM_LINK_WRITE_FAILED');
}
foreach ([0, 1, 2, '0', '1', '2'] as $state) {
    Uc111JasomEnrollmentLink::assertReplayStates([$state]);
    ++$passed;
}
foreach ([[], [0, 0], [1, 2], [null], [false], [true], [1.0], ['00'], ['1junk'], ['3'], [3], ['0e0']] as $states) {
    uc111Denied(static fn () => Uc111JasomEnrollmentLink::assertReplayStates($states), 'UC111_JASOM_REPLAY_REVIEW_REQUIRED');
}

$writer = file_get_contents(dirname(__DIR__) . '/public/ajax/enviarInscripcio.php');
if (!is_string($writer)) throw new RuntimeException('UC111 writer not readable');
$position = static function (string $needle) use ($writer): int {
    $pos = strpos($writer, $needle);
    if ($pos === false) throw new RuntimeException('UC111 writer missing: ' . $needle);
    return $pos;
};
$preflight = $position('Uc111JasomEnrollmentLink::assertTransactionalTables(');
$receiptBegin = $position('$uc107Attempt->begin(');
$transaction = $position('$connexio->beginTransaction();');
$insert = $position('Uc111JasomEnrollmentLink::insertPending(');
$complete = $position('$uc107Attempt->complete(');
$commit = $position('$connexio->commitTransaction();');
$confirm = $position('$uc107Scope->confirmPersisted((int) $idInserit);');
uc111Equal(true, $preflight < $receiptBegin);
uc111Equal(true, $transaction < $insert);
uc111Equal(true, $insert < $complete && $complete < $commit && $commit < $confirm);
uc111Equal(1, substr_count($writer, 'Uc111JasomEnrollmentLink::insertPending('));
uc111Equal(0, substr_count($writer, 'INSERT INTO recent_titulat'));
$replay = $position('Uc111JasomEnrollmentLink::assertReplayLink(');
uc111Equal(true, $receiptBegin < $replay && $replay < $position('$uc107Scope->confirmPersisted($uc107Attempt->enrollmentId());'));
$helper = file_get_contents(dirname(__DIR__) . '/app/inc/Uc111JasomEnrollmentLink.php');
if (!is_string($helper)) throw new RuntimeException('UC111 helper not readable');
uc111Equal(true, str_contains($helper, 'INSERT INTO recent_titulat (ID_INSC, VALIDAT) VALUES (?, 0)'));
uc111Equal(true, str_contains($helper, "bind_param('i', \$enrollmentId)"));
uc111Equal(true, str_contains($helper, 'SELECT VALIDAT FROM recent_titulat WHERE ID_INSC = ? LIMIT 2'));

echo "UC111 JASOM atomic enrollment: {$passed} PASS / 0 FAIL; no MySQL/SMTP.\n";
