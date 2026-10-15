<?php

declare(strict_types=1);

require_once __DIR__ . '/../LegacyDiscountValidationLookup.php';

$pass = 0;
$assert = static function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $pass++;
};
$rejected = static function (array $row) use ($assert): void {
    try {
        LegacyDiscountValidationLookup::normalizeRow($row);
        $assert(false, 'invalid row accepted');
    } catch (RuntimeException $exception) {
        $assert(true, 'invalid row rejected');
    }
};
$valid = ['ID' => '73', 'TIPUS_DESC' => '4', 'VALID_DESC' => '0', 'IDPAG' => '90'];
$normalized = LegacyDiscountValidationLookup::normalizeRow($valid);
$assert($normalized === ['ID'=>73, 'TIPUS_DESC'=>4, 'VALID_DESC'=>0, 'IDPAG'=>90], 'WEB row normalized');
$assert(LegacyDiscountValidationLookup::normalizeRow([...$valid, 'VALID_DESC'=>2])['VALID_DESC'] === 2, 'denial state');
$assert(LegacyDiscountValidationLookup::normalizeRow([...$valid, 'IDPAG'=>null])['IDPAG'] === null, 'nullable IDPAG');
$rejected([...$valid, 'ID'=>0]);
$rejected([...$valid, 'VALID_DESC'=>3]);
$rejected([...$valid, 'TIPUS_DESC'=>'4.5']);
$rejected([...$valid, 'IDPAG'=>-1]);
$rejected(['ID'=>73]);
$source = file_get_contents(__DIR__ . '/../LegacyDiscountValidationLookup.php');
$assert(str_contains($source, 'new ConnexioWeb()'), 'WEB reader');
$assert(str_contains($source, 'LIMIT 2'), 'reject nonunique rows');
$assert(!str_contains($source, 'parametres-connexio-intranet.php'), 'no INTRA credentials');
$assert(!preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE)\s+(?:INTO|[a-z_])/i', $source), 'read-only source');
echo "UC019 WEB lookup pure: {$pass} PASS, 0 FAIL\n";
