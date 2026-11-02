<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
require_once PrismaWebLayout::path('inc/Uc116DocumentaryAcceptanceService.php');
require_once PrismaWebLayout::path('inc/Uc116SifDocumentClient.php');
require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); http_response_code(405);echo '{"ok":false,"code":"METHOD_NOT_ALLOWED"}';return;
}
try {
    if (!in_array(getenv('SIF_ENV'),['development','preproduction'],true)
        || getenv('WEB_UC116_ACCEPTANCE_ENABLED')!=='1') {
        throw new RuntimeException('UC116_ACCEPTANCE_DISABLED',503);
    }
    PublicWebMutationAuthorization::assertSameOriginAjax();
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0)>4096) throw new RuntimeException('UC116_REQUEST_TOO_LARGE',422);
    $action=$_POST['action']??null;
    $receipt=$_POST['receipt_token']??null;
    $secret=$_POST['request_token']??null;
    $amount=$_POST['confirmed_amount']??null;
    $request=$_POST['request_id']??null;
    if (!is_string($action)||!is_string($receipt)||!is_string($secret)
        || ($request!==null&&!is_string($request)) || ($amount!==null&&!is_string($amount))) {
        throw new RuntimeException('UC116_ACCEPTANCE_REQUEST_INVALID',422);
    }
    $cfg=WebDatabaseConfig::read();
    $pdo=new PDO('mysql:host='.$cfg['host'].';port='.$cfg['port'].';dbname='.$cfg['name'].';charset=utf8mb4',
        $cfg['user'],$cfg['password'],[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
    // Every acceptance endpoint is WEB-owned and independent of the SIF writer account.
    $client=Uc116SifDocumentClient::fromEnvironment();
    $result=(new Uc116DocumentaryAcceptanceService())->process(
        $pdo,$action,$receipt,$secret,$request,$amount,
        static fn(array $binding):array=>$client->call('acceptance',$binding)
    );
    echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $status=(int)$error->getCode();
    http_response_code(in_array($status,[401,403,405,409,422,503],true)?$status:503);
    echo '{"ok":false,"code":"UC116_ACCEPTANCE_NOT_CONFIRMED"}';
}
