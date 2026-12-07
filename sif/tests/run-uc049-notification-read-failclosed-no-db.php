<?php

declare(strict_types=1);

/** UC049 fail-closed canonical notification source SELECT; fake PDO only. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\NotificationMailComposer;

final class Uc049MailLookupDb extends PDO
{
    public bool $prepareOk = true;
    public bool $executeOk = true;
    public string $sqlState = '00000';
    public mixed $row = ['BILLING_EMAIL' => 'fiscal@example.test'];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($query !== 'SELECT BILLING_EMAIL FROM factura WHERE UUID_FACTURA = ?') {
            throw new RuntimeException('Unexpected SQL');
        }
        return $this->prepareOk ? new Uc049MailLookupStmt($this) : false;
    }
}
final class Uc049MailLookupStmt extends PDOStatement
{
    public function __construct(private Uc049MailLookupDb $db) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== ['11111111-2222-4333-8444-555555555555']) {
            throw new RuntimeException('Unexpected SQL parameters');
        }
        return $this->db->executeOk;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Expected associative fetch');
        return $this->db->row;
    }
    public function errorCode(): ?string { return $this->db->sqlState; }
}
$db = new Uc049MailLookupDb();
$composer = new NotificationMailComposer();
$method = new ReflectionMethod($composer, 'find');
$read = static fn() => $method->invoke(
    $composer, $db, 'SELECT BILLING_EMAIL FROM factura WHERE UUID_FACTURA = ?',
    ['11111111-2222-4333-8444-555555555555']
);
$pass=0;$fail=0;
$check = static function (bool $ok, string $title) use (&$pass,&$fail): void {
    if ($ok) { ++$pass; echo "PASS $title\n"; }
    else { ++$fail; fwrite(STDERR,"FAIL $title\n"); }
};
$deny=static function (callable $fn,string $title) use ($check):void {
    try { $fn(); $check(false,$title); }
    catch (Throwable) { $check(true,$title); }
};
$check(($read()['BILLING_EMAIL'] ?? null) === 'fiscal@example.test', 'SELECT returns authorized row');
$db->row=false;$db->sqlState='02000';
$check($read()===null, 'legitimate no data returns null');
$db->sqlState='HY000';$deny($read,'failed fetch cannot be NOT_FOUND');
$db->row=['BILLING_EMAIL'=>'fiscal@example.test'];
$db->sqlState='00000';$db->executeOk=false;
$deny($read,'silent execute failure is fatal');
$db->executeOk=true;$db->prepareOk=false;
$deny($read,'silent prepare failure is fatal');
$db->prepareOk=true;$db->row='malformed';
$deny($read,'unexpected row type is fatal');
echo "UC049 notification SQL read: $pass PASS / $fail FAIL (fake PDO)\n";
exit($fail===0?0:1);
