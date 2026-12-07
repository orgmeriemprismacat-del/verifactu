'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Source contract + declared SQL-selection model only. No PHP parser/runtime,
// SQL engine, network, SMTP or financial flow. Native fixture stays deferred.
function policyFromSource(source) {
  const start=source.indexOf('public function __construct(');
  const end=source.indexOf('/*********************************** FUNCIONS CONSULTAR',start);
  if(start<0||end<=start)throw new Error('Confirmation constructor missing');
  const ctor=source.slice(start,end);
  const query=ctor.match(/\$cnsInsc = "([^"]+)";/);
  if(!query)throw new Error('Enrollment query missing');
  return {
    constructor:ctor, sql:query[1],
    type:/AND TIPUS_INSC='T'/.test(query[1])?'T':
      /AND \(TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T'\)/.test(query[1])?'NOT_T':null,
    singleton:/AND NOT EXISTS\s*\(SELECT 1 FROM inscripcions AS other[\s\S]*other\.IDPAG = inscripcions\.IDPAG[\s\S]*other\.ID <> inscripcions\.ID/.test(query[1]),
    expected:/if \(\$expectedEnrollmentId !== null\) \$cnsInsc \.= " AND ID=\?";/.test(ctor)
  };
}
function selectModel(source,rows,idpag,expectedId=null) {
  const p=policyFromSource(source);
  return rows.filter(row=>String(row.IDPAG)===String(idpag)
    && ['0','1','M'].includes(row.state)
    && (!p.type||(p.type==='T'?row.type==='T':row.type!=='T'))
    && (!p.singleton||!rows.some(other=>String(other.IDPAG)===String(row.IDPAG)&&other.ID!==row.ID))
    && (!(p.expected&&expectedId!==null)||row.ID===expectedId));
}
module.exports=function runConfirmationEnrollmentBinding(read) {
  let checks=0;
  const check=(ok,label)=>{if(!ok)throw new Error('UC087 confirmation binding: '+label);checks++;};
  const channels=[
    ['TALLER','web/PagamentTallerAutomatic.php','web/ajax/mostrar_confirmacio_taller_automatic.php','PagamentTallerAutomatic','$original_id','T'],
    ['COURSE','web/PagamentCursAutomatic.php','web/ajax/mostrar_confirmacio_inscripcio_automatic.php','PagamentCursAutomatic','$originalId','I']
  ];
  for(const[label,rendererFile,readerFile,consumer,original,type]of channels) {
    const renderer=read(rendererFile),reader=read(readerFile);
    const sourcePolicy=policyFromSource(renderer),ctor=sourcePolicy.constructor;
    check(sourcePolicy.type===(type==='T'?'T':'NOT_T'),label+' product guard preserved');
    check(sourcePolicy.singleton,label+' refuses every sibling sharing IDPAG, independent of status');
    check(sourcePolicy.expected,label+' pins authenticated original enrollment');
    check(ctor.includes('?int $expectedEnrollmentId = null'),label+' generic one-argument caller remains supported');
    check(ctor.includes('$expectedEnrollmentId < 1'),label+' provided expected ID must be positive');
    check(ctor.includes("$stmt->bind_param('si', $lookupIdpag, $expectedEnrollmentId)"),label+' expected-ID binding is exact');
    check(ctor.includes("$stmt->bind_param('s', $lookupIdpag)"),label+' generic IDPAG is bound as string');
    check(!/bind_param\(["']d["'],\s*\$idPag/.test(ctor),label+' IDPAG never bound as float');
    check(ctor.includes('$stmt->fetch() !== true'),label+' only successfully fetched row initializes renderer');
    check(/\$expectedEnrollmentId !== null && \$stmt->num_rows(?:\(\))? !== 1/.test(ctor),label+' authenticated missing/ambiguous row uses known denial');
    check(!/^\s*echo\s+\$idPag\b/m.test(ctor),label+' ambiguous result never emits IDPAG');
    const before=(a,b)=>reader.indexOf(a)>=0&&reader.indexOf(a)<reader.indexOf(b);
    check(reader.includes('SELECT IDPAG FROM inscripcions WHERE ID=? LIMIT 2'),label+' original lookup bounded');
    check(reader.includes('$stmt->num_rows !== 1'),label+' reader requires exactly one row');
    check(reader.includes('$stmt->fetch() !== true'),label+' reader requires successful fetch');
    check(before("!$stmt->bind_param('i', "+original+")",'new '+consumer+'('),label+' original ID is bound before rendering');
    for(const guard of ['$stmt === false','!$stmt->execute()','!$stmt->store_result()','!$stmt->bind_result($idPag)','$stmt->fetch() !== true']) {
      check(before(guard,'new '+consumer+'('),label+' fail-closed reader guard: '+guard);
    }
    check(reader.includes('new '+consumer+'($idPag, '+original+')'),label+' original ID passed across second connection');
    const queryStart=reader.indexOf('$cnsInsc = "SELECT IDPAG'),closed=reader.indexOf('$connexio->closeStmt();',queryStart);
    check(closed>queryStart&&closed<reader.indexOf('new '+consumer+'('),label+' lookup closes before renderer');
    const safeStart=reader.indexOf('if ($e instanceof RuntimeException && in_array(');
    const safeReturn=reader.indexOf('return;',safeStart);
    const safe=reader.slice(safeStart,safeReturn);
    check(safeStart>=0&&safeReturn>safeStart&&safeReturn<reader.lastIndexOf('missatgeError('),label+' known denial returns before legacy SMTP renderer');
    check(safe.includes('UC107_'+label+'_CONFIRMATION_UNAVAILABLE')&&safe.includes('UC107_'+label+'_CONFIRMATION_ENROLLMENT_INVALID'),label+' both known guard denials are handled');
    check(safe.includes('http_response_code(503)')&&/echo\s+"<p>[^"$]+<\/p>";/.test(safe),label+' fixed generic503 response contains no reflected identifiers');
    check(!/(?:missatgeError|error_log|file_put_contents|mail)\s*\(/i.test(safe),label+' new denial branch has no SMTP/log call');
    const row={ID:11,IDPAG:'17',type,state:'0',document:'ABCDEFGHIJKLMNOPQRSTUVWXY12345'};
    for(const state of ['0','1','M']) {
      const result=selectModel(renderer,[{...row,state}],'17',11);
      check(result.length===1&&result[0].ID===11&&result[0].document===row.document,label+' unique state '+state+' preserves full academic document');
    }
    check(selectModel(renderer,[row],'17').length===1,label+' generic one-argument selection remains supported');
    check(selectModel(renderer,[{...row,type:null}],'17',11).length===(type==='T'?0:1),label+' historical NULL product policy preserved');
    const cases=[
      ['wrong original ID',[row],22],
      ['inactive original plus other active row',[{...row,state:'D'},{...row,ID:22,document:'OTHER'}],11],
      ['inactive sibling',[row,{...row,ID:22,state:'D'}],11],
      ['wrong product',[{...row,type:type==='T'?'I':'T'}],11],
      ['IDPAG moved and reassigned',[{...row,IDPAG:'18'},{...row,ID:22,document:'OTHER'}],11],
      ['missing original',[],11]
    ];
    for(const[name,rows,expected]of cases)check(selectModel(renderer,rows,'17',expected).length===0,label+' denies '+name);
    const withoutExpected=renderer.replace('if ($expectedEnrollmentId !== null) $cnsInsc .= " AND ID=?";','');
    check(selectModel(withoutExpected,[{...row,IDPAG:'18'},{...row,ID:22}],'17',11)[0]?.ID===22,label+' missing expected-ID guard reproduces IDPAG rebinding');
    const withoutSingleton=renderer.replace(/AND NOT EXISTS\s*\(SELECT 1 FROM inscripcions AS other[\s\S]*?other\.ID <> inscripcions\.ID\)/,'');
    check(selectModel(withoutSingleton,[row,{...row,ID:22,state:'D'}],'17',11).length===1,label+' missing singleton guard admits historical shared IDPAG');
  }
  return {checks,passed:true,execution:'PHP source inspection + declared row-selection model; not PHP or SQL execution'};
};
module.exports.selectModel=selectModel;
module.exports.policyFromSource=policyFromSource;
if(typeof require!=='undefined'&&require.main===module) {
  const fs=require('node:fs'),path=require('node:path');
  const root=path.resolve(__dirname,'..','..');
  console.log(JSON.stringify(module.exports(file=>fs.readFileSync(sourcePath(path.join(root,file)),'utf8'))));
}
