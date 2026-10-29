<?php

declare(strict_types=1);

// Explicit collaborators are stubs; the production handoff and SifException
// come from the exact GitHub source. No F1, bank, SQL or SMTP operations.
namespace Prisma\Sif\Service {
    final class ManualFirstFractionTrustedReceiptGate {
        public bool $fail = false;
        public bool $bad = false;
        public bool $commitAndRestart = false;
        public bool $configuredSource = true;
        public ?string $databaseDuringGate = null;
        public function assertConfiguredIndependentEvidenceSource(): void {
            if (!$this->configuredSource) {
                throw \Prisma\Sif\Exception\SifException::unavailable('No independent receipt verifier');
            }
        }
        public function prepareApprovedFiscalFromFrozenScope(
            \PDO $db, array $scope, array $receipt, array $fiscal
        ): array {
            $db->log[] = 'gate';
            if ($this->databaseDuringGate !== null) {
                $db->databaseName = $this->databaseDuringGate;
            }
            if ($this->commitAndRestart) {
                $db->commit();
                $db->beginTransaction();
            }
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
        public bool $commitAndRestart = false;
        public function requireAuthorizedActor(array $actor, string $env): array {
            if (($actor['authenticated_internal'] ?? false) !== true
                || ($actor['actor_id'] ?? '') === ''
                || !is_array($actor['roles'] ?? null)
                || !in_array('FACTURACIO', $actor['roles'], true)) {
                throw \Prisma\Sif\Exception\SifException::forbidden('Unauthenticated fiscal caller');
            }
            return ['actor_id'=>$actor['actor_id'], 'environment'=>$env];
        }
        public function append(\PDO $db, array $prepared, array $issued, array $actor, string $env): string {
            $db->log[] = 'audit';
            if ($this->commitAndRestart) { $db->commit(); $db->beginTransaction(); }
            if ($this->fail) throw new \RuntimeException('fiscal audit not durable');
            return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        }
    }
    final class ManualFirstFractionAtomicPostcondition {
        public bool $fail = false;
        public bool $verified = true;
        public bool $commitAndRestart = false;
        public function assertPersisted(\PDO $db, array $prepared, array $issued): array {
            $db->log[] = 'verify';
            if ($this->commitAndRestart) { $db->commit(); $db->beginTransaction(); }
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
        public bool $throwCommit = false;
        public bool $failBegin = false;
        public bool $throwBegin = false;
        public bool $beginOutcomeOpen = false;
        public bool $failSavepoint = false;
        public bool $throwSavepoint = false;
        public bool $failRollback = false;
        public bool $returnFalseRollback = false;
        public bool $savepoint = false;
        public string $driver = 'mysql';
        public string $databaseName = 'sif_test';
        public bool $unreadableTarget = false;
        public array $log = [];
        public function __construct() {}
        public function inTransaction(): bool { return $this->tx; }
        public function getAttribute(int $attribute): mixed {
            if ($attribute !== \PDO::ATTR_DRIVER_NAME) throw new \RuntimeException('Unexpected PDO attribute');
            return $this->driver;
        }
        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false {
            if ($this->unreadableTarget) throw new \PDOException('private DB details');
            if ($query !== 'SELECT DATABASE()') throw new \RuntimeException('Unexpected fiscal database lookup');
            return new Uc023DbNameStatement($this->databaseName);
        }
        public function beginTransaction(): bool {
            $this->log[]='begin';
            if ($this->throwBegin) {
                $this->tx = $this->beginOutcomeOpen;
                throw new \PDOException('private connection details');
            }
            if ($this->failBegin) return false;
            $this->tx=true;
            return true;
        }
        public function exec(string $statement): int|false {
            if ($statement === 'SAVEPOINT sif_uc023_atomic_owner') {
                $this->log[]='savepoint';
                if (!$this->tx) throw new \PDOException('no transaction');
                if ($this->throwSavepoint) throw new \PDOException('private savepoint details');
                if ($this->failSavepoint) return false;
                $this->savepoint=true;
                return 0;
            }
            if ($statement === 'RELEASE SAVEPOINT sif_uc023_atomic_owner') {
                $this->log[]='release';
                if (!$this->tx || !$this->savepoint) throw new \PDOException('unknown savepoint');
                $this->savepoint=false;
                return 0;
            }
            throw new \RuntimeException('Unexpected transaction statement');
        }
        public function commit(): bool {
            $this->log[]='commit';
            $this->savepoint=false;
            if ($this->throwCommit) throw new \PDOException('private commit transport error');
            if ($this->failCommit) { $this->tx=false; return false; }
            $this->tx=false;
            return true;
        }
        public function rollBack(): bool {
            $this->log[]='rollback';
            if ($this->failRollback) throw new \RuntimeException('rollback state uncertain');
            if ($this->returnFalseRollback) return false;
            $this->tx=false;
            return true;
        }
    }
    final class Uc023DbNameStatement extends \PDOStatement {
        public function __construct(private string $databaseName) {}
        public function fetchColumn(int $column = 0): mixed { return $this->databaseName; }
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
        return [$gateway->execute($db,$gate,[],[],[],
            ['authenticated_internal'=>true,'actor_id'=>'sif-test-internal','roles'=>['FACTURACIO']],$writer),$db];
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
            if($db->log!==['begin','savepoint','gate','release','savepoint','writer','release','savepoint','audit','verify','release','commit']
                ||$out['audit_evidence_verified']!==true
                ||$out['atomic_fiscal_postcondition']!=='FISCAL_LEDGER_RECONCILED_WITHIN_TRANSACTION')throw new \RuntimeException('Invalid atomic sequence');
        });
        uc023HandoffCheck('gate exception causes one rollback',static function():void {
            $parts=uc023HandoffFixture();$parts[1]->fail=true;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if($parts[0]->log!==['begin','savepoint','gate','release','rollback'])throw new \RuntimeException('Broken evidence rollback');
        });
        uc023HandoffCheck('unapproved gate cannot reach writer',static function():void {
            $parts=uc023HandoffFixture();$parts[1]->bad=true;
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts));
            if($parts[0]->log!==['begin','savepoint','gate','release','rollback'])throw new \RuntimeException('Unapproved fiscal gate escaped');
        });
        uc023HandoffCheck('canonical fiscal writer failure rolls back',static function():void {
            $parts=uc023HandoffFixture();
            uc023HandoffReject(static fn()=>uc023HandoffRun($parts,static function(\PDO $db):array {
                $db->log[]='writer';throw new \RuntimeException('fiscal writer failed');
            }));
            if($parts[0]->log!==['begin','savepoint','gate','release','savepoint','writer','release','rollback'])throw new \RuntimeException('Partial fiscal writer escaped');
        });
        uc023HandoffCheck('issuer cannot override verified postcommit audit status',static function():void {
            [$out,$db]=uc023HandoffRun(uc023HandoffFixture(),
                static function(\PDO $db):array {
                    $db->log[]='writer';
                    return [
                        'ok'=>true,
                        'uuid_payment'=>'22222222-2222-4222-8222-222222222222',
                        'audit_evidence_verified'=>false,
                        'atomic_fiscal_postcondition'=>'FORGED_BY_CALLBACK',
                    ];
                });
            if (($out['audit_evidence_verified']??null)!==true
                || ($out['atomic_fiscal_postcondition']??null)!=='FISCAL_LEDGER_RECONCILED_WITHIN_TRANSACTION'
                || end($db->log)!=='commit') {
                throw new \RuntimeException('Untrusted callback overrode verified commit result');
            }
        });
        uc023HandoffCheck('audit COMMIT and restart is rejected before postcondition',static function():void {
            $parts=uc023HandoffFixture();$parts[2]->commitAndRestart=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503
                    || in_array('verify',$parts[0]->log,true)
                    || count(array_filter($parts[0]->log,fn($x)=>$x==='writer'))!==1) {
                    throw new \RuntimeException('Accepted second audit transaction');
                }
                return;
            }
            throw new \RuntimeException('Audit escaped original transaction');
        });
        uc023HandoffCheck('audit COMMIT then THROW must demand reconciliation, not retry',static function():void {
            $parts=uc023HandoffFixture();
            $parts[2]->commitAndRestart=true;
            $parts[2]->fail=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503
                    || !str_contains($e->getMessage(),'reconcile')
                    || count(array_filter($parts[0]->log,fn($x)=>$x==='writer'))!==1) {
                    throw new \RuntimeException('Audit COMMIT/THROW hid a possibly settled payment');
                }
                return;
            }
            throw new \RuntimeException('Audit COMMIT/THROW accepted');
        });
        uc023HandoffCheck('postcondition COMMIT then THROW must demand reconciliation',static function():void {
            $parts=uc023HandoffFixture();
            $parts[3]->commitAndRestart=true;
            $parts[3]->fail=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503
                    || !str_contains($e->getMessage(),'reconcile')
                    || count(array_filter($parts[0]->log,fn($x)=>$x==='writer'))!==1) {
                    throw new \RuntimeException('Postcondition COMMIT/THROW hid a possibly settled payment');
                }
                return;
            }
            throw new \RuntimeException('Postcondition COMMIT/THROW accepted');
        });
        uc023HandoffCheck('postcondition COMMIT and restart cannot become a success',static function():void {
            $parts=uc023HandoffFixture();$parts[3]->commitAndRestart=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503
                    || count(array_filter($parts[0]->log,fn($x)=>$x==='writer'))!==1) {
                    throw new \RuntimeException('Postcondition caused unsafe second writer');
                }
                return;
            }
            throw new \RuntimeException('Postcondition replaced original transaction');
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
        uc023HandoffCheck('callback COMMIT followed by new transaction is detected by vanished savepoint', static function(): void {
            $parts=uc023HandoffFixture();
            try {
                uc023HandoffRun($parts, static function(\PDO $db):array {
                    $db->log[]='writer'; $db->commit(); $db->beginTransaction(); return ['ok'=>true];
                });
            } catch (SifException $e) {
                if ($e->getCode() !== 503) throw $e;
                if (in_array('audit',$parts[0]->log,true)) throw new \RuntimeException('Audited after callback committed');
                return;
            }
            throw new \RuntimeException('Unexpectedly accepted writer transaction replacement');
        });
        uc023HandoffCheck('commit exception is sanitized as ambiguous and never retried', static function(): void {
            $parts=uc023HandoffFixture(); $parts[0]->throwCommit=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503 || str_contains($e->getMessage(),'private')) throw $e;
                if (count(array_filter($parts[0]->log,fn($x)=>$x==='writer'))!==1) throw new \RuntimeException('Duplicated financial writer');
                return;
            }
            throw new \RuntimeException('Commit error did not require reconciliation');
        });
        uc023HandoffCheck('begin transaction exception is sanitized before any writer', static function(): void {
            $parts=uc023HandoffFixture(); $parts[0]->throwBegin=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503 || in_array('writer',$parts[0]->log,true)) throw $e;
                return;
            }
            throw new \RuntimeException('Begin failed open');
        });
        uc023HandoffCheck('begin transaction false is unavailable and writes nothing', static function(): void {
            $parts=uc023HandoffFixture(); $parts[0]->failBegin=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503 || $parts[0]->log!==['begin']) throw $e;
                return;
            }
            throw new \RuntimeException('Begin false accepted');
        });
        uc023HandoffCheck('BEGIN transport ambiguity closes a still-open transaction before returning', static function():void {
            $parts=uc023HandoffFixture();$parts[0]->throwBegin=true;$parts[0]->beginOutcomeOpen=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if($e->getCode()!==503 || $parts[0]->tx || $parts[0]->log!==['begin','rollback']) throw new \RuntimeException('Unsafe BEGIN outcome');
                return;
            }
            throw new \RuntimeException('BEGIN uncertainty accepted');
        });
        uc023HandoffCheck('SAVEPOINT error cannot reach the fiscal issuer', static function():void {
            $parts=uc023HandoffFixture();$parts[0]->throwSavepoint=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503 || in_array('writer',$parts[0]->log,true)
                    || end($parts[0]->log)!=='rollback') throw new \RuntimeException('Unanchored writer');
                return;
            }
            throw new \RuntimeException('SAVEPOINT failure accepted');
        });
        uc023HandoffCheck('SAVEPOINT false cannot reach the fiscal issuer', static function():void {
            $parts=uc023HandoffFixture();$parts[0]->failSavepoint=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503 || in_array('writer',$parts[0]->log,true)
                    || end($parts[0]->log)!=='rollback') throw new \RuntimeException('Unanchored writer');
                return;
            }
            throw new \RuntimeException('SAVEPOINT false accepted');
        });
        uc023HandoffCheck('rollback returned false is never treated as a successful rollback', static function():void {
            $parts=uc023HandoffFixture();$parts[1]->fail=true;$parts[0]->returnFalseRollback=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) { if ($e->getCode()===503) return; throw $e; }
            throw new \RuntimeException('Failed rollback misreported');
        });
        uc023HandoffCheck('untrusted actor is rejected before any transaction or writer', static function():void {
            $parts=uc023HandoffFixture();
            $gateway=new ManualFirstFractionAtomicHandoff($parts[2],$parts[3]);
            try { $gateway->execute($parts[0],$parts[1],[],[],[],
                ['authenticated_internal'=>false,'actor_id'=>'unauthorized'],
                static function(\PDO $db):array {$db->log[]='writer';return ['ok'=>true];}); }
            catch (SifException $e) {
                if ($e->getCode()!==403 || $parts[0]->log!==[]) throw new \RuntimeException('Untrusted actor reached fiscal writer');
                return;
            }
            throw new \RuntimeException('Untrusted actor was accepted');
        });
        uc023HandoffCheck('unconfigured independent source never opens fiscal transaction', static function():void {
            $parts=uc023HandoffFixture();$parts[1]->configuredSource=false;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503 || $parts[0]->log!==[]) throw new \RuntimeException('Injected evidence reader reached writer');
                return;
            }
            throw new \RuntimeException('Unconfigured evidence reader accepted');
        });
        uc023HandoffCheck('missing signed role list cannot invoke fiscal writer', static function():void {
            $parts=uc023HandoffFixture();
            $gateway=new ManualFirstFractionAtomicHandoff($parts[2],$parts[3]);
            try { $gateway->execute($parts[0],$parts[1],[],[],[],
                ['authenticated_internal'=>true,'actor_id'=>'sif-test-internal'],
                static function(\PDO $db):array {$db->log[]='writer';return ['ok'=>true];}); }
            catch (SifException $e) {
                if ($e->getCode()!==403 || $parts[0]->log!==[]) throw new \RuntimeException('Unauthenticated roles reached fiscal writer');
                return;
            }
            throw new \RuntimeException('Missing role list accepted');
        });
        uc023HandoffCheck('evidence gate COMMIT/restart is rejected before invoking writer', static function():void {
            $parts=uc023HandoffFixture();$parts[1]->commitAndRestart=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503 || in_array('writer',$parts[0]->log,true)
                    || in_array('audit',$parts[0]->log,true)) throw new \RuntimeException('Writer called after evidence transaction restart');
                return;
            }
            throw new \RuntimeException('Gate transaction restart was not detected');
        });
        uc023HandoffCheck('wrong SIF database target blocks fiscal transaction', static function():void {
            $parts=uc023HandoffFixture();$parts[0]->databaseName='factures';
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==409 || $parts[0]->log!==[]) throw $e;
                return;
            }
            throw new \RuntimeException('Production SIF database accepted by test environment');
        });
        uc023HandoffCheck('non-MySQL driver is refused before any transaction', static function():void {
            $parts=uc023HandoffFixture();$parts[0]->driver='sqlite';
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==409 || $parts[0]->log!==[]) throw $e;
                return;
            }
            throw new \RuntimeException('Non-MySQL writer accepted');
        });
        uc023HandoffCheck('database lookup exception is sanitized', static function():void {
            $parts=uc023HandoffFixture();$parts[0]->unreadableTarget=true;
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==503 || str_contains($e->getMessage(),'private') || $parts[0]->log!==[]) throw $e;
                return;
            }
            throw new \RuntimeException('Unreadable database target accepted');
        });
        uc023HandoffCheck('evidence reader changing selected SIF database is refused prewriter', static function():void {
            $parts=uc023HandoffFixture();$parts[1]->databaseDuringGate='factures';
            try { uc023HandoffRun($parts); }
            catch (SifException $e) {
                if ($e->getCode()!==409 || in_array('writer',$parts[0]->log,true)
                    || end($parts[0]->log)!=='rollback') throw new \RuntimeException('Wrong database reached fiscal issuer');
                return;
            }
            throw new \RuntimeException('Evidence reader changed SIF database');
        });
        uc023HandoffCheck('canonical writer changing selected SIF database is rolled back', static function():void {
            $parts=uc023HandoffFixture();
            try { uc023HandoffRun($parts, static function(\PDO $db):array {
                $db->log[]='writer'; $db->databaseName='factures'; return ['ok'=>true];
            }); }
            catch (SifException $e) {
                if ($e->getCode()!==409 || in_array('audit',$parts[0]->log,true)
                    || end($parts[0]->log)!=='rollback') throw new \RuntimeException('Wrong database committed');
                return;
            }
            throw new \RuntimeException('Writer switched fiscal database silently');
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
    exit($fail===0 && $pass===35 ? 0 : 1);
}
