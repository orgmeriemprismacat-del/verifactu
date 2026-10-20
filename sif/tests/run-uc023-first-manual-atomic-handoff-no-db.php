<?php

declare(strict_types=1);

// Explicit collaborators are stubs; the production handoff and SifException
// come from the exact GitHub source. No F1, bank, SQL or SMTP operations.
namespace Prisma\Sif\Service {
    final class ManualFirstFractionTrustedReceiptGate {
        public bool $fail = false;
        public bool $bad = false;
        public function prepareApprovedFiscalFromFrozenScope(
            \PDO $db, array $scope, array $receipt, array $fiscal
        ): array {
            $db->log[] = 'gate';
            if ($this->fail) throw new \RuntimeException('source attestation unavailable');
            return [
                'status' => $this->bad ? 'NOT_APPROVED' : 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED',
                'requires_atomic_issuer' => true,
                'invoice_payload' => ['type' => 'F1'],
                'evidence_id' => '11111111-1111-4111-8111-111111111111',
            ];
        }
    }
    final class ManualFirstFractionEvidenceAuditRecorder {
        public bool $fail = false;
        public function append(\PDO $db, array $prepared, array $issued, array $actor, string $env): string {
            $db->log[] = 'audit';
            if ($this->fail) throw new \RuntimeException('fiscal audit not durable');
            return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        }
    }
    final class ManualFirstFractionAtomicPostcondition {
        public bool $fail = false;
        public bool $verified = true;
        public function assertPersisted(\PDO $db, array $prepared, array $issued): array {
            $db->log[] = 'verify';
            if ($this->fail) throw new \RuntimeException('fiscal CHARGE/lot incomplete');
            return [
                'durable_evidence_audit_verified' => $this->verified,
                'postcondition' => 'FISCAL_LEDGER_RECONCILED_WITHIN_TRANSACTION'
            ];
        }
    }
}
namespace {
    require __DIR__ . '/../src/autoload.php';
    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\ManualFirstFractionAtomicHandoff;
    use Prisma\Sif\Service\ManualFirstFractionTrustedReceiptGate;
    use Prisma\Sif\Service\ManualFirstFractionEvidenceAuditRecorder;
    use Prisma\Sif\Service\ManualFirstFractionAtomicPostcondition;

