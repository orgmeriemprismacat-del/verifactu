<?php
declare(strict_types=1);
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
require_once __DIR__.'/analysis-core.php';
function lotAnalysisTime(?int $minutes):string{
    return $minutes===null?'Pendent':intdiv($minutes,60).' h '.str_pad((string)($minutes%60),2,'0',STR_PAD_LEFT).' min';
}
function lotLiveAnalysisView():void{
    $report=MigrationLiveAnalysis::readReport();$path=MigrationLiveAnalysis::path().'/error.json';$error=null;
    if(is_file($path)&&!is_link($path)&&filesize($path)<4096){try{$error=json_decode(file_get_contents($path),true,8,JSON_THROW_ON_ERROR);}catch(Throwable){}}
    ?>
<h3>Anàlisi directa de dades i durada</h3>
<p>El cron privat de lectura compara l’inventari de <code>gestio</code> amb WEB/GESTIÓ DEV i comprova les projeccions i la cobertura SIF. Aquesta pàgina només llegeix l'informe; no inicia cap procés.</p>
<?php if(!is_file(__DIR__.'/analysis.local.php')): ?>
<p><strong>Configuració pendent:</strong> cal copiar <code>analysis.local.example.php</code> com <code>analysis.local.php</code> a PAY-DEV, amb el DSN i les credencials de gestio i permisos 0600. El cron CLI verifica una sessió de només lectura; no modifica els grants. Alternativament es pot importar un inventari privat. No cal modificar el local.php d'accés al panell.</p>
<?php endif; ?>
<?php if(is_array($error)): ?><p role="alert"><strong>Últim cron aturat:</strong> <?=lotDevFormEscape((string)($error['code']??'ANALYSIS_ERROR'))?> (<?=lotDevFormEscape((string)($error['updated']??''))?>). L'informe anterior, si existeix, no és actualitzat.</p><?php endif; ?>
<?php lotInitialSourceSummary(); lotInitialEvidenceSummary(); lotInitialExecutionSummary(); lotInitialReconciliationSummary(); lotSifDevTransferSummary(); ?>
<?php if(!$report): ?><p>Encara no hi ha cap informe. Executa el cron privat <code>analysis-cron.php</code> a PAY-DEV sense arguments. Amb el mode directe no cal cap script a producció, ni cap inventari per FTP.</p><?php return; endif; ?>
<p><strong><?=lotDevFormEscape($report['phase']==='finished'?($report['complete']?'INVENTARI OBSERVACIONAL COMPLET':'INVENTARI AMB INCIDÈNCIES'):'ANÀLISI EN CURS')?></strong> · <?=$report['done_tables']?> / <?=count($report['tables'])?> taules completades. <?=$report['failed_tables']?> amb incidències.</p>
<?php if(($report['source_mode']??'direct')==='direct-existing-account'):?><p><strong>Font directa gestio · sessió de només lectura verificada.</strong> El cron utilitza el compte existent únicament per inventariar. Les credencials poden conservar permisos d’escriptura; no és un compte MySQL SELECT-only.</p><?php endif;?>
<?php if(($report['source_mode']??'direct')==='import'): $cap=$report['source_capture']??[];?><p><strong>Font importada:</strong> <?=lotDevFormEscape((string)($cap['run']??''))?> · captura <?=lotDevFormEscape((string)($cap['started']??''))?> – <?=lotDevFormEscape((string)($cap['finished']??''))?> (UTC). No s’ha utilitzat cap credencial de producció a DEV. El recompte només DEV es dedueix de la cardinalitat i no és una classificació individual.</p><?php endif;?>
<p>Fotografia <?=lotDevFormEscape((string)$report['run'])?> · inici <?=lotDevFormEscape((string)$report['started'])?> · informe <?=lotDevFormEscape((string)$report['updated'])?> (UTC).</p>
<p>Files examinades: <?=number_format($report['seen'],0,',','.')?> · temps actiu de consulta: <?=number_format($report['scan_seconds'],1,',','.')?> s. <?php if($report['phase']!=='finished'&&$report['approx_scan_remaining_seconds']!==null):?>Temps actiu restant orientatiu, segons metadades: <?=lotDevFormEscape(lotAnalysisTime((int)ceil($report['approx_scan_remaining_seconds']/60)))?>. No inclou esperes del cron.<?php endif;?> <?php if($report['phase']!=='finished'&&$report['approx_wall_remaining_seconds']!==null):?>Temps de rellotge restant orientatiu segons ritme observat: <?=lotDevFormEscape(lotAnalysisTime((int)ceil($report['approx_wall_remaining_seconds']/60)))?>.<?php endif;?></p>
<details open><summary>Diferències per taula</summary><div style="overflow-x:auto"><table><tr><th>Taula</th><th>Destí</th><th>Origen</th><th>DEV</th><th>Iguals</th><th>Absents DEV</th><th>Diferents</th><th>Només DEV</th><th>Estat</th></tr>
<?php foreach($report['tables'] as $name=>$r):?><tr><td><?=lotDevFormEscape((string)$name)?></td><td><?=lotDevFormEscape($r['dest'])?></td><?php foreach(['source','destination','same','missing','different','dev_only'] as $k):?><td><?=number_format($r[$k],0,',','.')?></td><?php endforeach;?><td><?=lotDevFormEscape($r['status'])?></td></tr><?php endforeach; ?>
</table></div></details>
<p>Iguals i diferents es refereixen als camps llegats del mapa. Una fila només DEV no és necessàriament una prova; no es copiarà ni s'eliminarà. Sense la fotografia anterior amb registres, no es poden distingir canvis d'origen, transformacions prèvies, baixes i modificacions de DEV. La lectura en viu no és un tall congelat.</p>
<?php foreach(['inscripcions','factures'] as $t):if(isset($report['tables'][$t]['recent_dated'])):?>
<p><?=lotDevFormEscape($t)?> amb data de matrícula/document des del 28/10/2026: <?=number_format($report['tables'][$t]['recent_dated'],0,',','.')?> (no és la data d'última modificació).</p>
<?php endif;endforeach;?>
<h4>Històric fiscal i projeccions WEB</h4>
<?php $f=$report['fiscal'];$p=$report['projections'];?>
<table><tr><th>Control</th><th>Files observades</th></tr>
<?php foreach(['checked'=>'Factures font verificades','covered'=>'Cobertura històrica localitzada','uncovered'=>'Sense cobertura SIF','review'=>'Cobertura a revisar','no_bridge'=>'Cobertura sense pont WEB','bridge_review'=>'Ponts múltiples','bridge_present'=>'Pont localitzat'] as $key=>$label):?><tr><td><?=$label?></td><td><?=number_format($f[$key],0,',','.')?></td></tr><?php endforeach;?>
<?php foreach(['checked'=>'Matrícules coincidents revisades','no_price'=>'Coincidents sense fotografia de preu','price_present'=>'Fotografia de preu localitzada','review'=>'Fotografies múltiples','unresolved'=>'Matrícules que requereixen conciliació abans de projectar','idpag_overlap'=>'Matrícules absents amb IDPAG ja present a DEV','family_overlap'=>'Matrícules absents amb família de factura ja present a DEV'] as $key=>$label):?><tr><td><?=$label?></td><td><?=number_format($p[$key],0,',','.')?></td></tr><?php endforeach;?>
</table>
<?php if($f['error']||$p['error']):?><p role="alert">Controls parcials: fiscal <?=lotDevFormEscape((string)$f['error'])?> · preus <?=lotDevFormEscape((string)$p['error'])?>. No es calcula l'escenari global.</p><?php endif;?>
<?php if(isset($report['tables']['factures']['paid_dated'])):?><p>Factures font amb data de pagament informada: <?=$report['tables']['factures']['paid_dated']?>. No equival a cobraments pendents de migrar.</p><?php endif;?>
<p>No s'ha conciliat la titularitat, les línies, els pagaments ni l'adequació fiscal dels ponts. Una fotografia absent no és automàticament obligatòria.</p>
<details><summary>Inventari d'esquemes i taules fora del mapa de traspàs ordinari</summary>
<?php foreach($report['inventory'] as $schema=>$tables):?><h5><?=lotDevFormEscape($schema)?> · <?=count($tables)?> taules</h5><table><tr><th>Taula</th><th>Files aprox. (metadades)</th></tr>
<?php foreach($tables as $t=>$meta):if(isset($report['tables'][$t])&&($schema==='gestio'||$report['tables'][$t]['dest']===$schema))continue;?><tr><td><?=lotDevFormEscape((string)$t)?></td><td><?=number_format($meta['estimate'],0,',','.')?></td></tr><?php endforeach;?></table><?php endforeach;?>
<p>Les taules de fora del mapa necessiten una decisió específica; no es presumeix una càrrega històrica.</p></details>
<h4>Pressupost de temps (31/12/2026, 00:00–23:59)</h4>
<?php if(!$report['complete']):?><p>Pendent de completar tots els controls de lectura.</p><?php else:?>
<p>DEV: <?=$report['units']['rows']?> files candidates, <?=$report['units']['invoices']?> factures sense cobertura, <?=$report['units']['bridges']?> possibles ponts (inclou factures encara sense cobertura) i fins a <?=$report['units']['projections']?> revisions/projeccions de preu. WEB producció: <?=$report['prod_web_source_rows']?> files font de les rutes ordinàries, escenari de càrrega inicial des de gestio, no des de DEV.</p>
<table><tr><th>Escenari hipotètic</th><th>Files/s · factures/s · ponts i preus/s</th><th>DEV</th><th>WEB PROD inicial</th><th>DEV + WEB PROD (parcial)</th></tr>
<?php foreach($report['scenarios'] as $name=>$s):?><tr><td><?=lotDevFormEscape($name)?></td><td><?=$s['rates']['rows']?> · <?=$s['rates']['invoices']?> · <?=$s['rates']['bridges']?></td><td><?=lotDevFormEscape(lotAnalysisTime($s['dev_minutes']))?></td><td><?=lotDevFormEscape(lotAnalysisTime($s['web_initial_minutes']))?></td><td><?=lotDevFormEscape(lotAnalysisTime($s['combined_partial_minutes']))?></td></tr><?php endforeach;?></table>
<p>Escenaris de sensibilitat, no rendiments observats d'escriptura. Cada columna inclou marge <?=$report['margin_percent']?>% i reserva de retorn <?=$report['reserve_minutes']?> min; la columna conjunta compta la reserva i el temps fix una sola vegada, no inclou SIF PROD ni la gestió de producció. <?php if($report['fixed_minutes']===null):?>No inclouen còpies, canvi, comprovació funcional ni revisió humana (temps fix pendent).<?php else:?>Inclouen <?=$report['fixed_minutes']?> min de temps fix declarat.<?php endif;?></p>
<p>Pressupost DEV amb rendiments de clon declarats: <strong><?=lotDevFormEscape(lotAnalysisTime($report['measured_minutes']))?></strong>. <?php if($report['measured_minutes']!==null):?>Marge restant fins a 23:59: <?=1439-$report['measured_minutes']?> minuts, abans d'incidències no resoltes.<?php endif;?></p>
<?php endif;?>
<?php lotPreparationSummary((string)$report['run']); lotProductionCheckSummary((string)$report['run']); ?>
<p><strong>NO GO:</strong> manca la línia base validada, la conciliació d'inscripcions i documents, els destins productius i els temps reals de còpies, comprovació, escriptura i retorn. No és un pla executable ni una certificació de l'horari.</p>
<?php
}


/** Aggregate report only. Candidate pages and keys are intentionally never served by HTTP. */
function lotPreparationSummary(string $analysisRun):void{
    $base=dirname(__DIR__,2).'/migration-data/preparation-live';
    $path=$base.'/report.json';$r=null;
    if(is_file($path)&&!is_link($base)&&!is_link($path)&&filesize($path)<1048576){
        try{$r=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);}catch(Throwable){}
    }
    $status=null;
    // The fallback records a startup error even if preparation-live could not
    // be created/secured at all. Never read or serve candidate files.
    foreach([$base.'/status.json',MigrationLiveAnalysis::path().'/preparation-status.json'] as $statusPath){
        if(!is_file($statusPath)||is_link(dirname($statusPath))||is_link($statusPath)||filesize($statusPath)>=8192)continue;
        try{
            $candidate=json_decode(file_get_contents($statusPath),true,16,JSON_THROW_ON_ERROR);
            if(is_array($candidate)&&($candidate['format']??null)==='MIGRATION_PREPARATION_STATUS_V1'
                &&($status===null||strcmp((string)($candidate['updated']??''),(string)($status['updated']??''))>=0))$status=$candidate;
        }catch(Throwable){}
    }
    ?>
<h4>Preparació de lots i prioritats històriques</h4>
<?php if(is_array($status)&&($status['format']??null)==='MIGRATION_PREPARATION_STATUS_V1'):?>
<p<?=($status['status']??null)==='ERROR'?' role="alert"':''?>><?php if(!empty($status['run'])&&$status['run']!==$analysisRun):?>Fotografia anterior · <?php endif;?><strong><?=lotDevFormEscape((string)($status['status']??''))?></strong> · <?=lotDevFormEscape((string)($status['stage']??''))?><?=!empty($status['code'])?' · '.lotDevFormEscape((string)$status['code']):''?> · <?=lotDevFormEscape((string)($status['updated']??''))?> UTC</p>
<?php if(($status['status']??null)==='ERROR'):?><p>El cron s'ha aturat. Compartiu el codi i l'etapa anteriors; no cal enviar secrets ni fitxers amb claus de negoci. Un informe anterior pot estar desactualitzat.</p><?php endif;?>
<?php elseif(is_file($base.'/error.json')&&!is_link($base.'/error.json')&&!is_link($base)&&filesize($base.'/error.json')<4096):
    $error=null;try{$error=json_decode(file_get_contents($base.'/error.json'),true,8,JSON_THROW_ON_ERROR);}catch(Throwable){}?>
<p role="alert">Darrera preparació aturada: <?=lotDevFormEscape((string)($error['code']??'PREPARATION_ERROR'))?>.</p>
<?php else:?><p>Encara no s'ha registrat cap inici de la preparació. Comproveu el cron privat.</p><?php endif;?>
<?php if(!is_array($r)||($r['format']??null)!=='OBSERVATIONAL_CANDIDATES_NOT_EXECUTABLE'||($r['run']??null)!==$analysisRun):?>
<p>Quan l'inventari estigui complet, torneu a executar el mateix <code>analysis-cron.php</code> (PAY-DEV, sense arguments); també es pot executar directament <code>preparation-cron.php</code>. No s'aplica cap lot.</p>
<?php return;endif;
    $finished=($r['phase']??null)==='finished';
?>
<p><strong><?=$finished?'PREPARACIÓ OBSERVACIONAL COMPLETA':'PREPARACIÓ EN CURS'?></strong> · <?= (int)$r['done_tables']?> taules · <?= (int)$r['page_lots']?> pàgines font · <?= (int)$r['group_lots']?> lots de famílies.</p>
<p>DEV: <?= (int)$r['dev_candidate_rows']?> registres candidats a conciliació. WEB PROD: <?= (int)$r['prod_web_source_rows']?> registres de GESTIO, mai de DEV. SIF PROD encara no inspeccionat.</p>
<?php if($finished):$p=$r['price'];?>
<table><tr><th>Prioritat de revisió de preus</th><th>Famílies</th><th>Matrícules</th><th>DEV sense presència acreditada</th></tr>
<?php foreach(['P0_REVIEW_OR_OPEN'=>'P0 · deute, edició activa o discrepància','P2_CLOSED_SETTLED_CANDIDATE'=>'P2 · tancament comercial aparent, revisió ajornable'] as $key=>$label):?>
<tr><td><?=lotDevFormEscape($label)?></td><td><?=(int)$p[$key]['groups']?></td><td><?=(int)$p[$key]['members']?></td><td><?=(int)$p[$key]['dev_pending_members']?></td></tr>
<?php endforeach;?></table>
<p>Una matrícula P0 no equival a un INSERT de fotografia. Cal acreditar els preus originals i les famílies senceres; P2 no dispensa de conservar factures, cobraments, devolucions o saldos. No hi ha autorització, ni línia base o tall congelat validats.</p>
<?php foreach($r['web_dev_structures'] as $name=>$exists):if(!$exists):?>
<p>Estructura no observada a WEB DEV: <?=lotDevFormEscape($name)?>. Només cal provisionar-la si és exigida pel circuit; no s'executa DDL.</p>
<?php endif;endforeach;endif;?>
<p>Informe agregat privat: <code>private/migration-data/preparation-live/report.json</code>. No transferiu els lots amb claus de negoci a GitHub ni a la web pública. <strong>NO GO · no executable.</strong></p>
<?php
}


