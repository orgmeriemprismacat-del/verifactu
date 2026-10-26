<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/Uc118GroupSummaryHtml.php';

$cases = [
    ['plain', 'Marta Garcia', 'Marta Garcia'],
    ['attribute injection', '\"><img src=x onerror=alert(1)>', '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;'],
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
echo "UC118 group summary HTML escaping: $passed PASS / $failed FAIL\n";
exit($failed ? 1 : 0);
