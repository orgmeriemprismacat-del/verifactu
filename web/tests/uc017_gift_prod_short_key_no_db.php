<?php
declare(strict_types=1);
// No database connection, network, SMTP, bank attempt or real secrets.
$root = dirname(__DIR__, 2);
require_once $root.'/web/app/GiftLegacyLinkToken.php';
require_once $root.'/sif/src/Exception/SifException.php';
require_once $root.'/sif/src/Service/RedsysDeniedPaymentRetryLink.php';
use Prisma\Sif\Service\RedsysDeniedPaymentRetryLink;
function checkProdGift(bool $ok, string $label): void {
    if (!$ok) throw new LogicException($label);
}
function rejectProdGift(Closure $operation): void {
    try { $operation(); } catch (RuntimeException) { return; }
    throw new LogicException('Expected refusal');
}
$flags = ['SIF_AEAT_ENABLED', 'SIF_FISCAL_QR_ENABLED',
    'SIF_PAYMENT_ACCESS_OTP_ENABLED', 'SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED',
    'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED', 'SIF_PAYMENT_LINK_REVOCATION_ENABLED',
    'SIF_REDSYS_GIFT_CUTOVER_ENABLED', 'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'];
putenv('SIF_ENV=production');
foreach ($flags as $flag) putenv($flag.'=1');
foreach (['x', 'abcde', 'sample', str_repeat('a',15), str_repeat('a',16), str_repeat('b',32)] as $fixture) {
    foreach (['payment', 'confirmation'] as $purpose) {
        $token = GiftLegacyLinkToken::issue('123456', $fixture, $purpose, 'gestio');
        checkProdGift(str_starts_with($token, 'v2.'), 'v2 only');
        checkProdGift(GiftLegacyLinkToken::verify($token, $fixture, $purpose, 'gestio') === '123456', 'PROD short or usual key');
        checkProdGift(GiftLegacyLinkToken::verify($token, $fixture, $purpose, 'web') === '123456', 'stable PROD schema alias');
        rejectProdGift(fn()=>GiftLegacyLinkToken::verify($token, $fixture.'!', $purpose, 'gestio'));
        rejectProdGift(fn()=>GiftLegacyLinkToken::verify($token, $fixture, $purpose === 'payment' ? 'confirmation' : 'payment', 'gestio'));
        if (strlen($fixture) < 16) {
            rejectProdGift(fn()=>GiftLegacyLinkToken::verify($token, $fixture, $purpose, 'web_dev'));
            rejectProdGift(fn()=>GiftLegacyLinkToken::issue('123456', $fixture, $purpose, 'web_pre'));
            rejectProdGift(fn()=>GiftLegacyLinkToken::issue('123456', $fixture, $purpose));
            rejectProdGift(fn()=>GiftLegacyLinkToken::verify('legacy', $fixture, $purpose, 'gestio'));
        }
    }
}
foreach (['', ' ', str_repeat(' ',32)] as $blank) {
    rejectProdGift(fn()=>GiftLegacyLinkToken::issue('123456', $blank, 'payment', 'gestio'));
}
rejectProdGift(fn()=>GiftLegacyLinkToken::issue('123456', 'sample', 'other', 'gestio'));
// Independently recreate an existing authenticated v2 long-key envelope.
$iv = str_repeat("\x04",12);
$tag = '';
$long = str_repeat('L',32);
$encrypted = openssl_encrypt('876543','aes-256-gcm',hash('sha256',$long,true),
    OPENSSL_RAW_DATA,$iv,$tag,'UC017|GIFT_LINK|payment|v2',16);
$previous = 'v2.'.rtrim(strtr(base64_encode($iv.$tag.$encrypted),'+/','-_'),'=');
checkProdGift(GiftLegacyLinkToken::verify($previous,$long,'payment','gestio') === '876543','previous PROD long key preserved');
// Test the actual worker read using fakes: no PDO driver or connection.
class GiftKeyStatementFixture extends PDOStatement {
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return $params === ['keyEncriptar']; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function errorCode(): ?string { return '00000'; }
}
class GiftKeyConnectionFixture extends PDO {
    public function __construct(private array $rows) {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return new GiftKeyStatementFixture($this->rows);
    }
}
$read = new ReflectionMethod(RedsysDeniedPaymentRetryLink::class, 'paymentKey');
$retry = new RedsysDeniedPaymentRetryLink();
foreach (['x','abcde','sample',str_repeat('z',32)] as $key) {
    checkProdGift($read->invoke($retry,new GiftKeyConnectionFixture([['VALOR'=>$key]])) === $key,'PROD retry uses same exact value');
}
foreach ([[], [['VALOR'=>'']], [['VALOR'=>' ']], [['VALOR'=>'x'],['VALOR'=>'y']], [['VALOR'=>str_repeat('z',513)]]] as $rows) {
    rejectProdGift(fn()=>$read->invoke($retry,new GiftKeyConnectionFixture($rows)));
}
putenv('SIF_ENV=preproduction');
rejectProdGift(fn()=>GiftLegacyLinkToken::issue('123456','sample','payment','web_pre'));
rejectProdGift(fn()=>$read->invoke($retry,new GiftKeyConnectionFixture([['VALOR'=>'x']])));
putenv('SIF_ENV=development');
foreach ($flags as $flag) putenv($flag.'=0');
$devKey='sample'; // previous scoped derivation fixture
$tag='';
$oldDevDerived=hash_hkdf('sha256',$devKey,32,'prisma:development:web_dev:UC017:gift-link:v2');
$encrypted=openssl_encrypt('123456','aes-256-gcm',hash('sha256',$oldDevDerived,true),OPENSSL_RAW_DATA,
    $iv,$tag,'UC017|GIFT_LINK|payment|v2',16);
$oldDevToken='v2.'.rtrim(strtr(base64_encode($iv.$tag.$encrypted),'+/','-_'),'=');
checkProdGift(GiftLegacyLinkToken::verify($oldDevToken,$devKey,'payment','web_dev')==='123456','DEV historical v2 unchanged');
rejectProdGift(fn()=>GiftLegacyLinkToken::verify($oldDevToken,$devKey,'payment','gestio'));
checkProdGift(file_get_contents($root.'/web/app/GiftLegacyLinkToken.php') === file_get_contents($root.'/sif/private/checkout-release/GiftLegacyLinkToken.php'),'WEB and PAY byte parity');
$manifest=json_decode(file_get_contents($root.'/sif/private/checkout-release/release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
$hashes=array_column($manifest['files'],'sha256','path');
checkProdGift(hash_file('sha256',$root.'/sif/private/checkout-release/GiftLegacyLinkToken.php') === $hashes['GiftLegacyLinkToken.php'],'PAY manifest');
echo "UC017 production short key authenticated v2, retry reader, existing tokens, environment and manifest PASS\n";
