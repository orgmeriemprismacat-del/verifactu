# Reconciliació tècnica PAY — PR #666 + #678

Data: 2026-10-12. **Candidata de revisió; NO-GO d'integració final i de desplegament.**

## Criteri vigent

La decisió canònica és DEC-PAY-PRIVACY-2026-10-12-01: mètriques funcionals
internes sense identificadors personals, fiscals o transaccionals i sense
GTM/gtag/GA4/Ads, píxels, analytics de tercers, kits o CDN executables a PAY.
La WEB pública continua amb consentiment independent.

## Reconciliació de les PRs

- **#666:** es porten els deltes canònics de les 18 plantilles PAY,
  recursos locals fixats, AJAX amb cookie, selector `view`, POST/303, CSP,
  auditoria d'scripts, tests i evidències històriques.
- **#678:** s'incorpora el criteri de denegació de tracking a PAY i la CSP.
  No es copien guards que deixin loaders de marketing dins les plantilles
  PAY: se n'eliminen íntegrament els carregadors. Les plantilles exclusives de
  WEB romanen amb el contracte de WEB. No s'importen les excepcions temporals
  de CDN ni el Kit remot de Font Awesome.
- **Main vigent:** es preserven els fluxos nous de checkout de curs
  `SifRedsysCourseIntentClient`, `CourseCheckoutPostGuard`, el callback,
  `DS_ORDER` i els flags. Només s'han reemplaçat el head transaccional i
  els resources remots del tail en aquest fitxer.
- La release gran de `main` no s'ha reemplaçat amb el manifest antic #666.
  Els `sifFiles`, `webFiles`, `webRuntimeFiles` existents es mantenen;
  les noves dependències PAY s'incorporen, inclòs el fitxer
  `inc/PayBrowserAccess.php` al manifest JSON de dependències.
- El workflow actual de `main` manté les proves de release i seguretat
  i afegeix contractes PAY, invariant de cutover i la fixture Chromium.

## Bloquejos de seguretat

1. La cookie HttpOnly/Secure/SameSite=Strict és només transport. No substitueix
   `exp`, signatura, validació de negoci, control de replays o revocació.
   La migració `gp2`, TTL, compatibilitat/cutoff legacy i productors d'enllaços
   de #271 encara són pendents.
2. El primer GET legacy amb bearer a URL pot quedar als logs/proxy abans del
   303; cal política de redacció i nous enllaços fragment/POST.
3. No hi ha cap HAR verificat de navegador real en hosting DEV/PRE, ni comprovació
   de Chrome+Firefox+mòbil, CSP efectiva, SVG/AJAX/modal, Referrer, cookies,
   sessió caducada, dues pestanyes, ni E2E Redsys/SIF/BD real.
4. `unsafe-inline` queda per compatibilitat legacy: no és garantia XSS.
5. El manifest/overlay i els tests de build s'han de tornar a executar
   des de la release actual, amb proves reals de navegador i PHP/Node.

## Criteris de sortida

Executar PHP/Node/Playwright i proves Apache en DEV i PRE, capturar traces de
xarxa redaccionades amb consentiment acceptat i denegat; comprovar que PAY
només crida orígens propis i Redsys, cookies segures i selector, 303, URLs netes,
cap bearer a Referer ni access logs, token caducat/alterat, callbacks tardans,
PACK/GRUP/REGAL/curs/taller, no duplicació de cobrament ni de factura.
No fer merge ni activació fins evidència verificable.

**Estat:** política reconciliada, implementació candidata; no navegació real
confirmada ni desplegament. No confondre tests preparats amb PASS.

## Hardening posterior a la revisió — 3 consumidors legacy

L'auditoria de la candidata ha detectat que els AJAX de confirmació de
bescanvi, confirmació taller i pagament PACK/GRUP feien
`openssl_decrypt()` abans de comprovar la HMAC. Es reutilitza el helper
canònic `LegacyPaymentToken::decode` (base64 estricte, llargada, HMAC del
ciphertext abans de desxifrar i ID positiu) i es retorna un error genèric
sense informació criptogràfica. Test sintètic PHP:
`php web/tests/pay_legacy_token_consumers_test.php`.

**Límit de seguretat encara obert:** el format AES-CBC legacy només autentica
el ciphertext, **no l'IV**, i no incorpora caducitat ni revocació; no es
pot acreditar integritat completa ni TTL sense migrar els productors i
consumidors a `gp2` o un format autenticat equivalent. Cap GO de seguretat
només amb aquest hardening. No s'ha executat PHP/Node ni navegador en aquesta
revisió de codi via connector; el workflow és l'ordre de prova, no evidència.

## Sortida HTML del bescanvi

En el mateix consumer `mostrar_confirmacio_bescanvia.php` s'escapen amb
`htmlspecialchars(ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` el codi de regal i
l'adreça de correu recuperats de BD abans d'interpolar-los a la resposta HTML.
No es modifica la cerca per ID ni el destinatari de la factura.

## Preflight ampliat després de sincronitzar #700 amb main

`PayCheckoutRemoteScriptAudit::inspect()` continua comprovant els
`<script src>` de les 18 plantilles PAY. A més, la candidata detecta
etiquetes literals `<link rel="stylesheet" href="https://...">` de
tercers i marcadors `gtag(`, `dataLayer` i dominis d'analítica/CDN
inclosos directament al fitxer PHP. S'afegeixen regressions unitàries per
a una font remota i per a tracking inline; l'auditoria no pretén cobrir
recursos creats dinàmicament ni substitueix un HAR real.

La prova PHP sintètica de tokens documenta explícitament la manca
d'autenticació de l'IV del format legacy. Aquest test no és un GO.


## Estat contrastat després de la integració — 12/10/2026

#700 consta **MERGED** al commit `091c5750982862c9699f5a4df77d932e7b1c302a`, present en la fotografia main `90d562577df65b283eaba74b1995cb19bdfba7ae`. Les expressions anteriors de «candidata», «no main» o «no fer merge» descriuen el tall històric de preparació; no són l'estat actual de la PR integrada.

Fonts #666/#678 tancades administrativament amb 174 rutes preservades; revisió de deltes i verificació d'entorn pendents a #726. Font d'icones #612 arxivada amb 50 rutes i pendents a #727; no restaurar Kit remot a PAY. **#271 continua oberta**, gp2/IV+payload/TTL/productors/cutoff/reemissió sense promoció completa. [Auditoria i manifest](../04-auditories/2026-10-12-pr-antigues-vuitena-passada.md).

La integració no acredita HAR de navegador, CSP efectiva al hosting, E2E Redsys/MySQL, propietats criptogràfiques legacy ni desplegament. No s'han reexecutat tests funcionals en aquesta auditoria ni s'activen flags. Conservar els límits de les evidències històriques; no convertir-los en PASS del main actual.
