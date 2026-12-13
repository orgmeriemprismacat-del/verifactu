<?php

declare(strict_types=1);

/** PREPARED ONLY: UC087 native PHP execution remains deferred. No DB/DDL. */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\StudentEconomicReadRepository;

final class Uc087EconomicDocumentPdo extends PDO
{
    public ?array $baseAnchor;
    public ?array $typedAnchor;
    public array $metadata = [
        ['Field' => 'TIPUS_DOCUMENT'],
        ['Field' => 'PAIS_EMISSOR_DOCUMENT'],
    ];
    public array $dniRows = [];
    public array $emailRows = [];
    // The real projection deliberately omits CURS; matching must span courses.
    public array $enrollmentCourses = [42 => 'COURSE-A', 43 => 'COURSE-B', 44 => 'COURSE-C'];
    public array $faults = [];
    public array $stages = [];
    public array $queries = [];
    public array $bound = [];
    public array $closed = [];

    public function __construct(array $anchor)
    {
        $this->baseAnchor = $anchor;
        $this->typedAnchor = $anchor + ['TIPUS_DOCUMENT' => null, 'PAIS_EMISSOR_DOCUMENT' => null];
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        if ((!str_starts_with($sql, 'SELECT ') && !str_starts_with($sql, 'SHOW COLUMNS ')) || preg_match('/^SELECT\s+\*/i', $sql) === 1) {
            throw new RuntimeException('Unexpected non-explicit SELECT in economic document fixture');
        }
        if (str_contains($sql, 'SHOW COLUMNS FROM inscripcions')) {
            $stage = 'metadata';
        } elseif (str_contains($sql, 'FROM inscripcions') && str_contains($sql, 'WHERE ID = ?')) {
            $stage = str_contains($sql, 'TIPUS_DOCUMENT') ? 'typed_anchor' : 'anchor';
        } elseif (str_contains($sql, 'WHERE BINARY DNI = BINARY ?')) {
            $stage = 'dni';
        } elseif (str_contains($sql, 'WHERE LOWER(TRIM(CORREU)) = ?')) {
            $stage = 'email';
        } else {
            throw new RuntimeException('Unexpected SQL in economic document fixture');
        }
        $this->stages[] = $stage;
        $this->queries[$stage] = $sql;
        if (($this->faults[$stage] ?? null) === 'prepare_throw') {
            throw new PDOException('Synthetic prepare failure');
        }
        if (($this->faults[$stage] ?? null) === 'prepare_false') {
            return false;
        }
        return new Uc087EconomicDocumentStmt($this, $stage);
    }

    public function stageRows(string $stage): array
    {
        return match ($stage) {
            'metadata' => $this->metadata,
            'anchor' => $this->baseAnchor === null ? [] : [$this->baseAnchor],
            'typed_anchor' => $this->typedAnchor === null ? [] : [$this->typedAnchor],
            'dni' => $this->dniRows,
            'email' => $this->emailRows,
            default => throw new RuntimeException('Unknown document fixture stage'),
        };
    }
}

final class Uc087EconomicDocumentStmt extends PDOStatement
{
    private bool $fetched = false;

    public function __construct(private Uc087EconomicDocumentPdo $db, private string $stage) {}

    public function execute(?array $params = null): bool
    {
        $this->db->bound[$this->stage] = $params ?? [];
        if (($this->db->faults[$this->stage] ?? null) === 'execute_throw') {
            throw new PDOException('Synthetic execute failure');
        }
        return ($this->db->faults[$this->stage] ?? null) !== 'execute_false';
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $this->fetched = true;
        if (($this->db->faults[$this->stage] ?? null) === 'fetch_throw') {
            throw new PDOException('Synthetic fetch failure');
        }
        $rows = $this->db->stageRows($this->stage);
        return ($this->db->faults[$this->stage] ?? null) === 'fetch_hy000'
            ? array_slice($rows, 0, 1) : $rows;
    }

    public function errorCode(): ?string
    {
        $fault = $this->db->faults[$this->stage] ?? null;
        if ($fault === 'error_code_empty') return '';
        if ($fault === 'fetch_hy000' && $this->fetched) return 'HY000';
        return '00000';
    }

    public function errorInfo(): array
    {
        $fault = $this->db->faults[$this->stage] ?? null;
        if ($fault === 'error_info_empty') return [];
        if ($fault === 'driver_code') return ['00000', 2013, null];
        if ($fault === 'driver_message') return ['00000', null, 'Synthetic read failure'];
        if ($fault === 'fetch_hy000' && $this->fetched) return ['HY000', 2013, 'Synthetic partial read'];
        return ['00000', null, null];
    }

