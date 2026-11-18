<?php

declare(strict_types=1);

/**
 * Real codec round-trips with read-only fake PDO, no live MySQL/SMTP/HTTP.
 * The bank evidence preflight happens in the actual composer before issue().
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\RedsysDeniedPaymentRetryLink;

final class DeniedRetryWebDb extends PDO
{
    public string $key = 'abcdefghijklmnopqrstuvwxzy123456';
    public array $members = [];
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if (trim($query) !== 'SELECT DATABASE()') throw new RuntimeException('Unexpected query');
        return new DeniedRetryStmt('db', []);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM inscripcions')) {
            if (!str_contains($query, 'ORDER BY ID LIMIT 2001'))
                throw new RuntimeException('Unbounded access query');
            return new DeniedRetryStmt('members', $this->members);
        }
        if (str_contains($query, 'FROM params')) {
            if (!str_contains($query, 'DATAI <= CURRENT_TIMESTAMP')
                || !str_contains($query, 'LIMIT 2')) throw new RuntimeException('Unbounded key query');
            return new DeniedRetryStmt('key', [['VALOR' => $this->key]]);
        }
        throw new RuntimeException('Unexpected WEB query');
    }
}
final class DeniedRetrySifDb extends PDO
{
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if (trim($query) !== 'SELECT DATABASE()') throw new RuntimeException('Unexpected SIF DB query');
        return new DeniedRetryStmt('sifdb', []);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'information_schema.TABLES')) return new DeniedRetryStmt('count', []);
        if (str_contains($query, 'FROM payment_link_source_block')) return new DeniedRetryStmt('no', []);
        throw new RuntimeException('Unexpected SIF mutation/source');
    }
}
final class DeniedRetryStmt extends PDOStatement
{
    public function __construct(private string $kind, private array $data) {}
    public function execute(?array $params = null): bool
    {
        if ($params === null || $params === []) throw new RuntimeException('Unbound read');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->data;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return match ($this->kind) {
            'db' => 'web_dev',
            'sifdb' => 'sif_dev',
            'count' => 0,
            default => false,
        };
    }
    public function errorCode(): ?string { return '00000'; }
}
putenv('SIF_ENV=development');
putenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=604800');
putenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=1');
$sif = new DeniedRetrySifDb();
$web = new DeniedRetryWebDb();
$issuer = new RedsysDeniedPaymentRetryLink();
$uuid = '11111111-2222-4333-8444-555555555555';
$order = '123456789012';
$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
    echo 'PASS ' . $label . PHP_EOL;
};
$web->members = [
    ['ID' => '111', 'IDPAG' => '123', 'TIPUS_INSC' => 'P',
      'A_PAGAR' => '45.00', 'PAGAMENT' => '0.00',
      'TIPUS_DESC' => '0', 'VALID_DESC' => '1'],
    ['ID' => '112', 'IDPAG' => '123', 'TIPUS_INSC' => 'P',
      'A_PAGAR' => '45.00', 'PAGAMENT' => '0.00',
      'TIPUS_DESC' => '0', 'VALID_DESC' => '1'],
];
$pack = [
    'payment' => ['idpag' => 123],
    'items' => [
        ['inscription' => ['ID' => 111]],
        ['inscription' => ['ID' => 112]],
    ],
];
$bank = [
    'SOURCE_TYPE' => 'PACK',
    'SOURCE_ID' => '4',
    'IDPAG' => 123,
    'DS_ORDER' => $order,
];
$packUrl = $issuer->issue($sif, $web, $bank, $pack, $uuid);
$assert(str_starts_with($packUrl, 'https://pay-dev.prisma.cat/pagaments/#gp2.'),
    'PACK creates the current GP2 bearer on the correct PAY path');
$encoded = substr($packUrl, strlen('https://pay-dev.prisma.cat/pagaments/#'));
$assert(\GroupedPaymentAccessToken::decode($encoded, $web->key) === 123,
    'PACK mail bearer decodes to the original IDPAG using current checkout codec');
$assert($issuer->issue($sif, $web, $bank, $pack, $uuid) === $packUrl,
    'pre/post SMTP claim generates exactly the same random bearer in one worker');
$web->members = [
    ['ID' => '111', 'IDPAG' => '123', 'TIPUS_INSC' => 'G',
      'A_PAGAR' => '90.00', 'PAGAMENT' => '0.00',
      'TIPUS_DESC' => '0', 'VALID_DESC' => '1'],
    ['ID' => '112', 'IDPAG' => '123', 'TIPUS_INSC' => 'G',
      'A_PAGAR' => '90.00', 'PAGAMENT' => '0.00',
      'TIPUS_DESC' => '0', 'VALID_DESC' => '1'],
];
$bank['SOURCE_TYPE'] = 'GRUP';
$bank['SOURCE_ID'] = 'IDPAG:123|PAID_BEFORE:0';
$groupUrl = $issuer->issue($sif, $web, $bank, $pack, $uuid);
$assert(str_starts_with($groupUrl, 'https://pay-dev.prisma.cat/pagaments/#gp2.')
    && \GroupedPaymentAccessToken::decode(
        substr($groupUrl, strlen('https://pay-dev.prisma.cat/pagaments/#')), $web->key
    ) === 123, 'GRUP uses the same current codec without exposing participant identities');
// Current checkout only issues GP2 with a strong key and explicit cutover.
$web->key = 'abc123';
try {
    $issuer->issue($sif, $web, $bank, $pack, $uuid);
    throw new RuntimeException('Unsafe GP2 short key accepted');
} catch (\Prisma\Sif\Exception\SifException) {
    $assert(true, 'enabled GP2 cutover still rejects the weak legacy key');
}

// Historical PACK/GRUP checkout emits a V1 AES/HMAC IDPAG invitation while
// GP2 cutover is OFF. Denial emails must follow the same scheme; they must
// not require 32-byte keyEncriptar merely to notify a bank refusal.
putenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=0');
$groupV1 = $issuer->issue($sif, $web, $bank, $pack, $uuid);
require_once dirname(__DIR__) . '/private/checkout-release/inc/LegacyPaymentToken.php';
$groupV1Code = rawurldecode(substr($groupV1, strlen('https://pay-dev.prisma.cat/pagaments/#')));
$assert(str_starts_with($groupV1, 'https://pay-dev.prisma.cat/pagaments/#')
    && !str_contains($groupV1, '#gp2.')
    && \LegacyPaymentToken::decode($groupV1Code, $web->key) === 123,
    'GRUP denied-mail V1 link round-trips with existing six-byte WEB key');
$assert($issuer->issue($sif, $web, $bank, $pack, $uuid) === $groupV1,
    'buyer and resguard share one stable V1 link within the cron batch');
$web->members[0]['TIPUS_INSC'] = 'P';
$web->members[1]['TIPUS_INSC'] = 'P';
$bank['SOURCE_TYPE'] = 'PACK';
$bank['SOURCE_ID'] = '4';
$packV1 = $issuer->issue($sif, $web, $bank, $pack, $uuid);
$packV1Code = rawurldecode(substr($packV1, strlen('https://pay-dev.prisma.cat/pagaments/#')));
$assert(str_starts_with($packV1, 'https://pay-dev.prisma.cat/pagaments/#')
    && !str_contains($packV1, '#gp2.')
    && \LegacyPaymentToken::decode($packV1Code, $web->key) === 123,
    'PACK denied-mail V1 link round-trips with existing six-byte WEB key');
$web->key = 'abcdefghijklmnopqrstuvwxzy123456';
$web->members = [
    ['ID' => '111', 'IDPAG' => '123', 'TIPUS_INSC' => 'I',
      'A_PAGAR' => '90.00', 'PAGAMENT' => '0.00',
      'TIPUS_DESC' => '0', 'VALID_DESC' => '1'],
];
$course = ['payment' => ['idpag' => 123], 'inscription' => ['ID' => 111]];
$bank['SOURCE_TYPE'] = 'CURS';
$bank['SOURCE_ID'] = '111';
$courseUrl = $issuer->issue($sif, $web, $bank, $course, $uuid);
$assert(str_starts_with($courseUrl, 'https://pay-dev.prisma.cat/pagament/#'),
    'CURS returns correct legacy browser route using existing encryption');
$legacy = dirname(__DIR__) . '/private/checkout-release/inc/LegacyPaymentToken.php';
require_once $legacy;
$fragment = rawurldecode(substr($courseUrl, strlen('https://pay-dev.prisma.cat/pagament/#')));
$assert(\LegacyPaymentToken::decode($fragment, $web->key) === 123,
    'COURSE URL can be opened by current PAY decoder and recovers exact IDPAG');
// Legacy CURS decoder and CoursePaymentContinuationLink already allow
// existing short WEB keys. The negative-mail URL must use the SAME key,
// rather than rejecting a valid checkout with an artificial >=8-byte gate.
$web->key = 'abc123';
$legacyCourseUrl = $issuer->issue($sif, $web, $bank, $course, $uuid);
$legacyCourseToken = rawurldecode(substr(
    $legacyCourseUrl, strlen('https://pay-dev.prisma.cat/pagament/#')
));
$assert(\LegacyPaymentToken::decode($legacyCourseToken, $web->key) === 123,
    'CURS denied-mail URL accepts a legacy six-byte WEB key');
$web->key = '   ';
try {
    $issuer->issue($sif, $web, $bank, $course, $uuid);
    throw new RuntimeException('Blank WEB key accepted');
} catch (\Prisma\Sif\Exception\SifException) {
    $assert(true, 'blank WEB key remains forbidden');
}
$web->key = 'abcdefghijklmnopqrstuvwxzy123456';
$web->members[0]['PAGAMENT'] = '90.00';
try {
    $issuer->issue($sif, $web, $bank, $course, $uuid);
    throw new RuntimeException('Paid enrollment accepted into denied email');
} catch (\Prisma\Sif\Exception\SifException) {
    $assert(true, 'settled or zero-balance enrollment cannot receive a retry URL');
}
echo "UC058 rejected-payment retry link: {$checks}/13 checks PASS, fake PDO and real codecs\n";
