<?php
declare(strict_types=1);

// PHP -n runner. Fake mysqli is explicitly unavailable with -n.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (extension_loaded('mysqli')) { throw new RuntimeException('Run with php -n to avoid real MySQL'); }
final class mysqli {
    public array $edition = [['33','30','120.00','2026-01-01',null]];
    public array $tiers = [
        ['33','TOTS','TOTS','3','4','100.00','2026-01-01',null],
        ['33','TOTS','TOTS','5',null,'90.00','2026-01-01',null],
    ];
    public string $clock = '2026-10-24 12:00:00';
    public string $expectedEdition = '10';
    public array $sql = [];
    public bool $failQuery = false;
    public array $fetchFaults = []; // keyed by transaction, clock, edition, tiers
    public bool $inTransaction = true;
    public bool $transactionInstrumented = true;
    public string $isolation = 'REPEATABLE-READ';
    public function prepare(string $sql): Uc091FakeStmt|false {
        $this->sql[] = $sql;
        if ($this->failQuery) return false;
        return new Uc091FakeStmt($this, $sql);
    }
}
final class Uc091FakeStmt {
    private array $bindings = [];
    private array $rows = [];
    private int $i = 0;
    private array $result = [];
    public function __construct(private mysqli $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$values): bool {
        foreach ($values as &$v) $this->bindings[] =& $v;
        return true;
    }
    public function execute(): bool {
        if (str_contains($this->sql, 'performance_schema.events_transactions_current')) {
            $this->rows = $this->db->transactionInstrumented
                ? [[$this->db->inTransaction ? 'ACTIVE' : 'COMMITTED',
                    str_replace('-', ' ', $this->db->isolation)]] : [];
        } elseif (str_contains($this->sql, 'CURRENT_TIMESTAMP')) {
            $this->rows = [[$this->db->clock]];
        } elseif (str_contains($this->sql, 'INNER JOIN preu')) {
            if ($this->bindings[0] !== 'G01' || $this->bindings[1] !== 2026 || $this->bindings[2] !== $this->db->expectedEdition) {
                throw new RuntimeException('Wrong server edition binding');
            }
            if (!str_contains($this->sql, 'c.PUBLIC = 1')
                || !str_contains($this->sql, "c.ESTAT NOT IN ('0','T')")) {
                throw new RuntimeException('Closed or unpublished course guard missing');
            }
            $this->rows = $this->db->edition;
        } elseif (str_contains($this->sql, 'FROM descomptes_grup')) {
            if ($this->bindings[0] !== 33) throw new RuntimeException('Wrong tier source ID_PREU');
            $this->rows = $this->db->tiers;
        } else throw new RuntimeException('Unexpected SQL');
        return true;
    }
    public function bind_result(mixed &...$values): bool {
        foreach ($values as &$v) $this->result[] =& $v;
        return true;
    }
    public int $errno = 0;
    public function fetch(): ?bool {
        $stage = str_contains($this->sql, 'events_transactions_current') ? 'transaction'
            : (str_contains($this->sql, 'CURRENT_TIMESTAMP') ? 'clock'
                : (str_contains($this->sql, 'INNER JOIN preu') ? 'edition' : 'tiers'));
        $fault = $this->db->fetchFaults[$stage] ?? [];
        if (($fault['at'] ?? null) === $this->i) {
            ++$this->i;
            $this->errno = (int) ($fault['errno'] ?? 0);
            return false;
        }
        if ($this->i >= count($this->rows)) {
            $this->errno = (int) ($fault['eof_errno'] ?? 0);
            return null;
        }
        foreach ($this->rows[$this->i++] as $idx => $v) $this->result[$idx] = $v;
        return true;
    }
    public function close(): bool {return true;}
}
require_once dirname(__DIR__).'/app/inc/Uc091GroupTierQuoteReader.php';
require_once dirname(__DIR__).'/app/inc/Uc091GroupTierQuoteSeal.php';
$pass=0;$errors=[];
$run=static function(string $name, callable $fn) use (&$pass,&$errors): void {
    try{$fn();$pass++;}catch(Throwable $e){$errors[]=$name.': '.$e::class.' '.$e->getMessage();}
};
$assert=static function(bool $v,string $msg):void {if(!$v)throw new RuntimeException($msg);};
$reject=static function(callable $fn):void {
    try{$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}
    throw new RuntimeException('Expected rejection');
};
$quote=static fn(mysqli $db, int $n=3): array => Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',$n);
foreach ([3=>['100.00','300.00'],4=>['100.00','400.00'],5=>['90.00','450.00']] as $n=>[$unit,$total]) {
    $run('valid-'.$n,static function() use($quote,$n,$unit,$total,$assert){
        $db=new mysqli();$res=$quote($db,$n);
        $assert($res['participant']['TOTAL']===$unit,'unit drift');
        $assert($res['group_total']===$total,'group drift');
        $assert($res['edition']['course_code']==='G01','edition identity missing');
        $assert(count($db->sql)===3,'Unexpected SQL count');
        foreach ($db->sql as $sql) $assert(str_starts_with(trim($sql),'SELECT '),'Non-readonly SQL');
    });
}
$cases=[
    'missing-edition'=>static function($db){$db->edition=[];},
    'ambiguous-edition'=>static function($db){$db->edition[]=$db->edition[0];},
    'missing-tier'=>static function($db){$db->tiers=[];},
    'ambiguous-tier'=>static function($db){$db->tiers[]=$db->tiers[0];},
    'subcent'=>static function($db){$db->tiers[0][5]='100.003';},
    'inactive-tier'=>static function($db){$db->tiers[0][7]='2026-01-02';},
    'wrong-tier-id'=>static function($db){$db->tiers[0][0]='44';},
    'wrong-course-scope'=>static function($db){$db->tiers[0][1]='OTHER';},
    'wrong-edition-scope'=>static function($db){$db->tiers[0][2]='OTHER';},
    'wrong-hours-scope'=>static function($db){$db->tiers[0][1]='31';},
    'negative-price'=>static function($db){$db->tiers[0][5]='-1.00';},
    'base-expired'=>static function($db){$db->edition[0][4]='2026-01-02';},
    'incomplete-price'=>static function($db){$db->edition[0][2]=null;},
    'invalid-date'=>static function($db){$db->clock='2026-13-24 12:00:00';},
    'preflight-unavailable'=>static function($db){$db->failQuery=true;},
];
// A truncated server result is not a valid quote even when mysqli errno is
// unexpectedly zero. Exercise the real reader and its locked transaction.
foreach (['clock'=>1,'edition'=>1,'tiers'=>2] as $stage=>$rowCount) {
    foreach ([0,$rowCount] as $at) {
        $run('fetch-false-'.$stage.'-'.$at,static function()use($quote,$reject,$stage,$at){
            $db=new mysqli();$db->fetchFaults[$stage]=['at'=>$at,'errno'=>0];
            $reject(static fn()=>$quote($db));
        });
    }
    $run('null-eof-errno-'.$stage,static function()use($quote,$reject,$stage){
        $db=new mysqli();$db->fetchFaults[$stage]=['eof_errno'=>2013];
        $reject(static fn()=>$quote($db));
    });
}
foreach ([0,1] as $at) {
    $run('locking-transaction-fetch-false-'.$at,static function()use($reject,$at){
        $db=new mysqli();$db->fetchFaults['transaction']=['at'=>$at,'errno'=>0];
        $reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3,true));
    });
}
$run('locking-transaction-eof-error',static function()use($reject){
    $db=new mysqli();$db->fetchFaults['transaction']=['eof_errno'=>2013];
    $reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3,true));
});

