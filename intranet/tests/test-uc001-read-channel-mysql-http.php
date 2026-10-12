<?php

declare(strict_types=1);

// Explicit synthetic MySQL + loopback HTTP integration. Never run on hosting.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/sif/tests/bootstrap.php';
require dirname(__DIR__) . '/Text.php';
require dirname(__DIR__) . '/Usuari.php';
require dirname(__DIR__) . '/ConnexioWeb.php';
require dirname(__DIR__) . '/ConnexioIntranet.php';
require dirname(__DIR__) . '/ConnexioGestio.php';

use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Integration\IssueInvoiceTest;
use Prisma\Sif\Repository\DocumentRepository;

$repo = dirname(__DIR__, 2);
$temporary = sys_get_temp_dir() . '/uc001-channel-' . bin2hex(random_bytes(10));
$results = [];
$servers = [];
$testLock = null;
$lockName = null;
$infrastructureError = null;
function channelCheck(string $name, bool $condition): void
{
    global $results;
    $results[] = ['check' => $name, 'passed' => $condition];
}
function channelPort(): string
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $error, $message);
    if ($socket === false) throw new RuntimeException('Cannot reserve loopback port');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    if ($address === false) throw new RuntimeException('Cannot read loopback port');
    return $address;
}
function channelStart(string $address, string $root, string $router, array $environment): void
{
    global $servers;
    $log = tmpfile();
    if ($log === false) throw new RuntimeException('Cannot create server log');
    $process = proc_open([PHP_BINARY, '-S', $address, '-t', $root, $router],
        [0 => ['pipe', 'r'], 1 => $log, 2 => $log], $pipes, $root, $environment, ['bypass_shell' => true]);
    if (!is_resource($process)) { fclose($log); throw new RuntimeException('Cannot launch test server'); }
    fclose($pipes[0]);
    $servers[] = [$process, $log];
    $deadline = microtime(true) + 5;
    do {
        $socket = @stream_socket_client('tcp://' . $address, $error, $message, 0.1);
        if ($socket !== false) { fclose($socket); break; }
        if (microtime(true) >= $deadline) throw new RuntimeException('Test server startup timed out');
        usleep(10000);
    } while (true);
}
function channelRequest(string $address, string $path, array $payload, string $cookie = '', string $method = 'POST', ?string $origin = null, bool $form = false): array
{
    $body = $form ? http_build_query($payload) : json_encode($payload, JSON_THROW_ON_ERROR);
    $headers = ['Content-Type: ' . ($form ? 'application/x-www-form-urlencoded' : 'application/json'), 'X-Requested-With: XMLHttpRequest',
        'Origin: ' . ($origin ?? 'http://' . $address)];
    if ($cookie !== '') $headers[] = 'Cookie: ' . $cookie;
    $context = stream_context_create(['http' => ['method' => $method, 'content' => $body,
        'header' => implode("\r\n", $headers), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 5]]);
    $response = file_get_contents('http://' . $address . $path, false, $context);
    $received = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? []);
    if ($response === false || preg_match('/^HTTP\/\S+ (\d{3})/', $received[0] ?? '', $match) !== 1) {
        throw new RuntimeException('Invalid test HTTP response');
    }
    $responseCookie = '';
    foreach ($received as $line) if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $line, $cookieMatch) === 1) $responseCookie = $cookieMatch[1];
    return ['status' => (int) $match[1], 'json' => json_decode($response, true), 'bytes' => $response,
        'cookie' => $responseCookie, 'headers' => $received];
}
try {
    $testLock = TestDatabase::connect();
    $lockName = 'sif_tests:' . $testLock->query('SELECT DATABASE()')->fetchColumn();
    $lock = $testLock->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) { $lockName = null; throw new RuntimeException('Test database is in use'); }
    $db = TestDatabase::fresh();
    // The real prepared connectors enforce localhost and exact fixture DBs.
    $webReader = new ConnexioWeb(); $webReader->connectarBD(); $webReader->desconectarBD();
    $intraReader = new ConnexioIntranet(); $intraReader->connectarBD(); $intraReader->desconectarBD();
    $historyReader = new ConnexioGestio(); $historyReader->connectarBD(); $historyReader->desconectarBD();
    $web = new PDO((string) getenv('SIF_LEGACY_DB_DSN'), (string) getenv('SIF_LEGACY_DB_USER'), (string) getenv('SIF_LEGACY_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $intra = new PDO((string) getenv('SIF_LEGACY_INTRANET_DB_DSN'), (string) getenv('SIF_LEGACY_INTRANET_DB_USER'), (string) getenv('SIF_LEGACY_INTRANET_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $history = new PDO((string) getenv('SIF_LEGACY_HISTORY_DB_DSN'), (string) getenv('SIF_LEGACY_HISTORY_DB_USER'), (string) getenv('SIF_LEGACY_HISTORY_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach (['params', 'inscripcions', 'factures'] as $table) $web->exec('DROP TABLE IF EXISTS ' . $table);
    foreach (['usuaris', 'apartats'] as $table) $intra->exec('DROP TABLE IF EXISTS ' . $table);
    $web->exec('CREATE TABLE params (TIPUS VARCHAR(50), VALOR TEXT, DATAI TIMESTAMP, DATAF TIMESTAMP NULL)');
    $web->exec('CREATE TABLE inscripcions (ID INT, DNI VARCHAR(32), CORREU VARCHAR(190), NOM VARCHAR(50), COGNOMS VARCHAR(50), DATA_INSC DATETIME, FACTURA_RELACIONADA INT)');
    // Only the reviewed history candidate table, no real rows or bulk import.
    // Exact connector guards ran before any DDL. WEB has no factures table.
    $history->exec('DROP TABLE IF EXISTS factures');
    $schema = file_get_contents(__DIR__ . '/fixtures/uc001-history-factures.sql');
    if (preg_match('/CREATE TABLE `factures` \(.*?\) ENGINE=.*?;/s', $schema, $ddl) !== 1) throw new RuntimeException('Legacy invoice fixture DDL absent');
    $history->exec($ddl[0]);
    channelCheck('separated WEB has no historical invoice table', $web->query("SHOW TABLES LIKE 'factures'")->rowCount() === 0);
    $intra->exec('CREATE TABLE usuaris (USUARI VARCHAR(80), PASSWORD TEXT, ROLS TEXT, MENU_EXT TEXT)');
    $intra->exec('CREATE TABLE apartats (URL VARCHAR(190), ROLS_VISUALITZAR TEXT)');
    $key = 'synthetic-legacy-key-only';
    $iv = random_bytes(16);
    $cipher = openssl_encrypt('synthetic-password', 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) throw new RuntimeException('Cannot encrypt synthetic fixture');
    $credential = base64_encode($iv . hash_hmac('sha256', $cipher, $key, true) . $cipher);
    $web->prepare('INSERT INTO params VALUES (?, ?, CURRENT_TIMESTAMP - INTERVAL 1 DAY, NULL)')->execute(['keyEncriptar', $key]);
    $web->prepare('INSERT INTO inscripcions VALUES (10, ?, ?, ?, ?, ?, ?)')->execute(['12345678Z', 'client@example.test', 'Client', 'Exemple', '2026-01-01', 600]);
    $inscription = $web->prepare('INSERT INTO inscripcions VALUES (?, ?, ?, ?, ?, ?, ?)');
    $inscription->execute([11, '45678901A', 'other%_@example.test', '<script>p</script>', 'Alpha', '2026-01-02', 500]);
    $inscription->execute([12, '87654321X', 'second@example.test', 'Beta', 'Zulu', '2026-01-03', 700]);
    $inscription->execute([13, '11111111H', 'no-invoice@example.test', 'Private', 'Unrelated', '2026-01-04', 900]);
    $legacyInvoice = $history->prepare("INSERT INTO factures (id, factura_relacionada, any, num, rao, cif, entitat, forma_pagament, curs, hores) VALUES (?, ?, ?, ?, ?, ?, 'TEST', 'TEST', 'C000001', 1)");
    $legacyRows = [
        [100, 500, 2026, 'A10', '<script>company</script>', 'B12345678'],
        [101, 500, 2026, 'A11', '<script>company</script>', 'B12345678'],
        [102, 600, 2026, 'A2', 'Client Exemple', '12345678Z'],
        [103, 700, 2026, 'A3', 'Second', '87654321X'],
        [104, null, 2026, 'A9', 'Company only', 'C12345678'],
        [105, 700, 2025, 'A%_9', 'Second', '87654321X'],
        [106, 800, 2026, 'R1', 'Orphan company', '11111111H'],
    ];
    foreach ($legacyRows as $row) $legacyInvoice->execute($row);
    $historySnapshot = $history->query('SELECT * FROM factures ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $intra->prepare('INSERT INTO usuaris VALUES (?, ?, ?, ?)')->execute(['fixture-reader', $credential, 'FACTURACIO', '']);
    $intra->prepare('INSERT INTO apartats VALUES (?, ?)')->execute(['/alumnes/factura/', 'FACTURACIO|SUPORT']);
    mkdir($temporary, 0700); mkdir($temporary . '/documents', 0700); mkdir($temporary . '/sessions', 0700);
    $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['source_channel' => 'INTRANET']));
    $pdf = "%PDF-1.4\nSynthetic channel fixture, no actual invoice\n%%EOF";
    file_put_contents($temporary . '/documents/invoice.pdf', $pdf);
    $document = (new DocumentRepository())->registerDocument($db, $issued['uuid_factura'], 'PDF', 'invoice.pdf', $pdf, 'READY');
    $sifAddress = channelPort(); $intraAddress = channelPort();
    $common = array_replace(getenv(), [
        'SIF_ENV' => 'test', 'SIF_RUNTIME_SECRETS_FILE' => $temporary . '/absent.ini',
        'SIF_INTERNAL_API_SECRET' => 'synthetic-uc001-channel-secret-for-tests', 'SIF_INTERNAL_API_KEY_ID' => 'uc001-fixture',
        'SIF_INTERNAL_API_ALLOW_HTTP' => '1', 'SIF_INVOICE_FULL_READ_ROLES' => 'FACTURACIO',
        'SIF_INVOICE_MINIMAL_READ_ROLES' => 'SUPORT', 'SIF_DOCUMENT_ROOT' => $temporary . '/documents',
        'SIF_INTERNAL_API_URL' => 'http://' . $sifAddress . '/api/factures/query.php',
        'SIF_INTERNAL_DOCUMENT_API_URL' => 'http://' . $sifAddress . '/api/documents/download.php',
        'INTRANET_ALLOWED_ORIGINS' => 'http://' . $intraAddress,
        'SIF_UC007_QUERY_ENABLED' => '1', 'SIF_UC080_DOCUMENT_ENABLED' => '1',
        'SIF_UC001_INVOICE_PAGE_ENABLED' => '1',
    ]);
    foreach (['inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
        'SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'] as $relative => $variable) {
        $bytes = file_get_contents($repo . '/intranet/' . $relative);
        $common[$variable] = sha1('blob ' . strlen($bytes) . "\0" . $bytes);
    }
    // These are test-only pins/configuration, not operational release approval.
    file_put_contents($temporary . '/baseline.json', json_encode($common, JSON_THROW_ON_ERROR));
    file_put_contents($temporary . '/mode.json', '{}');
    file_put_contents($temporary . '/credential', $credential);
    $router = <<<'ROUTER'
<?php
$fixture = __DIR__;
foreach (json_decode(file_get_contents($fixture . '/baseline.json'), true) as $key => $value) putenv($key . '=' . $value);
foreach (json_decode(file_get_contents($fixture . '/mode.json'), true) as $key => $value) putenv($key . '=' . $value);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/fixture-login') {
    require getenv('UC001_REPO') . '/intranet/Text.php';
    require getenv('UC001_REPO') . '/intranet/Usuari.php';
    ini_set('session.save_path', $fixture . '/sessions'); session_start();
    $input = json_decode(file_get_contents('php://input'), true);
    $user = new Usuari(); $user->setUsuari('fixture-reader');
    $credential = file_get_contents($fixture . '/credential');
    if (($input['scenario'] ?? '') === 'tampered') {
        $raw = base64_decode($credential); $raw[0] = chr(ord($raw[0]) ^ 1); $credential = base64_encode($raw);
    }
    $user->setHashPass($credential); $user->setRols('ADMIN');
    $_SESSION['usuari'] = serialize($user);
    if (($input['scenario'] ?? '') === 'malformed') $_SESSION['usuari'] = 'invalid-serialized-user';
    echo json_encode(['ok' => true]); return;
}
if ($path === '/trap') { file_put_contents($fixture . '/trap-hit', 'hit'); echo '{}'; return; }
if (is_file($fixture . '/redirect') && in_array($path, ['/api/factures/query.php', '/api/documents/download.php'], true)) {
    header('Location: http://' . $_SERVER['HTTP_HOST'] . '/trap', true, 302); return;
}
ini_set('session.save_path', $fixture . '/sessions');
return false;
ROUTER;
    file_put_contents($temporary . '/router.php', $router);
    $common['UC001_REPO'] = $repo;
    // The baseline is private synthetic test configuration and is removed below.
    file_put_contents($temporary . '/baseline.json', json_encode($common, JSON_THROW_ON_ERROR));
    channelStart($sifAddress, $repo . '/sif/public', $temporary . '/router.php', $common);
    channelStart($intraAddress, $repo . '/intranet', $temporary . '/router.php', $common);
    $query = '/ajax/alumnes/sifFactures.php'; $download = '/ajax/alumnes/sifDocument.php';
    $search = ['action' => 'search', 'criteria' => ['uuid_factura' => $issued['uuid_factura']], 'limit' => 10];
    $docPayload = ['document_id' => $document['document_id']];
    channelCheck('unauthenticated session denied', channelRequest($intraAddress, $query, $search)['status'] === 401);
    channelCheck('wrong method denied', channelRequest($intraAddress, $query, [], '', 'GET')['status'] === 405);
    $login = channelRequest($intraAddress, '/fixture-login', []); $cookie = $login['cookie'];
    channelCheck('fixture session cookie issued', $cookie !== '');
    $lookup = '/ajax/alumnes/consultaUsuarisFacturaRelacionada.php';
    $candidates = '/ajax/alumnes/mostrarTaulaUsuaris2.php';
    $list = '/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php';
    $formRequest = static fn (string $path, array $data, string $session = ''): array => channelRequest($intraAddress, $path, $data, $session, 'POST', null, true);
    foreach ([$lookup, $candidates, $list] as $path) {
        channelCheck('legacy adapter session required ' . basename($path), $formRequest($path, ['dni' => '12345678Z'])['status'] === 401);
        channelCheck('legacy adapter GET denied ' . basename($path), channelRequest($intraAddress, $path, [], $cookie, 'GET')['status'] === 405);
        channelCheck('legacy adapter foreign origin denied ' . basename($path), channelRequest($intraAddress, $path, ['dni' => '12345678Z'], $cookie, 'POST', 'http://foreign.example.test', true)['status'] === 403);
        channelCheck('legacy adapter JSON rejected ' . basename($path), channelRequest($intraAddress, $path, ['dni' => '12345678Z'], $cookie)['status'] === 415);
    }
    $found = $formRequest($lookup, ['dni' => '12345678Z'], $cookie);
    channelCheck('participant-first legacy search works', $found['status'] === 200 && $found['bytes'] === '#12345678Z');
    channelCheck('company fallback deduplicates invoice identifiers', $formRequest($lookup, ['dni' => 'B12345678'], $cookie)['bytes'] === '#B12345678');
    channelCheck('company without enrolment still found', $formRequest($lookup, ['dni' => 'C12345678'], $cookie)['bytes'] === '#C12345678');
    channelCheck('participant linked to company resolves billing identifier', $formRequest($lookup, ['dni' => '45678901A'], $cookie)['bytes'] === '#B12345678');
    channelCheck('email wildcard characters are literal', $formRequest($lookup, ['email' => '%_'], $cookie)['bytes'] === '#B12345678');
    channelCheck('relation substring follows legacy contract', $formRequest($lookup, ['factRel' => '50'], $cookie)['bytes'] === '#B12345678');
    channelCheck('invoice number is exact and escaped', $formRequest($lookup, ['factNum' => 'A%_9'], $cookie)['bytes'] === '#87654321X');
    channelCheck('all four filters intersect', $formRequest($lookup, ['dni' => '45678901A', 'email' => '%_', 'factRel' => '500', 'factNum' => 'A11'], $cookie)['bytes'] === '#B12345678');
    channelCheck('empty first filter result never broadens second', str_contains($formRequest($lookup, ['dni' => 'NOTFOUND', 'email' => 'client'], $cookie)['bytes'], 'No s\'han trobat resultats'));
    channelCheck('conflicting populated filters return no match', str_contains($formRequest($lookup, ['dni' => '12345678Z', 'factNum' => 'A11'], $cookie)['bytes'], 'No s\'han trobat resultats'));
    channelCheck('orphan participant relation does not fall back to company', str_contains($formRequest($lookup, ['dni' => '11111111H'], $cookie)['bytes'], 'No s\'han trobat resultats'));
    channelCheck('SQL injection criteria remain parameters', str_contains($formRequest($lookup, ['dni' => "' OR 1=1 --"], $cookie)['bytes'], 'No s\'han trobat resultats'));
    foreach ([[], ['dni' => []], ['email' => str_repeat('a', 191)], ['dni' => "123\0"]] as $invalid) {
        channelCheck('invalid legacy criteria rejected ' . count($results), $formRequest($lookup, $invalid, $cookie)['status'] === 422);
    }
    channelCheck('legacy request body bounded', $formRequest($lookup, ['dni' => str_repeat('a', 131073)], $cookie)['status'] === 413);
    $table = $formRequest($candidates, ['dnies' => 'B12345678|12345678Z|B12345678', 'orderBy' => 'dni', 'asc' => '1'], $cookie);
    channelCheck('company table preserves JS selection contract', $table['status'] === 200 && str_contains($table['bytes'], 'class="boto-blau seleccionar" id="B12345678"') && str_contains($table['bytes'], 'id="th-cog"'));
    channelCheck('company HTML is escaped', !str_contains($table['bytes'], '<script>') && str_contains($table['bytes'], '&lt;script&gt;company&lt;/script&gt;'));
    channelCheck('table candidates deduplicated', substr_count($table['bytes'], 'id="B12345678"') === 1);
    channelCheck('ascending table order', strpos($table['bytes'], 'id="12345678Z"') < strpos($table['bytes'], 'id="B12345678"'));
    $descending = $formRequest($candidates, ['dnies' => 'B12345678|12345678Z', 'orderBy' => 'dni', 'asc' => '0'], $cookie);
    channelCheck('descending table order', strpos($descending['bytes'], 'id="B12345678"') < strpos($descending['bytes'], 'id="12345678Z"'));
    $unrelated = $formRequest($candidates, ['dnies' => '99999999X', 'orderBy' => 'nom', 'asc' => '1'], $cookie);
    channelCheck('table does not disclose arbitrary identity without invoice', $unrelated['status'] === 200 && !str_contains($unrelated['bytes'], '99999999X'));
    foreach ([['dnies' => '12345678Z', 'orderBy' => 'cog;DROP', 'asc' => '1'], ['dnies' => '12345678Z', 'orderBy' => 'cog', 'asc' => '2'], ['dnies' => 'x<script>', 'orderBy' => 'cog', 'asc' => '1'], ['dnies' => implode('|', array_fill(0, 2001, '12345678Z')), 'orderBy' => 'dni', 'asc' => '1']] as $invalid) {
        channelCheck('invalid table request rejected ' . count($results), $formRequest($candidates, $invalid, $cookie)['status'] === 422);
    }
    $listing = $formRequest($list, ['dni' => 'B12345678', 'cercaPer' => '<img src=x onerror=1>'], $cookie);
    channelCheck('legacy invoice list renders bounded read rows', $listing['status'] === 200 && str_contains($listing['bytes'], 'A11') && str_contains($listing['bytes'], 'A10'));
    channelCheck('legacy invoice list ordered by visible sequence', strpos($listing['bytes'], 'A11') < strpos($listing['bytes'], 'A10'));
    channelCheck('legacy list escaping and no uncertified actions', !str_contains($listing['bytes'], '<img') && !str_contains($listing['bytes'], 'anula-factura') && !str_contains($listing['bytes'], 'prev-factura') && str_contains($listing['bytes'], '&lt;img'));
    channelCheck('legacy list identifies pending detail and PDF', str_contains($listing['bytes'], 'PDF llegat pendents de validació'));
    channelCheck('participant can list shared company invoices', str_contains($formRequest($list, ['dni' => '45678901A'], $cookie)['bytes'], 'A11'));
    channelCheck('list rejects malformed identifier', $formRequest($list, ['dni' => ['12345678Z']], $cookie)['status'] === 422);
    channelCheck('list title bounded', $formRequest($list, ['dni' => '12345678Z', 'cercaPer' => str_repeat('a', 1201)], $cookie)['status'] === 422);
    for ($i = 0; $i < 2001; ++$i) $legacyInvoice->execute([2000 + $i, 2000 + $i, 2026, 'BULK', 'Synthetic volume', sprintf('P%08d', $i)]);
    $overflow = $formRequest($lookup, ['factNum' => 'BULK'], $cookie);
    channelCheck('volume overflow denied without partial identifiers', $overflow['status'] === 422 && !str_contains($overflow['bytes'], '#P'));
    $history->exec('DELETE FROM factures WHERE id >= 2000');
    for ($i = 0; $i < 2001; ++$i) $inscription->execute([2000 + $i, '88888888T', 'volume@example.test', 'Synthetic', 'Volume', '2026-01-01', 2000 + $i]);
    channelCheck('WEB relation volume bounded before history search', $formRequest($lookup, ['dni' => '88888888T'], $cookie)['status'] === 422);
    channelCheck('invoice list WEB relation volume bounded', $formRequest($list, ['dni' => '88888888T'], $cookie)['status'] === 422);
    $web->exec('DELETE FROM inscripcions WHERE ID >= 2000');
    channelCheck('company with null group remains listable', str_contains($formRequest($list, ['dni' => 'C12345678'], $cookie)['bytes'], 'A9'));
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_LEGACY_HISTORY_DB_DSN' => 'mysql:host=127.0.0.1;port=3332;dbname=gestio;charset=utf8mb4']));
    channelCheck('PROD historical database name denied before connection', $formRequest($lookup, ['dni' => 'B12345678'], $cookie)['status'] === 503);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_LEGACY_HISTORY_DB_DSN' => '']));
    channelCheck('missing history connection never falls back to WEB', $formRequest($lookup, ['dni' => 'B12345678'], $cookie)['status'] === 503);
    file_put_contents($temporary . '/mode.json', '{}');
    $intra->exec("UPDATE usuaris SET ROLS = 'SUPORT'");
    foreach ([$lookup, $candidates, $list] as $path) {
        $minimalLegacy = $formRequest($path, ['dni' => '12345678Z', 'dnies' => '12345678Z', 'orderBy' => 'dni', 'asc' => '1'], $cookie);
        channelCheck('minimal role legacy PII denied ' . basename($path), $minimalLegacy['status'] === 403 && !str_contains($minimalLegacy['bytes'], '12345678Z') && !str_contains($minimalLegacy['bytes'], 'Client'));
    }
    $intra->exec("UPDATE usuaris SET ROLS = 'FACTURACIO'");
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_INVOICE_MINIMAL_READ_ROLES' => 'FACTURACIO']));
    channelCheck('ambiguous FULL/MINIMAL role configuration denied', $formRequest($lookup, ['dni' => '12345678Z'], $cookie)['status'] === 403);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_INVOICE_FULL_READ_ROLES' => '']));
    channelCheck('missing FULL role configuration denies PII', $formRequest($lookup, ['dni' => '12345678Z'], $cookie)['status'] === 403);
    file_put_contents($temporary . '/mode.json', '{}');
    $mainPath = '/ajax/mostrarMain.php?url=' . rawurlencode('/alumnes/factura/');
    $mainDenied = channelRequest($intraAddress, $mainPath, [], '', 'GET');
    channelCheck('main form requires real session', $mainDenied['status'] === 401 && !str_contains($mainDenied['bytes'], 'id="content-page"'));
    channelCheck('main form rejects POST', channelRequest($intraAddress, $mainPath, [], $cookie)['status'] === 405);
    channelCheck('main form rejects foreign origin', channelRequest($intraAddress, $mainPath, [], $cookie, 'GET', 'http://foreign.example.test')['status'] === 403);
    $main = channelRequest($intraAddress, $mainPath, [], $cookie, 'GET');
    channelCheck('main form renders with refreshed reader', $main['status'] === 200 && str_contains($main['bytes'], 'id="content-page"') && str_contains($main['bytes'], 'id="cercar-factura"'));
    channelCheck('main form preserves all search field IDs', count(array_filter(['dni', 'email', 'fact-rel', 'fact-num'], static fn ($id) => str_contains($main['bytes'], 'id="' . $id . '"'))) === 4);
    channelCheck('main form has no credential or legacy cancellation control', !str_contains($main['bytes'], $credential) && !str_contains($main['bytes'], 'anular') && !str_contains($main['bytes'], 'https://intranet.prisma.cat'));
    $otherRoute = channelRequest($intraAddress, '/ajax/mostrarMain.php?url=' . rawurlencode('/admin/'), [], $cookie, 'GET');
    channelCheck('main route scope rejects general dispatcher', $otherRoute['status'] === 422 && !str_contains($otherRoute['bytes'], 'id="content-page"'));
    $badRoute = channelRequest($intraAddress, '/ajax/mostrarMain.php?url=' . rawurlencode('<script>attack()</script>'), [], $cookie, 'GET');
    channelCheck('main route error never reflects hostile input', $badRoute['status'] === 422 && !str_contains($badRoute['bytes'], 'attack') && !str_contains($badRoute['bytes'], '<script'));
    channelCheck('main rejects array route', channelRequest($intraAddress, '/ajax/mostrarMain.php?url%5B%5D=1', [], $cookie, 'GET')['status'] === 422);
    channelCheck('foreign origin denied', channelRequest($intraAddress, $query, $search, $cookie, 'POST', 'http://foreign.example.test')['status'] === 403);
    $response = channelRequest($intraAddress, $query, $search, $cookie);
    channelCheck('session to signed SIF search succeeds', $response['status'] === 200 && ($response['json']['count'] ?? 0) === 1);
    channelCheck('revoked stale ADMIN not forwarded', $db->query('SELECT ACTOR_ROLES FROM internal_api_request ORDER BY ID DESC LIMIT 1')->fetchColumn() === 'FACTURACIO');
    $view = channelRequest($intraAddress, $query, ['action' => 'view', 'uuid_factura' => $issued['uuid_factura']], $cookie);
    channelCheck('signed detail returns same invoice', $view['status'] === 200 && ($view['json']['invoice']['uuid_factura'] ?? '') === $issued['uuid_factura']);
    channelCheck('private file path absent from detail', !str_contains($view['bytes'], $temporary) && !str_contains($view['bytes'], 'PATH_FITXER'));
    $byEnrollment = channelRequest($intraAddress, $query, ['action' => 'view_by_enrollment', 'id_insc' => 10], $cookie);
    channelCheck('enrollment resolves same invoice', $byEnrollment['status'] === 200 && ($byEnrollment['json']['invoice']['uuid_factura'] ?? '') === $issued['uuid_factura']);
    $noEnrollment = channelRequest($intraAddress, $query, ['action' => 'view_by_enrollment', 'id_insc' => 999999], $cookie);
    channelCheck('unknown enrollment resolves NO_SIF', $noEnrollment['status'] === 200 && ($noEnrollment['json']['resolution'] ?? '') === 'NO_SIF');
    channelCheck('unknown query action denied', channelRequest($intraAddress, $query, ['action' => 'delete'], $cookie)['status'] === 422);
    channelCheck('excess query limit denied', channelRequest($intraAddress, $query, array_replace($search, ['limit' => 101]), $cookie)['status'] === 422);
    channelCheck('oversized query rejected', channelRequest($intraAddress, $query, ['action' => 'search', 'padding' => str_repeat('x', 131072)], $cookie)['status'] === 413);
    $participant = channelRequest($intraAddress, $query, ['action' => 'search', 'criteria' => ['participant_document' => '12345678Z'], 'limit' => 10], $cookie);
    channelCheck('participant lookup merges without duplicates', $participant['status'] === 200 && ($participant['json']['count'] ?? 0) === 1);
    $byEmail = channelRequest($intraAddress, $query, ['action' => 'search', 'criteria' => ['participant_email' => 'client@example.test']], $cookie);
    channelCheck('participant email lookup merges without duplicates', $byEmail['status'] === 200 && ($byEmail['json']['count'] ?? 0) === 1);
    $downloaded = channelRequest($intraAddress, $download, $docPayload, $cookie);
    channelCheck('private document bytes preserved', $downloaded['status'] === 200 && hash_equals(hash('sha256', $pdf), hash('sha256', $downloaded['bytes'])));
    channelCheck('document declared as attachment', count(array_filter($downloaded['headers'], static fn ($h) => str_starts_with(strtolower($h), 'content-disposition: attachment;'))) === 1);
    file_put_contents($temporary . '/documents/invoice.pdf', '%PDF tampered');
    channelCheck('tampered private bytes denied', channelRequest($intraAddress, $download, $docPayload, $cookie)['status'] === 409);
    file_put_contents($temporary . '/documents/invoice.pdf', $pdf);
    channelCheck('partial numeric document id denied', channelRequest($intraAddress, $download, ['document_id' => '1junk'], $cookie)['status'] === 422);
    channelCheck('array document id denied', channelRequest($intraAddress, $download, ['document_id' => []], $cookie)['status'] === 422);
    channelCheck('missing private document returns 404', channelRequest($intraAddress, $download, ['document_id' => 2147483647], $cookie)['status'] === 404);
    channelCheck('oversized document request rejected', channelRequest($intraAddress, $download, ['document_id' => 1, 'padding' => str_repeat('x', 131072)], $cookie)['status'] === 413);
    channelCheck('array query action denied', channelRequest($intraAddress, $query, ['action' => []], $cookie)['status'] === 422);
    $intra->exec("UPDATE usuaris SET ROLS = 'SUPORT'");
    $minimal = channelRequest($intraAddress, $query, ['action' => 'view', 'uuid_factura' => $issued['uuid_factura']], $cookie);
    channelCheck('role change refreshes minimal projection', $minimal['status'] === 200 && !str_contains($minimal['bytes'], 'client@example.test') && !str_contains($minimal['bytes'], 'Client Exemple'));
    channelCheck('minimal role cannot download PDF', channelRequest($intraAddress, $download, $docPayload, $cookie)['status'] === 403);
    channelCheck('minimal reader can open initial form without UC005', channelRequest($intraAddress, $mainPath, [], $cookie, 'GET')['status'] === 200);
    $intra->exec("UPDATE usuaris SET ROLS = ''");
    channelCheck('legacy search revalidates revoked roles', $formRequest($lookup, ['dni' => '12345678Z'], $cookie)['status'] === 403);
    channelCheck('revoked reader role denied', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 403);
    channelCheck('main revalidates revoked role', channelRequest($intraAddress, $mainPath, [], $cookie, 'GET')['status'] === 403);
    $intra->exec("UPDATE usuaris SET ROLS = 'FACTURACIO'");
    $intra->prepare('UPDATE usuaris SET PASSWORD = ?')->execute(['different-current-credential']);
    channelCheck('credential rotation invalidates old session', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 401);
    $intra->prepare('UPDATE usuaris SET PASSWORD = ?')->execute([$credential]);
    $tamperedLogin = channelRequest($intraAddress, '/fixture-login', ['scenario' => 'tampered']);
    channelCheck('altered IV container denied', channelRequest($intraAddress, $query, $search, $tamperedLogin['cookie'])['status'] === 401);
    $badLogin = channelRequest($intraAddress, '/fixture-login', ['scenario' => 'malformed']);
    channelCheck('malformed session denied', channelRequest($intraAddress, $query, $search, $badLogin['cookie'])['status'] === 401);
    $intra->exec("INSERT INTO apartats SELECT * FROM apartats LIMIT 1");
    channelCheck('ambiguous page policy denied', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 403);
    $intra->exec('DELETE FROM apartats LIMIT 1');
    $web->exec('UPDATE params SET DATAF = CURRENT_TIMESTAMP - INTERVAL 1 HOUR');
    channelCheck('expired encryption key denied', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 401);
    $web->exec('UPDATE params SET DATAF = NULL');
    $web->exec('INSERT INTO params SELECT * FROM params LIMIT 1');
    channelCheck('ambiguous encryption key denied', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 401);
    $web->exec('DELETE FROM params LIMIT 1');
    $rawBadTag = base64_decode($credential); $rawBadTag[16] = chr(ord($rawBadTag[16]) ^ 1);
    $badTag = base64_encode($rawBadTag);
    $intra->prepare('UPDATE usuaris SET PASSWORD = ?')->execute([$badTag]);
    file_put_contents($temporary . '/credential', $badTag);
    $badTagLogin = channelRequest($intraAddress, '/fixture-login', []);
    channelCheck('matching container with invalid HMAC denied', channelRequest($intraAddress, $query, $search, $badTagLogin['cookie'])['status'] === 401);
    $intra->prepare('UPDATE usuaris SET PASSWORD = ?')->execute([$credential]);
    file_put_contents($temporary . '/credential', $credential);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB' => str_repeat('0', 40)]));
    channelCheck('legacy search refuses unapproved bootstrap', $formRequest($lookup, ['dni' => '12345678Z'], $cookie)['status'] === 503);
    channelCheck('unapproved bootstrap bytes denied', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 503);
    channelCheck('main cannot render with wrong session pin', channelRequest($intraAddress, $mainPath, [], $cookie, 'GET')['status'] === 503);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB' => str_repeat('0', 40)]));
    channelCheck('unapproved modern context denied', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 503);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_INTERNAL_API_SECRET' => 'weak']));
    channelCheck('weak internal secret denied before sign', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 503);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_UC080_DOCUMENT_ENABLED' => '0']));
    channelCheck('document flag disabled returns 503', channelRequest($intraAddress, $download, $docPayload, $cookie)['status'] === 503);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_ENV' => 'production']));
    channelCheck('legacy search production environment denied', $formRequest($lookup, ['dni' => '12345678Z'], $cookie)['status'] === 503);
    channelCheck('production mode denied before DB access', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 503);
    channelCheck('main cannot render in production', channelRequest($intraAddress, $mainPath, [], $cookie, 'GET')['status'] === 503);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_INTERNAL_API_URL' => 'https://pay.prisma.cat/api/factures/query.php']));
    channelCheck('production SIF target denied in test', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 503);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_UC007_QUERY_ENABLED' => '0']));
    channelCheck('legacy fallback cannot bypass disabled SIF query flag', $formRequest($lookup, ['dni' => '12345678Z'], $cookie)['status'] === 503);
    $disabled = channelRequest($intraAddress, $query, $search, $cookie);
    channelCheck('disabled query contract includes has_more', ($disabled['json']['resolution'] ?? '') === 'FEATURE_DISABLED' && ($disabled['json']['has_more'] ?? null) === false);
    channelCheck('main fails closed when query disabled', channelRequest($intraAddress, $mainPath, [], $cookie, 'GET')['status'] === 503);
    file_put_contents($temporary . '/mode.json', json_encode(['SIF_UC001_INVOICE_PAGE_ENABLED' => '0']));
    channelCheck('legacy page flag denies fallback', $formRequest($lookup, ['dni' => '12345678Z'], $cookie)['status'] === 503);
    $disabledMain = channelRequest($intraAddress, $mainPath, [], $cookie, 'GET');
    channelCheck('main page flag prevents form HTML', $disabledMain['status'] === 503 && !str_contains($disabledMain['bytes'], 'id="content-page"'));
    file_put_contents($temporary . '/mode.json', '{}');
    file_put_contents($temporary . '/redirect', '1');
    channelCheck('query redirect refused', channelRequest($intraAddress, $query, $search, $cookie)['status'] === 502);
    channelCheck('document redirect refused', channelRequest($intraAddress, $download, $docPayload, $cookie)['status'] === 502);
    channelCheck('HMAC request never reaches redirect trap', !is_file($temporary . '/trap-hit'));
    $webReader->connectarBD();
    try { $webReader->prepare('DELETE FROM params'); channelCheck('reader blocks SQL write', false); }
    catch (RuntimeException $expected) { channelCheck('reader blocks SQL write', true); }
    $webReader->desconectarBD();
    channelCheck('GESTIO factures remain byte-equivalent rows after read flow', $historySnapshot === $history->query('SELECT * FROM factures ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
    channelCheck('WEB invoice table not recreated by readers', $web->query("SHOW TABLES LIKE 'factures'")->rowCount() === 0);
    foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job'] as $table) {
        channelCheck('read flow does not mutate ' . $table, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() === 1);
    }
} catch (Throwable $exception) {
    $infrastructureError = $exception->getMessage();
} finally {
    foreach (array_reverse($servers) as [$process, $log]) { proc_terminate($process); proc_close($process); fclose($log); }
    if ($testLock !== null && $lockName !== null) $testLock->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    if (is_dir($temporary)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        rmdir($temporary);
    }
}
$passed = count(array_filter($results, static fn ($result) => $result['passed']));
$failed = count($results) - $passed;
echo json_encode(['uc' => 'UC-001', 'date_utc' => gmdate('c'), 'php_version' => PHP_VERSION,
    'environment' => 'LOCAL_SYNTHETIC_MYSQL_HTTP', 'passed' => $passed, 'failed' => $failed,
    'infrastructure_error' => $infrastructureError, 'checks' => $results,
    'limits' => 'Real session/SQL/proxy/HMAC/SIF/private bytes; not rendered invoice PDF, browser UI, hosting or production; pins are temporary test fixtures.'],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
exit($failed !== 0 || $infrastructureError !== null || $passed === 0 ? 1 : 0);