    public function closeCursor(): bool
    {
        $this->db->closed[] = $this->stage;
        if (($this->db->faults[$this->stage] ?? null) === 'close_throw') {
            throw new PDOException('Synthetic close failure');
        }
        return ($this->db->faults[$this->stage] ?? null) !== 'close_false';
    }
}

final class Uc087EconomicQueryTripwire extends PDO
{
    public int $queries = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        throw new RuntimeException('Economic aggregation reached after a document classification rejection');
    }
}

$base = [
    'ID' => '42', 'NOM' => 'Person', 'COGNOMS' => 'Example',
    'CORREU' => 'person@example.invalid', 'DNI' => 'ABCD',
    'TELEFON' => null, 'ADRECA' => null, 'CODI_POSTAL' => null,
    'POBLACIO' => null, 'PERFIL' => null, 'TITULACIO' => null,
];
$typed = static fn (int $id, ?string $type, ?string $issuer): array =>
    array_replace($base, ['ID' => (string) $id, 'DNI' => 'ABCD',
        'TIPUS_DOCUMENT' => $type, 'PAIS_EMISSOR_DOCUMENT' => $issuer]);
$ready = static function () use ($base, $typed): Uc087EconomicDocumentPdo {
    $db = new Uc087EconomicDocumentPdo($base);
    $db->typedAnchor = $typed(42, 'PASSAPORT', 'FR');
    $db->dniRows = [$typed(42, 'PASSAPORT', 'FR'), $typed(43, 'PASSAPORT', 'FR')];
    return $db;
};
$passed = 0;
$check = static function (string $label, bool $condition) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL economic document fixture: ' . $label);
    ++$passed;
    echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (string $label, Uc087EconomicDocumentPdo $db, int $expectedCode) use ($check): void {
    $repo = new StudentEconomicReadRepository();
    $economic = new Uc087EconomicQueryTripwire();
    $code = null;
    try {
        $person = $repo->findPersonEnrollmentSet($db, 42);
        // A rejected repository call must never return IDs for the next read.
        $repo->findInvoiceUuidsForEnrollments($economic, array_column($person['enrollments'], 'ID'));
    } catch (SifException $error) {
        $code = $error->getCode();
    }
    $check($label, $code === $expectedCode && $economic->queries === 0);
};
$accept = static function (string $label, Uc087EconomicDocumentPdo $db, string $basis, array $ids) use ($check): array {
    $person = (new StudentEconomicReadRepository())->findPersonEnrollmentSet($db, 42);
    $clean = true;
    foreach ($person['enrollments'] as $row) {
        $clean = $clean && !array_key_exists('TIPUS_DOCUMENT', $row)
            && !array_key_exists('PAIS_EMISSOR_DOCUMENT', $row);
    }
    $check($label, $person['identity_basis'] === $basis
        && array_column($person['enrollments'], 'ID') === $ids && $clean);
    return $person;
};

$db = $ready();
$check('collision fixture spans different courses without adding course fields to the projection',
    $db->enrollmentCourses[42] !== $db->enrollmentCourses[43]
    && !array_key_exists('CURS', $db->dniRows[0]) && !array_key_exists('CURS', $db->dniRows[1]));
$db->dniRows[1]['PAIS_EMISSOR_DOCUMENT'] = 'DE';
$reject('issuer collision across different enrollment/course IDs refuses aggregation', $db, 409);
$db = $ready();
$db->dniRows[1]['TIPUS_DOCUMENT'] = 'DOC_ID_ESTRANGER';
$reject('type collision across different enrollment/course IDs refuses aggregation', $db, 409);
$db = $ready();
$db->typedAnchor = $typed(42, null, null);
$db->dniRows = [$typed(43, 'PASSAPORT', 'FR'), $typed(44, 'PASSAPORT', 'DE')];
$reject('legacy anchor cannot hide two contradictory known pairs', $db, 409);
$db = $ready();
$db->dniRows = [$typed(43, 'PASSAPORT', 'DE')];
$reject('typed anchor is checked even when omitted from matched rows', $db, 409);

