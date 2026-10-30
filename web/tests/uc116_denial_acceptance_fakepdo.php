<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/inc/Uc116DocumentaryAcceptanceService.php';
class Uc116AcceptPdo extends PDO {
    public bool $active=false;
    public array $state;
    public int $commits=0,$rollbacks=0;
    private ?array $saved=null;
    public function __construct() {
        $this->state=[
            'params'=>[['VALOR'=>'test-super-secret']],
            'receipt'=>[], 'enrollment'=>['ID'=>42,'IDPAG'=>710,'DNI'=>'AB-123456','CURS'=>'COURSE','ANY'=>'2026','MES'=>'10',
                'INSC CURS'=>'0','TIPUS_DESC'=>5,'VALID_DESC'=>0,'PAGAMENT'=>'0.00','A_PAGAR'=>'65.00',
                'GENERAT'=>0,'FACTURA_RELACIONADA'=>null,'USOC_PAYMENT_MODEL'=>null],
            'projection'=>['ID_INSC'=>42,'IDPAG'=>710,'ORIGINAL_TYPE'=>5,'ORIGINAL_AMOUNT'=>'65.00',
                'DECISION'=>'REJECTED','STATE'=>'AWAITING_RECONFIRMATION',
                'UUID_VALIDATION'=>'12345678-1234-4234-8234-123456789012','REQUEST_ID'=>'UC116:review:abcdef',
                'TARGET_TYPE'=>1,'TARGET_AMOUNT'=>'82.00','BASE_AMOUNT'=>'100.00'],
            'accepted'=>null,'course'=>[['ID_PREU'=>12,'HORES'=>'30']],
            'preu'=>[['AMOUNT'=>'100.00']], 'discount'=>[['AMOUNT'=>'82.00']],
            'is_ap'=>true,'fail_update'=>false,'reissue_audits'=>[],'engines'=>[
                ['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],
                ['TABLE_NAME'=>'uc107_enrollment_receipt','ENGINE'=>'InnoDB'],
                ['TABLE_NAME'=>'discount_documentary_projection','ENGINE'=>'InnoDB'],
                ['TABLE_NAME'=>'discount_documentary_acceptance','ENGINE'=>'InnoDB']],
        ];
    }
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{$this->saved=$this->state;$this->active=true;$GLOBALS['webTx']=true;return true;}
    public function commit():bool{$this->saved=null;$this->active=false;$GLOBALS['webTx']=false;$this->commits++;return true;}
    public function rollBack():bool{$this->state=$this->saved;$this->saved=null;$this->active=false;$GLOBALS['webTx']=false;$this->rollbacks++;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new Uc116AcceptStmt($this,$query);}
}
class Uc116AcceptStmt extends PDOStatement {
    private array $rows=[];private int $affected=0;
    public function __construct(public Uc116AcceptPdo $db,public string $sql){}
    public function execute(?array $params=null):bool {
        $p=$params??[];$s=&$this->db->state;$q=$this->sql;$this->rows=[];$this->affected=0;
        if(str_contains($q,'information_schema.TABLES'))$this->rows=$s['engines'];
        elseif(str_contains($q,'FROM uc107_confirmation_reissue_audit')) {
            $this->rows=[];
            foreach($s['reissue_audits'] as $proof) {
                if((int)$proof['ENROLLMENT_ID']!==(int)$p[0]
                    ||$proof['TOKEN_SHA256']!==$p[1]||$proof['AGE_SECONDS']>(int)$p[2]
                    ||!in_array($proof['CHANNEL'],['PORTAL','SECRETARIA'],true))continue;
                $this->rows[]=$proof;
            }
        }
        elseif(str_contains($q,'FROM params WHERE'))$this->rows=$s['params'];
        elseif(str_contains($q,'FROM uc107_enrollment_receipt'))$this->rows=($s['receipt'] && ($p[0]??null)===($s['receipt_request_hash']??null) && (int)($p[1]??0)===42)?[$s['receipt']]:[];
        elseif(str_contains($q,'FROM inscripcions WHERE ID=?'))$this->rows=[$s['enrollment']];
        elseif(str_contains($q,'FROM discount_documentary_projection'))$this->rows=[$s['projection']];
        elseif(str_contains($q,'FROM discount_documentary_acceptance'))$this->rows=$s['accepted']?[$s['accepted']]:[];
        elseif(str_contains($q,'FROM curs WHERE'))$this->rows=$s['course'];
        elseif(str_contains($q,'FROM preu WHERE'))$this->rows=$s['preu'];
        elseif(str_contains($q,'FROM inscripcions WHERE DNI'))$this->rows=$s['is_ap']?[['ID'=>10]]:[];
        elseif(str_contains($q,'FROM descomptes WHERE'))$this->rows=$s['discount'];
        elseif(str_starts_with($q,'INSERT INTO discount_documentary_acceptance')) {
            $s['accepted']=['ID_INSC'=>$p[0],'IDPAG'=>$p[1],'REQUEST_ID'=>$p[2],'REVIEW_REQUEST_ID'=>$p[3],
                'UUID_VALIDATION'=>$p[4],'RECEIPT_REQUEST_HASH'=>$p[5],'ORIGINAL_TYPE'=>$p[6],
                'TARGET_TYPE'=>$p[7],'ORIGINAL_AMOUNT'=>$p[8],'TARGET_AMOUNT'=>$p[9],
                'CAPABILITY_KIND'=>$p[10]??'UC107_REQUEST'];
            $this->affected=1;
        }
        elseif(str_starts_with($q,'UPDATE inscripcions')){
            if($s['fail_update'])return true;
            $s['enrollment']['TIPUS_DESC']=$p[0];$s['enrollment']['VALID_DESC']=1;$s['enrollment']['A_PAGAR']=$p[1];$this->affected=1;
        } else throw new RuntimeException('Unexpected SQL: '.$q);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,...$args):array{return $this->rows;}
    public function rowCount():int{return $this->affected;}
}
$pass=0;
function ok(bool $condition,string $msg):void{global $pass;if(!$condition)throw new RuntimeException('FAIL '.$msg);$pass++;}
function blocked(callable $call,string $msg):void{try{$call();}catch(Throwable){ok(true,$msg);return;}throw new RuntimeException('Unexpected success '.$msg);}
$svc=new Uc116DocumentaryAcceptanceService();
$secret=str_repeat('a',64);$key='test-super-secret';$token=Uc107ConfirmationTokenV2::issue(42,$key,'COURSE');
$uuid='12345678-1234-4234-8234-123456789012';$calls=0;
$check=function(array $binding)use(&$calls,$uuid){$calls++;if(isset($GLOBALS['webTx'])&&$GLOBALS['webTx']===true)throw new RuntimeException('SIF lookup while WEB transaction locked');if($binding['id_insc']!==42||$binding['idpag']!==710
    ||$binding['uuid_validation']!==$uuid
    ||$binding['subject_party_key']!=='legacy-dni-sha256:'.hash('sha256','AB123456'))throw new RuntimeException('Bad SIF binding');
    return ['eligible'=>true,'decision'=>'REJECTED','projection_status'=>'AWAITING_RECONFIRMATION'];};
$init=function()use($secret,$token){$db=new Uc116AcceptPdo();$db->state['receipt_request_hash']=hash('sha256',$secret);$db->state['receipt']=['ID_INSC'=>42,'IDPAG'=>710,
    'RETURN_TOKEN'=>$token,'CHANNEL'=>'CURS','STATUS'=>'COMMITTED'];return $db;};
$id='12345678-1234-4234-8234-123456789012';
$db=$init();$a=$svc->process($db,'preview',$token,$secret,null,null,$check);
ok($a['state']==='AWAITING_RECONFIRMATION'&&$a['target_amount']==='82.00','preview');
ok($db->state['accepted']===null,'preview nonmutating');
$a=$svc->process($db,'accept',$token,$secret,$id,'82.00',$check);
ok($a['state']==='ACCEPTED'&&!$a['idempotency_reused'],'accepted');
ok($db->state['enrollment']['TIPUS_DESC']===1&&$db->state['enrollment']['VALID_DESC']===1,'WEB updated');
ok($db->state['enrollment']['A_PAGAR']==='82.00','price updated');
ok($db->state['accepted']['REQUEST_ID']===$id,'durable unique acceptance');
$before=$calls;$a=$svc->process($db,'accept',$token,$secret,$id,'82.00',$check);
ok($a['idempotency_reused']===true,'idempotent replay');ok($calls===$before,'replay no SIF extra operations');
$a=$svc->process($db,'preview',$token,$secret,null,null,$check);ok($a['state']==='ACCEPTED','accepted preview');
blocked(fn()=>$svc->process($db,'accept',$token,$secret,'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','82.00',$check),'different replay id rejected');
foreach(['preview','accept'] as $act){
    $db=$init();$db->state['receipt']['RETURN_TOKEN']='wrong';
    blocked(fn()=>$svc->process($db,$act,$token,$secret,$id,'82.00',$check),'receipt mismatch '.$act);
}
foreach ([['PAGAMENT','0.01'],['GENERAT',1],['DNI','ZZ8888'],['VALID_DESC',1],['INSC CURS','D'],['TIPUS_DESC',4],['USOC_PAYMENT_MODEL','ENTITY_FINANCING']] as [$field,$value]){
    $db=$init();$db->state['enrollment'][$field]=$value;
    blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',$check),'invalid enrollment '.$field);
    ok($db->state['accepted']===null,'rollback '.$field);
}
foreach([['TARGET_AMOUNT','83.00'],['BASE_AMOUNT','101.00'],['TARGET_TYPE',0],['STATE','APPLIED'],['DECISION','APPROVED']] as [$field,$value]) {
    $db=$init();$db->state['projection'][$field]=$value;
    blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',$check),'invalid projection '.$field);
}
$db=$init();$db->state['is_ap']=false;
blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',$check),'eligibility changed');
$db=$init();$db->state['preu'][0]['AMOUNT']='103.00';
blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',$check),'base tariff changed');
$db=$init();$db->state['discount'][0]['AMOUNT']='83.00';
blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',$check),'AP tariff changed');
$db=$init();$db->state['fail_update']=true;
blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',$check),'update lost race');
ok($db->state['accepted']===null&&$db->state['enrollment']['VALID_DESC']===0,'rollback journal and enrollment together');
$db=$init();$db->state['projection']['TARGET_TYPE']=0;$db->state['projection']['TARGET_AMOUNT']='100.00';$db->state['is_ap']=false;
$ordinary=$svc->process($db,'accept',$token,$secret,$id,'100.00',$check);
ok($ordinary['target_type']===0&&$ordinary['target_amount']==='100.00','ordinary alternative');
$db=$init();blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'83.00',$check),'POST amount mismatch');
$db=$init();blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',fn($data)=>['eligible'=>false]),'SIF ack required');
$db=$init();blocked(fn()=>$svc->process($db,'preview',$token,str_repeat('b',64),null,null,$check),'request token mismatch');
$db=$init();$db->state['engines'][0]['ENGINE']='MyISAM';
blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',$check),'MyISAM rejected');
ok($db->state['accepted']===null && !$db->inTransaction(),'no partial nontransactional mutations');
$db=$init();array_pop($db->state['engines']);
blocked(fn()=>$svc->process($db,'accept',$token,$secret,$id,'82.00',$check),'missing journal table rejected');

