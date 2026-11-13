# UC-015/UC-016/UC-088 — Auditoria predesplegament de PAY PACK/GRUP

**Data:** 13/11/2026 · **Objectiu:** revisar la PR #1736 abans de qualsevol deploy de PAY-DEV, WEB-DEV o activació de Redsys. **No és un certificat GO.**

## Troballes comprovades al codi i corregides a la branca #1736

1. **F-01 · Signatura després de començar l'HTML:** el pagament agrupat deixava executar requereix PHP, comprovació d'import i signatura Redsys *després* de tancar el primer bloc PHP i començar a servir `<!doctype html>`. Una excepció podia acabar en una resposta parcial i amb intenció SIF PENDING creada. Corregit: preflight 3DES/HMAC amb `RecipientScopedGateway::assertCryptoReady` abans de la reserva SIF; import, callback, ordre, context de retorn i paràmetres/signatura bancària completats i validats abans de qualsevol HTML. No s'inicia un segon DS_ORDER per solucionar el fallament.
2. **F-02 · PACK retorn desactivat després d'intent:** `PayPackReturnContext::remember` exigeix `SIF_REDSYS_PACK_RETURN_READ_ENABLED=1`. Comprovar-ho només després de crear la intenció podia deixar un PENDING sense consulta de retorn. Corregit: barrera prèvia a `SifPaymentIntentClient::create`.
3. **F-03 · Confirmació PACK per inscripció ID, no IDPAG:** el hash V2 de `enviarInscripcioPack.php` signa `inscripcions.ID`, però AJAX el passava a `PagamentGrupAutomatic`, que espera `IDPAG`. Integrada selectivament de #1637 la comprovació d'una sola `keyEncriptar` activa, token V2 amb MAC/TTL, SELECT preparada d'una inscripció PACK activa i resolució al seu `IDPAG`. Eliminat fallback antic per excepció 2409 i tipus de consulta double.
4. **F-04 · Enllaç GRUP amb fragment:** `DescompteGrup.php` posava `#HASH` en l'URL de pagament, mentre que PAY necessita `/pagaments/HASH`. Corregit el correu productor preservant gp2/V1 i l'enllaç de confirmació acadèmica separat. Les URL de pagament generades *abans* de la correcció poden conservar el format anterior: NO reenviar ni crear alta sense confirmar l'estat existent.
5. **F-05 · Formulari GRUP ofert amb SIF OFF:** el renderitzador mostrava targeta encara que el POST preflight la rebutgés amb HTTP 503. Corregit fail-closed quan GRUP cutover i pagament per receptor estan ambdós desactivats.
6. **F-06 · Error AJAX invisibilitzat:** el resum PACK podia quedar buit quan l'endpoint retornava 400/409/503. Afegida resposta d'error visible sense reintents de matrícula, i cache bust del JS.
7. **F-07 · Retorn GRUP amb groupview rebutjat per l'encaminador:** el router PAY descartava `groupview` com a paràmetre no autoritzat, impedint consultar el rebut. Permès exactament un selector de retorn GRUP opac de 32 hex, excloent `view` de CURS i fent 303 de neteja del POST Redsys.
8. **F-08 · Titularitat bancària no acreditada:** a PACK/GRUP es mostrava «Nom i cognoms del titular de la targeta» com si el formulari verifiqués la titularitat bancària. Actualitzada l'etiqueta a «Nom i cognoms o raó social del pagador declarat» sense canviar el camp, la validació o les dades fiscals.
9. **F-09 · CMS en transaccions:** eliminades consultes `buscarMetaTags.php` de les dues pàgines d'accés amb token i del pas postintent de PACK/GRUP. Els títols són estàtics amb noindex; es preserven header/footer alternatius PrisMa si les peticions AJAX de layout fallen.

## Evidències realment executades sense hosting

