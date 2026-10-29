<?php

declare(strict_types=1);

// This test isolates the NEW reader and its pure policy. The pre-existing
// UsocSecretaryDenialOffer::validate implementation is replaced with a spy;
// its own coverage and real MySQL integration remain independent gates.
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
    final class UsocSecretaryDenialOffer
    {
        public function validate(\PDO $web, array $row, ?string $requestId = null): array
        {
            if (!$web instanceof \Uc019DeniedProofFakePdo) {
                throw new \RuntimeException('Unexpected mocked WEB DB');
            }
            $stmt = $web->prepare('SELECT * FROM usoc_secretary_denial_offer WHERE ID_INSC = ? LIMIT 2');
            $stmt->execute([$row['ID']]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || ($rows[0]['request_id'] ?? null) !== $requestId) {
                throw SifException::conflict('Frozen USOC offer not found for request');
            }
            return $rows[0];
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/src/Exception/SifException.php';
    require_once dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
    require_once dirname(__DIR__) . '/src/Service/UsocDeniedOfferCheckoutProof.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\UsocDeniedOfferCheckoutProof;

    final class Uc019DeniedProofFakePdo extends \PDO
    {
        public array $queries = [];
        public array $arguments = [];
        public array $sourceRows = [];
        public array $courseRows = [['ID_PREU'=>42,'HORES'=>20]];
        public array $decisionRows = [];
        public array $offerRows = [];
        public bool $dbError = false;
        public function __construct() {}
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            if ($this->dbError) throw new \PDOException('Synthetic unavailable schema');
            if (preg_match('/^SELECT\b/i', ltrim($query)) !== 1) {
                throw new \RuntimeException('USOC proof attempted a write');
            }
            $this->queries[] = $query;
            if (str_contains($query, 'FROM usoc_validation_decision')) $rows = $this->decisionRows;
            elseif (str_contains($query, 'FROM usoc_secretary_denial_offer')) $rows = $this->offerRows;
            elseif (str_contains($query, 'FROM curs')) $rows = $this->courseRows;
            elseif (str_contains($query, 'FROM inscripcions')) $rows = $this->sourceRows;
            else throw new \RuntimeException('Unexpected SELECT');
            return new Uc019DeniedProofFakeStatement($this, $rows);
        }
    }
    final class Uc019DeniedProofFakeStatement extends \PDOStatement
    {
        public function __construct(private Uc019DeniedProofFakePdo $db, private array $rows) {}
        public function execute(?array $params = null): bool { $this->db->arguments[] = $params; return true; }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        { return $this->rows[0] ?? false; }
    }

    $context = [
        'inscription' => [
            'ID'=>101, 'IDPAG'=>201, 'ANY'=>2026, 'MES'=>'10', 'CURS'=>'EX',
            'DATA_INSC'=>'2026-10-10 12:00:00', 'TIPUS_DESC'=>1, 'VALID_DESC'=>2,
            'A_PAGAR'=>'80.00', 'USOC_PAYMENT_MODEL'=>null, 'ENTITAT'=>null,
        ],
        'course'=>['ID_PREU'=>42, 'HORES'=>20, 'NOM_CURS'=>'Curs de prova'],
    ];
    $source = $context['inscription'];
    $request = '12345678-1234-4234-8234-1234567890ab';
    $decision = ['REQUEST_ID'=>$request, 'STATE'=>'COMMITTED', 'ID_INSC'=>101,
                 'DESIRED_VALID_DESC'=>2, 'ACTOR_ID'=>'SEC-TEST'];
    $offer = ['original_model'=>'ENTITY_FINANCING', 'request_id'=>$request,
              'target_type'=>1, 'id_preu'=>42, 'base_amount'=>'100.00',
              'discount_amount'=>'20.00', 'net_amount'=>'80.00', 'student_amount'=>'80.00', 'entity_amount'=>'0.00'];
    $proof = new UsocDeniedOfferCheckoutProof();
    $pass = 0;
    $assertSame = static function(mixed $expected, mixed $actual, string $label) use (&$pass): void {
        if ($expected !== $actual) throw new \RuntimeException($label.' expected '.var_export($expected,true).' got '.var_export($actual,true));
        ++$pass;
    };
    $reject = static function(callable $fn, string $label, int $code=409) use (&$pass): void {
        try { $fn(); }
        catch (SifException $error) {
            if ($error->getCode() !== $code) throw new \RuntimeException($label.': bad status '.$error->getCode());
            ++$pass; return;
        }
        throw new \RuntimeException($label.': expected denial');
    };
    $result = UsocDeniedOfferCheckoutProof::assertMatches($context,$source,$decision,$offer,1);
    foreach (['source'=>'WEB_USOC_DENIAL_OFFER_AND_SIF_COMMITTED','id_insc'=>101,
        'idpag'=>201,'request_id'=>$request,'target_type'=>1,'price_id'=>42,
        'base_amount'=>'100.00','discount_amount'=>'20.00','net_amount'=>'80.00'] as $field=>$expected) {
        $assertSame($expected,$result[$field],$field);
    }
    $ordinaryContext = $context;
    $ordinarySource = $source;
    $ordinaryOffer = $offer;
    $ordinaryContext['inscription']['TIPUS_DESC'] = $ordinarySource['TIPUS_DESC'] = $ordinaryOffer['target_type'] = 0;
    $ordinaryContext['inscription']['A_PAGAR'] = $ordinarySource['A_PAGAR'] = $ordinaryOffer['net_amount'] = $ordinaryOffer['base_amount'];
    $ordinaryOffer['discount_amount'] = '0.00';
    $ordinaryOffer['student_amount'] = '100.00';
    $assertSame(0, UsocDeniedOfferCheckoutProof::assertMatches($ordinaryContext,$ordinarySource,$decision,$ordinaryOffer,0)['target_type'], 'ordinary offer');
    $reject(fn()=>UsocDeniedOfferCheckoutProof::assertMatches($context,$source,$decision,$offer,0),'AP cannot be ordinary');
    foreach ([
      ['source', 'IDPAG', 202], ['source','CURS','OTHER'], ['source','MES','09'],
      ['source','ANY',2027], ['source','DATA_INSC','2026-10-11 12:00:00'],
      ['source','VALID_DESC',1], ['source','TIPUS_DESC',4], ['source','USOC_PAYMENT_MODEL','AFFILIATE_DISCOUNT'],
      ['source','ENTITAT','USOC'], ['source','A_PAGAR','90.00'], ['source','A_PAGAR',80.0],
      ['decision','STATE','REQUESTED'], ['decision','STATE','REVIEW_REQUIRED'],
      ['decision','REQUEST_ID','00000000-0000-4000-8000-000000000000'],
      ['decision','ACTOR_ID',''],['decision','ID_INSC',999],
      ['decision','DESIRED_VALID_DESC',1],
      ['offer','original_model','UNKNOWN'],['offer','target_type',0],
      ['offer','id_preu',43],['offer','base_amount','120.00'],
      ['offer','net_amount','90.00'],['offer','discount_amount','40.00'],
      ['offer','base_amount','100.001'],['offer','student_amount','79.00'],['offer','entity_amount','1.00'],
    ] as [$where,$key,$value]) {
        $s=$source;$d=$decision;$o=$offer;
        if($where==='source')$s[$key]=$value;
        if($where==='decision')$d[$key]=$value;
        if($where==='offer')$o[$key]=$value;
        $reject(static fn()=>UsocDeniedOfferCheckoutProof::assertMatches($context,$s,$d,$o,1), "$where.$key");
    }
    $overflow=$context;
    $overflow['inscription']['ID']=(string)PHP_INT_MAX.'1';
    $reject(static fn()=>UsocDeniedOfferCheckoutProof::assertMatches($overflow,$source,$decision,$offer),'large ID rejected');
    $missingContext=[];
    $reject(static fn()=>UsocDeniedOfferCheckoutProof::assertMatches($missingContext,$source,$decision,$offer),'missing context');

    // The production LegacyCourseSnapshotRepository SELECT intentionally
    // omits USOC_PAYMENT_MODEL for the reclassified TYPE 0/1 context.
    $canonicalContext = $context;
    unset($canonicalContext['inscription']['USOC_PAYMENT_MODEL']);
    $assertSame('80.00', UsocDeniedOfferCheckoutProof::assertMatches(
        $canonicalContext,$source,$decision,$offer,1
    )['net_amount'],'canonical TYPE 0/1 projection without model column');
    $tamperedContext = $context;
    $tamperedContext['inscription']['USOC_PAYMENT_MODEL'] = 'ENTITY_FINANCING';
    $reject(static fn()=>UsocDeniedOfferCheckoutProof::assertMatches(
        $tamperedContext,$source,$decision,$offer,1
    ),'trusted context cannot contradict null model');
    $web = new Uc019DeniedProofFakePdo();$web->sourceRows=[$source];$web->offerRows=[$offer];
    $sif = new Uc019DeniedProofFakePdo();$sif->decisionRows=[$decision];
    $verified=$proof->load($sif,$web,$context,1);
    $assertSame('80.00',$verified['net_amount'],'source-bound load');
    $assertSame([[101,201],[2026,'10','EX'],[101]],$web->arguments,'WEB identity + course + offer requests');
    $assertSame([[101]],$sif->arguments,'SIF decision request');
    $assertSame(3,count($web->queries),'three WEB SELECTs');
    $assertSame(1,count($sif->queries),'one SIF SELECT');
    $assertSame(true,str_contains($web->queries[0],'NOT EXISTS'),'unique IDPAG filter');
    $assertSame(true,str_contains($web->queries[1],'FROM curs') && str_contains($web->queries[1],'LIMIT 2'),'unique course edition guard');
    $assertSame(true,str_contains($sif->queries[0],'ORDER BY ID DESC LIMIT 1'),'latest journal row');
    $dbMissing=new Uc019DeniedProofFakePdo();$dbMissing->decisionRows=[$decision];
    $webMissing=new Uc019DeniedProofFakePdo();$webMissing->sourceRows=[];
    $reject(static fn()=>$proof->load($dbMissing,$webMissing,$context,1),'missing WEB enrollment');
    $webDouble=new Uc019DeniedProofFakePdo();$webDouble->sourceRows=[$source,$source];
    $reject(static fn()=>$proof->load($dbMissing,$webDouble,$context,1),'duplicated WEB rows');
    foreach ([[],[['ID_PREU'=>42,'HORES'=>20],['ID_PREU'=>42,'HORES'=>20]],
              [['ID_PREU'=>43,'HORES'=>20]],[['ID_PREU'=>42,'HORES'=>21]]] as $badCourses) {
        $webCourse=new Uc019DeniedProofFakePdo();
        $webCourse->sourceRows=[$source];$webCourse->courseRows=$badCourses;
        $reject(static fn()=>$proof->load($sif,$webCourse,$context,1),'course unique price and hours preflight');
        $assertSame(2,count($webCourse->queries),'bad course halts before SIF journal');
    }
    $webDecision=new Uc019DeniedProofFakePdo();$webDecision->sourceRows=[$source];
    $reject(static fn()=>$proof->load($dbMissing,$webDecision,$context,1),'absent denial offer');
    $sifMissing=new Uc019DeniedProofFakePdo();$sifMissing->decisionRows=[];
    $reject(static fn()=>$proof->load($sifMissing,$webDecision,$context,1),'missing committed journal');
    $sifError=new Uc019DeniedProofFakePdo();$sifError->dbError=true;
    $reject(static fn()=>$proof->load($sifError,$webDecision,$context,1),'SIF read failure',503);
    $webError=new Uc019DeniedProofFakePdo();$webError->dbError=true;
    $reject(static fn()=>$proof->load($sif,$webError,$context,1),'WEB read failure',503);
    $reject(static fn()=>$proof->load($sif,$web,$context,4),'invalid requested target',422);
    echo "UC019 denied offer read-only proof: {$pass} PASS / 0 FAIL (real policy, simulated PDO, stub of existing offer validator)\n";
}
