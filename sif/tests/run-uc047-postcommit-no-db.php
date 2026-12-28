<?php
// Direct executable regression on the UC-047 verifier (no SQL server).
// Run: php sif/tests/run-uc047-postcommit-no-db.php
// These assertions exercise the new versioned projector with UC-047 ON.
$previousUc047 = getenv('SIF_UC047_WEB_WRITE_ENABLED');
putenv('SIF_UC047_WEB_WRITE_ENABLED=1');
register_shutdown_function(static function () use ($previousUc047): void {
    if ($previousUc047 === false) putenv('SIF_UC047_WEB_WRITE_ENABLED');
    else putenv('SIF_UC047_WEB_WRITE_ENABLED=' . $previousUc047);
});
require_once dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Repository/LegacySyncRepository.php';
require dirname(__DIR__) . '/src/Repository/LegacySummaryRevisionRepository.php';
require dirname(__DIR__) . '/src/Repository/VersionedLegacySummaryRepository.php';
require dirname(__DIR__) . '/src/Service/LegacySyncPostCommitVerifier.php';
require dirname(__DIR__) . '/src/Service/LegacySyncService.php';
require dirname(__DIR__) . '/src/Repository/LegacySummaryProjectionJournal.php';
require dirname(__DIR__) . '/src/Service/LegacySummaryRecoveryService.php';
require __DIR__ . '/Support/Uc047JournalPdo.php';
require dirname(__DIR__) . '/src/Service/RedsysJobProcessor.php';
require dirname(__DIR__) . '/src/Service/RedsysLegacySyncingProcessor.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySyncPostCommitVerifier;

