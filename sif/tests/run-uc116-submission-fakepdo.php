<?php

declare(strict_types=1);

/** UC-116 SIF metadata contract in isolated fake PDO; NO MySQL/HTTP/SMTP. */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
use Prisma\Sif\Service\DiscountEvidenceSubmissionService;

final class Uc116FakeDb extends PDO
{
    public array $validations = [];
    public array $evidences = [];
    private bool $active = false;
    private array $snapshot = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    public ?Closure $afterCommit = null;

    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool
    {
        if ($this->active) throw new RuntimeException('nested transaction');
        $this->snapshot = $this->evidences;
        $this->active = true;
        return true;
    }
    public function commit(): bool { if (!$this->active) throw new RuntimeException('not in transaction'); $this->active=false; $this->commits++; if ($this->afterCommit !== null) { $hook=$this->afterCommit; $this->afterCommit=null; $hook($this); } return true; }
    public function rollBack(): bool { if (!$this->active) throw new RuntimeException('not in transaction'); $this->evidences=$this->snapshot;$this->active=false;$this->rollbacks++;return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc116FakeStmt($this, trim($query));
    }
}

final class Uc116FakeStmt extends PDOStatement
{
    private array|false $result = false;
    private int $affected = 0;
    public function __construct(private Uc116FakeDb $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $p = $params ?? [];
        $sql = preg_replace('/\s+/', ' ', $this->sql);
        if (str_contains($sql, 'FROM discount_validation WHERE UUID_VALIDATION=')) {
            $this->result = $this->db->validations[(string) $p[0]] ?? false;
        } elseif (str_contains($sql, 'FROM discount_evidence WHERE UPLOAD_IDEMPOTENCY_KEY=')) {
            $this->result = false;
            foreach ($this->db->evidences as $r) {
                if ($r['UPLOAD_IDEMPOTENCY_KEY'] === $p[0]) { $this->result=$r;break; }
            }
        } elseif (str_contains($sql, 'FROM discount_evidence WHERE UUID_VALIDATION=? AND CONTENT_HASH=?')) {
            $this->result = false;
            foreach ($this->db->evidences as $r) {
                if ($r['UUID_VALIDATION'] === $p[0] && $r['CONTENT_HASH'] === $p[1]) { $this->result=$r;break; }
            }
        } elseif (str_contains($sql, 'FROM discount_evidence WHERE UUID_EVIDENCE=')) {
            $this->result = $this->db->evidences[$p[0]] ?? false;
        } elseif (str_starts_with($sql, 'INSERT INTO discount_evidence')) {
            if (!$this->db->inTransaction()) throw new RuntimeException('insert outside tx');
            foreach ($this->db->evidences as $r) {
                if ($r['UPLOAD_IDEMPOTENCY_KEY'] === $p[10]
                    || ($r['UUID_VALIDATION'] === $p[1] && $r['CONTENT_HASH'] === $p[4])) {
                    throw new RuntimeException('duplicate fake unique key');
                }
            }
            $this->db->evidences[$p[0]] = [
                'UUID_EVIDENCE' => $p[0], 'UUID_VALIDATION' => $p[1],
                'EVIDENCE_TYPE' => $p[2], 'STORAGE_REF' => $p[3],
                'CONTENT_HASH' => $p[4], 'MIME_TYPE' => $p[5],
                'SIZE_BYTES' => $p[6], 'ACCESS_CLASSIFICATION' => 'RESTRICTED',
                'PURPOSE_CODE' => $p[7], 'RETENTION_POLICY_CODE' => $p[8],
                'DELETE_AFTER' => null, 'DELETED_AT' => null, 'DELETION_PROOF_HASH' => null,
                'UPLOADED_BY' => $p[9],
                'STORAGE_STATUS' => 'PREPARED', 'UPLOAD_IDEMPOTENCY_KEY' => $p[10],
            ];
            $this->affected = 1;
        } elseif (str_starts_with($sql, "UPDATE discount_evidence SET STORAGE_STATUS='READY'")) {
            if (!$this->db->inTransaction()) throw new RuntimeException('ready update outside tx');
            $this->affected = 0;
            $r = &$this->db->evidences[$p[0]];
            if (isset($r) && in_array($r['STORAGE_STATUS'], ['PREPARED','FAILED'], true)) {
                $r['STORAGE_STATUS']='READY';$this->affected=1;
            }
            unset($r);
        } elseif (str_starts_with($sql, "UPDATE discount_evidence SET STORAGE_STATUS='FAILED'")) {
            $this->affected = 0;
            $r = &$this->db->evidences[$p[0]];
            if (isset($r) && in_array($r['STORAGE_STATUS'], ['PREPARED','FAILED'], true)) {
                $r['STORAGE_STATUS']='FAILED';$this->affected=1;
            }
            unset($r);
        } else {
            throw new RuntimeException('Unhandled UC116 SQL contract: ' . $sql);
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->result; }
    public function rowCount(): int { return $this->affected; }
}

$base = sys_get_temp_dir() . '/uc116-db-fake-' . bin2hex(random_bytes(7));
$private = $base . '/private';
$public = $base . '/public';
mkdir($base, 0700);mkdir($private, 0700);mkdir($public, 0755);
$pdf = $base . '/synthetic.pdf';
$pdfAlt = $base . '/alt.pdf';
file_put_contents($pdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
file_put_contents($pdfAlt, "%PDF-1.4\n1 0 obj\n<< /Type /Pages >>\nendobj\n%%EOF\n");
$validation = 'aaaaaaa1-1234-4234-8234-123456789abc';
$validation2 = 'aaaaaaa2-1234-4234-8234-123456789abc';
$db = new Uc116FakeDb();
foreach ([$validation, $validation2] as $v) {
    $db->validations[$v] = [
        'UUID_VALIDATION'=>$v, 'UUID_OPERATION'=>'op:1',
        'SUBJECT_PARTY_KEY'=>'subject:1', 'DISCOUNT_TYPE'=>'5', 'STATUS'=>'PENDING'
    ];
}
$store = new DiscountEvidencePrivateStorage($private, $public, 1024, ['application/pdf']);
$service = new DiscountEvidenceSubmissionService(new UuidGenerator(), $store, ['5','6','7','8'], '3MONTHS_AFTER_MANUAL_DECISION');
$pass=0;$fail=0;

function checkUc116(string $label, callable $cb): void
{
    global $pass,$fail;
    try { $cb(); echo "PASS {$label}\n"; $pass++; }
    catch (Throwable $e) { echo "FAIL {$label}: {$e->getMessage()}\n"; $fail++; }
}
function ensureUc116(bool $value): void { if (!$value) throw new RuntimeException('assertion failed'); }
function rejectsUc116(callable $f,int $status): void
{
    try {$f();} catch(SifException $e) {ensureUc116($e->getCode()===$status);return;}
    throw new RuntimeException('expected error not thrown');
}
function removeUc116(string $path): void
{
    if (is_link($path)||is_file($path)) {unlink($path);return;}
    if (is_dir($path)) {foreach (scandir($path)?:[] as $child) if ($child!=='.'&&$child!=='..') removeUc116($path.'/'.$child); rmdir($path);}
}

try {
    checkUc116('reject missing actor before SQL', static function() use($service,$db,$validation,$pdf):void {
        rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:1','',$pdf,'request-001'),422);
        ensureUc116($db->evidences===[]);
    });
    checkUc116('reject untrusted wrong operation', static function() use($service,$db,$validation,$pdf):void {
        rejectsUc116(static fn()=>$service->submit($db,$validation,'op:alien','subject:1','secretary:1',$pdf,'request-001'),409);
        ensureUc116($db->evidences===[]);
    });
    checkUc116('reject untrusted wrong subject', static function() use($service,$db,$validation,$pdf):void {
        rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:other','secretary:1',$pdf,'request-001'),409);
        ensureUc116($db->evidences===[]);
    });
    checkUc116('reject unapproved discount type', static function() use($service,$db,$validation,$pdf):void {
        $db->validations[$validation]['DISCOUNT_TYPE']='USOC';
        rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdf,'request-001'),409);
        $db->validations[$validation]['DISCOUNT_TYPE']='5';
        ensureUc116($db->evidences===[]);
    });
    checkUc116('reject nonpending validation', static function() use($service,$db,$validation,$pdf):void {
        $db->validations[$validation]['STATUS']='APPROVED';
        rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdf,'request-001'),409);
        $db->validations[$validation]['STATUS']='PENDING';
        ensureUc116($db->evidences===[]);
    });
    $first=[];
    checkUc116('prepare + private store + READY without fiscal effects', static function() use($service,$db,$validation,$pdf,&$first):void {
        $first=$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdf,'request-001');
        ensureUc116($first['storage_status']==='READY' && $first['idempotency_reused']===false);
        ensureUc116(count($db->evidences)===1 && $db->commits===2);
        $row=array_values($db->evidences)[0];
        ensureUc116($row['DELETE_AFTER']===null && $row['ACCESS_CLASSIFICATION']==='RESTRICTED');
        ensureUc116(!array_key_exists('storage_ref',$first));
    });
    checkUc116('same replay does not insert another row', static function() use($service,$db,$validation,$pdf,$first):void {
        $second=$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdf,'request-001');
        ensureUc116($second['idempotency_reused']===true && $second['uuid_evidence']===$first['uuid_evidence']);
        ensureUc116(count($db->evidences)===1);
    });
    checkUc116('new request key with same content reuses validation evidence', static function() use($service,$db,$validation,$pdf,$first):void {
        $second=$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdf,'request-002');
        ensureUc116($second['idempotency_reused']===true && $second['uuid_evidence']===$first['uuid_evidence']);
        ensureUc116(count($db->evidences)===1);
    });
    foreach ([
        'DELETED_AT' => '2026-10-16 10:00:00',
        'DELETION_PROOF_HASH' => str_repeat('a', 64),
        'ACCESS_CLASSIFICATION' => 'PUBLIC',
        'DELETE_AFTER' => '2026-10-16 10:00:00',
    ] as $field => $invalid) {
        checkUc116('replay rejects invalid lifecycle field ' . $field,
            static function() use($service,$db,$validation,$pdf,$first,$field,$invalid):void {
                $id=$first['uuid_evidence']; $saved=$db->evidences[$id];
                $db->evidences[$id][$field]=$invalid;
                $before=$db->evidences;
                try {
                    rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdf,'request-001'),409);
                    ensureUc116($db->evidences===$before);
                } finally { $db->evidences[$id]=$saved; }
            });
    }
    checkUc116('READY replay rechecks a concurrently resolved owner',
        static function() use($service,$db,$validation,$pdf):void {
            $db->afterCommit=static function(Uc116FakeDb $fake) use($validation):void {
                $fake->validations[$validation]['STATUS']='APPROVED';
            };
            try {
                rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdf,'request-001'),409);
            } finally {
                $db->afterCommit=null;
                $db->validations[$validation]['STATUS']='PENDING';
            }
        });
    foreach (['resolved','deleted'] as $transition) {
        checkUc116('READY finalization rejects concurrent ' . $transition,
            static function() use($service,$db,$pdf,$transition):void {
                $v='race:' . $transition;
                $db->validations[$v]=[
                    'UUID_VALIDATION'=>$v,'UUID_OPERATION'=>'op:1',
                    'SUBJECT_PARTY_KEY'=>'subject:1','DISCOUNT_TYPE'=>'5','STATUS'=>'PENDING'
                ];
                $db->afterCommit=static function(Uc116FakeDb $fake) use($v,$transition):void {
                    if ($transition==='resolved') $fake->validations[$v]['STATUS']='APPROVED';
                    else foreach ($fake->evidences as &$e) {
                        if ($e['UUID_VALIDATION']===$v) $e['DELETED_AT']='2026-10-16 10:00:00';
                    }
                };
                try {
                rejectsUc116(static fn()=>$service->submit($db,$v,'op:1','subject:1','secretary:1',$pdf,'request-race-'.$transition),409);
                foreach ($db->evidences as $e) {
                    if ($e['UUID_VALIDATION']===$v) ensureUc116($e['STORAGE_STATUS']==='PREPARED');
                }
                } finally {
                $db->afterCommit=null;
                // Isolate later tests; filesystem bytes are removed by final cleanup.
                foreach ($db->evidences as $id=>$e) if ($e['UUID_VALIDATION']===$v) unset($db->evidences[$id]);
                }
            });
    }
    checkUc116('reused key with changed bytes fails closed', static function() use($service,$db,$validation,$pdfAlt):void {
        rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdfAlt,'request-001'),409);
        ensureUc116(count($db->evidences)===1);
    });
    checkUc116('separate validation never reuses other identity', static function() use($service,$db,$validation2,$pdf):void {
        $other=$service->submit($db,$validation2,'op:1','subject:1','secretary:1',$pdf,'request-003');
        ensureUc116(count($db->evidences)===2 && $other['idempotency_reused']===false);
    });
    checkUc116('failed private write records FAILED but preserves metadata for retry', static function() use($service,$db,$private,$base,$pdfAlt,$validation):void {
        $real=$private.'/discount-evidence';
        $moved=$base.'/preserved';
        rename($real,$moved);
        symlink($moved,$real);
        try {
            rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdfAlt,'request-004'),403);
            $failed=array_values(array_filter($db->evidences,static fn($e)=>$e['UPLOAD_IDEMPOTENCY_KEY']==='request-004'));
            ensureUc116(count($failed)===1 && $failed[0]['STORAGE_STATUS']==='FAILED');
        } finally { unlink($real);rename($moved,$real); }
    });
    checkUc116('retry FAILED metadata writes bytes and reaches READY', static function() use($service,$db,$validation,$pdfAlt):void {
        $r=$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdfAlt,'request-004');
        ensureUc116($r['storage_status']==='READY' && count($db->evidences)===3);
    });
    checkUc116('missing READY private bytes never treated as successful replay', static function() use($service,$db,$validation,$pdf,$private,$first):void {
        $ref='discount-evidence/'.$first['uuid_evidence'].'.bin';
        $path=$private.'/discount-evidence/'.basename($ref);
        unlink($path);
        rejectsUc116(static fn()=>$service->submit($db,$validation,'op:1','subject:1','secretary:1',$pdf,'request-001'),503);
        ensureUc116(count($db->evidences)===3);
    });
} finally {
    removeUc116($base);
}

echo "UC-116 fake PDO submission: {$pass} PASS / {$fail} FAIL (no MySQL/HTTP/SMTP)\n";
exit($fail===0 && $pass>0?0:1);

