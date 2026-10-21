<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

// Exercise the real frozen-evidence validator, without configuration or SQL.
$type = new ReflectionClass(\Prisma\Sif\Repository\LegacyReconciliationRunRepository::class);
$repository = $type->newInstanceWithoutConstructor();
$validate = $type->getMethod('validateItem');
$pass = 0;
$item = ['reference' => str_repeat('a', 64), 'code' => 'SYNTHETIC_EVIDENCE',
    'evidence' => ['source_id' => '5', 'details' => ['scope' => ['5','7'],
        'complete' => true, 'metadata' => ['amount' => '10.00', 'count' => 2]]]];
$item['hash'] = hash('sha256', json_encode($item, JSON_THROW_ON_ERROR));
$row = ['ITEM_TYPE' => 'LEGACY_IDENTITY', 'SOURCE_REFERENCE' => $item['reference'],
    'DIFFERENCE_CODE' => $item['code'], 'RESOLUTION_STATUS' => 'RESOLVED'];
$check = static function (array $stored, bool $allowed, string $label, ?array $expected = null)
    use ($repository, $validate, $row, $item, &$pass): void {
    $row['DIFFERENCE_JSON'] = json_encode($stored, JSON_THROW_ON_ERROR);
    $accepted = true;
    try { $validate->invoke($repository, $row, $expected ?? $item); }
    catch (DomainException) { $accepted = false; }
    if ($accepted !== $allowed) throw new RuntimeException('FAIL ' . $label);
    $pass++; echo 'PASS ' . $label . "\n";
};
$check($item, true, 'original frozen item remains valid after resolution');
$reordered = array_reverse($item, true);
$reordered['evidence'] = array_reverse($item['evidence'], true);
$reordered['evidence']['details'] = array_reverse($item['evidence']['details'], true);
$reordered['evidence']['details']['metadata'] = array_reverse($item['evidence']['details']['metadata'], true);
$check($reordered, true, 'object member ordering is immaterial at every depth');
$changed = $reordered; $changed['evidence']['details']['scope'] = ['7','5'];
$check($changed, false, 'ordered scope list cannot be reordered');
$changed = $reordered; $changed['evidence']['details']['scope'] = (object) ['0'=>'5','1'=>'7'];
$check($changed, false, 'JSON object cannot replace an ordered list');
$changed = $reordered; $changed['evidence']['source_id'] = 5;
$check($changed, false, 'numeric string cannot become integer');
$changed = $reordered; $changed['evidence']['details']['complete'] = 1;
$check($changed, false, 'boolean cannot become integer');
$changed = $reordered; $changed['evidence']['details']['metadata']['amount'] = '10.01';
$check($changed, false, 'single cent evidence change rejected');
$changed = $reordered; $changed['evidence']['extra'] = null;
$check($changed, false, 'unknown field rejected even when null');
$changed = $reordered; unset($changed['evidence']['details']['metadata']['count']);
$check($changed, false, 'missing evidence field rejected');
$changed = $reordered; $changed['hash'] = str_repeat('0',64);
$check($changed, false, 'changed frozen hash rejected');
$changed = $item; $changed['evidence']['source_id'] = '6';
$check($changed, false, 'changed expected plan cannot reuse old hash', $changed);
echo "UC082_EVIDENCE_ORDER: {$pass} PASS / 0 FAIL; no MySQL or transaction test\n";
