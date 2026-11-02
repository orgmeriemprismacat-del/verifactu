<?php
declare(strict_types=1);
// PREPARED, NOT EXECUTED: no mysqli/HTTP/SMTP. Exercises the real input
// boundary, PACK fingerprints and extracted replay/composition read fragments.
// Run only after authorization: php -n web/tests/uc087_legacy_replay_no_db.php
require_once dirname(__DIR__) . '/app/inc/Uc087EnrollmentDocumentInput.php';
require_once dirname(__DIR__) . '/app/inc/PackEnrollmentRequestFingerprint.php';

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};
$legacy = [
    'nom' => ' Ada ', 'cog' => 'Legacy', 'dni' => ' ab-1234 ',
    'email' => 'ada@example.invalid', 'comentaris' => "line one\r\nline two",
    'requestId' => '12345678-1234-4123-8123-123456789abc',
];
$original = $legacy;
$check(Uc087EnrollmentDocumentInput::isLegacyReplayRequest($legacy), 'both absent fields select recovery-only mode');
$check(Uc087EnrollmentDocumentInput::fromRequest($legacy) === null, 'legacy request does not invent classification');
$check($legacy === $original, 'legacy payload bytes and case are unchanged for original capability');
try {
    Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment(null);
    throw new RuntimeException('FAIL legacy input authorized a new enrollment');
} catch (InvalidArgumentException $error) {
    $check($error->getMessage() === 'UC087_DOCUMENT_FIELDS_REQUIRED' && $error->getCode() === 422,
        'no proven original replay means 422 before a new claim');
}

$typed = $legacy + ['tipus_document' => 'PASSAPORT', 'pais_emissor_document' => 'FR'];
$student = Uc087EnrollmentDocumentInput::fromRequest($typed);
$check($student === ['type' => 'PASSAPORT', 'country' => 'FR', 'number' => 'AB-1234'], 'typed input follows canonical validation');
Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($student);
$check(!Uc087EnrollmentDocumentInput::isLegacyReplayRequest($typed), 'typed input never selects old replay hash');

foreach ([
    $legacy + ['tipus_document' => null],
    $legacy + ['tipus_document' => ''],
    $legacy + ['pais_emissor_document' => null],
    $legacy + ['pais_emissor_document' => ''],
    $legacy + ['tipus_document' => 'PASSAPORT'],
    $legacy + ['pais_emissor_document' => 'FR'],
    $legacy + ['tipus_document' => null, 'pais_emissor_document' => null],
    $legacy + ['tipus_document' => 'PASSAPORT', 'pais_emissor_document' => 'XX'],
    array_replace($legacy, ['dni' => '']),
    array_replace($legacy, ['dni' => str_repeat('A', 31)]),
    array_replace($legacy, ['dni' => ['AB1234']]),
    array_replace($legacy, ['dni' => "AB\n1234"]),
    array_replace($legacy, ['dni' => 'ÀB1234']),
] as $index => $request) {
    try {
        Uc087EnrollmentDocumentInput::fromRequest($request);
        throw new RuntimeException('FAIL invalid or partial input accepted ' . $index);
    } catch (InvalidArgumentException $expected) {
        $check(true, 'invalid/partial input cannot downgrade to legacy ' . $index);
    }
}

// Load only the pure functions from the real route, without its includes,
// database setup, response handlers, journal or email implementations.
$source = file_get_contents(dirname(__DIR__) . '/public/ajax/enviarInscripcioPack.php');
$start = is_string($source) ? strpos($source, 'function uc015PackRequestPayload(') : false;
$end = is_string($source) ? strpos($source, 'function uc015PackConfirmationHash(') : false;
if (!is_int($start) || !is_int($end) || $end <= $start) {
    throw new RuntimeException('PACK pure fingerprint functions missing');
}
eval(substr($source, $start, $end - $start));
$legacyHash = uc015PackRequestHash($legacy);
$typedHash = uc015PackRequestHash($typed);
$check($legacyHash === 'af577000a770e38dbaaad605af5c1b52dc54c22010688b0be008c28e53894f5d',
    'original RH1 fixture stays byte-compatible without added keys');
$check($typedHash === '344252e41cb84eeb34bb1be0da4fda126e74b1f158c133193a2fb0a7c933b2af',
    'typed RH1 fixture preserves both new fields');
