<?php

declare(strict_types=1);

// UC-047: run the real legacy summary repository through a PDO write double.
// The double models only LOCATE/CONCAT; there is no MySQL, fiscal write or HTTP.
require dirname(__DIR__, 2) . '/src/Repository/LegacySyncRepository.php';

use Prisma\Sif\Repository\LegacySyncRepository;

final class Uc047StateMarkerPdo extends PDO
{
    public array $notes = ['INSCRIPCIO:11' => 'Anterior', 'REGAL:77' => 'Regal'];
    public array $needles = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc047StateMarkerStatement($this, $query);
    }
}

final class Uc047StateMarkerStatement extends PDOStatement
{
    public function __construct(private Uc047StateMarkerPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (!str_contains($this->sql, 'LOCATE(?, COALESCE(OBSERVACIONS,')) {
            throw new LogicException('Expected parameterized legacy summary marker');
        }
        if (str_contains($this->sql, 'UPDATE inscripcions')) {
            if (!is_array($params) || count($params) !== 4) throw new LogicException('Inscription binding changed');
            [, $needle, $marker, $id] = $params;
            $type = 'INSCRIPCIO';
        } elseif (str_contains($this->sql, 'UPDATE regal')) {
            if (!is_array($params) || count($params) !== 3) throw new LogicException('Gift binding changed');
            [$needle, $marker, $id] = $params;
            $type = 'REGAL';
        } else {
            throw new LogicException('Unexpected SQL write');
        }
        $key = $type . ':' . $id;
        if (!isset($this->db->notes[$key])) throw new LogicException('Unknown synthetic source');
        $this->db->needles[] = ['type' => $type, 'needle' => $needle, 'marker' => $marker];
        if (!str_contains($this->db->notes[$key], (string) $needle)) {
            $this->db->notes[$key] .= (string) $marker;
        }
        return true;
    }
}

$pass = 0; $fail = 0;
function markerCheck(bool $condition, string $label): void
{
    global $pass, $fail;
    if ($condition) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

$db = new Uc047StateMarkerPdo();
$repository = new LegacySyncRepository();
$uuid = '11111111-1111-4111-8111-111111111111';
$states = ['PARTIAL', 'PAID', 'REFUNDED'];
foreach ($states as $state) {
    $repository->syncInscripcioSummary($db, 11, 100, $uuid, 'A2026/7', $state);
}
markerCheck(substr_count($db->notes['INSCRIPCIO:11'], $uuid) === 3,
    'Inscription records each distinct confirmed state, not just the first UUID');
foreach ($states as $state) {
    markerCheck(substr_count($db->notes['INSCRIPCIO:11'], "\nSIF A2026/7 {$state} {$uuid}") === 1,
        "Inscription marker {$state} exists once");
}
$inscriptionBeforeReplay = $db->notes['INSCRIPCIO:11'];
$repository->syncInscripcioSummary($db, 11, 100, $uuid, 'A2026/7', 'PAID');
markerCheck($db->notes['INSCRIPCIO:11'] === $inscriptionBeforeReplay,
    'Old-state replay never duplicates a note');

foreach ($states as $state) {
    $repository->syncGiftSummary($db, 77, $uuid, 'A2026/7', $state);
}
markerCheck(substr_count($db->notes['REGAL:77'], $uuid) === 3,
    'Gift records partial, paid and refunded markers independently');
foreach ($states as $state) {
    markerCheck(substr_count($db->notes['REGAL:77'], "\nSIF A2026/7 {$state} {$uuid}") === 1,
        "Gift marker {$state} exists once");
}
$giftBeforeReplay = $db->notes['REGAL:77'];
$repository->syncGiftSummary($db, 77, $uuid, 'A2026/7', 'REFUNDED');
markerCheck($db->notes['REGAL:77'] === $giftBeforeReplay,
    'Gift replay remains idempotent');
markerCheck(count($db->needles) === 8, 'Expected eight source writes were attempted');
markerCheck(array_reduce($db->needles, static fn (bool $ok, array $item): bool =>
    $ok && $item['needle'] === $item['marker'], true),
    'LOCATE searches the full state-specific marker, not invoice UUID alone');

echo "UC-047 legacy state marker: {$pass} PASS / {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