/** Aggregate counts only; no production credentials, identity hashes or private lot files. */
function lotProductionCheckSummary(string $analysisRun):void{
    $parent=dirname(__DIR__,2).'/migration-data/preparation-live';$base=$parent.'/production-check';
    $read=static function(string $p,int $max):?array{
        if(!is_file($p)||is_link($p)||is_link(dirname($p))||is_link(dirname(dirname($p)))||filesize($p)>$max)return null;
        try{$v=json_decode(file_get_contents($p),true,64,JSON_THROW_ON_ERROR);return is_array($v)&&($v['format']??null)==='PRODUCTION_CENSUS_NOT_EXECUTABLE_V1'?$v:null;}catch(Throwable){return null;}
    };
    $status=$read($base.'/status.json',65536);$fallback=$read($parent.'/production-check-status.json',16384);
    if($fallback&&(!$status||strcmp($fallback['updated'],$status['updated'])>0))$status=$fallback;
    $r=$read($base.'/report.json',1048576);
    ?>
<h4>Producció · verificació real i cua mínima de revisió</h4>
<p>Cron privat <code>production-check-cron.php</code>, sense arguments, amb comptes WEB i SIF PROD configurats a <code>production-check.local.php</code> (0600). Només lectura; no s'aplica cap lot.</p>
<?php if($status):?><p><strong><?=lotDevFormEscape((string)$status['status'])?></strong> · <?=lotDevFormEscape((string)$status['stage'])?><?=!empty($status['code'])?' · '.lotDevFormEscape((string)$status['code']):''?> · <?=lotDevFormEscape((string)$status['updated'])?> UTC.</p><?php endif;?>
<?php if($status&&!empty($status['connections'])):?><p><?php foreach($status['connections'] as $name=>$v):?> <?=lotDevFormEscape((string)($v['schema']??$name))?>: <?=lotDevFormEscape(!empty($v['read_only'])?'LECTURA_OK':(string)($v['code']??'PENDENT'))?>;<?php endforeach;?></p><?php endif;?>
<?php if(!empty($status['diagnostic']['dev_structure_changes'])):?><p role="alert">Ha canviat l'estructura DEV respecte de la preparació segellada. Cal una nova preparació de lectura; no es reutilitza l'antiga.</p><?php endif;?>
<?php if(!empty($status['diagnostic']['restart'])):?><p>Cens lector reiniciat amb identitat conservada: <?=lotDevFormEscape((string)$status['diagnostic']['restart']['reason'])?>. L'anterior es conserva privat.</p><?php endif;?>
<?php if(!$r||$r['preparation_run']!==$analysisRun):?><p>Informe pendent. Si hi ha error o canvi de fotografia, no s’utilitza l’informe anterior.</p><?php return;endif;?>
<?php if($status&&(($status['status']??null)==='ERROR'||($status['run']??null)!==$r['run']||($status['generation']??'legacy')!==($r['generation']??'legacy'))):?><p role="alert">Informe anterior: no representa l’última execució.</p><?php endif;?>
<p><?=($r['phase']==='finished'?'Cens complet':'Cens en curs')?> · <?= (int)$r['progress']['tables']?> taules / 75 · <?= (int)$r['progress']['pages']?> pàgines · <?= (int)$r['progress']['groups']?> lots de famílies.</p>
<table><tr><th>Connexió</th><th>Sessió lectora</th><th>Pin configurat</th></tr><?php foreach(['web','factures'] as $name):$pin=$r['pins'][$name]??[];?><tr><td><?=lotDevFormEscape((string)($pin['schema']??$name))?></td><td><?=!empty($pin['read_only'])?'LECTURA_OK':'PENDENT'?></td><td><?=!empty($pin['configured_pin_matches'])?'COINCIDENT':'PENDENT DE CONTRAST'?></td></tr><?php endforeach;?></table>
<p>DEV: <?=(int)$r['dev_candidate_rows']?> registres en <?=(int)$r['dev_page_lots']?> lots amb canvis observats. WEB PROD: <?=(int)$r['prod_page_lots']?> lots amb candidats/revisions, sense copiar DEV. Els iguals amb traça coherent no formen part de la cua de canvis.</p>
<table><tr><th>WEB PROD · estat</th><th>Registres</th></tr><?php foreach($r['web_counts'] as $k=>$n):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$n?></td></tr><?php endforeach;?></table>
<?php if($r['phase']==='finished'):?><p>Files només al destí (recompte viu): <?=(int)$r['prod_only_estimate_live']?>. Taules amb controls de propietat/estructura a revisar: <?=(int)$r['web_table_review']?>. No s'elimina cap registre.</p>
<p>Inscripcions absents de PROD amb IDPAG ja present: <?=(int)($r['prod_enrollment_overlap']['idpag_overlap']??0)?>; amb família de factura ja present: <?=(int)($r['prod_enrollment_overlap']['family_overlap']??0)?>. Són revisions de col·lisió, no ordres de modificació.</p><?php endif;?>
<table><tr><th>Prioritat de revisió comercial</th><th>Famílies</th><th>Matrícules</th><th>DEV pendents</th><th>PROD pendents</th><th>PROD desconegudes</th></tr>
<?php foreach(['ACTIVE_OR_BALANCE_REVIEW'=>'Actives, deute o import ambigu','HISTORICAL_UNRESOLVED'=>'Altres discrepàncies P0 (no ajornades)','CLOSED_SETTLED_DEFERRAL_CANDIDATE'=>'P2 · candidata a ajornar només la fotografia'] as $k=>$label):$v=$r['lanes'][$k];?><tr><td><?=$label?></td><?php foreach(['groups','members','dev_pending','prod_pending','prod_unknown'] as $field):?><td><?=(int)$v[$field]?></td><?php endforeach;?></tr><?php endforeach;?></table>
<p>Conservar totes les famílies senceres; ni l'estat P2 ni una fotografia present acrediten saldos, preus o cobertura fiscal.</p>
<?php if(!empty($r['fiscal_dev'])):?><details><summary>SIF DEV · històrics vinculats a claus originals (no verificats)</summary><table><?php foreach($r['fiscal_dev'] as $k=>$n):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$n?></td></tr><?php endforeach;?></table><p>Un ID coincident a DEV no demostra identitat de document, validesa fiscal ni absència de proves. No s'utilitza com a font productiva.</p></details><?php endif;?>
<table><tr><th>SIF PROD · cobertura observada</th><th>Factures</th></tr><?php foreach($r['fiscal_prod'] as $k=>$n):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$n?></td></tr><?php endforeach;?></table>
<?php if(!empty($r['fiscal_prod_observational'])):?><table><tr><th>SIF PROD · presència només observacional (pot no ser InnoDB)</th><th>Factures</th></tr><?php foreach($r['fiscal_prod_observational'] as $k=>$n):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$n?></td></tr><?php endforeach;?></table><p>Una lectura de taules no transaccionals no habilita l'escriptura ni substitueix cobertura, claus o validació fiscal.</p><?php endif;?>
<?php if(!empty($r['control_engines'])):?><details><summary>Motors físics dels controls PROD</summary><?php foreach($r['control_engines'] as $schema=>$tables):?><h5><?=lotDevFormEscape((string)$schema)?></h5><table><?php foreach($tables as $t=>$engine):?><tr><td><?=lotDevFormEscape((string)$t)?></td><td><?=lotDevFormEscape((string)($engine??'NO OBSERVADA'))?></td></tr><?php endforeach;?></table><?php endforeach;?></details><?php endif;?>
<details><summary>Estructures WEB/SIF PROD observades</summary><?php foreach($r['structures'] as $kind=>$tables):?><h5><?=lotDevFormEscape((string)$kind)?></h5><table><?php foreach($tables as $t=>$v):?><tr><td><?=lotDevFormEscape((string)$t)?></td><td><?=lotDevFormEscape(is_bool($v)?($v?'PRESENT':'STRUCTURE_PENDING'):(string)$v)?></td></tr><?php endforeach;?></table><?php endforeach;?></details>
<?php if($r['partial_scenarios_minutes']):?><p>Escenaris parcials, només candidats de fila, factures/ponts absents i prioritat operativa de preus: <?php foreach($r['partial_scenarios_minutes'] as $k=>$v):?> <?=lotDevFormEscape((string)$k)?> <?=lotDevFormEscape(lotAnalysisTime($v))?>;<?php endforeach;?> No inclouen les discrepàncies sense resoldre, el cost de bloquejos, el tall ni una mesura real d'escriptura.</p><?php endif;?>
<p>Informe privat: <code>private/migration-data/preparation-live/production-check/report.json</code>. <strong>NO GO</strong>: cal contrastar pins, línia base, còpies/retorn, bloqueig d'escriptors, cobertura i autorització separada. No és un manifest aplicable.</p>
<?php
}

