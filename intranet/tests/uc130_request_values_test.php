<?php
declare(strict_types=1);

// Native tests of the actual request/domain validators. No HTTP, SQL or SIF.
require_once __DIR__ . '/../uc130/Domain.php';

use Prisma\Intranet\Uc130\CommercialValue;
use Prisma\Intranet\Uc130\Uc130Error;

$passed = 0;
$assert = static function (bool $condition, string $name) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
    ++$passed;
};
$deny = static function (callable $action, int $status, string $name) use ($assert): void {
    try { $action(); }
    catch (Uc130Error $error) { $assert($error->getCode() === $status, $name); return; }
    throw new RuntimeException('FAIL (accepted): ' . $name);
};

$assert(CommercialValue::ids([3, 1, 2]) === [1, 2, 3], 'membership identity normalized, never IDPAG');
foreach ([[], ['1'], [1.0], [true], [null], [0], [-1], ['0 OR 1=1'], ['x'=>1]] as $invalid) {
    $deny(static fn() => CommercialValue::ids($invalid), 422, 'invalid membership ' . json_encode($invalid));
}
$deny(static fn() => CommercialValue::ids([1,1]), 409, 'duplicate ID rejected before persistence');
$deny(static fn() => CommercialValue::ids(range(1,201)), 422, 'unbounded membership rejected');
$assert(CommercialValue::integer(0) === 0, 'zero commercial price accepted');
$assert(CommercialValue::integer(7501) === 7501, 'cent amount exact');
foreach (['75.01', 75.01, '7501', true, -1, 100000000001] as $invalid) {
    $deny(static fn() => CommercialValue::integer($invalid), 422, 'money must be bounded integer');
}
$assert(CommercialValue::text('  company  ') === 'company', 'trim label');
foreach ([null, '', '   ', "x\ny", "x\0y", str_repeat('x',129)] as $invalid) {
    $deny(static fn() => CommercialValue::text($invalid), 422, 'unsafe/unbounded text rejected');
}
$agreement = ['cents'=>7501,'reason'=>'Conveni individual','valid_from'=>'2026-10-24','valid_until'=>'2026-11-24','actor'=>'forged-browser-user'];
$normalized = CommercialValue::agreement($agreement, 'authenticated-secretary');
$assert($normalized['actor'] === 'authenticated-secretary', 'browser actor replaced by authenticated principal');
$assert($normalized['cents'] === 7501, 'agreement cents exact');
$assert($normalized['valid_from'] === '2026-10-24 00:00:00', 'agreement timestamp normalized UTC');
$deny(static fn() => CommercialValue::agreement(array_replace($agreement,['valid_until'=>'2026-10-24']), 'secretary'),422,'zero-duration agreement rejected');
$deny(static fn() => CommercialValue::agreement(array_replace($agreement,['valid_until'=>'2026-10-23']), 'secretary'),422,'reversed agreement rejected');
$deny(static fn() => CommercialValue::agreement(array_replace($agreement,['valid_from'=>'2026-02-30']), 'secretary'),422,'calendar-invalid date rejected');
$deny(static fn() => CommercialValue::agreement(array_replace($agreement,['reason'=>' ']), 'secretary'),422,'agreement requires motive');
$deny(static fn() => CommercialValue::agreement(array_replace($agreement,['cents'=>75.01]), 'secretary'),422,'agreement cannot use float');
$first = ['group_id'=>'a','nested'=>['z'=>2,'a'=>1],'enrollment_ids'=>[1,2]];
$same = ['enrollment_ids'=>[1,2],'nested'=>['a'=>1,'z'=>2],'group_id'=>'a'];
$different = array_replace($same,['enrollment_ids'=>[1,3]]);
$assert(CommercialValue::hash($first) === CommercialValue::hash($same), 'canonical hash independent of object key order');
$assert(CommercialValue::hash($first) !== CommercialValue::hash($different), 'changed membership changes payload hash');
echo "UC130 request values: {$passed} PASS, 0 FAIL (native PHP; no HTTP/DB/SIF)\n";
