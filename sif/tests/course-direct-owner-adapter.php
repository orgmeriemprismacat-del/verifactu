<?php
declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountVerifiedReceiptPayerReader {
        public function inspect(\PDO $db,string $payment,int $id,bool $owner=false):array {
            if (!$owner||!$db->inTransaction()) throw new \LogicException('Unbound read');
            if ($GLOBALS['receipt_error']??false) throw new \DomainException('Missing certificate');
            return $GLOBALS['receipt_read'];
        }
    }
    // Only a dependency-presence double: this runner invokes the real
    // shared commercial adapter, not the snapshot or fund writer.
    final class TransitionalEnrollmentFundSnapshot {}
    final class TransitionalCourseTerms {
        public static function cents(string $value):int {
            if (!preg_match('/^([0-9]{1,10})(?:[.,]([0-9]{1,2}))?$/D',$value,$m))
                throw new \InvalidArgumentException('Invalid amount');
            return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        }
    }
}
namespace Prisma\Sif\Domain { final class UuidGenerator {} }
namespace Prisma\Sif\Repository {
    final class EnrollmentFundMovementRepository {
        public function __construct(\Prisma\Sif\Domain\UuidGenerator $generator) {}
        public function findExternalAllocationsForPayment(\PDO $db,string $payment,bool $lock=false):array {
            if (!$lock||!$db->inTransaction()) throw new \LogicException('Unbound lots');
            return $GLOBALS['receipt_rows'];
        }
    }
}
namespace {
    use Prisma\Sif\Service\CourseTermsFundEvidence as Funds;
    use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Shared;
    require dirname(__DIR__).'/src/autoload.php';
    if (!class_exists(Shared::class)&&isset($argv[1])) require $argv[1];
    if (!class_exists(Shared::class)) throw new RuntimeException('Original #2182 verifier required');
    final class DirectOwnerPdo extends PDO {
        public bool $active=true;
        public function __construct() {}
        public function inTransaction():bool {return $this->active;}
        public string $database='sif_dev',$driver='mysql';
        public function getAttribute(int $attribute):mixed {return $attribute===PDO::ATTR_DRIVER_NAME?$this->driver:PDO::ERRMODE_EXCEPTION;}
        public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
            if ($query!=='SELECT DATABASE()') throw new LogicException('Unexpected metadata query');
            return new DirectOwnerStatement($this,$query);
        }
        public array $rows=[];
        public function prepare(string $sql,array $options=[]):PDOStatement|false {
            return new DirectOwnerStatement($this,$sql);
        }
    }
    final class DirectOwnerStatement extends PDOStatement {
        private array $rows=[];
        public function __construct(private DirectOwnerPdo $db,private string $sql) {}
        public function execute(?array $params=null):bool {
            if (str_contains($this->sql,'WHERE ID=?')) {
                $this->rows=isset($this->db->rows[$params[0]])?[$this->db->rows[$params[0]]]:[];
            } elseif (str_contains($this->sql,'WHERE IDPAG=?')) {
                $this->rows=array_values(array_filter($this->db->rows,static fn($r)=>(int)$r['IDPAG']===$params[0]));
            } else throw new LogicException('Unexpected WEB query');
            return true;
        }
        public function fetchColumn(int $column=0):mixed {return $this->db->database;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
            return $mode===PDO::FETCH_COLUMN?array_column($this->rows,'ID'):$this->rows;
        }
    }
    $count=0;
    $ok=static function(bool $v)use(&$count):void {
        if (!$v) throw new RuntimeException('Direct owner assertion '.($count+1));
        ++$count;
    };
    putenv('SIF_ENV=development');
    $sif=new DirectOwnerPdo();$web=new DirectOwnerPdo();$web->database='web_dev';
    $lot='11111111-1111-1111-1111-111111111111';
    $payment='22222222-2222-2222-2222-222222222222';
    $invoice='33333333-3333-3333-3333-333333333333';
    $source=['enrollment_id'=>42,'idpag'=>27];
    $root=['root_movement_uuid'=>$lot,'uuid_payment'=>$payment,'uuid_factura'=>$invoice,
        'line_id'=>5,'root_enrollment_id'=>42,'remaining_cents'=>4000];
    $owner=str_repeat('a',64);
    $GLOBALS['receipt_read']=['uuid_payment'=>$payment,'payer_party_key'=>'different-payer',
        'economic_owner'=>['owner_key'=>$owner,'evidence_source'=>'ACCOUNTING_APPROVED',
            'evidence_ref'=>'accounting:42','original_idpag'=>27,'root_enrollment_id'=>42,
            'confirmed_charge_cents'=>5000,'receipt_reference'=>'RDS123456','uuid_operation'=>$invoice,
            'certificate_fingerprint'=>str_repeat('b',64),'coverage_fingerprint'=>str_repeat('c',64)]];
    $GLOBALS['receipt_rows']=[['UUID_MOVEMENT'=>$lot,'UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$invoice,
        'ID_FACTURA_LINIA'=>'5','ID_INSC_DESTI'=>'42','CURRENCY'=>'EUR','IMPORT'=>'50.00']];
    $calls=0;
    $reader=Funds::verifiedReceiptReader(static function($db,$legacy,$p)use(&$calls,$owner):bool {
        ++$calls;
        return $p['owner_key']===$owner&&$p['evidence_ref']==='accounting:42'
            &&$p['confirmed_charge_cents']===5000&&$p['original_lot_cents']===5000
            &&$p['original_idpag']===27&&$p['receipt_reference']==='RDS123456'
            &&$p['uuid_operation']==='33333333-3333-3333-3333-333333333333'
            &&$p['certificate_fingerprint']===str_repeat('b',64)&&$p['coverage_fingerprint']===str_repeat('c',64);
    });
    $run=static fn()=>$reader($sif,$web,$lot,$root,$source);
    $proof=$run();
    $ok(Shared::verifiedOwner($lot,$root,$source,null,$proof)===$owner&&$calls===1);
    $unsafe=static function(callable $f)use($ok):void {
        try {$f();}catch (LogicException|\Prisma\Sif\Exception\SifException $e){$ok(true);return;}
        throw new RuntimeException('Expected unsafe evidence connection rejection');
    };
    $before=$calls;
    foreach (['factures','sif_pre','sif_test'] as $name) {
        $sif->database=$name;$unsafe($run);$ok($calls===$before);
    }
    $sif->database='sif_dev';$web->database='gestio';$unsafe($run);$ok($calls===$before);$web->database='web_dev';
    $web->driver='sqlite';$unsafe($run);$web->driver='mysql';
    $changed=Funds::verifiedReceiptReader(static function($db){$db->database='factures';return true;});
    $unsafe(static fn()=>$changed($sif,$web,$lot,$root,$source));$sif->database='sif_dev';
    $changed=Funds::verifiedReceiptReader(static function($db,$legacy){$legacy->database='gestio';return false;});
    $unsafe(static fn()=>$changed($sif,$web,$lot,$root,$source));$web->database='web_dev';
    $ok(!isset($proof['payer_party_key'])&&$proof['remaining_cents']===4000);
    foreach (['receipt_reference','uuid_operation','certificate_fingerprint','coverage_fingerprint'] as $field) {
        $ok(!array_key_exists($field,$proof));
    }
    $before=$calls;
    $ok($reader($sif,$web,$invoice,$root,$source)===[]&&$calls===$before);
    $ok($reader($sif,$web,$lot,['root_enrollment_id'=>43]+$root,$source)===[]);
    $ok($reader($sif,$web,$lot,['remaining_cents'=>5001]+$root,$source)===[]);
    foreach (['UUID_PAYMENT'=>$invoice,'UUID_FACTURA'=>$payment,'ID_FACTURA_LINIA'=>'6',
        'ID_INSC_DESTI'=>'43','CURRENCY'=>'USD','IMPORT'=>'39.00'] as $k=>$v) {
        $old=$GLOBALS['receipt_rows'];
        $GLOBALS['receipt_rows']=[[$k=>$v]+$old[0]];
        $ok($run()===[]);$GLOBALS['receipt_rows']=$old;
    }
    $old=$GLOBALS['receipt_rows'];
    $GLOBALS['receipt_rows']=[$old[0],$old[0]];$ok($run()===[]);
    $GLOBALS['receipt_rows']=[];$ok($run()===[]);$GLOBALS['receipt_rows']=$old;
    $old=$GLOBALS['receipt_read']['economic_owner'];
    foreach (['original_idpag'=>28,'root_enrollment_id'=>43,'evidence_source'=>'OTP',
        'owner_key'=>'declared-payer'] as $k=>$v) {
        $GLOBALS['receipt_read']['economic_owner']=[$k=>$v]+$old;
        $ok($run()===[]);$GLOBALS['receipt_read']['economic_owner']=$old;
    }
    foreach (['receipt_reference'=>'','uuid_operation'=>'invalid','certificate_fingerprint'=>'missing',
        'coverage_fingerprint'=>str_repeat('G',64)] as $k=>$v) {
        $before=$calls;$GLOBALS['receipt_read']['economic_owner']=[$k=>$v]+$old;
        $ok($run()===[]&&$calls===$before);$GLOBALS['receipt_read']['economic_owner']=$old;
    }
    foreach (['receipt_reference'=>'RDS999999','uuid_operation'=>$payment,'certificate_fingerprint'=>str_repeat('d',64),
        'coverage_fingerprint'=>str_repeat('e',64)] as $k=>$v) {
        $before=$calls;$GLOBALS['receipt_read']['economic_owner']=[$k=>$v]+$old;
        $ok($run()===[]&&$calls===$before+1);$GLOBALS['receipt_read']['economic_owner']=$old;
    }
    // The full confirmed charge must reconcile even if the chosen residual fits.
    foreach ([3999,4999,5001,0,'5000'] as $gross) {
        $GLOBALS['receipt_read']['economic_owner']['confirmed_charge_cents']=$gross;
        $before=$calls;$ok($run()===[]&&$calls===$before);
    }
    $GLOBALS['receipt_read']['economic_owner']['confirmed_charge_cents']=5000;
    $original=$GLOBALS['receipt_rows'];
    $other=['UUID_MOVEMENT'=>$invoice,'IMPORT'=>'10.00']+$original[0];
    $GLOBALS['receipt_rows']=[$original[0],$other];$ok($run()===[]);
    $GLOBALS['receipt_rows']=[['IMPORT'=>'40.00']+$original[0],$other];
    $split=Funds::verifiedReceiptReader(static fn($db,$legacy,$p)=>
        $p['confirmed_charge_cents']===5000&&$p['original_lot_cents']===4000);
    $ok(Shared::verifiedOwner($lot,$root,$source,null,$split($sif,$web,$lot,$root,$source))===$owner);
    foreach (['ID_INSC_DESTI'=>'43','CURRENCY'=>'USD','UUID_PAYMENT'=>$invoice,'IMPORT'=>'10,00'] as $k=>$v) {
        $GLOBALS['receipt_rows']=[['IMPORT'=>'40.00']+$original[0],[$k=>$v]+$other];
        $ok($split($sif,$web,$lot,$root,$source)===[]);
    }
    $GLOBALS['receipt_rows']=$original;
    $approval=static fn($db,$legacy,$p)=>$p['original_lot_cents']===5000;
    $consent=static fn()=>[];
    // FAC044 uses only the canonical receipt owner. Explicit receipt-only
    // mode must not require a fictitious destination authority.
    $sourceOnlyCalls=0;
    $sourceOnlyApproval=static function($db,$legacy,$p)use(&$sourceOnlyCalls,$owner):bool {
        ++$sourceOnlyCalls;
        return $p['owner_key']===$owner&&$p['original_lot_cents']===5000;
    };
    $sourceOnlyConfig=['ownership_receipt_only'=>true,'ownership_receipt_approval'=>$sourceOnlyApproval];
    $sourceOnly=Funds::ownershipProvider($sourceOnlyConfig);
    $ok($sourceOnly instanceof Closure);
    $sourceProof=$sourceOnly($sif,$web,$lot,$root,$source,null);
    $ok(Shared::verifiedOwner($lot,$root,$source,null,$sourceProof)===$owner&&$sourceOnlyCalls===1);
    foreach (['_private_receipt','consent_ref','payer_party_key'] as $field)
        $ok(!array_key_exists($field,$sourceProof));
    $ok($sourceOnly($sif,$web,$lot,$root,$source,['enrollment_id'=>43,'idpag'=>28])===[]&&$sourceOnlyCalls===1);
    $ok(Funds::ownershipProvider(['ownership_receipt_only'=>true])===null);
    foreach (['ownership_receipt'=>static fn()=>[],'ownership'=>static fn()=>[],
        'destination_consent'=>$consent,'destination_consent_service'=>null] as $k=>$v) {
        $ok(Funds::ownershipProvider($sourceOnlyConfig+[$k=>$v])===null);
    }
    foreach ([false,1,'1',null] as $badMode)
        $ok(Funds::ownershipProvider(['ownership_receipt_only'=>$badMode]+$sourceOnlyConfig)===null);
    $deniedSource=Funds::ownershipProvider(['ownership_receipt_approval'=>static fn()=>false]+$sourceOnlyConfig);
    $ok($deniedSource($sif,$web,$lot,$root,$source,null)===[]);
    // Course change carries the certified owner without a consent journal.
    $changeConfig=['ownership_course_change'=>true,'ownership_receipt_approval'=>$approval];
    $change=Funds::ownershipProvider($changeConfig);
    $ok($change instanceof Closure);
    $changeTarget=['enrollment_id'=>43,'idpag'=>28];
    $changeProof=$change($sif,$web,$lot,$root,$source,$changeTarget);
    $ok($changeProof===$sourceProof+['destination_enrollment_id'=>43,
        'destination_idpag'=>28,'destination_owner_key'=>$owner]);
    foreach (array_keys($changeProof) as $field)
        $ok(!str_starts_with($field,'consent_'));
    $ok($change($sif,$web,$lot,$root,$source,null)===$sourceProof);

    // Cross-branch contract: ownership verification is independent of consent.
    // The legacy transfer verifier must still reject this proof.
    $ok(Shared::verifiedEconomicOwner($lot,$root,$source,$changeTarget,$changeProof)===$owner);
    $ok(Shared::verifiedOwner($lot,$root,$source,$changeTarget,$changeProof)===null);
    foreach (['destination_enrollment_id'=>44,'destination_idpag'=>29,
        'destination_owner_key'=>str_repeat('b',64),'uuid_payment'=>$invoice,
        'remaining_cents'=>3999,'current_idpag'=>28] as $field=>$value) {
        $ok(Shared::verifiedEconomicOwner($lot,$root,$source,$changeTarget,
            [$field=>$value]+$changeProof)===null);
    }

    foreach ([['enrollment_id'=>42,'idpag'=>28],['enrollment_id'=>43,'idpag'=>27],
        ['enrollment_id'=>'43','idpag'=>28],['enrollment_id'=>43,'idpag'=>'28'],
        ['enrollment_id'=>0,'idpag'=>28],['enrollment_id'=>43,'idpag'=>0],
        ['enrollment_id'=>2147483648,'idpag'=>28],['enrollment_id'=>43],
        ['idpag'=>28]] as $invalidTarget)
        $ok($change($sif,$web,$lot,$root,$source,$invalidTarget)===[]);
    foreach (['ownership_receipt_only'=>true,'ownership_receipt'=>$reader,
        'ownership'=>$reader,'destination_consent'=>$consent,
        'destination_consent_service'=>null] as $k=>$v)
        $ok(Funds::ownershipProvider($changeConfig+[$k=>$v])===null);
    foreach ([false,1,'1',null] as $badMode)
        $ok(Funds::ownershipProvider(['ownership_course_change'=>$badMode]+$changeConfig)===null);
    $ok(Funds::ownershipProvider(['ownership_course_change'=>true])===null);
    $deniedChange=Funds::ownershipProvider(['ownership_receipt_approval'=>static fn()=>false]+$changeConfig);
    $ok($deniedChange($sif,$web,$lot,$root,$source,$changeTarget)===[]);
    // Distinct certified owners must not collapse into the destination payer.
    $savedOwner=$GLOBALS['receipt_read']['economic_owner'];
    $GLOBALS['receipt_read']['economic_owner']['owner_key']=str_repeat('f',64);
    $otherProof=$change($sif,$web,$lot,$root,$source,$changeTarget);
    $ok($otherProof['owner_key']===str_repeat('f',64)
        &&$otherProof['destination_owner_key']===$otherProof['owner_key']
        &&$otherProof['remaining_cents']===$root['remaining_cents']);
    $GLOBALS['receipt_read']['economic_owner']=$savedOwner;

    $canonical=['ownership_receipt_approval'=>$approval,'destination_consent'=>$consent];
    $composed=Funds::ownershipProvider($canonical);
    $ok($composed instanceof Closure);
    $ok(Shared::verifiedOwner($lot,$root,$source,null,$composed($sif,$web,$lot,$root,$source,null))===$owner);
    $ok($composed($sif,$web,$lot,$root,$source,['enrollment_id'=>43,'idpag'=>28])===[]);
    // Canonical composition gives the independent destination reader the
    // revalidated receipt anchors without exposing them to the shared motor.
    $target=['enrollment_id'=>43,'idpag'=>28];
    $consentRef='consent:43';$privateCalls=0;
    $liveConsent=static function($db,$legacy,$id,$r,$from,$to,$key,$receipt,$anchors)
        use($owner,$consentRef,&$privateCalls,$ok):array {
        ++$privateCalls;
        $ok($key===$owner&&$anchors===['certificate_fingerprint'=>str_repeat('b',64),
            'coverage_fingerprint'=>str_repeat('c',64)]);
        $ok(!isset($receipt['_private_receipt'])&&$receipt['evidence_ref']==='accounting:42');
        return $receipt+['destination_enrollment_id'=>$to['enrollment_id'],'destination_idpag'=>$to['idpag'],
            'destination_owner_key'=>$key,'consent_verified'=>true,'consent_ref'=>$consentRef,
            'consent_lot_uuid'=>$id,'consent_cents'=>$r['remaining_cents']];
    };
    $withConsent=Funds::ownershipProvider(['ownership_receipt_approval'=>$approval,'destination_consent'=>$liveConsent]);
    $sharedProof=$withConsent($sif,$web,$lot,$root,$source,$target);
    $ok(Shared::verifiedOwner($lot,$root,$source,$target,$sharedProof)===$owner&&$privateCalls===1);
    foreach (['_private_receipt','certificate_fingerprint','coverage_fingerprint'] as $field)
        $ok(!array_key_exists($field,$sharedProof));
    $readOnly=$withConsent($sif,$web,$lot,$root,$source,null);
    $ok(Shared::verifiedOwner($lot,$root,$source,null,$readOnly)===$owner&&$privateCalls===1&&!isset($readOnly['_private_receipt']));
    $legacyArgs=0;
    $oldConsent=static function(...$args)use(&$legacyArgs):array {$legacyArgs=count($args);return [];};
    $oldComposition=Funds::ownershipProvider(['ownership_receipt'=>$reader,'destination_consent'=>$oldConsent]);
    $ok($oldComposition($sif,$web,$lot,$root,$source,$target)===[]&&$legacyArgs===7);

    $ok(Funds::ownershipProvider(['ownership_receipt_approval'=>$approval])===null);
    $ok(Funds::ownershipProvider(['ownership_receipt_approval'=>true,'destination_consent'=>$consent])===null);
    $ok(Funds::ownershipProvider($canonical+['ownership_receipt'=>$reader])===null);
    $ok(Funds::ownershipProvider($canonical+['ownership'=>$reader])===null);
    // A managed certificate exposes the independent proof anchors only to
    // the private approval reader; the shared #2182 contract remains unchanged.
    $originalOwner=$GLOBALS['receipt_read']['economic_owner'];
    $managed=['proof_reference_hash'=>str_repeat('d',64),'proof_hash'=>str_repeat('e',64),
        'valid_until'=>'2026-12-18 00:00:00.000000'];
    $GLOBALS['receipt_read']['economic_owner']=['evidence_ref'=>
        \Prisma\Sif\Service\CourseReceiptOwnershipJournal::reference('RDS123456',42),
        'managed_approval'=>$managed]+$originalOwner;
    $managedReader=Funds::verifiedReceiptReader(static fn($db,$legacy,$p)=>
        ($p['managed_approval']??null)===$managed);
    $proof=$managedReader($sif,$web,$lot,$root,$source);
    $ok(Shared::verifiedOwner($lot,$root,$source,null,$proof)===$owner&&!isset($proof['managed_approval']));
    $saved=$GLOBALS['receipt_read']['economic_owner'];
    unset($GLOBALS['receipt_read']['economic_owner']['managed_approval']);
    $ok($managedReader($sif,$web,$lot,$root,$source)===[]);
    foreach (['proof_hash'=>'bad','proof_reference_hash'=>'bad','valid_until'=>'2026-02-31 00:00:00.000000'] as $k=>$v) {
        $GLOBALS['receipt_read']['economic_owner']=['managed_approval'=>[$k=>$v]+$managed]+$saved;
        $ok($managedReader($sif,$web,$lot,$root,$source)===[]);
    }
    $GLOBALS['receipt_read']['economic_owner']=$originalOwner;
    // Both terms and shared fund consumers instantiate the original adapter.
    $web->rows=[42=>['ID'=>'42','IDPAG'=>'27','TIPUS_INSC'=>'I','PAGAMENT'=>'40.00','A_PAGAR'=>'20.00','INSC CURS'=>'1'],
        43=>['ID'=>'43','IDPAG'=>'28','TIPUS_INSC'=>'I','PAGAMENT'=>'0.00','A_PAGAR'=>'70.00','INSC CURS'=>'1']];
    $protection=static fn($db,$legacy,$r)=>['approved'=>true,'basis'=>'VERIFIED_ACTIVE_OBLIGATION',
        'evidence_ref'=>'quote:42','protected_cents'=>$r['price_cents']]+$r;
    $service=new \Prisma\Sif\Service\CourseDestinationConsent(static fn()=>[],static fn()=>[]);
    $managedConfig=['ownership_receipt_approval'=>$approval,'destination_consent_service'=>$service,'protection'=>$protection];
    $ok(Funds::supported($managedConfig));
    $ok(Funds::ownershipProvider($managedConfig+['destination_consent'=>$consent])===null);
    $ok(Funds::ownershipProvider(['destination_consent_service'=>$service,'ownership_receipt'=>$reader])===null);
    $ok(Funds::ownershipProvider(['destination_consent_service'=>true,'ownership_receipt_approval'=>$approval])===null);
    // Validate the physical WEB target before the original shared adapter
    // can perform its first locked enrollment read.
    $factory=static fn()=>Funds::commercialEvidence($web,$managedConfig);
    $web->database='gestio';$unsafe($factory);$web->database='web_dev';
    $web->database='web_pre';$unsafe($factory);$web->database='web_dev';
    $web->driver='sqlite';$unsafe($factory);$web->driver='mysql';
    $web->active=false;$unsafe($factory);$web->active=true;
    $evidence=$factory();
    $ok($evidence instanceof Shared);
    $view=$evidence($sif,42,[$lot=>$root]);
    $ok($view['verified_lots']===[$lot=>true]&&$view['protected_cents']===2000&&$view['web_cents']===4000);
    $changedProtection=static function($db,$legacy){$legacy->database='gestio';return [];};
    $badEvidence=Funds::commercialEvidence($web,['protection'=>$changedProtection]+$managedConfig);
    $unsafe(static fn()=>$badEvidence($sif,42,[$lot=>$root]));$web->database='web_dev';
    // A recoverable proof denial must not hide a changed physical target.
    // DomainException extends LogicException: compare the exact class.
    $expectFailure=static function(callable $fn,string $expected)use($ok):void {
        try {$fn();}catch (\Throwable $e) {$ok($e::class===$expected);return;}
        throw new RuntimeException('Expected callback failure');
    };
    $failures=[
        [static fn()=>throw new DomainException('ordinary review'),DomainException::class],
        [static fn()=>throw \Prisma\Sif\Exception\SifException::conflict('ordinary conflict'),\Prisma\Sif\Exception\SifException::class],
        [static function($db,$legacy){$legacy->database='gestio';throw new DomainException('ordinary review');},LogicException::class],
        [static function($db,$legacy){$db->database='factures';throw new DomainException('ordinary review');},LogicException::class],
        [static function($db,$legacy){$legacy->active=false;throw new DomainException('ordinary review');},LogicException::class],
        [static function($db,$legacy){$db->database='sif_pre';throw \Prisma\Sif\Exception\SifException::conflict('ordinary conflict');},LogicException::class],
        [static function($db,$legacy){$db->database='factures';return [];},LogicException::class],
        [static function($db,$legacy){$legacy->database='gestio';return [];},LogicException::class],
        [static fn()=>throw new RuntimeException('unexpected'),RuntimeException::class],
    ];
    foreach ($failures as [$fail,$expected]) {
        $reset=static function()use($sif,$web):void {
            $sif->database='sif_dev';$sif->active=true;
            $web->database='web_dev';$web->active=true;
        };
        $guarded=Funds::commercialEvidence($web,['protection'=>$fail]+$managedConfig);
        try {$expectFailure(static fn()=>$guarded($sif,42,[$lot=>$root]),$expected);}
        finally {$reset();}
        $decorated=Funds::decorate(['funds'=>$fail]+$managedConfig);
        try {$expectFailure(static fn()=>$decorated($sif,$web,'actor',[],[],[]),$expected);}
        finally {$reset();}
    }
    // Split-source callbacks must also revalidate on exceptional exit.
    $badReceipt=Funds::ownershipProvider(['ownership_receipt'=>
        static function($db,$legacy){$legacy->database='gestio';throw new DomainException('ordinary review');},
        'destination_consent'=>$consent]);
    try {$expectFailure(static fn()=>$badReceipt($sif,$web,$lot,$root,$source,null),LogicException::class);}
    finally {$reset();}
    $badConsent=Funds::ownershipProvider(['ownership_receipt_approval'=>$approval,'destination_consent'=>
        static function($db,$legacy){$db->database='factures';throw new DomainException('ordinary review');}]);
    try {$expectFailure(static fn()=>$badConsent($sif,$web,$lot,$root,$source,$target),LogicException::class);}
    finally {$reset();}
    // The existing direct ownership closure stays unchanged outside the
    // factory; the shared DEV adapter must guard it on every exit.
    $legacyOwner=static fn()=> $sourceProof;
    $ok(Funds::ownershipProvider(['ownership'=>$legacyOwner])===$legacyOwner);
    $legacyConfig=['protection'=>$protection,'ownership'=>$legacyOwner];
    $ok(Funds::commercialEvidence($web,$legacyConfig)($sif,42,[$lot=>$root])['verified_lots']===[$lot=>true]);
    foreach ($failures as [$fail,$expected]) {
        $legacy=Funds::commercialEvidence($web,['ownership'=>$fail]+$legacyConfig);
        try {$expectFailure(static fn()=>$legacy($sif,42,[$lot=>$root]),$expected);}
        finally {$reset();}
    }
    // Empty receipt sets also pass the protection boundary.
    $sif->database='factures';$unsafe(static fn()=>$evidence($sif,42,[]));$sif->database='sif_dev';
    $view=Funds::commercialEvidence($web,['protection'=>$protection,'ownership_receipt_approval'=>$approval,
        'destination_consent'=>$liveConsent])($sif,42,[$lot=>$root],43);
    $ok($view['verified_lots']===[$lot=>true]&&$view['verified_destination_enrollment_id']===43);
    try {Funds::commercialEvidence($web,['protection'=>$protection]);throw new RuntimeException('Expected composition rejection');}
    catch (LogicException $e) {$ok(true);}
    // Exercise all three compositions through the original shared adapter.
    $changeFactoryConfig=$changeConfig+['protection'=>$protection];
    $eventContext=['uuid_event'=>'12345678-1234-4234-8234-123456789abc',
        'uuid_operation'=>'12345678-1234-4234-8234-123456789abd'];
    $decision=['operation'=>'COURSE_CHANGE','authorized'=>true,'authorization_ref'=>'change:42:43',
        'source_enrollment_id'=>42,'source_idpag'=>27,
        'destination_enrollment_id'=>43,'destination_idpag'=>28]+$eventContext;
    $authorize=static fn()=>$decision;
    $expectFailure(static fn()=>Funds::commercialEvidence($web,$changeFactoryConfig),LogicException::class);
    $readChange=static fn($authorization,$context)=>Funds::commercialEvidence(
        $web,$changeFactoryConfig,$authorization,$context)($sif,42,[$lot=>$root],43);
    $changeView=$readChange($authorize,$eventContext);
    $ok($changeView['verified_lots']===[$lot=>true]
        &&$changeView['verified_destination_enrollment_id']===43
        &&($changeView['course_change_authorization']['uuid_event']??null)===$eventContext['uuid_event']);
    foreach (['authorized'=>false,'destination_enrollment_id'=>44,'destination_idpag'=>29,
        'source_enrollment_id'=>44,'source_idpag'=>29,'uuid_event'=>$eventContext['uuid_operation'],
        'uuid_operation'=>$eventContext['uuid_event'],'operation'=>'REFUND'] as $field=>$value) {
        $denied=$readChange(static fn()=>[$field=>$value]+$decision,$eventContext);
        $ok($denied['verified_lots']===[$lot=>false]&&!isset($denied['course_change_authorization']));
    }
    // A real, individually valid alternative WEB destination is not authorized.
    $web->rows[44]=['ID'=>'44','IDPAG'=>'29']+$web->rows[43];
    $changeAdapter=Funds::commercialEvidence($web,$changeFactoryConfig,$authorize,$eventContext);
    $wrongDestination=$changeAdapter($sif,42,[$lot=>$root],44);
    $ok($wrongDestination['verified_lots']===[$lot=>false]
        &&!isset($wrongDestination['course_change_authorization']));
    unset($web->rows[44]);
    // Even the authorized enrollment must keep its exact locked payment identity.
    $web->rows[43]['IDPAG']='29';
    try {
        $wrongIdpag=$changeAdapter($sif,42,[$lot=>$root],43);
        $ok($wrongIdpag['verified_lots']===[$lot=>false]
            &&!isset($wrongIdpag['course_change_authorization']));
    } finally {$web->rows[43]['IDPAG']='28';}
    $ok($changeAdapter($sif,42,[$lot=>$root],43)['verified_lots']===[$lot=>true]);
    $denied=$readChange($authorize,null);
    $ok($denied['verified_lots']===[$lot=>false]&&!isset($denied['course_change_authorization']));
    $unapproved=Funds::commercialEvidence($web,
        ['ownership_receipt_approval'=>static fn()=>false]+$changeFactoryConfig,$authorize,$eventContext);
    $ok($unapproved($sif,42,[$lot=>$root],43)['verified_lots']===[$lot=>false]);
    $receiptOnlyAdapter=Funds::commercialEvidence($web,$sourceOnlyConfig+['protection'=>$protection]);
    $ok($receiptOnlyAdapter($sif,42,[$lot=>$root])['verified_lots']===[$lot=>true]);
    $ok($receiptOnlyAdapter($sif,42,[$lot=>$root],43)['verified_lots']===[$lot=>false]);
    $legacyWithoutConsent=Funds::commercialEvidence($web,$canonical+['protection'=>$protection]);
    $ok($legacyWithoutConsent($sif,42,[$lot=>$root],43)['verified_lots']===[$lot=>false]);
    $GLOBALS['receipt_error']=true;$ok($run()===[]);$GLOBALS['receipt_error']=false;
    $ok(Funds::verifiedReceiptReader(static fn()=>false)($sif,$web,$lot,$root,$source)===[]);
    $ok(Funds::verifiedReceiptReader(static fn()=>1)($sif,$web,$lot,$root,$source)===[]);
    $lost=Funds::verifiedReceiptReader(static function()use($web):bool {$web->active=false;return false;});
    try {$lost($sif,$web,$lot,$root,$source);throw new RuntimeException('Expected lost transaction');}
    catch (LogicException $e) {$ok(true);}
    $web->active=true;
    putenv('SIF_ENV=production');
    try {$run();throw new RuntimeException('Expected DEV guard');}
    catch (LogicException $e) {$ok(true);}
    echo "Direct owner adapter: $count assertions PASS\n";
}