final class SummaryDb extends PDO {
    public array $inscriptions;
    public array $gifts;
    public array $locks = [];
    public array $states = [];
    public array $history = [];
    public ?Closure $afterCommit = null;
    public ?int $dropStructuredId = null;
    public ?int $dropUpdateId = null;
    public ?int $failSummaryUpdateId = null;
    public ?int $failReadId = null;
    public bool $failCommit = false;
    public array $engines = ['inscripcions'=>'InnoDB', 'regal'=>'InnoDB', 'sif_legacy_summary_state'=>'InnoDB', 'sif_legacy_summary_history'=>'InnoDB'];
    private bool $active = false;
    private array $before = [];
    public function __construct(array $inscriptions, array $gifts = []) {
        $this->inscriptions = $inscriptions;
        $this->gifts = $gifts;
    }
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool {
        if ($this->active) return false;
        $this->before = [$this->inscriptions, $this->gifts, $this->states, $this->history];
        $this->active = true;
        return true;
    }
    public function commit(): bool { if (!$this->active || $this->failCommit) return false; $this->active=false; $this->before=[]; if ($this->afterCommit !== null) { $hook=$this->afterCommit; $this->afterCommit=null; $hook(); } return true; }
    public function rollBack(): bool {
        if (!$this->active) return false;
        [$this->inscriptions,$this->gifts,$this->states,$this->history] = $this->before;
        $this->active = false;
        return true;
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        return new SummaryStatement($this, $query);
    }
}
final class SummaryStatement extends PDOStatement {
    private array|string|false $selected = false;
    public function __construct(private SummaryDb $db, private string $sql) {}
    public function execute(?array $params=null): bool {
        $params ??= [];
        if (str_contains($this->sql,'information_schema.TABLES')) {
            $this->selected = $this->db->engines[(string)$params[0]] ?? false;
            return true;
        }
        if (str_contains($this->sql, 'FROM sif_legacy_summary_state')) {
            $this->selected = $this->db->states[$params[0].':'.$params[1].':'.$params[2]] ?? false;
            return true;
        }
        if (str_contains($this->sql, 'FROM sif_legacy_summary_history')) {
            if (count($params) === 3) {
                // Historical existence probe for a source whose state row is absent.
                $this->selected = false;
                $prefix = $params[0].':'.$params[1].':'.$params[2].':';
                foreach ($this->db->history as $key => $row) {
                    if (str_starts_with((string) $key, $prefix)) {
                        $this->selected = (string) $row['VERSION_NO'];
                        break;
                    }
                }
            } else {
                $this->selected = $this->db->history[$params[0].':'.$params[1].':'.$params[2].':'.$params[3]] ?? false;
            }
            return true;
        }
        if (str_starts_with($this->sql, 'INSERT INTO sif_legacy_summary_')) {
            $row = array_combine(['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID','VERSION_NO','NUM_VISIBLE','ESTAT_COBRAMENT','SNAPSHOT_HASH','PROJECTION_KEY'], $params);
            $key = $params[0].':'.$params[1].':'.$params[2];
            if (str_contains($this->sql, 'INSERT INTO sif_legacy_summary_history')) {
                $key .= ':'.$params[3];
                if (isset($this->db->history[$key])) throw new PDOException('duplicate history',23000);
                $this->db->history[$key] = $row;
            } elseif ($this->db->dropStructuredId !== (int) $params[2]) {
                $this->db->states[$key] = $row;
            }
            return true;
        }
        if (str_starts_with($this->sql, 'UPDATE sif_legacy_summary_state')) {
            $key = $params[5].':'.$params[6].':'.$params[7];
            if ($this->db->dropStructuredId !== (int) $params[7]
                && isset($this->db->states[$key]) && $this->db->states[$key]['VERSION_NO'] < $params[8]) {
                $this->db->states[$key] = ['UUID_FACTURA'=>$params[5], 'SOURCE_TYPE'=>$params[6], 'SOURCE_ID'=>$params[7],
                    'VERSION_NO'=>$params[0], 'NUM_VISIBLE'=>$params[1], 'ESTAT_COBRAMENT'=>$params[2],
                    'SNAPSHOT_HASH'=>$params[3], 'PROJECTION_KEY'=>$params[4]];
            }
            return true;
        }
        if (str_starts_with($this->sql,'SELECT ')) {
            $id=(int)$params[0];
            if ($this->db->failReadId === $id) return false;
            $this->db->locks[] = $id;
            $this->selected = str_contains($this->sql,'FROM regal')
                ? ($this->db->gifts[$id]??false)
                : ($this->db->inscriptions[$id]??false);
            return true;
        }
        if (str_starts_with($this->sql,'UPDATE inscripcions')) {
            $id=(int)$params[3];
            if ($this->db->failSummaryUpdateId === $id) return false;
            if ($this->db->dropUpdateId === $id || !isset($this->db->inscriptions[$id])) return true;
            $row = $this->db->inscriptions[$id];
            // Mirror the canonical INT column: SQL NULL/0 (including an empty
            // legacy marker) may be filled only with a known positive group.
            if (in_array($row['FACTURA_RELACIONADA'], [null, '', 0, '0', '00'], true)
                && $params[0] !== null) {
                $row['FACTURA_RELACIONADA'] = $params[0];
            }
            if (!str_contains((string)$row['OBSERVACIONS'],(string)$params[1])) {
                $row['OBSERVACIONS'] .= $params[2];
            }
            $this->db->inscriptions[$id]=$row;
            return true;
        }
        if (str_starts_with($this->sql,'UPDATE regal')) {
            $id=(int)$params[2];
            if ($this->db->failSummaryUpdateId === $id) return false;
            if (!isset($this->db->gifts[$id])) return true;
            $row=$this->db->gifts[$id];
            if (!str_contains((string)$row['OBSERVACIONS'],(string)$params[0])) {
                $row['OBSERVACIONS'] .= $params[1];
            }
            $this->db->gifts[$id]=$row;
            return true;
        }
        throw new RuntimeException('Unexpected query: '.$this->sql);
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed { return $this->selected; }
    public function fetchColumn(int $column=0): mixed { return $this->selected; }
}
function check(bool $ok,string $msg): void { if(!$ok) throw new RuntimeException($msg); }
function conflict(callable $action,string $label,int $code=409): void {
    try { $action(); } catch (SifException $e) {
        check($e->getCode()===$code,$label.' wrong code '.$e->getCode());
        echo '[PASS] '.$label."\n"; return;
    }
    throw new RuntimeException($label.' should reject');
}
function insc(?int $invoice=null): array { return ['FACTURA_RELACIONADA'=>$invoice,'OBSERVACIONS'=>'Earlier note']; }
$uuid='11111111-1111-4111-8111-111111111111';
$proj=new LegacySyncPostCommitVerifier(new LegacySyncRepository());
$rel=[['source_type'=>'INSCRIPCIO','source_id'=>11,'factura_relacionada'=>100],['source_type'=>'INSCRIPCIO','source_id'=>12,'factura_relacionada'=>100]];
$db=new SummaryDb([11=>insc(),12=>insc()]);
$proj->sync($db,$rel,$uuid,'A2026/7','PAID');
check($db->inscriptions[11]['FACTURA_RELACIONADA']===100,'First invoice group');
check($db->inscriptions[12]['FACTURA_RELACIONADA']===100,'Second invoice group');
check(substr_count($db->inscriptions[11]['OBSERVACIONS'],$uuid)===1,'First update marker');
echo "[PASS] two enrollment rows\n";
$proj->sync($db,$rel,$uuid,'A2026/7','PAID');
check(substr_count($db->inscriptions[11]['OBSERVACIONS'],$uuid)===1,'Repeat must not append marker');
echo "[PASS] idempotent replay\n";
$proj->sync($db,$rel,$uuid,'A2026/7','PARTIALLY_PAID');
$partialMarker="\nSIF A2026/7 PARTIALLY_PAID $uuid";
check(substr_count($db->inscriptions[11]['OBSERVACIONS'],$partialMarker)===1,'state transition has its own marker');
$proj->sync($db,$rel,$uuid,'A2026/7','PARTIALLY_PAID');
check(substr_count($db->inscriptions[11]['OBSERVACIONS'],$partialMarker)===1,'state replay is idempotent');
echo "[PASS] same UUID state transition and idempotent replay\n";
$missing=new SummaryDb([11=>insc()]);
conflict(fn()=>$proj->sync($missing,$rel,$uuid,'A2026/7','PAID'),'missing second inscription');
check($missing->inscriptions[11]['OBSERVACIONS']==='Earlier note','Rollback first row after missing second');
echo "[PASS] atomic rollback of first update\n";
// Legacy 0 (also the textual representation), NULL and empty string are not
// invoice conflicts. SIF already confirmed the positive group in fact_rels.
foreach ([null, 0, '0', '00', ''] as $absent) {
    $absentDb = new SummaryDb([11=>['FACTURA_RELACIONADA'=>$absent,'OBSERVACIONS'=>'Earlier note']]);
    $outcome = $proj->sync($absentDb,
        [['source_type'=>'INSCRIPCIO','source_id'=>11,'factura_relacionada'=>100]],
        $uuid, 'A2026/7', 'PAID');
    check($absentDb->inscriptions[11]['FACTURA_RELACIONADA']===100
        && $outcome[0]['result']==='UPDATED',
        'Missing legacy group marker is linked to the confirmed SIF relation');
    echo "[PASS] legacy no-invoice marker projects safely\n";
}
$noGroup = new SummaryDb([11=>['FACTURA_RELACIONADA'=>0,'OBSERVACIONS'=>'Earlier note']]);
$proj->sync($noGroup, [['source_type'=>'INSCRIPCIO','source_id'=>11]],
    $uuid,'A2026/7','PAID');
check($noGroup->inscriptions[11]['FACTURA_RELACIONADA']===0,
    'No SIF legacy group number means original zero remains absent');
echo "[PASS] no group identity is invented\n";
foreach (['abc', '-7', ' 0', '1.3', '999999999999999999999999'] as $invalid) {
    $invalidDb = new SummaryDb([11=>['FACTURA_RELACIONADA'=>$invalid,'OBSERVACIONS'=>'Earlier note']]);
    conflict(fn()=>$proj->sync($invalidDb, [['source_type'=>'INSCRIPCIO','source_id'=>11]],
        $uuid,'A2026/7','PAID'),'Malformed legacy relation is not interpreted as absence');
    check($invalidDb->inscriptions[11]['FACTURA_RELACIONADA']===$invalid
        && $invalidDb->inscriptions[11]['OBSERVACIONS']==='Earlier note',
        'Invalid group is preserved without mutating WEB');
}
$normalizedPositive = new SummaryDb([11=>['FACTURA_RELACIONADA'=>'00100','OBSERVACIONS'=>'Earlier note']]);
$normalizedResult = $proj->sync($normalizedPositive,
    [['source_type'=>'INSCRIPCIO','source_id'=>11,'factura_relacionada'=>100]],
    $uuid,'A2026/7','PAID');
check($normalizedPositive->inscriptions[11]['FACTURA_RELACIONADA']==='00100',
    'Legacy positive reference with leading zeros is equivalent and preserved');
echo "[PASS] leading-zero valid group equivalence\n";
$wrong=new SummaryDb([11=>insc(999),12=>insc()]);
conflict(fn()=>$proj->sync($wrong,$rel,$uuid,'A2026/7','PAID'),'conflicting existing invoice group');
check($wrong->inscriptions[11]['FACTURA_RELACIONADA']===999,'Preserve incompatible group');
$lost=new SummaryDb([11=>insc(),12=>insc()]);
$lost->dropUpdateId=12;
conflict(fn()=>$proj->sync($lost,$rel,$uuid,'A2026/7','PAID'),'silent SQL no-op detected');
check($lost->inscriptions[11]['OBSERVACIONS']==='Earlier note','Rollback after no-op');
$silentWrite = new SummaryDb([11=>insc(),12=>insc()]);
$silentWrite->failSummaryUpdateId = 12;
conflict(fn()=>$proj->sync($silentWrite,$rel,$uuid,'A2026/7','PAID'),
    'silent PDO UPDATE=false on second source is RETRY, never VERIFIED',503);
check($silentWrite->inscriptions[11]['OBSERVACIONS']==='Earlier note'
    && $silentWrite->inscriptions[12]['OBSERVACIONS']==='Earlier note',
    'silent PDO enrollment failure rolls back earlier legacy updates');
$silentGiftWrite = new SummaryDb([], [77=>['OBSERVACIONS'=>'Gift']]);
$silentGiftWrite->failSummaryUpdateId = 77;
conflict(fn()=>$proj->sync($silentGiftWrite,
    [['source_type'=>'REGAL','source_id'=>77]],$uuid,'A2026/7','PAID'),
    'silent PDO gift UPDATE=false never becomes VERIFIED',503);
check($silentGiftWrite->gifts[77]['OBSERVACIONS']==='Gift',
    'failed REGAL write leaves original notes intact');
echo "[PASS] silent PDO UPDATE=false is fail-closed for enrollment and gift\n";
$gift=new SummaryDb([], [77=>['OBSERVACIONS'=>'Gift']]);
$proj->sync($gift,[['source_type'=>'REGAL','source_id'=>77]],$uuid,'A2026/7','PAID');
$proj->sync($gift,[['source_type'=>'REGAL','source_id'=>77]],$uuid,'A2026/7','PAID');
check(substr_count($gift->gifts[77]['OBSERVACIONS'],$uuid)===1,'Gift replay');
echo "[PASS] gift idempotency\n";
conflict(fn()=>$proj->sync($gift,[['source_type'=>'PACK','source_id'=>4]],$uuid,'A2026/7','PAID'),'only nonsyncable relations');
conflict(fn()=>$proj->sync($db,[['source_type'=>'INSCRIPCIO','source_id'=>-1]],$uuid,'A2026/7','PAID'),'negative id rejected',422);
conflict(fn()=>$proj->sync($db,[['source_type'=>'INSCRIPCIO','source_id'=>11,'factura_relacionada'=>1],['source_type'=>'INSCRIPCIO','source_id'=>11,'factura_relacionada'=>2]],$uuid,'A2026/7','PAID'),'conflicting duplicate relation');
$dedupe=new SummaryDb([11=>insc()]);
$proj->sync($dedupe,[['source_type'=>'INSCRIPCIO','source_id'=>11],['source_type'=>'INSCRIPCIO','source_id'=>11]],$uuid,'A2026/7','PAID');
check(substr_count($dedupe->inscriptions[11]['OBSERVACIONS'],$uuid)===1,'Deduped twice');
echo "[PASS] duplicate relation deduplicated\n";
$pending=new SummaryDb([11=>insc()]);$pending->beginTransaction();
conflict(fn()=>$proj->sync($pending,[['source_type'=>'INSCRIPCIO','source_id'=>11]],$uuid,'A2026/7','PAID'),'caller-owned transaction blocked');
$pending->rollBack();
$badPayload=new SummaryDb([11=>insc()]);
conflict(fn()=>$proj->sync($badPayload,[['source_type'=>'INSCRIPCIO','source_id'=>11]],$uuid,"A2026/7\nFAKE",'PAID'),'marker newline rejected',422);
check($badPayload->inscriptions[11]['OBSERVACIONS']==='Earlier note','No write on bad marker');
$transient=new SummaryDb([11=>insc(),12=>insc()]);
$transient->failReadId=12;
conflict(fn()=>$proj->sync($transient,$rel,$uuid,'A2026/7','PAID'),'transient WEB read failure retries',503);
check($transient->inscriptions[11]['OBSERVACIONS']==='Earlier note','Rollback after transient read error');
$unknownCommit=new SummaryDb([11=>insc(),12=>insc()]);
$unknownCommit->failCommit=true;
conflict(fn()=>$proj->sync($unknownCommit,$rel,$uuid,'A2026/7','PAID'),'failed commit is retryable',503);
check($unknownCommit->inscriptions[11]['OBSERVACIONS']==='Earlier note','Rollback after failed commit mock');
$nonTransactional = new SummaryDb([11=>insc()]);
$nonTransactional->engines['inscripcions']='MyISAM';
conflict(fn()=>$proj->sync($nonTransactional,[['source_type'=>'INSCRIPCIO','source_id'=>11]],$uuid,'A2026/7','PAID'),'MyISAM WEB table rejected');
check($nonTransactional->inscriptions[11]['OBSERVACIONS']==='Earlier note','No write when legacy engine is nontransactional');
$engineUnknown = new SummaryDb([11=>insc()]);
unset($engineUnknown->engines['inscripcions']);
conflict(fn()=>$proj->sync($engineUnknown,[['source_type'=>'INSCRIPCIO','source_id'=>11]],$uuid,'A2026/7','PAID'),'missing WEB engine metadata rejected');
final class SummarySifDb extends \Prisma\Sif\Tests\Support\Uc047JournalPdo {
    public function __construct(bool $inTx=false) { parent::__construct(); $this->active=$inTx; }
}
final class SummarySifProcessor implements \Prisma\Sif\Service\RedsysJobProcessor {
    public function __construct(private array $result) {}
    public function process(PDO $sifDb, array $job): array { return $this->result; }
}
$settlement = [
    'ok'=>true, 'uuid_factura'=>$uuid, 'uuid_payment'=>'22222222-2222-4222-8222-222222222222',
    'num_visible'=>'A2026/7',
    'legacy_sync'=>['relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>11]],'estat_cobrament'=>'PAID'],
];
$beforeCommit = new SummaryDb([11=>insc()]);
$processor = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($settlement),$beforeCommit,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository())
);
conflict(fn()=>$processor->process(new SummarySifDb(true),[]),'summary before SIF COMMIT rejected');
check($beforeCommit->inscriptions[11]['OBSERVACIONS']==='Earlier note','No legacy change before fiscal commit');
$unsuccessful = $settlement;
$unsuccessful['ok']=false;
$failedSif = new SummaryDb([11=>insc()]);
$failedProcessor = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($unsuccessful),$failedSif,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository())
);
conflict(fn()=>$failedProcessor->process(new SummarySifDb(false),[]),'unsuccessful SIF result rejected');
check($failedSif->inscriptions[11]['OBSERVACIONS']==='Earlier note','No legacy change after failed fiscal processor');
$missingPayment = $settlement;
unset($missingPayment['uuid_payment']);
$missingPaymentWeb = new SummaryDb([11=>insc()]);
$missingPaymentProcessor = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($missingPayment),$missingPaymentWeb,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository())
);
conflict(fn()=>$missingPaymentProcessor->process(new SummarySifDb(false),[]),'missing SIF payment UUID blocks legacy write');
check($missingPaymentWeb->inscriptions[11]['OBSERVACIONS']==='Earlier note','No WEB mutation with absent UUID_PAYMENT');
$missingPayment['uuid_payment'] = '   ';
$blankPaymentWeb = new SummaryDb([11=>insc()]);
$blankPaymentProcessor = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($missingPayment),$blankPaymentWeb,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository())
);
conflict(fn()=>$blankPaymentProcessor->process(new SummarySifDb(false),[]),'blank SIF payment UUID blocks legacy write');
check($blankPaymentWeb->inscriptions[11]['OBSERVACIONS']==='Earlier note','No WEB mutation with blank UUID_PAYMENT');
$invalidInvoice = $settlement;
$invalidInvoice['uuid_factura'] = 1234; // Inner result is not a string UUID.
$invalidInvoiceWeb = new SummaryDb([11=>insc()]);
$invalidInvoiceProcessor = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($invalidInvoice),$invalidInvoiceWeb,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository())
);
conflict(fn()=>$invalidInvoiceProcessor->process(new SummarySifDb(false),[]),'non-string SIF invoice UUID blocks legacy write');
check($invalidInvoiceWeb->inscriptions[11]['OBSERVACIONS']==='Earlier note','No WEB mutation with non-string UUID_FACTURA');
// Valid fiscal result cannot write summaries with the legacy reader or
// without an explicitly injected summary PDO.
$missingWriterReader = new SummaryDb([11=>insc()]);
$missingWriter = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($settlement),$missingWriterReader,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository())
);
conflict(fn()=>$missingWriter->process(new SummarySifDb(false),[]),
    'Redsys callback summary without dedicated writer remains unavailable',503);
