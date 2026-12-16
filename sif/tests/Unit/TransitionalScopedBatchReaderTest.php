<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder;
use Prisma\Sif\Service\EnrollmentFundTransferService;
use Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot;
use Prisma\Sif\Service\TransitionalEnrollmentFundTransferGuard as Guard;
use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopePlan as Plan;
use Prisma\Sif\Tests\Support\Assert;

/** Scripted PDO: verify query sequence and fail-closed behavior, not SQL execution. */
final class TransitionalScopedBatchReaderTest
{
    private static function id(int $n):string
    {
        return sprintf('00000000-0000-4000-8000-%012d',$n);
    }

    private function fixture():array
    {
        $lot=self::id(1);$source=self::id(2);$dest=self::id(3);$uuid=self::id(10);
        $proof=[$lot=>['root_movement_uuid'=>$lot,'uuid_payment'=>self::id(4),
            'uuid_factura'=>$source,'line_id'=>9,'root_enrollment_id'=>12,
            'remaining_cents'=>4000,'current_invoice_uuid'=>$source]];
        $proposal=Plan::prepare(12,13,$source,$dest,'scope-reader',3000,[$lot=>3000],$proof);
        $payload=['idempotency_key'=>'scope-reader','order'=>1,'id_insc_origin'=>12,'id_insc_destination'=>13,
            'amount'=>'30.00','currency'=>'EUR','uuid_operation'=>self::id(5),'correlation_id'=>'scope','notes'=>null];
        $child=Plan::writerContract($proposal,$payload)['children']['scope-reader']['input'];
        $row=['UUID_MOVEMENT'=>$uuid,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','IDEMPOTENCY_KEY'=>'scope-reader',
            'CORRELATION_ID'=>$child['correlation_id'],'ORDRE'=>'1','ID_INSC_ORIGEN'=>'12','ID_INSC_DESTI'=>'13',
            'IMPORT'=>'30.00','CURRENCY'=>'EUR','SOURCE_UUID_FACTURA'=>$source,'DESTINATION_UUID_FACTURA'=>$dest,
            'UUID_OPERATION'=>self::id(5),'UUID_PAYMENT'=>null,'UUID_CREDIT'=>null,'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null];
        $edge=['UUID_MOVEMENT'=>$uuid,'UUID_SOURCE_MOVEMENT'=>$lot,'RELATION_TYPE'=>'CONSUMES','IMPORT'=>'30.00'];
        return [$proposal,$payload,$row,$edge];
    }

    private static function guard(PDO $db):Guard
    {
        return new Guard(new EnrollmentFundTransferService(new TransactionRunner($db),
            new EnrollmentFundMovementRepository(new UuidGenerator()),new EnrollmentFundTransferPayloadBuilder()),
            new TransitionalEnrollmentFundSnapshot());
    }

    public function testReaderPreservesScopesAndUsesExistingLocks():void
    {
        [$proposal,$payload,$row,$edge]=$this->fixture();
        $db=new ScopedBatchReaderPdo($row,[$edge]);
        $result=self::guard($db)->verifyScopedBatchInTransaction($db,$proposal,$payload);
        Assert::same('REVIEW',$result['status']);
        Assert::same(false,$result['executable']);
        Assert::same([$row['UUID_MOVEMENT']],$result['movement_uuids']);
        Assert::same([12,13],$db->locked);
        Assert::same(true,$db->inTransaction());
        Assert::same(true,$db->readAnchor);
    }

    public function testDurableReaderUsesOriginalSealAndRevalidatesAfterLocks():void
    {
        [$proposal,$payload,$row,$edge]=$this->fixture();
        $verified=['status'=>'REVIEW','executable'=>false,
            'scope_manifest_sha256'=>$proposal['manifest_sha256'],'movement_uuids'=>[$row['UUID_MOVEMENT']]];
        $makeEvent=static function(array $v) use ($proposal,$payload):array {
            $event=\Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopeJournal::auditCandidate(
                $proposal,$payload,$v,self::id(99),str_repeat('a',64));
            return ['UUID_EVENT'=>self::id(98),'RESOURCE_TYPE'=>$event['resource_type'],
                'RESOURCE_ID'=>$event['resource_id'],'CORRELATION_ID'=>$event['correlation_id'],
                'CAUSATION_ID'=>$event['causation_id'],'ACTION'=>$event['action'],'RESULT'=>$event['result'],
                'BEFORE_HASH'=>$event['before_hash'],'AFTER_HASH'=>$event['after_hash'],
                'CHANGESET_JSON'=>json_encode($event['changeset'],JSON_THROW_ON_ERROR)];
        };
        $event=$makeEvent($verified);
        $db=new ScopedBatchReaderPdo($row,[$edge],[],false,[$event]);
        $result=self::guard($db)->verifyDurableScopedBatchInTransaction($db,$payload['idempotency_key']);
        Assert::same('REVIEW',$result['status']);
        Assert::same(false,$result['executable']);
        Assert::same($event['UUID_EVENT'],$result['audit_event_uuid']);
        Assert::same([$row['UUID_MOVEMENT']],$result['movement_uuids']);
        Assert::same([false,true],$db->journalReads);
        $other=$makeEvent(['movement_uuids'=>[self::id(97)]]+$verified);
        foreach ([
            [[],null],[[$event,$event],null],[[$event],[]],
            [[$event],[['UUID_EVENT'=>self::id(96)]+$event]],
            [[$other],null],
        ] as [$initial,$locked]) {
            $db=new ScopedBatchReaderPdo($row,[$edge],[],false,$initial,$locked);
            Assert::throws(\DomainException::class,fn()=>self::guard($db)->verifyDurableScopedBatchInTransaction(
                $db,$payload['idempotency_key']));
        }
    }

    public function testReaderRejectsMissingAnchorExtraChildReversalAndBadEdges():void
    {
        [$proposal,$payload,$row,$edge]=$this->fixture();
        foreach ([
            new ScopedBatchReaderPdo(null,[$edge]),
            new ScopedBatchReaderPdo($row,[$edge],['unexpected-child']),
            new ScopedBatchReaderPdo($row,[$edge],[],true),
            new ScopedBatchReaderPdo($row,[$edge,$edge]),
            new ScopedBatchReaderPdo(['SOURCE_UUID_FACTURA'=>null]+$row,[$edge]),
        ] as $db) {
            Assert::throws(\DomainException::class,fn()=>self::guard($db)->verifyScopedBatchInTransaction($db,$proposal,$payload));
        }
        $db=new ScopedBatchReaderPdo($row,[$edge]);
        $db->active=false;
        Assert::throws(\LogicException::class,fn()=>self::guard($db)->verifyScopedBatchInTransaction($db,$proposal,$payload));
        Assert::same([],$db->locked);
    }
}

final class ScopedBatchReaderPdo extends PDO
{
    public array $locked=[];
    public bool $readAnchor=false;
    public bool $active=true;
    public array $journalReads=[];

