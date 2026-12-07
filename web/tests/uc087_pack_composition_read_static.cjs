'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// PHP source tripwires and an explicit cursor model only. No PHP/SQL, native
// Node/browser, HTTP, SMTP, enrollment, payment or deployment is executed.
module.exports = function runPackCompositionReadContract(read) {
  const source=read('web/ajax/enviarInscripcioPack.php');
  let checks=0, mutations=0;
  const check=(ok,label)=>{if(!ok)throw new Error('UC087 PACK composition: '+label);checks++;};
  const expectedSql="SELECT DATAI, DATAF, CURS_ESCOLAR, FISS, GTAF, DATA_RESOL, ANY, MES, c.CURS, p.ID_CURS, HORES, i.ID, i.ID_AMIGABLE, i.TITOL, c.ESTAT FROM packs AS p INNER JOIN info_pack AS ip ON p.ID_PACK = ip.ID_PACK INNER JOIN curs AS c ON p.ID_CURS = c.ID_CURS INNER JOIN informacio AS i ON c.CURS = i.CODI_CURS WHERE ip.ID_PACK = ? AND p.PUBLIC=1 AND c.PUBLIC=1 AND c.CURS!='PROVA' AND c.CURS NOT LIKE '%0%' AND c.ESTAT!='0' AND i.ESTAT = 1 AND c.CURS NOT LIKE '%JOR%' ORDER BY c.DATAI, p.ID_CURS";
  function inspect(text) {
    const start=text.indexOf('$uc087PackCompositionPending = true;');
    const end=text.indexOf('$uc087PackCompositionPending = false;',start);
    if(start<0||end<=start)throw new Error('Missing bounded composition-read phase');
    const body=text.slice(start,end);
    const query=body.match(/\$cnsInfoOrig = "([^"]+)";/);
    if(!query||query[1].replace(/\s+/g,' ').trim()!==expectedSql)throw new Error('Authoritative membership SQL changed');
    const predicates=[
      text.indexOf('$uc087PackCompositionPending = false;')<text.indexOf('$requestHash = uc015PackRequestHash($request);'),
      text.indexOf('echo uc015PackConfirmationHash($existingId, $keyEncr);')<start,
      body.includes('!$stmt->bind_param("d", $idPack) || !$stmt->execute() || !$stmt->store_result()'),
      body.includes('!$stmt->bind_result('),
      body.includes('$compositionRowsExpected = $stmt->num_rows;'),
      body.includes('!is_int($compositionRowsExpected) || $compositionRowsExpected < 0'),
      body.includes('while (($compositionFetched = $stmt->fetch()) === true)'),
      body.includes('$compositionFetched !== null || $stmt->errno !== 0 || $i !== $compositionRowsExpected'),
      body.includes('if (count($edicions) < 2)'),
      /finally\s*\{\s*\$stmt->close\(\);\s*\}/.test(body),
      !body.includes('$connexio->closeStmt();'),
      body.includes("throw new RuntimeException('UC087_PACK_COMPOSITION_UNAVAILABLE', 503);"),
      body.indexOf('$compositionFetched !== null')<body.indexOf('if (count($edicions) < 2)'),
    ];
    if(predicates.some(ok=>!ok))throw new Error('A complete bound result and unchanged minimum are required');
    for(const effect of ['Uc107EnrollmentBatchScope::begin(','->startReceipts(','$connexio->reserveIdPag();','new MailSMTPComvive(']) {
      if(text.indexOf(effect)<=end)throw new Error('Composition acceptance must precede '+effect);
    }
    const branch=text.match(/else if \(\$uc087PackCompositionPending\) \{([\s\S]*?)\n\t\}\n\telse if/);
    const failed=branch?branch[1].replace(/^\s*\/\/.*$/gm,''):'';
    if(!failed.includes('http_response_code(503);')
      || !failed.includes('$connexio->releaseNamedLock($packRequestLockName);')
      || !failed.includes('$packRequestLockReserved = false;')
      || !failed.includes('$connexio->desconectarBD();')
      || failed.indexOf('releaseNamedLock(')>failed.indexOf('desconectarBD()')
      || failed.indexOf('desconectarBD()')>failed.indexOf('http_response_code(503);')
      || /missatgeError\s*\(|new\s+Mail|reserveIdPag\s*\(|getMessage\s*\(|\$_POST/.test(failed)) {
      throw new Error('Read failure must clean up and return a fixed503 without legacy SMTP or effects');
    }
    if(!text.slice(text.lastIndexOf('\nfinally {')).includes('if ($packRequestLockReserved && isset($connexio))')) {
      throw new Error('Existing final lock cleanup must remain conditional');
    }
    return {sourcePredicates:predicates.length+4+1+1};
  }
  const inspected=inspect(source);
  checks+=inspected.sourcePredicates;
  for(const [label,old,replacement]of [
    ['initial state','$uc087PackCompositionPending = false;',''],
    ['pending state','$uc087PackCompositionPending = true;','$uc087PackCompositionPending = false;'],
    ['result buffering','|| !$stmt->store_result()',''],
    ['strict fetched rows','($compositionFetched = $stmt->fetch()) === true','$stmt->fetch()'],
    ['explicit EOF','$compositionFetched !== null || $stmt->errno !== 0 || $i !== $compositionRowsExpected','$stmt->errno !== 0 || $i !== $compositionRowsExpected'],
    ['row count','$i !== $compositionRowsExpected','false'],
    ['minimum cardinality','if (count($edicions) < 2)','if (false)'],
    ['statement close','finally {\n\t\t\t$stmt->close();','finally {'],
    ['safe status',"error_log('UC087_PACK_COMPOSITION_REFUSED ' . get_class($e));", "http_response_code(200); missatgeError($e->getCode());"],
    ['safe response',"error_log('UC087_PACK_COMPOSITION_REFUSED ' . get_class($e));",'echo $e->getMessage();'],
    ['request-lock cleanup',"error_log('UC087_PACK_COMPOSITION_REFUSED ' . get_class($e));", "error_log('UC087_PACK_COMPOSITION_REFUSED ' . get_class($e)); $packRequestLockReserved = true;"],
  ]) {
    let changed=source;
    if(label==='result buffering') {
      const start=source.indexOf('$uc087PackCompositionPending = true;');
      changed=source.slice(0,start)+source.slice(start).replace(old,replacement);
    } else if(label==='request-lock cleanup') {
      const start=source.indexOf('else if ($uc087PackCompositionPending) {');
      changed=source.slice(0,start)+source.slice(start).replace('$packRequestLockReserved = false;','');
    } else changed=source.replace(old,replacement);
    if(changed===source)throw new Error('Missing mutation target: '+label);
    let rejected=false;try{inspect(changed);}catch{rejected=true;}
    check(rejected,'source gate rejects loss of '+label);mutations++;
  }
  // This is an explicit model, not the PHP constructor, mysqli or SQL engine.
  const plan=(steps,expected,errno,strict)=>{
    let rows=0,terminal=null;
    for(const step of steps){if(step===true)rows++;else{terminal=step;break;}}
    return {accepted:rows>=2&&(!strict||(terminal===null&&errno===0&&rows===expected)),rows};
  };
  const models=[];
  for(const[name,steps,expected,errno,accept]of [
    ['complete two',[true,true,null],2,0,true],
    ['complete three',[true,true,true,null],3,0,true],
    ['zero courses',[null],0,0,false],
    ['one course',[true,null],1,0,false],
    ['false before first',[false],3,0,false],
    ['two of three then false',[true,true,false],3,0,false],
    ['two of three then premature EOF',[true,true,null],3,0,false],
    ['error after complete prefix',[true,true,null],2,1064,false],
    ['excess row',[true,true,true,null],2,0,false],
  ]) {
    const before=plan(steps,expected,errno,false),after=plan(steps,expected,errno,true);
    check(after.accepted===accept,name+' modeled result');
    if(name.startsWith('two of three')||name.startsWith('error after')||name==='excess row') {
      check(before.accepted&&!after.accepted,name+' reproduces unsafe old acceptance');
    }
    models.push({name,before,after});
  }
  return {checks,mutations_rejected:mutations,passed:true,models,
    execution:'PHP source guards and explicit cursor model only; no PHP/SQL/SMTP execution'};
};
if(typeof require!=='undefined'&&require.main===module){
  const fs=require('node:fs'),path=require('node:path');
  const root=path.resolve(__dirname,'..','..');
  console.log(JSON.stringify(module.exports(file=>fs.readFileSync(sourcePath(path.join(root,file)),'utf8'))));
}
