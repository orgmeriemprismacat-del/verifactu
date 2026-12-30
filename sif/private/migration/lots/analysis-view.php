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
<?php lotPreparationSummary((string)$report['run']); ?>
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