- **24/24** assercions de frontera econòmica PHP (inspecció de fonts GitHub de la branca): preflight de crypto i de retorn abans d'intent, signatura abans d'HTML, cookie/HMAC IDPAG, enllaç GRUP, modalitat disabled i quatre paritats de mirall.
- **34/34** assercions de font de les cinc pàgines d'entrada/facturació: robots, absència de CMS, layout PrisMa, CSRF/nonce i unió WEB/PAY.
- **48/48** simulacions de JS en V8 amb una consulta SIF simulada: per PACK i GRUP, estats CONFIRMED/REVIEW/REJECTED/CANCELLED, només GET, missatge prudent i nota PDF separada.
- **20/20** simulacions de JS en V8 dels estats PENDING/PROCESSING de PACK/GRUP: una consulta inicial, missatge amable, programació de reconsulta als 3s i cap PDF certificat.
- **4/4** scripts JavaScript de retorn, confirmació PACK i contracte V8 compilats sense error sintàctic a partir dels bytes GitHub (validació de gramàtica JS; no és Node CLI ni navegador).
- **17/17** miralls WEB canònics ↔ `sif/private/checkout-release` amb **mateix Git blob SHA** de GitHub (per totes les parelles modificades per la PR després de les correccions).

**Advertiment sobre abast:** les assercions de fonts i els mocks JS no executen PHP/SQL ni garanteixen que els fitxers al hosting coincideixin. Les 53 assercions anteriors també eren estàtiques, no un E2E. La revisió HTTP de `https://pay-dev.prisma.cat/packs/confirmacio/` sense token no ha estat accessible amb l'eina de consulta externa.

## Comprovació del manifest i matís de paritat

- **17/17** fitxers WEB modificats presents al paquet PAY: 16 a les llistes `webFiles`/`webRuntimeFiles` i `pay-group-return.js` incorporat **expressament i només al checkout privat PAY** per `groupReturnFiles` al builder. No afegir aquest script al desplegament públic WEB: l'absència a la llista general és una barrera de privadesa intencionada.
- `sif/src/Http/PayBrowserPrivacy.php` està declarat al manifest de runtime SIF.
- **Paritat funcional no idèntica a CURS:** CURS té la revisió fiscal EDIT → REVIEW → CONFIRMED. PACK/GRUP conserven el seu formulari i la confirmació fiscal amb nonce propis, i UC-088 la selecció per receptor. Això és un flux segur diferent, no s'ha transformat silenciosament en el flux de sessió de CURS. Si la paritat exacta d'interacció és exigida, requereix una implementació funcional addicional amb proves específiques.

## Reauditoria addicional (13/11, vespre) — F10 i F11

10. **F-10 · Credencials Redsys del canal equivocat:** els dos transports SIF (`pagina_efectuar_pagament_grup_automatic.php` i `pagina_pagament_receptor.php`) recuperaven `REDSYS_MERCHANT_CODE` i `REDSYS_TERMINAL` antics, amb un terminal implícit `1`. CURS ja llegeix `SIF_REDSYS_MERCHANT_CODE` i `SIF_REDSYS_TERMINAL`. Ara PACK, GRUP i pagament per receptor utilitzen exclusivament les credencials `SIF_REDSYS_*` del PAY, mantenint la clau criptogràfica SIF. Sense configuració vàlida, la resposta és fail-closed abans de crear una intenció; no hi ha fallback de terminal.
11. **F-11 · Callback massa permissiu per receptor:** el transport UC088 validava només que el callback fos una URL del domini PAY i podia fer servir un valor implícit. Ara exigeix `SIF_REDSYS_CALLBACK_URL` configurat i `PrismaPayUrls::assertSignedRedsysCallbackUrl($callback)`: URL HTTPS del mateix entorn i ruta exacta `/api/redsys/callback.php`. És coherent amb el guard de CURS/PACK/GRUP.
12. **F-12 · Dependència privada sense obligació explícita:** l'enduriment de preflight de `RecipientScopedGateway` es carregava via require però no apareixia a `pay-web-dependencies.json`. Ara es declara com a dependència obligatòria i es comprova la seva presència a `webRuntimeFiles`. La generació del paquet ha de fallar si aquest PHP és absent.
13. **F-13 · Main havia avançat amb canvis SMTP de GRUP:** la branca de paritat s'ha conciliat amb el `main` actual, conservant tots els canvis de `web/app/DescompteGrup.php` en el lector SMTP/params i aplicant-hi només la correcció funcional de `/pagaments/HASH`; s'ha sincronitzat el mirall privat PAY per aquest fitxer. El `main` nou també conserva canvis d'AEAT/SMTP/intranet, sense ser substituït per una còpia antiga.