function lotInitialSourceSummary():void{
    $base=dirname(__DIR__,2).'/migration-data/initial-source';$path=$base.'/report.json';$r=null;
    if(is_file($path)&&!is_link($base)&&!is_link($path)&&filesize($path)<16384)
        try{$r=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);}catch(Throwable){}
    ?>
<h4>Càrrega inicial directa de GESTIO · WEB i SIF PROD</h4>
<p>Cron privat <code>initial-source-cron.php</code>, sense arguments. Només GESTIO, cap connexió DEV, cap escriptura de dades.</p>
<?php if(!is_array($r)):?><p>Preparació pendent.</p>
<?php else:?><p><strong><?=lotDevFormEscape((string)($r['status']??'PENDENT'))?></strong><?=isset($r['code'])?' · '.lotDevFormEscape((string)$r['code']):''?> · <?=(int)($r['tables_completed']??0)?> / 62 taules WEB · <?=(int)($r['web_rows']??0)?> files censades · <?=(int)($r['web_pages']??0)?> pàgines.</p>
<p>Factures font indexades: <?=(int)($r['invoice_rows_reviewed']??0)?> / <?=(int)($r['invoice_rows']??0)?>. Cua de revisió documental, no ordres d'emissió.</p>
<p>Temps actiu de lectura: <?=round((float)($r['read_seconds']??0),1)?> s; no és una mesura d'escriptura.</p>
<?php if(($r['status']??null)==='FINISHED'):?><p>Manifest WEB privat preparat: <code><?=lotDevFormEscape((string)$r['web_manifest'])?></code>. Ubicació FTP: <code>private/migration-data/initial-source/<?=lotDevFormEscape((string)$r['run'])?>/</code>.</p><?php endif;?>
<?php endif;?><p><strong>NO GO.</strong> Es tornarà a comprovar el contingut de cada pàgina en el tall congelat. Les factures, ponts i projeccions necessiten evidència original i decisions aprovades; no s'incorporen proves DEV.</p>
<?php
}