$check($typedHash !== $legacyHash, 'typed requests cannot recover using an old untyped fingerprint');
$typedChangedCountry = array_replace($typed, ['pais_emissor_document' => 'DE']);
$typedChangedType = array_replace($typed, ['tipus_document' => 'DOC_ID_ESTRANGER']);
$check(uc015PackRequestHash($typedChangedCountry) !== $typedHash, 'typed issuing-country change conflicts on replay');
$check(uc015PackRequestHash($typedChangedType) !== $typedHash, 'typed document-type change conflicts on replay');
foreach ([['nom'=>['nested']], ['tipus_document'=>['nested']], ['pais_emissor_document'=>['nested']]] as $invalidShape) {
    try {
        uc015PackRequestHash(array_replace($typed,$invalidShape));
        throw new LogicException('Nested typed PACK fingerprint accepted');
    } catch (InvalidArgumentException $error) {
        $check($error->getMessage() === 'PACK_REQUEST_FIELD_INVALID' && $error->getCode() === 422,
            'merged owner shape guard covers legacy and typed fields before DB');
    }
}
$legacyPayload = uc015PackRequestPayload($legacy);
$check(!array_key_exists('tipus_document', $legacyPayload)
    && !array_key_exists('pais_emissor_document', $legacyPayload), 'old RH1 has no synthesized empty keys');
$partial = uc015PackRequestPayload($legacy + ['tipus_document' => '']);
$check(array_key_exists('tipus_document', $partial)
    && array_key_exists('pais_emissor_document', $partial), 'partial typed hash never falls back even though validation rejects it');
// Product replay cursor regressions. These evaluate only extracted read/catch
// fragments with unique in-memory doubles, never either application route.
final class Uc087ProductReplayStatement
{
    public int $num_rows;
    public int $errno = 0;
    public bool $bindOk = true, $executeOk = true, $storeOk = true, $resultOk = true;
    public bool $closed = false;
    public int $closes = 0;
    private int $cursor = 0;
    private array $bindings = [];
    public function __construct(private array $steps, ?int $expected = null)
    {
        $this->num_rows = $expected ?? count(array_filter($steps, 'is_array'));
    }
    public function bind_param(string $types, mixed &...$values): bool { return $this->bindOk; }
    public function execute(): bool { return $this->executeOk; }
    public function store_result(): bool { return $this->storeOk; }
    public function bind_result(mixed &...$values): bool
    {
        foreach ($values as &$value) $this->bindings[] = &$value;
        return $this->resultOk;
    }
    public function fetch(): ?bool
    {
        if ($this->cursor >= count($this->steps)) return null;
        $step = $this->steps[$this->cursor++];
        if ($step === false || $step === null) return $step;
        if (!is_array($step) || count($step) !== count($this->bindings)) {
            throw new LogicException('Malformed synthetic product row');
        }
        foreach ($step as $index => $value) $this->bindings[$index] = $value;
        return true;
    }
    public function close(): bool { $this->closed = true; ++$this->closes; return true; }
}
final class Uc087ProductReplayConnection
{
    public int $releases = 0, $closes = 0;
    public bool $failRelease = false, $failClose = false;
    public function __construct(public Uc087ProductReplayStatement $statement) {}
    public function prepare(string $sql): Uc087ProductReplayStatement
    {
        if (!str_starts_with(ltrim($sql), 'SELECT ')) throw new LogicException('Only SELECT is allowed');
        return $this->statement;
    }
    public function releaseNamedLock(string $name): void
    {
        ++$this->releases;
        if ($this->failRelease) throw new RuntimeException('SYNTHETIC_UNLOCK_FAILURE');
    }
    public function desconectarBD(): void
    {
        ++$this->closes;
        $this->statement->closed = true;
        if ($this->failClose) throw new RuntimeException('SYNTHETIC_CLOSE_FAILURE');
    }
}

