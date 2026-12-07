<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/inc/Uc118GroupSummaryHtml.php';

$cases = [
    ['plain', 'Marta Garcia', 'Marta Garcia'],
    ['attribute injection', '"><img src=x onerror=alert(1)>', '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;'],
    ['html injection', '<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'],
    ['single quote', "O'Brien", 'O&#039;Brien'],
    ['ampersand', 'A&B', 'A&amp;B'],
    ['accents', 'María i Núria', 'María i Núria'],
    ['empty', '', ''],
    ['null', null, ''],
    ['integer', 23, '23'],
];

$passed = 0;
$failed = 0;
foreach ($cases as [$name, $input, $expected]) {
    $actual = Uc118GroupSummaryHtml::escape($input);
    if ($actual !== $expected) {
        ++$failed;
        echo "FAIL $name: " . var_export($actual, true) . "\n";
    } else {
        ++$passed;
    }
}
foreach ([['array', ['x']], ['object', new stdClass()]] as [$name, $invalid]) {
    try {
        Uc118GroupSummaryHtml::escape($invalid);
        ++$failed;
        echo "FAIL $name: expected rejection\n";
    } catch (InvalidArgumentException $error) {
        if ($error->getMessage() === 'UC118_GROUP_SUMMARY_VALUE_INVALID') {
            ++$passed;
        } else {
            ++$failed;
            echo "FAIL $name: unexpected message\n";
        }
    }
}

// UC118: an academic edition must be the one actually displayed in the GET,
// not the untrusted dates string passed by the browser.
$legacyDates = '<script>alert(1)</script>';
$original = '<h3>Dades del curs</h3><p>Preu total: 300 euros</p>'
    . '<p>Dates: <strong>' . htmlspecialchars($legacyDates, ENT_QUOTES, 'UTF-8')
    . '</strong></p><p>Confirmar</p>';
$edition = ['2026-11-01', '2027-01-31', '30', 'R<&>'];
try {
    $rendered = Uc118GroupSummaryHtml::withAuthoritativeAcademicDates(
        $original, $legacyDates, $edition
    );
    foreach ([
        'server-start-shown' => str_contains($rendered, '<strong>2026-11-01</strong>'),
        'server-end-shown' => str_contains($rendered, '<strong>2027-01-31</strong>'),
        'server-hours-shown' => str_contains($rendered, '<strong>30 hores</strong>'),
        'server-resolution-escaped' => str_contains($rendered, 'R&lt;&amp;&gt;'),
        'browser-dates-removed' => !str_contains($rendered, '&lt;script&gt;'),
        'unchanged-total' => str_contains($rendered, '<p>Preu total: 300 euros</p>'),
    ] as $scenario => $isOk) {
        if ($isOk) ++$passed;
        else { ++$failed; echo "FAIL $scenario\n"; }
    }
    $noResolution = Uc118GroupSummaryHtml::withAuthoritativeAcademicDates(
        $original, $legacyDates, [$edition[0], $edition[1], 30, null]
    );
    if (str_contains($noResolution, '<strong>30 hores</strong>')
        && !str_contains($noResolution, '<p>Resolució:')) ++$passed;
    else { ++$failed; echo "FAIL null resolution\n"; }
} catch (Throwable $error) {
    ++$failed;
    echo "FAIL academic rendering: " . $error->getMessage() . "\n";
}
foreach ([
    'missing visible dates' => [str_replace('Dates:', 'Any:', $original), $edition],
    'duplicate visible dates' => [$original . $original, $edition],
    'truncated academic data' => [$original, [$edition[0]]],
    'invalid academic value' => [$original, [$edition[0], null, 30, null]],
] as $scenario => [$html, $data]) {
    try {
        Uc118GroupSummaryHtml::withAuthoritativeAcademicDates($html, $legacyDates, $data);
        ++$failed;
        echo "FAIL $scenario: expected rejection\n";
    } catch (DomainException $error) {
        if (str_starts_with($error->getMessage(), 'UC118_GROUP_SUMMARY_ACADEMIC_')) {
            ++$passed;
        } else {
            ++$failed;
            echo "FAIL $scenario: unexpected " . $error->getMessage() . "\n";
        }
    }
}
echo "UC118 group summary HTML escaping: $passed PASS / $failed FAIL\n";
exit($failed ? 1 : 0);
