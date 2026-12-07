<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicProfilesReadOnlyPage.php';

function pendingAssert(bool $ok, string $reason): void {
    if (!$ok) { fwrite(STDERR, "FAIL: $reason\n"); exit(1); }
}

// The real source is a pipe-delimited list in informacio. A mixed comma list
// is also supported for compatibility, without matching partial IDs.
$profiles = [
    [1, 'Atenció a la diversitat', 100],
    [2, 'Inclusió', 80],
    [3, 'Competència digital docent', 60],
    [12, 'Altres competències', 50],
];
$candidates = [
    ['2026/2027', 'CODA', 40, 'G1', 'Curs A', '/cursos/a', '1|2|3|12'],
    ['2026/2027', 'CODA', 40, 'G1', 'Curs A', '/cursos/a', '1|2|3|12'],
    ['2026/2027', 'CODB', 40, 'G1', 'Curs B', '/cursos/b', '2,3'],
    ['2026/2027', 'CODC', 40, null, 'Curs C', '/cursos/c', '1'],
    ['2026/2027', 'CODD', 40, 'G1', 'Curs D', '/cursos/d', '2'],
    ['2026/2027', 'CODE', 40, 'G1', 'Curs E', '/cursos/e', '12'],
];
$approved = [
    // Exactly the same edition: remove only this one pending ID.
    ['CODA', 40, '2026/2027', 'G1', 1],
    ['CODD', 40, '2026/2027', 'G1', 2],
    // Prior-year and other GTAF approvals must not count as current approvals.
    ['CODB', 40, '2025/2026', 'G1', 2],
    ['CODB', 40, '2026/2027', 'G2', 3],
    ['CODC', 40, '2026/2027', '', 1],
    // Other hours must not make a pending current edition look approved.
    ['CODE', 80, '2026/2027', 'G1', 12],
];
$rows = PublicProfilesReadOnlyPage::reconcilePendingProfiles($candidates, $profiles, $approved);
$found = [];
foreach ($rows as $row) {
    pendingAssert(count($row) === 7 && $row[6] === 'PENDENT', 'correct pending status');
    $found[$row[1] . '|' . $row[5]] = $row;
}
pendingAssert(count($rows) === 7, 'seven unique pending course/profile combinations');
pendingAssert(!isset($found['1|/cursos/a']), 'matching edition approval suppresses pending 1');
pendingAssert(!isset($found['2|/cursos/d']), 'matching edition approval suppresses pending 2');
pendingAssert(isset($found['2|/cursos/a']) && isset($found['3|/cursos/a'])
    && isset($found['12|/cursos/a']), 'different pending profile IDs preserved');
pendingAssert(isset($found['2|/cursos/b']) && isset($found['3|/cursos/b']),
    'prior year / other GTAF do not suppress pending');
pendingAssert(isset($found['1|/cursos/c']), 'NULL GTAF is different from empty GTAF');
pendingAssert(isset($found['12|/cursos/e']), 'different edition hours do not suppress pending');
pendingAssert($found['12|/cursos/e'][3] === 50, 'hours are profile-required hours');
pendingAssert(PublicProfilesReadOnlyPage::reconcilePendingProfiles([], $profiles, $approved) === [],
    'no explicit pending source means no fabricated pending courses');

echo "WEB profiles pending same-edition reconciliation PASS (no DB/network)\n";