check($missingWriterReader->inscriptions[11]['OBSERVACIONS']==='Earlier note',
    'Writer absent: no WEB summary mutation');

$settledShared = [
    'ok' => true, 'uuid_factura' => $uuid,
    'uuid_payment' => '22222222-2222-4222-8222-222222222222',
    'shared_receipt_sync' => ['source_type' => 'INSCRIPCIO', 'source_id' => 11],
];
$sharedBeforeWriter = new SummaryDb([11=>insc()]);
$sharedWithoutWriter = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($settledShared), $sharedBeforeWriter,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository())
);
conflict(fn() => $sharedWithoutWriter->process(new SummarySifDb(false),
    ['SOURCE_TYPE' => 'SHARED_RECEIPT']),
    'Shared receipt refuses missing summary writer before commercial projection', 503);
check($sharedBeforeWriter->locks === []
    && $sharedBeforeWriter->inscriptions[11]['OBSERVACIONS'] === 'Earlier note',
    'Shared receipt never touches WEB commercial rows before writer preflight');

$withdrawnBeforeWriter = new SummaryDb([11=>insc()]);
$withdrawnWithoutWriter = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($settlement + ['no_new_invoice' => true]), $withdrawnBeforeWriter,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository())
);
conflict(fn() => $withdrawnWithoutWriter->process(new SummarySifDb(false),
    ['SOURCE_TYPE' => 'WITHDRAWN_COURSE_DEBT']),
    'Withdrawn course debt refuses missing writer before commercial projection', 503);