### Evidències concretes de la nova passada
- 17 miralls WEB/PAY modificats amb exactament els mateixos blobs Git (passada posterior a F10–F13).
- 35/35 assercions de font fetes contra la branca GitHub ja reconciliada: credencials SIF, absència de fallback legacy, callback exacte, preflight anterior a intenció, signatura anterior a HTML, dependència declarada i paritat WEB/PAY.
- Test de contracte `sif/tests/run-uc015-uc016-checkout-parity-static.cjs` ampliat amb asserts de configuració Redsys i manifest; gramàtica JS comprovada, però **no executat amb Node natiu des del repositori complet**.
- Estat de PR després de reconciliar: 0 commits behind de `main`, mergeable, **DRAFT i no fusionada**. No s'ha executat cap job de GitHub Actions per validar aquesta actualització.

**Risc residual conegut:** cap revisió purament estàtica pot descartar errors de sintaxi PHP o fallades de MySQL/SMTP/session/PAY-DEV. Tampoc acredita que els valors reals de `SIF_REDSYS_*`, el certificat/callback, `SIF_PAY_WEB_ROOT` o el release privat a Comvive estiguin correctament configurats. **NO-GO fins al lint PHP, builder estricte i E2E Redsys/SIF en entorn de proves amb evidència.**

## Pendents abans de desplegar (NO-GO)

| Control pendent | Condició d'acceptació |
| --- | --- |
| Sintaxi PHP 8.4 de tot el delta + dependències | Executar `php -l` sobre cada PHP modificat al checkout complet; 0 parse errors. No acreditat en aquesta revisió |
| Script Node de la PR | Executar `node sif/tests/run-uc015-uc016-checkout-parity-static.cjs` en còpia completa; PASS real. La revisió V8 de fonts és diferent |
| Generador de release PAY | Executar `node sif/scripts/build-pay-dev-overlay.cjs <destí nou> --web-public-layout` segons procediment aprovat; manifests/paths/sha correctes, sense omissions/fitxers privats en public |
| Integritat Main actual | Reconciliar la branca amb `main` abans de fusionar o construir paquet. No perdre cap fitxer de main ni les fonts canòniques de WEB |
| PAY-DEV HTTP/FTP | Contrastar `SIF_PAY_WEB_ROOT` i fitxers físics del release; GET PACK existent i pagament GRUP, sense 500/503 ni missatges tècnics |
| WEB_DB/UC015 | Consultar BD real sense DML: una inscripció PACK activa → IDPAG correcte → resum de tots els participants, cap duplicat |
| Confirmació fiscal | Errors 400/409/422, HMAC/CSRF, pagador declarat, destinatari fiscal, eventual mode multireceptor, enllaç caducat, reintents |
| Redsys TEST / pagament | Un intent i DS_ORDER, signatura correcta, callbacks verificats, CHARGE i assignacions idempotents, sense segon pagament a doble clic |
| Retorn PAY/SIF | Redsys OK i KO, cookies read-only, retorn groupview/view, PENDING→CONFIRMED o REVIEW, consulta només de l'intent exacte |
| Efectes postpagament | Registre fiscal i factura que pertoquin, AEAT/PDF/QR, outbox de mails separats; sense anunciar enviament real per un status de navegador |

**No modificar** `SIF_ENV`, secrets, BD, flags, cua AEAT, Redis/cron o credencials Redsys per provar el codi; cap FTP fet per aquesta revisió. Ni l'error de PAY original ni la resolució en hosting s'han corroborat amb un HTTP d'aquest commit. Per tant **no es pot afirmar que «tot funciona»**; sí que es poden enumerar les correccions de codi, evidències i prerequisits que queden per acreditar.
