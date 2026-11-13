/* Actual view/JS -> actual HTTP API/bootstrap -> disposable MySQL. Host TLS/login simulated by fixture. */
const { chromium, request } = require('playwright');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
(async () => {
  const work = process.env.PRISMA_NOTIFICATION_TEST_WORK;
  const fixture = JSON.parse(fs.readFileSync(path.join(work, 'fixture.json'), 'utf8'));
  const http = await request.newContext();
  const browser = await chromium.launch({headless:true, executablePath:process.env.CHROMIUM_PATH, args:['--no-sandbox']});
  let checks = 0;
  const check = (ok, why) => { if (!ok) throw new Error(why); ++checks; };
  const context = await browser.newContext({viewport:{width:1280,height:900}});
  await context.addCookies([{name:'PRISMA_INTRA_DEV_SESSION', value:fixture.sessions.reader, domain:'intranet-dev.prisma.cat', path:'/', secure:true, httpOnly:true, sameSite:'Strict'}]);
  let delayNext = false, release, captured;
  await context.route('**/*', async route => {
    const req = route.request(), url = new URL(req.url());
    if (url.hostname !== 'intranet-dev.prisma.cat') { await route.abort(); return; }
    const response = await http.fetch('http://127.0.0.1:18869'+url.pathname+url.search, {
      method:req.method(), headers:{...await req.allHeaders(),host:'intranet-dev.prisma.cat'}, data:req.postDataBuffer() || undefined,
    });
    if (delayNext && req.method()==='GET' && url.pathname==='/ajax/notificacions.php') {
      delayNext=false;const gate=new Promise(resolve=>{release=resolve;});captured();await gate;
    }
    await route.fulfill({response});
  });
  const page=await context.newPage();
  const errors=[];page.on('pageerror', e=>errors.push(e.message));
  try {
    await page.goto('https://intranet-dev.prisma.cat/notificacions/');
    await page.locator('.intra-notificacio').first().waitFor();
    check(await page.locator('.intra-notificacio').count()===30,'first page rendered');
    check(await page.locator('[data-notificacions-count]').textContent()==='35','HTTP read reflected in browser unread count');
    check(await page.locator('[data-notificacions-list] img, [data-notificacions-list] script').count()===0,'HTML in payload rendered as text');
    check(await page.evaluate(()=>window.notificationXss)===undefined,'notification content cannot execute script');
    await page.getByRole('button',{name:'Mostrar més',exact:true}).click();
    await page.waitForFunction(()=>document.querySelectorAll('.intra-notificacio').length>30);
    check(await page.locator('.intra-notificacio').count()>30,'older notifications accessible');
    const target=page.locator('.intra-notificacio.unread').first();
    const id=await target.getAttribute('data-notification-id');
    const item=page.locator(`article[data-notification-id="${id}"]`);
    const before=Number(await page.locator('[data-notificacions-count]').textContent());
    const waiting=new Promise(resolve=>{captured=resolve;});delayNext=true;
    await page.getByRole('button',{name:'Actualitzar',exact:true}).click();await waiting;
    await target.getByRole('button',{name:'Marcar com a llegida'}).click();
    await page.waitForFunction(expected=>Number(document.querySelector('[data-notificacions-count]').textContent)===expected,before-1);
    check(await item.getByRole('button',{name:'Marcar com a llegida'}).count()===0,'read action persisted');
    release();await page.waitForTimeout(200);
    check(Number(await page.locator('[data-notificacions-count]').textContent())===before-1,'late refresh cannot undo newer read response');
    await item.getByRole('button',{name:'Descartar',exact:true}).click();
    await item.waitFor({state:'detached'});
    check(true,'discard removes own notice');
    await page.setViewportSize({width:390,height:844});
    check(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),'mobile view has no horizontal overflow');
    await page.screenshot({path:path.join(work,'notifications-mobile.png'),fullPage:true});
    const helper=path.join(__dirname,'notifications/http-fixture.php');
    const env={...process.env,PRISMA_NOTIFICATION_TEST_ALLOW_DATABASE:'1',PRISMA_NOTIFICATION_TEST_MYSQL_PORT:'13369'};
    execFileSync(process.env.PHP_TEST_BINARY,[helper,'revoke'],{env});
    try {
      await page.getByRole('button',{name:'Actualitzar',exact:true}).click();
      await page.getByRole('status').filter({hasText:'No tens permís'}).waitFor();
      check(await page.locator('.intra-notificacio').count()===0,'revoked access clears the visible inbox');
      check(await page.locator('[data-notificacions-badge]').isHidden(),'revocation hides unread badge');
    } finally {execFileSync(process.env.PHP_TEST_BINARY,[helper,'restore'],{env});}
    check(errors.length===0,'no JavaScript errors');
    console.log(`PASS: ${checks} Chromium checks (synthetic session; actual HTTP API/MySQL and view/JS)`);
  } finally { if(release)release();await browser.close();await http.dispose(); }
})().catch(error=>{console.error(error);process.exit(1);});
