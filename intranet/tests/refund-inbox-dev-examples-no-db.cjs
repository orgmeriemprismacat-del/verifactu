const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const php=process.env.PHP_BINARY||'php';
const run=(env='development',host='intranet-dev.prisma.cat',method='GET',gate='1',query='1')=>JSON.parse(execFileSync(php,['-r',
    'require "app/PendingRefundDevExamples.php"; putenv("SIF_ENV=".$argv[1]);'+
    'putenv("INTRA_PENDING_REFUNDS_DEV=".$argv[4]); $_SERVER["HTTP_HOST"]=$argv[2]; $_SERVER["REQUEST_METHOD"]=$argv[3]; $_GET["mostra"]=$argv[5];'+
    'try { echo json_encode(PendingRefundDevExamples::cases(),JSON_THROW_ON_ERROR); } catch (RuntimeException $e) { echo json_encode(["status"=>$e->getCode()]); }',
    '--',env,host,method,gate,query],{cwd:root,encoding:'utf8'}));
const sql=read('database/dev-fixtures/fac044/01-crear-expedients.sql');
const cleanup=read('database/dev-fixtures/fac044/03-eliminar-expedients.sql');
const schema=Object.create(null);
for(const match of sql.matchAll(/INSERT INTO `intra_dev`\.`fac044_qa_(\w+)`[^\n]*\n([\s\S]*?);\n/g)){
 const [,kind,rows]=match;
 schema[kind]=rows.split('\n').map(l=>{
   const m=/^\('([^']+)', (?:'[^']+'|\d+), '(.*)'\)[,]?$/.exec(l);
   assert.ok(m,'SQL tuple '+l);
   const payload=m[2].replace(/''/g,"'");
   JSON.parse(payload);
   return {case_id:m[1],payload};
 });
}
assert.deepEqual(Object.fromEntries(Object.entries(schema).map(([k,v])=>[k,v.length])),
 {case:17,lot:10,event:48,invoice:26,charge:17,settlement:5,transfer:2});
assert.match(sql,/ON DELETE CASCADE/g);
assert.match(cleanup,/WHERE batch_id='FAC044-20261225' AND case_id LIKE 'DEV-TEST-FAC044-20261225-%'/);
assert.doesNotMatch(cleanup,/DROP TABLE|TRUNCATE/);
const rows=schema.case;delete schema.case;
const cases=JSON.parse(execFileSync(php,['-r','require "app/PendingRefundDevExamples.php"; $input=json_decode($argv[1],true,32,JSON_THROW_ON_ERROR); echo json_encode(PendingRefundDevExamples::project($input["rows"],$input["children"]),JSON_THROW_ON_ERROR);','--',JSON.stringify({rows,children:schema})],{cwd:root,encoding:'utf8'}));
assert.equal(cases.length,17);
assert.equal(new Set(cases.map(c=>c.case_id)).size,17);
assert.ok(cases.every(c=>/^DEV-TEST-FAC044-20261225-[0-9]{3}$/.test(c.case_id)&&c.dni.startsWith('DNI-FICTICI-')&&c.enrollment_ids.length===0));
for(const [env,host,method,gate,query] of [
    ['production','intranet-dev.prisma.cat','GET','1','1'],
    ['development','intranet.prisma.cat','GET','1','1'],
    ['development','intranet-dev.prisma.cat','POST','1','1'],
    ['development','intranet-dev.prisma.cat','GET','0','1'],
    ['development','intranet-dev.prisma.cat','GET','1','0']]) {
    assert.equal(run(env,host,method,gate,query).status,403);
}
const source=read('public/js/gestio-devolucions.js');
const dom={cases:{textContent:JSON.stringify(cases)},cards:{},menu:{},heading:{},q:{value:''},originFilter:{value:''},sort:{selectedIndex:0},count:{},amount:{},rows:{},foot:{}};
const project=source.slice(source.indexOf('const $ ='),source.indexOf('// Guard the entire modal'));
vm.runInNewContext('(()=>{'+project+`
assert.equal(cases.length,17);
for(const i of [0,1,2,3,4,5,6,7]) assert.ok(group(i).length>0,'group '+i);
assert.equal(group(6).length,14);
assert.equal(sum(group(7),7),35500);
assert.equal(sum(group(2),2),41000);
assert.equal(group(4).length,1);
assert.equal(group(5).length,2);
draw(); assert.match(dom.rows.innerHTML,/Alumne de prova/);
dom.q.value='DNI-FICTICI-001';draw();assert.equal(dom.count.textContent,'1 de 14');
dom.q.value='FICTICI-F-003';draw();assert.equal(dom.count.textContent,'1 de 14');
})()`,{document:{getElementById:id=>dom[id]},assert,dom,glyph:{}});
const controller=read('app/pages/gestio-devolucions.php');
assert.ok(controller.indexOf('LegacyInvoiceReadAuthorization::assertCanView')<controller.indexOf('PendingRefundDevExamples::requested'));
assert.match(controller,/\$fixtureMode && \$post/);
assert.match(controller,/\$write=!\$fixtureMode/);
assert.match(controller,/\$cases=\$fixtureMode \? PendingRefundDevExamples::cases\(\)/);
assert.match(source,/const editable=!fixtureMode/);
assert.match(source,/const postRefund=options=>fixtureMode \? Promise.reject/);
assert.equal((source.match(/\bfetch\(/g)||[]).length,1);
assert.match(source,/if\(fixtureMode\)\{\s+feedback.textContent/);
const render=read('app/IntranetDevAccess.php');
assert.match(render,/\$fixture \? "'none'" : "'self'"/);
const guard=source.slice(source.indexOf('const token='),source.indexOf('function splitDecision'));
let calls=0;
const fixtureContext={document:{},$:()=>({dataset:{fixture:'1',csrf:'a'.repeat(64)}}),fetch:()=>{calls++;throw Error('network reached');}};
(async()=>{
    const result=vm.runInNewContext('(()=>{'+guard+';return {editable,postRefund};})()',fixtureContext);
    assert.equal(result.editable,false);
    await assert.rejects(result.postRefund({method:'POST'}),/DEV_EXAMPLES_READ_ONLY/);
    assert.equal(calls,0);
    console.log('PASS SQL seed 17 projections and 108 related rows, filters, isolation and no mutation path');
})().catch(err=>{console.error(err);process.exitCode=1;});
