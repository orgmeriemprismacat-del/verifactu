'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Loopback PHP with real checkout/return/status controllers and real PHP sessions.
// Canonical financial services and cURL are synthetic. Never contact a bank/DB/SMTP.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const os=require('node:os'),http=require('node:http'),net=require('node:net');
const {spawn}=require('node:child_process');
const root=path.resolve(__dirname,'../..'),temp=fs.mkdtempSync(path.join(os.tmpdir(),'pay-return-http-'));
let server,cases=0;
function write(name,text){fs.mkdirSync(path.dirname(path.join(temp,name)),{recursive:true});fs.writeFileSync(path.join(temp,name),text);}
function copy(from,to){write(to,fs.readFileSync(sourcePath(path.join(root,from))));}
async function port(){const s=net.createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const p=s.address().port;await new Promise(r=>s.close(r));return p;}
function request(port,url,method='GET',body='',cookie='',extra={}){return new Promise((resolve,reject)=>{
 const req=http.request({hostname:'127.0.0.1',port,path:url,method,headers:{Host:'pay-dev.prisma.cat',Origin:'https://pay-dev.prisma.cat','X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded','Content-Length':Buffer.byteLength(body),Cookie:cookie,...extra},timeout:3000},res=>{let body='';res.setEncoding('utf8');res.on('data',c=>body+=c);res.on('end',()=>resolve({code:res.statusCode,headers:res.headers,body}));});
 req.on('error',reject);req.on('timeout',()=>req.destroy(Error('loopback timeout')));req.end(body);
});}
function cookieOf(r){return(r.headers['set-cookie']||[]).find(v=>v.startsWith('PRISMA_PAY_RETURN=')).split(';')[0];}
function viewOf(r){const m=r.body.match(/name="Ds_MerchantParameters" value="([^"]+)"/);assert.ok(m,r.body);const params=JSON.parse(Buffer.from(m[1],'base64').toString());const ok=new URL(params.DS_MERCHANT_URLOK),ko=new URL(params.DS_MERCHANT_URLKO);assert.equal(ok.origin,'https://pay-dev.prisma.cat');assert.equal(ok.search,ko.search);assert.match(ok.search,/^\?view=[a-f0-9]{32}$/);return ok.searchParams.get('view');}
(async()=>{try{
 for(const p of ['pagina_efectuar_pagament_automatic.php','respostaOkPagamentAutomatic.php','respostaKoPagamentAutomatic.php','inc/PrismaPayUrls.php','inc/PayCourseReturnContext.php','inc/PayCourseStatusClient.php','ajax/consultar_estat_pagament_curs.php'])copy('web/'+p,p);
 copy('sif/src/Http/PayBrowserPrivacy.php','Privacy.php');copy('sif/config/pay-web-routes.php','routes.php');
 fs.mkdirSync(path.join(temp,'sessions'));
 for(const file of ['ConnexioBBDD_PreparedStatment.php','CourseCheckoutToken.php','inc/JasomNovicePaymentGate.php','inc/buscarMetaTags.php','inc/buscarPaginaStmt.php','inc/missatgesError.php','Mail.php'])write(file,'<?php /* synthetic dependency */');
 write('CourseCheckoutPostGuard.php',`<?php class CourseCheckoutPostGuard {static function authorize(...$unused){return ['idpag'=>12,'payment_amount'=>'50.00','course_code'=>'SYN','course_title'=>'Synthetic','total_amount'=>'50.00','already_paid_amount'=>'0.00','fractional'=>false];}}`);
 write('inc/CourseBillingConfirmation.php',`<?php class CourseBillingConfirmation {static function requireConfirmed(...$unused){return ['payer'=>['name'=>'Synthetic','document'=>'TEST'],'billing'=>[]];}}`);
 write('SifRedsysCourseIntentClient.php',`<?php class SifRedsysCourseIntentClient {function create(...$unused){file_put_contents(__DIR__.'/creates.log',"create\\n",FILE_APPEND);return ['ds_order'=>($_POST['fixture']??'')==='second'?'1234Second':'1234First','idpag'=>12,'amount'=>'50.00'];}}`);
 write('inc/apiRedsys.php',`<?php class RedsysAPI {private array $p=[];function setParameter($k,$v){$this->p[$k]=$v;}function createMerchantParametersV2(){return base64_encode(json_encode($this->p));}function createMerchantSignatureV2($unused){return 'SYNTHETIC_NOT_BANK_SIGNED';}}`);
 write('fake-curl.php',`<?php
 if (extension_loaded('curl')) throw new RuntimeException('Use php -n; never real HTTP in this fixture');
 $constants=['CURLOPT_POST','CURLOPT_POSTFIELDS','CURLOPT_HTTPHEADER','CURLOPT_CONNECTTIMEOUT','CURLOPT_TIMEOUT','CURLOPT_FOLLOWLOCATION','CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST','CURLOPT_PROTOCOLS','CURLPROTO_HTTPS','CURLOPT_WRITEFUNCTION','CURLINFO_RESPONSE_CODE'];
 foreach($constants as $i=>$name)define($name,$i+1);
 function curl_init($url){if($url!=='https://pay-dev.prisma.cat/api/redsys/course-status.php')throw new RuntimeException('Unexpected endpoint');return(object)['options'=>[]];}
 function curl_setopt_array($ch,$options){$ch->options=$options;return true;}
 function curl_exec($ch){
  $o=$ch->options;if($o[CURLOPT_FOLLOWLOCATION]!==false||$o[CURLOPT_SSL_VERIFYPEER]!==true||$o[CURLOPT_SSL_VERIFYHOST]!==2||$o[CURLOPT_PROTOCOLS]!==CURLPROTO_HTTPS)throw new RuntimeException('Insecure transport');
  $input=json_decode($o[CURLOPT_POSTFIELDS],true);file_put_contents(__DIR__.'/reads.log',$o[CURLOPT_POSTFIELDS]."\\n",FILE_APPEND);
  $state=trim(file_get_contents(__DIR__.'/state'));$ch->status=$state==='HTTP503'?503:200;
  if($state==='TIMEOUT')return false;
  $payment=$input+['status'=>$state,'uuid_payment'=>'11111111-1111-4111-8111-111111111111','uuid_factura'=>'22222222-2222-4222-8222-222222222222','person'=>'PII_CANARY'];
  if($state==='WRONG_ORDER'){$payment['status']='CONFIRMED';$payment['ds_order']='9999Bad';}
  $o[CURLOPT_WRITEFUNCTION]($ch,json_encode(['ok'=>true,'payment'=>$payment]));return true;
 }
 function curl_errno($ch){return 0;}function curl_getinfo($ch,$unused){return $ch->status;}function curl_close($ch){}
 `);
 write('state','PENDING');
 write('router.php',`<?php
 putenv('SIF_ENV=development');putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=0');
 putenv('REDSYS_GATEWAY_URL=https://sis-t.redsys.es/sis/realizarPago');putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis-t.redsys.es');putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');putenv('SIF_REDSYS_CALLBACK_URL=https://pay-dev.prisma.cat/api/redsys/callback.php');
 putenv('REDSYS_TERMINAL=1');putenv('REDSYS_MERCHANT_CODE=SYNTHETIC');putenv('REDSYS_MERCHANT_KEY=SYNTHETIC');
 putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');putenv('SIF_INTERNAL_API_KEY_ID=synthetic');putenv('SIF_INTERNAL_API_SECRET=synthetic');
 session_save_path(__DIR__.'/sessions');chdir(__DIR__);require 'Privacy.php';require 'fake-curl.php';
 $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$routes=require 'routes.php';
 if($path==='/efectPagAuto/'){require $routes['post']['efectPagAuto'];exit;}
 if(str_starts_with($path,'/ajax/')){$file=basename($path);if(!in_array($file,$routes['ajax'],true)){http_response_code(404);exit;}require 'ajax/'.$file;exit;}
 $file=basename($path);if(!in_array($file,$routes['returns'],true)){http_response_code(404);exit;}
 if(Prisma\\Sif\\Http\\PayBrowserPrivacy::exchange(['file'=>$file],$_SERVER['REQUEST_URI'],$_SERVER['REQUEST_METHOD']))exit;
 require $file;
 `);
 const p=await port();server=spawn(process.env.PHP_BINARY||'php',['-n','-d','display_errors=1','-S','127.0.0.1:'+p,'router.php'],{cwd:temp,stdio:'ignore'});
 let ready=false;for(let i=0;i<80;i++){try{await request(p,'/respostaOkPagamentAutomatic.php');ready=true;break;}catch(_){await new Promise(r=>setTimeout(r,25));}}assert.ok(ready);
 const first=await request(p,'/efectPagAuto/','POST','fixture=first');assert.equal(first.code,200,first.body);const a=viewOf(first),cookie=cookieOf(first);assert.match(first.headers['set-cookie'].join(';'),/HttpOnly/);assert.match(first.headers['set-cookie'].join(';'),/SameSite=Strict/i);cases++;
 const second=await request(p,'/efectPagAuto/','POST','fixture=second',cookie);const b=viewOf(second);assert.notEqual(a,b);cases++;
 const repeat=await request(p,'/efectPagAuto/','POST','fixture=first',cookie);assert.equal(viewOf(repeat),a);cases++;
 const getStatus=(v,c=cookie,extra={})=>request(p,'/ajax/consultar_estat_pagament_curs.php?view='+v,'GET','',c,extra);
 for(const state of ['PENDING','PROCESSING','CONFIRMED','REJECTED','REVIEW','CANCELLED']){write('state',state);const r=await getStatus(a);assert.equal(r.code,200,r.body);assert.deepEqual(JSON.parse(r.body),{ok:true,payment:{status:state,document_status:'NOT_CHECKED'}});assert.match(r.headers['cache-control'],/no-store/);assert.doesNotMatch(r.body,/1234|idpag|uuid_|PII_CANARY/);cases++;}
 await getStatus(b);assert.equal(JSON.parse(fs.readFileSync(path.join(temp,'reads.log'),'utf8').trim().split('\n').at(-1)).ds_order,'1234Second');cases++;
 for(const state of ['TIMEOUT','HTTP503','WRONG_ORDER']){write('state',state);const r=await getStatus(a);assert.equal(r.code,503);assert.equal(JSON.parse(r.body).error,'STATUS_UNAVAILABLE');cases++;}
 const readCount=()=>fs.readFileSync(path.join(temp,'reads.log'),'utf8').trim().split('\n').length;const before=readCount();
 for(const [v,c,h,expected] of [[a,'',{},410],['f'.repeat(32),cookie,{},410],[a,cookie,{Origin:'https://www.prisma.cat'},403],[a,cookie,{Host:'pay.prisma.cat'},403],[a,cookie,{'X-Requested-With':''},403],[a,cookie,{'Sec-Fetch-Site':'cross-site'},403]]){const r=await getStatus(v,c,h);assert.equal(r.code,expected);cases++;}
 const outsider=await request(p,'/efectPagAuto/','POST','fixture=second');const otherCookie=cookieOf(outsider);const denied=await getStatus(a,otherCookie);assert.equal(denied.code,410);cases++;
 for(const method of ['POST','HEAD','PUT']){const r=await request(p,'/ajax/consultar_estat_pagament_curs.php?view='+a,method,'',cookie);assert.equal(r.code,405);cases++;}assert.equal(readCount(),before);
 for(const kind of ['Ok','Ko']){
  const base='/resposta'+kind+'PagamentAutomatic.php';
  const post=await request(p,base+'?view='+a,'POST','Ds_Response=0000&order=LEAK',cookie);assert.equal(post.code,303);assert.equal(post.headers.location,base+'?view='+a);cases++;
  const noisy=await request(p,base+'?order=LEAK&view='+a);assert.equal(noisy.code,303);assert.equal(noisy.headers.location,base+'?view='+a);assert.doesNotMatch(noisy.body,/LEAK/);cases++;
  const page=await request(p,base+'?view='+a);assert.equal(page.code,200);assert.match(page.body,/pay-course-return-status/);assert.match(page.body,/pay-course-return.js/);assert.doesNotMatch(page.body,/LEAK|1234First|uuid_/);cases++;
 }
 assert.equal(fs.readFileSync(path.join(temp,'creates.log'),'utf8').trim().split('\n').length,4,'reads/refresh do not call intent creation');
 console.log(JSON.stringify({ok:true,cases,real_php_sessions:true,synthetic_financial_services:true,external_network:false,bank:false}));
 if(process.env.PAY_RETURN_BROWSER_HANDOFF==='1'){
  console.log(JSON.stringify({fixture:temp,port:p}));
  await new Promise(resolve=>{process.stdin.once('data',resolve);process.stdin.resume();});
  process.stdin.pause();
 }
}finally{if(server&&server.exitCode===null){server.kill();await new Promise(r=>server.once('exit',r));}fs.rmSync(temp,{recursive:true,force:true});}})().catch(e=>{console.error(e);process.exitCode=1;});
