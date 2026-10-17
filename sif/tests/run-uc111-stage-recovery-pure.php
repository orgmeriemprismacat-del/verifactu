<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException
    {
        public static function validation(string $message): self { return new self($message, 422); }
        public static function conflict(string $message): self { return new self($message, 409); }
        public static function unavailable(string $message): self { return new self($message, 503); }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/NovicePromotionStageRecoveryReader.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\NovicePromotionStageRecoveryReader as Reader;

    final class FakeStageStatement extends \PDOStatement
    {
        public array $params = [];
        public function __construct(private array $rows, private bool $executeOk = true) {}
        public function execute(?array $params = null): bool
        {
            $this->params = $params ?? [];
            return $this->executeOk;
        }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            return $this->rows;
        }
    }
    final class FakeStagePDO extends \PDO
    {
        public array $statements = [];
        public array $sql = [];
        public function __construct(private array $plans, private bool $inTx = false) {}
        public function inTransaction(): bool { return $this->inTx; }
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            $this->sql[] = $query;
            $plan = array_shift($this->plans);
            if (!is_array($plan)) throw new \LogicException('Unexpected SQL statement');
            if ($plan['prepareOk'] ?? true) {
                $stmt = new FakeStageStatement($plan['rows'] ?? [], $plan['executeOk'] ?? true);
                $this->statements[] = $stmt;
                return $stmt;
            }
            return false;
        }
    }
    $passes = 0;
    function check(mixed $expected, mixed $actual, string $label): void
    {
        global $passes;
        if ($expected !== $actual) throw new \RuntimeException($label . ' mismatch');
        $passes++;
    }
    function denied(callable $f, int $code): void
    {
        global $passes;
        try { $f(); }
        catch (SifException $e) {
            if ($e->getCode() !== $code) throw $e;
            $passes++;
            return;
        }
        throw new \RuntimeException('Invalid recovery request accepted');
    }
    $valid = [
        'UUID_OPERATION'=>'a981d09c-f820-4f54-93aa-e33a17ab2012',
        'IDEMPOTENCY_KEY'=>'NOVICE|JASOM|INSCRIPCIO:77',
        'OPERATION_TYPE'=>'ENROLLMENT', 'SOURCE_CHANNEL'=>'WEB',
        'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'77','PRODUCT_TYPE'=>'CURS',
        'PRODUCT_CODE'=>'JASOM','CLASSIFICATION'=>'PENDING_VALIDATION',
        'OP_STATUS'=>'PENDING_VALIDATION',
        'UUID_VALIDATION'=>'a981d09c-f820-4f54-93aa-e33a17ab2013',
        'DISCOUNT_TYPE'=>'NOVICE_TEACHER',
        'SUBJECT_PARTY_KEY'=>'person:canonical:77','VALID_STATUS'=>'PENDING',
        'PARTY_KEY'=>'person:canonical:77','PARTY_ROLE'=>'PARTICIPANT',
    ];
    $reader = new Reader();
    $db = new FakeStagePDO([['rows'=>[$valid]]]);
    $result = $reader->lookup($db, 77);
    check(true, $result['found'], 'found');
    check(true, $result['ack_eligible'], 'ack eligible');
    check(false, $result['manual_review'], 'manual review');
    check('PENDING_VALIDATION', $result['operation']['status'], 'stage status');
    check(true, $result['operation']['idempotency_reused'], 'reused marker');
    check($valid['UUID_VALIDATION'], $result['operation']['uuid_validation'], 'validation uuid');
    check(['NOVICE|JASOM|INSCRIPCIO:77'], $db->statements[0]->params, 'bound idempotency');
    check(true, str_contains($db->sql[0], 'LIMIT 2'), 'limit duplicates');
    check(true, !str_contains($db->sql[0], 'NIF_CIF'), 'no personal info returned');
    check(0, count($db->sql) - 1, 'no extra query for found');

    foreach ([1,'1',77,'77',PHP_INT_MAX,(string) PHP_INT_MAX] as $id) {
        check((int)$id, Reader::enrollmentId($id), 'positive id');
    }
    foreach ([null,false,true,0,-1,'0','01',' 1','1 ','1.0','1e2','-1',1.1,[],'999999999999999999999999999999999'] as $invalid) {
        denied(static fn () => Reader::enrollmentId($invalid), 422);
    }
    $db = new FakeStagePDO([['rows'=>[]],['rows'=>[]]]);
    $missing = $reader->lookup($db,77);
    check(['found'=>false,'ack_eligible'=>false,'manual_review'=>true], $missing,'absent is review');
    check(['77'], $db->statements[1]->params, 'origin query binding');
    denied(static fn () => $reader->lookup(new FakeStagePDO([['rows'=>[]],['rows'=>[['UUID_OPERATION'=>'other']]]]),77),409);
    denied(static fn () => $reader->lookup(new FakeStagePDO([['rows'=>[$valid,$valid]]]),77),409);
    foreach (['IDEMPOTENCY_KEY','OPERATION_TYPE','SOURCE_CHANNEL','SOURCE_TYPE','SOURCE_ID',
      'PRODUCT_TYPE','PRODUCT_CODE','CLASSIFICATION','DISCOUNT_TYPE','PARTY_ROLE',
      'PARTY_KEY','SUBJECT_PARTY_KEY','UUID_OPERATION','UUID_VALIDATION'] as $key) {
        $bad=$valid; $bad[$key] = 'INVALID';
        denied(static fn () => $reader->lookup(new FakeStagePDO([['rows'=>[$bad]]]),77),409);
    }
    $bad=$valid; $bad['PARTY_KEY']='other';
    denied(static fn () => $reader->lookup(new FakeStagePDO([['rows'=>[$bad]]]),77),409);
    $bad=$valid; $bad['PARTY_KEY']='';
    denied(static fn () => $reader->lookup(new FakeStagePDO([['rows'=>[$bad]]]),77),409);
    foreach (['VALIDATED','REJECTED'] as $state) {
        $done=$valid; $done['VALID_STATUS']=$state;
        $result=$reader->lookup(new FakeStagePDO([['rows'=>[$done]]]),77);
        check(true,$result['found'],'processed found');
        check(false,$result['ack_eligible'],'processed not ACK');
        check(true,$result['manual_review'],'processed human review');
        check(false,array_key_exists('operation',$result),'no UUID sent for progressed validation');
    }
    $done=$valid; $done['OP_STATUS']='CLOSED';
    check(false,$reader->lookup(new FakeStagePDO([['rows'=>[$done]]]),77)['ack_eligible'],'closed blocked');
    foreach ([['prepareOk'=>false],['executeOk'=>false]] as $fault) {
        denied(static fn () => $reader->lookup(new FakeStagePDO([$fault]),77),503);
        denied(static fn () => $reader->lookup(new FakeStagePDO([['rows'=>[]],$fault]),77),503);
    }
    try { $reader->lookup(new FakeStagePDO([], true), 77); throw new \RuntimeException('Inherited transaction accepted'); }
    catch (\LogicException $e) { $passes++; }
    echo "UC111 PAY stage recovery reader: {$passes} PASS / 0 FAIL, fake PDO only.\n";
}
