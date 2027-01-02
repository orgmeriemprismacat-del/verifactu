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
            if (!preg_match('/ORDER BY ID(?: ASC)? LIMIT 2001\b/',$query))
                throw new RuntimeException('Unbounded access query');
            return new DeniedRetryStmt('members', $this->members);
        }
        if (str_contains($query,'FROM respGrups WHERE IDPAG=? LIMIT 2')) return new DeniedRetryStmt('contact', [['NOM'=>'Responsable','DNI'=>'00000000T','CORREU'=>'contact@example.org']]);
        if (str_contains($query, 'FROM params')) {
            if (!preg_match('/DATAI\s*<=\s*CURRENT_TIMESTAMP/',$query)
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
        if (str_contains($query,'FROM payment_access_audit')) return new DeniedRetryStmt('audit', []);
        if (str_contains($query, 'FROM payment_access_contact')) return new DeniedRetryStmt('contact', []);
        if (stripos($query, 'information_schema.TABLES')!==false) return new DeniedRetryStmt('count', []);
        if (str_contains($query,'FROM usoc_lifecycle_execution') || str_contains($query, 'FROM payment_link_source_block')) return new DeniedRetryStmt('no', []);
        throw new RuntimeException('Unexpected SIF mutation/source');
    }
}
final class DeniedRetryStmt extends PDOStatement
{
    public function __construct(private string $kind, private array $data) {}
    public function execute(?array $params = null): bool
    {
        if (!in_array($this->kind,['key','count'],true) && ($params === null || $params === [])) throw new RuntimeException('Unbound read');
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->data[0]??false;}
    public function closeCursor():bool{return true;}
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $mode===PDO::FETCH_COLUMN?array_column($this->data,'VALOR'):$this->data;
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
      'INSC CURS'=>'1','NOM'=>'Prova','DNI'=>'00000000T','CORREU'=>'contact@example.org','A_PAGAR' => '45.00', 'PAGAMENT' => '0.00',
      'TIPUS_DESC' => '0', 'VALID_DESC' => '1'],
    ['ID' => '112', 'IDPAG' => '123', 'TIPUS_INSC' => 'P',
      'INSC CURS'=>'1','NOM'=>'Prova','DNI'=>'00000000T','CORREU'=>'contact@example.org','A_PAGAR' => '45.00', 'PAGAMENT' => '0.00',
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
$assert(str_starts_with($packUrl, 'https://pay-dev.prisma.cat/pagaments/#gt1.'),
    'PACK creates the transitional GT1 bearer on the correct PAY path');
$encoded = substr($packUrl, strlen('https://pay-dev.prisma.cat/pagaments/#'));
$assert(\GroupedPaymentAccessToken::decodeTransitional($encoded, 'web_dev',$web->key)['idpag'] === 123,
    'PACK mail bearer decodes to the original IDPAG using current checkout codec');
$assert($issuer->issue($sif, $web, $bank, $pack, $uuid) === $packUrl,
    'pre/post SMTP claim generates exactly the same random bearer in one worker');
$web->members = [
    ['ID' => '111', 'IDPAG' => '123', 'TIPUS_INSC' => 'G','INSC CURS'=>'1',
      'A_PAGAR' => '90.00', 'PAGAMENT' => '0.00',
      'TIPUS_DESC' => '0', 'VALID_DESC' => '1'],
    ['ID' => '112', 'IDPAG' => '123', 'TIPUS_INSC' => 'G','INSC CURS'=>'1',
      'A_PAGAR' => '90.00', 'PAGAMENT' => '0.00',
      'TIPUS_DESC' => '0', 'VALID_DESC' => '1'],
];
$bank['SOURCE_TYPE'] = 'GRUP';
$bank['SOURCE_ID'] = 'IDPAG:123|PAID_BEFORE:0';
$groupUrl = $issuer->issue($sif, $web, $bank, $pack, $uuid);
$assert(str_starts_with($groupUrl, 'https://pay-dev.prisma.cat/pagaments/#gt1.')
    && \GroupedPaymentAccessToken::decodeTransitional(
        substr($groupUrl, strlen('https://pay-dev.prisma.cat/pagaments/#')), 'web_dev',$web->key
    )['idpag'] === 123, 'GRUP uses the same current codec without exposing participant identities');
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
    'CURS returns the transitional browser route');
$fragment = rawurldecode(substr($courseUrl, strlen('https://pay-dev.prisma.cat/pagament/#')));
$assert(\CourseCheckoutToken::verifyTransitional($fragment, 'web_dev', $web->key) === 123,
    'COURSE URL can be opened by current PAY decoder and recovers exact IDPAG');
$web->members[0]['PAGAMENT'] = '90.00';
try {
    $issuer->issue($sif, $web, $bank, $course, $uuid);
    throw new RuntimeException('Paid enrollment accepted into denied email');
} catch (\Prisma\Sif\Exception\SifException) {
    $assert(true, 'settled or zero-balance enrollment cannot receive a retry URL');
}
echo "UC058 rejected-payment retry link: {$checks}/7 checks PASS, fake PDO and real codecs\n";
