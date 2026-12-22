<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token-claim-payment" content="<?= htmlspecialchars($token,ENT_QUOTES,'UTF-8') ?>">
<title>Reclamació final i baixes · PrisMa</title>
<style>
body{font:15px/1.5 system-ui,sans-serif;background:#f4f7f9;color:#173043;margin:0}main{max-width:1450px;margin:2rem auto;padding:1.5rem;background:white;border-radius:10px}h1{margin-top:0}a{color:#165d76}.filters{display:flex;flex-wrap:wrap;gap:.8rem;align-items:end}label{display:flex;flex-direction:column}input,select,button{font:inherit;padding:.45rem;border:1px solid #9eafba;border-radius:4px}button{background:#165d76;color:white;cursor:pointer}button:disabled{opacity:.55;cursor:not-allowed}.scroll{overflow:auto}table{width:100%;border-collapse:collapse;font-size:.88rem}th,td{text-align:left;padding:.6rem;border-bottom:1px solid #d5e0e5;vertical-align:top}th{background:#e8f1f5}tr:nth-child(even){background:#f5f8fa}.warn{background:#fff7df;padding:.7rem;border-left:3px solid #bb8400}.actions{display:flex;gap:.7rem;align-items:center;margin:1rem 0}article{padding:1rem;border:1px solid #c8d3da;border-radius:6px;margin:.75rem 0}dl{display:grid;grid-template-columns:minmax(8rem,auto) 1fr;gap:.3rem 1rem}dd{margin:0;overflow-wrap:anywhere}pre{white-space:pre-wrap;overflow-wrap:anywhere}#notice{min-height:1.5em;color:#774000}
</style><script defer src="/js/facturacio-reclamacio-final.js"></script></head>
<body><main id="final-claims" data-editable="<?= $editable?'1':'0' ?>">
<a href="/home/">Inici</a><h1>Reclamació final i baixes</h1>
<p class="warn">Mode transitori: el pendent WEB no és deute conciliat. La revisió del SIF determinarà si es pot preparar una baixa UC006 o confirmar el pas a deutor. Cap correu FINAL s’envia des d’aquesta pantalla. Els bloquejos de consolidació es mantenen.</p>
<form id="filters" class="filters"><label>Cerca<input name="search" maxlength="120" placeholder="Alumne, curs o inscripció"></label>
<label>Àmbit<select name="scope"><option value="candidate">Candidats actius</option><option value="historical">Traça WEB de baixa/deutor</option></select></label>
<label>Tipus<select name="type"><option value="">Tots</option><option value="I">Individual</option><option value="G">Grup</option><option value="E">Entitat</option><option value="P">Pack</option><option value="R">Regal</option></select></label>
<label>Ordena per<select name="sort"><option value="codi">Curs</option><option value="nom">Nom</option><option value="cog">Cognoms</option><option value="pendent">Pendent</option></select></label>
<label>Ordre<select name="direction"><option value="asc">Ascendent</option><option value="desc">Descendent</option></select></label><button>Cerca</button></form>
<div class="actions"><button id="previous" type="button" disabled>Anterior</button><button id="next" type="button" disabled>Següent</button><span id="page-status" role="status"></span></div>
<div id="notice" role="status" aria-live="polite"></div>
<div class="scroll"><table><thead><tr><?php if($editable): ?><th scope="col">Revisar</th><?php endif; ?><th scope="col">Tipus</th><th scope="col">Edició</th><th scope="col">Alumne/a</th><th scope="col">A pagar</th><th scope="col">Pagat</th><th scope="col">Pendent WEB</th><th scope="col">Estat i resultat acadèmic</th><th scope="col">Reclamat</th><th scope="col">Data reclamació</th><th scope="col">Observacions pagament</th></tr></thead><tbody id="rows"></tbody></table></div>
<?php if($editable): ?><div class="actions"><button id="review" type="button" disabled>Revisar seleccionades amb SIF</button><span id="selected" role="status">0 seleccionades</span></div><?php else: ?><p>Només consulta: no disposes del permís d’edició d’aquest apartat.</p><?php endif; ?>
<section aria-label="Conciliació" id="reviews"></section></main></body></html>