check($withdrawnBeforeWriter->locks === []
    && $withdrawnBeforeWriter->inscriptions[11]['OBSERVACIONS'] === 'Earlier note',
    'Withdrawn debt leaves WEB commercial state untouched if writer is missing');

$sharedAlias = new SummaryDb([11=>insc()]);
$sharedUnsafe = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($settledShared), $sharedAlias,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository()),
    null, null, $sharedAlias
);
conflict(fn() => $sharedUnsafe->process(new SummarySifDb(false),
    ['SOURCE_TYPE' => 'SHARED_RECEIPT']),
    'Shared receipt rejects summary writer aliased to reader before projection');
check($sharedAlias->locks === [], 'Aliased writer does not enter shared monetary projection');

$activeSummaryWriter = new SummaryDb([11=>insc()]);
$activeSummaryWriter->beginTransaction();
$activeWriterReader = new SummaryDb([11=>insc()]);
$activeWriterProcessor = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($settledShared), $activeWriterReader,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository()),
    null, null, $activeSummaryWriter
);
conflict(fn() => $activeWriterProcessor->process(new SummarySifDb(false),
    ['SOURCE_TYPE' => 'SHARED_RECEIPT']),
    'Already-transactional summary writer is rejected before commercial projection');
check($activeWriterReader->locks === []
    && $activeWriterReader->inscriptions[11]['OBSERVACIONS'] === 'Earlier note',
    'Writer with active transaction cannot cause a partial monetary WEB update');
