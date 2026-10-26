<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $message): self { return new self($message, 409); }
        public static function unavailable(string $message): self { return new self($message, 503); }
    }
}

namespace Prisma\Sif\Service {
    final class DiscountEvidenceCheckoutProvenanceReader {
        public static int $calls = 0;
        public function verify(\PDO $sif, \PDO $web, array $row): array {
            ++self::$calls;
            if (!$sif->inTransaction() || !$web->inTransaction()) throw new \RuntimeException('Missing transactions');
            if (($row['proof_ok'] ?? false) !== true) throw \Prisma\Sif\Exception\SifException::conflict('Unverified case');
            return ['provenance' => 'UC116_VERIFIED'];
        }
    }
}

namespace {
    require dirname(__DIR__) . '/src/Service/DiscountEvidenceCheckoutProvenanceGuard.php';
    use Prisma\Sif\Service\DiscountEvidenceCheckoutProvenanceGuard as Gate;
    use Prisma\Sif\Service\DiscountEvidenceCheckoutProvenanceReader as Reader;

    class FakeStatement extends \PDOStatement {
        public array $args = [];
        public function __construct(private FakePdo $parent, private bool $web = false, private ?array $rows = null) {}
        public function errorCode():?string{return '00000';}
        public function execute(?array $params = null): bool { $this->args = $params ?? []; return true; }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows ?? ($this->web ? $this->parent->enrollments : $this->parent->operations); }
    }
    class FakePdo extends \PDO {
        public bool $active = false;
        public int $begun = 0;
        public int $rolled = 0;
        public array $operations = [];
        public array $enrollments = [];
        public array $schema = [];
        public array $projection = [];
        public array $acceptance = [];
        public function __construct() {}
        public function inTransaction(): bool { return $this->active; }
        public function beginTransaction(): bool { if ($this->active) throw new \LogicException('already active'); $this->active = true; ++$this->begun; return true; }
        public function rollBack(): bool { $this->active = false; ++$this->rolled; return true; }
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            if (str_contains($query, "o.SOURCE_TYPE='INSCRIPCIO'"))return new FakeStatement($this,false,[]);
            if (str_contains($query, 'FROM information_schema.TABLES')) {
                return new FakeStatement($this, false, $this->schema);
            }
            if (str_contains($query, 'FROM discount_documentary_projection')) {
                return new FakeStatement($this, false, $this->projection);
            }
            if (str_contains($query, 'FROM discount_documentary_acceptance')) {
                return new FakeStatement($this, false, $this->acceptance);
            }
            if (str_contains($query, 'FROM inscripcions') && str_contains($query, 'FOR SHARE')) {
                return new FakeStatement($this, true);
            }
            if (!str_contains($query, "SOURCE_TYPE='UC116_DOC'") || !str_contains($query, 'FOR UPDATE')) throw new \RuntimeException('Unexpected SQL');
            return new FakeStatement($this);
        }
    }
    $checks = 0;
    function check(bool $ok, string $description): void { global $checks; if (!$ok) throw new \RuntimeException('FAIL: ' . $description); ++$checks; }
    function refused(callable $run, int $code, string $description): void {
        try { $run(); } catch (\Prisma\Sif\Exception\SifException $error) {
            check($error->getCode() === $code, $description); return;
        }
        throw new \RuntimeException('Accepted invalid: ' . $description);
    }
    function documentRow(int $type, bool $verified = true): array {
        return ['ID'=>42,'IDPAG'=>713,'DNI'=>'AB1234','CURS'=>'COD','ANY'=>2026,
            'MES'=>'10','TIPUS_DESC'=>$type,'VALID_DESC'=>1,'A_PAGAR'=>'64.00',
            'PAGAMENT'=>'0.00','proof_ok'=>$verified];
    }
    $guard = new Gate();
    foreach ([0,1,2,3,4,11] as $type) {
        $sif = new FakePdo(); $web = new FakePdo();
        $result = $guard->verify($sif,$web,['ID'=>42,'TIPUS_DESC'=>$type]);
        check($result['provenance']==='NOT_DOCUMENTARY','ordinary type '.$type);
        check($sif->rolled===1 && $web->begun===0,'no WEB transaction for regular type '.$type);
    }
    $sif = new FakePdo(); $web = new FakePdo();
    $web->schema = [['TABLE_NAME'=>'discount_documentary_projection','ENGINE'=>'InnoDB'],
        ['TABLE_NAME'=>'discount_documentary_acceptance','ENGINE'=>'InnoDB']];
    check($guard->verify($sif,$web,['ID'=>42,'TIPUS_DESC'=>1])['provenance']==='NOT_DOCUMENTARY',
        'AP without UC116 records remains ordinary');
    check($web->begun===1 && $web->rolled===1,
        'WEB documentary journal inspection never writes');
    foreach (['projection','acceptance'] as $journal) {
        $sif=new FakePdo(); $web=new FakePdo();
        $web->schema=[['TABLE_NAME'=>'discount_documentary_projection','ENGINE'=>'InnoDB'],
            ['TABLE_NAME'=>'discount_documentary_acceptance','ENGINE'=>'InnoDB']];
        $web->{$journal}=[['ID_INSC'=>42]];
        refused(fn()=> $guard->verify($sif,$web,['ID'=>42,'TIPUS_DESC'=>1]),409,
            'orphaned UC116 WEB '.$journal.' blocks reclassified AP');
        check($web->rolled===1 && $sif->rolled===1,'orphan journal cleanup '.$journal);
    }
    foreach ([1,2] as $schemaCount) {
        $sif=new FakePdo(); $web=new FakePdo();
        $web->schema=[['TABLE_NAME'=>'discount_documentary_projection','ENGINE'=>'MyISAM']];
        if($schemaCount===2)$web->schema[]=['TABLE_NAME'=>'discount_documentary_acceptance','ENGINE'=>'InnoDB'];
        refused(fn()=> $guard->verify($sif,$web,['ID'=>42,'TIPUS_DESC'=>0]),409,
            'incomplete/nontransactional WEB documentary journal schema '.$schemaCount);
    }
    foreach ([5,6,7,8] as $type) {
        $sif = new FakePdo(); $web = new FakePdo();
        refused(fn()=> $guard->verify($sif,$web,['ID'=>42,'TIPUS_DESC'=>$type]),409,'missing document origin '.$type);
        check($sif->rolled===1 && $web->begun===0,'missing document origin cleanup '.$type);
    }
    foreach ([5,1,0] as $type) {
        $sif = new FakePdo(); $web = new FakePdo();
        $sif->operations = [['UUID_OPERATION'=>'case']];
        $row = documentRow($type); $web->enrollments = [$row];
        check($guard->verify($sif,$web,$row)['provenance']==='UC116_VERIFIED','verified lineage '.$type);
        check($web->begun===1 && $web->rolled===1 && $sif->rolled===1,'cleanup '.$type);
    }
    $sif = new FakePdo(); $web = new FakePdo(); $sif->operations = [['UUID_OPERATION'=>'case']];
    $row = documentRow(1,false); $web->enrollments=[$row];
    refused(fn()=> $guard->verify($sif,$web,$row),409,'invalid AP lineage');
    check($web->rolled===1 && $sif->rolled===1,'invalid lineage cleanup');
    $sif = new FakePdo(); $web = new FakePdo(); $sif->operations = [['UUID_OPERATION'=>'case'],['UUID_OPERATION'=>'second']];
    refused(fn()=> $guard->verify($sif,$web,['ID'=>42,'TIPUS_DESC'=>0]),409,'ambiguous origin');
    $sif = new FakePdo(); $web = new FakePdo(); $sif->active = true; $web->active = true; $sif->operations=[['UUID_OPERATION'=>'case']];
    $row = documentRow(5);$web->enrollments=[$row];
    check($guard->verify($sif,$web,$row)['provenance']==='UC116_VERIFIED','borrowed transactions');
    check($sif->active && $web->active && $sif->rolled===0 && $web->rolled===0,'never rolls back owner transaction');
    refused(fn()=> $guard->verify(new FakePdo(),new FakePdo(),['ID'=>0,'TIPUS_DESC'=>5]),409,'invalid ID');
    $sif = new FakePdo();$web = new FakePdo();$sif->operations=[['UUID_OPERATION'=>'case']];
    $row=documentRow(5);$web->enrollments=[$row];$web->enrollments[0]['A_PAGAR']='999.00';
    refused(fn()=> $guard->verify($sif,$web,$row),409,'stale WEB price under checkout');
    $sif = new FakePdo();$web = new FakePdo();$sif->operations=[['UUID_OPERATION'=>'case']];
    $row=documentRow(1);$web->enrollments=[];
    refused(fn()=> $guard->verify($sif,$web,$row),409,'WEB enrollment missing');
    $sif = new FakePdo();$web = new FakePdo();$sif->operations=[['UUID_OPERATION'=>'case']];
    $row=documentRow(0);$web->enrollments=[$row,$row];
    refused(fn()=> $guard->verify($sif,$web,$row),409,'WEB duplicate enrollment');
    $sif = new FakePdo();$web = new FakePdo();$sif->operations=[['UUID_OPERATION'=>'case']];
    $row=documentRow(5);$web->enrollments=[$row];unset($row['PAGAMENT']);
    refused(fn()=> $guard->verify($sif,$web,$row),409,'missing paid amount snapshot');
    check(Reader::$calls===5,'reader is called only for documentary source');
    echo "UC116 checkout provenance gate: {$checks}/{$checks} PASS (fake PDO, no MySQL)\n";
}
