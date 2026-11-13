<?php
declare(strict_types=1);

// Browser callback: only the original WEB session may redeem the opaque code.
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");
try {
    if (($_SERVER['REQUEST_METHOD']??null)!=='GET'
        ||getenv('UC029_IDENTITY_WEB_ENABLED')!=='1') {
        throw new RuntimeException('UC029_BROWSER_DENIED',403);
    }
    $code=$_GET['code']??null;
    $state=$_GET['state']??null;
    if (!is_string($code)||!is_string($state)
        ||preg_match('/^[a-f0-9]{64}$/D',$code)!==1
        ||preg_match('/^[a-f0-9]{64}$/D',$state)!==1
        ||count($_GET)!==2) {
        throw new RuntimeException('UC029_BROWSER_DENIED',403);
    }
    require_once (is_file(__DIR__.'/../../app/PrismaWebLayout.php')
        ? __DIR__.'/../../app/PrismaWebLayout.php'
        : __DIR__.'/../PrismaWebLayout.php');
    foreach ([
        'inc/Uc029BrowserCreditProtocol.php',
        'inc/Uc029BrowserCreditSession.php',
        'inc/Uc029BrowserCreditTicketStore.php',
        'inc/Uc029CreditIdentitySifClient.php',
        'inc/WebDatabaseConfig.php'
    ] as $path) require_once PrismaWebLayout::path($path);

    Uc029BrowserCreditSession::assertPendingState($state);
    $enc=getenv('WEB_UC029_TICKET_ENC_SECRET');
    if (!is_string($enc)) throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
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
        $claim=Uc029BrowserCreditTicketStore::consume($db,$code,$state,$enc);
    } finally { $db->close(); }

    // Revoke a binding between ticket creation and redemption? Fail closed.
    (new Uc029CreditIdentitySifClient())->assertHolder($claim);
    $return=Uc029BrowserCreditSession::complete($state,$claim);
    header('Location: https://web-dev.prisma.cat'.$return,true,303);
} catch (Throwable $error) {
    http_response_code((int)$error->getCode()===403?403:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No s’ha pogut confirmar la identitat. Torna a iniciar la connexió des de la inscripció.';
}
