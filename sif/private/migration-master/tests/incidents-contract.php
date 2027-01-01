<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__).'/incidents.php';
use MigrationMasterIncidents as I;
$n=0;function ck(bool $b,string $label):void{global $n;if(!$b)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
$run='priority-prod-test-001';$root=sys_get_temp_dir().'/incident-test-'.bin2hex(random_bytes(6));umask(0077);mkdir($root,0700);
$folder='migration-priority-data/'.$run;
function put(string $path,array $r):void{if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,json_encode($r,JSON_THROW_ON_ERROR));chmod($path,0600);}
function rmTree(string $p):void{if(is_dir($p)&&!is_link($p)){foreach(scandir($p) as $x)if(!in_array($x,['.','..'],true))rmTree($p.'/'.$x);rmdir($p);}else unlink($p);}
function counters(int $families,int $review,int $docs,int $economy,array $reasons):array{
    return ['families'=>$families,'review'=>$review,'observed'=>$families-$review,'document_families'=>$docs,'economic_families'=>$economy,
        'pack_families'=>0,'intent_families'=>0,'reasons'=>$reasons];
}
$reasons=['ECONOMIC_PROVENANCE_REVIEW'=>3,'PAYMENT_BY_IDPAG_NOT_OBSERVED'=>3,'ORIGIN_MEMBER_LINK_REVIEW'=>3,'DOCUMENT_DEPENDENCY_REVIEW'=>1,'PENDING_ISSUE_EVIDENCE_UNAVAILABLE'=>1,'MONEY_REVIEW'=>1];
$r=['format'=>I::FORMAT,'environment'=>'production','run'=>$run,'status'=>'IN_PROGRESS','counts'=>counters(5,4,1,3,$reasons),
    'no_key'=>['gestio'=>2,'web'=>2,'intents'=>0,'payments'=>0],'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,
    'updated_at'=>'2027-01-01T10:00:00+00:00','pending_issue_observation'=>'NOT_PRESENT','private'=>'DO_NOT_SHOW'];