foreach($cases as $name=>$change)$run('reject-'.$name,static function()use($change,$quote,$reject){
    $db=new mysqli();$change($db);$reject(static fn()=>$quote($db));
});
foreach ([0,1,2,2001] as $count)$run('bad-size-'.$count,static function()use($count,$reject){
    $db=new mysqli();$reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',$count));
    if($db->sql!==[]) throw new RuntimeException('Invalid count reached DB');
});
foreach ([1999,2200,2201] as $year) {
    $run('reject-invalid-UC118-academic-year-'.$year,static function()use($year,$reject){
        $db=new mysqli();
        $reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,'G01',$year,'10',3));
        if($db->sql!==[])throw new RuntimeException('Invalid academic year reached SQL');
    });
}
foreach (['G01;DROP TABLE x','',str_repeat('A',11)] as $bad)$run('bad-code-'.$bad,static function()use($bad,$reject){
    $db=new mysqli();$reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,$bad,2026,'10',3));
    if($db->sql!==[])throw new RuntimeException('Bad code reached SQL');
});
$run('locked-quote-in-same-transaction',static function()use($assert){
    $db = new mysqli();
    $result = Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3,true);
    $assert($result['group_total']==='300.00','Unexpected locked quote');
    $assert(count($db->sql)===4,'Missing locking preflight');
    $assert(str_contains($db->sql[2],'FOR SHARE'),'Edition tariff not locked');
    $assert(str_contains($db->sql[3],'FOR SHARE'),'Tier rows not locked');
});
$run('locked-quote-requires-transaction',static function()use($reject){
    $db = new mysqli();$db->inTransaction=false;
    $reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3,true));
});
$run('locked-quote-rejects-uninstrumented-server',static function()use($reject){
    $db = new mysqli();$db->transactionInstrumented = false;
    $reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3,true));
});
$run('locked-quote-rejects-read-committed',static function()use($reject){
    $db = new mysqli();$db->isolation='READ-COMMITTED';
    $reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,'G01',2026,'10',3,true));
});
foreach (['A','B2','0','00','12','1'] as $edition) {
    $run('valid-UC118-alphanumeric-edition-'.$edition,static function()use($edition,$assert){
        $db=new mysqli();$db->expectedEdition=$edition;
        $got=Uc091GroupTierQuoteReader::preview($db,'G01',2026,$edition,3);
        $assert($got['edition']['month']===$edition,'Edition ID changed or coerced');
        $assert($got['participant']['TOTAL']==='100.00','Tariff lost for edition');
    });
}
foreach (['','AAA','/','é','A;', ' A', 'A '] as $edition) {
    $run('reject-invalid-UC118-edition-'.json_encode($edition),static function()use($edition,$reject){
        $db=new mysqli();$db->expectedEdition=$edition;
        $reject(static fn()=>Uc091GroupTierQuoteReader::preview($db,'G01',2026,$edition,3));
        if($db->sql!==[])throw new RuntimeException('Invalid edition reached SQL');
    });
}
$run('reader-seal-roundtrip',static function()use($quote){
    $sealed=Uc091GroupTierQuoteSeal::seal($quote(new mysqli()),[101,102,103]);
    Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote(new mysqli()),[101,102,103]);
});
$run('reader-time-advances-no-false-drift',static function()use($quote){
    $db=new mysqli();$sealed=Uc091GroupTierQuoteSeal::seal($quote($db),[101,102,103]);
    $db->clock='2026-10-24 13:00:00';
    Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote($db),[101,102,103]);
});
$run('reader-tariff-update-block',static function()use($quote,$reject){
    $db=new mysqli();$sealed=Uc091GroupTierQuoteSeal::seal($quote($db),[101,102,103]);
    $db->tiers[0][5]='95.00';
    $reject(static fn()=>Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote($db),[101,102,103]));
});
$run('reader-member-substitution-block',static function()use($quote,$reject){
    $db=new mysqli();$sealed=Uc091GroupTierQuoteSeal::seal($quote($db),[101,102,103]);
    $reject(static fn()=>Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote($db),[101,102,104]));
});
$run('reader-member-addition-block',static function()use($quote,$reject){
    $db=new mysqli();$sealed=Uc091GroupTierQuoteSeal::seal($quote($db),[101,102,103]);
    $reject(static fn()=>Uc091GroupTierQuoteSeal::assertCurrentMatches($sealed,$quote($db,4),[101,102,103,104]));
});
$run('exact-course-scope-hash-is-frozen',static function()use($quote,$assert){
    $db=new mysqli();$before=$quote($db);
    $db->tiers[0][1]='G01';$after=$quote($db);
    $assert($before['participant']['TOTAL']===$after['participant']['TOTAL'],
        'unit price unexpectedly changed');
    $assert($before['pricing']['rule_hash']!==$after['pricing']['rule_hash'],
        'changed course scope did not change frozen tariff hash');
});
$run('hours-scoped-rule-supported',static function()use($quote,$assert){
    $db=new mysqli();$db->tiers[0][1]='30';
    $q=$quote($db);
    $assert($q['pricing']['tier_scope_curs']==='30','hours scope not retained');
});
$run('exact-edition-rule-supported',static function()use($quote,$assert){
    $db=new mysqli();$db->tiers[0][2]='10';
    $q=$quote($db);
    $assert($q['pricing']['tier_scope_mes']==='10','MES scope not retained');
});
$run('deterministic-hash',static function()use($quote,$assert){
    $q1=$quote(new mysqli());$q2=$quote(new mysqli());
    $assert($q1['pricing']['rule_hash']===$q2['pricing']['rule_hash'],'unexpected hash drift');
});
$run('tariff-revision-changes-hash',static function()use($quote,$assert){
    $db=new mysqli();$before=$quote($db);
    $db->tiers[0][5]='95.00';$after=$quote($db);
    $assert($before['pricing']['rule_hash']!==$after['pricing']['rule_hash'],'tariff changed but hash identical');
});
echo json_encode(['scope'=>'UC091_GROUP_TIER_SQL_READER_FAKE_MYSQLI','passed'=>$pass,
 'failed'=>count($errors),'failures'=>$errors,'mysql'=>'NOT_EXECUTED','writes'=>'NONE'],
 JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($errors===[]?0:1);
