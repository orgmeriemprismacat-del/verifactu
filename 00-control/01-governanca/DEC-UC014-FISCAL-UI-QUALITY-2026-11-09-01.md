# DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01 — Correcció d'11 defectes de la confirmació fiscal PAY

**Data:** 2026-11-09  
**Estat de la decisió d'IU:** ACORDADA per la responsable a partir de les captures de PAY-DEV i les onze incidències comunicades.  
**Estat fiscal escola/pagador:** continua PENDENT VALIDACIÓ FISCAL i PENDENT DE DECISIÓ (#1629) en la semàntica `declared_payer`.  
**Abast:** aspecte i validacions informatives del checkout CURS UC-014, `/confirmarFacturacioAuto/` i formulari acadèmic anterior. Preserva `CourseCheckoutPostGuard`, `CourseBillingConfirmation::review/confirmReviewed`, la sessió i SIF/Redsys.

## Defectes observats i resolució

1. **Capçalera compartida:** es reutilitzen els fragments existents `/ajax/mostrar_header_2.php` i `mostrar_footer_2.php`; no es duplica el seu HTML. Les icones es dibuixen a partir dels CSS Font Awesome del WEB, que carreguen fonts des de `cdnjs.cloudflare.com` i `use.fontawesome.com`. Les capçaleres CSP simultànies de PHP, router i `.htaccess` han d'autoritzar **únicament font-src** en aquests dominis (sense afegir script-src/connect-src/form-action externs). El fitxer JS local `fontawesome-free-7.3.1.min.js` és buit i no resol per si sol els glifs.
2. **Nom alumne d'una sola lletra:** la regla de mínim 2 caràcters que aplica el PHP s'exposa en les dues versions del formulari CURS amb `minlength=2`, i en els JavaScripts actuals de pagament/confirmació amb alerta al camp abans del POST. La verificació fiscal de servidor no es relaxa.
3. **Etapes:** substituir «Inscripció» per «Dades de l'alumne» (pas completat, no enllaç de pagament), més botó de retorn només quan hi ha historial de navegador; retorna a la pàgina anterior sense reconstruir tokens secrets o URLs.
4. **Capçalera duplicada:** retirar «PrisMa · Compra segura».
5. **Tipografia i colors:** títol principal fosc `var(--text-dark-gray)`, sense fals blau corporatiu; botons recuperen la classe/hover `.boto-blau` de l'estil compartit.
6. **Espais:** separar adequadament el títol, la línia decorativa original i el text introductori.
7. **Formulari:** controls `.form-control` amb variables CSS i estils de focus PrisMa, agrupats a l'editor; missatges associats al camp i a resposta 422.
8. **Consulta inicial real:** les dades fiscals inicialment apareixen en un `dl` de lectura; el botó «Modificar dades fiscals», amb icona accessible, queda **a la dreta del títol «Dades de facturació»** amb l'estil blau corporatiu `.boto-blau` (apilat sota el títol en mòbil). **SUPERADA PER aquest ajust** la ubicació inicial després de les dades. L'editor és una millora progressiva JavaScript; sense JS el formulari natiu continua visible i la validació del servidor és obligatòria.
9. **Identificació fiscal:** es manté dins de facturació, en detalls addicionals oberts quan hi ha identificació estrangera; la pantalla final continua separant matrícula/alumne, destinatari fiscal i pagament.
10. **Botó «Revisar i continuar»:** una sola línia en desktop, amplada flexible i adaptació a mòbil; no reescriure el hover corporatiu.
11. **Dades preemplenades incompletes:** si l'adreça té menys de 3 caràcters o manca província en domicili ES, avisar **abans** de fer POST; focus a la dada quan cal editar i després d'un 422, sense suprimir `CourseBillingConfirmation::normalize()` ni inventar domicilis.

## Controls

- El servidor és l'única font autoritzativa per dades fiscals, matrícules, imports i sessions. La validació JavaScript és exclusivament per evitar una mala experiència, mai per autoritzar un pagament.
- Cap URL nova amb HMAC, NIF, cookie, nonce, informació fiscal o dades de targeta. `history.back()` és una comoditat, no una ruta signada ni una promesa de reentrada; el pas anterior es torna a validar.
- Els dos formularis `POST`, l'avís legal rectificatives, acceptació UC019, anti-bypass, `Origin:null` amb Fetch Metadata, HMAC/CSRF, instantània SIF i idempotència no es modifiquen.
- `sif/public/.htaccess` i `sif/src/Http/PayBrowserPrivacy.php` tenen impacte global de recursos de tipus **font**, sense autoritzar HTML/JS extern ni operacions; cal desplegar-los conjuntament amb el checkout, després de comparar l'entorn.
- Manté `web/` com a codi canònic i `sif/private/checkout-release/` com a mirall versionat. Els fitxers d'entorns poden tenir variants anteriors diferents i no s'han de sobreescriure en bloc.

## Evidències, estats i pendents

- **DOCUMENTAT:** aquest fitxer i registre canònic.
- **IMPLEMENTAT:** PR de correcció d'UX en branca.
- **PROVAT:** només comprovacions estàtiques i sintaxi JS aïllada fins a disposar d'un entorn que executi Node/PHP; cap declaració d'E2E.
- **VERIFICAT PAY-DEV:** pendent prova real en desktop, mòbil, 422/invalid, FontAwesome i navegació d'anada/tornada.
- **DESPLEGAT:** no; git pull i merge no fan FTP.
- Requereix GO separat per l'emissió, Redsys/AEAT, destinatari escola i traça pagador (#1629).

**Traça:** DEC-UC014-REVIEW-2026-11-09-01, DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01, UC-014, issue #1629.

## Ajust de presentació del document acadèmic (09/11/2026) — SUPERAT POSTERIORMENT

La responsable aprova el redisseny del missatge d'UC-087 a la pantalla de facturació CURS: en lloc de la banda blava, una targeta informativa neutra amb icona de document, tipus i país (per a ES es presenta «Espanya»), nota de validació **només del format** i distinció visual del possible tercer destinatari de factura. El text adjacent explica únicament que el titular de la targeta no té per què ser l'alumne, per evitar redundàncies. CSS encapsulat i adaptable a mòbil; sense dades noves, autenticació documental, mutacions fiscals ni alteracions de POST.

Es manté la paritat de `web/public/pagina_confirmar_facturacio_automatic.php` i `sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php`. Estat: implementació al codi, comprovació estàtica; validació visual PAY-DEV i desplegament pendents.


## Reubicació del botó de retorn al peu del formulari (09/11/2026)

**Aprovació expressa d'IU:** a la pantalla inicial `/confirmarFacturacioAuto/`, «← Tornar a la pàgina anterior» deixa la posició superior i es col·loca a l'esquerra de «Continuar amb el pagament», dins la fila d'accions al final del formulari; en pantalles estretes es poden apilar. El botó de retorn és `type="button"`, només apareix quan hi ha historial del navegador i no modifica cap dada, sessió, token ni POST. No canvia la pantalla REVIEW ni les comprovacions fiscals i de pagament.

**Traçabilitat:** plantilla canònica `web/public/pagina_confirmar_facturacio_automatic.php`, mirall privat `sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php` i assercions estàtiques `sif/tests/run-uc014-billing-student-document-ux-static.cjs`.

**Estats:** DOCUMENTAT i IMPLEMENTAT en codi; prova estàtica incorporada (execució pendent), verificació visual PAY-DEV / mòbil i desplegament encara pendents.

## Refinament del botó «Modificar dades fiscals» (09/11/2026)

**Aprovació d'IU comunicada per la responsable:** el botó secundari de contorn no segueix l'estil habitual del web. A la consulta inicial de `/confirmarFacturacioAuto/`, s'integra a la mateixa capçalera del requadre «Dades de facturació», alineat a la dreta, amb la classe corporativa `.boto-blau`. En mòbil queda sota el títol i ocupa l'amplada disponible. **SUPERADA** la ubicació anterior fora del requadre, després del llistat fiscal.

La mateixa acció JavaScript `billing-edit-toggle` segueix desplegant l'editor sense POST; en cas de validació 422 l'editor es mostra directament i sense JavaScript continua disponible el formulari natiu. No es modifiquen destinatari, imports, facturació, sessions, proteccions o l'acció final. S'actualitzen amb paritat la plantilla WEB i el mirall PAY, i el contracte estàtic `web/tests/uc014_fiscal_ui_ux_contract_test.cjs`.

**Estat:** DOCUMENTAT i IMPLEMENTAT en branca; validació estàtica del contingut i estructura preparada, proves de navegador/PAY-DEV, mòbil i desplegament encara pendents.

## Aclariment posterior: retirada de la targeta de document acadèmic (09/11/2026)

**ACORDADA expressament per la responsable**, després de revisar la nova pantalla CURS i demanar-ne una valoració experta: retirar completament de `/confirmarFacturacioAuto/` la targeta «Document de matrícula» (tipus i país emissor, comprovació de format i nota repetida) i el paràgraf redundant de matrícula/titular bancari. **SUPERADA** la decisió de mostrar aquesta targeta neutra, detallada a l'apartat anterior d'aquest mateix document; no la validació de dades UC-087.

A la vista inicial «Dades de facturació» es mostra una sola explicació breu: «La factura pot anar a nom de l'alumne o d'una altra persona o entitat, segons qui sigui el destinatari real del servei. No cal que coincideixi amb el titular de la targeta.». L'explicació apareix dins de la consulta fiscal amb JavaScript i a l'editor natiu sense JavaScript; els dos elements són mútuament excloents a la vista de consulta. La revisió final continua mostrant les dades de matrícula, destinatari de factura i import segons `DEC-UC014-REVIEW-2026-11-09-01`.

**Sense canvi funcional:** es conserva la lectura de `TIPUS_DOCUMENT` i `PAIS_EMISSOR_DOCUMENT`, `Uc087StudentDocument::fromRequest()`, la classificació fiscal suggerida editable, la protecció de matrícula/checkout (HMAC/CSRF, tokens), les sessions i el procés SIF/Redsys. Cap canvi de BD, permisos, consentiment o data fiscal. La determinació de tercer destinatari contractant continua **PENDENT VALIDACIÓ FISCAL** i no s'infereix del pagador.

**Traçabilitat:** `web/public/pagina_confirmar_facturacio_automatic.php` i mirall idèntic `sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php`; regressions estàtiques `web/tests/uc014_fiscal_ui_ux_contract_test.cjs` i `sif/tests/run-uc014-billing-student-document-ux-static.cjs`. DOCUMENTAT i IMPLEMENTAT al codi; verificació real de PAY-DEV, navegador/FTP i desplegament pendents.

## Refinament visual del resum fiscal i del botó d'edició (09/11/2026)

**Preferència expressada per la responsable després de revisar PAY-DEV:** el botó blau «Modificar dades fiscals» destaca més del que correspon a una acció secundària i la vora grisa del resum fiscal introdueix un segon marc visual. Ajust aplicat només a la presentació de consulta: es manté el botó a la dreta del títol i el text intacte; es passa a 40 px d'alçada mínima en escriptori, amb cos .86rem, menys padding (8 × 12 px) i icona de 16 px. En mòbil el botó segueix a amplada completa i conserva un objectiu tàctil mínim de 44 px. El resum interior no afegeix marc, radi ni fons gris (`border:0; background:transparent; padding:0`), perquè ja està dins la targeta general del checkout.

**No es modifica:** la plantilla final REVIEW, validacions de l'alumne UC-087, revisió fiscal, editor sense JS, CSRF/HMAC, sessions, snapshots, imports, Redsys ni SIF. L'avís de dades fiscals incompletes i la distinció de destinatari real del servei continuen visibles. 

**Traçabilitat:** plantilla `web/public/pagina_confirmar_facturacio_automatic.php` i mirall `sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php`; assercions de `web/tests/uc014_fiscal_ui_ux_contract_test.cjs`. Estat: implementació i revisió estàtica de codi; sense prova real de PAY-DEV ni desplegament FTP acreditat.