putenv('SIF_ENV=development');
putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=1');
putenv('WEB_UC116_REISSUED_RECEIPT_ENABLED=1');
putenv('WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS=300');
$recover=Uc107ConfirmationTokenV2::issue(42,$key,'COURSE');
$proof=['REQUEST_HASH'=>str_repeat('e',64),'ENROLLMENT_ID'=>42,'CHANNEL'=>'PORTAL',
    'TOKEN_SHA256'=>hash('sha256',$recover),'ACTOR_ID'=>'P:'.str_repeat('a',64),
    'VERIFICATION_REF'=>'SELF_SERVICE','AGE_SECONDS'=>10];
$recoveryFixture=function()use($init,$proof){
    $db=$init();$db->state['reissue_audits']=[$proof];
    $db->state['engines'][]=['TABLE_NAME'=>'uc107_confirmation_reissue_audit','ENGINE'=>'InnoDB'];
    return $db;
};
$db=$recoveryFixture();
$proposal=$svc->process($db,'preview',$recover,'',null,null,$check);
ok($proposal['state']==='AWAITING_RECONFIRMATION','audited recovery preview');
ok($db->state['accepted']===null,'audited recovery preview did not write');
$accepted=$svc->process($db,'accept',$recover,'',$id,'82.00',$check);
ok($accepted['state']==='ACCEPTED','audited recovery accepted');
ok($db->state['accepted']['CAPABILITY_KIND']==='AUDITED_REISSUE','recovery provenance durable');
ok($db->state['accepted']['RECEIPT_REQUEST_HASH']===hash('sha256',"UC116_REISSUED_V2_ACCEPTANCE\0".$recover),'recovery journal domain separated');
$replayed=$svc->process($db,'accept',$recover,'',$id,'82.00',$check);
ok($replayed['idempotency_reused']===true,'audited replay');
$db=$recoveryFixture();$db->state['reissue_audits']=[];
blocked(fn()=>$svc->process($db,'preview',$recover,'',null,null,$check),'no audit cannot replace UC107 request token');
$db=$recoveryFixture();$db->state['reissue_audits'][0]['AGE_SECONDS']=500;
blocked(fn()=>$svc->process($db,'accept',$recover,'',$id,'82.00',$check),'expired reissue refused');
$db=$recoveryFixture();$db->state['reissue_audits'][]=$proof;
blocked(fn()=>$svc->process($db,'accept',$recover,'',$id,'82.00',$check),'duplicate audit refused');
$db=$recoveryFixture();array_pop($db->state['engines']);
blocked(fn()=>$svc->process($db,'accept',$recover,'',$id,'82.00',$check),'reissue table InnoDB required');
$db=$recoveryFixture();$db->state['reissue_audits'][0]['CHANNEL']='SECRETARIA';
ok($svc->process($db,'accept',$recover,'',$id,'82.00',$check)['state']==='ACCEPTED','secretary reissued acceptance');
$db=$recoveryFixture();putenv('WEB_UC116_REISSUED_RECEIPT_ENABLED=0');
blocked(fn()=>$svc->process($db,'accept',$recover,'',$id,'82.00',$check),'recovery flag off');
putenv('WEB_UC116_REISSUED_RECEIPT_ENABLED=1');
echo "UC116 denial acceptance fake PDO: $pass PASS / 0 FAIL\n";
