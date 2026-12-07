# UC-118 · Confirmació acadèmica GRUP amb hash al path

Data: 2026-11-16. Canvi de codi en branca; no certifica el desplegament DEV/PRE/PROD ni proves HTTP/MySQL.

## Problema i solució
- Abans, el navegador feia un POST amb el bearer CBC V1 i acabava a `/descompte-curs-grup/confirmacio/?view=<selector>`, una pàgina acadèmica mínima aliena al disseny habitual.
- Les noves inscripcions generen un bearer acadèmic `gc2.<64 caràcters hexadecimals>`, amb HMAC-SHA256 derivat de la clau existent, separació de domini i nonce de 32 bytes preparat **abans** de reservar IDPAG.
- El POST de confirmació fa un 303 a `/descompte-curs-grup/confirmacio/gc2.HASH`. En aquest GET es crea una cookie `HttpOnly; Secure; SameSite=Strict` amb path restringit al lector AJAX; la pàgina només exposa un selector efímer al DOM, no el bearer.
- La confirmació es pot tornar a obrir des del path original amb el mateix hash. El selector intern `?view=...` només apareix a l'AJAX, no a l'adreça visible.
- La pàgina recupera capçalera, logotip, full d'estil de confirmació i peu de PrisMa, amb contingut injectat com a `textContent`, mai amb HTML cru.
- Es conserva la ruta antiga `descompte-amic/confirmacio` sense reactivar-la.

## Invariants acadèmics, fiscals i de pagament
- `group_enrollment_attempts.RETURN_TOKEN` és la font de veritat; el lector compara **bytes exactes** i comprova responsable `respGrups`, tots els germans `inscripcions` i estats actius. No desencripta V1 ni concedeix accés per IDPAG sol.
- L'enllaç acadèmic **no** és un rebut de pagament, una factura, ni permet obrir un checkout. Les dades de preus/descomptes i l'enllaç de pagament continuen al correu original del responsable; no s'infereix un estat fiscal.
- La invitació PAY es manté independent: `gp2` quan la política ho activa i CBC V1 com a fallback preexistent. Mai no s'utilitza `gc2` a `/pagaments/`.
- No canvien les transaccions d'alta, la reserva única d'IDPAG, l'idempotència per `REQUEST_KEY`, els reintents, els correus ni les cues SIF/AEAT.
- Els registres antics amb token CBC V1 es poden continuar llegint i els `?view` de sessions en curs continuen sent compatibles. Un reenviament idempotent retorna el token guardat; no se'n genera un de nou.

## Desplegament conjunt (WEB / PAY)
1. Publicar **conjuntament** el codi de `web/app/inc/Uc118GroupConfirmationTokenV2.php`, `web/app/DescompteGrup.php`, `web/app/inc/GroupEnrollmentConfirmation.php`, les dues pàgines, el JavaScript i la versió de l'asset. Evitar publicar primer l'emissor sense el lector i el JavaScript, perquè el checkout acadèmic quedaria interromput.
2. La ruta PAY `descompte-curs-grup/confirmacio` i el lector AJAX ja consten a `sif/config/pay-web-routes.php`; no cal modificar routing.
3. Proves locals recomanades:
   - `php web/tests/uc118_group_confirmation_v2_pure.php`
   - `php -n web/tests/uc087_group_confirmation_read_no_db.php`
   - `node web/tests/uc087_group_confirmation_browser_pure.cjs`
   - `node web/tests/uc118_group_confirmation_hash_contract_test.cjs`
   - `php web/tests/uc118_group_legacy_confirmation_encoder_pure.php`
4. Proves HTTP DEV pendents: alta nova de 3 participants, URL final `/confirmacio/gc2.HASH` sense `?view`, recàrrega, dues pestanyes, comprovació del correu i del pagament amb codi (independents), llegenda acadèmica, CBC/selector antic i negativa de token manipulat. Contrastar una sola fila `group_enrollment_attempts`, un sol IDPAG i cap factura nova en recarregar.

## 17/11/2026 · Regressió corregida: enllaç PAY de GRUP

Una regressió posterior a la decisió **DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01** (ja documentada a `00-control/01-governanca/registre-decisions.md`) havia deixat l'enllaç que `DescompteGrup.php` col·loca al correu com `/pagaments/#TOKEN`. Això no respecta el contracte original de PrisMa ni la ruta directa que ja admet PAY.

