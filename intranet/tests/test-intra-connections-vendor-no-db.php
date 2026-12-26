<?php
declare(strict_types=1);
// No database, no SMTP, no Google HTTP. Exercise denied settings and actual private loader.
$source = dirname(__DIR__) . '/app';
require $source . '/IntranetMysqliConnection.php';
$count = 0;
function deny(callable $fn, string $expected): void {
    global $count;
    try { $fn(); } catch (RuntimeException $error) {
        if ($error->getMessage() !== $expected || $error->getCode() !== 503) throw $error;
        ++$count;
        return;
    }
    throw new RuntimeException('Unexpected success: ' . $expected);
}
foreach ([
    ['p:localhost','user','secret','db',3306,'utf8mb4'],
    ['localhost','user','','db',3306,'utf8mb4'],
    ['localhost','user','secret','db',0,'utf8mb4'],
    ['localhost','user','secret','db',3306,'invalid'],
    ["local\nHost",'user','secret','db',3306,'utf8mb4'],
] as $args) deny(fn() => IntranetMysqliConnection::open(...$args), 'INTRA_MYSQL_CONFIGURATION_INVALID');
$root = sys_get_temp_dir() . '/intra-vendor-' . bin2hex(random_bytes(6));
mkdir($root . '/app', 0700, true);
mkdir($root . '/private/vendor', 0700, true);
mkdir($root . '/private/config', 0700, true);
mkdir($root . '/private/auth', 0700, true);
mkdir($root . '/public', 0700, true);
foreach (['IntranetPrivateDependencies.php','IntranetPrivateFilePaths.php'] as $name) copy($source.'/'.$name,$root.'/app/'.$name);
require $root.'/app/IntranetPrivateDependencies.php';
try {
    deny(fn() => IntranetPrivateDependencies::newMailer(), 'INTRA_PHPMAILER_UNAVAILABLE');
    file_put_contents($root.'/public/autoload.php','<?php throw new Exception("PUBLIC_LOADER_EXECUTED");');
    if (!symlink($root.'/public/autoload.php',$root.'/private/vendor/autoload.php')) throw new RuntimeException('symlink fixture');
    deny(fn() => IntranetPrivateDependencies::newMailer(), 'INTRA_PHPMAILER_UNAVAILABLE');
    unlink($root.'/private/vendor/autoload.php');
    file_put_contents($root.'/private/vendor/PHPMailerAutoload.php','<?php class PHPMailer {}');
    if (get_class(IntranetPrivateDependencies::newMailer()) !== 'PHPMailer') throw new RuntimeException('legacy loader');
    ++$count;
    file_put_contents($root.'/private/vendor/autoload.php','<?php namespace PHPMailer\\PHPMailer; class PHPMailer {}');
    if (get_class(IntranetPrivateDependencies::newMailer()) !== 'PHPMailer\\PHPMailer\\PHPMailer') throw new RuntimeException('composer loader');
    ++$count;
    deny(fn() => IntranetPrivateDependencies::googleCalendarClient('meriem'), 'INTRA_GOOGLE_CLIENT_UNAVAILABLE');
    mkdir($root.'/private/vendor/google-api-php-client/vendor',0700,true);
    file_put_contents($root.'/private/vendor/google-api-php-client/vendor/autoload.php', <<<'PHP'
<?php
class Google_Client {
    public array $token = [];
    public function setApplicationName($name) {}
    public function setScopes($scope) { if ($scope !== 'https://www.googleapis.com/auth/calendar.readonly') throw new Exception('scope'); }
    public function setAuthConfig($path) {}
    public function setAccessToken($token) { $this->token=$token; }
    public function isAccessTokenExpired() { return $this->token['access_token'] === 'expired-fixture'; }
    public function getRefreshToken() { return $this->token['refresh_token'] ?? null; }
    public function fetchAccessTokenWithRefreshToken($refresh) {
        if ($refresh !== 'refresh-fixture') throw new Exception('refresh');
        return ['access_token'=>'updated-fixture'];
    }
}
class Google_Service_Calendar { public function __construct(public Google_Client $client) {} }
PHP
    );
    file_put_contents($root.'/private/config/google-client.json','{}');
    deny(fn() => IntranetPrivateDependencies::googleCalendarClient('meriem'), 'INTRA_GOOGLE_TOKEN_MISSING');
    $tokenFile=$root.'/private/auth/token-meriem.json';
    file_put_contents($tokenFile, json_encode(['access_token'=>'expired-fixture','refresh_token'=>'refresh-fixture']));
    $client=IntranetPrivateDependencies::googleCalendarClient('meriem');
    $calendar=IntranetPrivateDependencies::newGoogleCalendar($client);
    if ($calendar->client->token !== ['access_token'=>'updated-fixture','refresh_token'=>'refresh-fixture']
        || json_decode(file_get_contents($tokenFile),true) !== $client->token) throw new RuntimeException('Refresh token used as access token');
    ++$count;
    // Test private INI connection groups without opening any database.
    copy($source.'/IntranetRuntimeEnvironment.php',$root.'/app/IntranetRuntimeEnvironment.php');
    require $root.'/app/IntranetRuntimeEnvironment.php';
    putenv('SIF_ENV=development');
    putenv('SIF_LEGACY_DB_DSN=mysql:host=runtime.example.invalid;dbname=web_dev');
    putenv('SIF_LEGACY_DB_USER'); putenv('SIF_LEGACY_DB_PASSWORD');
    putenv('INTRA_MANUAL_ENTITY_WRITE_DSN'); putenv('INTRA_MANUAL_ENTITY_WRITE_USER'); putenv('INTRA_MANUAL_ENTITY_WRITE_PASSWORD');
    $ini=$root.'/private/config/runtime.ini';
    file_put_contents($ini, "SIF_ENV=development\nSIF_LEGACY_DB_DSN=\"mysql:host=ini.example.invalid;dbname=web_dev\"\nSIF_LEGACY_DB_USER=ini_reader\nSIF_LEGACY_DB_PASSWORD=fixture_secret\nINTRA_MANUAL_ENTITY_WRITE_DSN=\"mysql:host=ini.example.invalid;dbname=intra_dev\"\nINTRA_MANUAL_ENTITY_WRITE_USER=ini_writer\nINTRA_MANUAL_ENTITY_WRITE_PASSWORD=fixture_writer_secret\n");
    putenv('INTRA_RUNTIME_SECRETS_FILE='.$ini);
    if (!IntranetRuntimeEnvironment::load()) throw new RuntimeException('Runtime not loaded');
    if (getenv('SIF_LEGACY_DB_USER') !== false || getenv('SIF_LEGACY_DB_PASSWORD') !== false) throw new RuntimeException('Mixed reader credentials');
    ++$count;
    if (getenv('INTRA_MANUAL_ENTITY_WRITE_USER') !== 'ini_writer' || getenv('INTRA_MANUAL_ENTITY_WRITE_PASSWORD') !== 'fixture_writer_secret') throw new RuntimeException('Complete writer bundle lost');
    ++$count;
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isLink() || $entry->isFile()) unlink($entry->getPathname());
        else rmdir($entry->getPathname());
    }
    rmdir($root);
}
echo "$count checks OK\n";
