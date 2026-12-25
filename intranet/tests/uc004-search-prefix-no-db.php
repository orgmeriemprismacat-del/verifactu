<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/SifUc004InscriptionSearchInput.php';

foreach (['779' => '779%', '  x1234a  ' => 'X1234A%', '12345678Z' => '12345678Z%', 'AB-123' => 'AB-123%'] as $input => $expected) {
    if (SifUc004InscriptionSearchInput::prefixPattern((string)$input) !== $expected) {
        throw new RuntimeException('Unexpected search pattern');
    }
}
foreach (['', '12', '%', '123%', '123_', "a'b", ['779'], str_repeat('1', 33)] as $input) {
    try {
        SifUc004InscriptionSearchInput::prefixPattern($input);
        throw new LogicException('Invalid search accepted');
    } catch (RuntimeException $exception) {
        if ($exception->getCode() !== 422) throw $exception;
    }
}
echo "UC004 prefix input: 12 checks PASS\n";
