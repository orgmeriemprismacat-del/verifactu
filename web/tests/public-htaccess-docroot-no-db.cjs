'use strict';
/**
 * Source-only contract for WEB-DEV htdocs/public/.htaccess.
 * Does NOT simulate Apache, imply a valid vhost, or authorize FTP/cutover.
 */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const old=fs.readFileSync(path.join(root,'.htaccess'),'utf8');
const publicRules=fs.readFileSync(path.join(root,'public','.htaccess'),'utf8');
let checks=0;
function check(test, message){assert.ok(test,message);checks++;}
function has(line){return publicRules.includes(line);}
function route(line) {
  check(old.includes(line), 'Legacy source did not contain '+line);
  check(publicRules.includes(line), 'Approved new rules lost '+line);
}
for (const line of [
  'RewriteEngine on',
  'Options +FollowSymLinks -Indexes -MultiViews',
  'RewriteCond %{HTTP_HOST} ^web-dev\\.prisma\\.cat$ [NC]',
  'RewriteCond %{HTTP_HOST} ^web-pre\\.prisma\\.cat$ [NC]',
  'https://pay-dev.prisma.cat%1',
  'https://pay-pre.prisma.cat%1',
  'https://pay.prisma.cat%1',
  'Header always set Cache-Control "private, no-store, max-age=0" env=PRISMA_PAY_REDIRECT',
  'Header always set X-Robots-Tag "noindex, nofollow, noarchive" env=PRISMA_PAY_REDIRECT',
  'RewriteRule ^confirmacio/(.+) /pagina_confirmacio_inscripcio_automatic.php [END]',
  'RewriteRule ^pagament/(.+) /pagina_pagament_automatic.php [END]',
  'RewriteRule ^regal/(.+) /pagina_regal.php',
  'RewriteRule ^regal/confirmacio/(.+) /pagina_confirmacio_regal_automatic.php',
  'RewriteRule ^packs/(.+) /pagina_pack.php',
  'RewriteRule ^tallers/(.+) /pagina_taller.php',
  'RewriteRule ^descompte-curs-grup/(.+) /pagina_descompte_grup.php',
]) route(line);

check((publicRules.match(/^ErrorDocument 404 /gim)||[]).length===1,
  'Public rules must have exactly one 404 handler');
check(has('ErrorDocument 404 /pagina.php'),
  'Retain the last effective legacy 404 handler');
check(!has('ErrorDocument 404 /errors/404.html'),
  'Do not silently change the active error renderer');
check(!has('Order Allow,Deny'), 'Remove Apache 2.2 access directives');
check(!has('Allow from all'), 'Remove Apache 2.2 allow directives');
check(!has('Deny from 91.192.110.79'), 'Remove Apache 2.2 deny directives');
check(has('Require all granted') && has('Require not ip 91.192.110.79'),
  'Keep the legacy IP deny in Apache 2.4 form');
check(has('RewriteRule ^(?:app|inc|vendor|templates|checkout-support|scripts|tools|config|private|database|tests|public)(?:/|$) - [R=404,END,NC]'),
  'Public vhost must deny any misplaced runtime-private sibling');
check(has('RewriteRule ^regal/dompdf(?:/|$) - [R=404,END,NC]'),
  'Never expose Dompdf at its old browser path');
check(has('RewriteRule ^_web-entrypoint\\.php$ - [R=404,END,NC]'),
  'Reject the shared adapter source as a direct URL');
check(has('RewriteRule (^|/)(?:\\.|private(?:/|$)|config(?:/|$)|database(?:/|$)|tests(?:/|$)) - [R=404,END,NC]'),
  'Dotfiles and privacy barriers must be preserved');
check(has('RewriteRule ^\\.well-known/acme-challenge/[A-Za-z0-9_-]+$ - [END]'),
  'ACME challenge behavior must remain available');

check(has('RewriteRule ^app/reglets-cuisenaire/?$ /pagina.php [END]')
  && has('RewriteCond %{REQUEST_URI} !^/app/reglets-cuisenaire/?$ [NC]')
  && publicRules.indexOf('RewriteRule ^app/reglets-cuisenaire/?$') > publicRules.indexOf('RewriteCond %{HTTPS} !=on'),
  'Exact historical app content URL must preserve HTTPS before its public rewrite');
check(has('RewriteCond %{ENV:REDIRECT_STATUS} ^$')
  && has(String.raw`RewriteRule ^pagina_descompte_grup\.php(?:/|$) - [R=404,END,NC]`),
  'GRUP initial normalized request must deny encoded names and PATH_INFO');

check(has(String.raw`RewriteRule ^(?:realitzaPagamentAutomatic|realitzaPagamentRegalAutomatic)\.php(?:/|$) - [R=503,END,NC]`)
  && publicRules.indexOf('V1 callbacks') < publicRules.indexOf('# BEGIN PAY migration'),
  'Retired mutating DEV callbacks must be blocked before redirects');

check(has('RewriteRule ^ajax/(?:carnets|resguards)(?:/|$) - [R=403,END,NC]'),
  'Discount/enrollment evidence must never be a direct download');

check(has(String.raw`RewriteRule ^ajax/consultar_estat_pagament_(?:curs|grup|pack|receptor)\.php(?:/|$) - [R=404,END,NC]`),
  'PAY-only course/group/pack/recipient status must never be served from WEB public');
check(has(String.raw`RewriteRule ^respostaPagament(?:Pack|Receptor)\.php(?:/|$) - [R=404,END,NC]`),
  'PAY-only pack/recipient return handlers must never be served from WEB public');
check(has(String.raw`RewriteRule ^js1619773569/pay-(?:course|group|pack|recipient)-return\.js(?:/|$) - [R=404,END,NC]`),
  'PAY-only return JavaScript must never be served from WEB public');
check(has(String.raw`RewriteRule ^mailing(?:$|/(?!subscripcio\.php$)) - [R=404,END,NC]`),
  'Only the exact reviewed newsletter confirmation may be served under mailing');
check(has('RewriteRule ^sitemap-generator(?:/|%2f|$) - [R=404,END,NC]'),
  'Imported sitemap generators must never execute over HTTP');
check(has(String.raw`RewriteRule ^fonts(?:/|%2f).*\.(?:php[0-9]*|php-s|phtml?|pht|phar|phps|inc)(?:[./]|%2f|$) - [R=404,END,NC]`),
  'Font PHP metadata and executable aliases must never be served');
check(publicRules.indexOf('RewriteRule ^sitemap-generator(?:/|%2f|$)') < publicRules.indexOf('RewriteCond %{HTTPS} !=on')
  && publicRules.indexOf('RewriteRule ^fonts(?:/|%2f).*') < publicRules.indexOf('RewriteCond %{HTTPS} !=on'),
  'Program denial must precede HTTPS and canonical-host redirects');


check(!fs.existsSync(path.join(root,'public','vendor')),
  'No vendor tree should be checked into web/public');
check(!fs.existsSync(path.join(root,'public','inc')),
  'No private inc tree should be checked into web/public');
check(!fs.existsSync(path.join(root,'public','app')),
  'No private app tree should be checked into web/public');

console.log('WEB public .htaccess static policy checks: '+checks+
  ' PASS; no Apache runtime or FTP approval.');