$db = $ready();
$db->metadata = [];
$db->dniRows = [$base, array_replace($base, ['ID' => '43'])];
$accept('zero-column legacy schema is anchor only', $db, 'ENROLLMENT_ONLY', [42]);
$check('legacy schema has no typed anchor read', !in_array('typed_anchor', $db->stages, true));
$db = $ready();
$db->typedAnchor = $typed(42, null, null);
$db->dniRows = [$typed(42, null, null), $typed(43, null, null)];
$accept('two-column schema with all NULL classifications is anchor only', $db, 'ENROLLMENT_ONLY', [42]);
$db = $ready();
$db->dniRows[] = $typed(44, null, null);
$accept('known pair excludes wholly absent legacy classification', $db, 'DNI', [42, 43]);
$db = $ready();
$accept('same known type/issuer pair is accepted without exposing classification', $db, 'DNI', [42, 43]);
$check('DNI literal query binding remains exact', ($db->bound['dni'] ?? null) === ['ABCD']);
$db = $ready();
$db->typedAnchor = $typed(42, 'PASSAPORT', 'ZZ');
$db->dniRows = [$typed(42, 'PASSAPORT', 'ZZ'), $typed(43, 'PASSAPORT', 'ZZ')];
$accept('contradiction guard does not add country admission policy', $db, 'DNI', [42, 43]);
$db = $ready();
$db->dniRows = [];
$reject('missing anchor in typed match refuses aggregation', $db, 409);

$db = $ready();
$db->metadata = [['Field' => 'TIPUS_DOCUMENT']];
$reject('partial physical schema refuses the classified read', $db, 503);
$db = $ready();
$db->metadata = [['Field' => 'TIPUS_DOCUMENT'], ['Field' => 'TIPUS_DOCUMENT']];
$reject('duplicate metadata cannot prove both physical columns', $db, 503);
$db = $ready();
$db->typedAnchor['DNI'] = 'DIFFERENT';
$reject('anchor document changed during typed re-read refuses the old person set', $db, 409);

foreach ([
    'one NULL classification' => ['TIPUS_DOCUMENT' => 'PASSAPORT', 'PAIS_EMISSOR_DOCUMENT' => null],
    'empty classification type' => ['TIPUS_DOCUMENT' => '', 'PAIS_EMISSOR_DOCUMENT' => 'FR'],
    'noncanonical issuer case' => ['TIPUS_DOCUMENT' => 'PASSAPORT', 'PAIS_EMISSOR_DOCUMENT' => 'fr'],
    'unknown classification type' => ['TIPUS_DOCUMENT' => 'UNKNOWN', 'PAIS_EMISSOR_DOCUMENT' => 'FR'],
] as $label => $pair) {
    $db = $ready();
    $db->dniRows[1] = array_replace($db->dniRows[1], $pair);
    $reject($label . ' refuses aggregation', $db, 409);
}
$db = $ready();
unset($db->dniRows[1]['PAIS_EMISSOR_DOCUMENT']);
$reject('missing selected classification field cannot masquerade as legacy NULL', $db, 503);

foreach (['anchor', 'metadata', 'typed_anchor', 'dni'] as $stage) {
    foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw',
        'error_code_empty', 'error_info_empty', 'fetch_hy000', 'fetch_throw',
        'driver_code', 'driver_message', 'close_false', 'close_throw'] as $fault) {
        $db = $ready();
        $db->faults[$stage] = $fault;
        $reject($stage . ' ' . $fault . ' fails before economic queries', $db, 503);
    }
}

$db = $ready();
$db->baseAnchor['DNI'] = '';
$db->emailRows = [array_replace($base, ['DNI' => '']), array_replace($base, ['ID' => '43', 'DNI' => ''])];
$db->faults['metadata'] = 'prepare_false';
$accept('EMAIL_NAME cannot authorize economic expansion', $db, 'ENROLLMENT_ONLY', [42]);
$check('EMAIL_NAME does not depend on classification metadata',
    $db->stages === ['anchor']);
$db = $ready();
$db->baseAnchor['DNI'] = '';
$db->baseAnchor['CORREU'] = '';
$accept('ENROLLMENT_ONLY keeps its original fallback and output', $db, 'ENROLLMENT_ONLY', [42]);
$check('ENROLLMENT_ONLY does not inspect classification metadata', $db->stages === ['anchor']);

$db = $ready();
$db->dniRows[] = array_replace($typed(44, 'PASSAPORT', 'FR'), ['DNI' => 'AB/CD']);
$accept('different document bytes are excluded even if returned by the driver', $db, 'DNI', [42, 43]);

echo $passed . ' classified economic read checks passed; no DB/DDL' . PHP_EOL;
