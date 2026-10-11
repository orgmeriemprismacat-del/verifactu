// Real canonical page, HMAC client and Redsys signing; synthetic DB/HTTPS only.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || 'php';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc014-sif-'));
fs.mkdirSync(path.join(temp, 'inc'));
for (const file of ['pagina_efectuar_pagament_automatic.php', 'CourseCheckoutToken.php',
  'CourseCheckoutPostGuard.php', 'inc/JasomNovicePaymentGate.php',
  'inc/SifRedsysCourseIntentClient.php', 'inc/PrismaPayUrls.php', 'inc/apiRedsys.php']) {
  fs.copyFileSync(path.join(root, 'web', file), path.join(temp, file));
}
for (const file of ['inc/buscarMetaTags.php', 'inc/buscarPaginaStmt.php', 'inc/missatgesError.php', 'Mail.php']) {
  fs.writeFileSync(path.join(temp, file), '<?php');
}
fs.writeFileSync(path.join(temp, 'ConnexioBBDD_PreparedStatment.php'), `<?php
class mysqli {
  function prepare($sql) { $GLOBALS['db_calls']++; return new FakeStatement; }
}
class FakeStatement {
  public $num_rows = 1; private $results;
  function bind_param($types, &$value) {}
  function execute() {} function store_result() {} function close() {}
  function bind_result(&...$values) { $this->results = &$values; }
  function fetch() {
    $values = [88,'ABC','120.00','0.00',1,(int)getenv('DISCOUNT'),1,null,null,'Títol autoritatiu'];
    foreach ($values as $i => $value) $this->results[$i] = $value;
  }
}
class ConnexioBBDDSTMT {
  public $connexio;
  function connectarBD() { $this->connexio = new mysqli; }
  function desconectarBD() {}
}`);
fs.writeFileSync(path.join(temp, 'run.php'), `<?php
$GLOBALS['db_calls']=0; $GLOBALS['api_calls']=0;
register_shutdown_function(function() {
  echo '\n__RESULT__'.json_encode(['status'=>http_response_code() ?: 200,
    'db'=>$GLOBALS['db_calls'], 'api'=>$GLOBALS['api_calls']]);
});
foreach (['CURLOPT_POST','CURLOPT_POSTFIELDS','CURLOPT_RETURNTRANSFER','CURLOPT_CONNECTTIMEOUT',
 'CURLOPT_TIMEOUT','CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST','CURLOPT_HTTPHEADER',
 'CURLINFO_RESPONSE_CODE'] as $i=>$name) define($name,$i+1);
function curl_init($url) {
 if($url!=='https://pay-dev.prisma.cat/api/redsys/course-intent.php') throw new RuntimeException('Wrong endpoint');
 return new stdClass;
}
function curl_setopt_array($ch,$options) { $GLOBALS['options']=$options; }
function curl_exec($ch) {
 $GLOBALS['api_calls']++;
 $o=$GLOBALS['options']; $headers=[];
 foreach($o[CURLOPT_HTTPHEADER] as $h) { [$k,$v]=explode(': ',$h,2); $headers[$k]=$v; }
 $body=$o[CURLOPT_POSTFIELDS]; $data=json_decode($body,true);
 if($data!==['idpag'=>777,'requested_amount'=>'50.00','terminal'=>'1']) throw new RuntimeException('Wrong payload');
 $canonical=implode("\\n",['POST','/api/redsys/course-intent.php',$headers['X-SIF-Timestamp'],
  $headers['X-SIF-Request-Id'],$headers['X-SIF-Actor-Id'],$headers['X-SIF-Actor-Roles'],hash('sha256',$body)]);
 if(!hash_equals(hash_hmac('sha256',$canonical,getenv('SIF_INTERNAL_API_SECRET')),$headers['X-SIF-Signature']))
  throw new RuntimeException('Wrong HMAC');
 $intent=['uuid_intent'=>'fixture-intent','ds_order'=>'700000000001','amount'=>'50.00',
  'idpag'=>777,'source_id'=>88,'currency'=>'EUR','terminal'=>'1'];
 if(getenv('BAD_RESPONSE')==='1') $intent['amount']='120.00';
 return json_encode(['ok'=>true,'intent'=>$intent]);
}
function curl_getinfo($ch,$key) { return getenv('API_FAILURE')==='1' ? 409 : 200; }
function curl_error($ch) { return ''; } function curl_close($ch) {}
require __DIR__.'/CourseCheckoutToken.php';
$_SERVER['REQUEST_METHOD']='POST';
$_POST=['idPag'=>'777','checkout_token'=>CourseCheckoutToken::issue(777,88),
 'importPagare'=>'50.00','titol'=>'Forged title','dni'=>'12345678Z','nom-titular'=>'Fixture'];
if(getenv('BAD_TOKEN')==='1') $_POST['checkout_token']='forged';
if(getenv('OTHER_ENROLLMENT')==='1') $_POST['checkout_token']=CourseCheckoutToken::issue(777,89);
require __DIR__.'/pagina_efectuar_pagament_automatic.php';
`);
const env = {...process.env, SIF_ENV:'development', SIF_REDSYS_COURSE_CUTOVER_ENABLED:'1',
  SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED:'1', UC014_COURSE_CHECKOUT_HMAC_SECRET:'fixture-token-secret-32-characters-only',
  SIF_INTERNAL_API_BASE_URL:'https://pay-dev.prisma.cat', SIF_INTERNAL_API_KEY_ID:'fixture',
  SIF_INTERNAL_API_SECRET:'fixture-hmac-secret', SIF_REDSYS_EXPECTED_PAY_HOST:'pay-dev.prisma.cat',
  SIF_REDSYS_CALLBACK_URL:'https://pay-dev.prisma.cat/api/redsys/callback.php',
  REDSYS_GATEWAY_URL:'https://sis-t.redsys.es:25443/sis/realizarPago', REDSYS_MERCHANT_CODE:'999008881',
  REDSYS_TERMINAL:'1', REDSYS_MERCHANT_KEY:'fixture-redsys-key-only', DISCOUNT:'0', BAD_RESPONSE:'0',
  API_FAILURE:'0', BAD_TOKEN:'0', OTHER_ENROLLMENT:'0'};
