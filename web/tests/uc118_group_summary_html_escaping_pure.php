<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/Uc118GroupSummaryHtml.php';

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
// UC-016/UC-118: the displayed academic edition, not browser-controlled
// dates, must be the content bound to the GET->POST confirmation proof.
$legacyDate = '2026-11-02 / 2026-12-13';
$tag = '<p>Dates: <strong>' . htmlspecialchars($legacyDate, ENT_QUOTES, 'UTF-8') . '</strong></p>';
$html = '<section>' . $tag . '<footer>Fi</footer></section>';
$edition = ['2026-11-02', '2026-12-13', 40, '<script>alert(1)</script>'];
try {
    $shown = Uc118GroupSummaryHtml::withAuthoritativeAcademicDates($html, $legacyDate, $edition);
    if (!str_contains($shown, '<p>Inici del curs: <strong>2026-11-02</strong></p>')
        || !str_contains($shown, '<p>Final del curs: <strong>2026-12-13</strong></p>')
        || !str_contains($shown, 'Durada: <strong>40 hores</strong>')
        || !str_contains($shown, '&lt;script&gt;alert(1)&lt;/script&gt;')
        || str_contains($shown, '<script>') || str_contains($shown, '<p>Dates:')
        || !str_contains($shown, '<footer>Fi</footer>')) {
        throw new RuntimeException('Academic date rendering mismatch');
    }
    ++$passed;
} catch (Throwable $error) {
    ++$failed;
    echo "FAIL authoritative academic summary: " . $error->getMessage() . "\n";
}
try {
    $withNullResolution = Uc118GroupSummaryHtml::withAuthoritativeAcademicDates(
        $tag, $legacyDate, ['2026-11-02', '2026-12-13', '40', null]
    );
    if (str_contains($withNullResolution, 'Resolució:') || !str_contains($withNullResolution, 'Durada:')) {
        throw new RuntimeException('Optional resolution was mishandled');
    }
    ++$passed;
} catch (Throwable $error) {
    ++$failed;
    echo "FAIL optional academic resolution: " . $error->getMessage() . "\n";
}
foreach ([
    'absent label' => ['<p>Dates de la web sense marcador</p>', $edition],
    'duplicate labels' => [$tag . $tag, $edition],
    'missing end date' => [$tag, ['2026-11-02', '', 40, null]],
    'invalid hours type' => [$tag, ['2026-11-02', '2026-12-13', [], null]],
    'unexpected academic shape' => [$tag, ['2026-11-02', '2026-12-13', 40]],
] as $label => [$sampleHtml, $sampleEdition]) {
    try {
        Uc118GroupSummaryHtml::withAuthoritativeAcademicDates(
            $sampleHtml, $legacyDate, $sampleEdition
        );
        ++$failed;
        echo "FAIL $label: expected fail-closed rejection\n";
    } catch (DomainException $error) {
        ++$passed;
    }
}
echo "UC118 group summary HTML escaping: $passed PASS / $failed FAIL\n";
exit($failed ? 1 : 0);
