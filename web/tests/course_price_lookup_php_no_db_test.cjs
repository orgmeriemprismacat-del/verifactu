'use strict';
// Test exact PHP endpoint with a fake DB connector/statement and actual Numero.
// This is NOT MySQL/HTTP/hosting integration; never accesses real credentials.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname,'..');
const endpoint = path.join(root,'ajax/obtenirPreuCar.php');
const numero = path.join(root,'Numero.php');
const php = spawnSync('php',['-v'],{encoding:'utf8'});
if (php.error) {
    console.log('CoursePriceLookupPhpNoDb: SKIP (PHP CLI not installed)');
    process.exit(0);
}
const lint=spawnSync('php',['-l',endpoint],{encoding:'utf8'});
assert.equal(lint.status,0,'php -l must parse actual endpoint: '+lint.stderr);
const sandbox=fs.mkdtempSync(path.join(os.tmpdir(),'price-lookup-no-db-'));
let assertions=0;
function check(ok,label){assert.ok(ok,label); assertions++;}
try {
    const web=path.join(sandbox,'web');
    const ajax=path.join(web,'ajax');
    const inc=path.join(web,'inc');
    fs.mkdirSync(ajax,{recursive:true});
    fs.mkdirSync(inc,{recursive:true});
    fs.copyFileSync(endpoint,path.join(ajax,'obtenirPreuCar.php'));
    fs.copyFileSync(numero,path.join(web,'Numero.php'));
    fs.writeFileSync(path.join(inc,'buscarPaginaStmt.php'),'<?php\n');
    fs.writeFileSync(path.join(inc,'missatgesError.php'),
        '<?php function missatgeError($code) { return "ERROR ".$code; }\n');
    fs.writeFileSync(path.join(web,'ConnexioBBDD_PreparedStatment.php'),[
        '<?php',
        'function tracePrice($msg) { file_put_contents(getenv("PRICE_TEST_LOG"),$msg."\\n",FILE_APPEND); }',
        'class FakePriceStmt {',
        '  private $target;',
        '  public function bind_param($type,&$id) { tracePrice("BIND:".$type.":".$id); return true; }',
        '  public function execute() { tracePrice("EXECUTE"); return true; }',
        '  public function bind_result(&$value) { $this->target=&$value; return true; }',
        '  public function fetch() { $this->target="123.45"; return true; }',
        '}',
        'class ConnexioBBDDSTMT {',
        '  public function connectarBD() { tracePrice("CONNECT"); return true; }',
        '  public function prepare($query) { tracePrice("PREPARE"); return new FakePriceStmt(); }',
        '  public function closeStmt() {}',
        '  public function desconectarBD() {}',
        '}',
        ''
    ].join('\n'));
    const tracePath=path.join(sandbox,'trace.txt');
    const cli='$_GET=json_decode(getenv("PRICE_TEST_GET"),true);'
        + 'include "obtenirPreuCar.php";'
        + '$status=http_response_code();'
        + 'echo "\\n__STATUS__".($status===false?200:$status);';
    function run(query) {
        fs.writeFileSync(tracePath,'');
        const result=spawnSync('php',['-n','-r',cli],{
            cwd:ajax,encoding:'utf8',
            env:{...process.env,PRICE_TEST_GET:JSON.stringify(query),PRICE_TEST_LOG:tracePath}
        });
        check(result.status===0,'fake PHP call exits cleanly: '+result.stderr);
        const statusMatch=/__STATUS__(\d+)$/.exec(result.stdout.trim());
        check(!!statusMatch,'PHP app reports status: '+result.stdout);
        const output=result.stdout.slice(0,result.stdout.lastIndexOf('__STATUS__')).trim();
        return {status:Number(statusMatch[1]),output,trace:fs.readFileSync(tracePath,'utf8')};
    }
    for (const query of [
        {},{idPreu:''},{idPreu:'NaN'},{idPreu:'123error'},
        {idPreu:'<h1>Error 1302</h1>'},{idPreu:'0'},
        {idPreu:'-1'},{idPreu:'1.0'},{idPreu:'1e2'},
        {idPreu:' 123 '},{idPreu:'00123'},
        {idPreu:'999999999999999999999999999'},
        {idPreu:['123']}
    ]) {
        const r=run(query);
        check(r.status===400 && r.output==='Identificador de preu no vàlid.',
            'invalid input gets HTTP 400: '+JSON.stringify(query));
        check(r.trace==='', 'invalid input never connects, prepares or executes SQL');
    }
    for (const id of ['1','123','987654']) {
        const r=run({idPreu:id});
        check(r.status===200 && r.output==='123,45',
            'valid ID preserves Numero decimal-comma endpoint reply');
        check(r.trace.includes('CONNECT') && r.trace.includes('PREPARE')
            && r.trace.includes('BIND:i:'+id) && r.trace.includes('EXECUTE'),
            'valid integer is bound with i before one fake query');
        check(!r.trace.includes('BIND:d:'),'no float binding');
    }
    console.log('CoursePriceLookupPhpNoDb: '+assertions
        +' PASS + PHP lint; exact PHP endpoint, fake connector, no real DB/HTTP');
} finally {
    fs.rmSync(sandbox,{recursive:true,force:true});
}
