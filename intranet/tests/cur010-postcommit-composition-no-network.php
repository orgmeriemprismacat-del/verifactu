<?php
declare(strict_types=1);
// Run only from the isolated CUR-010 composition branch. No SMTP/network.
require __DIR__.'/intra-course-state-activation-composition-fakepdo.php';
require_once __DIR__.'/../app/Cur010ActivationNoticeSnapshot.php';
putenv('SIF_ENV=development');

$intranet=new class {
    public function getDataObertura($date) { return '2026-12-20'; }
    public function getAuthSMTP_Secretaria() { return ['secretaria@formacio.prisma.cat','synthetic-only','Secretaria PrisMa']; }
};
$operator=new class {
    private function value(string $v): object { return new class($v) {
        public function __construct(private string $v) {}
        public function get() { return $this->v; }
    }; }
    public function getNom(){return $this->value('Operadora');}
    public function getCognom(){return $this->value('Prova');}
    public function getDepart(){return $this->value('Secretaria');}
};
$edition=['ANY'=>2026,'MES'=>'12','CURS'=>'ABC','ESTAT'=>'1','ID_AULA'=>7,'NOM_CURS'=>'Curs de prova','DATAI'=>'2026-12-20'];
$tutorRow=['DNI'=>'TEST_TUTOR','NOM'=>'Fixture','COGNOMS'=>'Prova','MAIL_PRISMA'=>'tutor@example.invalid','MAIL_PERSONAL'=>'personal@example.invalid'];
$studentRow=['ID'=>9,'ANY'=>2026,'MES'=>'12','CURS'=>'ABC','NOM'=>'Alumna','COGNOMS'=>'Prova','DNI'=>'TEST',
    'CORREU'=>'alumna@example.invalid','TELEFON'=>'000000000','IDPAG'=>99,'TIPUS_INSC'=>'I','ENTITAT'=>'','INSC CURS'=>'0',
    'correu_pendent_inici'=>'1','correu_pendent_inici_gen'=>'0'];
$editionRead=['SELECT `ANY`,MES,CURS,ESTAT',$legacy,[$edition]];
$tutorRead=['SELECT DISTINCT p.DNI',[7,'TEST_TUTOR'],[$tutorRow]];
$studentRead=['SELECT ID,`ANY`,MES,CURS',[9,...$legacy],[$studentRow]];
$payReads=0;$links=0;
$readPayment=static function(array $read) use($id,&$payReads):array {
    ++$payReads;
    eq($read['recipient']['ID'],9,'own enrollment');
    return ['operation_id'=>$id,'edition_id'=>'2026ABC12','enrollment_id'=>'9','idpag'=>'99',
        'paid_cents'=>4000,'total_cents'=>10000,'outstanding_cents'=>6000,'payment_method_label'=>'targeta'];
};
$resolve=static function(array $scope,string $env) use(&$links):string {
    ++$links;eq($scope['enrollment_id'],'9','scope');eq($env,'development','PAY environment');
    return 'https://pay-dev.prisma.cat/pagament/#synthetic-token';
};
foreach (['qa','review','accepted','no_payment'] as $case) {
    $steps=$activeSteps;
    // One scoped read per intent plus a fresh read before each original envelope.
    for($i=0;$i<6;++$i) array_push($steps,$editionRead,$tutorRead);
    for($i=0;$i<($case==='no_payment'?1:3);++$i) array_push($steps,$editionRead,$studentRead);
    $db=new CourseStateCompositionDb($steps);$mailCalls=0;$payReads=0;$links=0;
    $transport=static function(array $m) use($db,$case,&$mailCalls):string {
        eq($db->inTransaction(),false,'no SMTP in transaction');
        ++$mailCalls;
        if ($case==='review' && $mailCalls===1) throw new RuntimeException('synthetic SMTP ambiguity');
        // A natural acceptance reported by QA must never set flags.
        return $case==='accepted'?'accepted':'qa';
    };
    $manager=IntranetCourseStateManager::withCommunications($db,$intranet,$operator,
        $case==='no_payment'?null:$readPayment,$resolve,$transport);
    $out=$manager->confirm('operator',$ed,'PENDENT','ACTIU','',$id,null);
    eq($out['changed'],true,'academic change preserved');
    $expected=match($case) {
        'qa'=>['selected'=>2,'accepted'=>0,'qa'=>2,'review'=>0,'not_sent'=>0],
        'review'=>['selected'=>2,'accepted'=>0,'qa'=>1,'review'=>1,'not_sent'=>0],
        'accepted'=>['selected'=>2,'accepted'=>0,'qa'=>0,'review'=>2,'not_sent'=>0],
        'no_payment'=>['selected'=>2,'accepted'=>0,'qa'=>1,'review'=>0,'not_sent'=>1],
    };
    eq($out['communications'],$expected,'separate communication summary');
    eq($mailCalls,$case==='no_payment'?5:7,'other envelopes remain independent');
    eq($payReads,$case==='no_payment'?0:1,'one economic read for student');
    eq($links,$case==='no_payment'?0:1,'one PAY resolution for student and copy');
    eq($db->steps,[],'no unplanned SQL or QA flag writes');
}
echo "4 postcommit communication composition scenarios PASS (no network)\n";