$groupSource = file_get_contents(dirname(__DIR__) . '/app/DescompteGrup.php');
$groupStart = is_string($groupSource) ? strpos($groupSource, 'private function groupEnrollmentCommittedToken(') : false;
$groupEnd = is_string($groupSource) ? strpos($groupSource, "\n\t/**\n\t * Registre durable", $groupStart ?: 0) : false;
if (!is_int($groupStart) || !is_int($groupEnd) || $groupEnd <= $groupStart) {
    throw new RuntimeException('GRUP read method missing');
}
eval('final class Uc087ProductGroupReadFixture {'
    . substr($groupSource, $groupStart, $groupEnd-$groupStart)
    . 'public function read($connection,$key,$hash) { return $this->groupEnrollmentCommittedToken($connection,$key,$hash); }}');
$groupRead = new Uc087ProductGroupReadFixture();
$productHash = str_repeat('a', 64);
foreach ([
    [[], 0, null],
    [[[$productHash, 'Opaque/Original+Token=']], 1, 'Opaque/Original+Token='],
    [[false], 0, 'ERROR'],
    [[null], 1, 'ERROR'],
    [[[$productHash, 'OpaqueToken'], false], 1, 'ERROR'],
    [[[$productHash, 'OpaqueToken'], [$productHash, 'OtherToken']], 2, 'ERROR'],
    [[[123, 'OpaqueToken']], 1, 'ERROR'],
    [[[$productHash, 123]], 1, 'ERROR'],
    [[[$productHash, '']], 1, 'ERROR'],
    [[[str_repeat('b',64), 'OpaqueToken']], 1, 'ERROR'],
] as $index => [$steps,$expectedRows,$expected]) {
    $statement = new Uc087ProductReplayStatement($steps,$expectedRows);
    $connection = new Uc087ProductReplayConnection($statement);
    try { $actual = $groupRead->read($connection, str_repeat('b',32), $productHash); }
    catch (RuntimeException $error) { $actual = 'ERROR'; }
    $check($actual === $expected, 'GRUP replay result '.$index);
    $check($statement->closed, 'GRUP read statement closed '.$index);
}
foreach (['bindOk','executeOk','storeOk','resultOk'] as $flag) {
    $statement = new Uc087ProductReplayStatement([[$productHash,'OriginalToken']]);
    $statement->$flag = false;
    try {
        $groupRead->read(new Uc087ProductReplayConnection($statement),str_repeat('b',32),$productHash);
        throw new LogicException('GRUP read accepted '.$flag.' failure');
    } catch (RuntimeException $expected) {
        $check($statement->closed, 'GRUP '.$flag.' failure closes statement');
    }
}
$statement = new Uc087ProductReplayStatement([],0);
$statement->errno = 1064;
try {
    $groupRead->read(new Uc087ProductReplayConnection($statement),str_repeat('b',32),$productHash);
    throw new LogicException('GRUP read accepted errno at empty EOF');
} catch (RuntimeException $expected) {
    $check($statement->closed, 'GRUP errno failure closes statement');
}

$packStart = strpos($source, '$existingPattern = ');
$packEnd = strpos($source, 'if ($existingId !== null) {', $packStart ?: 0);
if (!is_int($packStart) || !is_int($packEnd) || $packEnd <= $packStart) {
    throw new RuntimeException('PACK replay read fragment missing');
}
$packFragment = substr($source,$packStart,$packEnd-$packStart);
$runPackRead = static function (Uc087ProductReplayStatement $statement) use ($packFragment): array {
    $connexio = new Uc087ProductReplayConnection($statement);
    $requestId = '12345678-1234-4123-8123-123456789abc';
    $uc087PackReplayPending = false;
    http_response_code(200);
    try { eval($packFragment); $failed = false; }
    catch (Exception $failure) { $failed = true; }
    return [$failed,$existingId,$existingRowsSeen ?? null,$uc087PackReplayPending,$statement->closed];
};
$packRows = [
    [11,17,'RID|12345678-1234-4123-8123-123456789abc RH1|'.$productHash.' PACK_ORDINAL|1'],
    [12,17,'RID|12345678-1234-4123-8123-123456789abc RH1|'.$productHash.' PACK_ORDINAL|2'],
];
foreach ([
    [[],0,false,null],
    [$packRows,2,false,12],
    [[false],0,true,null],
    [[...$packRows,false],3,true,12],
    [$packRows,3,true,12],
] as $index => [$steps,$expectedRows,$expectedFailure,$expectedId]) {
    [$failed,$id,$seen,$pending,$closed] = $runPackRead(new Uc087ProductReplayStatement($steps,$expectedRows));
    $check($failed === $expectedFailure && $id === $expectedId, 'PACK complete cursor '.$index);
    $check($pending === $expectedFailure && $closed, 'PACK completion state/close '.$index);
}
foreach (['bindOk','executeOk','storeOk','resultOk'] as $flag) {
    $statement = new Uc087ProductReplayStatement($packRows);
    $statement->$flag = false;
    [$failed] = $runPackRead($statement);
    $check($failed && $statement->closed, 'PACK rejects '.$flag.' failure');
}

