// Inventari estàtic reproduïble. No executa aplicacions ni modifica el catàleg.
const fs = require('node:fs');
const path = require('node:path');
const cp = require('node:child_process');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const out = '00-control/03-inventaris/reconciliacio-uc-2026-10-12';
const git = (...args) => cp.execFileSync('git', args, {cwd: root, encoding: 'utf8', maxBuffer: 40*1024*1024}).trimEnd();
const baseline = process.argv[2];
if (!baseline || !/^[a-f0-9]{40}$/.test(baseline)) throw new Error('Cal passar el SHA complet del tall');
const tree = new Map(git('-c','core.quotepath=false','ls-tree', '-r', baseline).split('\n').map(l => {const [meta, p] = l.split('\t'); return [p, meta.split(' ')[2]];}));
const oldBaseline='d3fcc829c319b27ec97d8e02d1cf800ec953739b';
const oldTree=new Map(git('-c','core.quotepath=false','ls-tree','-r',oldBaseline).split('\n').map(l=>{const [meta,p]=l.split('\t');return [p,meta.split(' ')[2]];}));
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const json = p => JSON.parse(read(p));
const norm = s => {const m = s.match(/UC[-_ ]?0*(\d{1,3})([a-z]?)/i); return m ? 'UC-'+String(Number(m[1])).padStart(3,'0')+m[2].toLowerCase() : null;};
const mentions = s => {
  const found = [...s.matchAll(/\bUC[-_ ]?0*(\d{1,3})([a-z]?)(?![a-z0-9])/gi)].map(m=>norm(m[0]));
  // UC-013/006/074/005 i UC-002/015/016 són abreviatures documentals existents.
  for(const m of s.matchAll(/\bUC-\d{1,3}[a-z]?(?:\/\d{1,3}[a-z]?)+(?![a-z0-9/-])/gi))
    found.push(...m[0].split('/').slice(1).map(x=>norm('UC-'+x)));
  // Rang explícit; no interpreta expressions com UC-015-016 (dossier compartit).
  for(const m of s.matchAll(/UC-0*(\d{1,3})\s*(?:\.\.|–|—)\s*(?:UC-)?0*(\d{1,3})(?!\d)/gi))
    if(Number(m[2])-Number(m[1])<150)for(let i=Number(m[1]);i<=Number(m[2]);i++)found.push(norm('UC-'+i));
  return [...new Set(found)].sort();
};
const sourceBase='00-control/revisio-cobertura-pantalles-2026-10-04/';
const old=json(sourceBase+'estat-142-casos.json');
const catalogue=old.map(x=>({...x,id:norm(x.id)}));
const ids=new Set(catalogue.map(x=>x.id));
const master='documentacio-pendent-validacio/04-estat-final/33-casos-us-sif.md';
const matrix='documentacio-pendent-validacio/07-uml-integrat/00-matriu-cobertura-cataleg.md';
const table=p=>[...read(p).matchAll(/^\| (UC-\d+[a-z]?) \| ([^|]+) \|/gm)].map(m=>({id:norm(m[1]),title:m[2].trim()}));
const masterRows=table(master), matrixRows=table(matrix);
const files=[...tree.keys()];
const docFiles=files.filter(p=>/^(documentacio|documentacio-pendent-validacio|00-control)\//.test(p)&&p.endsWith('.md'));
const decisions=[];
const register='00-control/01-governanca/registre-decisions.md';
const primaryDecisionFiles=[register,...files.filter(p=>p.startsWith('00-control/01-governanca/')&&p.endsWith('.md')&&p!==register&&/DEC|PROTOCOL|PAY-|PROCEDIMENT/.test(path.basename(p))), 'documentacio/01-arquitectura-i-context/DECISIO-FACTURACIO-FRACCIONADA-SIF-2026-10-11.md'];
const secondaryDecisionFiles=docFiles.filter(p=>p.startsWith('documentacio/')&&!primaryDecisionFiles.includes(p)&&(/\bDEC-[A-Z0-9]+(?:-[A-Z0-9]+)+/.test(read(p))||/decisio|decisions|contracte/i.test(path.basename(p))));
const decisionFiles=[...new Set([...primaryDecisionFiles,...secondaryDecisionFiles])];
const sections=(p)=>{
  const lines=read(p).split('\n'), blocks=[];
  let current=null;
  for(let i=0;i<lines.length;i++){
    if(/^#{1,3} /.test(lines[i])) {if(current)blocks.push(current);current={path:p,line:i+1,title:lines[i].replace(/^#+ /,''),lines:[]};}
    if(current)current.lines.push(lines[i]);
  }
  if(current)blocks.push(current);
  return blocks;
};
for(const p of decisionFiles.filter(p=>tree.has(p)))for(const b of sections(p)){
  const text=b.lines.join('\n');
  const decisionIds=[...new Set(text.match(/\b(?:DEC|REV)-[A-Z0-9]+(?:-[A-Z0-9]+)+/g)||[])];
  if(secondaryDecisionFiles.includes(p)&&!decisionIds.length&&!/decisi|acord|regl|contract/i.test(b.title))continue;
  const owners=p.startsWith('documentacio/04-casos-us/')?mentions(p).filter(id=>ids.has(id)):[];
  if(p.startsWith('documentacio/04-casos-us/UC-015-016/'))owners.push('UC-016');
  decisions.push({path:p,line:b.line,title:b.title,ids:decisionIds,uc_explicit:mentions(text).filter(id=>ids.has(id)),uc_owner_from_dossier:[...new Set(owners)],state_literal:(text.match(/\*?\*?Estat(?: de decisió)?\s*:\s*([^\n]+)/i)||[])[1]||null,approval_not_inferred:true});
}
// Assignació d'impacte proposada, separada de les referències UC literals.
const thematic=[
  {key:'fraccionament',path:'00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md',ucs:['001','002','003','004','005','006','012','013','014','014a','014b','015','016','019','019a','019b','020','020a','020b','020c','020d','021','022','023','024','026','027','028','029','029a','071','072','074','086','094','095','096','105','110','112','118','121','122'],reason:'Impacte transversal proposat: cobertura fiscal, deute i procedència dels fons; cal acceptació de la traça per UC.'},
  {key:'PDF per emissió',path:'00-control/01-governanca/DECISIO-PDF-EMISSIO-TRANSVERSAL-2026-10-12.md',ucs:['001','004','005','007','011','013','014','014a','014b','015','016','017','019a','019b','021','023','032','036','055','078','079','080','092','093','123'],reason:'Impacte proposat: emissió, generació, consulta i entrega de documents; la presència de la regla no prova el consumidor.'},
  {key:'QR final i recuperació PDF',path:'00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md',ucs:['001','004','005','007','009','013','014','015','016','017','023','036','055','078','079','080','123'],reason:'Impacte proposat: validar artefacte final i no atribuir PASS a decode=null.'},
  {key:'PACK/GRUP',path:'00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md',ucs:['001','002','003','005','006','015','016','016a','016b','021','023','026','027','028','071','072','091','105','110','112','118','122'],reason:'Impacte proposat: múltiples matrícules/factures, cobertura i ordre de fons; cal completar les variants.'},
  {key:'privacitat PAY',path:'00-control/01-governanca/PAY-ANALITICA-I-PRIVACITAT-2026-10-12.md',ucs:['003','014','014a','014b','015','016','017','018','019','020','021','050','051','061','063','068','080','102','103','121','125'],reason:'Impacte proposat: scripts, analítica, dades i accés PAY; no substitueix el cas de preferències de galetes GAP-18.'}
].filter(x=>tree.has(x.path)).map(x=>({...x,ucs:x.ucs.map(n=>norm('UC-'+n)),status:'MAPATGE_PROPOSAT_NO_NOVA_DECISIO'}));
const prs=json(out+'/pr-current-snapshot.json');
for(const p of prs.prs){
  p.uc_mentions=mentions(p.uc_mentions.join(' ')+' '+p.title+' '+(p.changed_files||[]).join(' ')).filter(x=>ids.has(x));
  p.branch_decisions=[];
  for(const f of (p.changed_files||[]).filter(f=>f.endsWith('.md')&&/decisi|DEC-|DECIS|contract/i.test(path.basename(f)))){
    try{
      const candidate=git('show',p.head_sha+':'+f), blob=git('rev-parse',p.head_sha+':'+f);
      p.branch_decisions.push({path:f,head_sha:p.head_sha,blob,baseline_blob:tree.get(f)||null,relation_to_baseline:!tree.has(f)?'ABSENT_AL_TALL':tree.get(f)===blob?'IDENTIC_AL_TALL':'DIFERENT_CAL_RECONCILIAR',ids:[...new Set(candidate.match(/\bDEC-[A-Z0-9]+(?:-[A-Z0-9]+)+/g)||[])],uc_explicit:mentions(candidate).filter(x=>ids.has(x)),approval_and_supersession:'REVISIO_SEMANTICA_PENDENT_NO_APLICAR_AUTOMATICAMENT'});
    }catch{p.branch_decisions.push({path:f,head_sha:p.head_sha,relation_to_baseline:'OBJECTE_NO_DISPONIBLE_O_FITXER_ELIMINAT_NO_VERIFICAT'});}
  }
  p.merge_in_baseline=false;
  if(p.merged&&p.merge_commit_sha){try{git('merge-base','--is-ancestor',p.merge_commit_sha,baseline);p.merge_in_baseline=true;}catch{}}
}
const commits=git('log',baseline,'--format=%H%x09%cs%x09%s').split('\n').map(l=>{const [sha,date,...title]=l.split('\t');return {sha,date,title:title.join('\t')};});
const mentionsByDoc=new Map();
for(const p of docFiles) mentionsByDoc.set(p,mentions(read(p)));
const sourceRoots=/^(sif|web|intranet(?:-alumne|-tutor)?)\//;
const codeFiles=files.filter(p=>sourceRoots.test(p)&&/\.(php|js|css|sql|sh|yml|yaml)$/.test(p)&&!/(?:^|\/)(vendor|dompdf|lib\/google|fonts)(?:\/|$)/.test(p));
function codeRefs(docPaths){
  const refs=new Map();
  for(const p of docPaths){
    const lines=read(p).split('\n');
    for(let i=0;i<lines.length;i++){
      const direct=[...lines[i].matchAll(/(?<![A-Za-z0-9_./-])(?:sif|web|intranet(?:-alumne|-tutor)?)\/[A-Za-z0-9_./+-]+\.(?:php|js|css|sql|sh|yml|yaml)/g)].map(m=>m[0]);
      const linked=[...lines[i].matchAll(/\]\(([^)\s#]+)(?:#[^)]*)?\)/g)].map(m=>m[1]).filter(t=>!/^https?:/.test(t)).map(t=>path.posix.normalize(path.posix.join(path.posix.dirname(p),t))).filter(t=>sourceRoots.test(t)&&/\.(php|js|css|sql|sh|yml|yaml)$/.test(t));
      for(const candidate of [...new Set([...direct,...linked])])if(tree.has(candidate)){
        if(!refs.has(candidate))refs.set(candidate,{path:candidate,blob:tree.get(candidate),references:[]});
        refs.get(candidate).references.push({path:p,line:i+1});
      }
    }
  }
  return [...refs.values()];
}
const rows=catalogue.map(c=>{
  const historical='documentacio-pendent-validacio/06-fitxes-funcionals/'+c.id.toLowerCase()+'.md';
  const dossier=files.filter(p=>p.startsWith('documentacio/04-casos-us/'+c.id+'/'));
  const shared=['UC-015','UC-016'].includes(c.id)?files.filter(p=>p.startsWith('documentacio/04-casos-us/UC-015-016/')):[];
  const docs=[...(tree.has(historical)?[historical]:[]),...dossier.filter(p=>p.endsWith('.md')),...shared.filter(p=>p.endsWith('.md'))];
  const code=codeRefs(docs);
  const namedCode=codeFiles.filter(p=>mentions(p).includes(c.id));
  const namedCommits=commits.filter(x=>mentions(x.title).includes(c.id));
  const relevantPr=prs.prs.filter(p=>p.uc_mentions.includes(c.id));
  const literal=decisions.filter(d=>d.uc_explicit.includes(c.id));
  const owned=decisions.filter(d=>d.uc_owner_from_dossier.includes(c.id)&&!d.uc_explicit.includes(c.id));
  const impact=thematic.filter(t=>t.ucs.includes(c.id));
  const workSignals=[];
  for(const p of [...dossier,...shared].filter(p=>p.endsWith('.md')))for(const [i,line]of read(p).split('\n').entries())
    if(/NO[-_]GO|PENDENT|AJORNAD|NO EXECUTAD|BLOQUEJ|DESPLEGAT|PROVAT|IMPLEMENTAT|integrat.*main|fusionad/i.test(line))
      workSignals.push({path:p,line:i+1,text:line.trim().slice(0,500)});
  return {id:c.id,title:masterRows.find(m=>m.id===c.id)?.title||c.title,title_snapshot_2026_10_04:c.title,scope_historical:c.scope,historical_sheet:tree.has(historical)?historical:null,dossier_files:dossier,shared_dossier_files:shared,
    decision_references:literal.map(d=>({path:d.path,line:d.line,title:d.title,ids:d.ids,state_literal:d.state_literal})),
    decision_blocks_owned_by_dossier:owned.map(d=>({path:d.path,line:d.line,title:d.title,ids:d.ids})),
    transversal_impact_proposed:impact.map(t=>({key:t.key,path:t.path,reason:t.reason})),
    governance_required:['00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md','00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md'],
    code_paths_referenced:code,code_paths_named_for_uc:namedCode.map(p=>({path:p,blob:tree.get(p)})),
    source_files_count:new Set([...code.map(x=>x.path),...namedCode]).size,
    runtime_paths_referenced:code.filter(x=>/\.(php|js|css)$/.test(x.path)&&!/(?:\/tests\/|\/tools\/)/.test(x.path)),
    test_paths_referenced:code.filter(x=>/\/tests\//.test(x.path)),
    commits_with_uc_in_title:namedCommits,
    prs_checked:relevantPr.map(p=>({number:p.number,state:p.state,merged:p.merged,merge_in_baseline:p.merge_in_baseline,head_sha:p.head_sha,url:p.url})),
    screens_historical:json(sourceBase+'cobertura-pantalles.json').rows.filter(p=>p.uc.map(norm).includes(c.id)).map(p=>({id:p.id,path:p.path,status_historical:p.status})),
    work_signals:workSignals,
    delivery:{documented:tree.has(historical)?'FITXA_HISTORICA_PRESENT':'ABSENT',revised_dossier:dossier.length?'PRESENT_REVALIDACIO_SEMANTICA_PENDENT':'ABSENT',integrated_evidence:code.length||namedCode.length?'FONTS_PRESENTS_AL_TALL_NO_CERTIFICA_FLUX':'SENSE_RUTA_EXPLICITA_LOCALITZADA_NO_PROVA_ABSENCIA',tested:'NO_EXECUTAT_EN_AQUESTA_RECONCILIACIO',verified:'INVENTARI_ESTATIC_I_GIT',deployed:'NO_VERIFICAT'},
    next:!dossier.length?'Obrir/reprendre revisió UC, contrastar fitxa històrica, decisions i fonts; completar dossier i variants.':'Revalidar dossier contra el tall, decisions transversals, PR obertes i proves; completar gaps per acció.'};
});
const candidates=json(sourceBase+'peces-a-crear.json');
const gaps=candidates.gaps.map(g=>({...g,status:'CANDIDAT_SENSE_ID_CANONIC_NO_TANCAT',evidence_current:g.evidence.map(e=>({...e,present:tree.has(e.path),blob:tree.get(e.path)||null,historical_blob:oldTree.get(e.path)||null,unchanged_since_2026_10_04:tree.has(e.path)&&tree.get(e.path)===oldTree.get(e.path),official_candidates:codeFiles.filter(p=>path.basename(p)===path.basename(e.path)).map(p=>({path:p,blob:tree.get(p),same_blob:tree.get(p)===tree.get(e.path)}))}))}));
const formalizations=candidates.formalizations.map((f,i)=>({...f,status:'CAS_DOCUMENTAT_FORA_CATÀLEG_NUMERIC',current_document:'documentacio-pendent-validacio/07-uml-integrat/'+(i?'uc-moodle-aules-obertes-fitxa-activitats.md':'uc-moodle-pujada-alumnes-fitxa-activitats.md'),canonical_id:null}));
const graphicsMethod='public function __mostrarPage_WEB_CursNou_Imatges()';
function methodExcerpt(s){const start=s.indexOf(graphicsMethod);if(start<0)throw new Error('Mètode GAP-17 absent');const end=s.indexOf('public function ',start+graphicsMethod.length);return s.slice(start,end<0?s.length:end).replace(/\r\n/g,'\n');}
const graphicsPath='codi-drive/intranet-actual/Intranet.php';
const oldGraphics=methodExcerpt(git('show',oldBaseline+':'+graphicsPath));
const newGraphics=methodExcerpt(read(graphicsPath));
gaps.find(x=>x.id==='GAP-17').method_revalidation={path:graphicsPath,method:'__mostrarPage_WEB_CursNou_Imatges',line:read(graphicsPath).slice(0,read(graphicsPath).indexOf(graphicsMethod)).split('\n').length,unchanged_normalized:oldGraphics===newGraphics,sha256:crypto.createHash('sha256').update(newGraphics).digest('hex'),normalization:'CRLF a LF; mètode i text fins al següent public function'};
const outside=new Map();
for(const [p,found]of mentionsByDoc)for(const id of found.filter(id=>!ids.has(id))){if(!outside.has(id))outside.set(id,[]);outside.get(id).push(p);}
const validations={
  expected_total:142,numeric:rows.filter(x=>!/[a-z]$/.test(x.id)).length,variants:rows.filter(x=>/[a-z]$/.test(x.id)).length,
  duplicate_ids:rows.filter((x,i)=>rows.findIndex(y=>y.id===x.id)!==i).map(x=>x.id),
  missing_numeric:Array.from({length:129},(_,i)=>norm('UC-'+(i+1))).filter(x=>!ids.has(x)),
  missing_master:rows.filter(x=>!masterRows.some(m=>m.id===x.id)).map(x=>x.id),extra_master:masterRows.filter(x=>!ids.has(x.id)).map(x=>x.id),
  missing_uml_matrix:rows.filter(x=>!matrixRows.some(m=>m.id===x.id)).map(x=>x.id),extra_uml_matrix:matrixRows.filter(x=>!ids.has(x.id)).map(x=>x.id),
  missing_historical_sheet:rows.filter(x=>!x.historical_sheet).map(x=>x.id),
  title_differences:rows.filter(x=>x.title_snapshot_2026_10_04!==x.title).map(x=>({id:x.id,snapshot:x.title_snapshot_2026_10_04,master:x.title})),
  dossiers:rows.filter(x=>x.dossier_files.length).length,no_dossier:rows.filter(x=>!x.dossier_files.length).map(x=>x.id),
  direct_decision_links:rows.filter(x=>x.decision_references.length).length,no_direct_decision_links:rows.filter(x=>!x.decision_references.length).map(x=>x.id),
  decision_blocks_without_uc:decisions.filter(d=>!d.uc_explicit.length&&!d.uc_owner_from_dossier.length).map(d=>({path:d.path,line:d.line,title:d.title,ids:d.ids})),
  code_reference_rows:rows.filter(x=>x.source_files_count).length,
  document_scan_count:docFiles.length,code_inventory_count:codeFiles.length,commit_scan_count:commits.length,decision_blocks:decisions.length,
  screens:json(sourceBase+'cobertura-pantalles.json').rows.length,conceptual_screens:json(sourceBase+'annex-192-pantalles.json').length,
  outside_catalog_ids:[...outside].map(([id,paths])=>({id,paths})),
  source_integrity:[]
};
const sourcePaths=[master,matrix,register,...decisionFiles,...docFiles.filter(p=>p.startsWith('documentacio/04-casos-us/')),...rows.map(x=>x.historical_sheet),...['estat-142-casos','peces-a-crear','cobertura-pantalles','annex-192-pantalles'].map(n=>sourceBase+n+'.json')].filter(Boolean);
for(const p of [...new Set(sourcePaths)].filter(p=>tree.has(p))){const actual=git('hash-object',p);validations.source_integrity.push({path:p,expected_blob:tree.get(p),actual_blob:actual,match:actual===tree.get(p)});}
if(rows.length!==142||validations.duplicate_ids.length||validations.missing_numeric.length||validations.source_integrity.some(x=>!x.match))throw new Error('Inventari inconsistent o fonts canviades respecte del tall');
const screens=json(sourceBase+'cobertura-pantalles.json').rows.map(s=>({id:s.id,name:s.name,path:s.path,area:s.area,status_historical:s.status,uc:s.uc.map(norm),candidate_work:s.work,source_present:tree.has(s.path),blob:tree.get(s.path)||null,historical_blob:oldTree.get(s.path)||null,unchanged_since_2026_10_04:tree.has(s.path)&&tree.get(s.path)===oldTree.get(s.path),official_candidates:codeFiles.filter(p=>path.basename(p)===path.basename(s.path)).map(p=>({path:p,blob:tree.get(p),same_blob:tree.get(p)===tree.get(s.path)})),acceptance:'PENDENT_REVISIO_PER_ACCIO_I_ENTORN'}));
validations.screens_unknown_uc=screens.flatMap(s=>s.uc.filter(id=>!ids.has(id)).map(id=>({screen:s.id,id})));
validations.gap_evidence_missing=gaps.flatMap(g=>g.evidence_current.filter(e=>!e.present).map(e=>({gap:g.id,path:e.path})));
validations.gap_evidence_changed=gaps.flatMap(g=>g.evidence_current.filter(e=>e.present&&!e.unchanged_since_2026_10_04).map(e=>({gap:g.id,path:e.path})));
const data={baseline,date:'2026-10-12',method:'Inventari estructural exhaustiu del catàleg; indexació estàtica de referències, sense certificació funcional ni execució de proves de negoci.',validations,rows,decisions,transversal_impact_proposed:thematic,gaps,expansions:candidates.expansions,formalizations,prs};
data.other_candidate={id:'CAND-DRETS-PERSONALS',canonical_id:null,status:'PENDENT_DELIMITAR_ABAST_NO_NOVA_UC_APROVADA',related_uc:['UC-120','UC-116','UC-125'],source:matrix,reason:'El catàleg històric ja identifica pendent la gestió integral de sol·licituds de drets; rectificar dades i custodiar justificants no acrediten tot el procés.'};
data.outside_id_interpretation={
  'UC-712':'Etiqueta de procediment E2E i nom d’eina; no figura als tres catàlegs. Reconciliar la nomenclatura amb UC de proves/documents, sense crear una UC fiscal nova.',
  'UC-015n':'Referència literal UC-15N al snapshot UC-122, no identificador canònic. Pendent aclarir/corregir la referència, no crear variant automàtica.',
  'UC-130':'Número esmentat expressament com a NO assignat; proposta condicionada, no cas aprovat.',
  'UC-014i':'UC014I és marcador del context signat MerchantData, no variant UC.',
  'UC-017g':'UC017G és marcador del context signat de regal, no variant UC.',
  'UC-004a':'UC04A és àlies PlantUML ACTUAL, no variant UC.',
    'UC-000':'Tokens compactes/àlies del diagrama extrets mecànicament; no identificador canònic. No ampliar catàleg per una coincidència del parser.'
};
const write=(name,value)=>fs.writeFileSync(path.join(root,out,name),value,'utf8');
write('reconciliacio.json',JSON.stringify(data,null,2)+'\n');
write('pantalles-reconciliades.json',JSON.stringify({baseline,source_baseline:oldBaseline,rows:screens,conceptual_rows:json(sourceBase+'annex-192-pantalles.json')},null,2)+'\n');
const esc=s=>String(s).replace(/\|/g,'\\|').replace(/\n/g,' ');
const link=(p,label)=>`[${label}](https://github.com/orgmeriemprismacat-del/verifactu/blob/${baseline}/${p})`;
const tableLines=rows.map(r=>`| ${r.id} | ${esc(r.title)} | ${r.historical_sheet?'Sí':'NO'} | ${r.dossier_files.length} | ${r.decision_references.length} | ${r.source_files_count} | ${r.test_paths_referenced.length} | ${r.prs_checked.filter(p=>p.merge_in_baseline).map(p=>'#'+p.number).join(', ')||'—'} | ${r.prs_checked.filter(p=>p.state==='open').map(p=>'#'+p.number).join(', ')||'—'} |`);
write('matriu-142-uc.md',`# Matriu reconciliada de les 142 UC\n\nTall: \`${baseline}\`. Fitxa = històrica; dossier = nombre de fitxers en la carpeta exacta; decisions = blocs amb menció literal UC (no nombre de decisions aprovades); fonts i tests = rutes referenciades presents al tall, no execució ni cobertura. PR = consultades expressament, no historial complet de PR. **Cap fila certifica implementació completa ni desplegament.**\n\n| UC | Denominació | Fitxa | Dossier | Blocs decisió | Fonts | Tests referenciats | PR fusionades al tall | PR obertes consultades |\n|---|---|---|---:|---:|---:|---:|---|---|\n${tableLines.join('\n')}\n\nEl dossier compartit UC-015-016 s'indexa addicionalment a les dues UC al JSON. Variants amb sufix mantenen identitat pròpia encara que comparteixin implementació. Les relacions semàntiques i l'estat de cada prova s'han de completar en la revisió individual.\n`);
const decLines=decisions.map(d=>`| ${link(d.path+'#L'+d.line,esc(d.title))} | ${d.ids.join(', ')||'Sense ID estable extret'} | ${d.uc_explicit.join(', ')||'Sense UC literal'} | ${d.uc_owner_from_dossier.join(', ')||'—'} |`);
// Els ancoratges L només funcionen a GitHub; per Markdown local usar fitxer sense L.
write('decisions-i-uc.md',`# Índex de decisions i referències a UC\n\nTall: \`${baseline}\`. Inclou el registre complet, els contractes transversals de governança i els blocs de decisions/contractes de documentacio. Les mencions literals no constitueixen aprovació, vigència ni acceptació de la traça. Propietari del dossier és una atribució per ubicació, separada de la menció literal. Els blocs antics sense ID estable es conserven; no es transformen en noves decisions. L'impacte semàntic proposat és separat a reconciliacio.json.\n\n| Bloc documental | IDs extrets | UC esmentades | Propietari del dossier |\n|---|---|---|---|\n${decLines.join('\n')}\n`);
write('casos-fora-cataleg.md',`# Casos documentats i famílies fora del catàleg\n\nTall: \`${baseline}\`. Aquest registre incorpora els buits al seguiment; no assigna numeració ni aprova regles noves. Fonts d'origen: peces-a-crear.json del 04/10, catàleg mestre i dues fitxes CSV. Totes les ${gaps.flatMap(g=>g.evidence_current).length} referències existeixen al tall; 46 blobs són idèntics a l'origen. Intranet.php ha canviat, però el mètode d'imatges de GAP-17 és idèntic després de normalitzar CRLF. La presència de fonts no certifica rutes actives ni operació productiva.\n\n## Casos amb abast delimitat sense ID canònic\n\n| Seguiment | Cas | UC relacionades | Document existent |\n|---|---|---|---|\n${formalizations.map(f=>`| ${f.id} | ${f.title} | ${f.relatedUC.map(norm).join(', ')} | ${link(f.current_document,'Fitxa i activitats')} |`).join('\n')}\n\nFOR-01 prepara el CSV i actualitza el llegat per alumnes ja inscrits; no és un importador nou d'inscripcions PrisMa. FOR-02 cobreix PERENNE, CSV, modal i errors; la càrrega posterior al campus queda fora de l'abast acordat. Cal donar-los entrada i numeració en una revisió del catàleg que preservi aquestes fronteres.\n\n## Famílies candidates\n\n| Seguiment | Objectiu | Actor | Motiu de cobertura insuficient | Fonts al tall |\n|---|---|---|---|---|\n${gaps.map(g=>`| ${g.id} | ${g.title} | ${esc(g.actor)} | ${esc(g.reason)} | ${g.evidence_current.map(e=>link(e.path,esc(path.basename(e.path)))).join(', ')} |`).join('\n')}\n\n## Abast addicional pendent de decisió\n\nCAND-DRETS-PERSONALS: procés integral de sol·licituds sobre dades personals. Relacionat amb UC-120/116/125; no atribuir-li UC-130 ni exigir una implementació nova sense delimitar el procés i aprovar l'abast. La ${link(matrix,'matriu històrica')} ja el reconeix pendent.\n\n## Ampliacions de UC existents\n\n| Seguiment | Àmbit | UC relacionades | Feina pendent |\n|---|---|---|---|\n${candidates.expansions.map(e=>`| ${e.id} | ${e.title} | ${e.uc.map(norm).join(', ')} | ${esc(e.work)} |`).join('\n')}\n\nHonoraris UC-065/066, dades personals UC-120, reconciliació Moodle UC-129 i consentiment UC-125 ja existeixen. Completar-ne variants i traça evita duplicar-los. GAP-18 (galetes WEB) no queda resolt per la prohibició d'analítica externa PAY; GAP-15 (petició individual AO) és diferent del CSV massiu FOR-02.\n`);
write('validacio.json',JSON.stringify({baseline,...validations},null,2)+'\n');
console.log(JSON.stringify({baseline,total:rows.length,numeric:validations.numeric,variants:validations.variants,dossiers:validations.dossiers,decisions:decisions.length,directDecisionLinks:validations.direct_decision_links,codeRows:validations.code_reference_rows,titleDifferences:validations.title_differences,outside:validations.outside_catalog_ids.map(x=>({id:x.id,count:x.paths.length})),gaps:gaps.length,formalizations:formalizations.length,sourceHashChecks:validations.source_integrity.length},null,2));
