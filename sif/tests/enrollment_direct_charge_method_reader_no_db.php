<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

require_once dirname(__DIR__) . '/src/Repository/EnrollmentDirectChargeMethodReader.php';
use Prisma\Sif\Repository\EnrollmentDirectChargeMethodReader as Reader;

$n = 0;
$check = static function (bool $ok, string $label) use (&$n): void {
    if (!$ok) throw new RuntimeException($label);
    ++$n;
};
$reject = static function (callable $fn, string $label) use ($check): void {
    try { $fn(); } catch (InvalidArgumentException|RuntimeException $e) { $check(true, $label); return; }
    throw new RuntimeException('Unexpected acceptance: ' . $label);
};
$p = Reader::plan([42, 7, 42]);
$check($p['params'] === [42,7], 'deduplicate exact enrollment ids');
$check(str_contains($p['sql'], 'IN (?,?)'), 'bound batch placeholders');
foreach (["m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'", "p.TIPUS_MOVIMENT = 'CHARGE'",
    "p.ESTAT = 'CONFIRMED'", "m.IMPORT > 0", "p.IMPORT > 0",
    'p.UUID_PAYMENT = m.UUID_PAYMENT', 'm.ID_INSC_DESTI AS enrollment_id'] as $clause) {
    $check(str_contains($p['sql'], $clause), $clause);
}
foreach (['IDPAG','DNI','fact_rels','payment_allocation','UPDATE','INSERT'] as $forbidden) {
    $check(!str_contains($p['sql'], $forbidden), 'no broad inference or writes: ' . $forbidden);
}
$check(Reader::plan([]) === ['sql'=>'','params'=>[]], 'empty batch');
$check(count(Reader::plan(range(1,500))['params']) === 500, 'maximum batch');
foreach ([[0],[-1],['42'],[true],[1.5],[1=>42],range(1,501)] as $bad) {
    $reject(static fn()=>Reader::plan($bad), 'invalid batch');
}
$rows = [['enrollment_id'=>'42','method'=>'REDSYS'],['enrollment_id'=>42,'method'=>'REDSYS'],
    ['enrollment_id'=>42,'method'=>'TRANSFER'],['enrollment_id'=>7,'method'=>'REDSYS']];
$check(Reader::validateRows($rows,[42,7]) === [
    ['enrollment_id'=>42,'method'=>'REDSYS'],['enrollment_id'=>42,'method'=>'TRANSFER'],
    ['enrollment_id'=>7,'method'=>'REDSYS']
], 'keep several actual methods, deduplicate identical evidence');
foreach ([['enrollment_id'=>8,'method'=>'REDSYS'],['enrollment_id'=>42,'method'=>''],
    ['enrollment_id'=>42,'method'=>null],['enrollment_id'=>42,'method'=>'<script>'],
    ['enrollment_id'=>true,'method'=>'REDSYS'],['enrollment_id'=>42,'method'=>str_repeat('A',31)]] as $bad) {
    $reject(static fn()=>Reader::validateRows([$bad],[42,7]), 'invalid evidence');
}
$check(Reader::validateRows([], [42]) === [], 'no positive evidence is not a legacy decision');
echo 'ENROLLMENT_DIRECT_CHARGE_METHOD_READER: ' . $n . ' PASS (plan and result validation; no DB)' . PHP_EOL;
