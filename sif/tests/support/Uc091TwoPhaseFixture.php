<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/../src/autoload.php';
foreach (['Uc091FrozenGroupQuoteContract','Uc091FrozenGroupSnapshotEnricher','Uc091GroupInvoicePayloadVerifier','Uc091GroupCommercialPreflight','Uc091GroupLockedPreIntentBoundary'] as $class) {
    require_once dirname(__DIR__) . '/../src/Service/' . $class . '.php';
}
require_once dirname(__DIR__) . '/../src/Repository/Uc091FrozenGroupQuoteReader.php';
use Prisma\Sif\Service\Uc091GroupCommercialPreflight as Preflight;
use Prisma\Sif\Service\Uc091GroupInvoicePayloadVerifier as Verifier;
use Prisma\Sif\Service\Uc091GroupLockedPreIntentBoundary as Boundary;
use Prisma\Sif\Repository\Uc091FrozenGroupQuoteReader as Reader;

// The six UC091 classes above are real repository code. PDO and the fiscal
// builder below are explicit doubles: no MySQL, SIF ledger, bank or mail.
final class Uc091PhaseStmt extends PDOStatement {
    private int $pos = 0;
    private ?string $state = '00000';
    public bool $closed = false;
    public function __construct(private array $rows, private array $fault = []) {}
    public function execute(?array $params = null): bool {return !($this->fault['execute'] ?? false);}
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
        if (isset($this->fault['at']) && $this->pos >= $this->fault['at']) {
            $this->state = $this->fault['state'] ?? 'HY000';
            return false;
        }
        return $this->rows[$this->pos++] ?? false;
    }
    public function fetchColumn(int $column = 0): mixed {
        $row = $this->fetch();
        return is_array($row) ? array_values($row)[$column] : false;
    }
    public function errorCode(): ?string {return $this->state;}
    public function closeCursor(): bool {$this->closed = true; return !($this->fault['close'] ?? false);}
}
class Uc091PhaseDb extends PDO {
    public bool $active = true;
    public array $tx = [['STATE'=>'ACTIVE','ISOLATION_LEVEL'=>'REPEATABLE READ']];
    public array $schema = [['name'=>'web_dev']];
    public array $quote = [];
    public array $members = [];
    public array $faults = [];
    public array $queries = [];
    public array $statements = [];
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->queries[] = $query;
        $key = str_contains($query,'events_transactions_current') ? 'tx'
            : (str_contains($query,'uc091_group_quote_snapshot') ? 'quote'
                : (str_contains($query,'FROM inscripcions') ? 'members' : 'unsupported'));
        if ($key === 'unsupported') throw new RuntimeException('Unexpected SQL: '.$query);
        if ($this->faults[$key]['prepare'] ?? false) return false;
        return $this->statements[] = new Uc091PhaseStmt($this->{$key}, $this->faults[$key] ?? []);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        if ($query !== 'SELECT DATABASE()') throw new RuntimeException('Unexpected query');
        $this->queries[] = $query;
        if ($this->faults['schema']['prepare'] ?? false) return false;
        return $this->statements[] = new Uc091PhaseStmt($this->schema, $this->faults['schema'] ?? []);
    }
}
function uc091phaseHash(array $a): string {ksort($a,SORT_STRING);return hash('sha256',json_encode($a,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));}
function uc091phaseFixture(string $requested = '75.00'): array {
    $pricing = ['source'=>'descomptes_grup','id_preu'=>33,'participant_count'=>3,
        'tier_min'=>3,'tier_max'=>4,'unit_base_amount'=>'120.00','unit_group_amount'=>'100.00',
        'base_valid_from'=>'2026-01-01 00:00:00','base_valid_to'=>null,
        'tier_valid_from'=>'2026-01-01 00:00:00','tier_valid_to'=>null];
    $pricing['rule_hash'] = uc091phaseHash($pricing);
    $q = ['edition'=>['course_code'=>'G01','year'=>2026,'month'=>'B2','id_preu'=>33],
        'pricing'=>$pricing,'participant'=>['IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'],
        'group_total'=>'300.00','inscription_ids'=>[101,102,103],'quoted_at'=>'2026-10-27 06:00:00',
        'group_payload_sha256'=>str_repeat('f',64),'group_quoted_snapshot_sha256'=>str_repeat('c',64)];
    $q['snapshot_sha256'] = uc091phaseHash($q);
    $json = json_encode($q,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $key = str_repeat('a',32);
    $web = new Uc091PhaseDb(); $sif = new Uc091PhaseDb();
    $web->quote = [['REQUEST_KEY'=>$key,'SNAPSHOT_JSON'=>$json,'SNAPSHOT_SHA256'=>hash('sha256','77|'.$key.'|'.$json),
        'ACCEPTANCE_TOKEN_SHA256'=>str_repeat('b',64),'PAYLOAD_SHA256'=>str_repeat('f',64)]];
    $web->members = array_map(static fn(int $id):array => ['ID'=>$id,'IDPAG'=>77,'CURS'=>'G01','ANY'=>2026,'MES'=>'B2',
        'TIPUS_INSC'=>'G','INSC CURS'=>'0','A_PAGAR'=>'100.00','ID_PREU'=>33],[101,102,103]);
    $raw = ['responsible'=>['NOM'=>'Test','DNI'=>'TEST-ONLY'], 'payment'=>['idpag'=>77,'amount'=>$requested],
        'items'=>array_map(static fn(array $m):array=>['inscription'=>$m+['PAGAMENT'=>'0.00','NOM'=>'Participant'],
        'course'=>['ID_PREU'=>33,'NOM_CURS'=>'Synthetic course']],$web->members)];
    return [$web,$sif,$raw];
}
function uc091phaseBuilder(array $snapshot): array {
    $lines = []; $relations = [['source_type'=>'GRUP','source_id'=>77,'idpag'=>77]];
    foreach ($snapshot['items'] as $item) {
        $i = $item['inscription'];
        $lines[] = ['source_type'=>'INSCRIPCIO','source_id'=>$i['ID'],'quantity'=>'1.00',
            'unit_price'=>$i['IMPORT_BASE'],'base'=>$i['IMPORT_BASE'],'import_base'=>$i['IMPORT_BASE'],
            'discount_amount'=>$i['DESC_IMPORT'],'taxable_base'=>$i['TOTAL'],'total'=>$i['TOTAL'],
            'iva_regim'=>'EXEMPT','exemption_reason'=>'E1','iva_pct'=>'0.00','iva_import'=>'0.00'];
        $relations[] = ['source_type'=>'INSCRIPCIO','source_id'=>$i['ID'],'idpag'=>77];
    }
    return ['source_type'=>'GRUP','billing'=>['name'=>'Synthetic Recipient','nif'=>'TEST-ONLY'],
        'lines'=>$lines,'relations'=>$relations,'totals'=>['import_base'=>'360.00','discount'=>'60.00',
            'taxable_base'=>'300.00','total'=>'300.00','iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00']];
}
function uc091phasePrepare(Uc091PhaseDb $web, array $raw): array {
    return Preflight::previewAndBuild($web,$raw,77,$raw['payment']['amount'],'uc091phaseBuilder');
}
function uc091phaseFinish(Uc091PhaseDb $web,Uc091PhaseDb $sif,array $prepared,string $paid = '0.00'): array {
    $staged = $prepared['invoice_payload'];$staged['uuid_operation']='00000000-0000-4000-8000-000000000077';
    $fiscal = ['source_type'=>'GRUP','uuid_operation'=>$staged['uuid_operation'],'contract_total'=>'300.00','paid_before'=>$paid];
    return Boundary::verify($sif,$web,$prepared['snapshot'],$staged,$fiscal,77,
        $prepared['snapshot']['payment']['amount'],'uc091phaseBuilder');
}
