<?php

declare(strict_types=1);

/** Structural contract on the actual checkout writer, no network/DB. */
$writer = file_get_contents(dirname(__DIR__) . '/public/ajax/enviarInscripcio.php');
if (!is_string($writer) || $writer === '') {
    throw new RuntimeException('UC111 writer unavailable for staging outbox contract');
}
$checks = [
    'preflight' => 'Uc111JasomStageOutbox::assertReady(',
    'receipt_begin' => '$uc107Attempt->begin(',
    'begin' => '$connexio->beginTransaction();',
    'novice_link' => 'Uc111JasomEnrollmentLink::insertPending(',
    'outbox_enqueue' => 'Uc111JasomStageOutbox::enqueue(',
    'price_freeze' => 'Uc111JasomCommercialPriceSnapshot::freeze(',
    'receipt_complete' => '$uc107Attempt->complete(',
    'commit' => '$connexio->commitTransaction();',
    'confirm' => '$uc107Scope->confirmPersisted((int) $idInserit);',
    'replay_outbox' => 'Uc111JasomStageOutbox::assertReplayQueued(',
    'replay_ack' => '$uc107Scope->confirmPersisted($uc107Attempt->enrollmentId());',
];
$positions = [];
foreach ($checks as $key => $needle) {
    $pos = strpos($writer, $needle);
    if ($pos === false) throw new RuntimeException('UC111 writer missing ' . $key);
    $positions[$key] = $pos;
}
$passed = 0;
function uc111AssertOrder(bool $good): void
{
    global $passed;
    if (!$good) throw new RuntimeException('UC111 outbox wiring order is unsafe');
    ++$passed;
}
uc111AssertOrder($positions['preflight'] < $positions['receipt_begin']);
uc111AssertOrder($positions['begin'] < $positions['novice_link']);
uc111AssertOrder($positions['novice_link'] < $positions['outbox_enqueue']);
uc111AssertOrder($positions['outbox_enqueue'] < $positions['price_freeze']
    && $positions['price_freeze'] < $positions['receipt_complete']);
uc111AssertOrder(str_contains($writer,'UC111_STAGE_AUTHORITATIVE_PRICE_REQUIRED'));
uc111AssertOrder(str_contains($writer,'|| $uc111NeedsLink)'));
uc111AssertOrder(str_contains(file_get_contents(dirname(__DIR__).'/app/inc/Uc111JasomStageOutbox.php'),'SOURCE_SNAPSHOT_JSON'));
uc111AssertOrder($positions['receipt_complete'] < $positions['commit']);
uc111AssertOrder($positions['commit'] < $positions['confirm']);
uc111AssertOrder($positions['receipt_begin'] < $positions['replay_outbox']
    && $positions['replay_outbox'] < $positions['replay_ack']);
uc111AssertOrder(substr_count($writer, $checks['preflight']) === 1);
uc111AssertOrder(substr_count($writer, $checks['outbox_enqueue']) === 1);
uc111AssertOrder(substr_count($writer, $checks['replay_outbox']) === 1);
uc111AssertOrder(str_contains($writer, "Uc111JasomEnrollmentLink::assertTransactionalTables("));
uc111AssertOrder(str_contains($writer, "Uc019AffiliateEnrollmentPriceFreeze::freeze("));
uc111AssertOrder(str_contains($writer, "CourseRegistrationPromotionGuard::insertPriceSnapshot("));
uc111AssertOrder(str_contains($writer, "Uc107EnrollmentWriteScope::acquire("));
uc111AssertOrder(!str_contains($writer, 'INSERT INTO recent_titulat'));
uc111AssertOrder(!str_contains($writer, 'SifNoviceEnrollmentStageClient'));
// New main includes stacked/temporal offers, never overwrite them in UC111.
uc111AssertOrder(str_contains($writer, "CourseRegistrationPromotionGuard::assertCourseTariffBinding("));
uc111AssertOrder(str_contains($writer, "CourseTemporalStackedEvidence::freeze("));
uc111AssertOrder(str_contains($writer, "CourseTemporalStackedSnapshotEnrollment::insertPair("));
uc111AssertOrder(str_contains($writer, "CourseTemporalPromotionEnrollment::insertSnapshot("));
uc111AssertOrder(strpos($writer, "CourseTemporalStackedSnapshotEnrollment::insertPair(") < $positions['novice_link']);
uc111AssertOrder(strpos($writer, "Uc019AffiliateEnrollmentPriceFreeze::freeze(") < $positions['novice_link']);
echo "UC111 staging outbox writer contract: {$passed} PASS / 0 FAIL; static only.\n";