    public function __construct(private ?array $row,private array $edges,private array $extraKeys=[],
        private bool $reversed=false,private ?array $journalRows=null,private ?array $lockedJournalRows=null) {}
    public function inTransaction():bool {return $this->active;}
    public function getAttribute(int $attribute):mixed {return PDO::ERRMODE_EXCEPTION;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new ScopedBatchReaderStatement(function(array $args) use ($query):array {
            if (str_contains($query,'FROM sif_audit_event')) {
                $locked=str_contains($query,'FOR UPDATE');
                if ($this->journalRows===null||($locked&&(!$this->readAnchor||$this->locked!==[12,13]))
                    ||(!$locked&&$this->locked!==[]))
                    throw new \RuntimeException('Unexpected scope journal lock order');
                $this->journalReads[]=$locked;
                return $locked?($this->lockedJournalRows??$this->journalRows):$this->journalRows;
            }
            if (str_contains($query,'FROM commercial_operation')) return [];
            if (str_contains($query,'INSERT IGNORE INTO enrollment_payment_flow_lock')) {
                $this->locked[]=$args[1];return [];
            }
            if (str_contains($query,'FROM enrollment_payment_flow_lock')) return [['SOURCE_ID'=>$args[1]]];
            if (str_contains($query,'WHERE IDEMPOTENCY_KEY = ?')) {
                if ($this->locked!==[12,13]||!str_contains($query,'SOURCE_UUID_FACTURA')
                    ||!str_contains($query,'DESTINATION_UUID_FACTURA')||!str_contains($query,'FOR UPDATE'))
                    throw new \RuntimeException('Expected scoped canonical lookup under FLOW');
                $this->readAnchor=true;return $this->row===null?[]:[$this->row];
            }
            if (!$this->readAnchor||!str_contains($query,'FOR UPDATE'))
                throw new \RuntimeException('Unexpected unlocked lookup');
            if (str_contains($query,'WHERE IDEMPOTENCY_KEY LIKE ?'))
                return array_map(static fn(string $key):array=>['IDEMPOTENCY_KEY'=>$key],$this->extraKeys);
            if (str_contains($query,"MOVEMENT_TYPE='REVERSAL'"))
                return $this->reversed?[['UUID_MOVEMENT'=>'reversal']]:[];
            if (str_contains($query,'FROM enrollment_fund_movement_provenance')) return $this->edges;
            throw new \RuntimeException('Unexpected SQL: '.$query);
        });
    }
}

final class ScopedBatchReaderStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private \Closure $read) {}
    public function execute(?array $params=null):bool {$this->rows=($this->read)($params??[]);return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    {return $this->rows[0]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    {return $mode===PDO::FETCH_COLUMN?array_map(static fn(array $r)=>array_values($r)[0],$this->rows):$this->rows;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
    public function errorCode():?string {return '00000';}
}
