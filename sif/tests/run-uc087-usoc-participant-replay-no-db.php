<?php

declare(strict_types=1);

/** PREPARED ONLY: UC087 native PHP execution remains deferred. No DB/DDL. */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocCommercialStager;

final class Uc087UsocParticipantReplayPdo extends PDO
{
    public int $reads = 0;
    public int $writeAttempts = 0;
    public array $bound = [];

    public function __construct(public array $existing) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        if (preg_match('/^(?:INSERT|UPDATE|DELETE|ALTER)\b/i', $sql) === 1) {
            ++$this->writeAttempts;
        }
        if ($sql !== 'SELECT * FROM commercial_operation_party WHERE UUID_OPERATION = ? AND PARTY_KEY = ? AND PARTY_ROLE = ? FOR UPDATE') {
            throw new RuntimeException('Unexpected SQL in read-only USOC replay fixture');
        }
        return new Uc087UsocParticipantReplayStmt($this);
    }
}

final class Uc087UsocParticipantReplayStmt extends PDOStatement
{
    private bool $fetched = false;

    public function __construct(private Uc087UsocParticipantReplayPdo $db) {}

    public function execute(?array $params = null): bool
    {
        $this->db->bound = $params ?? [];
        ++$this->db->reads;
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->fetched) {
            return false;
        }
        $this->fetched = true;
        return $this->db->existing;
    }
}

$stager = new UsocCommercialStager(new UuidGenerator());
$ensureParty = new ReflectionMethod($stager, 'ensureParty');
$ensureParty->setAccessible(true);
$document30 = 'ABCDEFGHIJKLMNOPQRSTUVWXY12345';
$cases = [
    ['participant exact', 'PARTICIPANT', 'AB-CD', 'AB-CD', null],
    ['participant exact30', 'PARTICIPANT', $document30, $document30, null],
    ['participant input trim retained', 'PARTICIPANT', 'AB-CD', ' AB-CD ', null],
    ['participant hyphen differs', 'PARTICIPANT', 'AB-CD', 'ABCD', 409],
    ['participant dot differs', 'PARTICIPANT', 'AB.CD', 'ABCD', 409],
    ['participant internal space differs', 'PARTICIPANT', 'AB CD', 'ABCD', 409],
    ['participant case differs', 'PARTICIPANT', 'abCD', 'ABCD', 409],
    ['participant reverse separator differs', 'PARTICIPANT', 'ABCD', 'AB-CD', 409],
    ['participant different value', 'PARTICIPANT', 'ABCD', 'ABCE', 409],
    ['payer canonical formatting retained', 'PAYER', '12.345.678-Z', '12345678Z', null],
    ['payer canonical case retained', 'PAYER', '12345678z', ' 12345678Z ', null],
    ['payer different value still denied', 'PAYER', '12345678Z', '87654321X', 409],
];

foreach ($cases as [$label, $role, $stored, $incoming, $expectedCode]) {
    $existing = [
        'NIF_CIF' => $stored, 'NOM_RAO' => 'Synthetic Participant',
        'PRODUCT_CODE' => 'COURSE', 'PRODUCT_EDITION' => '2026/10',
        'LINE_AMOUNT' => '10.00',
    ];
    $db = new Uc087UsocParticipantReplayPdo($existing);
    $code = null;
    try {
        // The production method/repository execute; only PDO is synthetic.
        $ensureParty->invoke($stager, $db, 'operation-synthetic', 'legacy-inscription:101',
            $role, ['name' => 'Synthetic Participant', 'nif' => $incoming],
            'COURSE', '2026/10', '10.00',
            ['source_type' => 'USOC_ALUMNE', 'inscription_id' => 101, 'idpag' => 201]);
    } catch (SifException $error) {
        $code = $error->getCode();
    }
    if ($code !== $expectedCode || $db->reads !== 1 || $db->writeAttempts !== 0
        || $db->bound !== ['operation-synthetic', 'legacy-inscription:101', $role]
        || $db->existing !== $existing) {
        throw new RuntimeException('USOC participant replay fixture failed: ' . $label);
    }
    echo '[PASS] ' . $label . PHP_EOL;
}

echo count($cases) . ' prepared USOC replay checks passed; no DB/DDL' . PHP_EOL;