// Exercise the production failure handler in memory. Dummy renderers count
// unexpected invocations and cannot send anything or access a log file.
$GLOBALS['uc087UnexpectedProductRenderer'] = 0;
function missatgeError(mixed $code): string { ++$GLOBALS['uc087UnexpectedProductRenderer']; return 'UNEXPECTED_RENDERER'; }
function mostrarPagina404(): string { ++$GLOBALS['uc087UnexpectedProductRenderer']; return 'UNEXPECTED_404'; }
if (preg_match('/catch\(Throwable \$e\) \{([\s\S]*?)\n\}\nfinally \{([\s\S]*?)\n\}/', $source, $productHandler) !== 1) {
    throw new RuntimeException('PACK production handler missing');
}
foreach ([false,true] as $cleanupFails) {
    $statement = new Uc087ProductReplayStatement([]);
    $connexio = new Uc087ProductReplayConnection($statement);
    $connexio->failRelease = $cleanupFails;
    $connexio->failClose = $cleanupFails;
    $uc107Batch = null; $uc107Attempted = false; $uc107Acknowledged = false;
    $packTransactionStarted = false; $packEnrollmentCommitted = false;
    $packRequestLockReserved = true; $packRequestLockName = 'OPAQUE_TEST_LOCK';
    $uc087SchemaPreflightPending = false; $uc087PackReplayPending = true;
    $failure = new RuntimeException('PRIVATE_SYNTHETIC_DATABASE_DETAIL');
    http_response_code(200);
    ob_start();
    try {
        eval('try { throw $failure; } catch(Throwable $e) {'.$productHandler[1].'} finally {'.$productHandler[2].'}');
        $body = (string) ob_get_contents();
    } finally { ob_end_clean(); }
    $check(http_response_code()===503 && !str_contains($body,$failure->getMessage()), 'PACK replay failure safe status/body');
    $check($connexio->releases===1 && $connexio->closes===1 && !$packRequestLockReserved, 'PACK replay failure cleanup attempts once');
    $check($GLOBALS['uc087UnexpectedProductRenderer']===0, 'PACK replay failure bypasses legacy SMTP/log renderer');
}
// PACK composition uses the same cursor doubles, with presentation replaced by
// a unique pure fixture. The real SQL text is extracted but never executed.
final class Uc087PackCompositionEditionFixture
{
    public function __construct(mixed ...$arguments) {}
    public function setInfo(): void
    {
        if ($GLOBALS['uc087CompositionInfoFailure'] ?? false) {
            throw new RuntimeException('SYNTHETIC_EDITION_INFO_FAILURE');
        }
    }
    public function mostrarEdicioInscripcioPack(): string { return 'Synthetic edition'; }
}
$compositionStart = strpos($source, '$uc087PackCompositionPending = true;');
$compositionEnd = is_int($compositionStart)
    ? strpos($source, '$uc087PackCompositionPending = false;', $compositionStart) : false;
if (!is_int($compositionStart) || !is_int($compositionEnd) || $compositionEnd <= $compositionStart) {
    throw new RuntimeException('PACK composition read fragment missing');
}
$compositionFragment = str_replace('new EdicioPack(', 'new Uc087PackCompositionEditionFixture(',
    substr($source, $compositionStart,
        $compositionEnd - $compositionStart + strlen('$uc087PackCompositionPending = false;')));
