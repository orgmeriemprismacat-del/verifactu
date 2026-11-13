<?php
declare(strict_types=1);

/**
 * Moodle DEV -> WEB DEV authenticated backchannel.
 * Returns only a 90-second random one-time ticket for the same browser state.
 * Does not create a WEB login session, expose NIF or authorize credit spend.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");
if (($_SERVER['REQUEST_METHOD']??null)!=='POST') {
    header('Allow: POST'); http_response_code(405); echo '{"ok":false}'; return;
}
try {
    if (getenv('WEB_UC029_BROWSER_LOGIN_ENABLED')!=='1'
        || getenv('UC029_IDENTITY_WEB_ENABLED')!=='1'
        || getenv('SIF_ENV')!=='development'
        || getenv('WEB_DB_NAME')!=='web_dev'
        || getenv('WEB_CREDIT_BALANCE_MODE')!=='real'
        || ($_SERVER['HTTP_HOST']??null)!=='web-dev.prisma.cat'
        || !in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)) {
        throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
    }
    $secret=getenv('UC029_PORTAL_WEB_HMAC_SECRET');
    $key=getenv('WEB_UC029_TICKET_ENC_SECRET');
    $origin=getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
    if (!is_string($secret)||!is_string($key)||!is_string($origin)) {
        throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
    }
    $length=$_SERVER['CONTENT_LENGTH']??null;
    if (!is_string($length)||!ctype_digit($length)
        || (int)$length<100||(int)$length>1024
        || ($_SERVER['CONTENT_TYPE']??null)!=='application/json') {
        throw new RuntimeException('UC029_BROWSER_DENIED',403);
    }
    $body=file_get_contents('php://input',false,null,0,1025);
    if (!is_string($body)||strlen($body)!==(int)$length) {
        throw new RuntimeException('UC029_BROWSER_DENIED',403);
    }
    require_once (is_file(__DIR__.'/../../app/PrismaWebLayout.php')
        ? __DIR__.'/../../app/PrismaWebLayout.php'
        : __DIR__.'/../PrismaWebLayout.php');
    foreach ([
        'inc/Uc029BrowserCreditProtocol.php',
        'inc/Uc029BrowserCreditTicketStore.php',
        'inc/Uc029CreditIdentityReplay.php',
        'inc/Uc029CreditIdentitySifClient.php',
        'inc/WebDatabaseConfig.php'
    ] as $path) require_once PrismaWebLayout::path($path);

    $signature=$_SERVER['HTTP_X_UC029_BROWSER_SIGNATURE']??'';
    $claim=Uc029BrowserCreditProtocol::verify(
        $body,is_string($signature)?$signature:'',$secret,$origin
    );
    $expectedCourse=getenv('WEB_UC029_DEV_BALANCE_COURSE_CODE');
    if (!is_string($expectedCourse)
        || ($claim['course_code']??null)!==$expectedCourse) {
        throw new RuntimeException('UC029_BROWSER_DENIED',403);
    }
    $dbc=WebDatabaseConfig::read();
    $db=new mysqli($dbc['host'],$dbc['user'],$dbc['password'],$dbc['name'],$dbc['port']);
    if ($db->connect_errno||!$db->set_charset('utf8mb4')) {
        throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
    }
    try {
        $schema=$db->query('SELECT DATABASE()');
        $name=$schema===false?false:$schema->fetch_row();
        if ($schema!==false)$schema->free();
        if (!is_array($name)||($name[0]??null)!=='web_dev') {
            throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
        }
        Uc029CreditIdentityReplay::claimMysql(
            $db,(string)$claim['nonce'],(int)$claim['exp']
        );
        // Revalidation against PRIVATE SIF binding: NEVER trust a Moodle
        // username or email as proof of ownership by itself.
        (new Uc029CreditIdentitySifClient())->assertHolder($claim);
        $ticket=Uc029BrowserCreditTicketStore::issue($db,$claim,$key);
    } finally { $db->close(); }
    echo json_encode(['ok'=>true,'code'=>$ticket],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code((int)$error->getCode()===403 ? 403:503);
    echo '{"ok":false}';
}
