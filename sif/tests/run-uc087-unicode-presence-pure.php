<?php
$cases = [
    'normal' => ['Recipient Name', true],
    'accented name' => ['François García', true],
    'accented city' => ['L’Hospitalet', true],
    'postal code' => ['08001', true],
    'mixed words spaces' => ["  Àrea Mercat   ", true],
    'empty' => ['', false],
    'ascii whites' => [" \t\r\n", false],
    'NBSP' => ["\u{00A0}", false],
    'EM SPACE' => ["\u{2003}", false],
    'NARROW NBSP' => ["\u{202F}", false],
    'invalid UTF-8' => ["\xFF", false],
];
$ok = 0;foreach($cases as $label => [$value, $expected]) { $actual = is_string($value) && preg_match('/\S/u', $value) === 1; if($actual !== $expected) { echo "FAIL $label\n";exit(1);} $ok++; echo "PASS $label\n";}echo "$ok / ".count($cases)." PASS\n";
