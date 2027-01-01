<?php
declare(strict_types=1);
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);

/** Authenticated read-only issue triage. No commands, owner invocation,
 * database access, authorization, persisted triage or checkpoint changes. */
final class MigrationMasterIncidents
{
    const FORMAT='PRISMA_MIGRATION_OPERATIONAL_PRIORITY_V1';
    const PAGE=100;
    const MAX_DIRECTORY=200000;
    const MAX_SCAN_SECONDS=0.75;
    const LABELS=['gestio'=>'GESTIO · inscripcions','web'=>'WEB · inscripcions','intents'=>'SIF · intents','payments'=>'SIF · cobraments'];
    /** Suggestions, not an actual classification of active vs historical:
     * the family report does not publish active membership or settlement. */
    static function routes():array{
        return [
            'MONEY_REVIEW'=>['A1 · imports','Imports desconeguts, negatius o incoherents.','Contrasta A_PAGAR i PAGAMENT amb l’original i el circuit de cobrament. No ajustis imports per quadrar-los.','priority-check · economics · responsable WEB/SIF'],
            'UNKNOWN_STATE'=>['A1 · estat','Estat de matrícula desconegut.','Contrasta l’estat original i els canvis posteriors amb el propietari de WEB. No dedueixis un estat natiu.','priority-check · responsable WEB'],
            'FAMILY_INVALID'=>['A1 · identitat','Referència de família documental no vàlida.','Contrasta la referència original, la família completa i les claus; no inventis numeració.','schema-check · audit · responsable fiscal'],
            'WEB_COUNTERPART_MISSING'=>['A1 · identitat','Membre GESTIO sense contrapart WEB observada.','Comprova la clau i el manifest d’inscripcions ja aplicat. Preserva altes noves i no tornis a importar el pla.','coverage · lots WEB (contrast original)'],
            'NO_WEB_COHORT'=>['A1 · identitat','No s’ha observat la matrícula de l’IDPAG.','Revisa l’origen directe del moviment o intent amb el propietari natiu; no creïs una matrícula.','coverage · economics · responsable WEB/SIF'],
            'COHORT_TOO_LARGE'=>['A1 · integritat','Família fora del límit segur de membres.','Contrasta tota la cohort amb un cens específic abans de decidir; no la parteixis arbitràriament.','priority-check · responsable WEB/SIF'],
            'DOCUMENT_FAMILY_TOO_LARGE'=>['A1 · integritat','Família documental fora del límit segur.','Contrasta tots els originals i la cadena; no divideixis un manifest segellat.','audit · responsable fiscal'],
            'SHARED_OR_FOREIGN_MEMBER_REVIEW'=>['A1 · titularitat','Vincle de membre compartit o aliè.','Comprova titularitat, IDPAG i membres originals. Bloqueja el flux afectat fins acreditar la relació.','audit · responsable fiscal'],
            'INTENT_REVIEW_NO_BANK_QUERY'=>['A1 · cobrament','Intent no processat; estat bancari no acreditat.','Revisa la cua i rebuts locals amb el propietari dels intents. No reintentar ni deduir cobrament o impagament.','services-check · responsable Redsys/SIF'],
            'PACK_REVIEW'=>['A1 · PACK','PACK amb discrepància o cas pendent.','Contrasta total, membres, preus i proves dels pagaments. Només PREVIEW quan es compleixin les portes; normalització final separada.','pack-preview · pack-prepare · pack-reconcile'],
            'SESSION_CLOCK_REVIEW'=>['A1 · entorn','Rellotges de sessió no concordants.','Contrasta identitat i connexions dels servidors abans de confiar en l’ordre temporal.','schema-check · services-check'],
            'LEGACY_FAMILY_NOT_FOUND'=>['A2 · document','Família original no observada a GESTIO.','Busca la referència original i els plans aplicats; no generis una factura substitutiva.','coverage · audit'],
            'DOCUMENT_DEPENDENCY_REVIEW'=>['A2 · document','Original sense cobertura fiscal acreditada en aquest contrast.','Identifica els IDs originals als manifests dels set plans i revisa els claims; només el pla disjunt que realment falti.','audit · plans documentals 1–7'],
            'PENDING_ISSUE_EVIDENCE_UNAVAILABLE'=>['A2 · prova','No és observable l’evidència de pendent d’emissió.','Contrasta estructura i prova original. Taula absent no vol dir cap pendent; no inventis registres ni creïs DDL des del panell.','schema-check · audit'],
            'PENDING_ISSUE_REVIEW'=>['A2 · prova','Original pendent d’emissió observat.','Revisa la prova del propietari fiscal; pendent no equival a emès. No emetre ni numerar per la migració.','audit · responsable fiscal'],
            'HISTORIC_BRIDGE_REVIEW'=>['A2 · vincle','Pont històric no acreditat exactament.','Contrasta els ponts originals i els manifests ja aplicats. No reexecutis un pla ni creïs un vincle deduït.','audit · plans documentals 1–7'],
            'ORIGIN_MEMBER_LINK_REVIEW'=>['A2 · vincle','No s’ha acreditat el vincle natiu ORIGIN de la matrícula.','Compara la relació històrica i la nativa amb el model de titularitat. Un HISTORIC_LINK no és ORIGIN; no creïs vincles sintètics.','audit · economic-queue / economic-preview'],
            'PAID_WITHOUT_LEGACY_FAMILY'=>['A3 · economia','Import pagat declarat sense família documental original observada.','Contrasta prova del cobrament i relació original. No generis factures o rebuts per inferència.','economics · responsable fiscal'],
            'ECONOMIC_PROVENANCE_REVIEW'=>['A3 · economia','Hi ha indicis econòmics; procedència pendent de contrast.','Agrupa amb la resta d’avisos econòmics de la mateixa família. Històric pagat no és prova suficient de CHARGE/REFUND.','economics · economic-queue / economic-preview'],
            'PAYMENT_BY_IDPAG_NOT_OBSERVED'=>['A3 · economia','No s’ha observat payment_transaction per IDPAG.','Contrasta la font del cobrament i possibles claus alternatives, abans de reconstruir únicament moviments acreditats. No implica impagament.','economics · economic-queue / economic-preview'],
            'ALLOCATION_BY_IDPAG_NOT_OBSERVED'=>['A3 · economia','Hi ha moviment però no assignació observada per IDPAG.','Verifica el pagament original, factura i repartiment exacte abans de proposar reconstrucció.','economics · economic-queue / economic-preview'],
            'FUND_BY_IDPAG_NOT_OBSERVED'=>['A3 · economia','No s’ha observat fons relacionat amb els moviments.','Contrasta procedència i titularitat dels fons, sense deduir saldo disponible.','economics · economic-queue / economic-preview'],
            'WEB_ONLY_NATIVE_OR_REVIEW'=>['A4 · diferència','Membre només a WEB: pot ser una alta nova legítima.','Contrasta l’origen i els canvis després de la fotografia inicial; preserva dades noves.','coverage · responsable WEB'],
            'WEB_SOURCE_TARGET_DRIFT'=>['A4 · diferència','GESTIO i WEB tenen empremtes diferents.','Identifica canvis legítims i propietari de cada camp. No copiïs tota la fila ni revertis canvis posteriors.','coverage · responsable WEB'],
        ];
    }
    static function code(mixed $v):bool{return is_string($v)&&preg_match('/^[A-Z][A-Z0-9_]{1,79}$/D',$v)===1;}
    static function id(mixed $v):?int{
        if(!is_int($v)&&!is_string($v))return null;
        if(preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)!==1)return null;
        $id=(int)$v;return (string)$id===(string)$v?$id:null;
    }
    static function n(mixed $v):?int{return is_int($v)&&$v>=0?$v:null;}
    static function run(mixed $v):bool{return is_string($v)&&preg_match('/^[a-zA-Z0-9._-]{12,80}$/D',$v)===1&&!str_contains($v,'..');}
    static function route(string $reason):array{
        return self::routes()[$reason]??['A · contrast','Motiu no catalogat.','Revisa el codi amb el propietari natiu; no pressuposis una solució.','responsable WEB/SIF'];
    }
    static function counts(mixed $c):?array{
        if(!is_array($c))return null;
        $out=[];
        foreach(['families','review','observed','document_families','economic_families','pack_families','intent_families'] as $k){
            $n=self::n($c[$k]??null);if($n===null)return null;$out[$k]=$n;
        }
        if($out['review']>$out['families']||$out['observed']!==$out['families']-$out['review'])return null;
        foreach(['document_families','economic_families','pack_families','intent_families'] as $k)if($out[$k]>$out['review'])return null;
        if(!is_array($c['reasons']??null)||count($c['reasons'])>128)return null;
        $reasons=[];
        foreach($c['reasons'] as $code=>$n){
            if(!self::code($code)||self::n($n)===null||$n<1||$n>$out['review'])return null;
            $reasons[$code]=$n;
        }
        if(($out['review']>0)!==($reasons!==[]))return null;
        // Sorting is independent of family membership: reason counts overlap.
        uksort($reasons,static function($a,$b)use($reasons){
            return [self::route($a)[0],-$reasons[$a],$a]<=>[self::route($b)[0],-$reasons[$b],$b];
        });
        $out['reasons']=$reasons;return $out;
    }
    static function summary(array $r,string $run):?array{
        if(!self::run($run)||($r['format']??null)!==self::FORMAT||($r['run']??null)!==$run||($r['environment']??null)!=='production'
            ||($r['go']??null)!=='NO_GO'||($r['database_writes']??null)!==0||($r['apply_authorized']??null)!==false
            ||!in_array($r['status']??null,['IN_PROGRESS','FINISHED','ERROR'],true))return null;
        $c=self::counts($r['counts']??null);if($c===null)return null;
        $nk=$r['no_key']??null;if(!is_array($nk)||array_diff(array_keys($nk),array_keys(self::LABELS)))return null;
        $noKey=[];foreach(self::LABELS as $k=>$label){
            // An error before the no-key observation is not a zero.
            $n=self::n($nk[$k]??null);if(array_key_exists($k,$nk)&&$n===null)return null;$noKey[$k]=$n;
        }
        $time=$r['updated_at']??null;
        $time=is_string($time)&&preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D',$time)?$time:null;
        $pending=$r['pending_issue_observation']??null;
        return ['run'=>$run,'status'=>$r['status'],'counts'=>$c,'no_key'=>$noKey,'time'=>$time,
            'pending'=>in_array($pending,['OBSERVABLE','NOT_PRESENT','STRUCTURE_REVIEW'],true)?$pending:'UNKNOWN',
            'code'=>self::code($r['code']??null)?$r['code']:null];
    }
    static function checkpoint(?array $s,array $summary):?array{
        if(!$s||($s['run']??null)!==$summary['run']||!is_string($s['binding']??null)||preg_match('/^[a-f0-9]{64}$/D',$s['binding'])!==1
            ||!is_bool($s['finished']??null))return null;
        $c=self::counts($s['counts']??null);
        $cursor=self::n($s['cursor']??null);
        if($c===null||$cursor===null||$cursor>9999999999||($c['families']>0&&$cursor===0))return null;
        $previous=$summary['counts'];
        foreach(['families','review','observed','document_families','economic_families','pack_families','intent_families'] as $key)
            if($c[$key]<$previous[$key])return null;
        foreach($previous['reasons'] as $key=>$n)if(($c['reasons'][$key]??0)<$n)return null;
        if($c['families']===$previous['families']&&$c!==$previous)return null;
        if($summary['status']==='FINISHED'&&(!$s['finished']||$c!==$previous))return null;
        return ['cursor'=>$cursor,'counts'=>$c,'finished'=>$s['finished']];
    }
    static function query(array $q,array $reasons):array{
        $r=$q['inc_reason']??'ALL';
        $r=is_string($r)&&($r==='ALL'||isset($reasons[$r]))?$r:'ALL';
        $page=$q['inc_page']??null;
        $page=is_string($page)&&preg_match('/^[1-9][0-9]{0,5}$/D',$page)===1?(int)$page:null;
        $raw=$q['inc_idpag']??null;$id=self::id($raw);
        return ['reason'=>$r,'page'=>$page,'id'=>$id,'invalid_id'=>$raw!==null&&$raw!==''&&$id===null,'open'=>$page!==null||$id!==null||($raw!==null&&$raw!=='')];
    }
    static function ids(mixed $v):?array{
        if(!is_array($v)||!array_is_list($v)||count($v)>200)return null;
        $out=[];foreach($v as $i){if(!is_int($i)||self::id($i)===null||isset($out[$i]))return null;$out[$i]=$i;}
        return array_values($out);
    }
    static function family(?array $r,int $id,array $cp):?array{
        if(!$r||$id>$cp['cursor']||($r['idpag']??null)!==$id||($r['apply_authorized']??null)!==false||!is_array($r['reasons']??null)
            ||!array_is_list($r['reasons'])||count($r['reasons'])>128)return null;
        $reasons=[];foreach($r['reasons'] as $code){
            if(!self::code($code)||isset($reasons[$code])||!isset($cp['counts']['reasons'][$code]))return null;
            $reasons[$code]=true;
        }
        if(($r['assessment']??null)!==($reasons?'REVIEW_REQUIRED':'OBSERVED_NO_HOLD_IN_SCOPE'))return null;
        $members=self::ids($r['members']??null);$families=self::ids($r['family_ids']??null);$docs=self::ids($r['document_ids_review']??null);
        if($members===null||$families===null||$docs===null)return null;
        $v=['id'=>$id,'reasons'=>array_keys($reasons),'member_count'=>count($members),'family_ids'=>$families,'document_ids'=>$docs];
        foreach(['payment_rows','allocation_rows','fund_rows','nonprocessed_intents'] as $k){
            $n=self::n($r[$k]??null);if($n===null)return null;$v[$k]=$n;
        }
        return $v; // no raw report, amounts, names, document numbers or UUIDs
    }
    /** For explicit browsing only. Alphabetic directory order is not a cursor.
     * Bounded enumeration + numeric sort, then read at most PAGE JSON files.
     * On timeout/cap do NOT silently show a partial sorted list. Exact lookup
     * is still available. No filesystem cache/write or full scan on refresh of
     * the default summary. */
    static function index(string $dir,array $cp):?array{
        if(realpath($dir)!==$dir||!is_dir($dir)||is_link($dir)||(fileperms($dir)&0077)!==0)return null;
        $ids=[];$seen=0;$start=microtime(true);
        $dh=@opendir($dir);if(!$dh)return null;
        try{
            while(($name=readdir($dh))!==false){
                if($name==='.'||$name==='..')continue;
                if(++$seen>self::MAX_DIRECTORY||($seen%128===0&&microtime(true)-$start>self::MAX_SCAN_SECONDS))return null;
                if(!preg_match('/^([1-9][0-9]{0,9})\.json$/D',$name,$m))continue;
                $id=self::id($m[1]);if($id!==null&&$id<=$cp['cursor'])$ids[]=$id;
            }
        }finally{closedir($dh);}
        sort($ids,SORT_NUMERIC);return $ids;
    }
    static function cases(string $private,array $summary,array $q,callable $read):array{
        $base='migration-priority-data/'.$summary['run'];
        $cp=self::checkpoint($read($base.'/state.json'),$summary);
        if(!$cp)return ['kind'=>'NO_CHECKPOINT'];
        $dir=$private.'/'.$base.'/families';
        if(realpath($dir)!==$dir||!is_dir($dir)||is_link($dir)||(fileperms($dir)&0077)!==0)return ['kind'=>'NO_CHECKPOINT'];
        $readFamily=static fn(int $id)=>self::family($read($base.'/families/'.$id.'.json'),$id,$cp);
        if($q['invalid_id'])return ['kind'=>'INVALID_ID','cp'=>$cp];
        if($q['id']!==null){
            $id=$q['id'];
            if($id>$cp['cursor'])return ['kind'=>'NOT_COMMITTED','cp'=>$cp];
            $row=$readFamily($id);
            return ['kind'=>$row?'EXACT':'NOT_OBSERVED','cp'=>$cp,'rows'=>$row?[$row]:[]];
        }
        if($q['page']===null)return ['kind'=>'SUMMARY','cp'=>$cp];
        $idx=self::index($dir,$cp);
        if($idx===null)return ['kind'=>'INDEX_LIMIT','cp'=>$cp];
        $n=count($idx);$page=$q['page'];$pages=max(1,(int)ceil($n/self::PAGE));$slice=array_slice($idx,($page-1)*self::PAGE,self::PAGE);
        $rows=[];$bad=0;foreach($slice as $id){
            $row=$readFamily($id);if(!$row){$bad++;continue;}
            if(!$row['reasons']||($q['reason']!=='ALL'&&!in_array($q['reason'],$row['reasons'],true)))continue;
            $rows[]=$row;
        }
        return ['kind'=>'PAGE','cp'=>$cp,'rows'=>$rows,'page'=>$page,'pages'=>$pages,'indexed'=>$n,'examined'=>count($slice),'bad'=>$bad];
    }
    static function h(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    static function url(array $q=[]):string{return './migracio.php'.($q?'?'.http_build_query($q,'','&',PHP_QUERY_RFC3986):'').'#migration-incidents';}
    static function a(string $label,array $q=[]):string{return '<a href="'.self::h(self::url($q)).'">'.self::h($label).'</a>';}
    static function num(int $v):string{return number_format($v,0,',','.');}
    static function render(?array $r,?string $run,array $q,string $private,callable $read):string{
        $h=[self::class,'h'];$s=$r&&$run!==null?self::summary($r,$run):null;
        $out='<div id="migration-incidents" style="border:1px solid #d5e0e6;border-radius:12px;padding:1rem;margin:1rem 0">'
            .'<h3>Gestió i resolució d’incidències</h3><p><strong>A · Contrast prioritari.</strong> Diagnòstic i proposta; cap correcció, encàrrec, permís o GO automàtic.</p>';
        if(!$s)return $out.'<p>No hi ha resum vàlid del run del cens. Espera el rebut del propietari; no es reutilitza un informe aliè.</p></div>';
        $c=$s['counts'];$known=count(array_filter($s['no_key'],static fn($v)=>$v!==null))===4;
        $out.='<p><b>'.$h($s['run']).'</b> · '.$h($s['status']).($s['time']?' · '.$h($s['time']):'')
            .($s['code']?' · '.$h($s['code']):'').'</p><div style="display:flex;flex-wrap:wrap;gap:.65rem;margin:.75rem 0">';
        foreach([[self::num($c['families']),'Famílies observades'],[self::num($c['review']),'Famílies en revisió'],[self::num($c['observed']),'Sense hold observat'],[$known?self::num(array_sum($s['no_key'])):'?','Files sense IDPAG']] as [$v,$label])
            $out.='<div style="border:1px solid #e0e7eb;border-radius:8px;padding:.7rem;flex:1;min-width:8rem"><strong style="font-size:1.35rem">'.$h($v).'</strong><br><small>'.$h($label).'</small></div>';
        $out.='</div><p><small>Recompte per família, no incidències excloents: una família pot tenir diversos motius. Els comptadors no certifiquen la liquidació, l’activitat de cada matrícula ni la resolució. La prioritat és una proposta de contrast, no una decisió fiscal. A: dependències operatives si escau. B: reconstrucció històrica només amb les proves i portes existents.</small></p>';
        $out.='<h4>Motius observats i ruta de resolució</h4>';
        if(!$c['reasons'])$out.='<p>Encara no s’ha observat cap motiu de revisió en aquest resum; no és GO.</p>';
        foreach($c['reasons'] as $code=>$n){
            [$priority,$description,$next,$owners]=self::route($code);
            $out.='<details style="border-top:1px solid #e0e7eb;padding:.6rem 0"><summary style="cursor:pointer"><b>'.$h($code).'</b> · '.self::num($n).' famílies · '.$h($priority).'</summary>'
                .'<p>'.$h($description).'</p><p><strong>Proposta:</strong> '.$h($next).'</p><p><strong>Propietari / contrast:</strong> '.$h($owners).'</p><p>'
                .self::a('Veure IDPAG del motiu',['inc_reason'=>$code,'inc_page'=>1]).'</p></details>';
        }
        $out.='<details style="border-top:1px solid #e0e7eb;padding:.6rem 0"><summary><b>Files sense IDPAG</b> · '.($known?self::num(array_sum($s['no_key'])):'pendent d’observació').'</summary><ul>';
        foreach(self::LABELS as $k=>$label)$out.='<li>'.$h($label).' · '.($s['no_key'][$k]===null?'no observat':self::num($s['no_key'][$k])).'</li>';
        $out.='</ul><p>Poden coincidir entre entorns. No es poden identificar com a famílies des del cens: contrast privat amb els propietaris WEB/SIF i schema-check. No assignar claus noves per inferència.</p></details>';
        $out.='<p><b>Evidència de pendent d’emissió:</b> '.$h($s['pending']).' · '.($s['pending']==='OBSERVABLE'?'Observada dins l’abast.':'No acreditada; no equival a zero pendents.').'</p>';
        $filters=self::query($q,$c['reasons']);
        $out.='<h4>Famílies per IDPAG</h4><p>'.self::a('Obrir llistat de famílies en revisió',['inc_page'=>1]).' · '.self::a('Tornar al resum').'</p>'
            .'<form method="get" action="./migracio.php#migration-incidents" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:end"><label>Cerca exacta per IDPAG<br><input name="inc_idpag" inputmode="numeric" pattern="[1-9][0-9]{0,9}" maxlength="10" value="'.$h($filters['id']??'').'" required></label><button type="submit">Consulta</button></form>';
        if($filters['open']){
            $rows=self::cases($private,$s,$filters,$read);
            $out.=self::renderCases($rows,$s,$filters);
        }else $out.='<p><small>El resum no recorre els fitxers per família. El llistat es consulta per blocs acotats a demanda.</small></p>';
        return $out.'<p><b>Verificació de resolució:</b> pendent d’evidència del propietari i nou contrast autoritzat després de les correccions. Un report FINISHED d’un altre procés no tanca automàticament cap IDPAG. Si cal reconstruir, seguir el propietari canònic: QUEUE/PREVIEW, autorització separada d’APPLY i VERIFY; PACK té PREVIEW/PREPARE/APPLY/RECONCILE. Les portes i l’ordre del cron mestre es mantenen.</p></div>';
    }
    static function renderCases(array $v,array $s,array $q):string{
        $h=[self::class,'h'];$out='<div style="margin:.75rem 0;padding:.65rem;border:1px solid #d9e2e8;border-radius:8px">';
        $kind=$v['kind'];
        if(isset($v['cp'])){
            $cc=$v['cp']['counts'];
            $out.='<p><small>Checkpoint privat compromès: '.self::num($cc['families']).' famílies. El resum pot ser anterior mentre avança el tick.</small></p>';
        }
        $messages=['NO_CHECKPOINT'=>'Checkpoint del mateix run no verificable; no es mostren famílies.',
            'INVALID_ID'=>'IDPAG no vàlid.','NOT_COMMITTED'=>'IDPAG fora del cursor compromès; encara no acreditat.',
            'NOT_OBSERVED'=>'No s’ha pogut verificar un fitxer compromès d’aquest IDPAG. No implica que no existeixi.',
            'INDEX_LIMIT'=>'L’índex de fitxers supera el pressupost de lectura. Consulta un IDPAG exacte o els informes privats per FTP; no s’ofereix una llista incompleta com a completa.'];
        if(isset($messages[$kind]))return $out.'<p>'.$h($messages[$kind]).'</p></div>';
        if($kind==='PAGE'){
            $out.='<p><b>'.($q['reason']==='ALL'?'Tots els motius':$h($q['reason'])).'</b> · Bloc '.$h($v['page']).' / '.$h($v['pages']).' · '.$h($v['examined']).' fitxers examinats, '.count($v['rows']).' coincidències.</p>';
            if($v['indexed']!==$v['cp']['counts']['families'])$out.='<p>Atenció: '.$h($v['indexed']).' noms de fitxer dins el cursor vs '.$h($v['cp']['counts']['families']).' famílies compromeses. Índex incomplet o en revisió.</p>';
            if($v['bad'])$out.='<p>'.$h($v['bad']).' fitxers del bloc no verificables. No s’infereix absència d’incidència.</p>';
            $out.='<p><small>El filtre s’aplica al bloc, no a tot el directori; els recomptes globals són els del resum. Navega els blocs per veure la resta.</small></p><p>';
            if($v['page']>1)$out.=self::a('Bloc anterior',['inc_reason'=>$q['reason'],'inc_page'=>max(1,min($v['pages'],$v['page']-1))]).' · ';
            if($v['page']<$v['pages'])$out.=self::a('Bloc següent',['inc_reason'=>$q['reason'],'inc_page'=>$v['page']+1]).' · ';
            $out.=self::a('Primer bloc',['inc_reason'=>$q['reason'],'inc_page'=>1]).'</p>';
        }
        if(empty($v['rows']))return $out.'<p>Cap coincidència verificable en aquest bloc.</p></div>';
        foreach($v['rows'] as $row){
            $out.='<details style="border-top:1px solid #e0e7eb;padding:.55rem 0"'.($kind==='EXACT'?' open':'').'><summary style="cursor:pointer"><b>IDPAG '.$h($row['id']).'</b> · '.($row['reasons']?'REVISIÓ OBSERVADA · '.count($row['reasons']).' motius':'SENSE HOLD OBSERVAT (no GO)').'</summary>'
                .'<p>Membres observats: '.$h($row['member_count']).' · Moviments: '.$h($row['payment_rows']).' · Assignacions: '.$h($row['allocation_rows']).' · Fons: '.$h($row['fund_rows']).' · Intents no processats: '.$h($row['nonprocessed_intents']).'</p>';
            foreach(['family_ids'=>'Referències de família','document_ids'=>'Originals documentals en revisió'] as $k=>$label){
                $a=$row[$k];if($a)$out.='<p>'.$h($label).': '.$h(implode(', ',array_slice($a,0,20))).(count($a)>20?' · +'.(count($a)-20).' (fitxer privat)':'').'</p>';
            }
            if($row['reasons']){
                $out.='<ul>';foreach($row['reasons'] as $code){
                    [$priority,$description,$next,$owner]=self::route($code);
                    $out.='<li><b>'.$h($code).'</b> · '.$h($priority).' · '.$h($next).' <small>Propietari: '.$h($owner).'</small></li>';
                }$out.='</ul><p>Resolució: pendent de contrast i verificació individual; no autoritza cap escriptura.</p>';
            }
            $out.='</details>';
        }
        return $out.'</div>';
    }
}
