<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ExternalDocumentGrantRepository;

final class Uc080GrantFakePdo extends PDO
{
    public array $row = [];
    public bool $transaction = false;
    public bool $prepareFailure = false;
    public bool $executeFailure = false;
    public int $mode = PDO::ERRMODE_EXCEPTION;
    public array $sql = [];
    public array $parameters = [];
    public int $affected = 1;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transaction; }
    public function getAttribute(int $attribute): mixed
    {
        return $attribute === PDO::ATTR_ERRMODE ? $this->mode : null;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        return $this->prepareFailure ? false : new Uc080GrantFakeStmt($this);
    }
}
final class Uc080GrantFakeStmt extends PDOStatement
{
    public function __construct(private Uc080GrantFakePdo $db) {}
    public function execute(?array $params = null): bool
    {
        $this->db->parameters = $params ?? [];
        return !$this->db->executeFailure;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->db->row ?: false;
    }
    public function rowCount(): int { return $this->db->affected; }
}
$repo = new ExternalDocumentGrantRepository();
$db = new Uc080GrantFakePdo();
$pass = 0;
$check = static function (bool $condition, string $name) use (&$pass): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
    ++$pass;
    echo '[PASS] ' . $name . PHP_EOL;
};
$expect = static function (callable $fn, int $code, string $name) use ($check): void {
    try { $fn(); } catch (SifException $e) {
        $check($e->getCode() === $code, $name);
        return;
    }
    throw new RuntimeException('Expected fail-closed rejection: ' . $name);
};
$token = str_repeat('a', 64);
$db->row = ['UUID_GRANT' => 'synthetic', 'STATUS' => 'ACTIVE'];
$check(($repo->findForDocument($db, $token, 7)['STATUS'] ?? null) === 'ACTIVE',
    'read active grant metadata');
$check($db->parameters === [hash('sha256', $token), 7],
    'queries hashed token and exact document ID, not plaintext bearer');
$db->row = [];
$check($repo->findForDocument($db, $token, 7) === null,
    'unknown opaque token has no grant');
$expect(static fn () => $repo->findForDocument($db, 'bad-token', 7), 403,
    'invalid bearer denied without lookup');
$expect(static fn () => $repo->findForDocument($db, $token, 0), 403,
    'invalid document ID denied');
$db->prepareFailure = true;
$expect(static fn () => $repo->findForDocument($db, $token, 7), 503,
    'SQL prepare=false fails closed');
$db->prepareFailure = false;
$db->executeFailure = true;
$expect(static fn () => $repo->findForDocument($db, $token, 7), 503,
    'SQL execute=false fails closed');
$db->executeFailure = false;
$db->mode = PDO::ERRMODE_SILENT;
$expect(static fn () => $repo->findForDocument($db, $token, 7), 503,
    'silent PDO cannot claim verified grant');
$db->mode = PDO::ERRMODE_EXCEPTION;
$db->transaction = true;
$expect(static fn () => $repo->findForDocument($db, $token, 7), 503,
    'reversible transaction cannot claim durable grant');
$db->transaction = false;
$claimGrant = ['UUID_GRANT'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];
$claimId = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$repo->claimDownload($db, $claimGrant, 'binding-1', $claimId);
$check($db->parameters === [$claimId, $claimGrant['UUID_GRANT'], 'binding-1'],
    'live grant claim locks revocation ordering on exact grant/binding/request');
$db->affected = 0;
$expect(static fn () => $repo->claimDownload($db, $claimGrant, 'binding-1', $claimId), 403,
    'revoke or expiry winning before claim prevents bytes');
$db->affected = 1;
$db->executeFailure = true;
$expect(static fn () => $repo->claimDownload($db, $claimGrant, 'binding-1', $claimId), 503,
    'failed grant CAS write fails closed');
$db->executeFailure = false;
$id = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$check($repo->revoke($db, $id, 'staff-4') === true, 'active grant revoked');
$check($db->parameters === ['staff-4', $id], 'revoke uses stable ID and operator');
$db->affected = 0;
$check($repo->revoke($db, $id, 'staff-4') === false,
    'repeated revocation is not counted as new');
$expect(static fn () => $repo->revoke($db, 'not-uuid', 'staff-4'), 422,
    'malformed grant ID denied');
$expect(static fn () => $repo->revoke($db, $id, "bad\r\nheader"), 422,
    'malformed staff operator rejected');
$db->prepareFailure = true;
$expect(static fn () => $repo->revoke($db, $id, 'staff-4'), 503,
    'revocation SQL prepare=false fails closed');
$db->prepareFailure = false;
$db->transaction = true;
$expect(static fn () => $repo->revoke($db, $id, 'staff-4'), 503,
    'revocation in caller-owned transaction rejected');
echo "UC-080 external grants PDO contract: {$pass} PASS / 0 FAIL (synthetic SQL)\n";