    final class Uc023HandoffFakePdo extends \PDO {
        public bool $tx = false;
        public bool $failCommit = false;
        public bool $failRollback = false;
        public array $log = [];
        public function __construct() {}
        public function inTransaction(): bool { return $this->tx; }
        public function beginTransaction(): bool { $this->log[]='begin'; $this->tx=true; return true; }
        public function commit(): bool {
            $this->log[]='commit';
            if ($this->failCommit) { $this->tx=false; return false; }
            $this->tx=false;
            return true;
        }
        public function rollBack(): bool {
            $this->log[]='rollback';
            if ($this->failRollback) throw new \RuntimeException('rollback state uncertain');
            $this->tx=false;
            return true;
        }
    }
    function uc023HandoffFixture(): array {
        return [
            new Uc023HandoffFakePdo(),
            new ManualFirstFractionTrustedReceiptGate(),
            new ManualFirstFractionEvidenceAuditRecorder(),
            new ManualFirstFractionAtomicPostcondition()
        ];
    }
    function uc023HandoffRun(array $parts, ?\Closure $writer = null): array {
        [$db,$gate,$audit,$postcondition]=$parts;
        $writer ??= static function(\PDO $tx, array $payload, array $prepared): array {
            $tx->log[]='writer';
            if (!$tx->inTransaction() || $payload['type']!=='F1') throw new \RuntimeException('issuer not in canonical transaction');
            return ['ok'=>true,'uuid_payment'=>'22222222-2222-4222-8222-222222222222'];
        };
        $gateway = new ManualFirstFractionAtomicHandoff($audit,$postcondition);
        return [$gateway->execute($db,$gate,[],[],[],[],$writer),$db];
    }
    function uc023HandoffReject(callable $fn): void {
        try { $fn(); } catch (\Throwable $error) { return; }
        throw new \RuntimeException('Expected handoff failure');
    }
    $pass=$fail=0;
    function uc023HandoffCheck(string $label,callable $fn): void {
        global $pass,$fail;
        try{$fn();++$pass;echo "PASS $label\n";}
        catch(\Throwable $e){++$fail;fwrite(STDERR,"FAIL $label: {$e->getMessage()}\n");}
    }
    $priorEnv=getenv('SIF_ENV');
    $priorFlag=getenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED');
    try {
        putenv('SIF_ENV=test');
        putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED=1');
        uc023HandoffCheck('single issuer, audit, read-only postcondition and COMMIT',static function():void {
            [$out,$db]=uc023HandoffRun(uc023HandoffFixture());
            if($db->log!==['begin','gate','writer','audit','verify','commit']
                ||$out['audit_evidence_verified']!==true
                ||$out['atomic_fiscal_postcondition']!=='FISCAL_LEDGER_RECONCILED_WITHIN_TRANSACTION')throw new \RuntimeException('Invalid atomic sequence');
        });
        uc023HandoffCheck('gate exception causes one rollback',static function():void {
            $parts=uc023HandoffFixture();$parts[1]->fail=true;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if($parts[0]->log!==['begin','gate','rollback'])throw new \RuntimeException('Broken evidence rollback');
        });
        uc023HandoffCheck('unapproved gate cannot reach writer',static function():void {
            $parts=uc023HandoffFixture();$parts[1]->bad=true;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if($parts[0]->log!==['begin','gate','rollback'])throw new \RuntimeException('Unapproved fiscal gate escaped');
        });
        uc023HandoffCheck('canonical fiscal writer failure rolls back',static function():void {
            $parts=uc023HandoffFixture();
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts,static function(\PDO $db):array {
                $db->log[]='writer';throw new \RuntimeException('fiscal writer failed');
            }));
            if($parts[0]->log!==['begin','gate','writer','rollback'])throw new \RuntimeException('Partial fiscal writer escaped');
        });
        uc023HandoffCheck('audit failure rolls back ledger',static function():void {
            $parts=uc023HandoffFixture();$parts[2]->fail=true;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if(end($parts[0]->log)!=='rollback')throw new \RuntimeException('Missing audit rollback');
        });
        uc023HandoffCheck('incomplete fiscal money record blocks COMMIT',static function():void {
            $parts=uc023HandoffFixture();$parts[3]->fail=true;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if(end($parts[0]->log)!=='rollback')throw new \RuntimeException('Unreconciled fiscal money committed');
        });
        uc023HandoffCheck('evidence not durably linked blocks COMMIT',static function():void {
            $parts=uc023HandoffFixture();$parts[3]->verified=false;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if(end($parts[0]->log)!=='rollback')throw new \RuntimeException('Unlinked evidence committed');
        });
        uc023HandoffCheck('nested transaction cannot be used as an issuer',static function():void {
            $parts=uc023HandoffFixture();$parts[0]->tx=true;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if($parts[0]->log!==[])throw new \RuntimeException('Nested transaction mutated');
        });
        uc023HandoffCheck('callback COMMIT escape is rejected without replay',static function():void {
            $parts=uc023HandoffFixture();
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts,static function(\PDO $db):array{
                $db->log[]='writer';$db->commit();return ['ok'=>true];
            }));
            if(count(array_filter($parts[0]->log,fn($x)=>$x==='writer'))!==1)throw new \RuntimeException('Retried ambiguous writer');
        });
        uc023HandoffCheck('ambiguous COMMIT result cannot be called success',static function():void {
            $parts=uc023HandoffFixture();$parts[0]->failCommit=true;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if(end($parts[0]->log)!=='commit')throw new \RuntimeException('Unexpected second payment attempt');
        });
        uc023HandoffCheck('rollback uncertainty requires reconciliation',static function():void {
            $parts=uc023HandoffFixture();$parts[0]->failRollback=true;$parts[1]->fail=true;
            try { uc023HandoffRun($parts); }
            catch(SifException $e) { if($e->getCode()===503) return; throw $e; }
            throw new \RuntimeException('Uncertain rollback was hidden');
        });
        uc023HandoffCheck('private atomic feature OFF refuses even opening transaction',static function():void {
            putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED');
            $parts=uc023HandoffFixture();
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if($parts[0]->log!==[])throw new \RuntimeException('Feature OFF opened transaction');
            putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED=1');
        });
        uc023HandoffCheck('production is never authorized',static function():void {
            putenv('SIF_ENV=production');
            $parts=uc023HandoffFixture();
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if($parts[0]->log!==[])throw new \RuntimeException('PROD opened manual first F1');
            putenv('SIF_ENV=test');
        });
    } finally {
        if($priorEnv===false)putenv('SIF_ENV');else putenv('SIF_ENV='.$priorEnv);
        if($priorFlag===false)putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED');else putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED='.$priorFlag);
    }
    printf("UC023 first manual atomic owner handoff: %d PASS / %d FAIL\n",$pass,$fail);
    exit($fail===0 && $pass===13 ? 0 : 1);
}
