'use strict';
const {chromium} = require('@playwright/test');
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const html = fs.readFileSync(path.join(root, 'saldos-crear.php'), 'utf8').split('<!doctype html>')[1].replace(/<\?=.*?\?>/g, 'synthetic-csrf-uc029');
const server = http.createServer((req, res) => {
  res.setHeader('Cache-Control', 'no-store');
  if (req.url === '/') { res.setHeader('Content-Type', 'text/html; charset=utf-8'); res.end('<!doctype html>' + html); }
  else if (req.url === '/js/credit-creation.js' || req.url === '/css/credit-creation.css') {
    res.setHeader('Content-Type', req.url.endsWith('.js') ? 'text/javascript' : 'text/css');
    res.end(fs.readFileSync(path.join(root, req.url.slice(1))));
  } else { res.statusCode = 404; res.end(); }
});
const id = 'a'.repeat(64), hash = 'b'.repeat(64), credit = '12345678-1234-4234-8234-123456789abc';
const response = state => ({ok:true, case_id:id, preview_hash:hash, state, expires_at:Math.floor(Date.now()/1000)+1800,
  proposal:{holder_name:'<img src=x onerror="window.bad=true">',holder_nif_cif:'B12345678',amount:'80.00',currency:'EUR',
    num_visible:'A2026/000001',available:'80.00',reason:'Acord del client'},
  ...(state==='COMPLETED'?{uuid_credit:credit,import_disponible:'80.00',estat:'ACTIVE',idempotency_reused:true}:{})});
async function fill(page) {
  for (const [name,value] of Object.entries({uuid_factura_origen:credit,uuid_factura_rectificativa:'12345678-1234-4234-8234-123456789abd',
    source_enrollment_id:'10',amount:'80.00',holder_name:'Empresa',holder_nif_cif:'B12345678',ownership_evidence_ref:'PROVA-001',consent_evidence_ref:'ACORD-001',reason:'Acord del client'})) {
    await page.locator(`[name="${name}"]`).fill(value);
  }
  await page.locator('[name="ownership_confirmed"]').check(); await page.locator('[name="consent_confirmed"]').check();
}
(async () => {
  await new Promise(resolve => server.listen(0,'127.0.0.1',resolve));
  const address = `http://127.0.0.1:${server.address().port}`;
  const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH || '/usr/bin/chromium', headless:true, args:['--no-sandbox']});
  let passed = 0;
  try {
    const page = await browser.newPage();
    let creates = 0; let lost = false; let mode = 'normal'; let release;
    await page.route('**/ajax/alumnes/sifCrearSaldo.php', async route => {
      const body = route.request().postDataJSON();
      assert.equal(route.request().headers()['x-csrf-token'], 'synthetic-csrf-uc029');
      assert.equal(route.request().method(), 'POST'); assert.equal(body.actor_id,undefined); assert.equal(body.roles,undefined);
      if (body.action === 'preview_credit') {
        assert.equal(body.ownership_confirmed,true); assert.equal(body.consent_confirmed,true);
        if (mode === 'delayed') await new Promise(resolve => { release=resolve; });
        return route.fulfill({json:response('PREVIEWED')});
      }
      if (body.action === 'confirm_credit') {
        creates++; assert.deepEqual(Object.keys(body).sort(),['action','case_id','preview_hash']);
        if (mode === 'lost') { lost=true; return route.abort(); }
        return route.fulfill({json:response('COMPLETED')});
      }
      if (body.action === 'credit_status') return route.fulfill({json:response(lost?'COMPLETED':'COMPLETED')});
      if (body.action === 'review_credits') return route.fulfill({json:{ok:true,credits:[{UUID_CREDIT:credit,HOLDER_NOM_RAO:'Empresa',IMPORT_DISPONIBLE:'80.00'}]}});
      if (body.action === 'review_credit') return route.fulfill({json:{ok:true,uuid_credit:credit,import_disponible:'80.00',estat:'ACTIVE',review_after:body.review_after}});
      throw new Error('Unexpected command');
    });
    await page.goto(address); await fill(page); await page.getByRole('button',{name:'Previsualitzar saldo'}).click();
    await page.locator('#credit-preview:not([hidden])').waitFor();
    assert.equal(await page.locator('#credit-summary img').count(),0); assert.equal(await page.evaluate(()=>window.bad),undefined);
    await page.locator('#credit-confirm').evaluate(button=>{button.click();button.click();});
    await page.getByText('Disponible ara: 80.00 EUR').waitFor(); assert.equal(creates,1); passed++; console.log('PASS preview, safe text, explicit confirmation and double-click protection');

    await page.reload(); assert.equal(await page.locator('#credit-case').inputValue(),id); assert.equal(creates,1);
    await page.getByRole('button',{name:'Consultar estat',exact:true}).click(); await page.getByText('Disponible ara: 80.00 EUR').waitFor();
    assert.equal(creates,1); passed++; console.log('PASS reload restores only the recovery reference and never creates automatically');

    await page.reload(); await fill(page); mode='lost';
    await page.getByRole('button',{name:'Previsualitzar saldo'}).click(); await page.locator('#credit-preview:not([hidden])').waitFor();
    await page.locator('#credit-confirm').click(); await page.getByText(/Consulta el resultat amb la referència/).waitFor();
    assert.equal(await page.locator('#credit-confirm').isDisabled(),true);
    const count=creates; await page.getByRole('button',{name:'Consultar estat',exact:true}).click(); await page.getByText('Disponible ara: 80.00 EUR').waitFor();
    assert.equal(creates,count); passed++; console.log('PASS lost response requires status recovery and preserves the committed credit');

    await page.reload(); await fill(page); mode='delayed';
    await page.getByRole('button',{name:'Previsualitzar saldo'}).click();
    for (let i=0;!release && i<100;i++) await new Promise(resolve=>setTimeout(resolve,10));
    assert.ok(release); await page.locator('[name="holder_name"]').fill('Dades canviades'); release();
    await page.getByText('Les dades han canviat. Torna a previsualitzar.').waitFor();
    assert.equal(await page.locator('#credit-preview').isHidden(),true); passed++; console.log('PASS a late preview cannot confirm edited form data');

    mode='normal'; await page.getByRole('button',{name:'Consultar saldos antics'}).click();
    await page.locator('.credit-review').waitFor(); await page.locator('.credit-review input[type=date]').fill('2035-01-01');
    await page.locator('.credit-review input:not([type=date])').fill('REVISIO-001');
    await page.getByRole('button',{name:'Registrar revisió'}).click(); await page.getByText('Revisió registrada. El saldo conserva el seu import i estat.').waitFor();
    assert.equal(await page.locator('.credit-review').count(),0); passed++; console.log('PASS manual review preserves money and records the next review date');
    console.log(`UC029 browser: ${passed} PASS / 0 FAIL`);
  } finally { await browser.close(); await new Promise(resolve=>server.close(resolve)); }
})().catch(error => { console.error(error); server.close(); process.exitCode=1; });
