'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
let chromium; try { ({chromium}=require('playwright')); } catch (_) {}
const executable = process.env.CHROMIUM_EXECUTABLE || (chromium && chromium.executablePath());
const browserAvailable = !!(chromium && executable && fs.existsSync(executable));
const checkout = fs.readFileSync(path.join(__dirname,'../public/api/invoice-payment/checkout.php'),'utf8');
const apache = fs.readFileSync(path.join(__dirname,'../public/.htaccess'),'utf8');
const policy = checkout.match(/header\('Referrer-Policy: ([^']+)'\)/)[1];
const script = checkout.match(/<script>\(function\(\)\{var t=location\.hash[\s\S]*?<\/script>/)[0];
const token = 'ip1.'+'a'.repeat(32)+'.1.'+'b'.repeat(64); // synthetic, never a real credential
const csrf = 'c'.repeat(64);
function server(handler) {
    const s=http.createServer(handler);
    return new Promise((resolve,reject)=>{s.once('error',reject);s.listen(0,'127.0.0.1',()=>resolve(s));});
}
const origin=s=>'http://127.0.0.1:'+s.address().port;
const close=s=>new Promise(resolve=>s.close(resolve));
function read(req) {return new Promise(resolve=>{let b='';req.on('data',c=>b+=c);req.on('end',()=>resolve(new URLSearchParams(b)));});}

test('checkout exception is route-specific; origin, CSRF, secure cookies and token privacy remain mandatory',()=>{
    assert.equal(policy,'same-origin');
    const lines=apache.split('\n');
    const old=lines.indexOf('Header always set Referrer-Policy "no-referrer"');
    const scoped=lines.indexOf('Header always set Referrer-Policy "same-origin" "expr=%{REQUEST_URI} =~ m#^/(factura/?|api/invoice-payment/checkout[.]php)$#"');
    assert.ok(old>=0&&scoped>old);
    assert.equal(lines.filter(l=>l.includes('Header always set Referrer-Policy "same-origin"')).length,1);
    assert.match(checkout,/\(\$_SERVER\['HTTP_ORIGIN'\]\?\?''\)!=='https:\/\/pay-dev\.prisma\.cat'/);
    assert.match(checkout,/hash_equals\(\$_SESSION\['csrf'\],\$_POST\['csrf'\]\)/);
    assert.match(checkout,/'cookie_secure'=>true,'cookie_httponly'=>true,'cookie_samesite'=>'Strict'/);
    assert.match(checkout,/history\.replaceState\(null,'',location\.pathname\)/);
    assert.match(checkout,/reason=ORIGIN/);assert.match(checkout,/reason=CSRF/);
    const service=fs.readFileSync(path.join(__dirname,'../src/Service/InvoicePaymentLinkService.php'),'utf8');
    const diagnostic=service.slice(service.indexOf('public static function logFailure'),service.indexOf('public static function money'));
    assert.match(diagnostic,/getTrace\(\)/);
    assert.doesNotMatch(diagnostic,/getMessage\(|\['args'\]/);
});

test('Chromium native POST reproduces null Origin and fixes preview/start without an external referrer', {skip: !browserAvailable && 'Chromium executable unavailable'}, async()=>{
    const external=[];const bank=await server(async(req,res)=>{external.push({origin:req.headers.origin,referer:req.headers.referer});await read(req);res.end('external');});
    const posts=[];
    const s=await server(async(req,res)=>{
        const pathname=new URL(req.url,'http://fixture.invalid').pathname;
        const selected=pathname==='/old/'?'no-referrer':policy;
        res.setHeader('Referrer-Policy',selected);res.setHeader('Content-Type','text/html');
        if(req.method==='GET'){
            res.end(`<form id="open" method="post"><input name="action" value="preview"><input name="csrf" value="${csrf}"><input name="token" id="token"></form>${script}`);return;
        }
        const body=await read(req);posts.push({pathname,action:body.get('action'),token:body.get('token'),csrf:body.get('csrf'),origin:req.headers.origin,referer:req.headers.referer});
        if(body.get('action')==='preview')res.end(`<form method="post"><input name="action" value="start"><input name="csrf" value="${csrf}"><button id="start">start</button></form>`);
        else res.end(`<form method="post" action="${origin(bank)}/"><button id="bank">bank</button></form>`);
    });
    let browser;
    try{
        browser=await chromium.launch({headless:true,executablePath:executable,args:['--no-sandbox']});
        const page=await browser.newPage();
        await page.goto(origin(s)+'/old/#'+token);
        await page.locator('#start').waitFor();
        assert.equal(posts[0].origin,'null');
        assert.equal(posts[0].token,token);
        await page.goto(origin(s)+'/factura/#'+token);
        await page.locator('#start').waitFor();
        assert.equal(posts[1].origin,origin(s));assert.equal(posts[1].csrf,csrf);assert.equal(posts[1].token,token);
        assert.equal(page.url(),origin(s)+'/factura/');
        assert.ok(!String(posts[1].referer).includes(token));
        await page.locator('#start').click();await page.locator('#bank').waitFor();
        assert.equal(posts[2].origin,origin(s));assert.equal(posts[2].csrf,csrf);assert.equal(posts[2].token,null);
        await page.locator('#bank').click();await page.getByText('external').waitFor();
        assert.equal(external.length,1);assert.equal(external[0].referer,undefined);
    }finally{if(browser)await browser.close();await Promise.all([close(s),close(bank)]);}
});