$runComposition = static function (Uc087ProductReplayStatement $statement) use ($compositionFragment): array {
    $connexio = new Uc087ProductReplayConnection($statement);
    $idPack = '17'; $edicions = []; $uc087PackCompositionPending = false;
    $failure = null;
    try { eval($compositionFragment); }
    catch (Throwable $error) { $failure = $error; }
    return [$failure, count($edicions), $uc087PackCompositionPending, $statement->closed, $statement->closes];
};
$compositionRow = ['2026-11-01','2026-11-30','2026-2027',null,null,null,
    2026,'11','SYNTH',23,20,31,'synthetic-course','Synthetic course','1'];
foreach ([
    [[],0,2912,0],
    [[$compositionRow],1,2912,1],
    [[$compositionRow,$compositionRow],2,null,2],
    [[$compositionRow,$compositionRow,$compositionRow],3,null,3],
    [[false],0,503,0],
    [[$compositionRow,$compositionRow,false],3,503,2],
    [[$compositionRow,$compositionRow],3,503,2],
    [[$compositionRow,$compositionRow,$compositionRow],2,503,3],
] as $index => [$steps,$expectedRows,$expectedCode,$expectedCount]) {
    [$failure,$count,$pending,$closed,$closes] = $runComposition(new Uc087ProductReplayStatement($steps,$expectedRows));
    $check(($failure?->getCode()) === $expectedCode && $count === $expectedCount,
        'PACK composition complete cursor '.$index);
    $check($pending === ($expectedCode !== null) && $closed && $closes === 1,
        'PACK composition completion state/close '.$index);
}
foreach (['bindOk','executeOk','storeOk','resultOk'] as $flag) {
    $statement = new Uc087ProductReplayStatement([$compositionRow,$compositionRow]);
    $statement->$flag = false;
    [$failure,$count,$pending,$closed,$closes] = $runComposition($statement);
    $check($failure?->getCode() === 503 && $count === 0 && $pending && $closed && $closes === 1,
        'PACK composition rejects '.$flag.' failure');
}
$statement = new Uc087ProductReplayStatement([$compositionRow,$compositionRow]);
$statement->errno = 1064;
[$failure,$count,$pending,$closed,$closes] = $runComposition($statement);
$check($failure?->getCode() === 503 && $pending && $closed && $closes === 1,
    'PACK composition rejects errno at apparent complete EOF');
$GLOBALS['uc087CompositionInfoFailure'] = true;
[$failure,$count,$pending,$closed,$closes] = $runComposition(new Uc087ProductReplayStatement([$compositionRow,$compositionRow]));
$GLOBALS['uc087CompositionInfoFailure'] = false;
$check($failure?->getMessage() === 'SYNTHETIC_EDITION_INFO_FAILURE' && $pending && $closed && $closes === 1,
    'PACK composition closes on edition metadata exception');
foreach ([false,true] as $cleanupFails) {
    $connexio = new Uc087ProductReplayConnection(new Uc087ProductReplayStatement([]));
    $connexio->failRelease = $cleanupFails; $connexio->failClose = $cleanupFails;
    $uc107Batch = null; $uc107Attempted = false; $uc107Acknowledged = false;
    $packTransactionStarted = false; $packEnrollmentCommitted = false;
    $packRequestLockReserved = true; $packRequestLockName = 'OPAQUE_COMPOSITION_TEST_LOCK';
    $uc087SchemaPreflightPending = false; $uc087PackReplayPending = false;
    $uc087PackCompositionPending = true;
    $failure = new RuntimeException('PRIVATE_SYNTHETIC_COMPOSITION_DETAIL');
    http_response_code(200);
    ob_start();
    try {
        eval('try { throw $failure; } catch(Throwable $e) {'.$productHandler[1].'} finally {'.$productHandler[2].'}');
        $body = (string) ob_get_contents();
    } finally { ob_end_clean(); }
    $check(http_response_code() === 503 && !str_contains($body,$failure->getMessage()),
        'PACK composition failure safe status/body');
    $check($connexio->releases === 1 && $connexio->closes === 1 && !$packRequestLockReserved,
        'PACK composition failure cleanup attempts once');
    $check($GLOBALS['uc087UnexpectedProductRenderer'] === 0,
        'PACK composition failure bypasses legacy SMTP/log renderer');
}
echo "UC087 legacy input/fingerprint, product replay and PACK composition: {$checks} PASS; in-memory only, no database/HTTP/SMTP.\n";