function run(overrides={}) {
  const output=execFileSync(php, ['-n','-d',`extension_dir=${path.join(path.dirname(php),'ext')}`,
    '-d','extension=openssl','run.php'], {cwd:temp,env:{...env,...overrides},encoding:'utf8'});
  const at=output.lastIndexOf('__RESULT__');
  return {html:output.slice(0,at),...JSON.parse(output.slice(at+10))};
}
try {
  const first=run(), retry=run();
  for(const result of [first,retry,run({DISCOUNT:'1'})]) {
    assert.equal(result.status,200); assert.equal(result.api,1);
    const encoded=result.html.match(/name="Ds_MerchantParameters" value="([^"]+)"/)[1];
    const params=JSON.parse(Buffer.from(encoded,'base64').toString());
    assert.equal(params.DS_MERCHANT_ORDER,'700000000001');
    assert.equal(params.DS_MERCHANT_AMOUNT,5000);
    assert.equal(params.DS_MERCHANT_MERCHANTURL,env.SIF_REDSYS_CALLBACK_URL);
    assert.match(params.DS_MERCHANT_PRODUCTDESCRIPTION,/Títol autoritatiu/);
    assert.doesNotMatch(params.DS_MERCHANT_PRODUCTDESCRIPTION,/Forged/);
  }
  for(const overrides of [{BAD_TOKEN:'1'},{OTHER_ENROLLMENT:'1'}]) {
    const r=run(overrides); assert.equal(r.status,409); assert.equal(r.api,0);
    if(overrides.BAD_TOKEN) assert.equal(r.db,0);
  }
  for(const overrides of [{SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED:'0'},
    {SIF_REDSYS_COURSE_CUTOVER_ENABLED:'0'},
    {SIF_REDSYS_CALLBACK_URL:'https://pay.prisma.cat/api/redsys/callback.php'},
    {REDSYS_GATEWAY_URL:'https://untrusted.example/'}]) {
    const r=run(overrides); assert.equal(r.status,503); assert.equal(r.db,0); assert.equal(r.api,0);
  }
  for(const overrides of [{API_FAILURE:'1'},{BAD_RESPONSE:'1'}]) {
    const r=run(overrides); assert.equal(r.status,503); assert.doesNotMatch(r.html,/Ds_MerchantParameters/);
  }
  const legacy=run({SIF_REDSYS_COURSE_CUTOVER_ENABLED:'0',SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED:'0'});
  assert.equal(legacy.status,200); assert.equal(legacy.api,0);
  console.log('PASS: canonical PAY form, HMAC, SIF order/amount/callback, retry, AP fraction, token, environment, failures and legacy phase (12 scenarios)');
} finally { fs.rmSync(temp,{recursive:true,force:true}); }
