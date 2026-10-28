<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $reason): self { return new self($reason,409); }
        public static function validation(string $reason): self { return new self($reason,422); }
        public static function unavailable(string $reason): self { return new self($reason,503); }
    }
}
namespace {
    require dirname(__DIR__, 2) . '/src/Service/LateDiscountPendingReviewFence.php';
    final class TestUc090GuardPdo extends PDO {
        public bool $active = true;
        public array $operations = [];
        public array $decisions = [];
        public array $enrollmentDecisions = [];
        public bool $failPrepare = false;
        public bool $failExecute = false;
        public function __construct() {}
        public function inTransaction(): bool { return $this->active; }
        public function prepare(string $query, array $options=[]): PDOStatement|false {
            if ($this->failPrepare) return false;
            return new TestUc090GuardStmt($this, $query);
        }
    }
    final class TestUc090GuardStmt extends PDOStatement {
        private array $rows=[];
        public function __construct(private TestUc090GuardPdo $db, private string $sql) {}
        public function execute(?array $params=null): bool {
            if ($this->db->failExecute) return false;
            $key=$params[0]??null;
            if (str_contains($this->sql,'JOIN commercial_operation o')) $this->rows=$this->db->enrollmentDecisions[$key]??[];
            elseif (str_contains($this->sql,'FROM commercial_operation')) $this->rows=$this->db->operations[$key]??[];
            elseif (str_contains($this->sql,'FROM discount_validation')) $this->rows=$this->db->decisions[$key]??[];
            else throw new RuntimeException('Unexpected checkout SQL');
            return true;
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    }
    $passes=0;
    $ok=function(bool $good,string $description)use(&$passes):void {if(!$good)throw new RuntimeException('FAIL '.$description);$passes++;};
    $deny=function(callable $call,string $description)use($ok):void {
        try {$call();} catch (RuntimeException|LogicException|InvalidArgumentException $e) {$ok(true,$description);return;}
        throw new RuntimeException('Expected denial: '.$description);
    };
    $db=new TestUc090GuardPdo();
    $uuid='11111111-1111-4111-8111-111111111111';
    $db->operations[$uuid]=[['UUID_OPERATION'=>$uuid,'STATUS'=>'READY_FOR_PAYMENT']];
    $review=['UUID_VALIDATION'=>'22222222-2222-4222-8222-222222222222','UUID_OPERATION'=>$uuid,'DISCOUNT_TYPE'=>'5','STATUS'=>'PENDING'];
    $fence=new \Prisma\Sif\Service\LateDiscountPendingReviewFence();
    $fence->assertReady($db,$uuid);$ok(true,'no documented discount review permits established checkout');
    $db->decisions[$uuid]=[$review];
    foreach (['PENDING','REQUESTED','UNDER_REVIEW','PENDING_APPROVAL','DOCUMENT_UPLOADED','',null] as $state) {
        $db->decisions[$uuid][0]['STATUS']=$state;
        $deny(fn()=>$fence->assertReady($db,$uuid),'pending or ambiguous state '.var_export($state,true));
    }
    foreach (['APPROVED','REJECTED'] as $state) {
        $db->decisions[$uuid][0]['STATUS']=$state;
        $fence->assertReady($db,$uuid);$ok(true,'terminal human decision '.$state.' requires further independent price check');
    }
    $db->decisions[$uuid]=[$review];$db->decisions[$uuid][0]['STATUS']='APPROVED';
    $db->decisions[$uuid][]=$db->decisions[$uuid][0];
    $deny(fn()=>$fence->assertReady($db,$uuid),'duplicate review ref denied');
    $db->decisions[$uuid][1]['UUID_VALIDATION']='33333333-3333-4333-8333-333333333333';
    $db->decisions[$uuid][1]['STATUS']='PENDING';
    $deny(fn()=>$fence->assertReady($db,$uuid),'second pending decision cannot be hidden by first approved');
    $db->decisions[$uuid][1]['STATUS']='REJECTED';
    $fence->assertReady($db,$uuid);$ok(true,'two independently terminal decisions');
    $db->decisions[$uuid][1]['UUID_OPERATION']='44444444-4444-4444-8444-444444444444';
    $deny(fn()=>$fence->assertReady($db,$uuid),'different operation review rejected');
    $db->decisions[$uuid]=[];$db->operations[$uuid]=[];
    $deny(fn()=>$fence->assertReady($db,$uuid),'no commercial operation rejects');
    $db->operations[$uuid]=[['UUID_OPERATION'=>$uuid,'STATUS'=>'READY_FOR_PAYMENT']];
    $db->failExecute=true;$deny(fn()=>$fence->assertReady($db,$uuid),'execute=false denies');$db->failExecute=false;
    $db->failPrepare=true;$deny(fn()=>$fence->assertReady($db,$uuid),'prepare=false denies');$db->failPrepare=false;
    $db->active=false;$deny(fn()=>$fence->assertReady($db,$uuid),'unlocked source denies');$db->active=true;
    $deny(fn()=>$fence->assertReady($db,'invalid'),'invalid UUID denies');
    $db->operations[$uuid][]=['UUID_OPERATION'=>$uuid,'STATUS'=>'READY_FOR_PAYMENT'];
    $deny(fn()=>$fence->assertReady($db,$uuid),'ambiguous operation denies');
    $db->enrollmentDecisions['80']=[[
        'UUID_VALIDATION'=>'44444444-4444-4444-8444-444444444444',
        'UUID_OPERATION'=>$uuid,'DISCOUNT_TYPE'=>'6','STATUS'=>'PENDING',
    ]];
    $deny(fn()=>$fence->assertEnrollmentReady($db,80),'pending documentary review on another operation denies');
    $db->enrollmentDecisions['80'][0]['STATUS']='APPROVED';
    $fence->assertEnrollmentReady($db,80);
    $ok(true,'approved documentary source can pass pending-only fence');
    $db->enrollmentDecisions['80'][0]['STATUS']='REJECTED';
    $fence->assertEnrollmentReady($db,80);
    $ok(true,'rejected source remains subject to independent reconfirmation');
    $db->enrollmentDecisions['80'][0]['STATUS']='REQUESTED';
    $deny(fn()=>$fence->assertEnrollmentReady($db,80),'unknown documentary review state denies');
    $db->enrollmentDecisions['80'][0]['STATUS']='APPROVED';
    $db->enrollmentDecisions['80'][]=$db->enrollmentDecisions['80'][0];
    $deny(fn()=>$fence->assertEnrollmentReady($db,80),'duplicate source decision denies');
    array_pop($db->enrollmentDecisions['80']);
    $db->enrollmentDecisions['80'][0]['UUID_OPERATION']='foreign';
    $deny(fn()=>$fence->assertEnrollmentReady($db,80),'malformed source operation denies');
    $db->enrollmentDecisions['80'][0]['UUID_OPERATION']=$uuid;
    $items=[
        ['inscription'=>['ID'=>80,'IDPAG'=>900]],
        ['inscription'=>['ID'=>81,'IDPAG'=>900]],
    ];
    $fence->assertSnapshotItemsReady($db,$items,900);
    $ok(true,'two terminal participant decisions permit staging');
    $db->enrollmentDecisions['81']=[[
        'UUID_VALIDATION'=>'55555555-5555-4555-8555-555555555555',
        'UUID_OPERATION'=>$uuid,'DISCOUNT_TYPE'=>'7','STATUS'=>'PENDING',
    ]];
    $deny(fn()=>$fence->assertSnapshotItemsReady($db,$items,900),'PACK/GRUP second member pending denies');
    $db->enrollmentDecisions['81'][0]['STATUS']='REJECTED';
    $fence->assertSnapshotItemsReady($db,$items,900);
    $ok(true,'two resolved members permit intent owner to verify final snapshot');
    $bad=$items;$bad[1]['inscription']['ID']=80;
    $deny(fn()=>$fence->assertSnapshotItemsReady($db,$bad,900),'shared duplicate enrollment cannot be silently skipped');
    $bad=$items;$bad[1]['inscription']['IDPAG']=901;
    $deny(fn()=>$fence->assertSnapshotItemsReady($db,$bad,900),'other IDPAG cannot contribute to shared receipt');
    $bad=$items;$bad[0]['inscription']['ID']='08';
    $deny(fn()=>$fence->assertSnapshotItemsReady($db,$bad,900),'noncanonical shared identity denies');
    $bad=$items;$bad[1]=null;
    $deny(fn()=>$fence->assertSnapshotItemsReady($db,$bad,900),'missing shared member denies');
    $deny(fn()=>$fence->assertSnapshotItemsReady($db,[],900),'empty shared scope denies');
    $deny(fn()=>$fence->assertSnapshotItemsReady($db,$items,0),'invalid IDPAG denies');
    $db->active=false;
    $deny(fn()=>$fence->assertEnrollmentReady($db,80),'no SIF transaction for enrollment source');
    $deny(fn()=>$fence->assertSnapshotItemsReady($db,$items,900),'no SIF transaction for shared members');
    $db->active=true;
    $db->failExecute=true;
    $deny(fn()=>$fence->assertEnrollmentReady($db,80),'read failure refuses presumed empty discount state');
    $db->failExecute=false;
    $deny(fn()=>$fence->assertEnrollmentReady($db,0),'invalid enrollment ID');
    echo "$passes PASS / 0 FAIL\n";
}