La URL emesa des de WEB torna a ser **`https://pay-<entorn>.prisma.cat/pagaments/HASH`** (a DEV: `https://pay-dev.prisma.cat/pagaments/HASH`), sense `#` ni `?view` visibles. El hash és el token d'accés PAY **propi del mateix IDPAG**: CBC V1 quan `SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=0` i `gp2.` quan l'operació de cutover i el TTL estan configurats. Mai no s'hi escriu `gc2.` (confirmació acadèmica). Aquesta modificació **no** canvia els tokens ni la seva vigència, la verificació OTP, l'import, la informació fiscal ni les reserves/retorns Redsys.

Amb V1, el token Base64 pot contenir `+`, `/` i `=`. El router `PayWebRouter` llegeix el sufix sencer; es conserva literalment, **sense codificar les barres com `%2F`**, perquè Apache pot bloquejar `AllowEncodedSlashes`. El gateway PAY copia el bearer a una cookie segura d'abast AJAX i deixa el path complet visible; el JavaScript només consulta la vista opaca.

La plantilla `missatgeTextManeresPagar.php` ja conté el botó «Pagar amb targeta» amb l'URL real a `href`, i el bloc de transferència no es modifica. El canvi de `DescompteGrup.php` resta cobert per les proves de regressió `web/tests/uc118_group_confirmation_hash_contract_test.cjs` i `sif/tests/run-pay-original-hash-routes-no-db.php`. La prova HTTP a PAY-DEV amb V1 (`+`, `/`, `=`), gp2, navegador i correu rebut **continua pendent**. Les URL antigues amb `#` no es poden donar per invalidades: cal verificar-les sense reenviar altes o cobraments.

## Limitacions verificables
Cap prova local de fonts pot substituir la prova real amb MySQL8, navegador, servidor Apache, DEV i transports SMTP. No s'han alterat taules, cues ni dades de prova en aquest canvi.

## 17/11/2026 · Correcció del mirall privat PAY de confirmació

**Incidència diagnosticada:** a `main`, l'emissor i la pàgina canònica de `web/` de la PR #1891 ja entenien `gc2.HASH`, però `sif/private/checkout-release/pagina_confirmacio_inscripcio_grup.php` i el JavaScript privat encara forçaven `?view=` i mostraven l'HTML antic. El lector acadèmic privat només acceptava CBC V1, perquè tampoc no hi havia `inc/Uc118GroupConfirmationTokenV2.php`. La captura de PAY-DEV del 17/11 mostra la pàgina antiga amb tres inscripcions. La causa al repositori és la manca de sincronització de l'artefacte privat; cal contrastar també el desplegament FTP efectiu.

**Correcció sense nou criteri funcional/fiscal:** sincronitzar bit a bit els quatre fitxers WEB/PAY: pàgina, JS, lector i classe HMAC `Uc118GroupConfirmationTokenV2`. Afegir la dependència a `sif/config/pay-domain-deployment.json` (webRuntimeFiles) i `sif/config/pay-web-dependencies.json`, i actualitzar els quatre SHA-256 a `sif/private/checkout-release/release-manifest.json`. Ruta existent de `PayWebRouter` sense canvis. Els tokens `gc2` nous queden al path de confirmació, i els `?view` ja emesos es continuen llegint com a compatibilitat, **sense reemetre el token acadèmic ni repetir cap alta**. No es modifiquen `/pagaments/HASH`, `gp2`, OTP, Redsys, SMTP, SIF ni AEAT.

**Prova de regressió afegida:** `node sif/tests/run-pay-group-confirmation-mirror-no-db.cjs` (paritat de bytes, hashes de manifest, dependències, ruta, GET/POST, compatibilitat legacy, UI acadèmica). És una verificació de fonts, no una prova del servidor. Abans de desplegar: executar aquesta prova i les de UC118, publicar conjuntament els artefactes PAY i WEB i verificar a PAY-DEV una alta nova amb `/descompte-curs-grup/confirmacio/gc2.HASH`, recàrrega i dues pestanyes, i una inscripció V1 antiga amb `?view`. Confirmar que només es consulta el rebut acadèmic: cap POST de cobrament, cap factura i cap segon IDPAG. **HTTP/FTP, PHP/MySQL reals i navegador pendents fins a prova explícita.**

## 17/11/2026 · Integració visual amb el WEB original de PrisMa

**Sol·licitud:** la captura de confirmació GRUP a PAY mostrava només una barra blava, caixes grans i un peu fictici. Es vol la navegació i el footer **reals** del web de PrisMa, amb una confirmació llegible i coherent amb la resta de matrícules.