try{
    $s=I::summary($r,$run);
    ck($s!==null&&$s['counts']['review']===4&&array_sum($s['counts']['reasons'])>4,'overlapping reasons not summed as families');
    ck($s['counts']['observed']===1&&array_sum($s['no_key'])===4,'separate no-key rows');
    ck(I::summary(array_replace($r,['environment'=>'development']),$run)===null,'environment boundary');
    ck(I::summary(array_replace($r,['run'=>'other-prod-20270101']),$run)===null,'exact run');
    ck(I::summary(array_replace($r,['apply_authorized'=>true]),$run)===null,'no authorization accepted');
    ck(I::summary(array_replace($r,['counts'=>array_replace($r['counts'],['observed'=>3])]),$run)===null,'invalid counters rejected');
    ck(I::summary(array_replace($r,['counts'=>array_replace($r['counts'],['reasons'=>['MONEY_REVIEW'=>5]])]),$run)===null,'count cannot exceed review');
    ck(I::summary(array_replace($r,['status'=>'ERROR','no_key'=>[]]),$run)['no_key']['gestio']===null,'missing no-key observation is not zero');
    $state=['run'=>$run,'binding'=>str_repeat('a',64),'cursor'=>100,'finished'=>false,'counts'=>$r['counts']];
    put($root.'/'.$folder.'/state.json',$state);
    $cp=I::checkpoint($state,$s);
    ck($cp!==null&&$cp['cursor']===100,'same committed checkpoint');
    ck(I::checkpoint(array_replace($state,['binding'=>'bad']),$s)===null,'binding shape');
    ck(I::checkpoint(array_replace($state,['counts'=>counters(4,4,1,3,$reasons)]),$s)===null,'older checkpoint cannot support newer report');
    $new=$state;$new['cursor']=101;$new['counts']=counters(6,5,1,4,array_replace($reasons,['ECONOMIC_PROVENANCE_REVIEW'=>4,'PAYMENT_BY_IDPAG_NOT_OBSERVED'=>4,'ORIGIN_MEMBER_LINK_REVIEW'=>4]));
    ck(I::checkpoint($new,$s)['counts']['families']===6,'newer checkpoint labelled separately');
    $done=$r;$done['status']='FINISHED';ck(I::checkpoint($state,I::summary($done,$run))===null,'final report needs final checkpoint');
    $make=static fn(int $id,array $codes)=>['idpag'=>$id,'members'=>[$id+1000],'family_ids'=>[$id+2000],
        'document_ids_review'=>in_array('DOCUMENT_DEPENDENCY_REVIEW',$codes,true)?[$id+4000]:[],
        'payment_rows'=>0,'allocation_rows'=>0,'fund_rows'=>0,'nonprocessed_intents'=>0,
        'reasons'=>$codes,'assessment'=>$codes?'REVIEW_REQUIRED':'OBSERVED_NO_HOLD_IN_SCOPE','apply_authorized'=>false,'name'=>'DO_NOT_SHOW'];
    $d=$root.'/'.$folder.'/families';
    $econ=['ECONOMIC_PROVENANCE_REVIEW','PAYMENT_BY_IDPAG_NOT_OBSERVED','ORIGIN_MEMBER_LINK_REVIEW'];
    foreach([2=>$econ,10=>$econ,11=>$econ,70=>['DOCUMENT_DEPENDENCY_REVIEW','PENDING_ISSUE_EVIDENCE_UNAVAILABLE','MONEY_REVIEW'],100=>[],999=>$econ] as $id=>$codes)
        put($d.'/'.$id.'.json',$make($id,$codes));
    ck(I::index($d,$cp)===[2,10,11,70,100],'numeric order excludes uncommitted family');
    $family=I::family($make(2,$econ),2,$cp);ck($family!==null&&$family['reasons']===$econ&&!isset($family['name']),'extract only technical fields');
    ck(I::family($make(999,$econ),999,$cp)===null,'reject a file beyond committed cursor');
    ck(I::family($make(10,$econ),2,$cp)===null,'exact IDPAG match');
    ck(I::family(array_replace($make(2,$econ),['apply_authorized'=>true]),2,$cp)===null,'no apply capability');
    ck(I::family($make(2,['NOT_IN_CHECKPOINT']),2,$cp)===null,'reject uncommitted reason');
    $calls=0;$read=static function(string $rel)use($root,&$calls){$calls++;$p=$root.'/'.$rel;if(realpath($p)!==$p||!is_file($p)||is_link($p)||(fileperms($p)&0077)!==0)return null;return json_decode(file_get_contents($p),true,64,JSON_THROW_ON_ERROR);};
    $q=I::query(['inc_reason'=>'PAYMENT_BY_IDPAG_NOT_OBSERVED','inc_page'=>'1'],$s['counts']['reasons']);
    $v=I::cases($root,$s,$q,$read);
    ck($v['indexed']===5&&$v['examined']===5&&array_column($v['rows'],'id')===[2,10,11],'filter matches within bounded page');
    $q2=I::query(['inc_idpag'=>'100'],$s['counts']['reasons']);
    $exact=I::cases($root,$s,$q2,$read);
    ck($exact['kind']==='EXACT'&&$exact['rows'][0]['reasons']===[],'observed no-hold exact not resolved');
    ck(I::cases($root,$s,I::query(['inc_idpag'=>'999'],$s['counts']['reasons']),$read)['kind']==='NOT_COMMITTED','exact search cannot read future file');
    ck(I::query(['inc_idpag'=>'../state','inc_reason'=>'<script>','inc_page'=>['1']],$reasons)['invalid_id'],'reject arbitrary path and array');
    $calls=0;$html=I::render($r,$run,[],$root,$read);
    ck($calls===0,'default summary never scans family files or checkpoint');
    ck(str_contains($html,'4</strong>')&&str_contains($html,'ECONOMIC_PROVENANCE_REVIEW')&&str_contains($html,'No assignar claus noves'),'summary and route');
    ck(!str_contains($html,'DO_NOT_SHOW')&&!str_contains($html,'method="post"'),'no raw fields and no POST action');
    $html=I::render($r,$run,['inc_reason'=>'DOCUMENT_DEPENDENCY_REVIEW','inc_page'=>'1'],$root,$read);
    ck(str_contains($html,'IDPAG 70')&&!str_contains($html,'IDPAG 2</b>')&&!str_contains($html,'DO_NOT_SHOW'),'case reveals only matching technical IDs');
    chmod($d.'/70.json',0644);$v=I::cases($root,$s,I::query(['inc_page'=>'1'],$reasons),$read);
    ck($v['bad']===1,'unreadable family visible as unresolved evidence');chmod($d.'/70.json',0600);
    $before=[hash_file('sha256',$root.'/'.$folder.'/state.json'),hash_file('sha256',$d.'/70.json')];
    I::render($r,$run,['inc_page'=>'1'],$root,$read);I::render($r,$run,['inc_idpag'=>'70'],$root,$read);
    ck($before===[hash_file('sha256',$root.'/'.$folder.'/state.json'),hash_file('sha256',$d.'/70.json')],'browsing never changes checkpoints or cases');
    $case=I::render($r,$run,['inc_idpag'=>'100'],$root,$read);
    ck(str_contains($case,'SENSE HOLD OBSERVAT (no GO)')&&!str_contains($case,'RESOLT'),'no fabricated resolution');
    // 101+ committed files prove stable numeric paging and bounded read count.
    $many=$r;$many['counts']=counters(105,105,0,105,['ECONOMIC_PROVENANCE_REVIEW'=>105]);
    $manyState=array_replace($state,['cursor'=>105,'counts'=>$many['counts']]);
    rmTree($d);for($i=1;$i<=105;$i++)put($d.'/'.$i.'.json',$make($i,['ECONOMIC_PROVENANCE_REVIEW']));
    put($root.'/'.$folder.'/state.json',$manyState);$calls=0;
    $manySummary=I::summary($many,$run);$v=I::cases($root,$manySummary,I::query(['inc_page'=>'2'],$manySummary['counts']['reasons']),$read);
    ck($v['page']===2&&$v['pages']===2&&array_column($v['rows'],'id')===[101,102,103,104,105]&&$calls===6,'only the selected numeric block plus checkpoint read');
    $v=I::cases($root,$manySummary,I::query(['inc_page'=>'1'],$manySummary['counts']['reasons']),$read);
    ck(count($v['rows'])===I::PAGE,'page hard limit');
    ck(count(I::routes())>=24&&str_contains(I::route('UNKNOWN_FUTURE_CODE')[1],'no catalogat'),'known routing and safe fallback');
    ck(str_contains(I::url(['inc_reason'=>'MONEY_REVIEW','inc_page'=>2]),'inc_reason=MONEY_REVIEW&inc_page=2'),'same authenticated GET route');
    $owner=file_get_contents(dirname(__DIR__,2).'/migration-priority/priority.php');
    preg_match_all("/\\\$codes\\[(?:'([A-Z_]+)'|)\\](?:=true|='([A-Z_]+)')/",$owner,$matches,PREG_SET_ORDER);
    $emitted=['COHORT_TOO_LARGE'];
    foreach($matches as $match){$code=$match[1]?:($match[2]??'');if($code)$emitted[]=$code;}
    ck(count(array_unique($emitted))>=20&&!array_diff(array_unique($emitted),array_keys(I::routes())),'all emitted priority reason codes catalogued');
    echo "$n incident checks PASS\n";
}finally{rmTree($root);}
