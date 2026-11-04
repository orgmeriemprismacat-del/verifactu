'use strict';
// Execute actual newsletter handlers and validators, isolating DOM/AJAX only.
// No browser, HTTP request, database, SMTP or subscription is executed.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const directory = path.resolve(__dirname,'../public/js1619773569');
const files = fs.readdirSync(directory).filter(name => name.endsWith('.js') &&
  fs.readFileSync(path.join(directory,name),'utf8').includes('mailingNou.php'));
assert.equal(files.length,31,'Review new newsletter callers explicitly');
let assertions = 0;
function check(condition,message) { assert.ok(condition,message); assertions++; }
function functionText(source,pattern) {
  const match=pattern.exec(source);
  assert.ok(match,'Expected real newsletter function');
  const start=match.index+(match[0].indexOf('function'));
  const open=source.indexOf('{',start);
  let depth=0, quote=null, escaped=false;
  for(let i=open;i<source.length;i++) {
    const c=source[i];
    if(quote) { if(escaped)escaped=false;else if(c==='\\')escaped=true;else if(c===quote)quote=null;continue; }
    if(c==='"'||c==="'"||c==='`'){quote=c;continue;}
    if(c==='/'&&source[i+1]==='/'){i=source.indexOf('\n',i+2);if(i<0)break;continue;}
    if(c==='/'&&source[i+1]==='*'){i=source.indexOf('*/',i+2)+1;continue;}
    if(c==='/'&&/[=(:,!&|?{\[]/.test(source.slice(0,i).trimEnd().slice(-1))) {
      let escapedRegex=false,characterClass=false;
      for(i++;i<source.length;i++) {
        const rc=source[i];
        if(escapedRegex){escapedRegex=false;continue;}
        if(rc==='\\'){escapedRegex=true;continue;}
        if(rc==='[')characterClass=true;
        if(rc===']')characterClass=false;
        if(rc==='/'&&!characterClass)break;
      }
      continue;
    }
    if(c==='{')depth++;
    if(c==='}'&&--depth===0)return source.slice(start,i+1);
  }
  throw Error('Unclosed newsletter function');
}
for(const file of files) {
  const source=fs.readFileSync(path.join(directory,file),'utf8');
  new vm.Script(source,{filename:file});
  const validator=functionText(source,/function\s+validacioCorreuButlleti\s*\([^)]*\)\s*\{/);
  const named=/function\s+news\s*\([^)]*\)\s*\{/.test(source);
  const handler=named ? functionText(source,/function\s+news\s*\([^)]*\)\s*\{/)
    : functionText(source,/\.on\(\s*['"]click['"]\s*,\s*['"]#news['"]\s*,\s*function\s*\([^)]*\)\s*\{/);
  check(!/mailingNou\.php\?/.test(handler),file+': no personal data in request URL');
  for(const [web,pay] of [['web-dev.prisma.cat','pay-dev.prisma.cat'],
    ['web-pre.prisma.cat','pay-pre.prisma.cat'],['www.prisma.cat','pay.prisma.cat']]) {
    const webOrigin='https://'+web, payOrigin='https://'+pay;
    // Existing PAY bundles keep their same-origin route; WEB helper calls keep
    // the configured WEB origin. The test never enables cross-origin transport.
    const documentOrigin=/Confirmacio|Pagament|Resposta|Efectuar/.test(file) ? payOrigin : webOrigin;
    function run(id,values,response='ok') {
      const requests=[], success=[], errors=[];
      const $=selector=>({val:()=>values[selector]??'',html:()=>{},modal:()=>{}});
      $.trim=value=>String(value??'').trim();
      $.ajax=options=>{
        const deferred={done(callback){deferred.doneCallback=callback;return deferred;},fail(callback){deferred.failCallback=callback;return deferred;}};
        requests.push({options,deferred});return deferred;
      };
      const context={$,window:{location:{origin:documentOrigin}},path:documentOrigin+'/',domini:webOrigin+'/',
        PrismaPay:{webUrl:part=>webOrigin+part},mostrarErrorButlleti:html=>errors.push(html),
        mostrarSuccessButlleti:html=>success.push(html),errorFunction:()=>errors.push('transport')};
      vm.createContext(context);
      vm.runInContext(validator+'\nvar invokeNewsletter = ('+handler+');',context,{filename:file});
      context.invokeNewsletter(id);
      for(const request of requests) {
        if(response==='unavailable') {
          if(request.options.error)request.options.error({status:503},'error','Unavailable');
          if(request.deferred.failCallback)request.deferred.failCallback({status:503},'error','Unavailable');
        } else if(request.options.success) request.options.success(response);
        else if(request.deferred.doneCallback)request.deferred.doneCallback(response);
      }
      return {requests,success,errors};
    }
    const values={'#adreca-electronica':'  footer+newsletter@example.cat  ',
      '#butlleti-adreca-electronica':'  home+newsletter@example.cat  ',
      '#butlletiSpam':'','#comprovaSpam':''};
    const cases=[{id:'adreca-electronica',mail:'footer+newsletter@example.cat',spam:'#butlletiSpam'}];
    if(/function\s+news\(idButlleti\)/.test(handler))
      cases.push({id:'butlleti-adreca-electronica',mail:'home+newsletter@example.cat',spam:'#comprovaSpam'});
    for(const item of cases) {
      const result=run(item.id,values);
      check(result.requests.length===1,file+': one valid request from '+item.id);
      const options=result.requests[0].options;
      const url=new URL(options.url,documentOrigin);
      check((options.method||options.type)==='POST',file+': POST');
      check(url.pathname==='/ajax/mailingNou.php'&&url.search==='',file+': plain endpoint URL');
      check(!options.url.includes(item.mail),file+': email not in URL');
      check(options.data.correu===item.mail,file+': send the value validated by the same form');
      check(options.data.comprova==='',file+': matching blank honeypot');
      check(result.success.length===1&&/pendent de confirmació/.test(result.success[0]),file+': pending request state');
      check(!/T.has subscrit correctament/.test(result.success[0]),file+': no unsupported active status');
      const bot=run(item.id,{...values,[item.spam]:'matching-form-honeypot'},'unavailable');
      check(bot.requests[0].options.data.comprova==='matching-form-honeypot',file+': matching honeypot form');
      check(bot.success.length===0,file+': unavailable backend never reports success');
      check(bot.errors.length>0,file+': unavailable backend has a working error handler');
      const negative=run(item.id,values,'Sol·licitud no disponible');
      check(negative.success.length===0&&negative.errors.length>0,file+': only exact ok acknowledges a request');
      const invalid=run(item.id,{...values,['#'+item.id]:'<script>@example.cat'});
      check(invalid.requests.length===0&&invalid.success.length===0,file+': invalid address is not submitted');
    }
  }
}
// Old cached GET callers would fail against the new POST-only endpoint. Check
// every actual versioned PHP caller while retaining existing privacy/UC suffixes.
const phpCallers=[];
function scanPhp(directory) {
  for(const entry of fs.readdirSync(directory,{withFileTypes:true})) {
    const full=path.join(directory,entry.name);
    if(entry.isDirectory())scanPhp(full);
    else if(entry.isFile()&&entry.name.endsWith('.php')) {
      const text=fs.readFileSync(full,'utf8');
      for(const match of text.matchAll(/\/js1619773569\/([^?"'\s<>]+\.js)\?ver=([^"'\s<>]+)/g)) {
        if(!files.includes(match[1]))continue;
        check(match[2].endsWith('-web-flow-20261030'),full+': stale newsletter bundle cache');
        phpCallers.push({source:path.relative(path.resolve(__dirname,'..'),full),bundle:match[1]});
      }
    }
  }
}
scanPhp(path.resolve(__dirname,'../public'));
scanPhp(path.resolve(__dirname,'../app'));
check(phpCallers.length===32,'Review the exact public/PAY bundle caller inventory');
console.log(JSON.stringify({ok:true,scope:'ACTUAL_NEWSLETTER_HANDLER_VM_POST_NO_HTTP',
  bundles:files.length,phpCacheCallers:phpCallers.length,assertions,network:false,mail:false}));
