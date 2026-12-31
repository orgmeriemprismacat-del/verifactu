<?php
declare(strict_types=1);
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function button(string $action,string $label):void{
    echo '<button name="action" value="'.h($action).'">'.h($label).'</button> ';
}
function duration(?int $s):string{
    return $s===null?'Sense mostra suficient':sprintf('%02d h %02d min %02d s',intdiv($s,3600),intdiv($s%3600,60),$s%60);
}
?>
<!doctype html><html lang="ca"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Migració per lots</title>
<style>
body{font:16px/1.5 system-ui;background:#f2f6fa;color:#183047;margin:5vh auto;padding:0 1rem;max-width:60rem}
section,form{padding:1.2rem;background:white;border-radius:12px;margin:1rem 0}strong{color:#943312}
button,input{font:inherit;border:1px solid #264a69;padding:.6rem;border-radius:6px;margin:.3rem}
button{color:white;background:#154562;cursor:pointer}button[value=arm]{background:#922d18}
progress{width:100%;accent-color:#14766c}code{overflow-wrap:anywhere}td,th{padding:.35rem;text-align:left;border-bottom:1px solid #dde5ea}
</style>
<main><small>PRISMA · MODE TRANSITORI</small>
<h1>Migració per lots · <?=h($c['scope'])?></h1>
<strong><?=h(strtoupper($c['environment']))?></strong> · <?=h($c['run'])?> · <a href="./migracio.php">Actualitza l'estat</a>
<?php if($message||isset($s['error'])): ?><p><strong>Revisa el bloqueig <?=h($message?:$s['error'])?></strong></p><?php endif;?>

<?php
// Restricted to the authenticated, inactive DEV panel. Nothing runs on PROD,
// cron, or once the operator has created a migration run.
if (!$s && $c['scope']==='DEV' && $c['environment']==='development' && empty($c['permit'])):
    require_once __DIR__.'/connection-check.php';
    $checks=lotDevConnectionCheck($c,$_SERVER);
?>
<section><h2>Connexions · comprovació només lectura</h2>
<p>Aquesta comprovació no inicia cap lot ni valida permisos d'escriptura.</p>
<table><tr><th>Base de dades</th><th>Connexió del migrador</th><th>Control WEB de PAY</th></tr>
<?php foreach($checks as $schema=>$check): ?>
<tr><td><?=h($schema)?></td><td><?=h($check['read'])?></td><td><?=h($check['policy']??'—')?></td></tr>
<?php endforeach;?>
</table>
<p>Si WEB té <code>LECTURA_OK</code> però el control PAY retorna <code>WEB_GRANT_BOUNDARY</code> o <code>FENCE_NOT_QUALIFIED</code>, la lectura del migrador és accessible però el control transitori de PAY continua rebutjant la sessió. No és una autorització per migrar.</p>
</section>
<?php endif; ?>

<?php if($s): $eta=lotEta($c,$s); ?>
<section>
<b><?=h($s['phase']==='finished'?($c['scope']==='CHECK'?'Comprovació WEB finalitzada':'Lots aplicats. Falta conciliació.'):($s['armed']?'Aplicació autoritzada':($s['auto']?'Cron de comprovació':'Aplicació aturada')))?></b>
<p><?=$s['completed']?> de <?=$s['batches']?> lots completats · <?=$s['done']?> de <?=$s['total']?> unitats</p>
<progress max="<?=$s['total']?>" value="<?=$s['done']?>"></progress>
<?php if(isset($s['survey'])): ?><p>Mostreig sense escriptura · <?=$s['survey']['done']?> unitats recorregudes</p><?php endif;?>
<?php if($s['phase']!=='finished'): ?><p>Lot actual · <?=h(lotCurrent($c,$s)['class'])?> · <?=h($s['phase']==='apply'&&$s['until']>time()?'Previsualitzat':'Pendent de comprovació')?></p><?php endif;?>
<code><?=h($s['plan'])?></code>
</section>
<section><h2>Temps pendent estimat</h2>
<p>Comprovació · <?=duration($eta['preview'])?><br>Aplicació · <?=duration($eta['apply'])?></p>
<p>Amb marge del <?=$c['margin_percent']?> % i reserva · <b><?=$eta['minutes']===null?'Pendent de mostres o reserva':duration($eta['minutes']*60)?></b></p>
<p>Interval previst de <?=$c['interval']?> s. La previsió només cobreix aquesta fase i aquest entorn.</p>
<p><?=h($eta['steps'])?> passos pendents. <?php if($c['interval']&&$eta['cron_cap']>1): ?>Fins a <?=h($eta['cron_cap'])?> passos per tick (pressupost flexible de 12 s); estimació agrupada a partir de mostres per pas, si estan disponibles. <?php endif;?><?php if($c['interval']): ?>Amb el cron caldrien com a mínim <?=duration($eta['cron_floor'])?> entre el primer i l'últim inici.<?php endif;?></p>
<?php if($eta['minutes']!==null): ?><p>Previsió de finalització amb reserva · <?=h((new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->modify('+'.$eta['minutes'].' minutes')->format('d/m/Y H:i'))?> (Madrid)</p><?php endif;?>
<table><tr><th>Tipus</th><th>Lots mesurats</th><th>Mitjana per lot</th></tr>
<?php foreach($s['stats'] as $name=>$data)foreach($data as $phase=>$v): ?>
<tr><td><?=h($name)?> · <?=$phase==='preview'?'comprovació':'aplicació'?></td><td><?=$v['n']?></td><td><?=round($v['seconds']/$v['n'],3)?> s</td></tr>
<?php endforeach;?></table></section>
<?php endif;?>
<form method="post" action="./migracio.php">
<input type="hidden" name="token" value="<?=h($csrf)?>">
<input type="hidden" name="ticket" value="<?=lotId([$s['plan']??null,$s['rev']??null])?>">
<?php
if(!$s)button('inventory','Calcula el volum sense migrar');
elseif($s['busy']==='write'){
    echo '<strong>Resultat incert. No es reprendrà automàticament.</strong>';
    if($c['environment']==='production'&&in_array($c['scope'],['INITIAL_WEB','INITIAL_DOCUMENTS'],true)){
        echo '<p>Revalida el mateix lot i els seus registres de propietat, sense escriptura. Escriu REVISAR '.h(substr($s['plan'],0,12)).'</p><input name="confirm" autocomplete="off">';
        button('recover','Concilia i prepara una nova comprovació');
    }
}
elseif($s['phase']!=='finished'){
    if($s['auto']||$s['armed'])button('pause','Atura els lots següents');
    if($s['armed']&&!$s['auto'])button('next','Executa un pas autoritzat');
    if(!$s['auto']&&!$s['armed']){
        button('preview','Comprova el lot sense aplicar');
        if($c['scope']==='CHECK')button('survey','Permet al cron comprovar la resta');
        if($s['phase']==='apply'){
            if(!in_array($c['scope'],['INITIAL_WEB','INITIAL_DOCUMENTS'],true)&&($s['survey']['done']??0)<$s['total']){
                button('sample','Mesura un lot sense aplicar');
                button('survey','Permet al cron mesurar sense aplicar');
            }
            if(lotPermit($c,$s)&&$s['until']>time()){
                echo '<p><strong>Autorització de tots els lots pendents.</strong> Escriu APLICAR '.h($c['environment']).' '.h(substr($s['plan'],0,12)).'</p><input name="confirm" autocomplete="off">';
                button('arm','Autoritza només el navegador');
                button('armCron','Autoritza el cron');
            }else echo '<p>Aplicació bloquejada. Cal permís privat i comprovació vigent.</p>';
        }
    }
}
?></form>
<script nonce="<?=h($nonce)?>">
// Només comença després d'un clic explícit. Una petició i una revisió cada vegada.
const form=document.querySelector('form');
const step=form.querySelector('button[value=next],button[value=sample]');
if(step){
    const button=document.createElement('button');
    button.type='button';
    button.textContent=step.value==='next'?'Continua al navegador fins al final':'Mesura els lots restants sense aplicar';
    form.append(button);
    let running=false;
    button.onclick=async()=>{
        if(running){running=false;button.disabled=true;return;}
        running=true;
        const action=step.value;
        const data=new FormData(form);
        data.set('action',action);
        form.querySelectorAll('button[name]').forEach(b=>b.disabled=true);
        button.textContent='Atura després del pas actual';
        try{
            while(running){
                const response=await fetch('./migracio.php',{method:'POST',body:data,credentials:'same-origin'});
                if(!response.ok||!response.redirected)break;
                const page=new DOMParser().parseFromString(await response.text(),'text/html');
                if(page.querySelector('main > p strong')||!page.querySelector('button[value='+action+']'))break;
                const next=page.querySelector('input[name=ticket]').value;
                if(!next||next===data.get('ticket'))break;
                data.set('ticket',next);
                document.querySelectorAll('section').forEach((el,i)=>el.replaceWith(page.querySelectorAll('section')[i]));
                await new Promise(resolve=>setTimeout(resolve,300));
            }
        }finally{location.replace('./migracio.php');}
    };
}
</script></main></html>