function lotInitialEvidenceSummary():void{
    $base=dirname(__DIR__,2).'/migration-data/initial-source';$r=null;$src=null;
    foreach(['evidence-report.json'=>'r','report.json'=>'src'] as $name=>$key){
        $p=$base.'/'.$name;
        if(!is_file($p)||is_link($base)||is_link($p)||filesize($p)>131072)continue;
        try{$$key=json_decode(file_get_contents($p),true,64,JSON_THROW_ON_ERROR);}catch(Throwable){}
    }
    ?>
<h4>Històric fiscal i econòmic · evidència de GESTIO</h4>
<p>Cron privat <code>initial-evidence-cron.php</code>, sense arguments, amb la mateixa configuració. GESTIO com a única font, SIF DEV només contrast de reconstruccions. Només lectura; cap factura, cobrament o projecció es desa a les BDs.</p>
<?php if(!is_array($r)||($r['format']??null)!=='GESTIO_INITIAL_EVIDENCE_DRAFT_V2'):?><p>Preparació V2 pendent: executar el mateix cron lector. No usar el recompte V1 perquè exigia una relació que no forma part de la font antiga.</p><?php return;endif;?>
<p><strong><?=lotDevFormEscape((string)$r['status'])?></strong> · <?=lotDevFormEscape((string)($r['phase']??''))?><?=isset($r['code'])?' · '.lotDevFormEscape((string)$r['code']):''?> · <?=lotDevFormEscape((string)($r['updated']??''))?> UTC</p>
<?php if(($r['status']??null)==='ERROR'):?><p role="alert">Preparació aturada. No utilitzeu cues d'una execució anterior.</p><?php return;endif;?>
<?php if(!is_array($src)||($src['status']??null)!=='FINISHED'||($src['run']??null)!==($r['run']??null)):?><p role="alert">La fotografia de l'evidència no correspon al cens inicial actual. Informe no utilitzable.</p><?php return;endif;?>
<p>Matrícules revisades: <?=(int)$r['member_count']?> / <?=(int)$r['member_target']?> · grups IDPAG: <?=(int)$r['group_count']?> · factures/referències revisades: <?=(int)$r['invoice_count']?> / <?=(int)$r['invoice_target']?>.</p>
<table><tr><th>Estat original observat</th><th>Referències</th></tr>
<?php foreach(['REFERENCE_WITHOUT_GENERATION_DATE_CANDIDATE'=>'Sense data de generació · referència a preservar i revisar','GENERATION_DATE_OBSERVED'=>'Data de generació informada (no és prova d’emissió)','DOCUMENT_STATE_REVIEW'=>'Data de generació invàlida o discrepància'] as $k=>$label):?><tr><td><?=lotDevFormEscape($label)?></td><td><?=(int)($r['document_states'][$k]??0)?></td></tr><?php endforeach;?></table>
<table><tr><th>Prioritat de la família de pagament</th><th>Grups</th><th>Matrícules</th></tr>
<?php foreach(['ACTIVE_OR_BALANCE_REVIEW'=>'Activa o saldo a revisar','HISTORICAL_UNRESOLVED'=>'Altres discrepàncies P0','CLOSED_SETTLED_DEFERRAL_CANDIDATE'=>'P2 · candidata a ajornar fotografia'] as $k=>$label):?><tr><td><?=lotDevFormEscape($label)?></td><td><?=(int)($r['lanes'][$k]['groups']??0)?></td><td><?=(int)($r['lanes'][$k]['members']??0)?></td></tr><?php endforeach;?></table>
<p>Coincidència amb tarifa datada de matrícula individual: <?=(int)($r['price_profiles']['DATED_SINGLE_PRICE_CANDIDATE']??0)?> grups; no acredita condicions comercials, descompte ni titularitat.</p>
<p>Perfil candidat factures ordinàries Asso de plantilla original: <?=(int)($r['fiscal_profiles']['ASSO_ORDINARY_RENDERER_CANDIDATE']??0)?>. No acredita aplicabilitat de la plantilla a cada document ni tractament fiscal.</p>
<details><summary>Excepcions fiscals (una referència pot tenir més d'una)</summary><table><?php foreach($r['fiscal_reasons'] as $k=>$n):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$n?></td></tr><?php endforeach;?></table></details>
<details><summary>Prioritat de revisió fiscal per estat de document i matrícula vinculada</summary><table><?php foreach($r['fiscal_priorities'] as $k=>$n):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$n?></td></tr><?php endforeach;?></table></details>
<?php if(!empty($r['scenarios'])):?><table><tr><th>Escenari hipotètic</th><th>WEB PROD sol</th><th>WEB + referències amb data de generació + projeccions prioritàries</th></tr>
<?php foreach($r['scenarios'] as $k=>$v):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=lotDevFormEscape(lotAnalysisTime($v['web_only']))?></td><td><?=lotDevFormEscape(lotAnalysisTime($v['partial_prod']))?></td></tr><?php endforeach;?></table>
<p>Unitats del segon escenari: <?=(int)$r['scenario_units']['rows']?> files WEB, <?=(int)$r['scenario_units']['invoices']?> referències amb data de generació, fins a <?=(int)$r['scenario_units']['bridges']?> ponts hipotètics i <?=(int)$r['scenario_units']['projections']?> matrícules prioritàries. Marge <?=(int)$r['margin_percent']?>%, retorn <?=(int)$r['reserve_minutes']?> min. No inclou DEV, referències sense data de generació (estat i disposició pendents), estats ambigus, verificació fiscal, esdeveniments pendents ni temps fix no declarat. No són ritmes mesurats.</p><?php endif;?>
<p>Temps actiu de preparació: <?=round((float)$r['read_seconds'],1)?> s. Cues privades per FTP: <code>private/migration-data/initial-source/<?=lotDevFormEscape((string)$r['run'])?>/evidence-v2/</code>; informe agregat <code>initial-source/evidence-report.json</code>.</p>
<?php if(!empty($r['dev_observations'])):?><details open><summary>Contrast d'històrics reconstruïts a PAY-DEV per ID original</summary><table><?php foreach($r['dev_observations'] as $k=>$n):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$n?></td></tr><?php endforeach;?></table><?php if(!empty($r['dev_error'])):?><p>Incidència de contrast DEV: <?=lotDevFormEscape((string)$r['dev_error'])?>. No invalida una observació original.</p><?php endif;?><p>Només es comparen estat històric, número, data, E_FACT, import i dades de facturació originals. No es recuperen UUID, valors fiscals, PDFs o pagaments de DEV per a PROD. Una coincidència no és prova d'emissió.</p></details><?php endif;?>
<?php if(!empty($r['dev_by_document_state'])):?><details><summary>Coincidències DEV segons la data de generació original</summary><table><?php foreach($r['dev_by_document_state'] as $k=>$n):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$n?></td></tr><?php endforeach;?></table></details><?php endif;?>
<p>La font documental és <code>gestio.factures</code>; la família de matrícula es consulta amb <code>FACTURA_RELACIONADA</code>. No s'exigeix el pont del model nou a GESTIO. La data de generació no acredita per si sola emissió fiscal ni absència d'emissió.</p>
<p>Les còpies històriques generades a PAY-DEV només poden ajudar a revisar la procedència; no s'incorporen a la font de producció. Vegeu també la cobertura observada DEV al cens. <strong>NO GO:</strong> zero decisions aprovades, zero cobraments verificats per aquesta tasca. Una fotografia de lectura per pàgines no equival a un tall congelat ni a una estimació real d'escriptura.</p>
<?php
}

function lotInitialExecutionSummary():void{
    $base=dirname(__DIR__,2).'/migration-data/initial-source';$r=null;$src=null;
    foreach(['execution-report.json'=>'r','report.json'=>'src'] as $name=>$key){
        $path=$base.'/'.$name;
        if(!is_file($path)||is_link($base)||is_link($path)||filesize($path)>262144)continue;
        try{$$key=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);}catch(Throwable){}
    }
    ?>
<h4>Executor WEB i SIF PROD · verificació prèvia</h4>
<p>Cron lector: <code>private/migration/lots/initial-execution-check-cron.php</code>. No necessita INTRANET, no executa lots.</p>
<?php if(!is_array($r)||($r['format']??null)!=='INITIAL_EXECUTION_READINESS_V2'):?><p>Informe pendent.</p><?php return;endif;?>
<p><strong><?=lotDevFormEscape((string)$r['status'])?></strong><?=isset($r['code'])?' · '.lotDevFormEscape((string)$r['code']):''?> · <?=lotDevFormEscape((string)($r['updated']??''))?> UTC</p>
<?php if($r['status']==='ERROR'||!is_array($src)||($src['status']??null)!=='FINISHED'||($src['run']??null)!==($r['run']??null)||($src['web_manifest']??null)!==($r['web_manifest']??null)):?>
<p role="alert">Informe no utilitzable: execució aturada o fotografia diferent.</p><?php return;endif;?>
<p>Control d'estructura fet el <?=lotDevFormEscape((string)$r['inspected_at'])?> UTC. Mostres segellades: <?=(int)$r['inspection']['sampled_pages']?> pàgines / <?=(int)$r['inspection']['sampled_rows']?> files en <?=(float)$r['inspection']['sample_seconds']?> s de lectura (no escriptura).</p>
<table><tr><th>Connexió</th><th>Sessió lectora</th><th>Perfil executor observat</th></tr><?php foreach($r['connections'] as $v):?><tr><td><?=lotDevFormEscape((string)$v['schema'])?></td><td>LECTURA_OK</td><td><?=$v['session_compatible']?'COMPATIBLE':'REVISIÓ'?></td></tr><?php endforeach;?></table>
<?php foreach(['web_blockers'=>'WEB','sif_document_blockers'=>'SIF documental','sif_economic_blockers'=>'SIF econòmic'] as $key=>$label):?>
<p><b><?=lotDevFormEscape($label)?></b>: <?=count($r['inspection'][$key])?> controls amb incidència.</p>
<?php if($r['inspection'][$key]):?><table><?php foreach($r['inspection'][$key] as $t=>$codes):?><tr><td><?=lotDevFormEscape((string)$t)?></td><td><?=lotDevFormEscape(implode(', ',$codes))?></td></tr><?php endforeach;?></table><?php endif;?>
<?php endforeach;?>
<?php if(!empty($r['inspection']['prepopulated_web'])):?><p><strong>WEB amb dades prèvies:</strong> no s'atribueix l'origen GESTIO automàticament.</p><table><tr><th>Taula</th><th>GESTIO</th><th>WEB</th><th>Amb propietat acreditada</th></tr><?php foreach($r['inspection']['prepopulated_web'] as $k=>$v):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$v['source_rows']?></td><td><?=(int)$v['target_rows']?></td><td><?=(int)$v['owned_rows']?></td></tr><?php endforeach;?></table><?php endif;?>
<?php if(!empty($r['inspection']['prepopulated_projections'])):?><p><strong>Projeccions amb dades prèvies:</strong> revisió obligatòria d'origen; no s'han adoptat ni eliminat.</p><table><?php foreach($r['inspection']['prepopulated_projections'] as $k=>$v):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=(int)$v?></td></tr><?php endforeach;?></table><?php endif;?>
<?php if(!empty($r['inspection']['legacy_runtime_review'])):?><p><strong>Incidències originals, no noves:</strong> la còpia preserva les files segellades; cal revisar les operacions afectades abans d'obrir.</p><table><?php foreach($r['inspection']['legacy_runtime_review'] as $k=>$v):?><tr><td><?=lotDevFormEscape((string)$k)?></td><td><?=$v===null?'NO VERIFICAT':(int)$v?></td></tr><?php endforeach;?></table><?php endif;?>
<p>Projeccions prioritàries: <?=(int)$r['projection_shards']?> / <?=(int)$r['projection_shards_total']?> lots de revisió, <?=(int)$r['priority_target']['groups']?> grups objectiu.</p>
<table><tr><th>Ruta de revisió</th><th>Grups</th><th>Matrícules</th></tr><?php foreach($r['projection_routes'] as $route=>$n):?><tr><td><?=lotDevFormEscape((string)$route)?></td><td><?=(int)$n['groups']?></td><td><?=(int)$n['members']?></td></tr><?php endforeach;?></table>
<p>Sense aprovacions ni escriptures. El temps real d'aplicació segueix pendent d'una mesura equivalent. <strong>NO GO</strong> per a l'obertura fins a conciliació, còpia/retorn, pins, tall i proves d'entorn.</p>
<p>Informe privat: <code>private/migration-data/initial-source/execution-report.json</code>.</p>
<?php
}

