const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
for (const p of ["web/app/inc/PayGiftReturnContext.php","web/app/inc/PayGiftStatusClient.php","web/public/ajax/consultar_estat_pagament_regal.php","web/public/js1619773569/pay-gift-return.js","web/public/respostaOkPagamentRegal.php","web/public/respostaKoPagamentRegal.php","web/public/pagina_efectuar_pagament_regal_sif.php","web/public/js1619773569/pay-browser-privacy.js"]) {
  assert.equal(read(p), read(p.replace(/^web\/(?:app|public)\//,'sif/private/checkout-release/')), p);
}
assert.match(read('web/public/pagina_efectuar_pagament_regal_sif.php'), /PayGiftReturnContext::remember\(\$intent, \$giftId\)/);
assert.match(read('web/public/js1619773569/pay-gift-return.js'), /consultar_estat_pagament_regal\.php\?view=/);
assert.doesNotMatch(read('web/public/js1619773569/pay-gift-return.js'), /fraccionat|method: 'POST'/);
assert.match(read('web/app/inc/PayGiftReturnContext.php'), /gift_return_v1/);
assert.match(read('web/app/inc/PayGiftStatusClient.php'), /\/api\/redsys\/gift-status\.php/);
assert.match(read('web/public/respostaOkPagamentRegal.php'), /pay-gift-return-status/);
for (const p of ["inc/PayGiftReturnContext.php","inc/PayGiftStatusClient.php","ajax/consultar_estat_pagament_regal.php","js1619773569/pay-gift-return.js"]) assert.ok(JSON.parse(read('sif/config/pay-web-dependencies.json')).includes(p),p);
console.log('UC017 gift return wiring OK');
assert.match(read('sif/src/Http/PayBrowserPrivacy.php'), /\['respostaOkPagamentRegal\.php', 'respostaKoPagamentRegal\.php'\]/);
assert.match(read('web/public/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css'), /:is\(#pay-course-return-status, #pay-gift-return-status, #pay-pack-return-card\)/);
assert.equal(read('web/public/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css'),read('sif/private/checkout-release/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css'));
assert.match(read('sif/public/api/redsys/gift-status.php'), /\$service->status\(\$db, \$payload\['ds_order'\], \$giftId\)/);

const gateway = read('web/public/pagina_efectuar_pagament_regal_sif.php');
for (const outcome of ['Ok', 'Ko']) {
  const page = 'resposta' + outcome + 'PagamentRegal.php';
  assert.ok(gateway.includes("PrismaPayUrls::url('/" + page + "') . '?view=' . $giftReturnView"));
  assert.match(read('web/public/' + page), /pay-gift-return-status/);
  assert.match(read('web/public/' + page), /pay-gift-return\.js/);
  assert.doesNotMatch(read('web/public/' + page), /<form|efectuarPagamentSif/);
}
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for (const p of ['respostaKoPagamentRegal.php', 'pagina_efectuar_pagament_regal_sif.php', 'js1619773569/pay-browser-privacy.js']) {
  const sha = require('node:crypto').createHash('sha256').update(read('sif/private/checkout-release/' + p)).digest('hex');
  assert.equal(manifest.files.find(f => f.path === p).sha256, sha, p);
}
assert.match(read('web/public/js1619773569/pay-browser-privacy.js'), /\(\?:Ok\|Ko\)PagamentRegal/);
assert.match(read('sif/src/Http/PayBrowserPrivacy.php'), /header\('Location: \/' \. \$route\['file'\]/);
