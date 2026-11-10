<?php

declare(strict_types=1);

/** CURS frozen billing recipient: fake PDO, no DB, SMTP or network. */
namespace Prisma\Sif\Repository {
    final class InvoiceDocumentSnapshotRepository {
        public static array $snapshot = [];
        public function loadFrozen(\PDO $db, string $uuid): array {
            return self::$snapshot;
        }
    }
}
namespace {
    require dirname(__DIR__) . '/src/autoload.php';

    use Prisma\Sif\Service\CourseFiscalCheckoutContactGuard;
    use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository as Snap;
    use Prisma\Sif\Exception\SifException;

    final class FiscalContactFakeDb extends PDO {
        public array $rows = [];
        public bool $inTx = false;
        public int $mode = PDO::ERRMODE_EXCEPTION;
        public int $reads = 0;
        public function __construct() {}
        public function inTransaction(): bool { return $this->inTx; }
        public function getAttribute(int $name): mixed {
            return $name === PDO::ATTR_ERRMODE ? $this->mode : null;
        }
        public function prepare(string $sql, array $options = []): PDOStatement|false {
            if (!str_starts_with(ltrim($sql), 'SELECT IDPAG, SOURCE_ID, SNAPSHOT_JSON FROM redsys_payment_intent')
                || !str_contains($sql, "SOURCE_TYPE = 'CURS'")
                || str_contains($sql, 'FOR UPDATE')) {
                throw new RuntimeException('Unexpected or mutating PDO query');
            }
            ++$this->reads;
            return new FiscalContactFakeStmt($this);
        }
    }
    final class FiscalContactFakeStmt extends PDOStatement {
        public function __construct(private FiscalContactFakeDb $db) {}
        public function execute(?array $params = null): bool {
            if ($params !== ['123456789012','123456789012']) {
                throw new RuntimeException('Unbound DS_ORDER');
            }
            return true;
        }
        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
            if ($mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Unexpected fetch mode');
            return $this->db->rows;
        }
        public function errorCode(): ?string { return '00000'; }
    }
    $email = 'company-fiscal@example.test';
    $uuid = '11111111-2222-4333-8444-555555555555';
    $billing = ['name'=>'Empresa S.A.','nif'=>'B12345678','email'=>$email];
    $confirmed = [
        'confirmed_billing'=>$billing, 'billing_confirmed_at'=>'2026-11-10 07:30:00',
        'inscription'=>['ID'=>125319], 'payment'=>['idpag'=>2000022],
    ];
    $db = new FiscalContactFakeDb();
    $db->rows = [['IDPAG'=>2000022, 'SOURCE_ID'=>125319, 'SNAPSHOT_JSON'=>json_encode($confirmed, JSON_THROW_ON_ERROR)]];
    Snap::$snapshot = ['payload'=>['billing'=>$billing]];
    $guard = new CourseFiscalCheckoutContactGuard();
    $pass = 0;
    $accept = static function (string $label) use (&$pass): void {
        ++$pass; echo "PASS " . $label . "\n";
    };
    $reject = static function (callable $call, string $label) use ($accept): void {
        try { $call(); }
        catch (SifException $e) { if ($e->getCode() >= 400) { $accept($label); return; } }
        throw new RuntimeException("Expected fiscal contact refusal: " . $label);
    };
    $guard->assertConfirmed($db,'123456789012',$uuid,$email);
    $accept('company fiscal email confirmed independently of student email');
    $reject(static fn () => $guard->assertConfirmed($db,'123456789012',$uuid,'other@example.test'),
        'arbitrary redirect denied');
    Snap::$snapshot['payload']['billing']['nif'] = 'B00000000';
    $reject(static fn () => $guard->assertConfirmed($db,'123456789012',$uuid,$email),
        'fiscal NIF mismatch denied');
    Snap::$snapshot['payload']['billing'] = $billing;
    $db->rows = [['IDPAG'=>2000022, 'SOURCE_ID'=>125319, 'SNAPSHOT_JSON'=>json_encode(['confirmed_billing'=>$billing], JSON_THROW_ON_ERROR)]];
    $reject(static fn () => $guard->assertConfirmed($db,'123456789012',$uuid,$email),
        'missing checkout confirmation denied');
    $db->rows = [['IDPAG'=>2000022, 'SOURCE_ID'=>125319, 'SNAPSHOT_JSON'=>json_encode($confirmed, JSON_THROW_ON_ERROR)]];
    $db->rows = [['IDPAG'=>2000022, 'SOURCE_ID'=>125318, 'SNAPSHOT_JSON'=>json_encode($confirmed, JSON_THROW_ON_ERROR)]];
    $reject(static fn () => $guard->assertConfirmed($db,'123456789012',$uuid,$email),
        'other enrollment cannot receive fiscal invoice');
    $db->rows = [['IDPAG'=>2000022, 'SOURCE_ID'=>125319, 'SNAPSHOT_JSON'=>json_encode($confirmed, JSON_THROW_ON_ERROR)]];
    $db->inTx = true;
    $reject(static fn () => $guard->assertConfirmed($db,'123456789012',$uuid,$email),
        'transaction boundary denied');
    $db->inTx = false;
    $db->mode = PDO::ERRMODE_SILENT;
    $reject(static fn () => $guard->assertConfirmed($db,'123456789012',$uuid,$email),
        'silent PDO denied');
    $db->mode = PDO::ERRMODE_EXCEPTION;
    $db->rows = [];
    $reject(static fn () => $guard->assertConfirmed($db,'123456789012',$uuid,$email),
        'missing intent denied');
    echo "UC-049 signed original fiscal contact: {$pass}/8 checks PASS (synthetic)\n";
}