function lotInitialReconciliationSummary():void{
    $file=dirname(__DIR__,2).'/migration-data/initial-source/reconciliation-report.json';
    if(!is_file($file)||is_link($file)||is_link(dirname($file))||filesize($file)>524288)return;
    try{$r=json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR);}catch(Throwable){return;}
    if(($r['format']??null)!=='INITIAL_WEB_RECONCILIATION_V1')return;
    ?>
<h4>Conciliació de taules de WEB ja importades</h4>
<p><strong><?=lotDevFormEscape((string)$r['status'])?></strong> · <?=lotDevFormEscape((string)$r['updated'])?> UTC. Només lectura; cap fila adoptada ni copiada.</p>
<?php if($r['status']==='ERROR'):?><p role="alert"><?=lotDevFormEscape((string)($r['code']??'ERROR'))?></p><?php return;endif;?>
<p><?=(int)$r['summary']['observed_tables']?> / <?=(int)$r['table_count']?> taules comparades. <?=(int)$r['summary']['do_not_reinsert_rows']?> files candidates a no reinserir (<?=(int)$r['summary']['new_owner_rows_candidate']?> encara necessiten acreditar propietat); <?=(int)$r['summary']['missing_rows_candidate']?> files absents en taules sense incidència. <?=(int)$r['summary']['review']?> taules a revisar.</p>
<table><tr><th>Taula</th><th>GESTIO</th><th>WEB</th><th>No reinserir</th><th>Absents</th><th>Estat</th><th>Camps nous</th></tr>
<?php foreach($r['tables'] as $t=>$v):?><tr><td><?=lotDevFormEscape((string)$t)?></td><td><?=$v['source_rows']===null?'—':(int)$v['source_rows']?></td><td><?=$v['target_rows']===null?'—':(int)$v['target_rows']?></td><td><?=isset($v['eligible_no_copy'])?(int)$v['eligible_no_copy']+(int)$v['matched_owned']:'—'?></td><td><?=isset($v['missing_source_rows'])?(int)$v['missing_source_rows']:'—'?></td><td><?=lotDevFormEscape($v['status'])?></td><td><?=lotDevFormEscape(implode(', ',$v['new_columns']??[]))?></td></tr><?php endforeach;?></table>
<details><summary>Taules de projecció (no es creen operacions històriques fictícies)</summary>
<table><tr><th>Taula</th><th>Files</th><th>Política</th><th>Estat</th></tr><?php foreach($r['projection_policy'] as $t=>$v):?><tr><td><?=lotDevFormEscape((string)$t)?></td><td><?=$v['rows']===null?'—':(int)$v['rows']?></td><td><?=lotDevFormEscape($v['policy'])?></td><td><?=lotDevFormEscape($v['status'])?></td></tr><?php endforeach;?></table></details>
<details><summary>Inventari SIF de producció (no acreditat com a històric)</summary><table><?php foreach($r['sif_inventory_rows'] as $t=>$n):?><tr><td><?=lotDevFormEscape((string)$t)?></td><td><?=$n===null?'—':(int)$n?></td></tr><?php endforeach;?></table></details>
<p>Cal tornar a verificar les files al tall congelat: els canvis simultanis amb el mateix recompte no es poden excloure. Les taules amb diferències, camps nous no acreditats, propietat inconsistent o matrícules preimportades no s'adopten automàticament. <strong>NO GO</strong>. Informe: <code>private/migration-data/initial-source/reconciliation-report.json</code>.</p>
<?php
}

