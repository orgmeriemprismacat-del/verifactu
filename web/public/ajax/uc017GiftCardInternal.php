<?php
declare(strict_types=1);

use Prisma\Sif\Service\WebGiftCardHttpsProtocol as Protocol;
use Prisma\Sif\Service\WebGiftCardReservationCustody as Custody;

ini_set('display_errors','0');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
$fail=static function(int $status):void {
    http_response_code($status); header('Content-Type: application/json');
    echo '{"ok":false}';
};
try {
    // WEB only. Never resolve a flat PAY mirror or arbitrary path.
    $root=dirname(__DIR__,2);
    require_once $root.'/app/PrismaWebLayout.php';
    require_once $root.'/app/WebGiftCardReservationCustody.php';
    require_once $root.'/app/inc/WebGiftCardHttpsProtocol.php';
    if (!Protocol::enabled()) { $fail(404); return; }
    if (($_SERVER['REQUEST_METHOD']??null)!=='POST') { $fail(405); return; }
    if (($_SERVER['REQUEST_URI']??null)!==Protocol::PATH) { $fail(404); return; }
    $length=$_SERVER['CONTENT_LENGTH']??null;
    if (!is_string($length)||!ctype_digit($length)||(int)$length<1||(int)$length>Protocol::MAX_REQUEST) {
        $fail(400); return;
    }
    $input=fopen('php://input','rb');
    if ($input===false) { $fail(400); return; }
    try {$body=stream_get_contents($input,Protocol::MAX_REQUEST+1);} finally {fclose($input);}
    if (!is_string($body)||strlen($body)!==(int)$length) { $fail(400); return; }
    $verified=Protocol::verify($_SERVER,$body);
    $data=$verified['data'];
    $public=realpath($root.'/public'); $private=realpath($root.'/private');
    $storage=rtrim((string)getenv('SIF_GIFT_WEB_CARD_ROOT'),DIRECTORY_SEPARATOR);
    if ($public===false||$private!==$root.'/private'||$storage===''||realpath($storage)!==$storage
        || !str_starts_with($storage,$private.DIRECTORY_SEPARATOR)
        || realpath((string)getenv('SIF_GIFT_WEB_PUBLIC_ROOT'))!==$public) {
        throw new RuntimeException('GIFT_WEB_HTTPS_STORAGE_UNAVAILABLE');
    }
    $custody=new Custody($public);
    Protocol::admitNonce($storage,$verified['nonce'],$verified['timestamp']);
    $result=$custody->readByCardHash($data['gift_id'],$data['card_sha256'],$data['proof']);
    if ($result===null) { $fail(404); return; }
    if ($data['operation']==='metadata') {
        header('Content-Type: application/json');
        echo json_encode($result['proof'],JSON_THROW_ON_ERROR);
        return;
    }
    // A purpose-separated download signature with frozen proof and SIF
    // authority is required. The endpoint never derives authorization from WEB.
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="targeta-regal.pdf"');
    header('Content-Length: '.strlen($result['bytes']));
    echo $result['bytes'];
} catch (Throwable $e) {
    $fail($e->getCode()===403?403:503);
}
