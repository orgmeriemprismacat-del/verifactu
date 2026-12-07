<?php
// UC-087: a required fiscal field must contain one visible, meaningful code
// point. \S alone treats Unicode format-only input as nonblank.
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
    'zero width space' => ["\u{200B}", false],
    'BOM format character' => ["\u{FEFF}", false],
    'bidi override' => ["\u{202E}", false],
    'mixed invisible' => ["\u{00A0}\u{200B} ", false],
    'visible with format' => ["Àrea\u{200D} Mercat", true],
    'invalid UTF-8' => ["\xFF", false],
];
$ok = 0;foreach($cases as $label => [$value, $expected]) { $actual = is_string($value) && preg_match('/[^\p{Z}\p{C}]/u', $value) === 1; if($actual !== $expected) { echo "FAIL $label\n";exit(1);} $ok++; echo "PASS $label\n";}echo "$ok / ".count($cases)." PASS\n";