/** Read only: no button, permission change, secrets or business values. */
function lotSifDevTransferSummary():void{
    $dir=dirname(__DIR__,2).'/migration-data/sif-dev-transfer';
    $read=static function(string $p):?array{
        if(!is_file($p)||is_link($p)||filesize($p)>2097152)return null;
        try{$r=json_decode(file_get_contents($p),true,64,JSON_THROW_ON_ERROR);return is_array($r)?$r:null;}catch(Throwable){return null;}
    };
    $status=$read($dir.'/status.json');$report=$read($dir.'/report.json');
    if(!$status&&!$report)return;
    ?>
<h3>Trasllat històric SIF DEV → PROD</h3>
<p>Inventari privat, sense aplicació. Candidats per a revisió contra GESTIO; les proves, cues i registres fiscals natius no es transfereixen.</p>
<?php if($status): ?>
<p><strong><?=lotDevFormEscape((string)($status['status']??''))?></strong> · <?=lotDevFormEscape((string)($status['stage']??''))?> · <?=lotDevFormEscape((string)($status['updated']??''))?>
<?php if(!empty($status['code'])): ?> · <?=lotDevFormEscape((string)$status['code'])?><?php endif; ?></p>
<?php endif; ?>
<?php if($report&&(!$status||($status['run']??null)===($report['run']??null))): ?>
<table><thead><tr><th>Taula</th><th>Candidats a revisar</th><th>Altres resultats</th></tr></thead><tbody>
<?php foreach(($report['counts']??[]) as $table=>$counts): ?>
<tr><td><?=lotDevFormEscape((string)$table)?></td><td><?=(int)($counts['CANDIDATE_REVIEW']??0)?></td><td>
<?php foreach($counts as $why=>$n): if($why==='CANDIDATE_REVIEW')continue; ?>
<?=lotDevFormEscape((string)$why)?>: <?=(int)$n?>;
<?php endforeach; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table>
<p>Pàgines: <?=(int)($report['pages']??0)?> · Aprovats automàticament: 0 · Estat: NO GO.</p>
<?php endif; ?>
<?php
}

