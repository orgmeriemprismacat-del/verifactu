<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
// Optional directed dependency root, never a copied implementation in this PR.
$root = $argv[1] ?? dirname(__DIR__);
$contract = $root . '/src/Contract/LegacyReconciliationStore.php';
$repository = $root . '/src/Repository/LegacyReconciliationRunRepository.php';
if (!is_file($contract) || !is_file($repository)) {
    fwrite(STDERR, "NO EXECUTAT: #992 repository dependency absent.\n"); exit(77);
}
require_once $contract; require_once $repository;
$class = new ReflectionClass(\Prisma\Sif\Repository\LegacyReconciliationRunRepository::class);
$object = $class->newInstanceWithoutConstructor();
$validate = $class->getMethod('validateItem');
$item = ['reference' => str_repeat('a', 64), 'code' => 'REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED',
    'evidence' => ['source_id' => '5', 'resolution_status' => 'NOT_VERIFIED']];
$item['hash'] = hash('sha256', json_encode($item, JSON_THROW_ON_ERROR));
$row = ['ITEM_TYPE' => 'LEGACY_IDENTITY', 'SOURCE_REFERENCE' => $item['reference'],
    'DIFFERENCE_CODE' => $item['code'], 'DIFFERENCE_JSON' => json_encode($item, JSON_THROW_ON_ERROR),
    'RESOLUTION_STATUS' => 'RESOLVED', 'RESOLUTION_ACTION' => 'RECHECK'];
$validate->invoke($object, $row, $item);
echo "PASS #992 validator accepts immutable evidence after UC-053 resolution\n";
$modified = $item; $modified['uc053_metadata'] = ['resolved' => true];
$row['DIFFERENCE_JSON'] = json_encode($modified, JSON_THROW_ON_ERROR);
$rejected = false;
try { $validate->invoke($object, $row, $item); } catch (DomainException) { $rejected = true; }
if (!$rejected) throw new RuntimeException('FAIL modified batch evidence unexpectedly accepted');
echo "PASS #992 validator detects forbidden changes to frozen evidence\n";
$reordered = $item;
$reordered['evidence'] = array_reverse($reordered['evidence'], true);
$row['DIFFERENCE_JSON'] = json_encode(array_reverse($reordered, true), JSON_THROW_ON_ERROR);
$ok = true;
try { $validate->invoke($object, $row, $item); } catch (DomainException) { $ok = false; }
if (!$ok) {
    echo "FAIL UC082-JSON-ORDER-01: equivalent JSON member order rejected by #992 validator\n";
    echo "UC-053/UC-082 compatibility: 2 PASS / 1 FAIL (owner validator only, no MySQL).\n";
    exit(1);
}
echo "UC-053/UC-082 compatibility: 3 PASS / 0 FAIL (owner validator only, no MySQL).\n";