$activeSummaryWriter->rollBack();

$sameReader = new SummaryDb([11=>insc()]);
$unsafeWriter = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($settlement),$sameReader,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository()),
    null,null,$sameReader
);
conflict(fn()=>$unsafeWriter->process(new SummarySifDb(false),[]),
    'Redsys summary may not reuse the read-only snapshot PDO');
check($sameReader->inscriptions[11]['OBSERVACIONS']==='Earlier note',
    'Reused reader cannot mutate summaries');
$completedSif = new SummaryDb([11=>insc()]);
$completedWriter = new SummaryDb([11=>insc()]);
$completedProcessor = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
    new SummarySifProcessor($settlement),$completedSif,
    new \Prisma\Sif\Service\LegacySyncService(new LegacySyncRepository()),
    null,null,$completedWriter
);
$completed = $completedProcessor->process(new SummarySifDb(false),[]);
check(($completed['legacy_sync_executed']??false)===true,'Committed SIF result projected');
check(str_contains($completedWriter->inscriptions[11]['OBSERVACIONS'],$uuid),'SIF summary persisted on writer, not reader');
check($completedSif->inscriptions[11]['OBSERVACIONS']==='Earlier note',
    'Commercial read-only PDO remains unchanged by summary projection');
echo "[PASS] successful committed SIF projects summary\n";
echo "UC-047 no-DB verifier tests: PASS\n";