### Implementació
- `web/public/pagina_confirmacio_inscripcio_grup.php`: maquetació amb `estructura.min.css`, `header.min.css`, `header_wind.min.css`, `header_mbl.min.css`, `footer.min.css` i `confirmacioInscripcio.min.css` de l'entorn WEB corresponent. El contingut passa a una estructura compacta amb títol original, resum acadèmic de files llegibles, passos per continuar amb el pagament i contacte de Secretaria. Cap dada de facturació o cobrament inventada.
- `web/public/js1619773569/prisma-group-confirmation-shell.js`: demana **a PAY de mateix origen** `/ajax/mostrar_header_2.php` i `/ajax/mostrar_footer_2.php`, que ja formen part de les rutes PAY existents i també s'utilitzen a altres confirmacions. Reutilitza els menús, les classes i els enllaços de WEB. S'eliminen scripts/atributs d'esdeveniments del fragment HTML, el modal de credencials CAMPUS i el formulari de butlletí (no disponible a PAY). Interaccions mòbils de menú i desplegables del footer gestionades localment. Si falla la càrrega, es manté una capçalera/peu de reserva funcionals i l'estat de la inscripció no canvia.
- `web/public/js1619773569/mostrarConfirmacioInscripcioGrup.js`: segueix llegint només l'acadèmic via `PayBrowserAccess` i `GroupEnrollmentConfirmation::read`, escriu amb `textContent` i canvia només la presentació de l'estat d'èxit/error. No reenvia formularis ni crea pagaments.
- Es manté la ruta bookmarkable `/descompte-curs-grup/confirmacio/gc2.HASH` i la compatibilitat amb el format anterior `?view` dins la sessió. No hi ha canvi de `RETURN_TOKEN`, `IDPAG`, política fiscal, SMTP ni AEAT.

### Necessari per desplegar correctament a DEV
- **WEB-DEV**: actualitzar la pàgina canònica i els scripts del nou estil segons el manifest `sif/config/pay-domain-deployment.json`.
- **PAY-DEV**: publicar simultàniament `sif/private/checkout-release/pagina_confirmacio_inscripcio_grup.php`, els dos scripts `sif/private/checkout-release/js1619773569/{mostrarConfirmacioInscripcioGrup.js,prisma-group-confirmation-shell.js}`, el `release-manifest.json` de 952 entrades i `sif/config/pay-web-routes.php` (servei de l'script nou). El servidor real llegeix `SIF_PAY_WEB_ROOT`, no necessàriament la còpia de WEB-DEV.
- La comprovació estàtica `node web/tests/uc118_group_prisma_original_layout_contract.cjs` valida miralls, hashes i punts d'integració. Cal comprovar a navegador la capçalera completa, menú mòbil, footer, CSS WEB, cookies de consulta i dos reenviaments/recàrregues sense nova alta.
- **No confondre GitHub amb FTP:** la integració a `main` no garanteix que s'hagi actualitzat Comvive. Proves PHP/HTTP/MySQL i comparació dels bytes del hosting pendents.

## 17/11/2026 · Continuació de pagament des del comprovant (ampliació expressa)

SUPERADA PARCIALMENT la prohibició anterior «no permet obrir un checkout». Ara un botó explícit pot provocar una acció POST protegida contra CSRF amb cookie HttpOnly efímera emesa només després de lectura vàlida del RETURN_TOKEN. El servidor revalida la matrícula i emet una invitació PAY diferent del gc2, i fa 303 cap a /pagaments/HASH. El checkout continua aplicant OTP quan correspon, situació del deute, validació fiscal, imports i Redsys; no s'emet CHARGE, F1 ni DS_ORDER en aquesta confirmació.

La vista mostra el títol de informacio.TITOL quan és únic i vigent, o identifica honestament el codi del curs; afegeix dates d'edició verificades quan estan disponibles i correu de contacte parcialment ocult.

Vegeu DEC-UC118-GRUP-CONFIRMACIO-PAGAMENT-2026-11-17-01 i el runbook PAY-DEV-UC118-CONFIRMACIO-CONTINUAR-PAGAMENT-2026-11-17.md.

## 18/11/2026 · Rectificació visual: confirmació de GRUP igual a PACK

**SUPERADA PARCIALMENT** la solució que presentava títol, codi, any, edició, participants, dates i correu a la mateixa pantalla. La responsable vol la confirmació existent de PACK: mateix pagamentGrup.min.css, estructura de containers/rows i missatges de targeta/transferència, amb un sol botó «Vull pagar ara». Cap taula acadèmica ni segon botó de retorn. El shell real de capçalera/peu WEB continua compartit.
El lector segueix verificant el RETURN_TOKEN i les dades al servidor però el navegador només mostra la confirmació; el POST de continuar pagament i OTP són independents i no es reintrodueix el formulari bancari a la vista acadèmica. Fonts WEB/PAY, proves i manifest actualitzats segons DEC-UC118-CONFIRMACIO-PARITAT-PACK-2026-11-18-02.
